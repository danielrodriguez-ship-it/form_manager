import { useEffect, useRef, useState } from 'react';
import { Link, Navigate, useBlocker, useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, ArrowRight, Check, CheckCheck, Cloud, Copy, Download, History, LockKeyhole, Pencil, Save, ShieldCheck } from 'lucide-react';
import { useSession } from '../session';
import { useApplication } from '../useApplication';
import { downloadBlob, downloadPdf, message } from '../api';
import { Busy, ErrorNotice, Modal, Progress, StatusBadge } from '../components/ui';
import { active, HelpText, SchemaField, FieldErrorsContext } from '../components/SchemaField';
import { ShareLink } from '../components/ShareLink';
import { Signature } from '../components/Signature';
import { Owner } from '../components/Owner';
import { Audit } from '../components/Audit';

const sectionLabels = ['Applicants', 'Home country', 'Life in Australia', 'Value of study', 'Immigration history', 'Other matters', 'Additional information', 'Declaration and signature'];
export function EditorRoute() {
  const { id } = useParams(); const { actor } = useSession();
  if (!actor) return <Navigate to="/login" replace />;
  return <Editor key={id} id={id!} />;
}
function Editor({ id }: { id: string }) {
  const { actor } = useSession(); const officer = actor?.role === 'ADMIN'; const navigate = useNavigate();
  const form = useApplication(id); const { app, schema } = form;
  const [section, setSection] = useState(1); const [share, setShare] = useState(false); const [audit, setAudit] = useState(false);
  const [action, setAction] = useState<'ready' | 'reopen' | null>(null); const [busy, setBusy] = useState(false); const [error, setError] = useState('');
  const [owner, setOwner] = useState(false);
  const [signatureDirty, setSignatureDirty] = useState(false);
  const exitSaved = useRef(false);
  useEffect(() => { const warn = (e: BeforeUnloadEvent) => { if (signatureDirty || busy) { e.preventDefault(); e.returnValue = ''; } }; window.addEventListener('beforeunload', warn); return () => window.removeEventListener('beforeunload', warn); }, [signatureDirty, busy]);
  const blocker = useBlocker(({ currentLocation, nextLocation }) => !exitSaved.current && (form.dirtyCount > 0 || form.saving || signatureDirty || busy) && currentLocation.pathname !== nextLocation.pathname);
  if (form.loading) return <main id="main" className="page"><Busy label="Loading application…" /></main>;
  if (!app || !schema) return <main id="main" className="page"><ErrorNotice>{form.error || 'Unable to open this application.'}</ErrorNotice><Link className="btn secondary" to="/">Back to applications</Link></main>;
  const editable = form.owned && app.status === 'IN_PROGRESS' && !busy;
  const sectionQuestions = Object.entries(schema.properties).filter(([, q]) => q['x-section'] === section && active(q['x-activeWhen'], form.draft));
  const missing = app.completion.missing_questions;
  const statusText = form.saving ? 'Saving changes…' : form.dirtyCount ? `${form.dirtyCount} questions with unsaved changes` : form.savedAt ? 'All changes saved' : 'Up to date';
  function go(next: number) {
    if (signatureDirty && !window.confirm('Your signature has not been submitted. Discard it and change sections?')) return;
    setSignatureDirty(false); setSection(next); window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  async function saveExit() {
    setBusy(true);
    if (await form.flush()) { await form.release(); exitSaved.current = true; setBusy(false); navigate('/logout'); } else setBusy(false);
  }
  async function changeState() { setBusy(true); if (await form.transition(action!)) setAction(null); setBusy(false); }
  async function pdf() { try { await downloadPdf(app!.id, app!.reference_code); } catch (e) { setError(message(e)); } }
  function discardReload() { if (form.dirtyCount && !window.confirm('Discard unsaved changes in this tab and reload the saved version?')) return; void form.reload(); }
  return <main id="main" className="page editor-page"><div className="editor-heading"><div>{actor?.user_id && <Link className="back-link" to="/"><ArrowLeft size={15} />All applications</Link>}<p className="eyebrow">{app.reference_code}</p><h1>{app.applicant_name || 'M17 Forms'}</h1><div className="editor-subtitle"><StatusBadge status={app.status} /><span className="small muted">{app.applicant_email}</span></div></div><div className="editor-tools">{actor?.user_id && <button className="btn secondary small-btn" onClick={() => setAudit(true)}><History size={16} />History</button>}{officer && <><button className="btn secondary small-btn" disabled={app.status !== 'IN_PROGRESS' || form.dirtyCount > 0 || form.saving || busy} title={app.status !== 'IN_PROGRESS' ? 'Only draft applications can change owner' : undefined} onClick={() => setOwner(true)}>Assign owner</button><button className="btn secondary small-btn" onClick={() => setShare(true)}><Copy size={16} />Private link</button></>}{app.pdf_available && <button className="btn primary small-btn" onClick={pdf}><Download size={17} />Download PDF</button>}</div></div>
    {(form.error || error) && <ErrorNotice>{form.error || error}</ErrorNotice>}
    {form.dirtyCount > 0 && !form.owned && <div className="notice warning"><strong>Your unsaved changes are still in this tab.</strong><p>Download a copy before reloading, then compare your answers with the saved version.</p><div className="inline-actions"><button className="btn secondary small-btn" onClick={() => downloadBlob(new Blob([JSON.stringify({ reference: app.reference_code, form_data: form.draft }, null, 2)], { type: 'application/json' }), `${app.reference_code}-unsaved.json`)}>Download unsaved changes</button><button className="text-btn" onClick={discardReload}>Discard and reload</button></div></div>}
    {app.status === 'IN_PROGRESS' && !form.owned && !form.dirtyCount && <div className="notice info lock-notice"><LockKeyhole size={20} /><div><strong>Read-only mode</strong><p>{app.lock.actor ? 'Another person or tab may be editing. Enable editing when the application becomes available.' : 'Enable editing to update the answers.'}</p></div><button className="btn secondary small-btn" onClick={form.acquire}>Enable editing</button></div>}
    {app.status === 'READY_TO_SIGN' && <div className="notice success lock-notice"><ShieldCheck size={22} /><div><strong>Review complete · Ready to sign</strong><p>{officer ? 'Answers are locked while the applicant reviews and signs.' : 'Review all eight sections, then sign the declaration.'}</p></div><button className="btn secondary small-btn" onClick={() => go(8)}>View declaration<ArrowRight size={15} /></button></div>}
    <div className="editor-grid"><aside className="section-sidebar"><div className="section-sidebar-heading"><p className="eyebrow">FORM SECTIONS</p><Progress value={app.completion_pct} label="Completion" /></div><nav aria-label="Form sections">{schema['x-sections'].map((s, index) => {
      const keys = Object.entries(schema.properties).filter(([key, q]) => key !== 'q24' && q['x-section'] === s.id).map(([key]) => key);
      const done = s.id === 8 ? app.status === 'COMPLETED' : keys.every(k => !missing.includes(k));
      return <button key={s.id} onClick={() => go(s.id)} className={`section-link ${section === s.id ? 'current' : ''}`} aria-current={section === s.id ? 'step' : undefined}><span className={done ? 'step-number done' : 'step-number'}>{done ? <Check size={14} /> : String(index + 1).padStart(2, '0')}</span><span>{sectionLabels[index]}</span></button>;
    })}</nav><div className="section-foot"><ShieldCheck size={17} /><span>Progress reflects saved answers.</span></div></aside>
    <div className="form-content"><div className="form-section-heading"><p className="eyebrow">SECTION {String(section).padStart(2, '0')} OF 08</p><h2>{sectionLabels[section - 1]}</h2><p lang="en">{schema['x-sections'].find(s => s.id === section)?.title}</p></div>
      {section === 1 && <details className="instructions"><summary>Form instructions</summary><HelpText items={schema['x-instructions']} /><p className="small">Read the instructions on translations and supporting documents. Submit supporting documents through the channel provided by your officer.</p></details>}
      {sectionQuestions.map(([key, question]) => key === 'q24' ? <Signature key={key} app={app} schema={question} applicant={!officer && (app.ownership.user_id === null || String(app.ownership.user_id) === actor?.user_id)} onDirty={setSignatureDirty} onSign={async png => { setBusy(true); const ok = await form.transition('sign', { accepted: true, signature_png_base64: png }); setBusy(false); return ok; }} /> : <article className="question-card" key={key}><div className="question-heading"><span className="question-number">{question['x-number']}</span><div><h3 lang="en">{question.title}</h3>{question['x-help'] && <HelpText items={question['x-help']} />}</div></div><FieldErrorsContext.Provider value={form.fieldErrors}><SchemaField schema={question} value={form.draft[key]} onChange={v => form.change(key, v)} disabled={!editable} path={key} root={form.draft} hideLabel /></FieldErrorsContext.Provider><div className="question-foot">{missing.includes(key) ? <span>Incomplete</span> : <span className="answered"><Check size={13} />Complete</span>}</div></article>)}
      <div className="section-pagination"><button className="btn secondary" disabled={section === 1} onClick={() => go(section - 1)}><ArrowLeft size={17} />Previous</button><span>{section} / 8</span><button className="btn secondary" disabled={section === 8} onClick={() => go(section + 1)}>Next<ArrowRight size={17} /></button></div>
      {officer && app.status !== 'COMPLETED' && <div className="review-panel"><div><h3>{app.status === 'READY_TO_SIGN' ? 'Changes required?' : 'Officer review'}</h3><p>{app.status === 'READY_TO_SIGN' ? 'Reopen the application to edit answers before signing.' : app.completion_pct < 100 ? `Complete the remaining questions: ${missing.map(k => k.replace('q', '')).join(', ')}.` : 'All questions are complete. Review the answers before enabling signature.'}</p></div><button className="btn primary small-btn" disabled={busy || (app.status === 'IN_PROGRESS' && (!form.owned || app.completion_pct < 100 || form.dirtyCount > 0 || form.saving))} onClick={() => setAction(app.status === 'IN_PROGRESS' ? 'ready' : 'reopen')}>{app.status === 'READY_TO_SIGN' ? <Pencil size={16} /> : <CheckCheck size={17} />}{app.status === 'READY_TO_SIGN' ? 'Reopen application' : 'Mark ready to sign'}</button></div>}
    </div></div>
    <div className="save-bar"><div aria-live="polite"><Cloud size={18} /><span>{app.status === 'IN_PROGRESS' ? statusText : 'Answers locked'}<small>{app.status === 'IN_PROGRESS' ? form.owned ? 'Editing enabled · Autosave on' : 'Read only' : 'All sections are available for review'}</small></span></div><div className="inline-actions">{form.dirtyCount > 0 && form.owned && <button className="text-btn" disabled={busy || form.saving} onClick={() => void form.flush()}>Save now</button>}<button className="btn secondary small-btn" disabled={busy || signatureDirty || form.saving} onClick={saveExit}><Save size={16} />Save and exit</button></div></div>
    {owner && <Owner id={id} version={app.ownership.version} current={app.ownership.user_id} onClose={() => setOwner(false)} onAssigned={() => { setOwner(false); void form.reload(); }} />}
    {share && <ShareLink id={id} onClose={() => setShare(false)} />}{audit && <Audit id={id} onClose={() => setAudit(false)} />}
    {action && <Modal title={action === 'ready' ? 'Enable applicant signature' : 'Reopen application'} busy={busy} onClose={() => setAction(null)}><p>{action === 'ready' ? 'Answers will be locked. The applicant can review and sign using their private link.' : 'Signature will be disabled and answers will become editable again.'}</p><div className="modal-actions"><button className="btn secondary" disabled={busy} onClick={() => setAction(null)}>Cancel</button><button className="btn primary" disabled={busy} onClick={changeState}>{busy ? 'Updating…' : 'Confirm'}</button></div></Modal>}
    {blocker.state === 'blocked' && <Modal title="Unsaved changes" onClose={() => blocker.reset()} busy={busy}><p>{signatureDirty ? 'Your signature has not been submitted.' : 'Save your changes before leaving this page.'}</p><div className="modal-actions"><button className="btn secondary" disabled={busy} onClick={() => blocker.reset()}>Keep editing</button><button className="text-btn" disabled={busy || form.saving} onClick={async () => { await form.release(); blocker.proceed(); }}>Discard and leave</button>{!signatureDirty && <button className="btn primary" disabled={busy} onClick={async () => { setBusy(true); if (await form.flush()) { await form.release(); blocker.proceed(); } setBusy(false); }}>Save and exit</button>}</div></Modal>}
  </main>;
}
