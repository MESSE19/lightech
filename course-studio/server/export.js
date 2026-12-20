// Converts a published studio course into a plan of native Moodle content:
// sections -> pages, quizzes and assignments. All HTML here is escaped; Moodle stores it as given.

const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const markup = text => esc(text).replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>');
const para = text => String(text || '').split(/\n{2,}/).filter(Boolean).map(p => `<p>${markup(p)}</p>`).join('');
const list = (items, tag = 'ul') => items?.length ? `<${tag}>${items.map(item => `<li>${esc(item)}</li>`).join('')}</${tag}>` : '';

function inline(nodes = []) {
  return nodes.map(node => {
    if (node.type === 'hardBreak') return '<br>';
    let text = esc(node.text);
    for (const mark of node.marks || []) {
      const tag = { bold: 'strong', italic: 'em', strike: 's', code: 'code', underline: 'u' }[mark.type];
      if (tag) text = `<${tag}>${text}</${tag}>`;
    }
    return text;
  }).join('');
}

function richDocument(doc) {
  return (doc?.content || []).map(node => {
    switch (node.type) {
      case 'paragraph': return `<p>${inline(node.content)}</p>`;
      case 'heading': return `<h${node.attrs.level + 1}>${inline(node.content)}</h${node.attrs.level + 1}>`;
      case 'blockquote': return `<blockquote>${richDocument(node)}</blockquote>`;
      case 'bulletList': case 'orderedList': {
        const tag = node.type === 'bulletList' ? 'ul' : 'ol';
        return `<${tag}>${node.content.map(item => `<li>${richDocument(item)}</li>`).join('')}</${tag}>`;
      }
      case 'horizontalRule': return '<hr>';
      case 'codeBlock': return `<pre><code>${esc((node.content || []).map(t => t.text).join(''))}</code></pre>`;
      default: return '';
    }
  }).join('');
}

// Blocks that only work inside the studio player.
const interactive = new Set(['binary_simulator', 'logic_gate', 'topology', 'ordering', 'matching', 'fill_blank', 'programming', 'data_filter', 'graph', 'flashcards']);

function blockHtml(block, assetUrl) {
  const c = block.content || {};
  const title = text => text ? `<h4>${esc(text)}</h4>` : '';
  switch (block.type) {
    case 'rich_text': return title(c.title) + (c.document ? richDocument(c.document) : para(c.text));
    case 'heading': return `<h3>${esc(c.text)}</h3>`;
    case 'learning_objectives': return `<div class="alert alert-info"><strong>Learning objectives</strong>${list(c.items)}</div>`;
    case 'checklist': return title(c.title) + list(c.items);
    case 'callout': return `<div class="alert alert-${c.tone === 'warning' ? 'warning' : c.tone === 'tip' ? 'success' : 'info'}">${title(c.title)}${para(c.text)}</div>`;
    case 'worked_example': return `<div class="card card-body mb-3">${title(c.title || 'Worked example')}${para(c.prompt)}${list(c.steps, 'ol')}</div>`;
    case 'accordion': return title(c.title) + (c.sections || []).map(s => `<details><summary>${esc(s.title)}</summary>${para(s.text)}</details>`).join('');
    case 'table': return `<table class="table table-striped">${c.caption ? `<caption>${esc(c.caption)}</caption>` : ''}<thead><tr>${c.headers.map(h => `<th scope="col">${esc(h)}</th>`).join('')}</tr></thead><tbody>${(c.rows || []).map(r => `<tr>${r.map(v => `<td>${esc(v)}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
    case 'image': return /^https:\/\//i.test(c.url || '') ? `<figure><img src="${esc(c.url)}" alt="${esc(c.alt)}" style="max-width:100%">${c.caption ? `<figcaption>${esc(c.caption)}</figcaption>` : ''}</figure>`
      : `<p><em>${esc(c.alt || 'Image')}</em> (shown in the interactive version)</p>`;
    case 'media': return `<p><a href="${esc(/^https?:\/\//i.test(c.url || '') ? c.url : assetUrl)}">${esc(c.title || 'Open media')}</a></p>${c.transcript ? `<details><summary>Transcript</summary>${para(c.transcript)}</details>` : ''}`;
    case 'flashcards': return `<h4>Key terms</h4><dl>${(c.cards || []).map(card => `<dt>${esc(card.front)}</dt><dd>${esc(card.back)}</dd>`).join('')}</dl>`;
    case 'rubric': return title(c.title || 'Marking rubric') + `<table class="table"><thead><tr><th scope="col">Criterion</th><th scope="col">Description</th><th scope="col">Marks</th></tr></thead><tbody>${(c.criteria || []).map(r => `<tr><td>${esc(r.criterion)}</td><td>${esc(r.description)}</td><td>${Number(r.marks)}</td></tr>`).join('')}</tbody></table>`;
    case 'programming': return title(c.title || 'Programming task') + para(c.prompt) + (c.starter ? `<pre><code>${esc(c.starter)}</code></pre>` : '') + (c.expectedOutput ? `<p>Expected output: <code>${esc(c.expectedOutput)}</code></p>` : '');
    case 'divider': return '<hr>';
    default: return '';
  }
}

function question(q) {
  return { id: q.id, type: q.type, prompt: q.prompt, options: q.options, answers: q.answers, marks: q.marks, feedback: q.feedback || '' };
}

/** Plan of Moodle content for one published draft. */
export function moodlePlan(draft) {
  const children = new Map();
  for (const node of draft.nodes) {
    const key = node.parentId || '';
    if (!children.has(key)) children.set(key, []);
    children.get(key).push(node);
  }
  const assessments = new Map(draft.assessments.map(item => [item.id, item]));
  const used = new Set();
  const quizFor = (assessmentId, node) => {
    const a = assessments.get(assessmentId);
    if (!a || used.has(a.id)) return null;
    used.add(a.id);
    return { id: `q-${a.id}`, type: 'quiz', title: a.title, visible: node.visibility !== 'hidden',
      intro: para(a.instructions), attempts: a.attempts, duration: a.duration, opensAt: a.opensAt, closesAt: a.closesAt,
      shuffleAnswers: a.shuffleAnswers, questions: a.questions.map(question) };
  };
  const learnable = node => ['lesson', 'activity', 'assessment'].includes(node.kind);
  const own = child => {
    const out = [];
    {
      {
        const blocks = child.blocks || [];
        const content = blocks.filter(b => b.type !== 'quiz');
        const needsPlayer = blocks.some(b => interactive.has(b.type) && b.type !== 'flashcards');
        const assignment = blocks.find(b => ['rubric', 'programming'].includes(b.type));
        const intro = child.description ? para(child.description) : '';
        const objectives = child.objectives?.length ? `<p><strong>You will:</strong></p>${list(child.objectives)}` : '';
        if (content.length || intro) {
          const html = intro + objectives + content.map(b => blockHtml(b, '')).join('\n');
          out.push(assignment && child.kind !== 'lesson'
            ? { id: `a-${child.id}`, type: 'assign', title: child.title, visible: child.visibility !== 'hidden', html, needsPlayer,
                grade: assignment.type === 'rubric' ? (assignment.content.criteria || []).reduce((s, r) => s + Number(r.marks || 0), 0) || 100 : 100 }
            : { id: `p-${child.id}`, type: 'page', title: child.title, visible: child.visibility !== 'hidden', html, needsPlayer, minutes: child.minutes });
        }
        for (const block of blocks.filter(b => b.type === 'quiz')) {
          const quiz = quizFor(block.content?.assessmentId, child);
          if (quiz) out.push(quiz);
        }
      }
    }
    return out;
  };
  const items = node => (children.get(node.id) || []).flatMap(child => [...(learnable(child) ? own(child) : []), ...items(child)]);
  const top = children.get('') || [];
  const loose = top.filter(learnable);
  const sections = top.filter(node => !learnable(node)).map(top => ({ id: top.id, title: top.title, summary: para(top.description), items: items(top) }));
  // Lessons placed directly at the top level share one section.
  if (loose.length) sections.unshift({ id: 'main', title: draft.metadata.title, summary: '', items: loose.flatMap(node => [...own(node), ...items(node)]) });
  return { title: draft.metadata.title, summary: para(draft.metadata.description), sections: sections.filter(s => s.items.length || s.summary) };
}
