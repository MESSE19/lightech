import { useEffect, useRef } from 'react';
import { BookOpen, Check, ChevronDown, CircleAlert, LoaderCircle, X } from 'lucide-react';

export function Brand() {
  return <div className="brand"><span className="brand-icon"><BookOpen size={19} strokeWidth={2.25} /></span><span className="brand-name"><small>LightYears</small>Course Studio</span></div>;
}
export function Button({ children, variant = 'secondary', className = '', icon: Icon, ...props }) {
  return <button type="button" className={`button ${variant} ${className}`} {...props}>{Icon && <Icon size={15} />}{children}</button>;
}
export function IconButton({ icon: Icon, label, className = '', ...props }) {
  return <button type="button" className={`icon-button ${className}`} aria-label={label} title={label} {...props}><Icon size={16} /></button>;
}
export function Field({ label, hint, children, className = '' }) {
  return <label className={`field ${className}`}><span>{label}</span>{children}{hint && <small>{hint}</small>}</label>;
}
export function Select({ children, className = '', ...props }) {
  return <span className={`select-wrap ${className}`}><select {...props}>{children}</select><ChevronDown size={14} /></span>;
}
export function Modal({ title, description, children, close, wide = false }) {
  const ref = useRef(null);
  useEffect(() => {
    const dialog = ref.current;
    dialog.showModal();
    return () => dialog.close();
  }, []);
  return <dialog ref={ref} className={`modal ${wide ? 'wide' : ''}`} onCancel={event => { event.preventDefault(); close(); }} onClick={event => { if (event.target === ref.current) { const bounds = ref.current.getBoundingClientRect(); if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) close(); } }}>
    <div className="modal-head"><div><h2>{title}</h2>{description && <p>{description}</p>}</div><IconButton icon={X} label="Close dialog" onClick={close} /></div>
    <div className="modal-body">{children}</div>
  </dialog>;
}
export function ErrorMessage({ children }) {
  return children && <div className="error-message" role="alert"><CircleAlert size={17} />{children}</div>;
}
export function Loading({ text = 'Loading…' }) {
  return <div className="loading" role="status"><LoaderCircle size={19} className="spin" />{text}</div>;
}
export function CheckLine({ children }) { return <li className="check-line"><span><Check size={12} strokeWidth={2.6} /></span>{children}</li>; }

export async function filePayload(file) {
  if (!file) throw new Error('Choose a file first.');
  if (file.size > 5 * 1024 * 1024) throw new Error('The file must be smaller than 5 MB.');
  return await new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onerror = () => reject(new Error('The file could not be read.'));
    reader.onload = () => resolve({ title: file.name, data: reader.result.split(',')[1] });
    reader.readAsDataURL(file);
  });
}
