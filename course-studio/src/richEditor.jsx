import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { Bold, Code2, Heading2, Italic, List, ListOrdered, Quote, Strikethrough } from 'lucide-react';
import { IconButton } from './ui.jsx';

const extensions = [StarterKit.configure({ heading: { levels: [2, 3] }, link: false })];

function plainNodes(text) {
  return text.split(/(\*\*[^*]+\*\*|`[^`]+`)/g).filter(Boolean).map(part => {
    if (part.startsWith('**') && part.endsWith('**')) return { type: 'text', text: part.slice(2, -2), marks: [{ type: 'bold' }] };
    if (part.startsWith('`') && part.endsWith('`')) return { type: 'text', text: part.slice(1, -1), marks: [{ type: 'code' }] };
    return { type: 'text', text: part };
  });
}
function parseLegacy(text) {
  const content = text.split(/\n\s*\n/).map(chunk => {
    const lines = chunk.split('\n');
    const para = part => ({ type: 'paragraph', content: plainNodes(part) });
    if (lines.every(line => /^[-*] /.test(line))) return { type: 'bulletList', content: lines.map(line => ({ type: 'listItem', content: [para(line.slice(2))] })) };
    if (lines.every(line => /^\d+\. /.test(line))) return { type: 'orderedList', content: lines.map(line => ({ type: 'listItem', content: [para(line.replace(/^\d+\. /, ''))] })) };
    if (lines.every(line => /^> /.test(line))) return { type: 'blockquote', content: lines.map(line => para(line.slice(2))) };
    return { type: 'paragraph', content: lines.flatMap((line, index) => [...(index ? [{ type: 'hardBreak' }] : []), ...plainNodes(line)]) };
  });
  return { type: 'doc', content };
}
const controls = [
  [Bold, 'Bold', 'bold', command => command.toggleBold()],
  [Italic, 'Italic', 'italic', command => command.toggleItalic()],
  [Strikethrough, 'Strikethrough', 'strike', command => command.toggleStrike()],
  [Code2, 'Inline code', 'code', command => command.toggleCode()],
  [Heading2, 'Heading', 'heading', command => command.toggleHeading({ level: 2 })],
  [List, 'Bulleted list', 'bulletList', command => command.toggleBulletList()],
  [ListOrdered, 'Numbered list', 'orderedList', command => command.toggleOrderedList()],
  [Quote, 'Block quote', 'blockquote', command => command.toggleBlockquote()],
];

export default function RichEditor({ value, onChange, autoFocus = false }) {
  const editor = useEditor({
    extensions,
    content: value.document || parseLegacy(value.text),
    autofocus: autoFocus ? 'end' : false,
    editorProps: {
      attributes: { role: 'textbox', 'aria-label': 'Block text', 'aria-multiline': 'true' },
    },
    onUpdate: ({ editor }) => onChange({ document: editor.getJSON(), text: editor.getText().slice(0, 16000) }),
  }, []);
  const marks = useEditorState({ editor, selector: ({ editor }) => controls.map(([, , name]) => editor?.isActive(name) || false) });
  return <div className="rich-editor">
    <div className="rich-toolbar" role="toolbar" aria-label="Text formatting">
      {controls.map(([Icon, label, name, toggle], index) => <IconButton key={name} icon={Icon} label={label} aria-pressed={marks?.[index] || false} disabled={!editor} onClick={() => toggle(editor.chain().focus()).run()} />)}
    </div>
    <EditorContent editor={editor} />
  </div>;
}
