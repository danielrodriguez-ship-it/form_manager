import { useEffect, useState } from 'react';
import { Copy, Check } from 'lucide-react';
import { request, message } from '../api';
import { Busy, ErrorNotice, Modal, formatDate } from './ui';
export function ShareLink({ id, initial, onClose }: { id: string; initial?: { url: string; expires_at: string }; onClose: () => void }) {
  const [link, setLink] = useState(initial); const [error, setError] = useState(''); const [copied, setCopied] = useState(false);
  useEffect(() => { if (!initial) request<{ url: string; expires_at: string }>(`/applications/${id}/link`, 'POST', {}).then(setLink).catch(e => setError(message(e))); }, [id, initial]);
  async function copy() { try { await navigator.clipboard.writeText(link!.url); setCopied(true); } catch { setError('Clipboard access is unavailable. Select the link and copy it manually.'); } }
  return <Modal title="Share application" onClose={onClose}><p>Share this private link with the applicant to let them complete the form and resume later.</p>{error && <ErrorNotice>{error}</ErrorNotice>}{!link && !error && <Busy />}{link && <><label className="field">Private link<input className="share-input" readOnly value={link.url} onFocus={e => e.target.select()} /></label><p className="muted small">Expires {formatDate(link.expires_at)}. Anyone with this link can access this application.</p><button className="btn primary full" onClick={copy}>{copied ? <Check size={18} /> : <Copy size={18} />}{copied ? 'Link copied' : 'Copy link'}</button><p className="small muted">Email is not sent automatically.</p></>}</Modal>;
}
