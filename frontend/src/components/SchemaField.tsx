import { Plus, Trash2 } from 'lucide-react';
import { createContext, useContext } from 'react';
import type { Answers, Condition, Help, Json, SchemaNode } from '../types';

export const FieldErrorsContext = createContext<Record<string, string>>({});

function object(value: Json | undefined): Record<string, Json> { return value && !Array.isArray(value) && typeof value === 'object' ? value : {}; }
export function active(condition: Condition | undefined, root: Answers, row?: Json): boolean {
  if (!condition) return true;
  if (condition.all) return condition.all.every(c => active(c, root, row));
  if (condition.any) return condition.any.some(c => active(c, root, row));
  let value: Json | undefined = condition.scope === 'row' ? row : root;
  for (const part of (condition.path || '').split('.')) value = object(value)[part];
  return value === condition.equals;
}
export function HelpText({ items }: { items: Help[] }) {
  return <div className="original-help" lang="en">{items.map((item, i) => typeof item === 'string' ? <p key={i}>{item}</p> : <ul key={i}>{item.items.map((child, j) => <li key={j}>{typeof child === 'string' ? child : <HelpText items={child.items} />}</li>)}</ul>)}</div>;
}
export function SchemaField({ schema, value, onChange, disabled, path, root, row, hideLabel = false }: {
  schema: SchemaNode; value: Json | undefined; onChange: (value: Json) => void; disabled: boolean; path: string; root: Answers; row?: Json; hideLabel?: boolean;
}) {
  const error = useContext(FieldErrorsContext)[path];
  if (!active(schema['x-activeWhen'], root, row)) return null;
  const type = typeof schema.type === 'string' ? schema.type : schema.type.find(t => t !== 'null');
  const id = `field-${path.replaceAll('.', '-')}`;
  const feedback = { 'aria-invalid': error ? true : undefined, 'aria-describedby': error ? `${id}-error` : undefined };
  if (type === 'object') return <div className="object-fields">{Object.entries(schema.properties || {}).map(([key, child]) => <SchemaField key={key} schema={child} value={object(value)[key]} onChange={v => onChange({ ...object(value), [key]: v })} disabled={disabled} path={`${path}.${key}`} root={root} row={value} />)}</div>;
  if (type === 'array') {
    const rows = Array.isArray(value) ? value : [];
    return <div className="repeatable-field">{!hideLabel && schema.title && <p className="field-label" lang="en">{schema.title}</p>}{rows.map((item, i) => <fieldset className="record-card" key={i} disabled={disabled}><legend>Record {i + 1}{path === 'q1.applicants' && i === 0 ? ' · Primary applicant' : ''}</legend><div className="record-actions"><button type="button" className="icon-btn" aria-label={`Remove record ${i + 1} from ${path}`} disabled={disabled} onClick={() => { if (Object.values(object(item)).some(v => v !== '' && v !== null) && !window.confirm('Remove this record and its answers?')) return; onChange(rows.filter((_, n) => n !== i)); }}><Trash2 size={16} /></button></div><div className="record-grid">{Object.entries(schema.items?.properties || {}).map(([key, child]) => <SchemaField key={key} schema={child} value={object(item)[key]} onChange={v => onChange(rows.map((r, n) => n === i ? { ...object(r), [key]: v } : r))} disabled={disabled} path={`${path}.${i}.${key}`} root={root} row={item} />)}</div></fieldset>)}
      {!rows.length && <div className="no-records"><p>{Array.isArray(value) ? 'No records declared for this question.' : 'Add any records that apply to this question.'}</p>{!disabled && path !== 'q1.applicants' && !Array.isArray(value) && <button type="button" className="text-btn" onClick={() => onChange([])}>No records to declare</button>}</div>}
      <button className="btn secondary small-btn" type="button" disabled={disabled || rows.length >= 200} onClick={() => onChange([...rows, {}])}><Plus size={16} />Add record</button>{rows.length > (schema['x-pdf']?.visibleRows || Infinity) && <p className="small muted">Additional records will appear in the PDF annex.</p>}</div>;
  }
  const label = schema.title || 'Answer';
  const optional = schema['x-optionalWhen'] && active(schema['x-optionalWhen'], root, row);
  const endOptional = path.endsWith('.ceased') || (path.endsWith('.ended') && (path.startsWith('q3.') || path.startsWith('q12.')));
  if (type === 'boolean') return <fieldset className="choice-field" disabled={disabled} aria-label={hideLabel ? label : undefined}>{!hideLabel && <legend lang="en">{label}</legend>}<div className="choices">{[{ value: true, label: 'Yes' }, { value: false, label: 'No' }].map(option => <label className={value === option.value ? 'selected' : ''} key={String(option.value)}><input type="radio" name={id} checked={value === option.value} onChange={() => onChange(option.value)} />{option.label}</label>)}{value !== undefined && value !== null && !disabled && <button className="text-btn" type="button" onClick={() => onChange(null)}>Clear selection</button>}</div></fieldset>;
  const stringValue = value === null || value === undefined ? '' : String(value);
  const hintId = `${id}-hint`;
  const estimated = schema['x-pdf']?.estimatedCharacters;
  return <label className={`field ${schema['x-ui'] === 'textarea' ? 'wide-field' : ''}`} htmlFor={id}>{!hideLabel && <span lang="en">{label}</span>}{schema.enum ? <select {...feedback} id={id} value={stringValue} disabled={disabled} onChange={e => onChange(e.target.value || null)}><option value="">Select an option</option>{schema.enum.filter(v => v !== null).map(v => <option key={String(v)} value={String(v)}>{String(v)}</option>)}</select> : schema['x-ui'] === 'textarea' ? <textarea {...feedback} id={id} aria-label={hideLabel ? label : undefined} aria-describedby={[hintId, error ? `${id}-error` : null].filter(Boolean).join(' ')} rows={7} value={stringValue} maxLength={50000} disabled={disabled} onChange={e => onChange(e.target.value || null)} /> : <input {...feedback} id={id} aria-label={hideLabel ? label : undefined} type={schema.format === 'date' ? 'date' : schema['x-ui'] === 'month' ? 'month' : type === 'number' ? 'number' : 'text'} inputMode={schema['x-ui'] === 'money' ? 'decimal' : undefined} pattern={schema['x-ui'] === 'money' ? schema.pattern : undefined} min={type === 'number' ? '0' : undefined} step={type === 'number' ? 'any' : undefined} maxLength={50000} value={stringValue} disabled={disabled} onChange={e => onChange(e.target.value === '' ? null : type === 'number' ? Number(e.target.value) : e.target.value)} />}
    {error && <small id={`${id}-error`} className="field-error" role="alert">{error}</small>}{(optional || endOptional) && <small className="muted">Leave blank if not applicable.</small>}{schema['x-ui'] === 'money' && <small className="muted">AUD · Use a decimal point, without thousands separators.</small>}{schema['x-ui'] === 'textarea' && <small id={hintId} className="textarea-note"><span>{estimated && stringValue.length > estimated ? 'This answer will continue in a PDF annex.' : 'Long answers continue in a PDF annex.'}</span><span>{stringValue.length.toLocaleString('en-GB')} characters</span></small>}</label>;
}
