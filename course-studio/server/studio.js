import { Router } from 'express';
import { z } from 'zod';
import { blockSchema, draftSchema, emptyDraft, makeBlock, makeMetadata, makeNode, newId, nodeSchema, questionSchema, readiness } from '../src/model.js';
import { decode, encode, transaction } from './db.js';
import { assetIds, fileType, maxBackupMediaSize, maxMediaSize, replaceAssetIds } from './media.js';

export class ApiError extends Error {
  constructor(status, message, detail) { super(message); this.status = status; this.detail = detail; }
}
export function input(schema, value) {
  const result = schema.safeParse(value);
  if (!result.success) {
    const issue = result.error.issues[0];
    throw new ApiError(422, [issue.path.join('.'), issue.message].filter(Boolean).join(': '));
  }
  return result.data;
}

export function audit(db, course, actor, action, detail = {}) {
  db.prepare('INSERT INTO audit_log(course_id,actor_id,action,detail) VALUES (?,?,?,?)').run(course, actor, action, encode(detail));
}
export function assertAuthor(actor) {
  if (!['admin', 'instructor'].includes(actor.role)) throw new ApiError(403, 'Author access is required.');
}
export function ownedCourse(db, id, actor) {
  assertAuthor(actor);
  const course = db.prepare('SELECT * FROM courses WHERE id=?').get(id);
  if (!course || (actor.role !== 'admin' && course.owner_id !== actor.id)) throw new ApiError(404, 'Course was not found.');
  return course;
}
function summary(row) {
  return { id: row.id, title: row.title, state: row.state, revision: row.draft_revision, publishedVersion: row.published_version, updatedAt: row.updated_at, scheduledAt: row.scheduled_at ? new Date(row.scheduled_at).toISOString() : null };
}
function courseResult(row) { return { ...summary(row), draft: decode(row.draft) }; }
function backupAssets(db, courseId, draft, limit = Number.POSITIVE_INFINITY) {
  const ids = assetIds(draft);
  const filters = db.prepare('SELECT id,title,media_type,length(data) AS size FROM media_assets WHERE course_id=?').all(courseId).filter(asset => ids.has(asset.id));
  if (filters.reduce((total, asset) => total + asset.size, 0) > limit) {
    throw new ApiError(413, 'The course exceeds the 15 MB media limit for one JSON backup.');
  }
  const read = db.prepare('SELECT data FROM media_assets WHERE course_id=? AND id=?');
  return filters.map(item => ({ ...item, data: Buffer.from(read.get(courseId, item.id).data) }));
}
function importMedia(assets, draft) {
  const required = assetIds(draft);
  const distinct = new Set();
  return assets.map(asset => {
    const data = Buffer.from(asset.data, 'base64');
    const type = fileType(data);
    if (!type || data.byteLength > maxMediaSize || !required.has(asset.id) || distinct.has(asset.id)) {
      throw new ApiError(422, 'The backup contains an invalid, duplicate, or unreferenced media file.');
    }
    distinct.add(asset.id);
    return { id: asset.id, title: asset.title, media_type: type, data };
  });
}
function createCourse(db, actor, draft, action, assets = [], copyFrom = null) {
  const courseId = newId();
  if (actor.role !== 'admin') {
    draft.metadata.provisional = true;
    draft.competencies = draft.competencies.map(item => ({ ...item, official: false }));
    draft.mappings = draft.mappings.map(item => ({ ...item, review: 'pending' }));
  }
  const ids = new Map(assets.map(item => [item.id, newId()]));
  if (copyFrom) {
    for (const assetId of assetIds(draft)) ids.set(assetId, newId());
  }
  replaceAssetIds(draft, ids);
  const serialized = encode(draft);
  transaction(db, () => {
    db.prepare('INSERT INTO courses(id,owner_id,title,draft,moodle_course) SELECT ?,?,?,?,moodle_course FROM users WHERE id=?').run(courseId, actor.id, draft.metadata.title, serialized, actor.id);
    db.prepare('INSERT INTO draft_revisions(course_id,revision,snapshot,actor_id) VALUES (?,1,?,?)').run(courseId, serialized, actor.id);
    const insert = db.prepare('INSERT INTO media_assets(id,course_id,title,media_type,data) VALUES (?,?,?,?,?)');
    for (const item of assets) insert.run(ids.get(item.id), courseId, item.title, item.media_type, item.data);
    if (copyFrom) {
      const clone = db.prepare('INSERT INTO media_assets(id,course_id,title,media_type,data) SELECT ?,?,title,media_type,data FROM media_assets WHERE id=? AND course_id=?');
      for (const [original, target] of ids) {
        if (clone.run(target, courseId, original, copyFrom).changes !== 1) throw new ApiError(422, 'A media asset in the source course could not be copied.');
      }
    }
    audit(db, courseId, actor.id, action);
  });
  return courseResult(ownedCourse(db, courseId, actor));
}

const subjectTemplates = {
  Mathematics: ['Explain the method.', 'Solve a guided example.', 'Check the result and justify each step.'],
  'Computer Science': ['Describe the concept.', 'Trace a worked example.', 'Apply the technique to a practical problem.'],
  Sciences: ['Define the principle.', 'Plan an investigation.', 'Use observations to support a conclusion.'],
  Languages: ['Recognise the target language pattern.', 'Practise it in context.', 'Use it to communicate an original idea.'],
  History: ['Describe the context.', 'Compare relevant sources.', 'Support an interpretation with evidence.'],
  Geography: ['Identify the process.', 'Interpret a map or dataset.', 'Explain the implications for a location.'],
  'Commercial Studies': ['Describe the business concept.', 'Analyse a worked example.', 'Apply the method to a decision.'],
};
export function builtinLessons() {
  return Object.entries(subjectTemplates).map(([subject, objectives]) => ({
    id: subject, title: subject, kind: 'lesson', builtin: true,
    payload: {
      objectives,
      blocks: [
        makeBlock('learning_objectives', { items: objectives }),
        makeBlock('rich_text', { title: 'Introduction', text: 'Introduce the lesson and connect it to learners’ prior knowledge.' }),
        makeBlock('worked_example', { title: 'Worked example', prompt: 'Present a representative problem.', steps: ['Show the first step.', 'Explain the reasoning.', 'Check the answer.'] }),
        makeBlock('checklist', { title: 'Completion checklist', items: objectives }),
      ],
    },
  }));
}

function applyDraft(db, course, actor, revision, draft, action = 'draft.saved') {
  if (course.draft_revision !== revision) throw new ApiError(409, 'This course was edited elsewhere. Load the latest version or recover your draft.', { revision: course.draft_revision });
  if (course.state === 'archived') throw new ApiError(409, 'Restore the course before editing it.');
  const previous = decode(course.draft);
  const previousMappings = new Map(previous.mappings.map(item => [item.id, item]));
  if (actor.role !== 'admin') {
    if (encode(previous.competencies) !== encode(draft.competencies) ||
      previous.metadata.provisional !== draft.metadata.provisional ||
      draft.mappings.some(item => item.review !== 'pending' && encode(item) !== encode(previousMappings.get(item.id)))) {
      throw new ApiError(403, 'An administrator must manage official competencies and review mappings.');
    }
  }
  const syllabusChanged = ['board', 'curriculum', 'subject', 'grade', 'country'].some(key => previous.metadata[key] !== draft.metadata[key]);
  const before = new Map(previous.nodes.map(node => [node.id, node]));
  const after = new Map(draft.nodes.map(node => [node.id, node]));
  const oldQuestions = new Map(previous.assessments.flatMap(item => item.questions.map(question => [question.id, question])));
  const newQuestions = new Map(draft.assessments.flatMap(item => item.questions.map(question => [question.id, question])));
  if (syllabusChanged) draft.metadata.provisional = true;
  for (const mapping of draft.mappings) {
    if (previousMappings.get(mapping.id)?.review !== 'approved' || mapping.review !== 'approved') continue;
    const oldNode = before.get(mapping.nodeId);
    const newNode = after.get(mapping.nodeId);
    const changed = mapping.questionId ? encode(oldQuestions.get(mapping.questionId)) !== encode(newQuestions.get(mapping.questionId))
      : mapping.blockId ? encode(oldNode?.blocks.find(block => block.id === mapping.blockId)) !== encode(newNode?.blocks.find(block => block.id === mapping.blockId))
        : encode(oldNode) !== encode(newNode);
    if (syllabusChanged || changed) mapping.review = 'pending';
  }
  const serialized = encode(draft);
  if (serialized === course.draft && action === 'draft.saved') return courseResult(course);
  for (const id of assetIds(draft)) {
    if (!db.prepare('SELECT 1 FROM media_assets WHERE id=? AND course_id=?').get(id, course.id)) {
      throw new ApiError(422, 'An uploaded asset belongs to another course or is unavailable.');
    }
  }
  const next = revision + 1;
  const state = course.state === 'changes_requested' ? course.state : 'draft';
  db.prepare('UPDATE courses SET title=?,draft=?,draft_revision=?,state=?,scheduled_at=NULL,scheduled_by=NULL,updated_at=CURRENT_TIMESTAMP WHERE id=?').run(draft.metadata.title, serialized, next, state, course.id);
  db.prepare('INSERT INTO draft_revisions(course_id,revision,snapshot,actor_id) VALUES (?,?,?,?)').run(course.id, next, serialized, actor.id);
  audit(db, course.id, actor.id, action, { revision: next });
  return courseResult(ownedCourse(db, course.id, actor));
}

const courseTitle = z.string().trim().min(1).max(250);
const revisionNumber = z.int().positive();
const transitions = {
  submit: { from: ['draft', 'changes_requested'], to: 'review' },
  request_changes: { from: ['review'], to: 'changes_requested', admin: true },
  approve: { from: ['review'], to: 'approved', admin: true },
  publish: { from: ['approved'], to: 'published', admin: true },
  unpublish: { from: ['published', 'draft', 'review', 'approved', 'changes_requested'], to: 'draft', admin: true },
  archive: { from: ['published', 'draft', 'review', 'approved', 'changes_requested'], to: 'archived', admin: true },
  restore: { from: ['archived'], to: 'draft', admin: true },
};

function publishSnapshot(db, course, actorId) {
  const version = db.prepare('SELECT COALESCE(MAX(version),0)+1 AS version FROM course_versions WHERE course_id=?').get(course.id).version;
  db.prepare('INSERT INTO course_versions(course_id,version,draft_revision,snapshot,author_id) VALUES (?,?,?,?,?)')
    .run(course.id, version, course.draft_revision, course.draft, actorId);
  return version;
}

export function publishDue(db, now = Date.now()) {
  const pending = db.prepare("SELECT id FROM courses WHERE state='approved' AND scheduled_at <= ? ORDER BY scheduled_at LIMIT 25").all(now);
  for (const { id } of pending) {
    transaction(db, () => {
      const course = db.prepare("SELECT * FROM courses WHERE id=? AND state='approved' AND scheduled_at <= ?").get(id, now);
      if (!course) return;
      const issues = readiness(decode(course.draft));
      if (issues.length) {
        db.prepare('UPDATE courses SET scheduled_at=NULL,scheduled_by=NULL WHERE id=?').run(id);
        audit(db, id, course.scheduled_by, 'course.schedule_failed', { issues });
        return;
      }
      const version = publishSnapshot(db, course, course.scheduled_by);
      db.prepare("UPDATE courses SET state='published',published_version=?,scheduled_at=NULL,scheduled_by=NULL,updated_at=CURRENT_TIMESTAMP WHERE id=?").run(version, id);
      db.prepare("INSERT INTO course_reviews(course_id,actor_id,state,comment) VALUES (?,?,'published','Scheduled publication')").run(id, course.scheduled_by);
      audit(db, id, course.scheduled_by, 'course.published_on_schedule', { version });
    });
  }
}

export function studioRouter(db) {
  const router = Router();
  router.get('/courses', (req, res) => {
    assertAuthor(req.actor);
    const list = req.actor.role === 'admin'
      ? db.prepare('SELECT * FROM courses ORDER BY updated_at DESC, title LIMIT 250').all()
      : db.prepare('SELECT * FROM courses WHERE owner_id=? ORDER BY updated_at DESC, title LIMIT 250').all(req.actor.id);
    res.json(list.map(summary));
  });

  router.post('/courses', (req, res) => {
    assertAuthor(req.actor);
    const { title, sourceId, templateId, imported, importAssets } = input(z.object({
      title: courseTitle, sourceId: z.string().optional(), templateId: z.string().optional(), imported: z.unknown().optional(),
      importAssets: z.array(z.object({
        id: z.string().max(80), title: z.string().min(1).max(180),
        data: z.string().max(7_000_000).regex(/^[a-zA-Z0-9+/]+={0,2}$/),
      })).max(150).default([]),
    }), req.body);
    if ([sourceId, templateId, imported].filter(Boolean).length > 1 || (importAssets.length && !imported)) {
      throw new ApiError(422, 'Choose a single course creation method.');
    }
    let draft = emptyDraft(title);
    if (sourceId) draft = decode(ownedCourse(db, sourceId, req.actor).draft);
    if (templateId === 'standard-course') {
      const module = makeNode('module', 'Getting started');
      const lesson = makeNode('lesson', 'Course introduction', module.id, {
        objectives: ['Describe the purpose of the course.', 'Identify the skills to practise.'],
        blocks: [makeBlock('rich_text', { title: 'Welcome', text: 'Introduce the course and explain what learners will do.' })],
      });
      draft.nodes.push(module, lesson);
    } else if (templateId) {
      const template = db.prepare("SELECT payload FROM templates WHERE id=? AND owner_id=? AND kind='course'").get(templateId, req.actor.id);
      if (!template) throw new ApiError(404, 'Course template was not found.');
      draft = decode(template.payload);
    }
    if (imported) draft = input(draftSchema, imported);
    const assets = importMedia(importAssets, draft);
    if (assets.reduce((sum, item) => sum + item.data.byteLength, 0) > maxBackupMediaSize) throw new ApiError(413, 'Imported media exceed 15 MB.');
    Object.assign(draft.metadata, { title });
    res.status(201).json(createCourse(db, req.actor, draft, sourceId ? 'course.duplicated' : 'course.created', assets, sourceId));
  });

  router.get('/courses/:course', (req, res) => res.json(courseResult(ownedCourse(db, req.params.course, req.actor))));
  router.put('/courses/:course/draft', (req, res) => {
    const { revision, draft } = input(z.object({ revision: revisionNumber, draft: draftSchema }), req.body);
    res.json(transaction(db, () => applyDraft(db, ownedCourse(db, req.params.course, req.actor), req.actor, revision, draft)));
  });
  router.get('/courses/:course/history', (req, res) => {
    const { id } = ownedCourse(db, req.params.course, req.actor);
    res.json({
      revisions: db.prepare('SELECT revision,actor_id,created_at FROM draft_revisions WHERE course_id=? ORDER BY revision DESC LIMIT 80').all(id),
      versions: db.prepare('SELECT version,draft_revision,created_at FROM course_versions WHERE course_id=? ORDER BY version DESC LIMIT 80').all(id),
      reviews: db.prepare('SELECT r.state,r.comment,r.created_at,u.name FROM course_reviews r JOIN users u ON r.actor_id=u.id WHERE r.course_id=? ORDER BY r.id DESC LIMIT 80').all(id),
      audit: db.prepare('SELECT a.action,a.created_at,u.name FROM audit_log a JOIN users u ON a.actor_id=u.id WHERE course_id=? ORDER BY a.id DESC LIMIT 80').all(id),
    });
  });
  router.get('/courses/:course/history/:revision', (req, res) => {
    const { id } = ownedCourse(db, req.params.course, req.actor);
    const entry = db.prepare('SELECT snapshot FROM draft_revisions WHERE course_id=? AND revision=?').get(id, Number(req.params.revision));
    if (!entry) throw new ApiError(404, 'Revision was not found.');
    res.json(decode(entry.snapshot));
  });
  router.post('/courses/:course/rollback', (req, res) => {
    const { target, revision } = input(z.object({ target: revisionNumber, revision: revisionNumber }), req.body);
    res.json(transaction(db, () => {
      const course = ownedCourse(db, req.params.course, req.actor);
      const row = db.prepare('SELECT snapshot FROM draft_revisions WHERE course_id=? AND revision=?').get(course.id, target);
      if (!row) throw new ApiError(404, 'Revision was not found.');
      return applyDraft(db, course, req.actor, revision, input(draftSchema, decode(row.snapshot)), 'draft.restored');
    }));
  });
  router.post('/courses/:course/workflow', (req, res) => {
    const { action, revision, comment } = input(z.object({
      action: z.enum(Object.keys(transitions)), revision: revisionNumber, comment: z.string().max(4000).default(''),
    }), req.body);
    res.json(transaction(db, () => {
      const course = ownedCourse(db, req.params.course, req.actor);
      const step = transitions[action];
      if (step.admin && req.actor.role !== 'admin') throw new ApiError(403, 'An administrator must perform this action.');
      if (course.draft_revision !== revision || !step.from.includes(course.state)) throw new ApiError(409, 'The course changed. Reload and try again.');
      let published = course.published_version;
      if (['publish', 'approve', 'submit'].includes(action)) {
        const issues = readiness(decode(course.draft));
        if (issues.length) throw new ApiError(422, issues[0], issues);
      }
      if (action === 'publish') published = publishSnapshot(db, course, req.actor.id);
      if (['archive', 'unpublish'].includes(action)) published = null;
      db.prepare('UPDATE courses SET state=?,published_version=?,scheduled_at=NULL,scheduled_by=NULL,updated_at=CURRENT_TIMESTAMP WHERE id=?').run(step.to, published, course.id);
      db.prepare('INSERT INTO course_reviews(course_id,actor_id,state,comment) VALUES (?,?,?,?)').run(course.id, req.actor.id, step.to, comment);
      audit(db, course.id, req.actor.id, `course.${action}`, { version: published });
      return courseResult(ownedCourse(db, course.id, req.actor));
    }));
  });

  router.put('/courses/:course/publish-schedule', (req, res) => {
    if (req.actor.role !== 'admin') throw new ApiError(403, 'An administrator must schedule publication.');
    const { revision, date } = input(z.object({
      revision: revisionNumber, date: z.iso.datetime({ offset: true }).nullable(),
    }), req.body);
    res.json(transaction(db, () => {
      const course = ownedCourse(db, req.params.course, req.actor);
      if (course.state !== 'approved' || course.draft_revision !== revision) throw new ApiError(409, 'Approve the current draft before scheduling publication.');
      if (date && Date.parse(date) <= Date.now()) throw new ApiError(422, 'Choose a future publication time.');
      if (date) {
        const issues = readiness(decode(course.draft));
        if (issues.length) throw new ApiError(422, issues[0], issues);
      }
      db.prepare('UPDATE courses SET scheduled_at=?,scheduled_by=? WHERE id=?')
        .run(date ? Date.parse(date) : null, date ? req.actor.id : null, course.id);
      audit(db, course.id, req.actor.id, date ? 'course.publish_scheduled' : 'course.publish_schedule_cancelled', { date });
      return courseResult(ownedCourse(db, course.id, req.actor));
    }));
  });

  router.get('/templates', (req, res) => {
    assertAuthor(req.actor);
    res.json([
      ...builtinLessons(),
      { id: 'standard-course', title: 'Standard teaching course', kind: 'course', builtin: true },
      ...db.prepare('SELECT id,kind,title,payload FROM templates WHERE owner_id=? ORDER BY created_at DESC LIMIT 100')
        .all(req.actor.id).map(row => ({ ...row, payload: decode(row.payload) })),
    ]);
  });
  router.post('/templates', (req, res) => {
    assertAuthor(req.actor);
    const { kind, title, payload } = input(z.object({ kind: z.enum(['block', 'lesson', 'course']), title: courseTitle, payload: z.unknown() }), req.body);
    const schemas = { block: blockSchema, lesson: nodeSchema.pick({ objectives: true, blocks: true }), course: draftSchema };
    const data = input(schemas[kind], payload);
    const id = newId();
    db.prepare('INSERT INTO templates(id,owner_id,kind,title,payload) VALUES (?,?,?,?,?)').run(id, req.actor.id, kind, title, encode(data));
    res.status(201).json({ id, kind, title, payload: data });
  });

  router.get('/question-banks', (req, res) => {
    assertAuthor(req.actor);
    const banks = db.prepare('SELECT id,title,category FROM question_banks WHERE owner_id=? ORDER BY title LIMIT 100').all(req.actor.id);
    const questions = db.prepare('SELECT payload FROM bank_questions WHERE bank_id=? ORDER BY created_at, rowid LIMIT 150');
    res.json(banks.map(bank => ({ ...bank, questions: questions.all(bank.id).map(({ payload }) => decode(payload)) })));
  });
  router.post('/question-banks', (req, res) => {
    assertAuthor(req.actor);
    const { title, category } = input(z.object({ title: courseTitle, category: z.string().trim().max(250).default('') }), req.body);
    const id = newId();
    db.prepare('INSERT INTO question_banks(id,owner_id,title,category) VALUES (?,?,?,?)').run(id, req.actor.id, title, category);
    res.status(201).json({ id, title, category, questions: [] });
  });
  router.post('/question-banks/:bank/questions', (req, res) => {
    assertAuthor(req.actor);
    const bank = db.prepare('SELECT id FROM question_banks WHERE id=? AND owner_id=?').get(req.params.bank, req.actor.id);
    if (!bank) throw new ApiError(404, 'Question bank was not found.');
    const { questions } = input(z.object({ questions: z.array(questionSchema).min(1).max(150) }), req.body);
    const results = transaction(db, () => {
      const count = db.prepare('SELECT COUNT(*) AS count FROM bank_questions WHERE bank_id=?').get(bank.id).count;
      if (count + questions.length > 150) throw new ApiError(422, 'This bank can hold up to 150 questions.');
      const insert = db.prepare('INSERT INTO bank_questions(id,bank_id,payload) VALUES (?,?,?)');
      return questions.map(question => {
        const item = { ...question, id: newId() };
        insert.run(item.id, bank.id, encode(item));
        return item;
      });
    });
    res.status(201).json(results);
  });
  router.get('/courses/:course/export', (req, res) => {
    const course = ownedCourse(db, req.params.course, req.actor);
    const draft = decode(course.draft);
    const assets = backupAssets(db, course.id, draft, maxBackupMediaSize).map(item => ({
      id: item.id, title: item.title, data: item.data.toString('base64'),
    }));
    res.attachment('course-studio-backup.json').json({ format: 'course-studio', version: 1, draft, assets });
  });
  return router;
}
