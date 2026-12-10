import { useEffect, useState, type FormEvent } from 'react';
import { request, message } from '../api';
import { ErrorNotice, Modal } from './ui';
type Offerer = { id: number; name: string; email: string; role: string; status: string };
export function Owner({ id, version, current, onClose, onAssigned }: { id: string; version: number; current: number | null; onClose: () => void; onAssigned: () => void }) {
  const [users, setUsers] = useState<Offerer[]>([]); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  useEffect(() => { request<{ items: Offerer[] }>('/users').then(data => setUsers(data.items.filter(u => u.role === 'OFFERER' && u.status === 'ACTIVE'))).catch(e => setError(message(e))); }, []);
  async function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault(); const data = new FormData(e.currentTarget); setBusy(true); setError('');
    try { await request(`/applications/${id}/owner`, 'POST', { user_id: Number(data.get('user')), version }); onAssigned(); }
    catch (e) { setError(message(e)); } finally { setBusy(false); }
  }
  return <Modal title="Assign account owner" busy={busy} onClose={onClose}>{error && <ErrorNotice>{error}</ErrorNotice>}<p>The selected offerer will have access to this application. Previous private links and editing sessions will end. Verify the recipient before assigning.</p><form onSubmit={save}><label className="field">Offerer account<select name="user" defaultValue={current || ''} required disabled={busy}><option value="">Select an offerer</option>{users.map(user => <option value={user.id} key={user.id}>{user.name} — {user.email}</option>)}</select></label><div className="modal-actions"><button type="button" className="btn secondary" disabled={busy} onClick={onClose}>Cancel</button><button className="btn primary" disabled={busy || !users.length}>{busy ? 'Assigning…' : 'Assign owner'}</button></div></form></Modal>;
}
