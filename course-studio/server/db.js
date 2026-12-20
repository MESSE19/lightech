import { DatabaseSync } from 'node:sqlite';
import { mkdirSync, readFileSync, readdirSync } from 'node:fs';
import { dirname } from 'node:path';
import { randomBytes, scryptSync, timingSafeEqual } from 'node:crypto';
import { draftSchema } from '../src/model.js';
import { demoCourse, demoId } from './seed.js';

export const encode = JSON.stringify;
export const decode = JSON.parse;
export const demoPeople = [
  { id: 'demo-admin', email: 'sarah@example.test', name: 'Sarah Moyo', role: 'admin' },
  { id: 'demo-instructor', email: 'instructor@example.test', name: 'Tendai Banda', role: 'instructor' },
  { id: 'demo-learner', email: 'learner@example.test', name: 'Tariro Ncube', role: 'learner' },
];

export function hashPassword(password) {
  const salt = randomBytes(16).toString('hex');
  return `${salt}:${scryptSync(password, salt, 64).toString('hex')}`;
}

export function checkPassword(password, hash) {
  const [salt, digest = ''] = (hash || '00000000000000000000000000000000:').split(':');
  const candidate = scryptSync(password, salt, 64);
  const expected = Buffer.from(digest, 'hex');
  return expected.length === candidate.length && timingSafeEqual(candidate, expected);
}

export function openDatabase(file = ':memory:') {
  if (file !== ':memory:') mkdirSync(dirname(file), { recursive: true, mode: 0o700 });
  const db = new DatabaseSync(file);
  db.exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000; PRAGMA journal_mode = WAL;');
  db.exec('CREATE TABLE IF NOT EXISTS migrations (name TEXT PRIMARY KEY, applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
  const migrations = new URL('./migrations/', import.meta.url);
  for (const name of readdirSync(migrations).sort()) {
    transaction(db, () => {
      if (db.prepare('SELECT 1 FROM migrations WHERE name = ?').get(name)) return;
      db.exec(readFileSync(new URL(name, migrations), 'utf8'));
      db.prepare('INSERT INTO migrations (name) VALUES (?)').run(name);
    });
  }
  return db;
}

export function transaction(db, operation) {
  db.exec('BEGIN IMMEDIATE');
  try {
    const result = operation();
    db.exec('COMMIT');
    return result;
  } catch (error) {
    db.exec('ROLLBACK');
    throw error;
  }
}

export function seedDemo(db) {
  transaction(db, () => {
    const create = db.prepare('INSERT OR IGNORE INTO users (id,email,name,role,password_hash) VALUES (?,?,?,?,?)');
    for (const user of demoPeople) create.run(user.id, user.email, user.name, user.role, '!disabled');
    if (db.prepare('SELECT id FROM courses WHERE id = ?').get(demoId)) return;
    const draft = draftSchema.parse(demoCourse());
    const snapshot = encode(draft);
    db.prepare('INSERT INTO courses (id,owner_id,title,draft,published_version) VALUES (?,?,?,?,1)').run(demoId, 'demo-admin', draft.metadata.title, snapshot);
    db.prepare('INSERT INTO draft_revisions (course_id,revision,snapshot,actor_id) VALUES (?,1,?,?)').run(demoId, snapshot, 'demo-admin');
    db.prepare('INSERT INTO course_versions (course_id,version,draft_revision,snapshot,author_id) VALUES (?,1,1,?,?)').run(demoId, snapshot, 'demo-admin');
    db.prepare('INSERT INTO enrollments (course_id,learner_id) VALUES (?,?)').run(demoId, 'demo-learner');
  });
}
