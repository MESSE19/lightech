import express from 'express';
import { createHash, randomBytes } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { join } from 'node:path';
import { z } from 'zod';
import { checkPassword, demoPeople, hashPassword, openDatabase, seedDemo } from './db.js';
import { ApiError, audit, input, studioRouter } from './studio.js';
import { learningRouter } from './learning.js';
import { resourcesRouter } from './resources.js';
import { newId } from '../src/model.js';
import { enrolFromMoodle, integrationRouter, linkUser, verifyToken } from './moodle.js';

const cookieName = 'studio_session';
const maxAge = 1000 * 60 * 60 * 12;
const digest = token => createHash('sha256').update(token).digest('hex');
const publicActor = ({ id, name, role, email }) => ({ id, name, role, email });
const root = fileURLToPath(new URL('../', import.meta.url));

export function createStudioApp({ database = ':memory:', demo = false, secureCookies = false, administer, provider, staticFiles = true, lms = {} } = {}) {
  const lmsUrl = /^https:\/\/[^\s]+$/.test(lms.url || '') ? lms.url.replace(/\/$/, '') : '';
  const app = express();
  const db = openDatabase(database);
  app.disable('x-powered-by');
  // Behind a reverse proxy (Traefik) so rate limits use the visitor's address.
  if (process.env.STUDIO_TRUST_PROXY) app.set('trust proxy', process.env.STUDIO_TRUST_PROXY);
  if (demo) seedDemo(db);
  if (administer?.email && administer?.password) {
    const email = input(z.email(), administer.email);
    const password = input(z.string().min(12).max(250), administer.password);
    if (!db.prepare('SELECT 1 FROM users WHERE email=?').get(email)) {
      db.prepare("INSERT INTO users(id,email,name,role,password_hash) VALUES (?,?,?,'admin',?)")
        .run(newId(), email, administer.name || 'Studio administrator', hashPassword(password));
    }
  }

  app.use((req, res, next) => {
    res.setHeader('X-Content-Type-Options', 'nosniff');
    res.setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    res.setHeader('Content-Security-Policy', "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' https: http: data:; media-src 'self' https: http:; frame-src https://www.youtube-nocookie.com https://player.vimeo.com; frame-ancestors 'self' https://chatgpt.com https://*.chatgpt.com; base-uri 'self'; object-src 'none'; form-action 'self'");
    next();
  });
  const json = express.json({ limit: '8mb' });
  const backupJson = express.json({ limit: '32mb' });
  app.use('/api', (req, res, next) => {
    res.setHeader('Cache-Control', 'no-store');
    const parser = req.method === 'POST' && /^\/courses\/?$/.test(req.path) ? backupJson : json;
    parser(req, res, next);
  });

  function session(req) {
    const token = req.headers.cookie?.split(';').map(item => item.trim()).find(item => item.startsWith(cookieName + '='))?.slice(cookieName.length + 1);
    if (!token || !/^[a-f0-9]{64}$/.test(token)) return null;
    return db.prepare('SELECT u.id,u.name,u.email,u.role,s.csrf_token,s.token_hash FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? AND s.expires_at>?').get(digest(token), Date.now());
  }
  function signIn(req, res, user) {
    const old = session(req);
    if (old) db.prepare('DELETE FROM sessions WHERE token_hash=?').run(old.token_hash);
    db.prepare('DELETE FROM sessions WHERE expires_at<=?').run(Date.now());
    const token = randomBytes(32).toString('hex');
    const csrf = randomBytes(32).toString('hex');
    db.prepare('INSERT INTO sessions(token_hash,user_id,csrf_token,expires_at) VALUES (?,?,?,?)').run(digest(token), user.id, csrf, Date.now() + maxAge);
    // Lax so a sign-in that arrives from the LMS by redirect keeps its session on the next page.
    // Every state-changing API call also needs the CSRF header.
    res.cookie(cookieName, token, { httpOnly: true, sameSite: 'lax', secure: secureCookies, maxAge, path: '/' });
    return { user: publicActor(user), csrf, demo, lmsUrl };
  }
  const rate = new Map();
  app.use('/api', (req, _res, next) => {
    const now = Date.now();
    if (rate.size > 5000) for (const [key, entry] of rate) { if (entry.until < now) rate.delete(key); }
    const login = req.path.startsWith('/session') && req.method === 'POST';
    const key = `${req.ip}/${login}`;
    let entry = rate.get(key);
    if (!entry || entry.until < now) { entry = { until: now + 60_000, count: 0 }; rate.set(key, entry); }
    if (++entry.count > (login ? 12 : 360)) throw new ApiError(429, 'Too many requests. Try again in a minute.');
    next();
  });

  app.get('/api/session', (req, res) => {
    const user = session(req);
    if (user) return res.json({ user: publicActor(user), csrf: user.csrf_token, demo, lmsUrl });
    if (demo && !req.headers.cookie?.includes('studio_signed_out=1')) return res.json(signIn(req, res, demoPeople[0]));
    res.json({ user: null, csrf: '', demo, lmsUrl });
  });
  app.post('/api/session/login', (req, res) => {
    if (req.get('X-Studio-Request') !== '1' || !req.is('application/json')) throw new ApiError(403, 'This request must come from Course Studio.');
    const { email, password } = input(z.object({ email: z.email().max(250), password: z.string().max(250) }), req.body);
    const user = db.prepare('SELECT * FROM users WHERE email=?').get(email);
    if (!checkPassword(password, user?.password_hash) || !user) throw new ApiError(401, 'The email or password is incorrect.');
    res.clearCookie('studio_signed_out', { path: '/' });
    res.json(signIn(req, res, user));
  });
  app.post('/api/session/demo-login', (req, res) => {
    if (!demo) throw new ApiError(404, 'Demo sign-in is disabled.');
    if (req.get('X-Studio-Request') !== '1' || !req.is('application/json')) throw new ApiError(403, 'This request must come from Course Studio.');
    res.clearCookie('studio_signed_out', { path: '/' });
    res.json(signIn(req, res, demoPeople[0]));
  });
  // LMS sign-in: GET /sso?token=... (from Moodle), then a normal session.
  app.get('/sso', (req, res) => {
    if (!lms.secret) throw new ApiError(404, 'The LMS link is not configured.');
    const payload = verifyToken(db, lms.secret, req.query.token);
    const user = linkUser(db, payload);
    let next = payload.next;
    if (payload.enrol) {
      if (user.role === 'learner') {
        if (!enrolFromMoodle(db, user, payload.enrol)) throw new ApiError(404, 'This course is not published yet. Ask your teacher.');
        next = '/learn/' + payload.enrol;
      } else {
        next = '/studio/' + payload.enrol;
      }
    }
    res.clearCookie('studio_signed_out', { path: '/' });
    signIn(req, res, user);
    res.redirect(303, next);
  });
  app.use('/api/integration', integrationRouter(db, lms.secret));
  app.use('/api', (req, _res, next) => {
    req.actor = session(req);
    if (!req.actor) throw new ApiError(401, 'Sign in to continue.');
    if (!['GET', 'HEAD', 'OPTIONS'].includes(req.method) && req.get('X-CSRF-Token') !== req.actor.csrf_token) throw new ApiError(403, 'Invalid session token. Reload and try again.');
    next();
  });

  app.post('/api/session/signout', (req, res) => {
    db.prepare('DELETE FROM sessions WHERE token_hash=?').run(req.actor.token_hash);
    res.clearCookie(cookieName, { path: '/' });
    if (demo) res.cookie('studio_signed_out', '1', { path: '/', httpOnly: true, sameSite: 'strict', secure: secureCookies });
    res.json({ user: null, csrf: '', demo, lmsUrl });
  });
  app.post('/api/session/demo', (req, res) => {
    if (!demo) throw new ApiError(404, 'Demo role switching is disabled.');
    const { role } = input(z.object({ role: z.enum(['learner', 'instructor', 'admin']) }), req.body);
    res.json(signIn(req, res, demoPeople.find(person => person.role === role)));
  });
  app.post('/api/users', (req, res) => {
    if (req.actor.role !== 'admin') throw new ApiError(403, 'Administrator access is required.');
    const { email, password, name, role } = input(z.object({
      email: z.email().max(250), password: z.string().min(12).max(250), name: z.string().trim().min(1).max(250), role: z.enum(['instructor', 'learner']),
    }), req.body);
    if (db.prepare('SELECT 1 FROM users WHERE email=?').get(email)) throw new ApiError(409, 'An account already has that email.');
    const id = newId();
    db.prepare('INSERT INTO users(id,email,name,role,password_hash) VALUES (?,?,?,?,?)').run(id, email, name, role, hashPassword(password));
    audit(db, null, req.actor.id, 'user.created', { id, role });
    res.status(201).json({ id, email, name, role });
  });

  app.use('/api', studioRouter(db), learningRouter(db), resourcesRouter(db, provider));
  app.use('/api', (_req, _res) => { throw new ApiError(404, 'The requested API route was not found.'); });
  if (staticFiles) {
    app.use(express.static(join(root, 'dist'), { index: false }));
    app.get(/^(\/|\/studio(?:\/[^/]+)?|\/learn(?:\/[^/]+)?)$/, (_req, res) => res.sendFile(join(root, 'dist', 'index.html')));
  }
  app.use((error, _req, res, next) => {
    if (res.headersSent) return next(error);
    if (error instanceof ApiError && _req.path === '/sso') {
      return res.status(error.status).type('html').send(ssoErrorPage(error.message, lmsUrl));
    }
    if (error instanceof ApiError) return res.status(error.status).json({ error: error.message, detail: error.detail });
    if (error.status >= 400 && error.status < 500) return res.status(error.status).json({ error: error.status === 413 ? 'The request is too large.' : 'The request could not be loaded.' });
    console.error(error);
    res.status(500).json({ error: 'Course Studio encountered an unexpected error.' });
  });
  return { app, db };
}

function ssoErrorPage(message, lmsUrl) {
  const esc = text => String(text).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
  const back = lmsUrl ? `<a href="${esc(lmsUrl)}/local/lightyears/start.php">Back to LightYears</a>` : '';
  return `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Course Studio</title>
<style>body{font-family:system-ui,sans-serif;background:#f5f8f7;color:#13262d;display:grid;place-items:center;min-height:100vh;margin:0}main{max-width:30rem;padding:2rem;background:#fff;border-radius:14px;border-top:5px solid #e5bd78;box-shadow:0 10px 30px rgba(18,59,69,.1)}h1{font:600 1.5rem Georgia,serif;color:#123b45;margin:0 0 .6rem}a{color:#126071;font-weight:700}</style></head>
<body><main><h1>Could not open Course Studio</h1><p>${esc(message)}</p>${back}</main></body></html>`;
}
