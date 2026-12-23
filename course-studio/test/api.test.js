import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { mkdir, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import { createStudioApp } from '../server/app.js';
import { openDatabase } from '../server/db.js';
import { lessonsMissingQuiz, parseReply, validateGeneration } from '../server/resources.js';
import { publishDue } from '../server/studio.js';
import { exportQuestions, importQuestions } from '../src/csv.js';
import { demoId, demoLessonId } from '../server/seed.js';
import { makeBlock, makeNode, newId } from '../src/model.js';

let app, db, server, base, directory, admin, learner, course;
let providerFailures = 0;
let busyReplies = 0;
let quizReplies = null;
const provider = {
  retryDelays: [1, 1, 1, 1],
  async generate(messages) {
    if (busyReplies > 0) { busyReplies--; throw new Error('AI provider returned 503: high demand'); }
    if (++providerFailures <= 3) throw new Error('Provider unavailable');
    const request = JSON.parse(messages[1].content);
    if (quizReplies) return { data: quizReplies.shift() ?? {}, inputTokens: 1, outputTokens: 1 };
    return {
      data: { title: 'Binary practice', lessons: [{
        title: 'Place value', objectives: ['Convert 101 to decimal.'],
        sources: request.passages.map(source => source.id).slice(0, 1),
        blocks: [{ type: 'binary_simulator', content: { initial: 5 } }],
      }] },
      inputTokens: 120, outputTokens: 42,
    };
  },
};

class Client {
  cookie = '';
  csrf = '';
  async request(path, method = 'GET', body, expected = 200, custom = {}) {
    const response = await fetch(base + '/api' + path, {
      method,
      headers: { Cookie: this.cookie, 'X-Studio-Request': '1', 'X-CSRF-Token': this.csrf, ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}), ...custom },
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });
    const cookie = response.headers.getSetCookie().find(value => value.startsWith('studio_session='));
    if (cookie) this.cookie = cookie.split(';')[0];
    const value = await response.json();
    if (value.csrf) this.csrf = value.csrf;
    assert.equal(response.status, expected, `${method} ${path}: ${JSON.stringify(value).slice(0, 450)}`);
    return value;
  }
}

before(async () => {
  directory = await mkdtemp(join(tmpdir(), 'studio-test-'));
  const options = { database: join(directory, 'test.sqlite'), demo: true, provider, staticFiles: false };
  ({ app, db } = createStudioApp(options));
  await new Promise((resolve, reject) => { server = app.listen(0, '127.0.0.1', error => error ? reject(error) : resolve()); });
  base = `http://127.0.0.1:${server.address().port}`;
  admin = new Client();
  await admin.request('/session');
  learner = new Client();
  await learner.request('/session');
  await learner.request('/session/demo', 'POST', { role: 'learner' });
});
after(async () => {
  if (server) await new Promise(resolve => server.close(resolve));
  db?.close();
  if (directory) await rm(directory, { recursive: true, force: true });
});

test('migrations create durable data and reopen without reseeding', async () => {
  assert.equal(db.prepare('SELECT COUNT(*) AS total FROM migrations').get().total, 8);
  const reopened = openDatabase(join(directory, 'test.sqlite'));
  assert.equal(reopened.prepare('SELECT title FROM courses WHERE id=?').get(demoId).title, 'ZIMSEC O-Level Computer Science');
  assert.equal(reopened.prepare('PRAGMA foreign_keys').get().foreign_keys, 1);
  assert.deepEqual(reopened.prepare('PRAGMA foreign_key_check').all(), []);
  reopened.close();
});

test('creates a course, module, lesson and ordered validated blocks', async () => {
  course = await admin.request('/courses', 'POST', { title: 'Digital Systems' }, 201);
  const module = makeNode('module', 'Representing values');
  const lesson = makeNode('lesson', 'Place values', module.id, {
    blocks: [
      makeBlock('rich_text', { title: 'Introduction', text: 'Read the digit positions.' }),
      makeBlock('binary_simulator', { initial: 13 }),
      makeBlock('heading', { text: 'Practice' }),
    ],
  });
  course.draft.nodes.push(module, lesson);
  course = await admin.request(`/courses/${course.id}/draft`, 'PUT', { draft: course.draft, revision: course.revision });
  assert.equal(course.revision, 2);
  const blocks = course.draft.nodes.at(-1).blocks;
  blocks.unshift(blocks.pop());
  blocks[1].content.text = 'Read the **bit positions**.';
  course = await admin.request(`/courses/${course.id}/draft`, 'PUT', { draft: course.draft, revision: course.revision });
  const latest = await admin.request(`/courses/${course.id}`);
  assert.deepEqual(latest.draft.nodes.at(-1).blocks.map(block => block.type), ['heading', 'rich_text', 'binary_simulator']);
  assert.equal(latest.draft.nodes.at(-1).blocks[1].content.text, 'Read the **bit positions**.');
});

test('detects optimistic save conflicts and invalid parent or content', async () => {
  const { id, draft, revision } = course;
  const outdated = structuredClone(draft);
  outdated.metadata.title = 'Conflicting title';
  await admin.request(`/courses/${id}/draft`, 'PUT', { draft: outdated, revision: revision - 1 }, 409);
  outdated.nodes[0].parentId = outdated.nodes[1].id;
  await admin.request(`/courses/${id}/draft`, 'PUT', { draft: outdated, revision }, 422);
  const invalid = structuredClone(draft);
  invalid.nodes[1].blocks.find(block => block.type === 'binary_simulator').content.initial = 256;
  await admin.request(`/courses/${id}/draft`, 'PUT', { draft: invalid, revision }, 422);
  assert.equal((await admin.request(`/courses/${id}`)).title, 'Digital Systems');
});

test('enforces role, ownership, login and CSRF boundaries', async () => {
  const instructor = new Client();
  await instructor.request('/session');
  await instructor.request('/session/demo', 'POST', { role: 'instructor' });
  assert.deepEqual(await instructor.request('/courses'), []);
  await instructor.request(`/courses/${course.id}`, 'GET', undefined, 404);
  await learner.request(`/courses/${course.id}`, 'GET', undefined, 403);
  await admin.request('/courses', 'POST', { title: 'Cross-site' }, 403, { 'X-CSRF-Token': '' });
  await learner.request(`/learn/${course.id}`, 'GET', undefined, 404);
  await admin.request('/session/login', 'POST', { email: 'sarah@example.test', password: 'wrong' }, 401);
  const created = await instructor.request('/courses', 'POST', { title: 'Instructor course' }, 201);
  created.draft.metadata.provisional = false;
  await instructor.request(`/courses/${created.id}/draft`, 'PUT', { revision: created.revision, draft: created.draft }, 403);
});

test('creates an assessment, publishes an approved snapshot and enrols the test learner', async () => {
  const lesson = course.draft.nodes.at(-1);
  const assessment = {
    id: newId(), title: 'Place value assessment', instructions: 'Select an answer and explain it.',
    duration: 10, attempts: 2, shuffleQuestions: true, shuffleAnswers: true, partialMarks: true,
    questions: [
      { id: 'value-q1', type: 'single', prompt: 'What is 101 in decimal?', options: ['4', '5'], answers: ['5'], marks: 2, penalty: 0, feedback: 'Add 4 and 1.' },
      { id: 'value-q2', type: 'essay', prompt: 'Explain the value of a bit.', options: [], answers: [], marks: 2, penalty: 0, feedback: '', rubric: 'One mark for a position and one for its place value.' },
    ],
  };
  lesson.completion = 'activity';
  lesson.blocks.push(makeBlock('quiz', { assessmentId: assessment.id }));
  course.draft.assessments.push(assessment);
  course = await admin.request(`/courses/${course.id}/draft`, 'PUT', { revision: course.revision, draft: course.draft });
  for (const action of ['submit', 'approve', 'publish']) {
    course = await admin.request(`/courses/${course.id}/workflow`, 'POST', { revision: course.revision, action });
  }
  assert.equal(course.publishedVersion, 1);
  await admin.request(`/courses/${course.id}/enroll`, 'POST', { email: 'learner@example.test' }, 201);
  await admin.request(`/courses/${course.id}/enroll`, 'POST', { email: 'learner@example.test' }, 201);
  assert.equal((await admin.request(`/courses/${course.id}/learners`)).learners.length, 1);
});

test('keeps the published snapshot stable and checks real learner completion and private notes', async () => {
  course.draft.nodes.at(-1).title = 'Updated place values';
  course = await admin.request(`/courses/${course.id}/draft`, 'PUT', { revision: course.revision, draft: course.draft });
  const path = `/learn/${course.id}`;
  const published = await learner.request(path);
  const lesson = published.nodes.at(-1);
  assert.equal(lesson.title, 'Place values');
  assert.equal(published.assessments[0].questions, undefined);
  assert.equal(published.assessments[0].questionCount, 2);
  const progress = `${path}/progress/${lesson.id}`;
  assert.equal((await learner.request(progress, 'PUT', {}))[0].completed, 0);
  await learner.request(progress, 'PUT', { complete: true }, 422);
  await learner.request(progress, 'PUT', { blockId: lesson.blocks.find(block => block.type === 'binary_simulator').id });
  assert.equal((await learner.request(progress, 'PUT', { complete: true }))[0].completed, 1);
  await learner.request(`${path}/notes/${lesson.id}`, 'PUT', { note: 'My private note', bookmarked: true });
  assert.equal((await learner.request(path)).notes[0].note, 'My private note');
  assert.equal((await admin.request(`/courses/${course.id}/learners`)).learners[0].completed, 1);
  for (const action of ['submit', 'approve', 'publish']) course = await admin.request(`/courses/${course.id}/workflow`, 'POST', { revision: course.revision, action });
  const republished = await learner.request(path);
  assert.equal(republished.nodes.at(-1).title, 'Updated place values');
  assert.equal(republished.progress[0].completed, 1);
});

test('protects keys, auto-marks objective answers and supports teacher marking', async () => {
  const path = `/learn/${course.id}`;
  const start = `${path}/assessments/${course.draft.assessments[0].id}/start`;
  const attempt = await learner.request(start, 'POST');
  const repeat = await learner.request(start, 'POST');
  assert.equal(attempt.id, repeat.id);
  assert.equal(attempt.questions[0].answers, undefined);
  assert.equal(attempt.questions[0].rubric, undefined);
  const submit = `${path}/attempts/${attempt.id}/submit`;
  const result = await learner.request(submit, 'POST', { answers: { 'value-q1': '5', 'value-q2': 'A bit has a binary place value.' } });
  assert.equal(result.score, 2);
  assert.equal(result.possible, 4);
  assert.equal(result.status, 'submitted');
  const mark = `/courses/${course.id}/attempts/${attempt.id}/mark`;
  await learner.request(mark, 'POST', { marks: {} }, 403);
  await admin.request(mark, 'POST', { marks: { 'value-q2': { score: 3, feedback: 'Too high' } } }, 422);
  const final = await admin.request(mark, 'POST', { marks: { 'value-q2': { score: 2, feedback: 'Good explanation.' } } });
  assert.equal(final.score, 4);
  assert.equal(final.status, 'graded');
  assert.equal((await learner.request(submit, 'POST', { answers: {} })).score, 4);
});

test('validates duplication, templates and JSON import/export across separate course IDs', async () => {
  const duplicate = await admin.request('/courses', 'POST', { title: 'Copy', sourceId: course.id }, 201);
  assert.notEqual(duplicate.id, course.id);
  assert.equal(duplicate.publishedVersion, null);
  assert.equal(duplicate.draft.assessments.length, 1);
  const bundle = await admin.request(`/courses/${course.id}/export`);
  const restored = await admin.request('/courses', 'POST', { title: 'Restored course', imported: bundle.draft }, 201);
  assert.deepEqual(restored.draft.assessments, course.draft.assessments);
  const template = await admin.request('/courses', 'POST', { title: 'New template course', templateId: 'standard-course' }, 201);
  assert.equal(template.draft.nodes.length, 2);
  const latest = await admin.request(`/courses/${course.id}/history`);
  assert.equal(latest.versions.length, 2);
  const restoredRevision = await admin.request(`/courses/${course.id}/rollback`, 'POST', { revision: course.revision, target: course.revision - 1 });
  assert.equal(restoredRevision.publishedVersion, 2);
  assert.equal(restoredRevision.draft.nodes.at(-1).title, 'Place values');
  course = restoredRevision;
});

test('stores reviewed syllabus mappings with references and rejects broken targets', async () => {
  const syllabus = { id: 'syllabus-example', title: 'Demonstrate binary conversion', code: '', topic: 'Number systems', source: 'Internal teaching plan, p. 1', official: false };
  const mapping = { id: newId(), competencyId: syllabus.id, nodeId: course.draft.nodes.at(-1).id, blockId: '', status: 'covered', review: 'approved', source: syllabus.source };
  const draft = structuredClone(course.draft);
  draft.competencies.push(syllabus);
  draft.mappings.push({ ...mapping, nodeId: 'missing' });
  await admin.request(`/courses/${course.id}/draft`, 'PUT', { revision: course.revision, draft }, 422);
  draft.mappings[0] = mapping;
  course = await admin.request(`/courses/${course.id}/draft`, 'PUT', { revision: course.revision, draft });
  assert.deepEqual(course.draft.mappings[0].source, syllabus.source);
});

test('validates media uploads and indexes scoped source text without exposing it to a learner', async () => {
  const path = `/courses/${course.id}`;
  const data = Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"></svg>').toString('base64');
  await admin.request(`${path}/assets`, 'POST', { title: 'image.svg', data }, 422);
  const png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aGd0AAAAASUVORK5CYII=';
  const asset = await admin.request(`${path}/assets`, 'POST', { title: 'pixel.png', data: png }, 201);
  await learner.request(asset.url.replace('/api', ''), 'GET', undefined, 404);
  await admin.request(`${path}/sources`, 'POST', { title: 'unsupported.docx', data }, 422);
  const source = await admin.request(`${path}/sources`, 'POST', { title: 'Teaching notes.txt', data: Buffer.from('A bit is a binary digit.\fThe digits in binary 101 represent 4, 0 and 1.').toString('base64') }, 201);
  assert.equal(source.chunkCount, 2);
  await learner.request(`${path}/sources`, 'GET', undefined, 403);
});

async function waitJob(path, id) {
  for (let tries = 0; tries < 25; tries++) {
    const job = (await admin.request(path)).find(item => item.id === id);
    if (['failed', 'completed', 'cancelled'].includes(job.status)) return job;
    await delay(25);
  }
  assert.fail('Generation job did not finish.');
}
test('recovers from provider failure and validates grounded, structured generation', async () => {
  const path = `/courses/${course.id}/ai`;
  const sources = await admin.request(`/courses/${course.id}/sources`);
  const body = { mode: 'course', subject: 'Binary conversion', modules: 2, lessons: 1, documents: sources.map(item => item.id) };
  const failed = await admin.request(path, 'POST', body, 202);
  assert.equal((await waitJob(path, failed.id)).status, 'failed');
  const retry = await admin.request(path, 'POST', body, 202);
  const success = await waitJob(path, retry.id);
  assert.equal(success.status, 'completed', success.error);
  assert.equal(success.modules_done, 2);
  assert.equal(success.input_tokens, 240);
  assert.match(success.result[0].lessons[0].blocks.at(-1).content.text, /Teaching notes.txt, page [12]/);
  assert.throws(() => validateGeneration({ title: 'Invalid', lessons: [{ title: 'Bad', objectives: [], sources: ['bogus'], blocks: [{ type: 'media', content: {} }] }] }, [], 1));
  assert.equal((await admin.request(`/courses/${course.id}`)).revision, course.revision);
  // A busy service is waited for; if it stays busy, the author is told so.
  busyReplies = 4;
  assert.equal((await waitJob(path, (await admin.request(path, 'POST', body, 202)).id)).status, 'completed');
  busyReplies = 5;
  const busy = await waitJob(path, (await admin.request(path, 'POST', body, 202)).id);
  assert.equal(busy.status, 'failed');
  assert.match(busy.error, /busy/);
});

test('asks again for a missing quiz, and warns when it never comes', async () => {
  const path = `/courses/${course.id}/ai`;
  const body = { mode: 'course', subject: 'Binary', modules: 1, lessons: 2, assessments: 'One quiz in each lesson.' };
  const quiz = { id: 'q1', title: 'Quiz', instructions: '', duration: 0, attempts: 3, shuffleQuestions: false, shuffleAnswers: false, partialMarks: false,
    questions: [{ id: 'a', type: 'single', prompt: '1 + 1?', options: ['1', '2'], answers: ['2'], marks: 1, penalty: 0, feedback: '', rubric: '' }] };
  const reply = (...quizzes) => ({ title: 'Module', lessons: quizzes.map((has, index) => ({ title: `Lesson ${index + 1}`, objectives: [], sources: [],
    blocks: [{ type: 'heading', content: { text: 'Hello' } }], assessments: has ? [quiz] : [] })) });
  const run = async replies => {
    quizReplies = replies;
    try { return await waitJob(path, (await admin.request(path, 'POST', body, 202)).id); } finally { quizReplies = null; }
  };
  const fixed = await run([reply(true, false), reply(true, true)]);
  assert.equal(fixed.status, 'completed', fixed.error);
  assert.equal(fixed.result[0].warning, undefined);
  assert.ok(fixed.result[0].lessons.every(lesson => lesson.blocks.at(-1).type === 'quiz'));
  const partial = await run([reply(false, false), reply(true, false), {}]);
  assert.equal(partial.status, 'completed', 'the best version is kept');
  assert.match(partial.result[0].warning, /for: Lesson 2\./);
  const module = quizzes => ({ lessons: quizzes.map((n, i) => ({ title: String(i), assessments: Array(n).fill(quiz) })) });
  const spec = (assessments, instructions = '') => ({ assessments, instructions });
  assert.deepEqual(lessonsMissingQuiz(spec(''), module([0])), []);
  assert.deepEqual(lessonsMissingQuiz(spec('None'), module([0])), []);
  assert.deepEqual(lessonsMissingQuiz(spec('A quiz at the end of the module'), module([0, 1])), []);
  assert.deepEqual(lessonsMissingQuiz(spec('A quiz at the end of the module'), module([0, 0])), ['0', '1']);
  assert.deepEqual(lessonsMissingQuiz(spec('', 'Generate an automatically marked quiz with feedback.'), module([0])), ['0']);
});

test('keeps a module when the model makes small mistakes', () => {
  assert.deepEqual(parseReply('{"a":[1,2,],"text":"keep, ] this",}'), { a: [1, 2], text: 'keep, ] this' });
  assert.throws(() => parseReply('{"a":'));
  const raw = { title: 'Weather', lessons: [{ title: 'Clouds', assessments: [{ id: 'broken' }], blocks: [
    { content: { title: 'Cumulus', text: 'Fluffy clouds.' } }, { content: { odd: 1 } }, null, { type: 'heading', content: { text: 'Rain' } }] }] };
  assert.throws(() => validateGeneration(raw, [], 1), 'a broken assessment is asked for again first');
  const { blocks, assessments } = validateGeneration(raw, [], 1, true).lessons[0];
  assert.deepEqual(blocks.map(block => block.type), ['rich_text', 'heading']);
  assert.equal(blocks[0].content.text, 'Fluffy clouds.');
  assert.deepEqual(assessments, []);
});

test('demo includes eleven working lessons across the requested eight provisional modules', async () => {
  const seeded = await learner.request(`/learn/${demoId}`);
  assert.equal(seeded.nodes.filter(node => node.kind === 'module').length, 8);
  assert.equal(seeded.nodes.filter(node => node.kind === 'lesson').length, 11);
  assert.equal(seeded.metadata.provisional, true);
  assert.equal(seeded.nodes.find(node => node.id === demoLessonId).blocks[2].type, 'binary_simulator');
});

test('copies uploaded media on duplicate and round-trips media through a JSON backup', async () => {
  const media = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aGd0AAAAASUVORK5CYII=';
  const { url } = await admin.request(`/courses/${course.id}/assets`, 'POST', { title: 'backup.png', data: media }, 201);
  course.draft.nodes.at(-1).blocks.push(makeBlock('image', { url, alt: 'Sample', caption: 'Sample pixel' }));
  course = await admin.request(`/courses/${course.id}/draft`, 'PUT', { revision: course.revision, draft: course.draft });
  const bundle = await admin.request(`/courses/${course.id}/export`);
  assert.equal(bundle.assets.length, 1);
  assert.equal(bundle.assets[0].data, media);
  const duplicate = await admin.request('/courses', 'POST', { title: 'Media duplicate', sourceId: course.id }, 201);
  const restored = await admin.request('/courses', 'POST', { title: 'Media restore', imported: bundle.draft, importAssets: bundle.assets }, 201);
  const assetUrls = [duplicate, restored].map(item => item.draft.nodes.at(-1).blocks.at(-1).content.url);
  assert.equal(new Set([url, ...assetUrls]).size, 3);
  for (const target of assetUrls) {
    const response = await fetch(base + target, { headers: { Cookie: admin.cookie } });
    assert.equal(response.headers.get('content-type'), 'image/png');
    assert.equal(Buffer.from(await response.arrayBuffer()).toString('base64'), media);
  }
  await admin.request('/courses', 'POST', { title: 'Corrupt', imported: bundle.draft, importAssets: [{ ...bundle.assets[0], data: 'eA==' }] }, 422);
});

function examplePdf() {
  const content = 'BT /F1 12 Tf 42 740 Td (Binary tutorial) Tj ET';
  const objects = [
    '<< /Type /Catalog /Pages 2 0 R >>',
    '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    `<< /Length ${content.length} >>
stream
${content}
endstream`,
  ];
  let file = '%PDF-1.4\n';
  const offsets = objects.map((object, index) => {
    const offset = file.length;
    file += `${index + 1} 0 obj
${object}
endobj
`;
    return offset;
  });
  const cross = file.length;
  file += `xref
0 6
0000000000 65535 f 
${offsets.map(offset => String(offset).padStart(10, '0') + ' 00000 n ').join('\n')}
trailer
<< /Root 1 0 R /Size 6 >>
startxref
${cross}
%%EOF
`;
  return Buffer.from(file).toString('base64');
}

test('extracts text from a real PDF and a DOCX archive without accepting arbitrary formats', async () => {
  const pdf = await admin.request('/import/document', 'POST', { title: 'notes.pdf', data: examplePdf() });
  assert.deepEqual(pdf.sections, [{ text: 'Binary tutorial', number: 1 }]);
  const docx = join(directory, 'lesson.docx');
  const word = join(directory, 'word');
  await mkdir(word, { recursive: true });
  await writeFile(join(word, 'document.xml'), '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Binary &amp; logic</w:t></w:r></w:p></w:body></w:document>');
  await promisify(execFile)('zip', ['-q', docx, 'word/document.xml'], { cwd: directory });
  const extracted = await admin.request('/import/document', 'POST', { title: 'lesson.docx', data: (await readFile(docx)).toString('base64') });
  assert.deepEqual(extracted.sections, [{ text: 'Binary & logic', number: 1 }]);
  assert.equal(extracted.locator, 'section');
});

test('schedules approved publication, invalidates a schedule on edit and publishes once', async () => {
  const created = await admin.request('/courses', 'POST', { title: 'Scheduled release', templateId: 'standard-course' }, 201);
  const path = `/courses/${created.id}`;
  for (const action of ['submit', 'approve']) await admin.request(`${path}/workflow`, 'POST', { revision: created.revision, action });
  const date = new Date(Date.now() + 90_000).toISOString();
  const initialSchedule = await admin.request(`${path}/publish-schedule`, 'PUT', { revision: created.revision, date });
  assert.equal(initialSchedule.scheduledAt, date);
  publishDue(db, Date.parse(date) - 1);
  assert.equal((await admin.request(path)).publishedVersion, null);

  created.draft.metadata.description = 'Adjustment after approval';
  const updated = await admin.request(`${path}/draft`, 'PUT', { revision: created.revision, draft: created.draft });
  assert.equal(updated.scheduledAt, null);
  assert.equal(updated.state, 'draft');
  for (const action of ['submit', 'approve']) await admin.request(`${path}/workflow`, 'POST', { revision: updated.revision, action });
  await admin.request(`${path}/publish-schedule`, 'PUT', { revision: updated.revision, date });
  publishDue(db, Date.parse(date));
  publishDue(db, Date.parse(date));
  const published = await admin.request(path);
  assert.equal(published.state, 'published');
  assert.equal(published.publishedVersion, 1);
  assert.equal(published.scheduledAt, null);
});

test('keeps reusable question banks private and accepts quoted CSV records', async () => {
  const question = { ...course.draft.assessments[0].questions[0], prompt: 'What is 101, in decimal?', feedback: 'Use place value.\n"Add the active digits."' };
  const imported = importQuestions(exportQuestions([question]));
  assert.equal(imported[0].prompt, question.prompt);
  assert.equal(imported[0].feedback, question.feedback);
  const bank = await admin.request('/question-banks', 'POST', { title: 'Computing questions', category: 'Digital systems' }, 201);
  await admin.request(`/question-banks/${bank.id}/questions`, 'POST', { questions: imported }, 201);
  assert.equal((await admin.request('/question-banks'))[0].questions[0].answers[0], '5');
  await learner.request('/question-banks', 'GET', undefined, 403);
  const instructor = new Client();
  await instructor.request('/session');
  await instructor.request('/session/demo', 'POST', { role: 'instructor' });
  await instructor.request(`/question-banks/${bank.id}/questions`, 'POST', { questions: imported }, 404);
});

test('issues scoped certificates only after the learner completes all published lessons', async () => {
  let created = await admin.request('/courses', 'POST', { title: 'Certificate course', templateId: 'standard-course' }, 201);
  const path = `/courses/${created.id}`;
  created.draft.metadata.certificate = true;
  created = await admin.request(`${path}/draft`, 'PUT', { revision: created.revision, draft: created.draft });
  for (const action of ['submit', 'approve', 'publish']) created = await admin.request(`${path}/workflow`, 'POST', { revision: created.revision, action });
  await admin.request(`${path}/enroll`, 'POST', { email: 'learner@example.test' }, 201);
  const learnerPath = `/learn/${created.id}`;
  await learner.request(`${learnerPath}/certificate`, 'POST', undefined, 409);
  await learner.request(`${learnerPath}/progress/${created.draft.nodes.at(-1).id}`, 'PUT', { complete: true });
  const certificate = await learner.request(`${learnerPath}/certificate`, 'POST');
  assert.equal(certificate.learner_name, 'Tariro Ncube');
  assert.equal(certificate.course_title, 'Certificate course');
  assert.equal((await learner.request(`${learnerPath}/certificate`, 'POST')).id, certificate.id);
});

test('validates AI-generated marking keys and assigns safe local assessment references', () => {
  const assessment = course.draft.assessments[0];
  const raw = {
    title: 'Place value module', lessons: [{
      title: 'Place value practice', objectives: ['Convert binary to decimal.'], sources: [],
      assessments: [assessment], blocks: [{ type: 'quiz', content: { assessmentId: assessment.id } }],
    }],
  };
  const result = validateGeneration(raw, [], 1);
  assert.equal(result.lessons[0].blocks[0].content.assessmentId, result.lessons[0].assessments[0].id);
  assert.notEqual(result.lessons[0].assessments[0].id, assessment.id);
  const invalid = structuredClone(raw);
  invalid.lessons[0].blocks[0].content.assessmentId = 'unrelated';
  // A lone assessment is linked even when the model gets its ID wrong.
  const repaired = validateGeneration(invalid, [], 1);
  assert.equal(repaired.lessons[0].blocks[0].content.assessmentId, repaired.lessons[0].assessments[0].id);
});
