import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link, Navigate } from 'react-router-dom';
import { Plus, Search, ArrowUpRight, Copy, Download, RefreshCw, ChevronLeft, ChevronRight } from 'lucide-react';
import { useSession } from '../session';
import { request, message, downloadPdf, downloadBlob, ApiError } from '../api';
import type { Application, ApplicationSummary, Status } from '../types';
import { ErrorNotice, Modal, Progress, StatusBadge, STATUS_LABEL, formatDate } from '../components/ui';
import { ShareLink } from '../components/ShareLink';

type Listing = { items: ApplicationSummary[]; total: number; counts: Record<Status, number> };
function csvCell(value: string | number) { const text = String(value); return '"' + (/^[\s]*[=+\-@\t\r]/.test(text) ? "'" : '') + text.replaceAll('"', '""') + '"'; }
export function Dashboard() {
  const { actor } = useSession();
  const [listing, setListing] = useState<Listing | null>(null); const [error, setError] = useState('');
  const [search, setSearch] = useState(''); const [status, setStatus] = useState(''); const [offset, setOffset] = useState(0);
  const [loading, setLoading] = useState(true); const [tick, setTick] = useState(0);
  const [creating, setCreating] = useState(false); const [busy, setBusy] = useState(false); const [formError, setFormError] = useState('');
  const [share, setShare] = useState<{ id: string; initial?: { url: string; expires_at: string } } | null>(null);
  const [expired, setExpired] = useState(false); const [downloading, setDownloading] = useState('');
  const [selected, setSelected] = useState<Set<string>>(new Set()); const selectAll = useRef<HTMLInputElement>(null);
  useEffect(() => { if (selectAll.current) selectAll.current.indeterminate = selected.size > 0 && selected.size < (listing?.items.length || 0); }, [selected, listing]);
  useEffect(() => {
    if (!actor?.user_id || actor.role === 'PROVIDER') return;
    let active = true; setLoading(true); setSelected(new Set());
    const timer = window.setTimeout(() => {
      request<Listing>(`/applications?offset=${offset}&q=${encodeURIComponent(search)}&status=${status}`).then(data => { if (active) { setListing(data); setError(''); } }).catch(e => { if (active) { setError(message(e)); if (e instanceof ApiError && e.status === 401) setExpired(true); } }).finally(() => { if (active) setLoading(false); });
    }, search ? 300 : 0);
    return () => { active = false; clearTimeout(timer); };
  }, [actor, offset, search, status, tick]);
  if (!actor) return <Navigate to="/login" replace />;
  if (actor.role === 'PROVIDER') return <Navigate to="/users" replace />;
  if (!actor.user_id) return <Navigate to={`/applications/${actor.application_id}`} replace />;
  async function create(e: FormEvent<HTMLFormElement>) {
    e.preventDefault(); setBusy(true); setFormError(''); const form = new FormData(e.currentTarget);
    try {
      const result = await request<{ application: Application; link: { url: string; expires_at: string } | null }>('/applications', 'POST', { applicant_name: form.get('name'), applicant_email: form.get('email') });
      setCreating(false); if (result.link) setShare({ id: result.application.id, initial: result.link }); setOffset(0); setStatus(''); setSearch(''); setTick(t => t + 1);
    } catch (e) { setFormError(message(e)); } finally { setBusy(false); }
  }
  async function pdf(row: ApplicationSummary) { setDownloading(row.id); try { await downloadPdf(row.id, row.reference_code); } catch (e) { setError(message(e)); } finally { setDownloading(''); } }
  function toggle(id: string) { setSelected(old => { const next = new Set(old); if (next.has(id)) next.delete(id); else next.add(id); return next; }); }
  function exportSelected() {
    const rows: (string | number)[][] = [['Reference', 'Applicant', 'Email', 'Status', 'Completion (%)', 'Updated (UTC)'], ...(listing?.items || []).filter(row => selected.has(row.id)).map(row => [row.reference_code, row.applicant_name, row.applicant_email, STATUS_LABEL[row.status], row.completion_pct, row.updated_at])];
    downloadBlob(new Blob(['\uFEFF' + rows.map(row => row.map(csvCell).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' }), 'm17-selected-applications.csv');
  }
  const counts = listing?.counts;
  return <main id="main" className="page dashboard">
    <div className="page-heading"><div><h1>Applications</h1><p className="muted">Manage M17 preparation, review and signature.</p></div><button className="btn primary" onClick={() => { setCreating(true); setFormError(''); }} disabled={expired}><Plus size={16} />New application</button></div>
    <section className="stats-grid" aria-label="Application summary">{[
      { title: 'All applications', value: counts ? Object.values(counts).reduce((a, b) => a + b, 0) : '—' },
      { title: 'In progress', value: counts?.IN_PROGRESS ?? '—' },
      { title: 'Ready to sign', value: counts?.READY_TO_SIGN ?? '—' },
      { title: 'Completed', value: counts?.COMPLETED ?? '—' },
    ].map(s => <article className="stat-card" key={s.title}><span>{s.title}</span><strong>{s.value}</strong></article>)}</section>
    {error && <ErrorNotice>{error} {expired ? <Link to="/logout">Sign in again</Link> : <button className="text-btn" onClick={() => setTick(t => t + 1)}>Retry</button>}</ErrorNotice>}
    <section className="applications-panel" aria-label="Applications">
      <div className="table-toolbar"><label className="search-box"><Search size={16} /><span className="sr-only">Search applications</span><input placeholder="Search name, email or reference" value={search} onChange={e => { setSearch(e.target.value); setOffset(0); }} /></label><label className="status-filter"><span className="sr-only">Filter by status</span><select value={status} onChange={e => { setStatus(e.target.value); setOffset(0); }}><option value="">All statuses</option>{Object.entries(STATUS_LABEL).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label><button className="icon-btn refresh-btn" title="Refresh applications" aria-label="Refresh applications" disabled={loading} onClick={() => setTick(t => t + 1)}><RefreshCw size={16} className={loading ? 'spin' : ''} /></button></div>
      {selected.size > 0 && <div className="bulk-toolbar" role="region" aria-label="Selected applications"><span aria-live="polite">{selected.size} selected on this page</span><button className="btn secondary small-btn" onClick={exportSelected}><Download size={15} />Export selected CSV</button><button className="text-btn" onClick={() => setSelected(new Set())}>Clear selection</button></div>}
      {loading || listing?.items.length ? <div className="table-scroll" role="region" aria-label="Application records" tabIndex={0} aria-busy={loading}>
        {loading && <span role="status" className="sr-only">Loading applications…</span>}
        <table className="applications-table"><thead><tr><th className="selection-cell"><input ref={selectAll} type="checkbox" aria-label="Select all applications on this page" checked={!!listing?.items.length && selected.size === listing.items.length} disabled={loading || !listing?.items.length} onChange={e => setSelected(new Set(e.target.checked ? listing?.items.map(row => row.id) : []))} /></th><th>Applicant</th><th>Status</th><th className="numeric">Completion</th><th>Last updated</th><th className="actions-heading">Actions</th></tr></thead><tbody>
        {loading ? Array.from({ length: 5 }, (_, i) => <tr className="skeleton-row" aria-hidden="true" key={i}><td><span className="skeleton skeleton-check" /></td><td><span className="skeleton skeleton-name" /><span className="skeleton skeleton-detail" /></td><td><span className="skeleton" /></td><td><span className="skeleton" /></td><td><span className="skeleton" /></td><td><span className="skeleton" /></td></tr>) : listing!.items.map(row => <tr key={row.id} className={selected.has(row.id) ? 'selected-row' : ''}><td className="selection-cell"><input type="checkbox" aria-label={`Select ${row.applicant_name}`} checked={selected.has(row.id)} onChange={() => toggle(row.id)} /></td><td><div className="applicant-cell"><Link className="person-name" to={`/applications/${row.id}`}>{row.applicant_name || 'Unnamed applicant'}</Link><span className="email">{row.applicant_email}</span><small>{row.reference_code}</small></div></td><td><StatusBadge status={row.status} /></td><td className="numeric"><Progress value={row.completion_pct} label="Complete" /></td><td className="date-cell">{formatDate(row.updated_at)}</td><td><div className="table-actions">{actor.role === 'ADMIN' && <button className="icon-btn" onClick={() => setShare({ id: row.id })} title="Copy private link" aria-label={`Copy link for ${row.applicant_name}`}><Copy size={16} /></button>}<button className="icon-btn" disabled={row.status !== 'COMPLETED' || !!downloading} onClick={() => pdf(row)} title={row.status === 'COMPLETED' ? 'Download PDF' : 'PDF available after signing'} aria-label={downloading === row.id ? 'Downloading PDF…' : `Download PDF for ${row.applicant_name}`}><Download size={16} className={downloading === row.id ? 'pulse' : ''} /></button><Link className="open-action" to={`/applications/${row.id}`}>Open<ArrowUpRight size={14} /></Link></div></td></tr>)}
        </tbody></table></div> : !error && <div className="empty-state"><h2>{search || status ? 'No records found' : 'No applications yet'}</h2><p>{search || status ? 'Try another search or change the status filter.' : 'Create an application to start preparing an M17 form.'}</p>{search || status ? <button className="btn secondary" onClick={() => { setSearch(''); setStatus(''); setOffset(0); }}>Clear filters</button> : <button className="btn secondary" onClick={() => setCreating(true)}><Plus size={16} />Create application</button>}</div>}
      <div className="table-footer"><span>{listing?.total ? `${offset + 1}–${Math.min(offset + 50, listing.total)} of ${listing.total} applications` : '0 applications'}</span><div className="pagination"><button className="icon-btn" aria-label="Previous page" disabled={offset === 0 || loading} onClick={() => setOffset(n => Math.max(0, n - 50))}><ChevronLeft size={16} /></button><span>Page {Math.floor(offset / 50) + 1}</span><button className="icon-btn" aria-label="Next page" disabled={!listing || offset + 50 >= listing.total || loading} onClick={() => setOffset(n => n + 50)}><ChevronRight size={16} /></button></div></div>
    </section>
    {creating && <Modal title="New M17 application" busy={busy} onClose={() => setCreating(false)}><p className="muted">Enter the primary applicant’s details.</p>{formError && <ErrorNotice>{formError}</ErrorNotice>}<form onSubmit={create}><label className="field">Applicant name<input name="name" required maxLength={300} autoComplete="off" autoFocus disabled={busy} /></label><label className="field">Applicant email<input name="email" type="email" defaultValue={actor.role === 'OFFERER' ? actor.email : ''} readOnly={actor.role === 'OFFERER'} required maxLength={254} autoComplete="off" disabled={busy} /></label><p className="small muted">{actor.role === 'ADMIN' ? 'A private link will be available after creating the application.' : 'This application will belong to your account.'}</p><div className="modal-actions"><button type="button" className="btn secondary" onClick={() => setCreating(false)} disabled={busy}>Cancel</button><button className="btn primary" disabled={busy}>{busy ? 'Creating…' : 'Create application'}</button></div></form></Modal>}
    {share && <ShareLink {...share} onClose={() => setShare(null)} />}
  </main>;
}