import { lazy, Suspense, useState } from 'react';
import {
  ArrowDown, ArrowLeft, ArrowRight, ArrowUp, Binary, Braces, ChartNoAxesCombined, Check, ChevronDown, CircleCheck,
  CircleHelp, Cpu, FileText, GalleryHorizontalEnd, Heading2, Image, Info, Lightbulb, ListChecks, ListOrdered,
  ListTree, Minus, Network, PanelsTopLeft, Play, Plus, Rows3, SquarePen, Table2, Target, UnfoldHorizontal, Video,
} from 'lucide-react';
import { makeBlock } from './model.js';
import { Button, CheckLine, ErrorMessage, Field, IconButton, Loading, Select, filePayload } from './ui.jsx';
import { RichDocument } from './richDocument.jsx';

export const RichEditor = lazy(() => import('./richEditor.jsx'));

export const registry = {
  rich_text: { label: 'Text', group: 'Text', icon: FileText, initial: { title: 'Text block', text: '' } },
  heading: { label: 'Heading', group: 'Text', icon: Heading2, initial: { text: 'New heading' } },
  learning_objectives: { label: 'Learning objectives', group: 'Text', icon: Target, initial: { items: ['Describe the main idea.'] } },
  checklist: { label: 'Checklist', group: 'Interactive', icon: ListChecks, initial: { title: 'Checklist', items: ['Complete the first step.'] } },
  callout: { label: 'Callout', group: 'Text', icon: Lightbulb, initial: { title: 'Remember', text: '', tone: 'info' } },
  worked_example: { label: 'Worked example', group: 'Text', icon: ListOrdered, initial: { title: 'Worked example', prompt: '', steps: ['Describe the first step.'] } },
  image: { label: 'Image', group: 'Media & layout', icon: Image, initial: { url: '', alt: '', caption: '' } },
  media: { label: 'Media or resource', group: 'Media & layout', icon: Video, initial: { url: '', title: 'Resource', mediaType: 'video', transcript: '' } },
  accordion: { label: 'Accordion', group: 'Media & layout', icon: PanelsTopLeft, initial: { title: 'Read more', sections: [{ title: 'Details', text: '' }] } },
  table: { label: 'Table', group: 'Media & layout', icon: Table2, initial: { caption: '', headers: ['Column 1', 'Column 2'], rows: [['', '']] } },
  flashcards: { label: 'Flashcards', group: 'Interactive', icon: GalleryHorizontalEnd, initial: { cards: [{ front: 'Question', back: 'Answer' }] } },
  binary_simulator: { label: 'Binary converter', group: 'STEM', icon: Binary, initial: { initial: 0 } },
  logic_gate: { label: 'Logic gate simulator', group: 'STEM', icon: Cpu, initial: { gate: 'AND' } },
  topology: { label: 'Network topology', group: 'STEM', icon: Network, initial: { topology: 'Star' } },
  ordering: { label: 'Ordering exercise', group: 'Interactive', icon: ListTree, initial: { title: 'Ordering exercise', prompt: 'Arrange the items in the correct order.', items: ['First', 'Second'] } },
  matching: { label: 'Matching exercise', group: 'Interactive', icon: UnfoldHorizontal, initial: { title: 'Matching exercise', pairs: [{ left: 'Term A', right: 'Answer A' }, { left: 'Term B', right: 'Answer B' }] } },
  fill_blank: { label: 'Fill in the blank', group: 'Interactive', icon: SquarePen, initial: { prompt: 'A ___ is a binary digit.', answers: ['bit'] } },
  programming: { label: 'Programming trace', group: 'STEM', icon: Braces, initial: { title: 'Programming trace', prompt: 'Predict the output.', starter: 'PRINT 2 + 2', expectedOutput: '4' } },
  data_filter: { label: 'Database filtering', group: 'STEM', icon: Rows3, initial: { title: 'Database filtering', prompt: 'Select the matching rows.', columns: ['Name', 'Value'], rows: [['A', '1'], ['B', '2']], expected: [1] } },
  graph: { label: 'Linear graph plotter', group: 'STEM', icon: ChartNoAxesCombined, initial: { title: 'Linear graph', slope: 1, intercept: 0 } },
  quiz: { label: 'Assessment', group: 'Assessment', icon: CircleHelp, initial: { assessmentId: '' } },
  rubric: { label: 'Marking rubric', group: 'Assessment', icon: ListChecks, initial: { title: 'Marking rubric', criteria: [{ criterion: 'Understanding', description: 'Explain the main ideas clearly.', marks: 5 }] } },
  divider: { label: 'Divider', group: 'Media & layout', icon: Minus, initial: {} },
};

export function createBlock(type) { return makeBlock(type, structuredClone(registry[type].initial)); }

function inline(text) {
  return text.split(/(\*\*[^*]+\*\*|`[^`]+`)/g).map((part, index) => part.startsWith('**') && part.endsWith('**')
    ? <strong key={index}>{part.slice(2, -2)}</strong>
    : part.startsWith('`') && part.endsWith('`') ? <code key={index}>{part.slice(1, -1)}</code> : part);
}
function Text({ text }) {
  return text ? <div className="prose">{text.split(/\n\s*\n/).map((paragraph, index) => {
    const lines = paragraph.split('\n');
    if (lines.every(line => /^[-*] /.test(line))) return <ul key={index}>{lines.map((line, i) => <li key={i}>{inline(line.slice(2))}</li>)}</ul>;
    if (lines.every(line => /^\d+\. /.test(line))) return <ol key={index}>{lines.map((line, i) => <li key={i}>{inline(line.replace(/^\d+\. /, ''))}</li>)}</ol>;
    if (lines.every(line => /^> /.test(line))) return <blockquote key={index}>{lines.map(line => line.slice(2)).join('\n')}</blockquote>;
    return <p key={index}>{inline(paragraph)}</p>;
  })}</div> : <p className="empty-text">Add text to this block.</p>;
}
export function BlockHeading({ icon: Icon, title, tone = 'blue', badge }) {
  return <div className="block-heading"><span className={`block-icon ${tone}`}><Icon size={17} /></span><h3>{title}</h3>{badge && <span className="block-badge">{badge}</span>}</div>;
}

function BinaryConverter({ initial, onActivity }) {
  const [decimal, setDecimal] = useState(initial);
  const [decimalText, setDecimalText] = useState(String(initial));
  const [binaryText, setBinaryText] = useState(initial.toString(2).padStart(8, '0'));
  const bits = decimal.toString(2).padStart(8, '0').split('');
  function change(value) {
    setDecimal(value); setDecimalText(String(value)); setBinaryText(value.toString(2).padStart(8, '0')); onActivity?.();
  }
  return <>
    <BlockHeading icon={Binary} title="Binary number converter" tone="purple" badge="Interactive" />
    <p className="block-lead">Toggle the bits to see how a binary number changes its decimal value.</p>
    <div className="bit-grid">{bits.map((bit, index) => <div key={index}><span>{2 ** (7 - index)}</span><button aria-label={`Toggle bit ${7 - index}`} aria-pressed={bit === '1'} onClick={() => change(decimal ^ (1 << (7 - index)))}>{bit}</button></div>)}</div>
    <div className="converter-values">
      <Field label="Binary"><input aria-label="Binary value" value={binaryText} inputMode="numeric" maxLength={8} onChange={event => {
        const value = event.target.value;
        if (!/^[01]{0,8}$/.test(value)) return;
        setBinaryText(value);
        const parsed = value ? parseInt(value, 2) : 0;
        setDecimal(parsed); setDecimalText(String(parsed)); if (value) onActivity?.();
      }} /></Field>
      <Field label="Decimal"><input aria-label="Decimal value" value={decimalText} inputMode="numeric" maxLength={3} onChange={event => {
        const value = event.target.value;
        if (!/^\d{0,3}$/.test(value) || Number(value) > 255) return;
        setDecimalText(value); setDecimal(Number(value)); setBinaryText(Number(value).toString(2).padStart(8, '0')); if (value) onActivity?.();
      }} /></Field>
    </div>
  </>;
}

function Gate({ gate: initial, onActivity }) {
  const [gate, setGate] = useState(initial);
  const [a, setA] = useState(false);
  const [b, setB] = useState(false);
  const values = { AND: a && b, OR: a || b, XOR: a !== b, NAND: !(a && b), NOR: !(a || b), XNOR: a === b, NOT: !a };
  return <><BlockHeading icon={Cpu} title="Logic gate simulator" tone="purple" badge="Interactive" /><p className="block-lead">Select a gate and change its inputs to inspect the output.</p>
    <div className="gate-layout">
      <div><Button onClick={() => { setA(!a); onActivity?.(); }}>A = {Number(a)}</Button>{gate !== 'NOT' && <Button onClick={() => { setB(!b); onActivity?.(); }}>B = {Number(b)}</Button>}</div>
      <Select aria-label="Logic gate" value={gate} onChange={event => { setGate(event.target.value); onActivity?.(); }}>{Object.keys(values).map(item => <option key={item}>{item}</option>)}</Select>
      <strong className={values[gate] ? 'bit-on' : ''} aria-live="polite">Output = {Number(values[gate])}</strong>
    </div></>;
}

function Topology({ topology: initial, onActivity }) {
  const [type, setType] = useState(initial);
  const types = ['Star', 'Ring', 'Bus', 'Mesh'];
  const points = type === 'Bus' ? [[65, 45], [135, 45], [205, 45], [275, 45], [345, 45]]
    : [[200, 30], [293, 68], [263, 147], [137, 147], [107, 68]];
  const edges = type === 'Star' ? points.map(point => [point, [200, 94]]) : type === 'Bus' ? points.map(point => [point, [point[0], 103]])
    : type === 'Ring' ? points.map((point, i) => [point, points[(i + 1) % points.length]])
      : points.flatMap((point, i) => points.slice(i + 1).map(other => [point, other]));
  return <><BlockHeading icon={Network} title="Network topology visualisation" tone="purple" badge="Interactive" />
    <div className="segmented topology-types">{types.map(item => <button key={item} aria-pressed={type === item} onClick={() => { setType(item); onActivity?.(); }}>{item}</button>)}</div>
    <svg className="topology" viewBox="0 0 400 175" aria-label={`${type} network with five nodes`} role="img">
      {type === 'Bus' && <line x1="50" x2="350" y1="103" y2="103" />}
      {edges.map(([[x1, y1], [x2, y2]], index) => <line key={index} {...{ x1, y1, x2, y2 }} />)}
      {(type === 'Star' ? [...points, [200, 94]] : points).map(([x, y], index) => <g key={index}><circle cx={x} cy={y} r="16" /><text x={x} y={y + 4} textAnchor="middle">{index < 5 ? index + 1 : 'H'}</text></g>)}
    </svg></>;
}

function Flashcards({ cards, onActivity }) {
  const [index, setIndex] = useState(0);
  const [flipped, setFlipped] = useState(false);
  const card = cards[index % (cards.length || 1)];
  return <><BlockHeading icon={GalleryHorizontalEnd} title="Flashcards" tone="purple" badge="Interactive" />
    {card ? <><button className="flashcard" onClick={() => { setFlipped(!flipped); if (!flipped) onActivity?.(); }}>
      <span>{flipped ? 'Answer' : 'Question'}</span><strong>{flipped ? card.back : card.front}</strong><small>Click to flip</small>
    </button><div className="flashcard-nav"><IconButton icon={ArrowLeft} label="Previous card" disabled={index === 0} onClick={() => { setIndex(index - 1); setFlipped(false); }} /><span>{index + 1} / {cards.length}</span><IconButton icon={ArrowRight} label="Next card" disabled={index >= cards.length - 1} onClick={() => { setIndex(index + 1); setFlipped(false); }} /></div></> : <p className="empty-text">Add a card to get started.</p>}</>;
}

function Ordering({ content, onActivity }) {
  const [order, setOrder] = useState(() => content.items.map((_, index) => index).reverse());
  const [result, setResult] = useState('');
  function move(index, direction) {
    const updated = [...order];
    const target = index + direction;
    if (target < 0 || target >= updated.length) return;
    [updated[index], updated[target]] = [updated[target], updated[index]];
    setOrder(updated); setResult('');
  }
  return <><BlockHeading icon={ListOrdered} title={content.title} tone="purple" badge="Interactive" /><p className="block-lead">{content.prompt}</p>
    <ol className="ordering">{order.map((key, index) => <li key={key}><span>{content.items[key]}</span><IconButton icon={ArrowUp} label={`Move ${content.items[key]} up`} disabled={!index} onClick={() => move(index, -1)} /><IconButton icon={ArrowDown} label={`Move ${content.items[key]} down`} disabled={index === order.length - 1} onClick={() => move(index, 1)} /></li>)}</ol>
    <Button onClick={() => { const correct = order.every((value, index) => value === index); setResult(correct ? 'Correct order.' : 'Try a different order.'); if (correct) onActivity?.(); }}>Check order</Button> <span role="status">{result}</span></>;
}

function Matching({ content, onActivity }) {
  const [answers, setAnswers] = useState({});
  const [result, setResult] = useState('');
  return <><BlockHeading icon={UnfoldHorizontal} title={content.title} tone="purple" badge="Interactive" />
    <div className="match-grid">{content.pairs.map((pair, index) => <Field key={index} label={pair.left}><Select value={answers[index] || ''} onChange={event => setAnswers({ ...answers, [index]: event.target.value })}><option value="">Choose a match</option>{[...new Set(content.pairs.map(item => item.right))].sort().map(item => <option key={item}>{item}</option>)}</Select></Field>)}</div>
    <Button onClick={() => { const good = content.pairs.every((pair, index) => answers[index] === pair.right); setResult(good ? 'All matches are correct.' : 'Review your matches.'); if (good) onActivity?.(); }}>Check matches</Button> <span role="status">{result}</span>
  </>;
}

function TextActivity({ content, programming, onActivity }) {
  const [responses, setResponses] = useState({});
  const [result, setResult] = useState('');
  const answers = programming ? [content.expectedOutput] : content.answers;
  return <><BlockHeading icon={programming ? Braces : SquarePen} title={programming ? content.title : 'Fill in the blank'} tone="purple" badge="Interactive" />
    <p className="block-lead">{content.prompt}</p>{programming && <pre>{content.starter}</pre>}
    <div className="match-grid">{answers.map((_, index) => <Field key={index} label={programming ? 'Output' : `Blank ${index + 1}`}><input value={responses[index] || ''} onChange={event => setResponses({ ...responses, [index]: event.target.value })} /></Field>)}</div>
    <Button onClick={() => { const correct = answers.every((answer, index) => answer.trim().toLowerCase() === responses[index]?.trim().toLowerCase()); setResult(correct ? 'Correct.' : 'Try again.'); if (correct) onActivity?.(); }}>Check answer</Button> <span role="status">{result}</span></>;
}

function DataFilter({ content, onActivity }) {
  const [selected, setSelected] = useState([]);
  const [result, setResult] = useState('');
  return <><BlockHeading icon={Rows3} title={content.title} tone="purple" badge="Interactive" />
    <p className="block-lead">{content.prompt}</p>
    <div className="table-scroll"><table><thead><tr><th scope="col">Select</th>{content.columns.map((label, i) => <th key={i} scope="col">{label}</th>)}</tr></thead>
      <tbody>{content.rows.map((row, index) => <tr key={index}><td><input type="checkbox" aria-label={`Select row ${index + 1}`} checked={selected.includes(index)} onChange={event => setSelected(event.target.checked ? [...selected, index] : selected.filter(item => item !== index))} /></td>{row.map((cell, i) => <td key={i}>{cell}</td>)}</tr>)}</tbody>
    </table></div><Button onClick={() => { const correct = content.expected.length === selected.length && content.expected.every(index => selected.includes(index)); setResult(correct ? 'Correct rows selected.' : 'Review the filter condition.'); if (correct) onActivity?.(); }}>Check selection</Button> <span role="status">{result}</span>
  </>;
}

function Graph({ content, onActivity }) {
  const [slope, setSlope] = useState(content.slope);
  const [intercept, setIntercept] = useState(content.intercept);
  return <><BlockHeading icon={ChartNoAxesCombined} title={content.title} tone="purple" badge="Interactive" /><div className="graph-controls">
    <Field label="Slope"><input type="number" min="-100" max="100" value={slope} onChange={event => { setSlope(Number(event.target.value)); onActivity?.(); }} /></Field>
    <Field label="Intercept"><input type="number" min="-100" max="100" value={intercept} onChange={event => { setIntercept(Number(event.target.value)); onActivity?.(); }} /></Field>
  </div><svg className="graph" viewBox="0 0 400 200" aria-label={`Plot of y = ${slope}x + ${intercept}`} role="img">
    {[...Array(21)].map((_, index) => <line key={`x${index}`} x1={index * 20} x2={index * 20} y1="0" y2="200" className={index === 10 ? 'axis' : ''} />)}
    {[...Array(11)].map((_, index) => <line key={`y${index}`} y1={index * 20} y2={index * 20} x1="0" x2="400" className={index === 5 ? 'axis' : ''} />)}
    <line className="plot" x1="0" x2="400" y1={100 - (-10 * slope + intercept) * 20} y2={100 - (10 * slope + intercept) * 20} />
  </svg></>;
}

function Checklist({ content, onActivity }) {
  const [checked, setChecked] = useState([]);
  return <><BlockHeading icon={ListChecks} title={content.title} /><div className="assessment-options">{content.items.map((item, index) => <label key={index}><input type="checkbox" checked={checked.includes(index)} onChange={event => {
    const next = event.target.checked ? [...checked, index] : checked.filter(key => key !== index);
    setChecked(next); if (next.length === content.items.length) onActivity?.();
  }} />{item}</label>)}</div></>;
}

function mediaEmbed(url) {
  try {
    const parsed = new URL(url);
    const host = parsed.hostname.replace(/^www\./, '');
    const id = host === 'youtu.be' ? parsed.pathname.slice(1) : host === 'youtube.com' ? parsed.searchParams.get('v') || parsed.pathname.split('/').at(-1) : '';
    if (id && /^[\w-]{11}$/.test(id)) return `https://www.youtube-nocookie.com/embed/${id}`;
    const vimeo = parsed.pathname.split('/').at(-1);
    if (['vimeo.com', 'player.vimeo.com'].includes(host) && /^\d+$/.test(vimeo)) return `https://player.vimeo.com/video/${vimeo}`;
  } catch { return ''; }
  return '';
}
function Media({ content }) {
  const [load, setLoad] = useState(false);
  const embed = content.mediaType === 'video' ? mediaEmbed(content.url) : '';
  return <><BlockHeading icon={Video} title={content.title || 'Media resource'} />
    {content.url ? <>
      {content.mediaType === 'video' && (embed
        ? load ? <iframe className="video-frame" src={embed} title={content.title || 'Lesson video'} allowFullScreen loading="lazy" referrerPolicy="strict-origin-when-cross-origin" /> : <Button icon={Play} onClick={() => setLoad(true)}>Load video</Button>
        : <video controls preload="none" src={content.url} />)}
      {content.mediaType === 'audio' && <audio controls preload="none" src={content.url} />}
      {['document', 'link'].includes(content.mediaType) && <a className="resource-link" href={content.url} target="_blank" rel="noopener noreferrer">Open {content.mediaType === 'document' ? 'document' : 'resource'} <ArrowRight size={14} /></a>}
    </> : <p className="empty-text">Add a resource URL or upload a file.</p>}
    {content.transcript && <details><summary>Transcript</summary><Text text={content.transcript} /></details>}
  </>;
}

export function BlockRenderer({ block, assessment, onAssessment, onActivity }) {
  const content = block.content;
  switch (block.type) {
    case 'rich_text': return <>{content.title && <BlockHeading icon={FileText} title={content.title} />}{content.document ? <RichDocument value={content.document} /> : <Text text={content.text} />}</>;
    case 'heading': return <h2 className="standalone-heading">{content.text}</h2>;
    case 'learning_objectives': return <><BlockHeading icon={Target} title="Learning objectives" /><p className="block-lead">By the end of this lesson, you will be able to:</p><ul className="objectives">{content.items.map((item, index) => <CheckLine key={index}>{item}</CheckLine>)}</ul></>;
    case 'checklist': return <Checklist content={content} onActivity={onActivity} />;
    case 'callout': return <div className={`callout ${content.tone}`}><BlockHeading icon={content.tone === 'tip' ? Lightbulb : Info} title={content.title} /><Text text={content.text} /></div>;
    case 'worked_example': return <><BlockHeading icon={ListOrdered} title={content.title} /><Text text={content.prompt} /><ol className="worked-steps">{content.steps.map((item, index) => <li key={index}>{item}</li>)}</ol></>;
    case 'image': return content.url ? <figure><img src={content.url} alt={content.alt} loading="lazy" />{content.caption && <figcaption>{content.caption}</figcaption>}</figure> : <><BlockHeading icon={Image} title="Image" /><p className="empty-text">Add an image URL or upload a file.</p></>;
    case 'media': return <Media content={content} />;
    case 'accordion': return <><BlockHeading icon={PanelsTopLeft} title={content.title} />{content.sections.map((section, index) => <details key={index}><summary>{section.title}</summary><Text text={section.text} /></details>)}</>;
    case 'table': return <div className="table-scroll"><table>{content.caption && <caption>{content.caption}</caption>}<thead><tr>{content.headers.map((value, index) => <th scope="col" key={index}>{value}</th>)}</tr></thead><tbody>{content.rows.map((row, i) => <tr key={i}>{row.map((cell, index) => <td key={index}>{cell}</td>)}</tr>)}</tbody></table></div>;
    case 'flashcards': return <Flashcards cards={content.cards} onActivity={onActivity} />;
    case 'binary_simulator': return <BinaryConverter key={content.initial} initial={content.initial} onActivity={onActivity} />;
    case 'logic_gate': return <Gate key={content.gate} gate={content.gate} onActivity={onActivity} />;
    case 'topology': return <Topology key={content.topology} topology={content.topology} onActivity={onActivity} />;
    case 'ordering': return <Ordering key={JSON.stringify(content.items)} content={content} onActivity={onActivity} />;
    case 'matching': return <Matching content={content} onActivity={onActivity} />;
    case 'fill_blank': return <TextActivity content={content} onActivity={onActivity} />;
    case 'programming': return <TextActivity content={content} programming onActivity={onActivity} />;
    case 'data_filter': return <DataFilter content={content} onActivity={onActivity} />;
    case 'graph': return <Graph key={`${content.slope}/${content.intercept}`} content={content} onActivity={onActivity} />;
    case 'quiz': return <><BlockHeading icon={CircleHelp} title={assessment?.title || 'Assessment'} tone="purple" badge="Assessment" /><p className="block-lead">{assessment?.instructions || 'Link an assessment in block settings.'}</p>{assessment && <Button icon={Play} onClick={() => onAssessment?.(assessment.id)}>{onAssessment ? 'Start assessment' : `${assessment.questions?.length || assessment.questionCount} questions`}</Button>}</>;
    case 'rubric': return <><BlockHeading icon={ListChecks} title={content.title} /><div className="table-scroll"><table><thead><tr><th>Criterion</th><th>Description</th><th>Marks</th></tr></thead><tbody>{content.criteria.map((item, index) => <tr key={index}><td>{item.criterion}</td><td>{item.description}</td><td>{item.marks}</td></tr>)}</tbody></table></div></>;
    case 'divider': return <hr />;
    default: return <p className="empty-text">This block type is unavailable.</p>;
  }
}

export function BlockForm({ block, onChange, assessments, upload }) {
  const content = block.content;
  const [error, setError] = useState('');
  const [uploading, setUploading] = useState(false);
  function set(key, value) { onChange({ ...content, [key]: value }); }
  const options = {
    tone: ['info', 'tip', 'warning', 'definition'], mediaType: ['video', 'audio', 'document', 'link'],
    gate: ['AND', 'OR', 'XOR', 'NAND', 'NOR', 'XNOR', 'NOT'], topology: ['Star', 'Ring', 'Bus', 'Mesh'],
  };
  const names = {
    url: 'URL', alt: 'Alternative text', mediaType: 'Media type', initial: 'Initial decimal value', expectedOutput: 'Expected output',
    expected: 'Matching row numbers (starting at 1)', starter: 'Pseudocode', assessmentId: 'Linked assessment',
  };
  if (block.type === 'rich_text') return <div className="form-stack">
    <Field label="Title"><input value={content.title} onChange={event => set('title', event.target.value)} /></Field>
    <Suspense fallback={<Loading text="Opening text editor…" />}>
      <RichEditor value={content} onChange={patch => onChange(current => ({ ...current, ...patch }))} />
    </Suspense>
  </div>;
  const fields = Object.entries(content).map(([key, value]) => {
    const label = names[key] || key.replace(/([A-Z])/g, ' $1').replace(/^./, letter => letter.toUpperCase());
    if (key === 'assessmentId') return <Field key={key} label={label}><Select value={value} onChange={event => set(key, event.target.value)}><option value="">Choose an assessment</option>{assessments.map(item => <option key={item.id} value={item.id}>{item.title}</option>)}</Select></Field>;
    if (options[key]) return <Field key={key} label={label}><Select value={value} onChange={event => set(key, event.target.value)}>{options[key].map(option => <option key={option}>{option}</option>)}</Select></Field>;
    if (typeof value === 'number') return <Field key={key} label={label}><input type="number" min={key === 'initial' ? 0 : -100} max={key === 'initial' ? 255 : 100} value={value} onChange={event => set(key, Number(event.target.value))} /></Field>;
    if (typeof value === 'string') return <Field key={key} label={label} hint={key === 'text' ? 'Use **bold**, lists, and backticks for code.' : undefined}>
      {['text', 'prompt', 'transcript', 'starter'].includes(key) ? <textarea rows={key === 'text' ? 7 : 3} value={value} onChange={event => set(key, event.target.value)} /> : <input value={value} onChange={event => set(key, event.target.value)} />}
    </Field>;
    return <ArrayField key={key} name={key} label={label} value={value} set={value => set(key, value)} />;
  });
  return <div className="form-stack">{fields}
    {upload && ['image', 'media'].includes(block.type) && <Field label={uploading ? 'Uploading…' : 'Upload a file'} hint="Up to 5 MB."><input type="file" disabled={uploading} accept={block.type === 'image' ? 'image/png,image/jpeg,image/webp,image/gif' : 'video/mp4,audio/mpeg,application/pdf'} onChange={async event => {
      if (!event.target.files?.[0]) return;
      setUploading(true); setError('');
      try { set('url', (await upload(await filePayload(event.target.files[0]))).url); } catch (failure) { setError(failure.message); } finally { setUploading(false); }
    }} /></Field>}
    <ErrorMessage>{error}</ErrorMessage>
  </div>;
}

function ArrayField({ name, label, value, set }) {
  const definitions = { cards: { front: 'Question', back: 'Answer' }, pairs: { left: 'Term', right: 'Match' }, sections: { title: 'Section', text: '' }, criteria: { criterion: 'Criterion', description: '', marks: 1 } };
  const template = definitions[name];
  if (!template) {
    const convert = name === 'rows' ? values => values.map(row => row.split('|').map(cell => cell.trim()))
      : name === 'expected' ? values => values.map(item => Number(item) - 1).filter(index => Number.isInteger(index) && index >= 0) : values => values;
    const text = name === 'rows' ? value.map(row => row.join(' | ')).join('\n') : name === 'expected' ? value.map(item => item + 1).join('\n') : value.join('\n');
    return <CsvArea label={label} text={text} set={lines => set(convert(lines))} hint={name === 'rows' ? 'Separate columns with |. Use one row per line.' : 'Use one item per line.'} />;
  }
  return <fieldset className="array-field"><legend>{label}</legend>{value.map((item, index) => <div className="array-item" key={index}>{Object.entries(item).map(([key, entry]) => <Field key={key} label={key.replace(/^./, letter => letter.toUpperCase())}><input type={typeof entry === 'number' ? 'number' : 'text'} value={entry} onChange={event => set(value.map((row, i) => i === index ? { ...row, [key]: typeof entry === 'number' ? Number(event.target.value) : event.target.value } : row))} /></Field>)}<Button variant="ghost danger" onClick={() => set(value.filter((_, i) => i !== index))}>Remove</Button></div>)}<Button icon={Plus} onClick={() => set([...value, template])}>Add item</Button></fieldset>;
}
function CsvArea({ label, text, set, hint }) {
  const [editing, setEditing] = useState(null);
  return <Field label={label} hint={hint}><textarea rows={4} value={editing ?? text} onChange={event => setEditing(event.target.value)} onBlur={event => { if (editing !== null) set(event.target.value.split('\n').map(line => line.trim()).filter(Boolean)); setEditing(null); }} /></Field>;
}
