import { Fragment } from 'react';

const markTags = { bold: 'strong', italic: 'em', strike: 's', code: 'code', underline: 'u' };
const tags = {
  paragraph: 'p', blockquote: 'blockquote', bulletList: 'ul', orderedList: 'ol',
  listItem: 'li', codeBlock: 'pre', hardBreak: 'br', horizontalRule: 'hr',
};

function element(node, index) {
  if (node.type === 'text') {
    const text = node.marks?.reduce((child, { type }) => {
      const Tag = markTags[type];
      return Tag ? <Tag>{child}</Tag> : child;
    }, node.text) ?? node.text;
    return <Fragment key={index}>{text}</Fragment>;
  }
  const Tag = node.type === 'heading' ? (node.attrs?.level === 3 ? 'h3' : 'h2') : tags[node.type];
  if (!Tag) return null;
  const props = node.type === 'orderedList' ? { start: node.attrs?.start || 1 } : {};
  if (['br', 'hr'].includes(Tag)) return <Tag key={index} {...props} />;
  return <Tag key={index} {...props}>{node.content?.map(element)}</Tag>;
}

export function RichDocument({ value }) {
  return <div className="prose rich-document">{value.content.map(element)}</div>;
}
