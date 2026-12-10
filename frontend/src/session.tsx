import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import { BASE, request, message, SESSION_EXPIRED } from './api';
import { configureInstallation, type Installation } from './installation';
import type { Actor } from './types';

interface SessionValue { actor: Actor | null; setActor: (actor: Actor | null) => void }
const Context = createContext<SessionValue | null>(null);
export function useSession() { const value = useContext(Context); if (!value) throw Error('Session context missing'); return value; }
export function SessionProvider({ children }: { children: ReactNode }) {
  const [actor, setActorState] = useState<Actor | null>(null);
  const [ready, setReady] = useState(false);
  const [error, setError] = useState('');
  function load() {
    setError('');
    request<{ actor: Actor | null; installation: Installation }>('/session').then(data => {
      if (data.installation.base_path !== BASE) throw new Error('The frontend and server installation paths do not match.');
      configureInstallation(data.installation); setActor(data.actor); setReady(true);
    }).catch(e => setError(message(e)));
  }
  const [expired, setExpired] = useState(false);
  const setActor = useCallback((next: Actor | null) => { setExpired(false); setActorState(next); }, []);
  useEffect(() => { load(); }, []);
  // Keep the current page mounted so the editor can still offer its unsaved-changes download.
  useEffect(() => { const flag = () => setExpired(true); window.addEventListener(SESSION_EXPIRED, flag); return () => window.removeEventListener(SESSION_EXPIRED, flag); }, []);
  if (!ready) return <main className="loading-screen"><div className="brand-symbol">M</div><h1>M17 Forms</h1>{error ? <><p role="alert">{error}</p><button className="btn primary" onClick={load}>Retry</button></> : <p role="status">Loading workspace…</p>}</main>;
  const banner = expired && actor ? <div className="notice warning session-expired" role="alert"><strong>Your session has expired.</strong> <span>Download any unsaved changes, then {actor.user_id ? <a href={`${BASE}/#/login`} onClick={() => window.setTimeout(() => window.location.reload(), 0)}>sign in again</a> : 'open your private link again'}.</span></div> : null;
  return <Context.Provider value={{ actor, setActor }}>{banner}{children}</Context.Provider>;
}
