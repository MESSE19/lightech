import { Router } from 'express';
import { randomInt } from 'node:crypto';
import { z } from 'zod';
import { isLearnable, newId } from '../src/model.js';
import { grade, totals } from '../src/grading.js';
import { decode, encode, transaction } from './db.js';
import { ApiError, audit, input, ownedCourse } from './studio.js';

const activityTypes = ['checklist', 'flashcards', 'binary_simulator', 'logic_gate', 'topology', 'ordering', 'matching', 'fill_blank', 'programming', 'data_filter', 'graph'];
const safeAssessment = item => ({
  id: item.id, title: item.title, instructions: item.instructions,
  duration: item.duration, attempts: item.attempts, questionCount: item.questions.length, opensAt: item.opensAt, closesAt: item.closesAt,
});

export function publishedCourse(db, courseId, actor) {
  const row = db.prepare(`SELECT c.id,c.published_version,v.snapshot
    FROM courses c JOIN course_versions v ON c.id=v.course_id AND c.published_version=v.version
    JOIN enrollments e ON c.id=e.course_id WHERE c.id=? AND e.learner_id=? AND c.state!='archived'`).get(courseId, actor.id);
  if (!row || actor.role !== 'learner') throw new ApiError(404, 'Enrolled course was not found.');
  const draft = decode(row.snapshot);
  const nodesById = new Map(draft.nodes.map(node => [node.id, node]));
  const visible = node => node.visibility === 'visible' && (!node.releaseAt || Date.parse(node.releaseAt) <= Date.now()) &&
    (!node.parentId || visible(nodesById.get(node.parentId)));
  draft.nodes = draft.nodes.filter(visible).map(node => ({ ...node, blocks: node.blocks.filter(block => !block.hidden && block.status === 'ready') }));
  return { ...row, draft };
}
function progressFor(db, id, learner) {
  return db.prepare('SELECT node_id,completed,seen_at FROM lesson_progress WHERE course_id=? AND learner_id=? ORDER BY seen_at DESC, rowid DESC').all(id, learner);
}
function learnerNode(course, nodeId, progress) {
  const node = course.draft.nodes.find(item => item.id === nodeId && isLearnable(item));
  if (!node) throw new ApiError(404, 'Lesson was not found.');
  if (node.prerequisiteIds.some(id => !progress.some(row => row.node_id === id && row.completed))) throw new ApiError(403, 'Complete the prerequisite lessons first.');
  return node;
}
function updateProgress(db, course, actor, node, completed) {
  db.prepare(`INSERT INTO lesson_progress(course_id,learner_id,node_id,completed) VALUES (?,?,?,?)
    ON CONFLICT(course_id,learner_id,node_id) DO UPDATE SET completed=MAX(completed,excluded.completed), seen_at=CURRENT_TIMESTAMP`)
    .run(course.id, actor.id, node.id, Number(completed));
}
function shuffle(items) {
  const values = [...items];
  for (let i = values.length - 1; i > 0; i--) {
    const target = randomInt(i + 1);
    [values[i], values[target]] = [values[target], values[i]];
  }
  return values;
}
function resultFrom(attempt) {
  return { id: attempt.id, status: attempt.status, score: attempt.score, possible: attempt.possible, feedback: attempt.feedback ? decode(attempt.feedback) : [] };
}

function assertAssessmentTime(item, now) {
  if (item.opensAt && now < Date.parse(item.opensAt)) throw new ApiError(409, 'This assessment has not opened.');
  if (item.closesAt && now > Date.parse(item.closesAt)) throw new ApiError(409, 'This assessment has closed.');
}
function availableAssessment(course, id, progress) {
  const assessment = course.draft.assessments.find(item => item.id === id);
  const linked = course.draft.nodes.filter(node => isLearnable(node) && node.blocks.some(block => block.type === 'quiz' && block.content.assessmentId === id));
  if (!assessment || !linked.length) throw new ApiError(404, 'Assessment was not found.');
  if (!linked.some(node => node.prerequisiteIds.every(key => progress.some(row => row.node_id === key && row.completed)))) throw new ApiError(403, 'Complete the prerequisite lessons first.');
  return assessment;
}

export function learningRouter(db) {
  const router = Router();
  router.get('/learn', (req, res) => {
    if (req.actor.role !== 'learner') throw new ApiError(403, 'Learner access is required.');
    const courses = db.prepare(`SELECT c.id,v.snapshot FROM courses c JOIN enrollments e ON e.course_id=c.id
      JOIN course_versions v ON c.id=v.course_id AND c.published_version=v.version WHERE e.learner_id=? ORDER BY c.title LIMIT 250`).all(req.actor.id);
    res.json(courses.map(row => ({ id: row.id, title: decode(row.snapshot).metadata.title })));
  });

  router.get('/learn/:course', (req, res) => {
    const course = publishedCourse(db, req.params.course, req.actor);
    const progress = progressFor(db, course.id, req.actor.id);
    const complete = new Set(progress.filter(row => row.completed).map(row => row.node_id));
    const nodes = course.draft.nodes.map(node => node.prerequisiteIds.every(id => complete.has(id)) ? node : { ...node, blocks: [], locked: true });
    res.json({
      id: course.id, version: course.published_version, metadata: course.draft.metadata, nodes,
      assessments: course.draft.assessments.filter(item => nodes.some(node => node.blocks.some(block => block.type === 'quiz' && block.content.assessmentId === item.id))).map(safeAssessment),
      progress, notes: db.prepare('SELECT node_id,note,bookmarked FROM learner_notes WHERE course_id=? AND learner_id=?').all(course.id, req.actor.id),
      grades: db.prepare("SELECT id,assessment_id,score,possible,status,submitted_at FROM assessment_attempts WHERE course_id=? AND learner_id=? AND status IN ('submitted','graded') ORDER BY submitted_at DESC").all(course.id, req.actor.id),
    });
  });

  router.post('/learn/:course/certificate', (req, res) => {
    res.json(transaction(db, () => {
      const course = publishedCourse(db, req.params.course, req.actor);
      const draft = decode(course.snapshot);
      if (!draft.metadata.certificate) throw new ApiError(404, 'Certificates are not enabled for this course.');
      const nodesById = new Map(draft.nodes.map(node => [node.id, node]));
      const visible = node => node.visibility === 'visible' && (!node.parentId || visible(nodesById.get(node.parentId)));
      const required = draft.nodes.filter(node => visible(node) && isLearnable(node));
      const completed = new Set(progressFor(db, course.id, req.actor.id).filter(row => row.completed).map(row => row.node_id));
      if (!required.length || required.some(node => !completed.has(node.id))) throw new ApiError(409, 'Complete all required lessons to receive a certificate.');
      db.prepare(`INSERT OR IGNORE INTO course_certificates(id,course_id,learner_id,version,learner_name,course_title)
        VALUES (?,?,?,?,?,?)`).run(newId(), course.id, req.actor.id, course.published_version, req.actor.name, draft.metadata.title);
      return db.prepare('SELECT id,version,learner_name,course_title,issued_at FROM course_certificates WHERE course_id=? AND learner_id=? AND version=?')
        .get(course.id, req.actor.id, course.published_version);
    }));
  });

  router.put('/learn/:course/progress/:node', (req, res) => {
    const body = input(z.object({ complete: z.boolean().default(false), blockId: z.string().max(80).optional() }), req.body);
    res.json(transaction(db, () => {
      const course = publishedCourse(db, req.params.course, req.actor);
      const progress = progressFor(db, course.id, req.actor.id);
      const node = learnerNode(course, req.params.node, progress);
      if (body.blockId) {
        const block = node.blocks.find(item => item.id === body.blockId);
        if (!block || !activityTypes.includes(block.type)) throw new ApiError(422, 'This block is not a completable activity.');
        db.prepare('INSERT OR IGNORE INTO learner_activity(course_id,learner_id,node_id,block_id) VALUES (?,?,?,?)')
          .run(course.id, req.actor.id, node.id, body.blockId);
      }
      if (body.complete && node.completion === 'activity' && !db.prepare('SELECT 1 FROM learner_activity WHERE course_id=? AND learner_id=? AND node_id=?').get(course.id, req.actor.id, node.id)) throw new ApiError(422, 'Complete an interactive activity first.');
      if (body.complete && node.completion === 'assessment') {
        const ids = node.blocks.filter(block => block.type === 'quiz').map(block => block.content.assessmentId);
        const completed = db.prepare("SELECT assessment_id FROM assessment_attempts WHERE course_id=? AND learner_id=? AND status='graded'").all(course.id, req.actor.id);
        if (!completed.some(row => ids.includes(row.assessment_id))) throw new ApiError(422, 'Finish a linked assessment first.');
      }
      updateProgress(db, course, req.actor, node, body.complete);
      return progressFor(db, course.id, req.actor.id);
    }));
  });

  router.put('/learn/:course/notes/:node', (req, res) => {
    const course = publishedCourse(db, req.params.course, req.actor);
    const node = learnerNode(course, req.params.node, progressFor(db, course.id, req.actor.id));
    const { note, bookmarked } = input(z.object({ note: z.string().max(16000), bookmarked: z.boolean() }), req.body);
    db.prepare(`INSERT INTO learner_notes(course_id,learner_id,node_id,note,bookmarked) VALUES (?,?,?,?,?)
      ON CONFLICT(course_id,learner_id,node_id) DO UPDATE SET note=excluded.note,bookmarked=excluded.bookmarked`)
      .run(course.id, req.actor.id, node.id, note, Number(bookmarked));
    res.json({ node_id: node.id, note, bookmarked: Number(bookmarked) });
  });

  router.post('/learn/:course/assessments/:assessment/start', (req, res) => {
    res.json(transaction(db, () => {
      const course = publishedCourse(db, req.params.course, req.actor);
      const assessment = availableAssessment(course, req.params.assessment, progressFor(db, course.id, req.actor.id));
      const now = Date.now();
      assertAssessmentTime(assessment, now);
      const attempts = db.prepare('SELECT * FROM assessment_attempts WHERE course_id=? AND learner_id=? AND assessment_id=? ORDER BY started_at DESC').all(course.id, req.actor.id, assessment.id);
      let active = attempts.find(attempt => attempt.status === 'started' && (!attempt.expires_at || now < attempt.expires_at));
      let definition = assessment;
      if (active && active.version !== course.published_version) {
        const row = db.prepare('SELECT snapshot FROM course_versions WHERE course_id=? AND version=?').get(course.id, active.version);
        definition = decode(row.snapshot).assessments.find(item => item.id === active.assessment_id);
      }
      if (!active) {
        if (attempts.length >= assessment.attempts) throw new ApiError(409, 'The attempt limit has been reached.');
        for (const attempt of attempts.filter(item => item.status === 'started')) db.prepare("UPDATE assessment_attempts SET status='expired' WHERE id=?").run(attempt.id);
        const ordered = assessment.shuffleQuestions ? shuffle(assessment.questions) : assessment.questions;
        const layout = ordered.map(item => ({ id: item.id, options: assessment.shuffleAnswers ? shuffle(item.options) : item.options }));
        const timeLimit = assessment.duration ? now + assessment.duration * 60_000 : null;
        const closing = assessment.closesAt ? Date.parse(assessment.closesAt) : null;
        const deadline = timeLimit && closing ? Math.min(timeLimit, closing) : timeLimit || closing;
        const id = newId();
        db.prepare("INSERT INTO assessment_attempts(id,course_id,learner_id,assessment_id,version,layout,status,started_at,expires_at) VALUES (?,?,?,?,?,?,'started',?,?)")
          .run(id, course.id, req.actor.id, assessment.id, course.published_version, encode(layout), now, deadline);
        active = { id, layout: encode(layout), expires_at: deadline };
      }
      const questions = decode(active.layout).map(layout => {
        const item = definition.questions.find(question => question.id === layout.id);
        return { id: item.id, type: item.type, prompt: item.prompt, marks: item.marks, options: layout.options };
      });
      return { id: active.id, assessment: safeAssessment(definition), questions, deadline: active.expires_at };
    }));
  });

  router.post('/learn/:course/attempts/:attempt/submit', (req, res) => {
    const { answers } = input(z.object({ answers: z.record(z.string().max(80), z.union([z.string().max(12000), z.array(z.string().max(250)).max(12)])) }), req.body);
    const outcome = transaction(db, () => {
      const course = publishedCourse(db, req.params.course, req.actor);
      const attempt = db.prepare('SELECT * FROM assessment_attempts WHERE id=? AND course_id=? AND learner_id=?').get(req.params.attempt, course.id, req.actor.id);
      if (!attempt) throw new ApiError(404, 'Attempt was not found.');
      if (['submitted', 'graded'].includes(attempt.status)) return resultFrom(attempt);
      if (attempt.status === 'expired' || (attempt.expires_at && Date.now() > attempt.expires_at)) {
        db.prepare("UPDATE assessment_attempts SET status='expired' WHERE id=?").run(attempt.id);
        return { status: 'expired' };
      }
      const row = db.prepare('SELECT snapshot FROM course_versions WHERE course_id=? AND version=?').get(course.id, attempt.version);
      const assessment = decode(row.snapshot).assessments.find(item => item.id === attempt.assessment_id);
      const selections = Object.fromEntries(assessment.questions.filter(item => Object.hasOwn(answers, item.id)).map(item => [item.id, answers[item.id]]));
      const feedback = grade(assessment, selections);
      const { score, possible, status } = totals(feedback);
      db.prepare('UPDATE assessment_attempts SET answers=?,feedback=?,score=?,possible=?,status=?,submitted_at=? WHERE id=?')
        .run(encode(selections), encode(feedback), score, possible, status, Date.now(), attempt.id);
      return { id: attempt.id, status, score, possible, feedback };
    });
    if (outcome.status === 'expired') throw new ApiError(409, 'This assessment attempt has expired.');
    res.json(outcome);
  });

  router.get('/courses/:course/learners', (req, res) => {
    const { id } = ownedCourse(db, req.params.course, req.actor);
    const learners = db.prepare(`SELECT u.id,u.name,u.email,COUNT(CASE WHEN p.completed=1 THEN 1 END) AS completed
      FROM enrollments e JOIN users u ON e.learner_id=u.id LEFT JOIN lesson_progress p ON p.learner_id=u.id AND p.course_id=e.course_id
      WHERE e.course_id=? GROUP BY u.id ORDER BY u.name LIMIT 250`).all(id);
    const grades = db.prepare(`SELECT a.id,a.learner_id,a.assessment_id,a.score,a.possible,a.status,a.submitted_at,u.name
      FROM assessment_attempts a JOIN users u ON a.learner_id=u.id WHERE a.course_id=? AND a.status IN ('submitted','graded')
      ORDER BY a.submitted_at DESC LIMIT 250`).all(id);
    res.json({ learners, grades });
  });

  router.post('/courses/:course/enroll', (req, res) => {
    const course = ownedCourse(db, req.params.course, req.actor);
    const { email } = input(z.object({ email: z.email().max(250) }), req.body);
    const learner = db.prepare("SELECT id,name,email FROM users WHERE email=? AND role='learner'").get(email);
    if (!learner) throw new ApiError(404, 'No learner account has that email.');
    transaction(db, () => {
      const inserted = db.prepare('INSERT OR IGNORE INTO enrollments(course_id,learner_id) VALUES (?,?)').run(course.id, learner.id);
      if (inserted.changes) audit(db, course.id, req.actor.id, 'learner.enrolled', { learnerId: learner.id });
    });
    res.status(201).json(learner);
  });

  router.get('/courses/:course/attempts/:attempt', (req, res) => {
    const course = ownedCourse(db, req.params.course, req.actor);
    const attempt = db.prepare("SELECT * FROM assessment_attempts WHERE id=? AND course_id=? AND status IN ('submitted','graded')").get(req.params.attempt, course.id);
    if (!attempt) throw new ApiError(404, 'Submitted attempt was not found.');
    const row = db.prepare('SELECT snapshot FROM course_versions WHERE course_id=? AND version=?').get(course.id, attempt.version);
    const assessment = decode(row.snapshot).assessments.find(item => item.id === attempt.assessment_id);
    res.json({ ...resultFrom(attempt), assessment, answers: decode(attempt.answers) });
  });

  router.post('/courses/:course/attempts/:attempt/mark', (req, res) => {
    const { marks } = input(z.object({ marks: z.record(z.string().max(80), z.object({ score: z.number().finite().min(0), feedback: z.string().max(12000) })) }), req.body);
    res.json(transaction(db, () => {
      const course = ownedCourse(db, req.params.course, req.actor);
      const attempt = db.prepare("SELECT * FROM assessment_attempts WHERE id=? AND course_id=? AND status IN ('submitted','graded')").get(req.params.attempt, course.id);
      if (!attempt) throw new ApiError(404, 'Submitted attempt was not found.');
      const row = db.prepare('SELECT snapshot FROM course_versions WHERE course_id=? AND version=?').get(course.id, attempt.version);
      const assessment = decode(row.snapshot).assessments.find(item => item.id === attempt.assessment_id);
      const result = decode(attempt.feedback);
      for (const item of result) {
        const mark = marks[item.id];
        if (assessment.questions.find(question => question.id === item.id).type !== 'essay' || !mark) continue;
        if (mark.score > item.possible) throw new ApiError(422, 'Marks exceed the available points.');
        item.marks = mark.score;
        item.feedback = mark.feedback;
      }
      const outcome = totals(result);
      db.prepare('UPDATE assessment_attempts SET feedback=?,score=?,status=? WHERE id=?')
        .run(encode(result), outcome.score, outcome.status, attempt.id);
      audit(db, course.id, req.actor.id, 'assessment.marked', { attemptId: attempt.id });
      return { ...outcome, feedback: result };
    }));
  });
  return router;
}
