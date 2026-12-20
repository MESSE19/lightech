import { z } from 'zod';

const string = z.string().max(16000);
const short = z.string().trim().max(250);
const id = z.string().max(80).regex(/^[a-zA-Z0-9_-]+$/);
const number = z.number().finite();
const label = short.min(1);
const list = z.array(string).max(100);
const inlineRichNode = z.discriminatedUnion('type', [
  z.object({ type: z.literal('text'), text: string.min(1), marks: z.array(z.object({ type: z.enum(['bold', 'italic', 'strike', 'code', 'underline']) })).max(5).optional() }),
  z.object({ type: z.literal('hardBreak') }),
]);
const paragraph = z.object({ type: z.literal('paragraph'), content: z.array(inlineRichNode).max(1000).optional() });
const listItem = z.object({ type: z.literal('listItem'), content: z.array(paragraph).min(1).max(20) });
const richDocument = z.object({
  type: z.literal('doc'),
  content: z.array(z.discriminatedUnion('type', [
    paragraph,
    z.object({ type: z.literal('heading'), attrs: z.object({ level: z.union([z.literal(2), z.literal(3)]) }), content: z.array(inlineRichNode).max(1000).optional() }),
    z.object({ type: z.literal('blockquote'), content: z.array(paragraph).max(100) }),
    z.object({ type: z.literal('bulletList'), content: z.array(listItem).max(100) }),
    z.object({ type: z.literal('orderedList'), attrs: z.object({ start: z.int().min(1).max(10000) }).optional(), content: z.array(listItem).max(100) }),
    z.object({ type: z.literal('horizontalRule') }),
    z.object({ type: z.literal('codeBlock'), content: z.array(z.object({ type: z.literal('text'), text: string })).max(100).optional() }),
  ])).max(250),
}).refine(value => JSON.stringify(value).length <= 180_000, 'Rich text is too large for one block.');
const url = z.string().max(2000).refine(value => {
  if (!value) return true;
  if (/^\/api\/assets\/[a-zA-Z0-9_-]+$/.test(value)) return true;
  try { return ['https:', 'http:'].includes(new URL(value).protocol); } catch { return false; }
}, 'Use an HTTP or HTTPS URL.');

export const difficulty = ['Early learner', 'Beginner', 'Intermediate', 'Advanced', 'Examination-focused', 'Special educational support'];
export const kinds = ['section', 'module', 'topic', 'subtopic', 'lesson', 'activity', 'assessment'];
export const allowedChildren = {
  course: ['section', 'module'],
  section: ['module', 'topic', 'lesson'],
  module: ['topic', 'lesson', 'activity', 'assessment'],
  topic: ['subtopic', 'lesson', 'activity', 'assessment'],
  subtopic: ['lesson', 'activity', 'assessment'],
  lesson: ['activity', 'assessment'],
  activity: [],
  assessment: [],
};

export const config = {
  rich_text: z.object({ title: short, text: string, document: richDocument.optional() }),
  heading: z.object({ text: short }),
  learning_objectives: z.object({ items: list }),
  checklist: z.object({ title: short, items: list }),
  callout: z.object({ title: short, text: string, tone: z.enum(['info', 'tip', 'warning', 'definition']) }),
  worked_example: z.object({ title: short, prompt: string, steps: list }),
  image: z.object({ url, alt: short, caption: short }),
  media: z.object({ url, title: short, mediaType: z.enum(['video', 'audio', 'document', 'link']), transcript: string }),
  accordion: z.object({ title: short, sections: z.array(z.object({ title: label, text: string })).max(40) }),
  table: z.object({ caption: short, headers: z.array(short).min(1).max(12), rows: z.array(z.array(short).max(12)).max(80) }),
  flashcards: z.object({ cards: z.array(z.object({ front: label, back: string.min(1) })).max(40) }),
  binary_simulator: z.object({ initial: z.int().min(0).max(255) }),
  logic_gate: z.object({ gate: z.enum(['AND', 'OR', 'XOR', 'NAND', 'NOR', 'XNOR', 'NOT']) }),
  topology: z.object({ topology: z.enum(['Star', 'Ring', 'Bus', 'Mesh']) }),
  ordering: z.object({ title: short, prompt: string, items: z.array(label).min(2).max(20) }),
  matching: z.object({ title: short, pairs: z.array(z.object({ left: label, right: label })).min(2).max(20) }),
  fill_blank: z.object({ prompt: string, answers: z.array(label).min(1).max(20) }),
  programming: z.object({ title: short, prompt: string, starter: string, expectedOutput: short }),
  data_filter: z.object({ title: short, prompt: string, columns: z.array(label).min(1).max(10), rows: z.array(z.array(short).max(10)).max(60), expected: z.array(z.int().min(0)).max(60) }),
  graph: z.object({ title: short, slope: number.min(-100).max(100), intercept: number.min(-100).max(100) }),
  quiz: z.object({ assessmentId: z.union([id, z.literal('')]) }),
  rubric: z.object({ title: short, criteria: z.array(z.object({ criterion: label, description: string, marks: z.int().min(1).max(100) })).max(30) }),
  divider: z.object({}),
};

export const blockSchema = z.object({
  id, type: z.string(),
  schemaVersion: z.literal(1),
  hidden: z.boolean(),
  locked: z.boolean(),
  width: z.enum(['full', 'narrow']).default('full'),
  status: z.enum(['draft', 'ready']).default('ready'),
  content: z.unknown(),
}).superRefine((block, ctx) => {
  const schema = Object.hasOwn(config, block.type) ? config[block.type] : undefined;
  if (!schema?.safeParse(block.content).success) ctx.addIssue({ code: 'custom', path: ['content'], message: 'Invalid block type or content.' });
}).transform(block => ({ ...block, content: config[block.type].parse(block.content) }));

export const questionSchema = z.object({
  id, type: z.enum(['single', 'multiple', 'true_false', 'short', 'essay']),
  prompt: label, options: z.array(short).max(12), answers: z.array(short).max(12),
  marks: number.positive().max(100), penalty: number.min(0).max(100),
  feedback: string, difficulty: z.enum(difficulty).default('Beginner'),
  rubric: string.default(''),
}).superRefine((item, ctx) => {
  const objective = ['single', 'multiple', 'true_false'].includes(item.type);
  const invalid = item.type === 'essay' ? false : !item.answers.length || item.answers.some(answer => !answer.trim()) ||
    (objective && (item.options.length < 2 || item.options.some(option => !option) || item.answers.some(answer => !item.options.includes(answer)))) ||
    (['single', 'true_false'].includes(item.type) && item.answers.length !== 1);
  if (invalid || new Set(item.options).size !== item.options.length || new Set(item.answers).size !== item.answers.length) ctx.addIssue({ code: 'custom', message: 'Question choices and answer keys must be distinct and valid.' });
});

export const assessmentSchema = z.object({
  id, title: label, instructions: string,
  duration: z.int().min(0).max(720), attempts: z.int().min(1).max(30),
  shuffleQuestions: z.boolean(), shuffleAnswers: z.boolean(), partialMarks: z.boolean(),
  opensAt: z.iso.datetime({ offset: true }).or(z.literal('')).default(''),
  closesAt: z.iso.datetime({ offset: true }).or(z.literal('')).default(''),
  questions: z.array(questionSchema).min(1).max(150),
}).refine(item => !item.opensAt || !item.closesAt || Date.parse(item.opensAt) < Date.parse(item.closesAt), 'Assessment closing time must follow its opening time.');

export const metadataSchema = z.object({
  title: label, subtitle: short, description: string, subject: short, category: short, board: short,
  country: short, curriculum: short, grade: short, academicYear: short, instructor: short,
  language: short, difficulty: z.enum(difficulty), duration: short, outcomes: list, requirements: list,
  access: z.enum(['free', 'paid']), enrollment: z.enum(['restricted', 'open']), certificate: z.boolean(),
  thumbnail: url, cover: url, seoTitle: short, seoDescription: short, provisional: z.boolean(),
});

export const nodeSchema = z.object({
  id, parentId: id.nullable(), kind: z.enum(kinds), title: label, description: string,
  difficulty: z.enum(difficulty), minutes: z.int().min(0).max(1440),
  objectives: list, prerequisiteIds: z.array(id).max(100),
  visibility: z.enum(['visible', 'hidden']), completion: z.enum(['manual', 'activity', 'assessment']),
  releaseAt: z.iso.datetime({ offset: true }).or(z.literal('')).default(''),
  blocks: z.array(blockSchema).max(150),
});

export const competencySchema = z.object({
  id, title: label, code: short, topic: short, source: short, official: z.boolean(),
});
export const mappingSchema = z.object({
  id, competencyId: id, nodeId: id, blockId: id.or(z.literal('')), questionId: id.or(z.literal('')).default(''),
  status: z.enum(['partial', 'covered', 'assessed']),
  review: z.enum(['pending', 'approved', 'rejected']), source: short,
});

function acyclic(items, parents) {
  const marks = new Map();
  function visit(item) {
    if (marks.get(item.id) === 1) return false;
    if (marks.get(item.id) === 2) return true;
    marks.set(item.id, 1);
    if (!parents(item).every(visit)) return false;
    marks.set(item.id, 2);
    return true;
  }
  return items.every(visit);
}

export const draftSchema = z.object({
  metadata: metadataSchema,
  nodes: z.array(nodeSchema).max(400),
  assessments: z.array(assessmentSchema).max(100),
  competencies: z.array(competencySchema).max(500).default([]),
  mappings: z.array(mappingSchema).max(1500).default([]),
}).superRefine((draft, ctx) => {
  const nodes = new Map(draft.nodes.map(node => [node.id, node]));
  const assessments = new Map(draft.assessments.map(item => [item.id, item]));
  const competencies = new Set(draft.competencies.map(item => item.id));
  const questions = new Set(draft.assessments.flatMap(item => item.questions.map(q => q.id)));
  const blocks = draft.nodes.flatMap(node => node.blocks);
  const duplicateIds = [draft.nodes, draft.assessments, draft.competencies, draft.mappings, blocks, draft.assessments.flatMap(item => item.questions)]
    .some(items => new Set(items.map(item => item.id)).size !== items.length);
  function fail(message) { ctx.addIssue({ code: 'custom', message }); }
  if (duplicateIds) fail('Identifiers must be unique.');
  if (draft.nodes.some(node => {
    const parent = node.parentId ? nodes.get(node.parentId)?.kind : 'course';
    return !allowedChildren[parent]?.includes(node.kind) ||
      node.prerequisiteIds.some(prerequisite => !nodes.has(prerequisite) || !isLearnable(nodes.get(prerequisite)));
  })) fail('Invalid curriculum hierarchy or prerequisite.');
  else if (!acyclic(draft.nodes, node => node.parentId ? [nodes.get(node.parentId)] : []) ||
           !acyclic(draft.nodes, node => node.prerequisiteIds.map(key => nodes.get(key)))) fail('Curriculum and prerequisites must be acyclic.');
  if (blocks.some(block => block.type === 'quiz' && block.content.assessmentId && !assessments.has(block.content.assessmentId))) fail('A quiz references an unavailable assessment.');
  if (draft.mappings.some(item => !competencies.has(item.competencyId) || !nodes.has(item.nodeId) ||
    (item.blockId && !nodes.get(item.nodeId).blocks.some(block => block.id === item.blockId)) ||
    (item.questionId && !questions.has(item.questionId)))) fail('A syllabus mapping references unavailable content.');
});

export function newId() { return globalThis.crypto.randomUUID(); }
export function isLearnable(node) { return !!node && ['lesson', 'activity', 'assessment'].includes(node.kind); }
export function makeBlock(type, content) {
  return { id: newId(), type, schemaVersion: 1, hidden: false, locked: false, width: 'full', status: 'ready', content };
}
export function makeNode(kind, title, parentId = null, props = {}) {
  return { id: newId(), parentId, kind, title, description: '', difficulty: 'Beginner', minutes: 25, objectives: [], prerequisiteIds: [], visibility: 'visible', completion: 'manual', releaseAt: '', blocks: [], ...props };
}
export function makeMetadata(title) {
  return { title, subtitle: '', description: '', subject: '', category: '', board: '', country: '', curriculum: '', grade: '', academicYear: '', instructor: '', language: 'English', difficulty: 'Beginner', duration: '', outcomes: [], requirements: [], access: 'free', enrollment: 'restricted', certificate: false, thumbnail: '', cover: '', seoTitle: '', seoDescription: '', provisional: true };
}

export function emptyDraft(title) {
  return { metadata: makeMetadata(title), nodes: [], assessments: [], competencies: [], mappings: [] };
}

export function readiness(draft) {
  const visible = new Set();
  function available(node) {
    return node.visibility === 'visible' && (!node.parentId || available(draft.nodes.find(item => item.id === node.parentId)));
  }
  for (const node of draft.nodes.filter(available)) visible.add(node.id);
  const lessons = draft.nodes.filter(node => isLearnable(node) && visible.has(node.id));
  function blocks(node) { return node.blocks.filter(block => !block.hidden && block.status === 'ready'); }
  const issues = [];
  if (!lessons.length) issues.push('Add at least one visible lesson.');
  for (const node of lessons) {
    const content = blocks(node);
    if (!content.length) issues.push(`${node.title} needs at least one visible, ready block.`);
    if (node.completion === 'activity' && !content.some(block => ['checklist', 'flashcards', 'binary_simulator', 'logic_gate', 'topology', 'ordering', 'matching', 'fill_blank', 'programming', 'data_filter', 'graph'].includes(block.type))) issues.push(`${node.title} needs an interactive activity.`);
    if (content.some(block => block.type === 'quiz' && !block.content.assessmentId)) issues.push(`Link the quiz in ${node.title} to an assessment.`);
    if (node.completion === 'assessment' && !content.some(block => block.type === 'quiz' && block.content.assessmentId)) issues.push(`${node.title} needs a linked assessment.`);
    if (node.prerequisiteIds.some(key => !visible.has(key))) issues.push(`${node.title} has a hidden prerequisite.`);
  }
  return issues;
}
