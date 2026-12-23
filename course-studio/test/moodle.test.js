import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { createStudioApp } from '../server/app.js';
import { makeToken, sign } from '../server/moodle.js';
import { demoId } from '../server/seed.js';

const secret = 'test-secret-that-is-long-enough-1234567890';
let server, db, base, directory;
const now = () => Math.floor(Date.now() / 1000);
let n = 0;
const token = claims => makeToken(secret, { v: 1, exp: now() + 60, nonce: 'nonce' + String(++n).padStart(12, '0'), ...claims });

async function sso(tokenValue) {
  const response = await fetch(`${base}/sso?token=${encodeURIComponent(tokenValue)}`, { redirect: 'manual' });
  const cookie = response.headers.getSetCookie().find(value => value.startsWith('studio_session='));
  return { status: response.status, location: response.headers.get('location'), cookie: cookie?.split(';')[0], setCookie: cookie };
}
async function me(cookie) {
  return (await fetch(`${base}/api/session`, { headers: { Cookie: cookie } })).json();
}
async function integration(path, override = {}) {
  const stamp = override.stamp ?? now();
  const mac = override.mac ?? sign(secret, `${stamp}.GET./api/integration${path}`);
  const response = await fetch(`${base}/api/integration${path}`, { headers: { 'X-LY-Timestamp': String(stamp), 'X-LY-Signature': mac } });
  return { status: response.status, body: await response.json() };
}

before(async () => {
  directory = await mkdtemp(join(tmpdir(), 'studio-moodle-'));
  const created = createStudioApp({ database: join(directory, 'test.sqlite'), demo: true, staticFiles: false,
    lms: { secret, url: 'https://lms.example.test' } });
  db = created.db;
  await new Promise((resolve, reject) => { server = created.app.listen(0, '127.0.0.1', e => e ? reject(e) : resolve()); });
  base = `http://127.0.0.1:${server.address().port}`;
  // Give the seeded course to a Moodle-linked teacher later in the test.
});
after(async () => {
  await new Promise(resolve => server.close(resolve));
  db.close();
  await rm(directory, { recursive: true, force: true });
});

test('a valid Moodle token signs in, links the account and uses a lax session cookie', async () => {
  const result = await sso(token({ uid: 41, name: 'Rudo Teacher', email: 'rudo@school.example', role: 'instructor', next: '/studio' }));
  assert.equal(result.status, 303);
  assert.equal(result.location, '/studio');
  assert.match(result.setCookie, /SameSite=Lax/i);
  const session = await me(result.cookie);
  assert.equal(session.user.name, 'Rudo Teacher');
  assert.equal(session.user.role, 'instructor');
  assert.equal(session.lmsUrl, 'https://lms.example.test');
  assert.equal(db.prepare('SELECT moodle_id FROM users WHERE email=?').get('rudo@school.example').moodle_id, 41);
});

test('role and name follow Moodle on the next sign-in, without creating a second account', async () => {
  const result = await sso(token({ uid: 41, name: 'Rudo Moyo', email: 'rudo@school.example', role: 'learner' }));
  const session = await me(result.cookie);
  assert.equal(session.user.role, 'learner');
  assert.equal(session.user.name, 'Rudo Moyo');
  assert.equal(db.prepare('SELECT COUNT(*) AS c FROM users WHERE moodle_id=41').get().c, 1);
});

test('rejects tampered, expired, reused and badly addressed tokens', async () => {
  const good = token({ uid: 50, name: 'A', role: 'learner' });
  const [body, mac] = good.split('.');
  assert.equal((await sso(`${body}.${mac.slice(0, -2)}xx`)).status, 401);
  assert.equal((await sso(token({ uid: 50, name: 'A', role: 'learner', exp: now() - 5 }))).status, 401);
  assert.equal((await sso(token({ uid: 50, name: 'A', role: 'learner', exp: now() + 3600 }))).status, 401);
  assert.equal((await sso(token({ uid: 50, name: 'A', role: 'learner', next: 'https://evil.example/' }))).status, 401);
  assert.equal((await sso(good)).status, 303);
  const replay = await sso(good);
  assert.equal(replay.status, 401);
  assert.equal(replay.cookie, undefined);
});

test('an email already used by another account does not take it over', async () => {
  await sso(token({ uid: 60, name: 'Clash', email: 'sarah@example.test', role: 'learner' }));
  const row = db.prepare('SELECT email FROM users WHERE moodle_id=60').get();
  assert.equal(row.email, 'moodle-60@lms.invalid');
  assert.equal(db.prepare("SELECT moodle_id FROM users WHERE email='sarah@example.test'").get().moodle_id, null);
});

test('a learner launched from a Moodle course is enrolled and sent to the player', async () => {
  const result = await sso(token({ uid: 70, name: 'Tariro', role: 'learner', enrol: demoId }));
  assert.equal(result.status, 303);
  assert.equal(result.location, `/learn/${demoId}`);
  const learner = db.prepare('SELECT id FROM users WHERE moodle_id=70').get();
  assert.ok(db.prepare('SELECT 1 FROM enrollments WHERE course_id=? AND learner_id=?').get(demoId, learner.id));
  const course = await (await fetch(`${base}/api/learn/${demoId}`, { headers: { Cookie: result.cookie } })).json();
  assert.ok(course.nodes.length > 0);
});

test('an unpublished course is not opened for learners', async () => {
  const response = await fetch(`${base}/sso?token=${encodeURIComponent(token({ uid: 71, name: 'B', role: 'learner', enrol: 'no-such-course' }))}`, { redirect: 'manual' });
  assert.equal(response.status, 404);
  assert.match(await response.text(), /not published yet/);
});

test('teachers launched from a course go to the editor, not the player', async () => {
  const result = await sso(token({ uid: 80, name: 'Coach', role: 'admin', enrol: demoId }));
  assert.equal(result.location, `/studio/${demoId}`);
});

test('the course list for Moodle needs a fresh, valid signature and is scoped to the teacher', async () => {
  assert.equal((await integration('/courses?moodleuid=80', { mac: 'nope' })).status, 401);
  assert.equal((await integration('/courses?moodleuid=80', { stamp: now() - 600 })).status, 401);
  const admin = await integration('/courses?moodleuid=80');
  assert.equal(admin.status, 200);
  assert.ok(admin.body.some(course => course.id === demoId && course.lessons > 0));
  await sso(token({ uid: 90, name: 'New teacher', role: 'instructor' }));
  assert.deepEqual((await integration('/courses?moodleuid=90')).body, []);
  assert.deepEqual((await integration('/courses?moodleuid=70')).body, [], 'learners get nothing');
  assert.deepEqual((await integration('/courses?moodleuid=999')).body, []);
});

test('a course created after opening the studio from a Moodle course is listed for that course once published', async () => {
  const teacher = await sso(token({ uid: 77, name: 'Course Teacher', role: 'instructor', next: '/studio', course: 42 }));
  const session = await me(teacher.cookie);
  const response = await fetch(`${base}/api/courses`, { method: 'POST',
    headers: { Cookie: teacher.cookie, 'Content-Type': 'application/json', 'X-CSRF-Token': session.csrf, 'X-Studio-Request': '1' },
    body: JSON.stringify({ title: 'Linked algebra' }) });
  assert.equal(response.status, 201);
  const created = await response.json();
  assert.equal(db.prepare('SELECT moodle_course FROM courses WHERE id=?').get(created.id).moodle_course, 42);
  assert.deepEqual((await integration('/linked')).body.filter(item => item.id === created.id), []);
  db.prepare("INSERT INTO course_versions(course_id,version,draft_revision,snapshot,author_id) SELECT id,1,draft_revision,draft,owner_id FROM courses WHERE id=?").run(created.id);
  db.prepare("UPDATE courses SET state='published',published_version=1 WHERE id=?").run(created.id);
  const linked = (await integration('/linked')).body.find(item => item.id === created.id);
  assert.equal(linked.moodlecourse, 42);
  assert.equal(linked.ownermoodleuid, 77);
  db.prepare('UPDATE courses SET moodle_course=NULL WHERE id=?').run(created.id);
  assert.equal((await integration('/linked')).body.find(item => item.id === created.id).moodlecourse, 0, 'still sent to Moodle without a chosen course');
  // Opening the studio from outside a course stops linking new courses.
  await sso(token({ uid: 77, name: 'Course Teacher', role: 'instructor', next: '/studio' }));
  assert.equal(db.prepare('SELECT moodle_course FROM users WHERE moodle_id=77').get().moodle_course, null);
});

test('Moodle reads best marked quiz results as a course percentage', async () => {
  await sso(token({ uid: 501, name: 'Grade Learner', role: 'learner', next: '/learn' }));
  const learner = db.prepare('SELECT id FROM users WHERE moodle_id=501').get().id;
  const { course_id: course, version } = db.prepare('SELECT course_id, version FROM course_versions LIMIT 1').get();
  db.prepare('INSERT OR IGNORE INTO enrollments(course_id,learner_id) VALUES (?,?)').run(course, learner);
  const insert = db.prepare("INSERT INTO assessment_attempts(id,course_id,learner_id,assessment_id,version,layout,status,score,possible,started_at,submitted_at) VALUES (?,?,?,?,?,'{}',?,?,?,?,?)");
  const add = { run: (id, c, l, quiz, status, score, possible, at) => insert.run(id, c, l, quiz, version, status, score, possible, at, at) };
  add.run('t1', course, learner, 'quiz-a', 'graded', 4, 10, Date.now());
  add.run('t2', course, learner, 'quiz-a', 'graded', 8, 10, Date.now());
  add.run('t3', course, learner, 'quiz-b', 'graded', 5, 10, Date.now());
  add.run('t4', course, learner, 'quiz-b', 'submitted', 10, 10, Date.now());
  const row = (await integration('/grades')).body.find(item => item.moodleuid === 501);
  assert.deepEqual(row, { course, moodleuid: 501, percent: 65 });
});

test('exports a published course as native Moodle sections, pages and quizzes', async () => {
  const course = db.prepare('SELECT course_id FROM course_versions ORDER BY length(snapshot) DESC LIMIT 1').get().course_id;
  db.prepare("UPDATE courses SET published_version=(SELECT MAX(version) FROM course_versions WHERE course_id=?), state='published' WHERE id=?").run(course, course);
  const { status, body } = await integration(`/export/${course}`);
  assert.equal(status, 200);
  const items = body.sections.flatMap(section => section.items);
  assert.ok(body.sections.length > 0);
  assert.ok(items.some(item => item.type === 'page' && item.html.includes('<p>')));
  assert.ok(items.some(item => item.type === 'quiz' && item.questions.length > 0));
  assert.ok(!items.some(item => /<script/i.test(item.html || '')));
  assert.equal((await integration('/export/missing')).status, 404);
});
