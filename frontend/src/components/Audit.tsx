import { useEffect, useState } from 'react';
import { message, request } from '../api';
import type { AuditEntry, OwnershipEntry } from '../types';
import { Busy, ErrorNotice, formatDate, Modal } from './ui';

const names: Record<string, string> = { CREATED: 'Application created', UPDATED: 'Answers updated', LOCK_ACQUIRED: 'Editing started', LOCK_RELEASED: 'Editing released', READY_TO_SIGN: 'Ready to sign', REOPENED: 'Application reopened', SIGNED: 'Application signed', TOKEN_ISSUED: 'Private link created', TOKEN_REVOKED: 'Previous link revoked', PDF_DOWNLOADED: 'PDF downloaded' };
// Offerer accounts share the APPLICANT actor type with case links; their ids carry a user: prefix.
const actorLabel = (item: AuditEntry) => item.actor_type === 'OFFICER' ? 'Administrator' : item.actor_id.startsWith('user:') ? 'Offerer account' : item.actor_id ? 'Private link' : 'Applicant';
export function Audit({ id, onClose }: { id: string; onClose: () => void }) {
  const [items, setItems] = useState<AuditEntry[]>([]); const [owners, setOwners] = useState<OwnershipEntry[]>([]); const [busy, setBusy] = useState(false); const [more, setMore] = useState(true); const [error, setError] = useState('');
  async function load(after = 0) {
    setBusy(true); setError('');
    try { const data = await request<{ items: AuditEntry[]; ownership?: OwnershipEntry[] }>(`/applications/${id}/audit?after=${after}`); setItems(old => after ? [...old, ...data.items] : data.items); if (!after) setOwners(data.ownership || []); setMore(data.items.length === 100); }
    catch (e) { setError(message(e)); } finally { setBusy(false); }
  }
  useEffect(() => { void load(); }, [id]);
  return <Modal title="Application history" onClose={onClose}><p className="muted">Recorded changes, oldest first. New entries identify changed fields without copying personal answers.</p>{error && <ErrorNotice>{error}</ErrorNotice>}<ol className="audit-list">{items.map(item => <li key={item.id}><strong>{names[item.action] || item.action}</strong><p className="small muted">{actorLabel(item)} · {formatDate(item.created_at)}</p>{item.diff && Object.keys(item.diff).length > 0 && <details><summary>View changes</summary><pre>{JSON.stringify(item.diff, null, 2)}</pre></details>}</li>)}</ol>{owners.length > 0 && <><h3>Owner changes</h3><ol className="audit-list">{owners.map(entry => <li key={entry.id}><strong>Owner assigned</strong><p className="small muted">User #{entry.owner_user_id} · by user #{entry.actor_user_id ?? 'system'} · {formatDate(entry.created_at)}</p></li>)}</ol></>}{busy ? <Busy /> : more && <button className="btn secondary" onClick={() => load(items.at(-1)?.id || 0)}>{error ? 'Retry' : 'Load more'}</button>}</Modal>;
}
