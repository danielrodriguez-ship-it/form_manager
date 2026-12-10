import { useEffect, useRef, useState } from 'react';
import { ApiError, message, request } from './api';
import type { Answers, Application, FormSchema, Json } from './types';

// Server-relative lease: immune to a skewed client clock. 5 s safety margin.
const leaseEnd = (app: Application) => Date.now() + app.lock.ttl_seconds * 1000 - 5000;
// One serialized writer per mounted document. Revisions retain edits made during a request.
export function useApplication(id: string) {
  const [, render] = useState(0);
  const state = useRef({ app: null as Application | null, schema: null as FormSchema | null, draft: {} as Answers,
    dirty: {} as Record<string, number>, revision: 0, owned: false, expires: 0, saving: false, loading: true,
    error: '', fieldErrors: {} as Record<string, string>, savedAt: '', mounted: true });
  const flight = useRef<Promise<boolean> | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
  const s = state.current;
  const emit = () => { if (s.mounted) render(n => n + 1); };
  const path = `/applications/${id}`;
  function fail(e: unknown) {
    s.error = message(e);
    if (e instanceof ApiError && typeof e.details.field === 'string') {
      // Backend paths are rooted at form_data; fields are keyed from the question id.
      const field = e.details.field.replace(/^form_data\./, '');
      s.fieldErrors = { [field]: s.error };
      const question = /^q(\d+)/.exec(field)?.[1];
      if (question) s.error = `${s.error} (Question ${question})`;
    }
    if (e instanceof ApiError && [0, 401, 403, 409].includes(e.status)) s.owned = false;
    emit();
  }
  function adopt(app: Application) { s.app = app; s.draft = app.form_data; s.dirty = {}; s.fieldErrors = {}; }
  async function acquire() {
    if (Object.keys(s.dirty).length) return;
    try {
      const app = await request<Application>(path + '/lock', 'POST');
      if (!s.mounted) { void request(path + '/lock', 'DELETE').catch(() => {}); return; }
      adopt(app); s.owned = true; s.expires = leaseEnd(app); s.error = ''; emit();
    } catch (e) { fail(e); }
  }
  async function release(keepalive = false) {
    clearTimeout(timer.current);
    if (!s.owned) return;
    s.owned = false; emit();
    try { await request(path + '/lock', 'DELETE', undefined, { keepalive }); } catch { /* Lease expires server-side. */ }
  }
  async function flush(): Promise<boolean> {
    clearTimeout(timer.current);
    if (flight.current) { if (!await flight.current) return false; return flush(); }
    if (!Object.keys(s.dirty).length) return true;
    if (!s.owned || Date.now() >= s.expires || !s.app) { s.owned = false; s.error = 'Editing is paused. Save a copy of your pending changes before reloading.'; emit(); return false; }
    const revisions = { ...s.dirty };
    const changes = Object.fromEntries(Object.keys(revisions).map(k => [k, s.draft[k]]));
    const version = s.app.version;
    s.saving = true; emit();
    const pending = (async () => {
      try {
        const app = await request<Application>(path, 'PATCH', { version, form_data: changes });
        s.app = app;
        for (const k of Object.keys(revisions)) if (s.dirty[k] === revisions[k]) delete s.dirty[k];
        s.draft = { ...app.form_data, ...Object.fromEntries(Object.keys(s.dirty).map(k => [k, s.draft[k]])) };
        s.error = ''; s.fieldErrors = {}; s.savedAt = new Date().toISOString(); return true;
      } catch (e) { fail(e); return false; }
      finally { s.saving = false; flight.current = null; emit(); }
    })();
    flight.current = pending;
    return pending;
  }
  function change(key: string, value: Json) {
    if (!s.owned || s.app?.status !== 'IN_PROGRESS' || Date.now() >= s.expires) {
      s.owned = false; s.error = 'Your editing session expired. Enable editing to continue.'; emit(); return;
    }
    s.draft = { ...s.draft, [key]: value }; s.dirty[key] = ++s.revision; s.error = '';
    s.fieldErrors = Object.fromEntries(Object.entries(s.fieldErrors).filter(([path]) => path !== key && !path.startsWith(key + '.'))); emit();
    clearTimeout(timer.current); timer.current = setTimeout(() => { void flush(); }, 1500);
  }
  async function reload() {
    if (flight.current) await flight.current;
    try { adopt(await request<Application>(path)); s.error = ''; s.owned = false; emit(); if (s.app?.status === 'IN_PROGRESS') await acquire(); }
    catch (e) { fail(e); }
  }
  async function transition(action: string, extra = {}) {
    if (!await flush() || !s.app) return false;
    try {
      adopt(await request<Application>(path + '/' + action, 'POST', { version: s.app.version, ...extra }));
      s.owned = false; s.error = ''; emit();
      if (s.app?.status === 'IN_PROGRESS') await acquire();
      return true;
    } catch (e) { fail(e); return false; }
  }
  useEffect(() => {
    s.mounted = true;
    Promise.all([request<Application>(path), request<FormSchema>(`/schema?application_id=${encodeURIComponent(id)}`)]).then(async ([app, schema]) => {
      if (!s.mounted) return;
      adopt(app); s.schema = schema; s.loading = false; emit();
      if (app.status === 'IN_PROGRESS') await acquire();
    }).catch(e => { s.loading = false; fail(e); });
    let checking = false;
    async function refresh() {
      if (document.hidden || checking || s.saving || !s.app) return;
      checking = true;
      try {
        if (s.owned) {
          const app = await request<Application>(path + '/lock', 'POST');
          // Heartbeats must not replace the version/data of an in-flight save.
          s.expires = leaseEnd(app);
        } else if (!Object.keys(s.dirty).length) {
          const app = await request<Application>(path); if (!s.owned && !s.saving && !Object.keys(s.dirty).length) { adopt(app); emit(); }
        }
      } catch (e) { fail(e); } finally { checking = false; }
    }
    const interval = setInterval(() => { void refresh(); }, 30000);
    const visibility = () => { if (!document.hidden) void refresh(); };
    const beforeUnload = (e: BeforeUnloadEvent) => { if (Object.keys(s.dirty).length || s.saving) { e.preventDefault(); e.returnValue = ''; } };
    const pagehide = () => { void release(true); };
    document.addEventListener('visibilitychange', visibility); window.addEventListener('beforeunload', beforeUnload); window.addEventListener('pagehide', pagehide);
    return () => { s.mounted = false; clearTimeout(timer.current); clearInterval(interval); document.removeEventListener('visibilitychange', visibility); window.removeEventListener('beforeunload', beforeUnload); window.removeEventListener('pagehide', pagehide); void release(true); };
  }, [id]); // Editor is keyed by id; no state survives a record switch.
  return { ...s, dirtyCount: Object.keys(s.dirty).length, change, flush, release, acquire, reload, transition };
}
