import { useEffect, useState } from 'react';
import {
  ArrowDown, ArrowRight, ArrowUp, BookCopy, BookOpen, Check, ChevronRight, ClipboardList, Copy, Download,
  FileText, Layers3, Plus, Search, Sparkles, Target, Trash2, Upload,
} from 'lucide-react';
import { api } from './api.js';
import { exportQuestions, importQuestions } from './csv.js';
import { BlockForm, BlockRenderer, registry } from './blocks.jsx';
import { allowedChildren, assessmentSchema, difficulty, draftSchema, emptyDraft, isLearnable, makeBlock, makeNode, newId, readiness } from './model.js';
import { Button, ErrorMessage, Field, IconButton, Loading, Modal, Select, filePayload } from './ui.jsx';
import { nodePath } from './studio.jsx';

const cap = value => value.replace(/^./, letter => letter.toUpperCase());
const endpoint = ctx => `/courses/${ctx.course.id}`;

function useFetch(path) {
  const [value, setValue] = useState(null);
  const [error, setError] = useState('');
  const [retry, setRetry] = useState(0);
  useEffect(() => {
    let live = true;
    api(path).then(result => { if (live) { setValue(result); setError(''); } })
      .catch(failure => { if (live) setError(failure.message); });
    return () => { live = false; };
  }, [path, retry]);
  return { value, setValue, error, refresh: () => setRetry(retry + 1) };
}

export function StudioDialog({ name, detail = {}, ctx, close, open, courses, onCreate }) {
  const props = { ctx, detail, close, open };
  switch (name) {
    case 'create': return <CreateCourse close={close} courses={courses} onCreate={onCreate} />;
    case 'add-node': return <AddNode {...props} />;
    case 'node-actions': return <NodeActions {...props} />;
    case 'delete-node': return <DeleteNode {...props} />;
    case 'add-block': return <AddBlock {...props} />;
    case 'edit-block': return <EditBlock key={detail.blockId} {...props} />;
    case 'delete-block': return <DeleteBlock {...props} />;
    case 'duplicate-block': {
      const block = ctx.node?.blocks.find(item => item.id === detail.blockId);
      return <Modal title="Duplicate block" close={close}><p>Create an editable copy of this block in the current lesson.</p>
        <div className="modal-actions"><Button onClick={close}>Cancel</Button><Button variant="primary" icon={Copy} onClick={() => { ctx.addBlock(block.type, block); ctx.notify('Block duplicated'); }}>Duplicate</Button></div></Modal>;
    }
    case 'publish': return <Publish {...props} />;
    case 'history': return <CourseHistory {...props} />;
    case 'recovery': return <Recovery {...props} />;
    case 'settings': return <CourseSettings {...props} />;
    case 'save-template': return <SaveTemplate {...props} />;
    case 'templates': return <Templates {...props} />;
    case 'assessment': return <AssessmentStudio {...props} />;
    case 'question-banks': return <QuestionBanks {...props} />;
    case 'learners': return <Learners {...props} />;
    case 'mark': return <MarkAttempt {...props} />;
    case 'coverage': return <Coverage {...props} />;
    case 'ai': return <AIStudio {...props} />;
    case 'transfer': return <Transfer {...props} />;
    default: return null;
  }
}

function CreateCourse({ courses, close, onCreate }) {
  const [mode, setMode] = useState('scratch');
  const [title, setTitle] = useState('');
  const [source, setSource] = useState('');
  const [file, setFile] = useState(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const templates = useFetch('/templates');
  const methods = [['scratch', 'From scratch', FileText], ['template', 'Use a template', Layers3], ['duplicate', 'Duplicate course', BookCopy], ['import', 'Import a file', Upload], ['ai', 'Generate with AI', Sparkles]];
  async function create(event) {
    event.preventDefault();
    setError(''); setBusy(true);
    try {
      const body = { title };
      if (mode === 'duplicate') body.sourceId = source;
      if (mode === 'template') body.templateId = source;
      if (mode === 'import') {
        const imported = await readImport(file, title);
        body.imported = imported.draft;
        body.importAssets = imported.assets;
      }
      onCreate(await api('/courses', 'POST', body), mode === 'ai' ? 'ai' : null);
    } catch (failure) { setError(failure.message); } finally { setBusy(false); }
  }
  return <Modal title="Create a course" description="Choose how you want to start." close={close} wide>
    <form className="form-stack" onSubmit={create}>
      <div className="creation-methods">{methods.map(([id, label, Icon]) => <button type="button" key={id} aria-pressed={id === mode} onClick={() => { setMode(id); setSource(''); }}><Icon size={19} />{label}</button>)}</div>
      <Field label="Course title"><input autoFocus required maxLength={250} placeholder="e.g. Introduction to Computer Science" value={title} onChange={event => setTitle(event.target.value)} /></Field>
      {mode === 'duplicate' && <Field label="Source course"><Select required value={source} onChange={event => setSource(event.target.value)}><option value="">Select a course</option>{courses.map(item => <option key={item.id} value={item.id}>{item.title}</option>)}</Select></Field>}
      {mode === 'template' && <Field label="Course template"><Select required value={source} onChange={event => setSource(event.target.value)}><option value="">Select a template</option>{templates.value?.filter(item => item.kind === 'course').map(item => <option key={item.id} value={item.id}>{item.title}</option>)}</Select></Field>}
      {mode === 'import' && <Field label="Course file" hint="Use a Course Studio JSON backup, text PDF, DOCX, Markdown or plain text."><input required type="file" accept=".json,.pdf,.docx,.md,.txt" onChange={event => setFile(event.target.files[0])} /></Field>}
      <ErrorMessage>{error || (mode === 'template' ? templates.error : '')}</ErrorMessage>
      <div className="modal-actions"><Button onClick={close}>Cancel</Button><Button type="submit" icon={ArrowRight} variant="primary" disabled={busy}>{busy ? 'Creating…' : 'Create course'}</Button></div>
    </form>
  </Modal>;
}

function AddNode({ ctx, detail, close }) {
  const parent = ctx.draft.nodes.find(item => item.id === detail.parentId);
  const kinds = allowedChildren[parent?.kind || 'course'];
  const [kind, setKind] = useState(kinds.includes('module') ? 'module' : kinds.includes('lesson') ? 'lesson' : kinds[0]);
  const [title, setTitle] = useState('');
  return <Modal title="Add curriculum item" description={parent ? `Add an item inside ${parent.title}.` : 'Organise your course into sections and modules.'} close={close}>
    {kinds.length ? <form className="form-stack" onSubmit={event => {
      event.preventDefault();
      if (!title.trim()) return;
      const node = makeNode(kind, title.trim(), parent?.id || null);
      ctx.edit(draft => { draft.nodes.push(node); return draft; });
      ctx.select(node.id); close();
    }}>
      <Field label="Item type"><Select value={kind} onChange={event => setKind(event.target.value)}>{kinds.map(item => <option key={item} value={item}>{cap(item)}</option>)}</Select></Field>
      <Field label={`${cap(kind)} title`}><input required autoFocus maxLength={250} placeholder={`Name your ${kind}`} value={title} onChange={event => setTitle(event.target.value)} /></Field>
      <div className="modal-actions"><Button onClick={close}>Cancel</Button><Button type="submit" variant="primary" icon={Plus}>Add {kind}</Button></div>
    </form> : <p>This curriculum item cannot contain other items.</p>}
  </Modal>;
}
function descendants(nodes, id) {
  const keys = new Set([id]);
  for (const node of nodes) if (nodePath(node, nodes).some(item => item.id === id)) keys.add(node.id);
  return keys;
}
function NodeActions({ ctx, detail, close, open }) {
  const node = ctx.draft.nodes.find(item => item.id === detail.nodeId);
  const [title, setTitle] = useState(node.title);
  const [parent, setParent] = useState(node.parentId || '');
  const keys = descendants(ctx.draft.nodes, node.id);
  const parents = ctx.draft.nodes.filter(item => !keys.has(item.id) && allowedChildren[item.kind].includes(node.kind));
  const siblings = ctx.draft.nodes.filter(item => item.parentId === node.parentId);
  const index = siblings.findIndex(item => item.id === node.id);
  function shift(delta) {
    ctx.edit(draft => {
      const from = draft.nodes.findIndex(item => item.id === node.id);
      const target = draft.nodes.findIndex(item => item.id === siblings[index + delta].id);
      [draft.nodes[from], draft.nodes[target]] = [draft.nodes[target], draft.nodes[from]];
      return draft;
    });
    close();
  }
  function duplicate() {
    const ids = new Map([...keys].map(key => [key, newId()]));
    const copy = ctx.draft.nodes.filter(item => keys.has(item.id)).map(item => ({
      ...structuredClone(item), id: ids.get(item.id), parentId: ids.get(item.parentId) || item.parentId,
      title: item.id === node.id ? `${item.title.slice(0, 245)} copy` : item.title,
      prerequisiteIds: item.prerequisiteIds.map(id => ids.get(id) || id),
      blocks: item.blocks.map(block => ({ ...structuredClone(block), id: newId() })),
    }));
    ctx.edit(draft => { draft.nodes.push(...copy); return draft; }); ctx.select(ids.get(node.id)); close();
  }
  return <Modal title={node.title} description="Manage this curriculum item." close={close}>
    <form className="form-stack" onSubmit={event => {
      event.preventDefault(); if (title.trim()) { ctx.updateNode({ title: title.trim(), parentId: parent || null }, node.id); close(); }
    }}>
      <Field label="Title"><input required maxLength={250} value={title} onChange={event => setTitle(event.target.value)} /></Field>
      <Field label="Move to"><Select value={parent} onChange={event => setParent(event.target.value)}>{allowedChildren.course.includes(node.kind) && <option value="">Top level</option>}{parents.map(item => <option key={item.id} value={item.id}>{item.title}</option>)}</Select></Field>
      <div className="compact-actions"><Button icon={ArrowUp} disabled={index <= 0} onClick={() => shift(-1)}>Move up</Button><Button icon={ArrowDown} disabled={index === siblings.length - 1} onClick={() => shift(1)}>Move down</Button></div>
      <div className="menu-list">
        {!!allowedChildren[node.kind].length && <button type="button" onClick={() => open('add-node', { parentId: node.id })}><Plus size={17} /> Add child item <ChevronRight size={15} /></button>}
        <button type="button" onClick={duplicate}><Copy size={17} /> Duplicate item <ChevronRight size={15} /></button>
        {isLearnable(node) && <button type="button" onClick={() => open('save-template', { kind: 'lesson', payload: { blocks: node.blocks, objectives: node.objectives } })}><Layers3 size={17} /> Save lesson as template <ChevronRight size={15} /></button>}
        <button type="button" className="danger" onClick={() => open('delete-node', { nodeId: node.id })}><Trash2 size={17} /> Delete item <ChevronRight size={15} /></button>
      </div>
      <div className="modal-actions"><Button onClick={close}>Close</Button><Button variant="primary" type="submit">Save changes</Button></div>
    </form>
  </Modal>;
}
function DeleteNode({ ctx, detail, close }) {
  const node = ctx.draft.nodes.find(item => item.id === detail.nodeId);
  const keys = descendants(ctx.draft.nodes, node.id);
  return <Modal title="Delete curriculum item?" description={`${node.title}${keys.size > 1 ? ` and ${keys.size - 1} nested item(s)` : ''} will be removed from the draft.`} close={close}>
    <div className="modal-actions"><Button onClick={close}>Cancel</Button><Button variant="destructive" icon={Trash2} onClick={() => {
      ctx.edit(draft => {
        draft.nodes = draft.nodes.filter(item => !keys.has(item.id));
        for (const item of draft.nodes) item.prerequisiteIds = item.prerequisiteIds.filter(key => !keys.has(key));
        draft.mappings = draft.mappings.filter(item => !keys.has(item.nodeId));
        return draft;
      });
      if (keys.has(ctx.node?.id)) ctx.select(node.parentId || '');
      close();
    }}>Delete item</Button></div>
  </Modal>;
}

function AddBlock({ ctx, close }) {
  const [search, setSearch] = useState('');
  const templates = useFetch('/templates');
  const visible = Object.entries(registry).filter(([, item]) => `${item.label} ${item.group}`.toLowerCase().includes(search.toLowerCase()));
  const groups = [...new Set(visible.map(([, item]) => item.group))];
  const saved = templates.value?.filter(item => item.kind === 'block' && item.title.toLowerCase().includes(search.toLowerCase())) || [];
  return <Modal title="Add a block" description="Choose a content block for this lesson." close={close} wide>
    <div className="search-control library-search"><Search size={16} /><input autoFocus aria-label="Search blocks" placeholder="Search blocks…" value={search} onChange={event => setSearch(event.target.value)} /></div>
    {groups.map(group => <section className="library-group" key={group}><h3>{group}</h3><div className="block-library">{visible.filter(([, item]) => item.group === group).map(([id, { label, icon: Icon }]) => <button key={id} onClick={() => ctx.addBlock(id)}><span><Icon size={18} /></span>{label}</button>)}</div></section>)}
    {!!saved.length && <section className="library-group"><h3>Saved blocks</h3><div className="block-library">{saved.map(item => <button key={item.id} onClick={() => ctx.addBlock(item.payload.type, item.payload)}><span><Layers3 size={18} /></span>{item.title}</button>)}</div></section>}
    {!groups.length && !saved.length && <p className="panel-empty">No blocks match your search.</p>}
  </Modal>;
}
function EditBlock({ ctx, detail, close }) {
  const block = ctx.node?.blocks.find(item => item.id === detail.blockId);
  const [content, setContent] = useState(block?.content);
  const [error, setError] = useState('');
  if (!block) return null;
  const candidate = { ...block, content };
  return <Modal title={`Edit ${registry[block.type].label.toLowerCase()}`} close={close} wide>
    <BlockForm block={candidate} onChange={setContent} assessments={ctx.draft.assessments} upload={file => api(`${endpoint(ctx)}/assets`, 'POST', file)} />
    <ErrorMessage>{error}</ErrorMessage><div className="modal-actions"><Button onClick={close}>Cancel</Button><Button variant="primary" disabled={block.locked} onClick={() => {
      const next = structuredClone(ctx.draft);
      next.nodes.find(item => item.id === ctx.node.id).blocks.find(item => item.id === block.id).content = content;
      if (!draftSchema.safeParse(next).success) { setError('Review the content fields. Required values must be filled in and URLs must be valid.'); return; }
      ctx.updateBlock(block.id, { content }); close();
    }}>Save block</Button></div>
  </Modal>;
}
function DeleteBlock({ ctx, detail, close }) {
  return <Modal title="Delete this block?" description="The block will be removed from the working draft." close={close}><div className="modal-actions">
    <Button onClick={close}>Cancel</Button><Button icon={Trash2} variant="destructive" onClick={() => {
      ctx.edit(draft => {
        const node = draft.nodes.find(item => item.id === ctx.node.id);
        node.blocks = node.blocks.filter(block => block.id !== detail.blockId);
        draft.mappings = draft.mappings.filter(mapping => mapping.blockId !== detail.blockId);
        return draft;
      });
      close();
    }}>Delete block</Button></div></Modal>;
}

function Publish({ ctx, close }) {
  const [comment, setComment] = useState('');
  const [date, setDate] = useState(localTime(ctx.course.scheduledAt));
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const issues = readiness(ctx.draft);
  const admin = ctx.user.role === 'admin';
  const { state, publishedVersion } = ctx.course;
  const actions = state === 'draft' || state === 'changes_requested' ? [['submit', 'Submit for review']]
    : state === 'review' && admin ? [['request_changes', 'Request changes'], ['approve', 'Approve']]
    : state === 'approved' && admin ? [['publish', 'Publish course']]
    : state === 'archived' && admin ? [['restore', 'Restore to draft']] : [];
  async function perform(action) {
    if (['archive', 'unpublish'].includes(action) && !confirm(`${cap(action)} this course? Learners will lose access until it is published again.`)) return;
    setError(''); setBusy(true);
    try {
      const saved = await ctx.saveNow();
      const result = await api(`${endpoint(ctx)}/workflow`, 'POST', { action, revision: saved.revision, comment });
      ctx.accept(result);
      ctx.notify(action === 'publish' ? `Course published as version ${result.publishedVersion}` : `Course status updated`);
      setComment('');
    } catch (failure) { setError(failure.message); } finally { setBusy(false); }
  }
  async function schedule(cancel = false) {
    setError(''); setBusy(true);
    try {
      const saved = await ctx.saveNow();
      const next = await api(`${endpoint(ctx)}/publish-schedule`, 'PUT', { revision: saved.revision, date: cancel ? null : new Date(date).toISOString() });
      ctx.accept(next);
      setDate(localTime(next.scheduledAt));
      ctx.notify(cancel ? 'Publication schedule cancelled' : 'Publication scheduled');
    } catch (failure) { setError(failure.message); } finally { setBusy(false); }
  }
  return <Modal title="Publishing workflow" description={publishedVersion ? `Learners currently have access to version ${publishedVersion}.` : 'Submit your draft for review before publishing.'} close={close}>
    <ol className="workflow-steps">{[['draft', 'Draft'], ['review', 'Review'], ['approved', 'Approved'], ['published', 'Published']].map(([value, label]) => <li key={value} className={(state === value || state === 'changes_requested' && value === 'draft') ? 'current' : ''}>{label}</li>)}</ol>
    {issues.length ? <div className="readiness blocked"><strong>Resolve before publishing</strong><ul>{issues.map(issue => <li key={issue}>{issue}</li>)}</ul></div> : <div className="readiness ready"><Check size={17} /> Readiness checks passed</div>}
    {['draft', 'review', 'changes_requested', 'approved'].includes(state) && <Field label="Reviewer comment"><textarea rows={3} value={comment} onChange={event => setComment(event.target.value)} placeholder="Optional context for the review" /></Field>}
    {state === 'review' && !admin && <p>Waiting for an administrator to review this course.</p>}
    {admin && state === 'approved' && <details open={!!ctx.course.scheduledAt}>
      <summary>Schedule publication</summary>
      {ctx.course.scheduledAt && <p>Scheduled for {new Date(ctx.course.scheduledAt).toLocaleString()}.</p>}
      <div className="inline-form"><Field label="Publication date"><input type="datetime-local" value={date} onChange={event => setDate(event.target.value)} /></Field><Button disabled={!date || busy} onClick={() => schedule()}>Schedule</Button></div>
      {ctx.course.scheduledAt && <Button onClick={() => schedule(true)} disabled={busy}>Cancel schedule</Button>}
    </details>}
    <ErrorMessage>{error}</ErrorMessage>
    <div className="modal-actions"><Button onClick={close}>Close</Button>
      {admin && publishedVersion && <Button onClick={() => perform('unpublish')} disabled={busy}>Unpublish</Button>}
      {admin && state !== 'archived' && <Button onClick={() => perform('archive')} disabled={busy}>Archive</Button>}
      {actions.map(([key, label], index) => <Button key={key} variant={index === actions.length - 1 ? 'primary' : 'secondary'} disabled={busy || (issues.length > 0 && ['submit', 'approve', 'publish'].includes(key))} onClick={() => perform(key)}>{label}</Button>)}
    </div>
  </Modal>;
}
function Recovery({ ctx, close }) {
  const [error, setError] = useState('');
  async function act(local) {
    try { await ctx.model.reload(local); close(); } catch (failure) { setError(failure.message); }
  }
  return <Modal title="Recover your working draft" description="A newer copy is stored on the server. Choose which copy to open. Keeping your local draft will save it as a new revision." close={close}><ErrorMessage>{error}</ErrorMessage>
    <div className="modal-actions"><Button onClick={close}>Cancel</Button><Button onClick={() => act(false)}>Load server copy</Button><Button variant="primary" onClick={() => act(true)}>Keep local draft</Button></div></Modal>;
}
function CourseHistory({ ctx, close }) {
  const data = useFetch(`${endpoint(ctx)}/history`);
  const [selection, setSelection] = useState(null);
  const [error, setError] = useState('');
  async function compare(revision) {
    try { setSelection({ revision, draft: await api(`${endpoint(ctx)}/history/${revision}`) }); }
    catch (failure) { setError(failure.message); }
  }
  return <Modal title="Version history" close={close} wide>
    <ErrorMessage>{data.error || error}</ErrorMessage>
    {!data.value ? <Loading /> : <>
      {selection && <div className="revision-callout"><strong>Revision {selection.revision} · {selection.draft.metadata.title}</strong>
        <p>{selection.draft.nodes.length} curriculum items, {selection.draft.nodes.reduce((total, node) => total + node.blocks.length, 0)} blocks and {selection.draft.assessments.length} assessments.</p>
        <p>{ctx.draft.nodes.filter(node => JSON.stringify(node) !== JSON.stringify(selection.draft.nodes.find(item => item.id === node.id))).length} current items differ from this revision.</p>
        <Button onClick={async () => {
          try {
            const current = await ctx.saveNow();
            ctx.accept(await api(`${endpoint(ctx)}/rollback`, 'POST', { target: selection.revision, revision: current.revision }));
            ctx.notify('Draft revision restored'); close();
          } catch (failure) { setError(failure.message); }
        }}>Restore as new draft revision</Button>
      </div>}
      <h3>Draft revisions</h3><div className="history-list">{data.value.revisions.map(item => <button key={item.revision} onClick={() => compare(item.revision)}><strong>Revision {item.revision}</strong><span>{item.created_at} UTC</span><ChevronRight size={15} /></button>)}</div>
      {!!data.value.versions.length && <><h3>Published versions</h3><div className="history-list">{data.value.versions.map(item => <button key={item.version} onClick={() => compare(item.draft_revision)}><strong>Version {item.version}</strong><span>{item.created_at} UTC</span><ChevronRight size={15} /></button>)}</div></>}
      {!!data.value.reviews.length && <><h3>Review activity</h3>{data.value.reviews.map((item, index) => <p key={index}><strong>{item.name}</strong> · {item.state.replaceAll('_', ' ')}{item.comment ? ` · ${item.comment}` : ''}</p>)}</>}
      {!!data.value.audit.length && <details><summary>Audit log</summary>{data.value.audit.map((item, index) => <p key={index}>{item.name} · {item.action} · {item.created_at} UTC</p>)}</details>}
    </>}
  </Modal>;
}

function CourseSettings({ ctx, close, open }) {
  const [metadata, setMetadata] = useState(ctx.draft.metadata);
  const [error, setError] = useState('');
  const fields = [
    ['title', 'Course title'], ['subtitle', 'Subtitle'], ['subject', 'Subject'], ['category', 'Category'],
    ['board', 'Examination board'], ['country', 'Country'], ['curriculum', 'Curriculum version'], ['grade', 'Grade or form'],
    ['academicYear', 'Academic year'], ['instructor', 'Instructor'], ['language', 'Language'], ['duration', 'Course duration'],
    ['thumbnail', 'Thumbnail URL'], ['cover', 'Cover image URL'], ['seoTitle', 'SEO title'], ['seoDescription', 'SEO description'],
  ];
  const set = (key, value) => setMetadata(current => ({ ...current, [key]: value }));
  return <Modal title="Course settings" close={close} wide>
    <form className="form-stack" onSubmit={event => {
      event.preventDefault();
      const check = draftSchema.safeParse({ ...ctx.draft, metadata });
      if (!check.success) { setError(check.error.issues[0].message); return; }
      ctx.edit(draft => ({ ...draft, metadata: check.data.metadata })); close();
    }}>
      <div className="form-grid">{fields.map(([key, label]) => <Field key={key} label={label}><input value={metadata[key]} maxLength={['thumbnail', 'cover'].includes(key) ? 2000 : 250} required={key === 'title'} onChange={event => set(key, event.target.value)} /></Field>)}</div>
      <Field label="Description"><textarea rows={4} value={metadata.description} onChange={event => set('description', event.target.value)} /></Field>
      <div className="form-grid"><Field label="Difficulty"><Select value={metadata.difficulty} onChange={event => set('difficulty', event.target.value)}>{difficulty.map(item => <option key={item}>{item}</option>)}</Select></Field>
        <Field label="Access classification"><Select value={metadata.access} onChange={event => set('access', event.target.value)}><option value="free">Free</option><option value="paid">Paid</option></Select></Field></div>
      {['outcomes', 'requirements'].map(key => <Field key={key} label={key === 'outcomes' ? 'Learning outcomes' : 'Entry requirements'} hint="One item per line."><textarea rows={3} defaultValue={metadata[key].join('\n')} onBlur={event => set(key, event.target.value.split('\n').map(item => item.trim()).filter(Boolean))} /></Field>)}
      <label className="checkbox-line"><input type="checkbox" checked={metadata.certificate} onChange={event => set('certificate', event.target.checked)} /> Issue certificates on completion</label>
      <label className="checkbox-line"><input type="checkbox" checked={metadata.provisional} disabled={ctx.user.role !== 'admin'} onChange={event => set('provisional', event.target.checked)} /> Provisional curriculum</label>
      <ErrorMessage>{error}</ErrorMessage>
      <div className="modal-actions"><Button icon={Layers3} onClick={() => open('save-template', { kind: 'course', payload: ctx.draft })}>Save course template</Button><Button onClick={close}>Cancel</Button><Button type="submit" variant="primary">Save settings</Button></div>
    </form>
  </Modal>;
}
function SaveTemplate({ ctx, detail, close }) {
  const [title, setTitle] = useState('');
  const [error, setError] = useState('');
  return <Modal title={`Save ${detail.kind} template`} close={close}><form className="form-stack" onSubmit={async event => {
    event.preventDefault();
    try {
      await api('/templates', 'POST', { ...detail, title });
      ctx.notify('Template saved'); close();
    } catch (failure) { setError(failure.message); }
  }}>
    <Field label="Template name"><input required autoFocus maxLength={250} value={title} onChange={event => setTitle(event.target.value)} /></Field><ErrorMessage>{error}</ErrorMessage>
    <div className="modal-actions"><Button onClick={close}>Cancel</Button><Button type="submit" variant="primary">Save template</Button></div>
  </form></Modal>;
}
function Templates({ ctx, close }) {
  const list = useFetch('/templates');
  return <Modal title="Lesson templates" description={ctx.node && isLearnable(ctx.node) ? 'Insert a reusable teaching structure into this lesson.' : 'Select a lesson in the curriculum to apply a template.'} close={close}>
    <ErrorMessage>{list.error}</ErrorMessage>
    {!list.value ? <Loading /> : <div className="menu-list">{list.value.filter(item => item.kind === 'lesson').map(item => <button key={item.id} disabled={!isLearnable(ctx.node)} onClick={() => {
      ctx.edit(draft => {
        const node = draft.nodes.find(node => node.id === ctx.node.id);
        node.objectives = [...new Set([...node.objectives, ...item.payload.objectives])];
        node.blocks.push(...item.payload.blocks.map(block => {
          const copy = { ...structuredClone(block), id: newId(), locked: false };
          if (copy.type === 'quiz' && !ctx.draft.assessments.some(item => item.id === copy.content.assessmentId)) copy.content.assessmentId = '';
          return copy;
        }));
        return draft;
      });
      ctx.notify('Template inserted'); close();
    }}><Layers3 size={16} />{item.title}<ChevronRight size={15} /></button>)}</div>}
  </Modal>;
}

function newQuestion() {
  return { id: newId(), type: 'single', prompt: '', options: ['Option A', 'Option B'], answers: ['Option A'], marks: 1, penalty: 0, feedback: '', difficulty: 'Beginner', rubric: '' };
}
function newAssessment() {
  return { id: newId(), title: '', instructions: '', duration: 10, attempts: 3, shuffleQuestions: false, shuffleAnswers: false, partialMarks: false, opensAt: '', closesAt: '', questions: [newQuestion()] };
}
function localTime(value) {
  if (!value) return '';
  const date = new Date(value);
  return new Date(date.valueOf() - date.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
}
function AssessmentStudio({ ctx, close, open }) {
  const [chosen, setChosen] = useState(null);
  const [error, setError] = useState('');
  const [bankId, setBankId] = useState('');
  const banks = useFetch('/question-banks');
  const bank = banks.value?.find(item => item.id === bankId);
  const [linked, setLinked] = useState(isLearnable(ctx.node));
  function set(key, value) { setChosen(item => ({ ...item, [key]: value })); }
  function setQuestion(index, patch) { set('questions', chosen.questions.map((question, i) => i === index ? { ...question, ...patch } : question)); }
  function save(event) {
    event.preventDefault();
    const check = assessmentSchema.safeParse(chosen);
    if (!check.success) { setError(check.error.issues[0].message); return; }
    const next = check.data;
    ctx.edit(draft => {
      const index = draft.assessments.findIndex(item => item.id === next.id);
      if (index >= 0) draft.assessments[index] = next; else draft.assessments.push(next);
      const node = draft.nodes.find(item => item.id === ctx.node?.id);
      if (linked && node && !node.blocks.some(block => block.type === 'quiz' && block.content.assessmentId === next.id)) node.blocks.push(makeBlock('quiz', { assessmentId: next.id }));
      const kept = new Set(draft.assessments.flatMap(item => item.questions.map(question => question.id)));
      draft.mappings = draft.mappings.filter(item => !item.questionId || kept.has(item.questionId));
      return draft;
    });
    ctx.notify('Assessment saved'); setChosen(null);
  }
  return <Modal title="Assessment Studio" description={chosen ? 'Configure questions, marks and attempt settings.' : 'Build and manage assessments for this course.'} close={close} wide>
    {!chosen ? <>
      <div className="menu-list">{ctx.draft.assessments.map(item => <button key={item.id} onClick={() => { setError(''); setChosen(structuredClone(item)); }}><ClipboardList size={17} /><div><strong>{item.title}</strong><small>{item.questions.length} questions · {item.duration || 'Untimed'}{item.duration ? ' min' : ''}</small></div><ChevronRight size={15} /></button>)}</div>
      {!ctx.draft.assessments.length && <p className="panel-empty">Create an assessment to start collecting grades.</p>}
      <div className="modal-actions"><Button icon={BookCopy} onClick={() => open('question-banks')}>Question banks</Button><Button icon={Plus} variant="primary" onClick={() => { setError(''); setChosen(newAssessment()); }}>New assessment</Button></div>
    </> : <form className="form-stack" onSubmit={save}>
      <Field label="Assessment title"><input required maxLength={250} value={chosen.title} onChange={event => set('title', event.target.value)} /></Field>
      <Field label="Instructions"><textarea rows={3} value={chosen.instructions} onChange={event => set('instructions', event.target.value)} /></Field>
      <div className="form-grid">
        <Field label="Time limit (minutes)" hint="Use 0 for untimed."><input type="number" min="0" max="720" value={chosen.duration} onChange={event => set('duration', Number(event.target.value))} /></Field>
        <Field label="Attempt limit"><input type="number" min="1" max="30" value={chosen.attempts} onChange={event => set('attempts', Number(event.target.value))} /></Field>
        <Field label="Opens at"><input type="datetime-local" value={localTime(chosen.opensAt)} onChange={event => set('opensAt', event.target.value ? new Date(event.target.value).toISOString() : '')} /></Field>
        <Field label="Closes at"><input type="datetime-local" value={localTime(chosen.closesAt)} onChange={event => set('closesAt', event.target.value ? new Date(event.target.value).toISOString() : '')} /></Field>
      </div>
      {[['shuffleQuestions', 'Randomise questions'], ['shuffleAnswers', 'Randomise choices'], ['partialMarks', 'Allow partial marks for multiple-select questions']].map(([key, label]) => <label className="checkbox-line" key={key}><input type="checkbox" checked={chosen[key]} onChange={event => set(key, event.target.checked)} /> {label}</label>)}
      {chosen.questions.map((q, index) => <fieldset key={q.id} className="question-field form-stack">
        <legend>Question {index + 1}</legend>
        <div className="form-grid">
          <Field label="Question type"><Select value={q.type} onChange={event => {
            const type = event.target.value;
            const options = type === 'true_false' ? ['True', 'False'] : ['Option A', 'Option B'];
            setQuestion(index, { type, options: ['essay', 'short'].includes(type) ? [] : options, answers: ['essay', 'short'].includes(type) ? [] : [options[0]] });
          }}><option value="single">Single choice</option><option value="multiple">Multiple select</option><option value="true_false">True or false</option><option value="short">Short answer</option><option value="essay">Written response</option></Select></Field>
          <Field label="Difficulty"><Select value={q.difficulty} onChange={event => setQuestion(index, { difficulty: event.target.value })}>{difficulty.map(item => <option key={item}>{item}</option>)}</Select></Field>
        </div>
        <Field label="Question prompt"><input required value={q.prompt} maxLength={250} onChange={event => setQuestion(index, { prompt: event.target.value })} /></Field>
        {q.options.length > 0 && <div className="form-stack"><small>Mark the correct answer{q.type === 'multiple' ? 's' : ''}.</small>{q.options.map((option, optionIndex) => <div className="option-edit" key={optionIndex}>
          <input aria-label={`Option ${optionIndex + 1} is correct`} type={q.type === 'multiple' ? 'checkbox' : 'radio'} name={q.id} checked={q.answers.includes(option)} onChange={event => setQuestion(index, { answers: q.type !== 'multiple' ? [option] : event.target.checked ? [...q.answers, option] : q.answers.filter(item => item !== option) })} />
          <input aria-label={`Option ${optionIndex + 1}`} readOnly={q.type === 'true_false'} required maxLength={250} value={option} onChange={event => setQuestion(index, { options: q.options.map((item, i) => i === optionIndex ? event.target.value : item), answers: q.answers.map(answer => answer === option ? event.target.value : answer) })} />
          <IconButton icon={Trash2} label="Remove option" disabled={q.type === 'true_false' || q.options.length <= 2} onClick={() => setQuestion(index, { options: q.options.filter((_, i) => i !== optionIndex), answers: q.answers.filter(item => item !== option) })} />
        </div>)}
        {q.type !== 'true_false' && <Button icon={Plus} disabled={q.options.length >= 12} onClick={() => setQuestion(index, { options: [...q.options, `Option ${newId().slice(0, 4)}`] })}>Add choice</Button>}</div>}
        {q.type === 'short' && <Field label="Accepted answers" hint="Enter one accepted answer per line."><textarea rows={3} defaultValue={q.answers.join('\n')} onBlur={event => setQuestion(index, { answers: event.target.value.split('\n').map(item => item.trim()).filter(Boolean) })} /></Field>}
        {q.type === 'essay' && <Field label="Marking rubric or model answer"><textarea rows={3} value={q.rubric} onChange={event => setQuestion(index, { rubric: event.target.value })} /></Field>}
        <div className="form-grid"><Field label="Marks"><input type="number" min="0.5" max="100" step="0.5" value={q.marks} onChange={event => setQuestion(index, { marks: Number(event.target.value) })} /></Field><Field label="Incorrect-answer penalty"><input type="number" min="0" max="100" step="0.5" value={q.penalty} onChange={event => setQuestion(index, { penalty: Number(event.target.value) })} /></Field></div>
        <Field label="Feedback"><textarea rows={2} value={q.feedback} onChange={event => setQuestion(index, { feedback: event.target.value })} /></Field>
        <Button className="danger" icon={Trash2} disabled={chosen.questions.length <= 1} onClick={() => set('questions', chosen.questions.filter((_, i) => i !== index))}>Remove question</Button>
      </fieldset>)}
      <Button icon={Plus} onClick={() => set('questions', [...chosen.questions, newQuestion()])}>Add question</Button>
      {!!banks.value?.length && <details><summary>Reuse a question from a bank</summary>
        <Field label="Question bank"><Select value={bankId} onChange={event => setBankId(event.target.value)}><option value="">Choose question bank</option>{banks.value.map(item => <option key={item.id} value={item.id}>{item.title}</option>)}</Select></Field>
        {bank?.questions.map(question => <Button key={question.id} icon={Plus} onClick={() => set('questions', [...chosen.questions, { ...question, id: newId() }])}>{question.prompt}</Button>)}
      </details>}
      {isLearnable(ctx.node) && <label className="checkbox-line"><input type="checkbox" checked={linked} onChange={event => setLinked(event.target.checked)} /> Link to {ctx.node.title}</label>}
      <ErrorMessage>{error}</ErrorMessage>
      <div className="modal-actions"><Button onClick={() => setChosen(null)}>Back to assessments</Button><Button type="submit" variant="primary">Save assessment</Button></div>
    </form>}
  </Modal>;
}


function QuestionBanks({ ctx, close, open }) {
  const banks = useFetch('/question-banks');
  const [title, setTitle] = useState('');
  const [category, setCategory] = useState('');
  const [id, setId] = useState('');
  const [assessmentId, setAssessmentId] = useState('');
  const [file, setFile] = useState(null);
  const [error, setError] = useState('');
  const bank = banks.value?.find(item => item.id === id);
  async function add(questions) {
    await api(`/question-banks/${id}/questions`, 'POST', { questions });
    banks.refresh(); ctx.notify('Questions added to bank');
  }
  return <Modal title="Question banks" description="Save questions to reuse across courses." close={close} wide>
    <form className="form-stack" onSubmit={async event => {
      event.preventDefault(); setError('');
      try {
        const created = await api('/question-banks', 'POST', { title, category });
        setId(created.id); setTitle(''); setCategory(''); banks.refresh();
      } catch (failure) { setError(failure.message); }
    }}>
      <div className="form-grid"><Field label="Bank name"><input required maxLength={250} value={title} onChange={event => setTitle(event.target.value)} /></Field><Field label="Category"><input maxLength={250} value={category} onChange={event => setCategory(event.target.value)} /></Field></div>
      <Button type="submit" icon={Plus}>Create question bank</Button>
    </form>
    {!!banks.value?.length && <div className="form-stack bank-tools">
      <Field label="Manage question bank"><Select value={id} onChange={event => { setId(event.target.value); setError(''); }}><option value="">Choose a bank</option>{banks.value.map(item => <option key={item.id} value={item.id}>{item.title}{item.category ? ` · ${item.category}` : ''}</option>)}</Select></Field>
      {bank && <>
        <div className="inline-form"><Field label="Copy from assessment"><Select value={assessmentId} onChange={event => setAssessmentId(event.target.value)}><option value="">Choose an assessment</option>{ctx.draft.assessments.map(item => <option key={item.id} value={item.id}>{item.title}</option>)}</Select></Field><Button icon={Copy} disabled={!assessmentId} onClick={async () => {
          setError('');
          try { await add(ctx.draft.assessments.find(item => item.id === assessmentId).questions); } catch (failure) { setError(failure.message); }
        }}>Copy questions</Button></div>
        <div className="inline-form"><Field label="Import question CSV" hint="Use | between choices or answers. Download the CSV for the column format."><input type="file" accept=".csv,text/csv" onChange={event => setFile(event.target.files[0])} /></Field><Button icon={Upload} disabled={!file} onClick={async () => {
          setError('');
          try {
            if (file.size > 500_000) throw new Error('Choose a CSV file smaller than 500 KB.');
            await add(importQuestions(await file.text()));
          } catch (failure) { setError(failure.message); }
        }}>Import CSV</Button></div>
        <Button icon={Download} onClick={() => {
          const url = URL.createObjectURL(new Blob([exportQuestions(bank.questions)], { type: 'text/csv;charset=utf-8' }));
          const link = document.createElement('a');
          link.href = url; link.download = 'question-bank.csv'; link.click();
          setTimeout(() => URL.revokeObjectURL(url), 1000);
        }}>Download question CSV</Button>
        <div className="history-list">{bank.questions.map(item => <div key={item.id}><strong>{item.prompt}</strong><span>{item.difficulty} · {item.marks} marks</span></div>)}</div>
      </>}
    </div>}
    <ErrorMessage>{error || banks.error}</ErrorMessage>
    <div className="modal-actions"><Button onClick={() => open('assessment')}>Back to assessments</Button></div>
  </Modal>;
}

function Learners({ ctx, close, open }) {
  const path = endpoint(ctx);
  const data = useFetch(`${path}/learners`);
  const [email, setEmail] = useState('');
  const [error, setError] = useState('');
  return <Modal title="Learners & grades" description="Manage enrolment, monitor completion and review submitted work." close={close} wide>
    <form className="inline-form" onSubmit={async event => {
      event.preventDefault(); setError('');
      try { await api(`${path}/enroll`, 'POST', { email }); setEmail(''); data.refresh(); ctx.notify('Learner enrolled'); } catch (failure) { setError(failure.message); }
    }}><Field label="Learner email"><input type="email" required value={email} onChange={event => setEmail(event.target.value)} placeholder="learner@example.test" /></Field><Button type="submit" icon={Plus} variant="primary">Enrol learner</Button></form>
    <ErrorMessage>{error || data.error}</ErrorMessage>
    {!data.value ? <Loading /> : <>
      <h3>Enrolments</h3>{data.value.learners.length ? <div className="table-scroll"><table><thead><tr><th>Name</th><th>Email</th><th>Lessons completed</th></tr></thead><tbody>{data.value.learners.map(learner => <tr key={learner.id}><td>{learner.name}</td><td>{learner.email}</td><td>{learner.completed}</td></tr>)}</tbody></table></div> : <p>No learners enrolled.</p>}
      <h3>Gradebook</h3>{data.value.grades.length ? <div className="table-scroll"><table><thead><tr><th>Learner</th><th>Assessment</th><th>Marks</th><th>Status</th></tr></thead><tbody>{data.value.grades.map(item => <tr key={item.id}>
        <td>{item.name}</td><td>{ctx.draft.assessments.find(assessment => assessment.id === item.assessment_id)?.title || 'Published assessment'}</td><td>{item.score} / {item.possible}</td>
        <td><button className="link-button" onClick={() => open('mark', { attempt: item.id })}>{item.status === 'graded' ? 'Graded' : 'Needs review'} <ChevronRight size={14} /></button></td>
      </tr>)}</tbody></table></div> : <p>No assessment submissions yet.</p>}
    </>}
  </Modal>;
}
function MarkAttempt({ ctx, detail, close, open }) {
  const path = `${endpoint(ctx)}/attempts/${detail.attempt}`;
  const attempt = useFetch(path);
  const [marks, setMarks] = useState({});
  const [error, setError] = useState('');
  return <Modal title="Review assessment attempt" close={close} wide>
    <ErrorMessage>{attempt.error || error}</ErrorMessage>
    {!attempt.value ? <Loading /> : <form onSubmit={async event => {
      event.preventDefault();
      try { await api(`${path}/mark`, 'POST', { marks }); ctx.notify('Marks saved'); open('learners'); } catch (failure) { setError(failure.message); }
    }}>
      {attempt.value.assessment.questions.map(item => {
        const row = marks[item.id] || { score: attempt.value.feedback.find(entry => entry.id === item.id)?.marks || 0, feedback: '' };
        const set = patch => setMarks({ ...marks, [item.id]: { ...row, ...patch } });
        return <fieldset key={item.id} className="question-field form-stack"><legend>{item.prompt}</legend><p>{[].concat(attempt.value.answers[item.id] || 'No response').join(', ')}</p>
          {item.type === 'essay' ? <>{item.rubric && <p><strong>Rubric:</strong> {item.rubric}</p>}<Field label={`Mark (out of ${item.marks})`}><input type="number" min="0" max={item.marks} step="0.5" value={row.score} onChange={event => set({ score: Number(event.target.value) })} /></Field><Field label="Feedback"><textarea value={row.feedback} onChange={event => set({ feedback: event.target.value })} /></Field></> : <small>Automatically marked</small>}</fieldset>;
      })}
      <div className="modal-actions"><Button onClick={() => open('learners')}>Back to gradebook</Button><Button type="submit" variant="primary" disabled={!Object.keys(marks).length}>Save marks</Button></div>
    </form>}
  </Modal>;
}

function Coverage({ ctx, close }) {
  const [title, setTitle] = useState('');
  const [source, setSource] = useState('');
  const [topic, setTopic] = useState('');
  const [code, setCode] = useState('');
  const [official, setOfficial] = useState(false);
  const [choice, setChoice] = useState('');
  const [target, setTarget] = useState(ctx.node?.id || '');
  const [content, setContent] = useState('');
  const [status, setStatus] = useState('covered');
  const draft = ctx.draft;
  const admin = ctx.user.role === 'admin';
  const approved = draft.mappings.filter(item => item.review === 'approved');
  const officialKeys = draft.competencies.filter(item => item.official).map(item => item.id);
  const unique = predicate => new Set(approved.filter(predicate).map(item => item.competencyId)).size;
  const covered = unique(item => item.status !== 'partial');
  const assessed = unique(item => item.status === 'assessed');
  const partial = unique(item => item.status === 'partial' && !approved.some(other => other.competencyId === item.competencyId && other.status !== 'partial'));
  const reviewed = unique(item => item.status !== 'partial' && officialKeys.includes(item.competencyId));
  const stats = [['Total', draft.competencies.length], ['Covered', covered], ['Partial', partial], ['Missing', draft.competencies.length - covered - partial], ['Assessed', assessed], ['Pending review', draft.mappings.filter(item => item.review === 'pending').length]];
  return <Modal title="Syllabus coverage" description={`${draft.metadata.board || 'Examination board'} · ${draft.metadata.curriculum || 'Curriculum version'}`} close={close} wide>
    {draft.metadata.provisional && <div className="syllabus-note"><span className="amber-dot" /><div><strong>Provisional curriculum</strong><p>Verify against an official syllabus before making alignment claims.</p></div></div>}
    <div className="coverage-stats">{stats.map(([label, value]) => <div key={label}><strong>{value}</strong><span>{label}</span></div>)}</div>
    <p>{officialKeys.length ? `${Math.round(reviewed / officialKeys.length * 100)}% reviewed official coverage` : 'Add official competencies to calculate reviewed coverage.'}</p>
    {admin && <details><summary>Add a syllabus competency</summary><form className="form-stack" onSubmit={event => {
      event.preventDefault();
      ctx.edit(value => { value.competencies.push({ id: newId(), title, source, topic, code, official }); return value; });
      setTitle(''); setSource(''); setTopic(''); setCode(''); setOfficial(false);
    }}><Field label="Competency"><input required maxLength={250} value={title} onChange={event => setTitle(event.target.value)} /></Field>
      <div className="form-grid"><Field label="Topic"><input value={topic} maxLength={250} onChange={event => setTopic(event.target.value)} /></Field><Field label="Reference code"><input value={code} maxLength={250} onChange={event => setCode(event.target.value)} /></Field></div>
      <Field label="Source and page reference"><input required={official} maxLength={250} value={source} onChange={event => setSource(event.target.value)} /></Field>
      <label className="checkbox-line"><input type="checkbox" checked={official} onChange={event => setOfficial(event.target.checked)} /> Verified official competency</label><Button type="submit" icon={Plus}>Add competency</Button></form></details>}
    {!!draft.competencies.length && <><h3>Competencies</h3><div className="history-list">{draft.competencies.map(item => <div key={item.id}><strong>{item.title}</strong><span>{item.official ? 'Official' : 'Provisional'}{item.source ? ` · ${item.source}` : ''}</span></div>)}</div>
      <details><summary>Map course content</summary><form className="form-stack" onSubmit={event => {
        event.preventDefault();
        const competency = draft.competencies.find(item => item.id === choice);
        const [type, key] = content.split(':');
        ctx.edit(value => { value.mappings.push({ id: newId(), competencyId: choice, nodeId: target, blockId: type === 'block' ? key : '', questionId: type === 'question' ? key : '', status, review: 'pending', source: competency.source }); return value; });
        setChoice('');
      }}>
        <Field label="Competency"><Select required value={choice} onChange={event => setChoice(event.target.value)}><option value="">Choose competency</option>{draft.competencies.map(item => <option key={item.id} value={item.id}>{item.title}</option>)}</Select></Field>
        <Field label="Lesson"><Select required value={target} onChange={event => { setTarget(event.target.value); setContent(''); }}><option value="">Choose lesson</option>{draft.nodes.filter(isLearnable).map(item => <option key={item.id} value={item.id}>{item.title}</option>)}</Select></Field>
        {target && <Field label="Content"><Select value={content} onChange={event => setContent(event.target.value)}><option value="">Whole lesson</option>{draft.nodes.find(item => item.id === target)?.blocks.map(item => <option key={item.id} value={`block:${item.id}`}>{item.content.title || registry[item.type].label}</option>)}{draft.nodes.find(item => item.id === target)?.blocks.filter(item => item.type === 'quiz').flatMap(item => draft.assessments.find(assessment => assessment.id === item.content.assessmentId)?.questions || []).map(item => <option key={item.id} value={`question:${item.id}`}>{item.prompt}</option>)}</Select></Field>}
        <Field label="Coverage"><Select value={status} onChange={event => setStatus(event.target.value)}>{['partial', 'covered', 'assessed'].map(item => <option key={item} value={item}>{cap(item)}</option>)}</Select></Field>
        <Button type="submit" icon={Target} disabled={!choice || !target}>Add mapping</Button>
      </form></details></>}
    {!!draft.mappings.length && <><h3>Mapping review</h3><div className="history-list">{draft.mappings.map(item => <div key={item.id}><strong>{draft.competencies.find(competency => competency.id === item.competencyId)?.title}</strong><span>{item.status} · {item.review}</span>{admin && item.review === 'pending' && <div className="compact-actions">{['approved', 'rejected'].map(review => <Button key={review} onClick={() => ctx.edit(value => { value.mappings.find(mapping => mapping.id === item.id).review = review; return value; })}>{review === 'approved' ? 'Approve' : 'Reject'}</Button>)}</div>}</div>)}</div></>}
  </Modal>;
}

function AIStudio({ ctx, detail, close }) {
  const path = endpoint(ctx);
  const status = useFetch('/ai/status');
  const docs = useFetch(`${path}/sources`);
  const jobs = useFetch(`${path}/ai`);
  const target = isLearnable(ctx.node);
  const [form, setForm] = useState({
    mode: detail.action === 'rewrite' && ctx.block ? 'rewrite' : target ? 'lesson' : 'course',
    subject: ctx.draft.metadata.subject || ctx.draft.metadata.title, board: ctx.draft.metadata.board,
    curriculum: ctx.draft.metadata.curriculum, grade: ctx.draft.metadata.grade, age: '',
    modules: 3, lessons: 3, approach: '', difficulty: ctx.node?.difficulty || ctx.draft.metadata.difficulty,
    language: ctx.draft.metadata.language, duration: '', assessments: '', objectives: (ctx.node?.objectives || []).join('\n'),
    instructions: target ? `Create content for ${ctx.node.title}.` : '', documents: [],
  });
  const [file, setFile] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [jobId, setJobId] = useState(null);
  const active = jobs.value?.find(item => item.id === jobId);
  const running = jobs.value?.some(item => ['queued', 'running'].includes(item.status)) || (jobId && !active);
  useEffect(() => {
    if (!running) return;
    const timer = setInterval(() => jobs.refresh(), 1500);
    return () => clearInterval(timer);
  }, [running, jobs.refresh]);
  const set = (key, value) => setForm(current => ({ ...current, [key]: value }));
  async function source() {
    setError(''); setBusy(true);
    try {
      const item = await api(`${path}/sources`, 'POST', await filePayload(file));
      set('documents', [...form.documents, item.id]); setFile(null); docs.refresh(); ctx.notify('Source indexed');
    } catch (failure) { setError(failure.message); } finally { setBusy(false); }
  }
  async function generate(event) {
    event.preventDefault(); setError(''); setBusy(true);
    try {
      await ctx.saveNow();
      const request = { ...form };
      if (form.mode === 'rewrite' && ctx.block) request.instructions = `${form.instructions}\nCurrent block: ${JSON.stringify(ctx.block.content)}`.slice(0, 8000);
      const job = await api(`${path}/ai`, 'POST', request);
      setJobId(job.id); jobs.refresh();
    } catch (failure) { setError(failure.message); } finally { setBusy(false); }
  }
  function insert(job, asCourse) {
    function materialize(lesson, draft) {
      const ids = new Map((lesson.assessments || []).map(item => [item.id, newId()]));
      draft.assessments.push(...(lesson.assessments || []).map(item => ({
        ...item, id: ids.get(item.id), questions: item.questions.map(question => ({ ...question, id: newId() })),
      })));
      return lesson.blocks.map(item => {
        const block = { ...structuredClone(item), id: newId() };
        if (block.type === 'quiz') block.content.assessmentId = ids.get(block.content.assessmentId);
        return block;
      });
    }
    ctx.edit(draft => {
      if (!asCourse && target) {
        const node = draft.nodes.find(item => item.id === ctx.node.id);
        const lesson = job.result[0].lessons[0];
        node.objectives = [...new Set([...node.objectives, ...lesson.objectives])];
        node.blocks.push(...materialize(lesson, draft));
      } else for (const part of job.result) {
        const module = makeNode('module', part.title);
        draft.nodes.push(module, ...part.lessons.map(lesson => makeNode('lesson', lesson.title, module.id, { objectives: lesson.objectives, blocks: materialize(lesson, draft) })));
      }
      return draft;
    });
    ctx.notify('Generated content inserted'); close();
  }
  return <Modal title="AI Course Studio" description="Generate structured lessons from your brief and selected source materials." close={close} wide>
    {status.value?.configured === false && <div className="readiness blocked">Generation requires a server-side AI provider. Source uploads are available.</div>}
    <details open={!status.value?.configured}><summary>Source materials</summary>
      <div className="inline-form"><Field label="Upload source" hint="Text PDF, DOCX, TXT, Markdown or CSV, up to 5 MB."><input type="file" key={file ? 'picked' : 'empty'} accept=".pdf,.docx,.txt,.md,.csv" onChange={event => setFile(event.target.files[0])} /></Field><Button icon={Upload} disabled={!file || busy} onClick={source}>Index document</Button></div>
      {docs.value?.map(item => <label className="checkbox-line" key={item.id}><input type="checkbox" checked={form.documents.includes(item.id)} onChange={event => set('documents', event.target.checked ? [...form.documents, item.id] : form.documents.filter(id => id !== item.id))} />{item.title}</label>)}
    </details>
    <form className="form-stack ai-form" onSubmit={generate}>
      <Field label="Generate"><Select value={form.mode} onChange={event => set('mode', event.target.value)}><option value="course">Course modules</option>{target && <option value="lesson">Lesson content</option>}{ctx.block && !ctx.block.locked && <option value="rewrite">Alternative to selected block</option>}</Select></Field>
      {target && <Field label="Teaching action"><Select defaultValue="" onChange={event => {
        const instructions = {
          explain: 'Explain the selected concept using clear language and a relevant example.',
          continue: 'Continue the lesson with a short explanation and a practical exercise.',
          simplify: 'Simplify the language and give a beginner-friendly explanation.',
          rewrite: 'Improve clarity and grammar while preserving meaning.',
          expand: 'Expand the explanation with a worked example.',
          summary: 'Summarise the key learning points in revision notes.',
          translate: 'Translate the material into the selected language.',
          goals: 'Write specific, measurable learning objectives for this lesson.',
          flashcards: 'Generate a set of revision flashcards.',
          quiz: 'Generate an automatically marked quiz with feedback.',
          rubric: 'Generate written assessment questions with model answers and marking rubrics.',
        };
        if (event.target.value) set('instructions', instructions[event.target.value]);
      }}><option value="">Choose an optional action</option><option value="explain">Explain a concept</option><option value="continue">Continue writing</option><option value="simplify">Simplify</option><option value="rewrite">Improve grammar and clarity</option><option value="expand">Expand with examples</option><option value="summary">Summarise</option><option value="translate">Translate</option><option value="goals">Generate objectives</option><option value="flashcards">Generate flashcards</option><option value="quiz">Generate a quiz</option><option value="rubric">Generate marking rubrics</option></Select></Field>}
      <div className="form-grid">{[['subject', 'Subject'], ['board', 'Examination board'], ['curriculum', 'Curriculum'], ['grade', 'Grade or form'], ['age', 'Learner age'], ['approach', 'Teaching approach'], ['language', 'Language'], ['duration', 'Duration']].map(([key, label]) => <Field label={label} key={key}><input required={key === 'subject'} value={form[key]} onChange={event => set(key, event.target.value)} maxLength={250} /></Field>)}
        <Field label="Difficulty"><Select value={form.difficulty} onChange={event => set('difficulty', event.target.value)}>{difficulty.map(item => <option key={item}>{item}</option>)}</Select></Field>
        {form.mode === 'course' && <><Field label="Modules"><input type="number" min="1" max="12" value={form.modules} onChange={event => set('modules', Number(event.target.value))} /></Field><Field label="Lessons per module"><input type="number" min="1" max="8" value={form.lessons} onChange={event => set('lessons', Number(event.target.value))} /></Field></>}
      </div>
      {[['objectives', 'Learning objectives'], ['assessments', 'Assessment requirements'], ['instructions', 'Additional instructions']].map(([key, name]) => <Field label={name} key={key}><textarea rows={2} value={form[key]} onChange={event => set(key, event.target.value)} /></Field>)}
      <ErrorMessage>{error || status.error || docs.error || jobs.error}</ErrorMessage>
      <div className="modal-actions"><Button type="submit" icon={Sparkles} variant="primary" disabled={busy || !status.value?.configured}>{busy ? 'Working…' : 'Generate'}</Button></div>
    </form>
    {!!jobs.value?.length && <section><h3>Generation jobs</h3>{jobs.value.map(job => <div className="job-card" key={job.id}><strong>{cap(job.status)}</strong> <span>{job.modules_done} / {job.modules_total} modules</span>
      {job.error && <ErrorMessage>{job.error}</ErrorMessage>}
      {['queued', 'running'].includes(job.status) && <Button onClick={async () => { try { await api(`${path}/ai/${job.id}`, 'DELETE'); jobs.refresh(); } catch (failure) { setError(failure.message); } }}>Cancel job</Button>}
      {job.status === 'completed' && <><small>{job.input_tokens} input tokens · {job.output_tokens} output tokens</small>
        {job.result.filter(item => item.warning).map((item, index) => <div className="readiness blocked" role="alert" key={`warning-${index}`}>{item.warning}</div>)}
        {job.result.map((item, index) => <details key={index}><summary>{item.title}</summary>{item.lessons.map((lesson, i) => <div key={i}><h4>{lesson.title}</h4>{lesson.blocks.map(block => <article className="block-card" key={block.id}><div className="block-inner"><BlockRenderer block={block} assessment={lesson.assessments?.find(item => item.id === block.content.assessmentId)} /></div></article>)}</div>)}</details>)}
        <div className="compact-actions">{target && job.result?.length === 1 && <Button onClick={() => insert(job, false)}>Insert in lesson</Button>}<Button onClick={() => insert(job, true)}>Insert as modules</Button><Button onClick={() => { setJobId(null); setError(''); ctx.notify('Result left in generation history'); }}>Leave out of draft</Button></div>
      </>}
    </div>)}</section>}
  </Modal>;
}

async function readImport(file, title) {
  if (!file) throw new Error('Choose a file to import.');
  const json = /\.json$/i.test(file.name);
  const limit = json ? 30 : 5;
  if (file.size > limit * 1024 * 1024) throw new Error(`The import file must be smaller than ${limit} MB.`);
  if (json) {
    const bundle = JSON.parse(await file.text());
    if (bundle.format !== 'course-studio' || bundle.version !== 1) throw new Error('This JSON file is not a supported Course Studio backup.');
    const result = draftSchema.safeParse(bundle.draft);
    if (!result.success) throw new Error(result.error.issues[0].message);
    return { draft: result.data, assets: Array.isArray(bundle.assets) ? bundle.assets : [] };
  }
  const draft = emptyDraft(title);
  const module = makeNode('module', 'Imported materials');
  if (/\.(pdf|docx)$/i.test(file.name)) {
    const extracted = await api('/import/document', 'POST', await filePayload(file));
    draft.nodes.push(module, ...extracted.sections.map(section => makeNode('lesson', `Imported ${extracted.locator} ${section.number}`, module.id, {
      description: `${file.name}, ${extracted.locator} ${section.number}`,
      blocks: (section.text.match(/[\s\S]{1,15000}/g) || []).map(text => makeBlock('rich_text', { title: 'Imported notes', text })),
    })));
    return { draft, assets: [] };
  }
  const parts = (await file.text()).split(/\n(?=#{1,2} )/).filter(item => item.trim());
  if (!parts.length) throw new Error('The document is empty.');
  const lessons = parts.slice(0, 100).map((item, index) => {
    const heading = item.match(/^#{1,2} (.+)\n/);
    const body = heading ? item.slice(heading[0].length) : item;
    const chunks = body.match(/[\s\S]{1,15000}/g) || [''];
    return makeNode('lesson', (heading?.[1] || `Imported lesson ${index + 1}`).slice(0, 250), module.id, { blocks: chunks.map(chunk => makeBlock('rich_text', { title: 'Imported notes', text: chunk })) });
  });
  draft.nodes.push(module, ...lessons);
  return { draft, assets: [] };
}
function Transfer({ ctx, close }) {
  const [file, setFile] = useState(null);
  const [error, setError] = useState('');
  async function download() {
    try {
      await ctx.saveNow();
      const response = await fetch(`/api${endpoint(ctx)}/export`);
      if (!response.ok) throw new Error((await response.json()).error);
      const url = URL.createObjectURL(await response.blob());
      const link = document.createElement('a');
      link.href = url; link.download = 'course-studio-backup.json'; link.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (failure) { setError(failure.message); }
  }
  return <Modal title="Import & export" close={close}><div className="form-stack">
    <Button icon={Download} onClick={download}>Download course JSON backup</Button>
    <p className="panel-empty">JSON preserves structure, assessments, supported blocks and up to 15 MB of attached media.</p>
    <Field label="Import lesson notes" hint="Text PDF, DOCX, Markdown or plain text."><input type="file" accept=".pdf,.docx,.md,.txt" onChange={event => setFile(event.target.files[0])} /></Field>
    <Button icon={Upload} disabled={!file} onClick={async () => {
      try {
        const imported = await readImport(file, ctx.draft.metadata.title);
        ctx.edit(draft => { draft.nodes.push(...imported.draft.nodes); return draft; });
        ctx.select(imported.draft.nodes[1]?.id); ctx.notify('Lesson notes imported'); close();
      } catch (failure) { setError(failure.message); }
    }}>Import as lessons</Button>
    <p className="panel-empty">Restore a JSON backup from New course. Scanned PDFs require OCR before import. H5P, SCORM and QTI imports are unavailable.</p>
    <ErrorMessage>{error}</ErrorMessage>
  </div></Modal>;
}
