import { useEffect, useRef, useState } from 'react';
import { ArrowLeft, ArrowRight, Award, BookOpenText, Bookmark, Check, ChevronRight, CircleCheck, Clock3, NotebookPen, PanelLeftOpen } from 'lucide-react';
import { api } from './api.js';
import { BlockRenderer } from './blocks.jsx';
import { isLearnable } from './model.js';
import { grade, totals } from './grading.js';
import { AccountMenu, LessonCover, nodePath } from './studio.jsx';
import { Brand, Button, ErrorMessage, Field, IconButton, Loading, Modal } from './ui.jsx';

export function LearnerHome({ session, onIdentity }) {
  const [courses, setCourses] = useState(null);
  const [course, setCourse] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  async function open(id) {
    setLoading(true); setError('');
    try { setCourse(await api(`/learn/${id}`)); history.replaceState({}, '', `/learn/${id}`); }
    catch (failure) { setError(failure.message); } finally { setLoading(false); }
  }
  useEffect(() => {
    api('/learn').then(rows => {
      setCourses(rows);
      const id = location.pathname.match(/^\/learn\/([^/]+)/)?.[1];
      if (id || (session.demo && rows.length === 1)) return open(id || rows[0].id);
      setLoading(false);
    }).catch(failure => { setError(failure.message); setLoading(false); });
  }, []);
  if (course && !loading) return <Player key={course.id} data={course} onData={setCourse} account={<AccountMenu session={session} onIdentity={onIdentity} />} onBack={() => { setCourse(null); history.replaceState({}, '', '/learn'); }} />;
  return <div className="catalog-page"><header className="topbar simple-bar"><Brand /><AccountMenu session={session} onIdentity={onIdentity} /></header><main className="catalog">
    <div className="catalog-title"><div><h1>My courses</h1><p>Resume a course or explore your enrolled lessons.</p></div></div>
    <ErrorMessage>{error}</ErrorMessage>
    {loading ? <Loading /> : courses?.length ? <div className="course-gallery">{courses.map(item => <button className="course-card" key={item.id} onClick={() => open(item.id)}>
      <div className="course-card-image"><BookOpenText size={34} /></div><div className="course-card-info"><h2>{item.title}</h2><span className="course-card-link">Continue learning <ArrowRight size={15} /></span></div>
    </button>)}</div> : <div className="empty-state"><BookOpenText size={30} /><h2>No enrolled courses yet</h2><p>Your courses appear here after an instructor enrols you.</p></div>}
  </main></div>;
}

function orderedNodes(nodes) {
  const out = [];
  function visit(parentId) {
    for (const node of nodes.filter(item => item.parentId === parentId)) { out.push(node); visit(node.id); }
  }
  visit(null);
  return out;
}

export function Player({ data, onData, initialNode, preview = false, onBack, account }) {
  const nodes = orderedNodes(data.nodes.filter(node => !preview || nodePath(node, data.nodes).every(item => item.visibility === 'visible')));
  const lessons = nodes.filter(isLearnable);
  const progress = data.progress || [];
  const completed = new Set(progress.filter(item => item.completed).map(item => item.node_id));
  const [selected, setSelected] = useState(() => {
    const prefer = initialNode || progress.find(item => lessons.some(node => node.id === item.node_id && !node.locked))?.node_id;
    return lessons.find(node => node.id === prefer && !node.locked)?.id || lessons.find(node => !node.locked)?.id;
  });
  const [quiz, setQuiz] = useState(null);
  const [certificate, setCertificate] = useState(null);
  const [noteOpen, setNoteOpen] = useState(false);
  const [notes, setNotes] = useState(data.notes || []);
  const [openNav, setOpenNav] = useState(false);
  const [large, setLarge] = useState(false);
  const [lowData, setLowData] = useState(false);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const activity = useRef(new Set());
  const dataRef = useRef(data);
  dataRef.current = data;
  const lesson = lessons.find(node => node.id === selected);
  const index = lessons.findIndex(node => node.id === selected);
  const note = notes.find(item => item.node_id === selected);
  const playerPath = `/learn/${data.id}`;
  useEffect(() => {
    if (preview || !selected) return;
    let live = true;
    api(`${playerPath}/progress/${selected}`, 'PUT', { complete: false }).then(result => {
      if (live) onData({ ...dataRef.current, progress: result });
    }).catch(failure => { if (live) setError(failure.message); });
    return () => { live = false; };
  }, [selected]);
  function choose(id) {
    setError(''); setOpenNav(false); setSelected(id); setNoteOpen(false);
    document.querySelector('.player-main')?.scrollTo(0, 0);
  }
  async function report(blockId, complete = false) {
    if (preview || !selected) return;
    if (blockId && activity.current.has(blockId)) return;
    if (blockId) activity.current.add(blockId);
    setBusy(complete); setError('');
    try {
      await api(`${playerPath}/progress/${selected}`, 'PUT', { blockId, complete });
      if (complete) onData(await api(playerPath));
    } catch (failure) {
      if (blockId) activity.current.delete(blockId);
      setError(failure.message);
    } finally { setBusy(false); }
  }
  async function saveNote(text, bookmarked) {
    const result = await api(`${playerPath}/notes/${selected}`, 'PUT', { note: text, bookmarked: !!bookmarked });
    setNotes(current => [...current.filter(item => item.node_id !== selected), result]);
  }
  return <div className={`player-shell ${large ? 'large-type' : ''}`}>
    <header className="topbar player-bar"><Button icon={ArrowLeft} onClick={onBack}>{preview ? 'Back to editor' : 'My courses'}</Button><div className="player-title">{data.metadata.title} {preview && <span className="state-tag draft">Learner preview</span>}</div><div className="top-actions"><IconButton icon={PanelLeftOpen} label="Show lesson navigation" className="mobile-only" onClick={() => setOpenNav(!openNav)} />{account}</div></header>
    <div className="player-layout">
      <aside className={`player-nav ${openNav ? 'mobile-show' : ''}`}>
        <div className="sidebar-title"><h2>Course content</h2></div>
        {!preview && <div className="player-progress"><span>{lessons.filter(node => completed.has(node.id)).length} of {lessons.length} lessons complete</span><progress max={lessons.length || 1} value={lessons.filter(node => completed.has(node.id)).length} /></div>}
        <ul>{nodes.map(node => isLearnable(node)
          ? <li key={node.id}><button className={`player-nav-item ${selected === node.id ? 'selected' : ''}`} disabled={node.locked} aria-current={selected === node.id ? 'page' : undefined} onClick={() => choose(node.id)}>
              {completed.has(node.id) ? <CircleCheck size={15} /> : <BookOpenText size={15} />}<span>{node.title}</span>{node.locked && <small>Locked</small>}</button></li>
          : <li key={node.id} className="player-module">{node.title}</li>)}</ul>
        <div className="player-preferences">
          <label><input type="checkbox" checked={large} onChange={event => setLarge(event.target.checked)} /> Larger text</label>
          <label><input type="checkbox" checked={lowData} onChange={event => setLowData(event.target.checked)} /> Low data mode</label>
        </div>
      </aside>
      <main className="player-main"><div className="editor-canvas">
        <ErrorMessage>{error}</ErrorMessage>
        {lesson ? <>
          <LessonCover node={lesson} nodes={nodes} cover={lowData ? '' : data.metadata.cover} showArt={!lowData && data.id === 'zimsec-computer-science'} />
          {!preview && <div className="learner-tools"><Button icon={NotebookPen} onClick={() => setNoteOpen(true)}>My notes</Button><Button icon={Bookmark} onClick={() => saveNote(note?.note || '', !note?.bookmarked).catch(failure => setError(failure.message))}>{note?.bookmarked ? 'Bookmarked' : 'Bookmark'}</Button></div>}
          {lesson.blocks.filter(block => !block.hidden && block.status === 'ready').map(block => lowData && ['image', 'media'].includes(block.type)
            ? <details key={block.id} className="block-card"><summary>Show media</summary><BlockRenderer block={block} /></details>
            : <article key={block.id} className={`block-card player-block ${block.width}`}><div className="block-inner"><BlockRenderer block={block} assessment={data.assessments.find(item => item.id === block.content.assessmentId)} onAssessment={setQuiz} onActivity={() => report(block.id)} /></div></article>)}
          <div className="player-bottom"><Button icon={ArrowLeft} disabled={index < 1 || lessons[index - 1].locked} onClick={() => choose(lessons[index - 1].id)}>Previous</Button>
            {!preview && <Button icon={Check} variant="primary" disabled={busy || completed.has(selected)} onClick={() => report(undefined, true)}>{completed.has(selected) ? 'Lesson completed' : 'Mark lesson complete'}</Button>}
            <Button disabled={index >= lessons.length - 1 || lessons[index + 1].locked} onClick={() => choose(lessons[index + 1].id)}>Next <ArrowRight size={15} /></Button></div>
          {!preview && data.metadata.certificate && lessons.every(node => completed.has(node.id)) &&
            <Button icon={Award} onClick={async () => {
              setError('');
              try { setCertificate(await api(`${playerPath}/certificate`, 'POST')); } catch (failure) { setError(failure.message); }
            }}>View completion certificate</Button>}
        </> : <div className="empty-state"><BookOpenText size={27} /><h1>No available lessons</h1><p>Published lessons appear here as they become available.</p></div>}
      </div></main>
    </div>
    {certificate && <Modal title="Completion certificate" close={() => setCertificate(null)}>
      <div className="certificate"><Award size={32} /><p>This certifies that</p><h2>{certificate.learner_name}</h2><p>completed</p><h3>{certificate.course_title}</h3><small>{certificate.issued_at.slice(0, 10)} · Version {certificate.version}</small><small>{certificate.id}</small></div>
      <div className="modal-actions"><Button onClick={() => setCertificate(null)}>Close</Button><Button variant="primary" onClick={() => window.print()}>Print certificate</Button></div>
    </Modal>}
    {noteOpen && <NotesModal note={note} close={() => setNoteOpen(false)} save={saveNote} />}
    {quiz && <QuizModal preview={preview} course={data.id} assessment={data.assessments.find(item => item.id === quiz)} close={() => setQuiz(null)} />}
  </div>;
}

function NotesModal({ note, close, save }) {
  const [text, setText] = useState(note?.note || '');
  const [error, setError] = useState('');
  return <Modal title="My lesson notes" description="Your notes are stored privately with your learner account." close={close}>
    <Field label="Notes"><textarea rows={8} value={text} onChange={event => setText(event.target.value)} /></Field>
    <ErrorMessage>{error}</ErrorMessage>
    <div className="modal-actions"><Button onClick={close}>Cancel</Button><Button variant="primary" onClick={async () => { try { await save(text, note?.bookmarked); close(); } catch (failure) { setError(failure.message); } }}>Save notes</Button></div>
  </Modal>;
}

function QuizModal({ preview, course, assessment, close }) {
  const [attempt, setAttempt] = useState(null);
  const [answers, setAnswers] = useState({});
  const [result, setResult] = useState(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [now, setNow] = useState(Date.now());
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, []);
  async function start() {
    setError(''); setBusy(true);
    try {
      setAttempt(preview ? { questions: assessment.questions, id: 'preview' } : await api(`/learn/${course}/assessments/${assessment.id}/start`, 'POST'));
    } catch (failure) { setError(failure.message); } finally { setBusy(false); }
  }
  async function submit() {
    setError(''); setBusy(true);
    try {
      if (preview) {
        const feedback = grade(assessment, answers);
        setResult({ ...totals(feedback), status: 'preview', feedback });
      } else setResult(await api(`/learn/${course}/attempts/${attempt.id}/submit`, 'POST', { answers }));
    } catch (failure) { setError(failure.message); } finally { setBusy(false); }
  }
  const remaining = attempt?.deadline ? Math.max(0, Math.ceil((attempt.deadline - now) / 1000)) : null;
  return <Modal title={assessment.title} description={assessment.instructions} close={close} wide>
    <ErrorMessage>{error}</ErrorMessage>
    {result ? <div className="quiz-result">
      <h3>{result.score} / {result.possible} marks</h3><p>{result.status === 'submitted' ? 'Your teacher will review the written responses.' : result.status === 'preview' ? 'Preview result' : 'Assessment graded'}</p>
      {result.feedback.map((item, i) => <div className="result-row" key={item.id}><strong>Question {i + 1}</strong><span>{item.marks ?? 'Pending'} / {item.possible}</span>{item.feedback && <p>{item.feedback}</p>}</div>)}
      <div className="modal-actions"><Button variant="primary" onClick={close}>Done</Button></div>
    </div> : attempt ? <form onSubmit={event => { event.preventDefault(); submit(); }}>
      {remaining !== null && <div className="timer" role="timer"><Clock3 size={16} /> {Math.floor(remaining / 60)}:{String(remaining % 60).padStart(2, '0')} remaining</div>}
      {attempt.questions.map((question, index) => <fieldset key={question.id} className="question-field"><legend>{index + 1}. {question.prompt} <small>({question.marks} marks)</small></legend>
        {['essay', 'short'].includes(question.type)
          ? <Field label="Your answer"><textarea rows={question.type === 'essay' ? 5 : 2} value={answers[question.id] || ''} onChange={event => setAnswers({ ...answers, [question.id]: event.target.value })} /></Field>
          : <div className="assessment-options">{question.options.map(option => {
            const multiple = question.type === 'multiple';
            const selected = answers[question.id];
            return <label key={option}><input type={multiple ? 'checkbox' : 'radio'} name={question.id} checked={multiple ? (selected || []).includes(option) : selected === option} onChange={event => setAnswers({ ...answers, [question.id]: !multiple ? option : event.target.checked ? [...(selected || []), option] : selected.filter(item => item !== option) })} />{option}</label>;
          })}</div>}
      </fieldset>)}
      <div className="modal-actions"><Button type="submit" variant="primary" disabled={busy} >Submit assessment</Button></div>
    </form> : <div className="modal-actions"><Button onClick={close}>Cancel</Button><Button variant="primary" icon={ArrowRight} onClick={start} disabled={busy}>Begin assessment</Button></div>}
  </Modal>;
}
