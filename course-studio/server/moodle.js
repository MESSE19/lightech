// Moodle (LightYears LMS) bridge.
// Moodle signs a short-lived token with a shared secret; the studio verifies it, links the account
// and opens a session. Moodle stays the source of truth for who is a teacher and who may open a course.
import { Router } from 'express';
import { moodlePlan } from './export.js';
import { createHmac, timingSafeEqual } from 'node:crypto';
import { z } from 'zod';
import { decode, transaction } from './db.js';
import { ApiError, audit } from './studio.js';
import { newId } from '../src/model.js';

const b64url = value => Buffer.from(value).toString('base64url');
export const sign = (secret, text) => createHmac('sha256', secret).update(text).digest('base64url');

function safeEqual(a, b) {
  const left = Buffer.from(String(a));
  const right = Buffer.from(String(b));
  return left.length === right.length && timingSafeEqual(left, right);
}

/** Build a token. Used by the tests; Moodle builds the same format in PHP. */
export function makeToken(secret, payload) {
  const body = b64url(JSON.stringify(payload));
  return `${body}.${sign(secret, body)}`;
}

const claims = z.object({
  v: z.literal(1),
  uid: z.number().int().positive(),
  name: z.string().trim().min(1).max(250),
  email: z.string().max(250).optional().default(''),
  role: z.enum(['admin', 'instructor', 'learner']),
  exp: z.number().int(),
  nonce: z.string().regex(/^[A-Za-z0-9_-]{16,64}$/),
  next: z.string().regex(/^\/(studio|learn)(\/[A-Za-z0-9_-]{1,80})?$/).optional().default('/'),
  enrol: z.string().regex(/^[A-Za-z0-9_-]{1,80}$/).optional(),
  course: z.number().int().positive().optional(),
});

export function verifyToken(db, secret, token, now = Date.now()) {
  const [body, mac, extra] = String(token || '').split('.');
  if (!body || !mac || extra !== undefined || !safeEqual(mac, sign(secret, body))) throw new ApiError(401, 'This sign-in link is not valid.');
  let payload;
  try { payload = claims.parse(JSON.parse(Buffer.from(body, 'base64url').toString('utf8'))); }
  catch { throw new ApiError(401, 'This sign-in link is not valid.'); }
  if (payload.exp * 1000 < now || payload.exp * 1000 > now + 300_000) throw new ApiError(401, 'This sign-in link has expired. Open Course Studio from the LMS again.');
  db.prepare('DELETE FROM sso_nonces WHERE expires_at<?').run(now);
  try { db.prepare('INSERT INTO sso_nonces(nonce,expires_at) VALUES (?,?)').run(payload.nonce, payload.exp * 1000); }
  catch { throw new ApiError(401, 'This sign-in link has already been used. Open Course Studio from the LMS again.'); }
  return payload;
}

/** Create or update the studio account linked to a Moodle user. Role always follows Moodle. */
export function linkUser(db, payload) {
  return transaction(db, () => {
    const existing = db.prepare('SELECT * FROM users WHERE moodle_id=?').get(payload.uid);
    const wanted = payload.email && z.email().safeParse(payload.email).success ? payload.email.toLowerCase() : '';
    if (existing) {
      const emailFree = wanted && !db.prepare('SELECT 1 FROM users WHERE email=? AND id<>?').get(wanted, existing.id);
      db.prepare('UPDATE users SET name=?, role=?, email=?, moodle_course=? WHERE id=?')
        .run(payload.name, payload.role, emailFree ? wanted : existing.email, payload.role === 'learner' ? null : payload.course ?? null, existing.id);
      return db.prepare('SELECT * FROM users WHERE id=?').get(existing.id);
    }
    const email = wanted && !db.prepare('SELECT 1 FROM users WHERE email=?').get(wanted) ? wanted : `moodle-${payload.uid}@lms.invalid`;
    const id = newId();
    db.prepare('INSERT INTO users(id,email,name,role,password_hash,moodle_id,moodle_course) VALUES (?,?,?,?,?,?,?)')
      .run(id, email, payload.name, payload.role, '!moodle', payload.uid, payload.role === 'learner' ? null : payload.course ?? null);
    audit(db, null, id, 'user.linked', { moodleId: payload.uid, role: payload.role });
    return db.prepare('SELECT * FROM users WHERE id=?').get(id);
  });
}

/** Enrol a learner when Moodle confirmed they may open this course. Only published courses. */
export function enrolFromMoodle(db, user, courseId) {
  const course = db.prepare("SELECT id FROM courses WHERE id=? AND published_version IS NOT NULL AND state!='archived'").get(courseId);
  if (!course) return false;
  db.prepare('INSERT OR IGNORE INTO enrollments(course_id,learner_id) VALUES (?,?)').run(course.id, user.id);
  return true;
}

/**
 * Server-to-server routes for Moodle, authenticated with an HMAC over "timestamp.method.path".
 * Mounted before the session middleware.
 */
export function integrationRouter(db, secret) {
  const router = Router();
  router.use((req, _res, next) => {
    if (!secret) throw new ApiError(404, 'The LMS link is not configured.');
    const stamp = Number(req.get('X-LY-Timestamp'));
    const mac = req.get('X-LY-Signature') || '';
    if (!Number.isFinite(stamp) || Math.abs(Date.now() / 1000 - stamp) > 120) throw new ApiError(401, 'Stale LMS request.');
    if (!safeEqual(mac, sign(secret, `${stamp}.${req.method}.${req.originalUrl}`))) throw new ApiError(401, 'Invalid LMS signature.');
    next();
  });
  // Published courses a Moodle teacher may add to a Moodle course: their own, or all for site admins.
  router.get('/courses', (req, res) => {
    const uid = Number(req.query.moodleuid);
    const user = Number.isInteger(uid) && uid > 0 ? db.prepare('SELECT * FROM users WHERE moodle_id=?').get(uid) : null;
    if (!user || user.role === 'learner') return res.json([]);
    const sql = `SELECT c.id, c.title, c.published_version, c.state, v.snapshot FROM courses c
      JOIN course_versions v ON v.course_id=c.id AND v.version=c.published_version
      WHERE c.published_version IS NOT NULL AND c.state!='archived' ${user.role === 'admin' ? '' : 'AND c.owner_id=?'}
      ORDER BY c.title LIMIT 250`;
    const rows = user.role === 'admin' ? db.prepare(sql).all() : db.prepare(sql).all(user.id);
    res.json(rows.map(row => {
      const draft = decode(row.snapshot);
      return { id: row.id, title: row.title, version: row.published_version,
        lessons: draft.nodes.filter(node => ['lesson', 'activity', 'assessment'].includes(node.kind)).length,
        summary: String(draft.metadata?.description || draft.metadata?.subtitle || '').slice(0, 300) };
    }));
  });
  // Marks for Moodle-linked learners in linked courses: best marked attempt per quiz, as a percentage of all quiz points.
  router.get('/grades', (req, res) => {
    const rows = db.prepare(`SELECT c.id AS course, u.moodle_id AS moodleuid, a.assessment_id, MAX(a.score) AS score, MAX(a.possible) AS possible
      FROM assessment_attempts a JOIN courses c ON c.id=a.course_id JOIN users u ON u.id=a.learner_id
      WHERE a.status='graded' AND u.moodle_id IS NOT NULL AND a.possible > 0
      GROUP BY c.id, u.moodle_id, a.assessment_id`).all();
    const totals = new Map();
    for (const row of rows) {
      const key = row.course + ':' + row.moodleuid;
      const item = totals.get(key) || { course: row.course, moodleuid: row.moodleuid, score: 0, possible: 0 };
      item.score += Math.min(row.score, row.possible); item.possible += row.possible;
      totals.set(key, item);
    }
    res.json([...totals.values()].map(item => ({ course: item.course, moodleuid: item.moodleuid,
      percent: Math.round(10000 * item.score / item.possible) / 100 })));
  });
  // Native Moodle content plan for one published course.
  router.get('/export/:course', (req, res) => {
    const row = db.prepare(`SELECT c.id, c.published_version, v.snapshot FROM courses c
      JOIN course_versions v ON v.course_id=c.id AND v.version=c.published_version
      WHERE c.id=? AND c.state!='archived'`).get(String(req.params.course));
    if (!row) return res.status(404).json({ error: 'Course is not published.' });
    res.json({ id: row.id, version: row.published_version, ...moodlePlan(decode(row.snapshot)) });
  });
  // Published studio courses created from a Moodle course, for Moodle to add as activities.
  router.get('/linked', (req, res) => {
    const rows = db.prepare(`SELECT c.id, c.title, c.published_version, c.moodle_course, u.moodle_id, v.snapshot FROM courses c
      JOIN users u ON u.id=c.owner_id
      JOIN course_versions v ON v.course_id=c.id AND v.version=c.published_version
      WHERE c.published_version IS NOT NULL AND c.state!='archived' AND c.moodle_course IS NOT NULL AND u.moodle_id IS NOT NULL
      ORDER BY c.updated_at DESC LIMIT 500`).all();
    res.json(rows.map(row => {
      const draft = decode(row.snapshot);
      return { id: row.id, title: row.title, version: row.published_version, moodlecourse: row.moodle_course, ownermoodleuid: row.moodle_id,
        summary: String(draft.metadata?.description || draft.metadata?.subtitle || '').slice(0, 300) };
    }));
  });
  return router;
}
