import { useEffect, useRef, type ReactNode } from 'react';
import { X, Check, Clock3, FileCheck2, LoaderCircle } from 'lucide-react';
import type { Status } from '../types';
import { installation } from '../installation';

export const STATUS_LABEL: Record<Status, string> = { IN_PROGRESS: 'In progress', READY_TO_SIGN: 'Ready to sign', COMPLETED: 'Completed' };
export function StatusBadge({ status }: { status: Status }) {
  const Icon = status === 'COMPLETED' ? Check : status === 'READY_TO_SIGN' ? FileCheck2 : Clock3;
  return <span className={`status-badge ${status.toLowerCase()}`}><Icon size={13} />{STATUS_LABEL[status]}</span>;
}
export function Progress({ value, label = 'Completion' }: { value: number; label?: string }) {
  return <div className="progress-wrap"><div className="progress-caption"><span>{label}</span><strong>{value}%</strong></div><div className="progress-track" role="progressbar" aria-label={label} aria-valuenow={value} aria-valuemin={0} aria-valuemax={100}><span style={{ width: `${value}%` }} /></div></div>;
}
export function Busy({ label = 'Loading…' }: { label?: string }) { return <div className="busy" role="status"><LoaderCircle size={20} className="spin" />{label}</div>; }
export function ErrorNotice({ children }: { children: ReactNode }) { return <div className="notice error" role="alert">{children}</div>; }
export function Modal({ title, children, onClose, busy = false }: { title: string; children: ReactNode; onClose: () => void; busy?: boolean }) {
  const ref = useRef<HTMLDialogElement>(null);
  useEffect(() => { ref.current?.showModal(); const current = ref.current; return () => current?.close(); }, []);
  return <dialog ref={ref} className="modal" aria-label={title} onCancel={e => { e.preventDefault(); if (!busy) onClose(); }}>
    <div className="modal-heading"><h2>{title}</h2><button className="icon-btn" aria-label="Close dialog" disabled={busy} onClick={onClose}><X size={21} /></button></div>{children}
  </dialog>;
}
export function formatDate(value: string) {
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : new Intl.DateTimeFormat(installation.locale, { dateStyle: 'medium', timeStyle: 'short', timeZone: installation.timezone }).format(date);
}
