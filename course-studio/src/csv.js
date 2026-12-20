import { newId, questionSchema } from './model.js';

const columns = ['type', 'prompt', 'options', 'answers', 'marks', 'penalty', 'difficulty', 'feedback', 'rubric'];

function readCsv(source) {
  const text = source.replace(/^\uFEFF/, '');
  const rows = [];
  let cells = [];
  let field = '';
  let quoted = false;
  for (let index = 0; index < text.length; index++) {
    const char = text[index];
    if (char === '"') {
      if (quoted && text[index + 1] === '"') { field += '"'; index++; }
      else if (quoted || !field) quoted = !quoted;
      else throw new Error('A CSV field contains an unexpected quote.');
    } else if (!quoted && char === ',') { cells.push(field); field = ''; }
    else if (!quoted && (char === '\n' || char === '\r')) {
      if (char === '\r' && text[index + 1] === '\n') index++;
      cells.push(field); rows.push(cells); cells = []; field = '';
    } else field += char;
  }
  if (quoted) throw new Error('A quoted CSV field is missing its closing quote.');
  if (field || cells.length) rows.push([...cells, field]);
  return rows.filter(row => row.some(cell => cell.trim()));
}

export function importQuestions(text) {
  const [headers = [], ...rows] = readCsv(text);
  if (!['type', 'prompt', 'options', 'answers', 'marks'].every(key => headers.includes(key))) {
    throw new Error('CSV headers must include type, prompt, options, answers and marks.');
  }
  if (!rows.length || rows.length > 150) throw new Error('A CSV file must contain 1–150 questions.');
  return rows.map((row, index) => {
    const fields = Object.fromEntries(headers.map((key, i) => [key, (row[i] || '').replace(/^\u200B(?=[=+\-@\t\r])/, '')]));
    const list = value => value.split('|').map(cell => cell.trim()).filter(Boolean);
    const item = {
      id: newId(), type: fields.type, prompt: fields.prompt,
      options: list(fields.options), answers: list(fields.answers),
      marks: Number(fields.marks), penalty: Number(fields.penalty || 0), difficulty: fields.difficulty || 'Beginner',
      feedback: fields.feedback || '', rubric: fields.rubric || '',
    };
    const result = questionSchema.safeParse(item);
    if (!result.success) throw new Error(`Question ${index + 1}: ${result.error.issues[0].message}`);
    return result.data;
  });
}

export function exportQuestions(items) {
  function cell(value) {
    const text = Array.isArray(value) ? value.join('|') : String(value ?? '');
    // Protect spreadsheet users from formula interpretation when opening the export.
    const safe = /^[=+\-@\t\r]/.test(text) ? '\u200B' + text : text;
    return '"' + safe.replaceAll('"', '""') + '"';
  }
  return [columns.join(','), ...items.map(item => columns.map(key => cell(item[key])).join(','))].join('\r\n');
}
