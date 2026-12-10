import { useEffect, useState, type FormEvent } from 'react';
import { Navigate } from 'react-router-dom';
import { useSession } from '../session';
import { request, message } from '../api';
import { ErrorNotice, Modal } from '../components/ui';

type User = { id: number; name: string; email: string; role: 'ADMIN' | 'OFFERER' | 'PROVIDER'; status: 'ACTIVE' | 'SUSPENDED'; version: number };
export function Users() {
  const { actor } = useSession();
  const [items, setItems] = useState<User[]>([]);
  const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  const [creating, setCreating] = useState(false); const [editing, setEditing] = useState<User | null>(null);
  const allowed = actor?.role === 'ADMIN' || actor?.role === 'PROVIDER';
  async function load() { try { const data = await request<{ items: User[] }>('/users'); setItems(data.items); } catch (e) { setError(message(e)); } }
  useEffect(() => { if (allowed) void load(); }, [allowed]);
  if (!actor) return <Navigate to="/login" replace />;
  if (!allowed) return <Navigate to="/" replace />;
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault(); const form = new FormData(e.currentTarget); setBusy(true); setError('');
    try {
      if (editing) await request(`/users/${editing.id}`, 'PATCH', { role: form.get('role'), status: form.get('status'), version: editing.version });
      else await request('/users', 'POST', { name: form.get('name'), email: form.get('email'), password: form.get('password'), role: form.get('role') });
      setCreating(false); setEditing(null); await load();
    } catch (e) { setError(message(e)); } finally { setBusy(false); }
  }
  return <main id="main" className="page"><div className="page-heading"><div><h1>Users</h1><p className="muted">Manage access to this client workspace.</p></div><div className="inline-actions"><button className="btn secondary" onClick={() => { setError(''); void load(); }}>Refresh users</button><button className="btn primary" onClick={() => { setError(''); setCreating(true); }}>New user</button></div></div>
    {error && !creating && !editing && <ErrorNotice>{error}</ErrorNotice>}
    <div className="table-scroll" role="region" aria-label="Workspace users" tabIndex={0}><table className="applications-table"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead><tbody>{items.map(user => <tr key={user.id}><td>{user.name || 'Unnamed user'}</td><td>{user.email}</td><td>{user.role === 'ADMIN' ? 'Administrator' : user.role === 'PROVIDER' ? 'Provider' : 'Offerer'}</td><td>{user.status === 'ACTIVE' ? 'Active' : 'Suspended'}</td><td>{String(user.id) !== actor.user_id && user.role !== 'PROVIDER' && <button className="btn secondary small-btn" onClick={() => { setError(''); setEditing(user); }}>Manage access</button>}</td></tr>)}</tbody></table></div>
    <p className="small muted">Showing up to 500 users. Provider accounts are provisioned by the service team. Changes to access end existing sessions.</p>
    {(creating || editing) && <Modal title={editing ? 'Manage access' : 'New user'} busy={busy} onClose={() => { setCreating(false); setEditing(null); }}>
      {error && <ErrorNotice>{error}</ErrorNotice>}<form onSubmit={save}>
      {editing ? <p>{editing.email}</p> : <><label className="field">Full name<input name="name" required maxLength={150} disabled={busy} autoFocus /></label><label className="field">Email address<input name="email" type="email" required maxLength={254} disabled={busy} autoComplete="off" /></label><label className="field">Initial password<input name="password" type="password" required minLength={12} maxLength={72} disabled={busy} autoComplete="new-password" /></label><p className="small muted">Use 12–72 bytes. Share credentials through an approved private channel. Email delivery is not configured. Users can change their password in My account.</p></>}
      <label className="field">Role<select name="role" defaultValue={editing?.role || 'OFFERER'} disabled={busy}><option value="OFFERER">Offerer — own applications</option><option value="ADMIN">Administrator — all client applications and users</option></select></label>
      {editing && <label className="field">Status<select name="status" defaultValue={editing.status} disabled={busy}><option value="ACTIVE">Active</option><option value="SUSPENDED">Suspended</option></select></label>}
      <div className="modal-actions"><button type="button" className="btn secondary" disabled={busy} onClick={() => { setCreating(false); setEditing(null); }}>Cancel</button><button className="btn primary" disabled={busy}>{busy ? 'Saving…' : 'Save user'}</button></div></form>
    </Modal>}
  </main>;
}

export function Profile() {
  const { actor, setActor } = useSession(); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  if (!actor) return <Navigate to="/login" replace />;
  if (!actor.user_id) return <Navigate to="/" replace />;
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault(); const form = new FormData(e.currentTarget); setBusy(true); setError('');
    if (form.get('password') !== form.get('confirm')) { setError('The new passwords do not match.'); setBusy(false); return; }
    try { await request('/profile/password', 'POST', { current_password: form.get('current'), password: form.get('password') }); setActor(null); }
    catch (e) { setError(message(e)); } finally { setBusy(false); }
  }
  return <main id="main" className="page"><h1>My account</h1><p>{actor.email}</p><section className="question-card"><h2>Change password</h2><p>All existing sessions will end. Sign in again with your new password.</p>{error && <ErrorNotice>{error}</ErrorNotice>}<form onSubmit={save}><label className="field">Current password<input name="current" type="password" required autoComplete="current-password" disabled={busy} /></label><label className="field">New password<input name="password" type="password" required minLength={12} maxLength={72} autoComplete="new-password" disabled={busy} /></label><label className="field">Confirm new password<input name="confirm" type="password" required minLength={12} maxLength={72} autoComplete="new-password" disabled={busy} /></label><button className="btn primary" disabled={busy}>{busy ? 'Updating…' : 'Change password'}</button></form></section></main>;
}
