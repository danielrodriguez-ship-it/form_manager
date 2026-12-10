import { useEffect, useRef, useState } from 'react';
import SignatureCanvas from 'react-signature-canvas';
import { Eraser, PenLine, ShieldCheck } from 'lucide-react';
import type { Application, SchemaNode } from '../types';
import { ErrorNotice, Modal, formatDate } from './ui';

export function Signature({ app, schema, applicant, onSign, onDirty }: { app: Application; schema: SchemaNode; applicant: boolean; onSign: (png: string) => Promise<boolean>; onDirty: (dirty: boolean) => void }) {
  const pad = useRef<SignatureCanvas>(null); const container = useRef<HTMLDivElement>(null);
  const [accepted, setAccepted] = useState(false); const [drawn, setDrawn] = useState(false); const [confirm, setConfirm] = useState(false); const [busy, setBusy] = useState(false); const [error, setError] = useState('');
  const enabled = applicant && app.status === 'READY_TO_SIGN';
  useEffect(() => { onDirty(drawn || accepted); }, [drawn, accepted, onDirty]);
  useEffect(() => {
    if (!enabled || !container.current) return;
    // Preserve and scale strokes on orientation/viewport changes.
    let width = 0;
    const observer = new ResizeObserver(() => {
      if (!pad.current || !container.current) return;
      const next = Math.floor(container.current.clientWidth); if (!next || next === width) return;
      const points = pad.current.toData();
      const ratio = Math.min(2, Math.max(1, window.devicePixelRatio || 1), 1990 / next); /* backend max 2000x1000 px */ const canvas = pad.current.getCanvas();
      canvas.width = next * ratio; canvas.height = 200 * ratio; canvas.getContext('2d')!.scale(ratio, ratio);
      if (width) for (const group of points) for (const point of group) point.x *= next / width;
      pad.current.clear(); pad.current.fromData(points); width = next;
    });
    observer.observe(container.current); return () => observer.disconnect();
  }, [enabled]);
  async function sign() {
    if (!pad.current || pad.current.isEmpty() || !accepted) return;
    setBusy(true); setError('');
    try { if (await onSign(pad.current.toDataURL('image/png'))) { setDrawn(false); setAccepted(false); setConfirm(false); onDirty(false); } else { setConfirm(false); setError('Unable to submit your signature. Review the form notice before trying again.'); } }
    finally { setBusy(false); }
  }
  return <article className="question-card declaration"><div className="question-heading"><span className="question-number">24</span><div><p className="eyebrow">APPLICANT DECLARATION</p><h3 lang="en">{schema.title}</h3></div></div>
    {app.status === 'COMPLETED' ? <div className="completion-banner"><ShieldCheck size={28} /><div><h3>Application signed and completed</h3><p>{app.signature?.name} · {app.signature && formatDate(app.signature.signed_at)}</p><p className="small">Your signature is included in the final PDF.</p></div></div> : enabled ? <><div className="signature-identity"><span className="small muted">Signatory · Primary applicant</span><strong>{app.applicant_name}</strong></div><label className="accept-declaration"><input type="checkbox" checked={accepted} disabled={busy} onChange={e => setAccepted(e.target.checked)} /><span>I have read and accept the declaration above. I confirm that the information in this form is complete and correct.</span></label><div ref={container} className="signature-surface"><SignatureCanvas ref={pad} penColor="#172b4d" minWidth={1.3} maxWidth={2.6} clearOnResize={false} onEnd={() => setDrawn(!pad.current?.isEmpty())} canvasProps={{ className: 'signature-canvas', 'aria-label': 'Draw your signature using a mouse or touch', role: 'img' }} /><span aria-hidden="true">Sign here</span></div><div className="signature-tools"><p className="small muted">Draw your signature using a mouse or touch.</p><button className="text-btn" disabled={busy} onClick={() => { pad.current?.clear(); setDrawn(false); }}><Eraser size={16} />Clear signature</button></div>{error && <ErrorNotice>{error}</ErrorNotice>}<button className="btn primary" disabled={!accepted || !drawn || busy} onClick={() => setConfirm(true)}><PenLine size={18} />Sign and complete</button><p className="small muted">The signature date and details are recorded when you confirm.</p></> : <div className="notice info">{app.status === 'IN_PROGRESS' ? 'Signature will be available once the officer reviews the form and marks it ready to sign.' : 'The application is ready. Only the applicant can sign using their private link.'}</div>}
    {confirm && <Modal title="Confirm signature" onClose={() => setConfirm(false)} busy={busy}><p>You are signing as <strong>{app.applicant_name}</strong>. The final PDF will be generated and answers will be permanently locked.</p><p className="muted">Review all sections before continuing. This action cannot be undone.</p><div className="modal-actions"><button className="btn secondary" disabled={busy} onClick={() => setConfirm(false)}>Continue reviewing</button><button className="btn primary" disabled={busy} onClick={sign}>{busy ? 'Generating document…' : 'Confirm and sign'}</button></div></Modal>}
  </article>;
}
