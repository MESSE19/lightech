import { useCallback, useEffect, useRef, useState } from 'react';
import { api } from './api.js';

const stringify = JSON.stringify;
function cached(key) {
  try { return JSON.parse(localStorage.getItem(key)); } catch { return null; }
}
function cache(key, value) {
  try {
    if (value) localStorage.setItem(key, stringify(value));
    else localStorage.removeItem(key);
  } catch { /* Database saves remain available when local storage is full. */ }
}

export function useCourse(initial, userId) {
  const key = `studio:draft:${userId}:${initial.id}`;
  const [stash] = useState(() => cached(key));
  const [course, setCourse] = useState(initial);
  const [draft, setDraft] = useState(stash?.revision === initial.revision ? stash.draft : initial.draft);
  const [recovery, setRecovery] = useState(stash?.revision !== initial.revision ? stash : null);
  const [status, setStatus] = useState(stash?.revision === initial.revision ? 'unsaved' : 'saved');
  const [message, setMessage] = useState('');
  const [history, setHistory] = useState({ past: [], future: [] });
  const current = useRef(draft);
  const saved = useRef(initial);
  const inFlight = useRef(null);
  const conflict = useRef(false);
  const working = useRef(true);
  useEffect(() => { working.current = true; return () => { working.current = false; }; }, []);

  const replaceLocal = useCallback(next => {
    current.current = next;
    setDraft(next);
    cache(key, { revision: saved.current.revision, draft: next });
    setStatus(conflict.current ? 'conflict' : 'unsaved');
  }, [key]);

  const edit = useCallback(transform => {
    const previous = current.current;
    const next = transform(structuredClone(previous));
    if (stringify(previous) === stringify(next)) return;
    setHistory(h => ({ past: [...h.past.slice(-49), previous], future: [] }));
    replaceLocal(next);
  }, [replaceLocal]);

  function undo() {
    if (!history.past.length) return;
    const next = history.past.at(-1);
    setHistory({ past: history.past.slice(0, -1), future: [current.current, ...history.future] });
    replaceLocal(next);
  }
  function redo() {
    if (!history.future.length) return;
    const next = history.future[0];
    setHistory({ past: [...history.past, current.current], future: history.future.slice(1) });
    replaceLocal(next);
  }
  function accept(result) {
    saved.current = result;
    current.current = result.draft;
    conflict.current = false;
    setCourse(result); setDraft(result.draft); setStatus('saved'); setMessage(''); setRecovery(null);
    setHistory({ past: [], future: [] });
    cache(key, null);
  }

  const saveNow = useCallback(async () => {
    while (inFlight.current) await inFlight.current;
    if (conflict.current) throw new Error('Resolve the autosave conflict first.');
    if (stringify(current.current) === stringify(saved.current.draft)) {
      if (working.current) setStatus('saved');
      return saved.current;
    }
    const snapshot = current.current;
    setStatus('saving');
    setMessage('');
    const request = api(`/courses/${initial.id}/draft`, 'PUT', { revision: saved.current.revision, draft: snapshot }).then(result => {
      saved.current = result;
      if (working.current) setCourse(result);
      if (stringify(current.current) === stringify(snapshot)) {
        current.current = result.draft;
        if (working.current) { setDraft(result.draft); setStatus('saved'); }
        cache(key, null);
      } else {
        if (working.current) setStatus('unsaved');
        cache(key, { revision: result.revision, draft: current.current });
      }
      return result;
    }).catch(error => {
      conflict.current = error.status === 409;
      if (working.current) { setStatus(conflict.current ? 'conflict' : 'error'); setMessage(error.message); }
      throw error;
    }).finally(() => { inFlight.current = null; });
    inFlight.current = request;
    return request;
  }, [initial.id, key]);
  useEffect(() => {
    if (status !== 'unsaved') return;
    const timer = setTimeout(() => saveNow().catch(() => {}), 700);
    return () => clearTimeout(timer);
  }, [draft, saveNow, status]);
  return {
    course, draft, status, message, edit, saveNow, accept, undo, redo, history, recovery,
    async reload(useLocal) {
      const local = recovery?.draft || current.current;
      const result = await api(`/courses/${initial.id}`);
      accept(result);
      if (useLocal) replaceLocal(local);
    },
  };
}
