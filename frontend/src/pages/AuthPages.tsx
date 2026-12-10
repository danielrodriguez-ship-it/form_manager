import { installation } from '../installation';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link, Navigate, useNavigate, useParams } from 'react-router-dom';
import { ArrowRight } from 'lucide-react';
import { request, message } from '../api';
import { useSession } from '../session';
import { Busy, ErrorNotice } from '../components/ui';
import type { Actor } from '../types';

export function Login() {
  const { actor, setActor } = useSession();
  const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  if (actor) return <Navigate replace to={actor.user_id ? '/' : `/applications/${actor.application_id}`} />;
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault(); const form = new FormData(e.currentTarget); setBusy(true); setError('');
    try {
      await request('/session');
      const data = await request<{ actor: Actor }>('/auth/login', 'POST', { email: form.get('email'), password: form.get('password') });
      setActor(data.actor);
    } catch (e) { setError(message(e)); } finally { setBusy(false); }
  }
  return <main id="main" className="login-page"><div className="login-card"><div className="brand login-brand"><span className="brand-symbol" aria-hidden="true">{installation.brand_mark}</span><div><strong>{installation.name}</strong><span>{installation.provider}</span></div></div><h1>Sign in</h1><p className="muted">Access your applications and workspace.</p>{error && <ErrorNotice>{error}</ErrorNotice>}<form onSubmit={submit}><label className="field">Email address<input name="email" type="email" autoComplete="username" required placeholder="name@organisation.com" disabled={busy} /></label><label className="field">Password<input name="password" type="password" autoComplete="current-password" required disabled={busy} /></label><button className="btn primary full" disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}<ArrowRight size={16} /></button></form><div className="applicant-note"><strong>Received a private link?</strong><p>You can also open the private application link shared by your administrator.</p></div></div><p className="login-footer">{installation.name} · Private workspace</p></main>;
}
export function ApplyLink() {
  // Hash route #/apply/<token>: the fragment never reaches the server or its access logs.
  const { token } = useParams(); const { setActor } = useSession(); const navigate = useNavigate();
  const [error, setError] = useState(''); const started = useRef(false);
  useEffect(() => {
    if (started.current) return; started.current = true;
    if (!token || !/^[a-f0-9]{64}$/.test(token)) { setError('This link is invalid. Request a new link from your officer.'); return; }
    request<{ actor: Actor }>('/auth/exchange', 'POST', { token }).then(({ actor }) => {
      setActor(actor); navigate(`/applications/${actor.application_id}`, { replace: true });
    }).catch(e => setError(message(e)));
  }, [token, setActor, navigate]);
  return <main id="main" className="loading-screen"><div className="brand-symbol">M</div><h1>Your M17 application</h1>{error ? <><ErrorNotice>{error}</ErrorNotice><p className="muted">Ask your officer to check the link or issue a new one.</p></> : <Busy label="Validating private link…" />}</main>;
}
export function Logout() {
  const { setActor } = useSession(); const [error, setError] = useState(''); const [done, setDone] = useState(false);
  useEffect(() => { request('/session').then(() => request('/auth/logout', 'POST')).then(() => { setActor(null); setDone(true); }).catch(e => setError(message(e))); }, [setActor]);
  if (done) return <Navigate to="/login" replace />;
  return <main id="main" className="page"><Busy label="Signing out…" />{error && <><ErrorNotice>{error}</ErrorNotice><Link to="/">Back to applications</Link></>}</main>;
}
