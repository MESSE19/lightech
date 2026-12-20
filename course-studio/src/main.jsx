import React, { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { ArrowRight, BookOpen } from 'lucide-react';
import { api, setSession } from './api.js';
import { Brand, Button, ErrorMessage, Field, Loading } from './ui.jsx';
import { Studio } from './studio.jsx';
import { LearnerHome } from './player.jsx';
import '@fontsource-variable/inter/wght.css';
import './style.css';

function SignIn({ onSession, demo, lmsUrl }) {
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  return <main className="welcome"><Brand /><form className="login-card" onSubmit={async event => {
    event.preventDefault(); setBusy(true); setError('');
    const fields = new FormData(event.currentTarget);
    try { onSession(await api('/session/login', 'POST', { email: fields.get('email'), password: fields.get('password') })); }
    catch (failure) { setError(failure.message); } finally { setBusy(false); }
  }}>
    <span className="large-icon"><BookOpen size={23} /></span>
    <h1>Welcome to Course Studio</h1>
    {lmsUrl ? <>
      <p>Teachers build lessons here; learners open them from their LightYears course.</p>
      <a className="button primary" href={`${lmsUrl}/local/lightyears/studio.php`}><ArrowRight size={15} />Sign in with LightYears</a>
      <details className="admin-login"><summary>Studio administrator sign-in</summary>
        <Field label="Email address"><input name="email" type="email" autoComplete="username" required /></Field>
        <Field label="Password"><input name="password" type="password" autoComplete="current-password" required /></Field>
        <ErrorMessage>{error}</ErrorMessage>
        <Button type="submit" icon={ArrowRight} disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}</Button>
      </details>
    </> : <>
      <p>Sign in to author courses or continue learning.</p>
      <Field label="Email address"><input name="email" type="email" autoComplete="username" required /></Field>
      <Field label="Password"><input name="password" type="password" autoComplete="current-password" required /></Field>
      <ErrorMessage>{error}</ErrorMessage>
      <Button type="submit" variant="primary" icon={ArrowRight} disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}</Button>
    </>}
    {demo && <Button disabled={busy} onClick={async () => {
      setBusy(true); setError('');
      try { onSession(await api('/session/demo-login', 'POST', {})); } catch (failure) { setError(failure.message); } finally { setBusy(false); }
    }}>Enter demo studio</Button>}
  </form></main>;
}
function App() {
  const [session, update] = useState(null);
  const [error, setError] = useState('');
  const [attempt, setAttempt] = useState(0);
  function accept(value) { setSession(value); update(value); }
  useEffect(() => {
    let live = true;
    api('/session').then(result => { if (live) accept(result); }).catch(failure => { if (live) setError(failure.message); });
    return () => { live = false; };
  }, [attempt]);
  if (error) return <main className="welcome"><Brand /><ErrorMessage>{error}</ErrorMessage><Button onClick={() => { setError(''); setAttempt(attempt + 1); }}>Retry</Button></main>;
  if (!session) return <main className="welcome"><Brand /><Loading text="Opening Course Studio…" /></main>;
  if (!session.user) return <SignIn onSession={accept} demo={session.demo} lmsUrl={session.lmsUrl} />;
  async function identity(action) {
    const next = action === 'signout' ? await api('/session/signout', 'POST') : await api('/session/demo', 'POST', { role: action });
    // Signed in through the LMS: return there rather than to a studio password form.
    if (action === 'signout' && session.lmsUrl) { location.assign(`${session.lmsUrl}/local/lightyears/start.php`); return; }
    history.replaceState({}, '', '/');
    accept(next);
  }
  // Authors who follow a learner link (for example from Moodle) land on that course's editor.
  if (session.user.role !== 'learner' && /^\/learn\/[A-Za-z0-9_-]+$/.test(location.pathname)) {
    history.replaceState({}, '', location.pathname.replace(/^\/learn\//, '/studio/'));
  }
  return session.user.role === 'learner'
    ? <LearnerHome key={session.user.id} session={session} onIdentity={identity} />
    : <Studio key={session.user.id} session={session} onIdentity={identity} />;
}

createRoot(document.getElementById('root')).render(<App />);
