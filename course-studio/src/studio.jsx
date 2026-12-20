import { Suspense, useEffect, useRef, useState } from 'react';
import {
  ArrowDown, ArrowLeft, ArrowRight, ArrowUp, BookOpen, BookOpenText, ChartNoAxesColumnIncreasing, Check, ChevronDown,
  ChevronRight, CircleAlert, ClipboardList, Clock3, CloudCheck, CloudUpload, Copy, Ellipsis, Eye, EyeOff,
  FileText, Folder, GripVertical, History, Layers3, ListTree, LockKeyhole, PanelLeftClose, PanelLeftOpen,
  PanelRightClose, PanelRightOpen, Plus, Redo2, Search, Settings2, Sparkles, SquarePen, Target, Trash2, Undo2, Upload,
} from 'lucide-react';
import { api } from './api.js';
import { BlockRenderer, RichEditor, createBlock, registry } from './blocks.jsx';
import { allowedChildren, difficulty, emptyDraft, isLearnable, kinds, makeNode, newId } from './model.js';
import { Brand, Button, ErrorMessage, Field, IconButton, Loading, Modal, Select } from './ui.jsx';
import { useCourse } from './useCourse.js';
import { Player } from './player.jsx';
import { StudioDialog } from './dialogs.jsx';

// A live course with newer, unpublished edits is not a "Draft" to the people using it.
const stateLabel = course => course.state === 'draft' && course.publishedVersion ? 'Live · edits not published' : stateLabels[course.state];
const stateLabels = { draft: 'Draft', review: 'Under review', changes_requested: 'Changes requested', approved: 'Approved', published: 'Published', archived: 'Archived' };
const demoId = 'zimsec-computer-science';
const demoNode = 'binary-introduction';
const uri = id => `/courses/${id}`;
const cap = word => word.charAt(0).toUpperCase() + word.slice(1);

export function AccountMenu({ session, onIdentity }) {
  const [open, setOpen] = useState(false);
  const [create, setCreate] = useState(false);
  const [error, setError] = useState('');
  const initials = session.user.name.split(' ').slice(0, 2).map(word => word[0]).join('');
  return <div className="account-wrap">
    <button className="avatar" aria-label="Account menu" aria-expanded={open} onClick={() => setOpen(!open)}>{initials}</button>
    {open && <div className="dropdown account-menu"><div className="account-detail"><strong>{session.user.name}</strong><small>{cap(session.user.role)}</small></div>
      {session.demo && <button onClick={async () => {
        setError('');
        try { await onIdentity(session.user.role === 'learner' ? 'admin' : 'learner'); setOpen(false); } catch (failure) { setError(failure.message); }
      }}>{session.user.role === 'learner' ? 'Switch to demo administrator' : 'Switch to demo learner'}</button>}
      {session.user.role === 'admin' && <button onClick={() => { setOpen(false); setCreate(true); }}>Create user account</button>}
      <button onClick={async () => { try { await onIdentity('signout'); } catch (failure) { setError(failure.message); } }}>Sign out</button>
      <ErrorMessage>{error}</ErrorMessage>
    </div>}
    {create && <CreateAccount close={() => setCreate(false)} />}
  </div>;
}

function CreateAccount({ close }) {
  const [error, setError] = useState('');
  const [created, setCreated] = useState(null);
  const [busy, setBusy] = useState(false);
  return <Modal title="Create user account" close={close}>
    {created ? <><p>Created an account for {created.name} ({created.email}).</p><div className="modal-actions"><Button variant="primary" onClick={close}>Done</Button></div></> :
      <form className="form-stack" onSubmit={async event => {
        event.preventDefault(); setBusy(true); setError('');
        try { setCreated(await api('/users', 'POST', Object.fromEntries(new FormData(event.currentTarget)))); }
        catch (failure) { setError(failure.message); } finally { setBusy(false); }
      }}>
        <Field label="Full name"><input name="name" required maxLength={250} /></Field>
        <Field label="Email address"><input name="email" type="email" required maxLength={250} /></Field>
        <Field label="Role"><Select name="role"><option value="learner">Learner</option><option value="instructor">Instructor</option></Select></Field>
        <Field label="Initial password" hint="Use at least 12 characters."><input name="password" type="password" autoComplete="new-password" required minLength={12} maxLength={250} /></Field>
        <ErrorMessage>{error}</ErrorMessage>
        <div className="modal-actions"><Button onClick={close}>Cancel</Button><Button type="submit" variant="primary" disabled={busy}>Create account</Button></div>
      </form>}
  </Modal>;
}

export function Studio({ session, onIdentity }) {
  const [courses, setCourses] = useState(null);
  const [initial, setInitial] = useState(null);
  const [loading, setLoading] = useState(true);
  const [create, setCreate] = useState(false);
  const [error, setError] = useState('');
  const [openDialog, setOpenDialog] = useState(null);
  async function list() { const rows = await api('/courses'); setCourses(rows); return rows; }
  async function open(id, dialog = null) {
    setLoading(true); setError('');
    try {
      const course = await api(uri(id));
      setInitial(course); setOpenDialog(dialog);
      history.replaceState({}, '', `/studio/${id}`);
    } catch (failure) { setError(failure.message); }
    finally { setLoading(false); }
  }
  useEffect(() => {
    async function start() {
      try {
        const rows = await list();
        const id = location.pathname.match(/^\/studio\/([^/]+)/)?.[1];
        const first = id || (location.pathname === '/' && session.demo && rows.find(course => course.id === demoId)?.id);
        if (first) await open(first);
      } catch (failure) { setError(failure.message); }
      finally { setLoading(false); }
    }
    start();
  }, []);
  async function catalog() {
    setInitial(null); history.replaceState({}, '', '/studio'); setError('');
    try { await list(); } catch (failure) { setError(failure.message); }
  }
  if (initial && !loading) return <CourseEditor key={initial.id} initial={initial} session={session} onIdentity={onIdentity} catalog={catalog} initialDialog={openDialog} />;
  return <div className="catalog-page">
    <header className="topbar simple-bar"><Brand /><AccountMenu session={session} onIdentity={onIdentity} /></header>
    <main className="catalog">
      <div className="catalog-title"><div><h1>Courses</h1><p>Create and manage courses for your learners.</p></div><Button icon={Plus} variant="primary" onClick={() => setCreate(true)}>New course</Button></div>
      <ErrorMessage>{error}</ErrorMessage>
      {loading ? <Loading text="Loading courses…" /> : courses?.length ? <div className="course-gallery">{courses.map(course => <button key={course.id} className="course-card" onClick={() => open(course.id)}>
        <div className={`course-card-image ${course.id === demoId ? 'demo-cover' : ''}`}><BookOpen size={34} /></div>
        <div className="course-card-info"><span className="status-chip">{stateLabel(course)}</span><h2>{course.title}</h2><span className="course-card-link">Open course <ArrowRight size={15} /></span></div>
      </button>)}</div> : <div className="empty-state"><BookOpen size={29} /><h2>Create your first course</h2><Button variant="primary" icon={Plus} onClick={() => setCreate(true)}>New course</Button></div>}
    </main>
    {create && <StudioDialog name="create" close={() => setCreate(false)} courses={courses || []} onCreate={(course, dialog) => { setCreate(false); open(course.id, dialog); }} />}
  </div>;
}

function selectInitial(initial) {
  const stored = sessionStorage.getItem(`studio-node:${initial.id}`);
  if (initial.draft.nodes.some(node => node.id === stored)) return stored;
  return initial.draft.nodes.find(node => node.id === demoNode)?.id || initial.draft.nodes.find(isLearnable)?.id || initial.draft.nodes[0]?.id || '';
}

export function nodePath(node, nodes) {
  const path = [];
  let current = node;
  while (current) {
    path.unshift(current);
    current = nodes.find(item => item.id === current.parentId);
  }
  return path;
}

function nodeNumber(node, nodes) {
  return nodePath(node, nodes).map(item => nodes.filter(sibling => sibling.parentId === item.parentId && sibling.kind === item.kind).findIndex(sibling => sibling.id === item.id) + 1).join('.');
}

export function LessonCover({ node, nodes, cover, showArt = true }) {
  return <div className={`lesson-cover ${showArt && !cover ? 'binary-art' : ''}`} style={cover ? { backgroundImage: `linear-gradient(90deg, #0c2a32ee, #0c2a3233), url("${encodeURI(cover).replaceAll('"', '%22')}")` } : undefined}>
    <span className="lesson-kicker"><BookOpenText size={13} /> {cap(node.kind)} {nodeNumber(node, nodes)}</span>
    <h1>{node.title}</h1>
    <div className="lesson-meta"><span><Clock3 size={15} /> {node.minutes} min</span><span><ChartNoAxesColumnIncreasing size={15} /> {node.difficulty}</span></div>
  </div>;
}

function Outline({ draft, selected, select, hide, onAdd, onMenu, onMove, openDialog, activePanel }) {
  const [query, setQuery] = useState('');
  const [expanded, setExpanded] = useState(() => new Set(nodePath(draft.nodes.find(node => node.id === selected), draft.nodes).map(item => item.id)));
  const [over, setOver] = useState(null);
  const dragged = useRef(null);
  const childMap = new Map();
  for (const node of draft.nodes) {
    const pool = childMap.get(node.parentId) || [];
    pool.push(node); childMap.set(node.parentId, pool);
  }
  useEffect(() => {
    const parents = nodePath(draft.nodes.find(node => node.id === selected), draft.nodes).slice(0, -1);
    setExpanded(current => new Set([...current, ...parents.map(node => node.id)]));
  }, [selected]);
  const needle = query.trim().toLowerCase();
  function matches(node) {
    return node.title.toLowerCase().includes(needle) || node.description.toLowerCase().includes(needle)
      || node.blocks.some(block => JSON.stringify(block.content).toLowerCase().includes(needle))
      || (childMap.get(node.id) || []).some(matches);
  }
  function toggle(id) {
    setExpanded(current => {
      const next = new Set(current);
      if (next.has(id)) next.delete(id); else next.add(id);
      return next;
    });
  }
  function branch(node, depth) {
    if (needle && !matches(node)) return null;
    const children = childMap.get(node.id) || [];
    const visible = expanded.has(node.id) || !!needle;
    const nested = node.kind === 'module' || node.kind === 'section' || node.kind === 'topic' || node.kind === 'subtopic';
    const Icon = nested ? (node.kind === 'module' ? Layers3 : Folder) : node.kind === 'assessment' ? ClipboardList : FileText;
    const required = isLearnable(node) && !node.objectives.length;
    return <li key={node.id}>
      <div className={`tree-row ${selected === node.id ? 'selected' : ''} ${nested ? 'nested' : 'leaf'} ${over === node.id ? 'drop-target' : ''}`}
        style={{ '--depth': depth }} draggable onDragStart={event => {
          dragged.current = node.id; event.dataTransfer.setData('text/studio-node', node.id); event.dataTransfer.effectAllowed = 'move';
        }} onDragEnd={() => { dragged.current = null; setOver(null); }} onDragOver={event => {
          if (dragged.current && dragged.current !== node.id) { event.preventDefault(); setOver(node.id); }
        }} onDragLeave={() => setOver(null)} onDrop={event => {
          const from = event.dataTransfer.getData('text/studio-node');
          if (from) { event.preventDefault(); onMove(from, node, event.shiftKey); }
          setOver(null);
        }}>
        {nested || children.length ? <button className="tree-chevron" type="button" aria-label={`${visible ? 'Collapse' : 'Expand'} ${node.title}`} aria-expanded={visible} onClick={() => toggle(node.id)}>{visible ? <ChevronDown size={14} /> : <ChevronRight size={14} />}</button> : <span className="tree-indent" />}
        <button className="tree-main" type="button" aria-current={selected === node.id ? 'page' : undefined} onClick={() => {
          select(node.id);
          if (nested && !visible) toggle(node.id);
        }}><Icon size={15} className="tree-icon" /><span>{node.title}</span></button>
        {node.visibility === 'hidden' ? <EyeOff className="tree-status" size={12} aria-label="Hidden" />
          : required ? <span className="node-warning" title="Learning objectives missing" />
          : selected === node.id ? <span className="node-current" /> : null}
        <IconButton label={`Actions for ${node.title}`} icon={Ellipsis} className="tree-menu" onClick={() => onMenu(node.id)} />
      </div>
      {visible && children.length > 0 && <ul>{children.map(child => branch(child, depth + 1))}</ul>}
    </li>;
  }
  return <aside className={`outline sidebar ${activePanel === 'outline' ? 'mobile-show' : ''}`} aria-label="Curriculum navigator">
    <div className="sidebar-title"><h2>Course outline</h2><IconButton icon={PanelLeftClose} label="Collapse course outline" onClick={hide} /></div>
    <div className="outline-controls"><div className="search-control"><Search size={15} /><input placeholder="Search curriculum…" aria-label="Search curriculum" value={query} onChange={event => setQuery(event.target.value)} />{query && <button aria-label="Clear search" onClick={() => setQuery('')}>×</button>}</div></div>
    <div className="outline-list">
      <div className="outline-label"><span>CURRICULUM</span><IconButton icon={Plus} label="Add curriculum item" onClick={() => onAdd(null)} /></div>
      <ul className="curriculum">{(childMap.get(null) || []).map(node => branch(node, 0))}</ul>
      {needle && !draft.nodes.some(matches) && <p className="panel-empty">No items match your search.</p>}
      {!draft.nodes.length && <p className="panel-empty">Start by adding a module or section.</p>}
      <button className="add-module" onClick={() => onAdd(null)}><Plus size={15} /> Add module</button>
    </div>
    <div className="outline-footer">
      <button onClick={() => openDialog('assessment')}><ClipboardList size={17} /> Assessment Studio <ChevronRight size={14} /></button>
      <button onClick={() => openDialog('coverage')}><Target size={17} /> Syllabus coverage <ChevronRight size={14} /></button>
      <button onClick={() => openDialog('settings')}><Settings2 size={17} /> Course settings <ChevronRight size={14} /></button>
    </div>
  </aside>;
}

function Inspector({ node, block, course, draft, onNode, onBlock, pickTab, tab, show, hide, openDialog, activePanel }) {
  const matches = draft.mappings.filter(item => item.nodeId === node?.id);
  const [learningOpen, setLearningOpen] = useState(false);
  return <aside className={`inspector sidebar ${activePanel === 'props' ? 'mobile-show' : ''}`} aria-label="Properties inspector">
    <div className="sidebar-title"><h2>Properties</h2><IconButton icon={PanelRightClose} label="Collapse properties" onClick={hide} /></div>
    <div className="inspector-tabs"><button aria-pressed={tab === 'lesson'} onClick={() => pickTab('lesson')}>{node ? cap(node.kind) : 'Course'}</button><button aria-pressed={tab === 'block'} onClick={() => pickTab('block')} disabled={!block}>Block</button></div>
    <div className="inspector-scroll">
    {tab === 'block' && block ? <>
      <div className="inspector-content form-stack">
        <div className="property-name"><span className="property-icon"><Settings2 size={16} /></span><strong>{registry[block.type]?.label}</strong></div>
        <Field label="Layout"><Select value={block.width} onChange={event => onBlock({ width: event.target.value })}><option value="full">Full width</option><option value="narrow">Narrow</option></Select></Field>
        <Field label="Publishing status"><Select value={block.status} onChange={event => onBlock({ status: event.target.value })}><option value="ready">Ready</option><option value="draft">Draft</option></Select></Field>
        <label className="checkbox-line"><input type="checkbox" checked={block.hidden} onChange={event => onBlock({ hidden: event.target.checked })} /> Hide from learners</label>
        <label className="checkbox-line"><input type="checkbox" checked={block.locked} onChange={event => onBlock({ locked: event.target.checked })} /> Lock block content</label>
        <Button icon={SquarePen} disabled={block.locked} onClick={() => openDialog('edit-block', { blockId: block.id })}>Edit content</Button>
        <Button icon={Copy} onClick={() => openDialog('save-template', { kind: 'block', payload: block })}>Save as template</Button>
      </div>
      <div className="inspector-section"><h3>AI assistance</h3><Button icon={Sparkles} className="ai-inspector" onClick={() => openDialog('ai', { action: 'rewrite' })} disabled={block.locked}>Rewrite with AI</Button></div>
    </> : node ? <>
      <div className="inspector-content form-stack">
        <Field label={`${cap(node.kind)} title`}><input maxLength={250} value={node.title} onChange={event => onNode({ title: event.target.value })} /></Field>
        <Field label="Description"><textarea rows={3} value={node.description} placeholder="Add a description…" onChange={event => onNode({ description: event.target.value })} /></Field>
        <div className="properties-pair"><Field label="Difficulty"><Select value={node.difficulty} onChange={event => onNode({ difficulty: event.target.value })}>{difficulty.map(item => <option key={item}>{item}</option>)}</Select></Field>
          <Field label="Duration"><div className="suffix-input"><input type="number" min="0" max="1440" value={node.minutes} onChange={event => onNode({ minutes: Number(event.target.value) })} /><span>min</span></div></Field></div>
        <Field label="Visibility"><Select value={node.visibility} onChange={event => onNode({ visibility: event.target.value })}><option value="visible">Visible to learners</option><option value="hidden">Hidden</option></Select></Field>
      </div>
      <section className="inspector-section"><button className="inspector-section-toggle" aria-expanded={learningOpen} onClick={() => setLearningOpen(!learningOpen)}><span><Target size={16} /> Learning settings</span>{learningOpen ? <ChevronDown size={15} /> : <ChevronRight size={15} />}</button>
        {learningOpen && <div className="learning-settings form-stack">
          <Field label="Learning objectives"><textarea key={node.id + node.objectives.length} rows={4} defaultValue={node.objectives.join('\n')} onBlur={event => onNode({ objectives: event.target.value.split('\n').map(line => line.trim()).filter(Boolean) })} /></Field>
          <Field label="Completion criteria"><Select value={node.completion} onChange={event => onNode({ completion: event.target.value })}><option value="manual">Learner confirmation</option><option value="activity">Interactive activity</option><option value="assessment">Graded assessment</option></Select></Field>
          <Field label="Release date" hint="Uses your local time."><input type="datetime-local" defaultValue={node.releaseAt ? new Date(Date.parse(node.releaseAt) - new Date(node.releaseAt).getTimezoneOffset() * 60_000).toISOString().slice(0, 16) : ''} key={node.id} onBlur={event => onNode({ releaseAt: event.target.value ? new Date(event.target.value).toISOString() : '' })} /></Field>
          {draft.nodes.filter(item => item.id !== node.id && isLearnable(item)).length > 0 && <Field label="Prerequisites"><select multiple value={node.prerequisiteIds} onChange={event => onNode({ prerequisiteIds: [...event.target.selectedOptions].map(option => option.value) })}>{draft.nodes.filter(item => item.id !== node.id && isLearnable(item)).map(item => <option value={item.id} key={item.id}>{item.title}</option>)}</select></Field>}
        </div>}
      </section>
      <section className="inspector-section syllabus-panel"><h3><Layers3 size={16} /> Syllabus alignment</h3>
        <div className="syllabus-note"><span className="amber-dot" /><div><strong>{draft.metadata.provisional ? 'Provisional curriculum' : matches.length ? `${matches.length} mapping${matches.length === 1 ? '' : 's'}` : 'No mappings yet'}</strong><p>{draft.metadata.provisional ? 'Verify against the official syllabus.' : 'Review competency coverage.'}</p></div></div>
        <button className="link-button" onClick={() => openDialog('coverage')}>View syllabus mapping <ArrowRight size={13} /></button>
      </section>
      <section className="inspector-section ai-section"><h3><Sparkles size={16} /> AI Studio</h3><Button icon={Sparkles} className="ai-inspector" onClick={() => openDialog('ai')}>Generate lesson content</Button></section>
    </> : <div className="inspector-content"><p className="panel-empty">Select a curriculum item to edit its properties.</p><Button icon={Settings2} onClick={() => openDialog('settings')}>Course settings</Button></div>}
    </div>
  </aside>;
}

function BlockCard({ block, assessment, selected, index, count, pick, show, drop, update }) {
  const [menu, setMenu] = useState(false);
  const [inlineEdit, setInlineEdit] = useState(false);
  function edit() {
    pick(block.id);
    if (block.type === 'rich_text') setInlineEdit(true);
    else show('edit-block', { blockId: block.id });
  }
  return <article className={`block-card ${selected ? 'active-block' : ''} ${block.hidden ? 'hidden-block' : ''} ${block.width}`}
    aria-label={registry[block.type]?.label || 'Lesson block'}
    onDragOver={event => { if (event.dataTransfer.types.includes('text/studio-block')) event.preventDefault(); }}
    onDrop={event => { const from = event.dataTransfer.getData('text/studio-block'); if (from) { event.preventDefault(); drop(from, block.id); } }}>
    <div className="block-tools">
      <button type="button" className="icon-button drag-handle" draggable aria-label="Drag block to reorder" title="Drag block to reorder" disabled={block.locked} onDragStart={event => { event.dataTransfer.setData('text/studio-block', block.id); event.dataTransfer.effectAllowed = 'move'; }}><GripVertical size={16} /></button>
      <IconButton icon={SquarePen} label={`Edit ${registry[block.type]?.label || 'block'}`} onClick={edit} disabled={block.locked} />
      <IconButton icon={Ellipsis} label="Block actions" onClick={() => { pick(block.id); setMenu(!menu); }} aria-expanded={menu} />
      {menu && <div className="dropdown block-menu">
        <button onClick={() => { pick(block.id); setMenu(false); }}>Block properties</button>
        <button disabled={block.locked || index === 0} onClick={() => { drop(block.id, index - 1); setMenu(false); }}>Move up</button>
        <button disabled={block.locked || index >= count - 1} onClick={() => { drop(block.id, index + 1); setMenu(false); }}>Move down</button>
        <button onClick={() => { show('duplicate-block', { blockId: block.id }); setMenu(false); }}>Duplicate block</button>
        <button className="danger" disabled={block.locked} onClick={() => { show('delete-block', { blockId: block.id }); setMenu(false); }}>Delete block</button>
      </div>}
    </div>
    {(block.hidden || block.locked || block.status === 'draft') && <div className="block-flags">{block.hidden && <EyeOff size={13} />}{block.locked && <LockKeyhole size={13} />}{block.status === 'draft' && 'Draft'}</div>}
    <div className="block-inner" onDoubleClick={() => { if (!inlineEdit && !block.locked && ['heading', 'rich_text', 'learning_objectives', 'callout'].includes(block.type)) edit(); }}>
      {inlineEdit && !block.locked ? <div className="form-stack inline-rich">
        <Field label="Block title"><input value={block.content.title} onChange={event => update({ title: event.target.value })} /></Field>
        <Suspense fallback={<Loading text="Opening text editor…" />}>
          <RichEditor value={block.content} autoFocus onChange={update} />
        </Suspense>
        <Button onClick={() => setInlineEdit(false)}>Done editing</Button>
      </div> : <BlockRenderer block={block} assessment={assessment} />}
    </div>
  </article>;
}

function CourseEditor({ initial, session, onIdentity, catalog, initialDialog }) {
  const model = useCourse(initial, session.user.id);
  const { course, draft, status, message, edit, saveNow, accept, undo, redo, history: edits, recovery } = model;
  const [selected, setSelected] = useState(() => selectInitial(initial));
  const [selectedBlock, setSelectedBlock] = useState('');
  const [tab, setTab] = useState('lesson');
  const [left, setLeft] = useState(true);
  const [right, setRight] = useState(true);
  const [activePanel, setActivePanel] = useState(null);
  const [dialog, setDialog] = useState(initialDialog ? { name: initialDialog } : null);
  const [preview, setPreview] = useState(false);
  const [toast, setToast] = useState('');
  const [actionError, setActionError] = useState('');
  const [topMenu, setTopMenu] = useState(false);
  const content = useRef(null);
  const node = draft.nodes.find(item => item.id === selected);
  const block = node?.blocks.find(item => item.id === selectedBlock);
  function notify(text) { setToast(text); }
  useEffect(() => {
    if (!toast) return;
    const timer = setTimeout(() => setToast(''), 3600);
    return () => clearTimeout(timer);
  }, [toast]);
  function select(id) {
    setSelected(id); setSelectedBlock(''); setTab('lesson'); setActivePanel(null);
    sessionStorage.setItem(`studio-node:${initial.id}`, id);
    content.current?.scrollTo(0, 0);
  }
  function openDialog(name, props = {}) { setTopMenu(false); setDialog({ name, ...props }); }
  const keyboard = useRef({});
  keyboard.current = { node, undo, redo, saveNow };
  useEffect(() => {
    function listen(event) {
      if (document.querySelector('dialog[open]')) return;
      if (event.key === 'Escape') setActivePanel(null);
      if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') {
        event.preventDefault(); keyboard.current.saveNow().catch(failure => setActionError(failure.message)); return;
      }
      if (event.target.closest('input,textarea,select,button,[contenteditable]')) return;
      if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'z') {
        event.preventDefault(); if (event.shiftKey) keyboard.current.redo(); else keyboard.current.undo();
      }
      if (event.key === '/' && keyboard.current.node && isLearnable(keyboard.current.node)) { event.preventDefault(); setDialog({ name: 'add-block' }); }
    }
    window.addEventListener('keydown', listen);
    return () => window.removeEventListener('keydown', listen);
  }, []);
  function updateNode(patch, id = selected) {
    edit(draft => { const item = draft.nodes.find(node => node.id === id); if (item) Object.assign(item, patch); return draft; });
  }
  function updateBlock(id, patch) {
    edit(draft => {
      const item = draft.nodes.find(node => node.id === selected)?.blocks.find(block => block.id === id);
      if (item) Object.assign(item, patch);
      return draft;
    });
  }
  function pickBlock(id) { setSelectedBlock(id); setTab('block'); }
  function addBlock(type, template) {
    const next = template ? { ...structuredClone(template), id: newId(), locked: false } : createBlock(type);
    if (next.type === 'quiz' && !draft.assessments.some(item => item.id === next.content.assessmentId)) next.content.assessmentId = '';
    edit(draft => { draft.nodes.find(item => item.id === selected)?.blocks.push(next); return draft; });
    pickBlock(next.id);
    setDialog(template ? null : { name: 'edit-block', blockId: next.id });
  }
  function moveBlock(from, to) {
    if (from === to) return;
    edit(draft => {
      const blocks = draft.nodes.find(item => item.id === selected)?.blocks;
      const start = blocks?.findIndex(item => item.id === from) ?? -1;
      const finish = typeof to === 'number' ? to : blocks?.findIndex(item => item.id === to) ?? -1;
      if (start < 0 || finish < 0 || finish >= blocks.length || blocks[start].locked) return draft;
      blocks.splice(finish, 0, blocks.splice(start, 1)[0]);
      return draft;
    });
  }
  function moveNode(from, target, forceSibling = false) {
    const origin = draft.nodes.find(item => item.id === from);
    if (!origin || origin.id === target.id || nodePath(target, draft.nodes).some(item => item.id === from)) return;
    const canNest = allowedChildren[target.kind].includes(origin.kind);
    const parentId = canNest && !forceSibling ? target.id : target.parentId;
    const parentKind = draft.nodes.find(item => item.id === parentId)?.kind || 'course';
    if (!allowedChildren[parentKind].includes(origin.kind)) { notify(`A ${origin.kind} cannot go there.`); return; }
    edit(draft => {
      const index = draft.nodes.findIndex(item => item.id === from);
      const [moved] = draft.nodes.splice(index, 1);
      moved.parentId = parentId;
      if (parentId === target.id) draft.nodes.push(moved);
      else draft.nodes.splice(draft.nodes.findIndex(item => item.id === target.id), 0, moved);
      return draft;
    });
  }
  async function safeNavigate(fn) {
    try { setActionError(''); await saveNow(); await fn(); } catch (failure) { setActionError(failure.message); }
  }
  const module = nodePath(node, draft.nodes).find(item => item.kind === 'module');
  const lessonNumber = node && nodeNumber(node, draft.nodes);
  const savedLabel = { saved: 'All changes saved', saving: 'Saving…', unsaved: 'Unsaved changes', conflict: 'Save conflict', error: 'Save failed' }[status];
  const actions = [
    ['ai', 'AI Course Studio', Sparkles], ['history', 'Version history', History], ['learners', 'Learners & grades', ChartNoAxesColumnIncreasing],
    ['transfer', 'Import & export', Upload], ['templates', 'Lesson templates', Layers3], ['settings', 'Course settings', Settings2],
  ];

  if (preview) return <Player key="preview" preview data={{ id: course.id, ...draft }} initialNode={selected} onBack={() => setPreview(false)} />;
  return <div className="studio-shell">
    <header className="topbar">
      <button className="brand-link" onClick={() => safeNavigate(catalog)} aria-label="Go to courses"><Brand /></button>
      <div className="top-crumb"><button onClick={() => safeNavigate(catalog)}>Courses</button><ChevronRight size={15} /><span>{draft.metadata.title}</span></div>
      <div className="top-actions">
        <span className={`save-indicator ${status}`} role="status">{status === 'saved' ? <CloudCheck size={16} /> : status === 'error' || status === 'conflict' ? <CircleAlert size={16} /> : <CloudUpload size={16} />}<span>{savedLabel}</span></span>
        <Button icon={Eye} onClick={() => setPreview(true)} className="preview-button">Preview</Button>
        <Button icon={Upload} variant="primary" onClick={() => openDialog('publish')} className="publish-button">Publish</Button>
        <AccountMenu session={session} onIdentity={action => action === 'signout' ? onIdentity(action) : safeNavigate(() => onIdentity(action))} />
      </div>
    </header>
    <div className={`studio-layout ${left ? '' : 'no-left'} ${right ? '' : 'no-right'}`}>
      {left && <Outline draft={draft} selected={selected} select={select} hide={() => { setLeft(false); setActivePanel(null); }} onAdd={parentId => openDialog('add-node', { parentId })} onMenu={nodeId => openDialog('node-actions', { nodeId })} onMove={moveNode} openDialog={openDialog} activePanel={activePanel} />}
      <main className="editor">
        <div className="editor-bar">
          <div className="editor-heading">
            <IconButton icon={PanelLeftOpen} label="Show course outline" className={left ? 'mobile-only' : ''} onClick={() => { setLeft(true); setActivePanel(activePanel === 'outline' ? null : 'outline'); }} />
            <div><div className="editor-title"><h2>{node && !isLearnable(node) ? 'Curriculum editor' : 'Lesson editor'}</h2><span className={`state-tag ${course.state}`}><span />{stateLabel(course)}</span></div>
              <p>{module ? `Module ${nodeNumber(module, draft.nodes)}${node?.id !== module.id ? ` / ${cap(node.kind)} ${lessonNumber}` : ''}` : 'Course curriculum'}</p></div>
          </div>
          <div className="editor-actions">
            <div className="undo-group"><IconButton icon={Undo2} label="Undo" disabled={!edits.past.length} onClick={undo} /><IconButton icon={Redo2} label="Redo" disabled={!edits.future.length} onClick={redo} /></div>
            <button aria-label="Open version history" className="icon-button history-button" title="Version history" onClick={() => openDialog('history')}><History size={16} /></button>
            <div className="toolbar-menu"><IconButton icon={Ellipsis} label="Course tools" onClick={() => setTopMenu(!topMenu)} aria-expanded={topMenu} />{topMenu && <div className="dropdown">{actions.map(([key, title, Icon]) => <button key={key} onClick={() => openDialog(key)}><Icon size={15} /> {title}</button>)}</div>}</div>
            <Button icon={Plus} variant="accent" onClick={() => openDialog(node && isLearnable(node) ? 'add-block' : 'add-node', { parentId: node?.id ?? null })}>{node && isLearnable(node) ? 'Add block' : 'Add item'}<ChevronDown size={13} /></Button>
            <IconButton icon={PanelRightOpen} label="Show properties" className={right ? 'mobile-props' : ''} onClick={() => { setRight(true); setActivePanel(activePanel === 'props' ? null : 'props'); }} />
          </div>
        </div>
        <div className="editor-scroll" ref={content}>
          <div className="editor-canvas">
            {(actionError || message) && <div className="error-stack"><ErrorMessage>{actionError || message}</ErrorMessage>
              {status === 'conflict' ? <Button onClick={() => openDialog('recovery')}>Resolve conflict</Button> : status === 'error' ? <Button onClick={() => saveNow().catch(() => {})}>Retry save</Button> : <Button onClick={() => setActionError('')}>Dismiss</Button>}
            </div>}
            {recovery && <div className="recovery-bar">There is an unsaved draft from another revision. <Button onClick={() => openDialog('recovery')}>Review draft</Button></div>}
            {node && isLearnable(node) ? <>
              <LessonCover node={node} nodes={draft.nodes} cover={draft.metadata.cover} showArt={initial.id === demoId} />
              <div className="content-label"><span>LESSON CONTENT</span><span>{node.blocks.length} {node.blocks.length === 1 ? 'block' : 'blocks'}</span></div>
              {node.blocks.map((item, index) => <BlockCard key={item.id} block={item} assessment={draft.assessments.find(assessment => assessment.id === item.content.assessmentId)} selected={item.id === selectedBlock} index={index} count={node.blocks.length} pick={pickBlock} show={openDialog} drop={moveBlock} update={patch => edit(draft => {
                const block = draft.nodes.find(node => node.id === selected).blocks.find(block => block.id === item.id);
                Object.assign(block.content, patch);
                return draft;
              })} />)}
              <button className="insert-block" onClick={() => openDialog('add-block')}><Plus size={18} /> Add a content block <kbd>/</kbd></button>
            </> : node ? <div className="empty-state item-overview"><span className="large-icon"><Layers3 size={25} /></span><h1>{node.title}</h1>{node.description && <p>{node.description}</p>}
              <div className="overview-items">{draft.nodes.filter(item => item.parentId === node.id).map(item => <button key={item.id} onClick={() => select(item.id)}><FileText size={17} /> {item.title}<ChevronRight size={15} /></button>)}</div>
              <Button icon={Plus} variant="primary" onClick={() => openDialog('add-node', { parentId: node.id })}>Add item</Button></div>
              : <div className="empty-state"><span className="large-icon"><ListTree size={25} /></span><h1>{draft.metadata.title}</h1><p>Add a module, then create your first lesson.</p><Button icon={Plus} variant="primary" onClick={() => openDialog('add-node', { parentId: null })}>Add module</Button></div>}
          </div>
        </div>
      </main>
      {right && <Inspector node={node} block={block} course={course} draft={draft} onNode={updateNode} onBlock={patch => updateBlock(block.id, patch)} pickTab={setTab} tab={tab} show={right} hide={() => { setRight(false); setActivePanel(null); }} openDialog={openDialog} activePanel={activePanel} />}
      {activePanel && <button className="mobile-overlay" aria-label="Dismiss side panel" onClick={() => setActivePanel(null)} />}
    </div>
    {dialog && <StudioDialog name={dialog.name} detail={dialog} close={() => setDialog(null)} open={openDialog} ctx={{
      course, draft, node, block, user: session.user, model, edit, select, saveNow, accept, addBlock, updateBlock, notify, updateNode,
    }} />}
    {toast && <div className="toast" role="status"><Check size={16} />{toast}</div>}
  </div>;
}
