export type Json = null | string | number | boolean | Json[] | { [key: string]: Json };
export type Answers = Record<string, Json>;
export type Actor = { type: 'OFFICER' | 'APPLICANT'; id: string; application_id?: string; user_id?: string; role?: 'ADMIN' | 'PROVIDER' | 'OFFERER'; name?: string; email?: string };
export type Status = 'IN_PROGRESS' | 'READY_TO_SIGN' | 'COMPLETED';
export interface Application {
  id: string; reference_code: string; applicant_name: string; applicant_email: string;
  status: Status; completion_pct: number; version: number; updated_at: string;
  ownership: { user_id: number | null; version: number };
  form_data: Answers;
  completion: { percentage: number; missing_questions: string[] };
  lock: { actor: 'OFFICER' | 'APPLICANT' | null; expires_at: string | null; ttl_seconds: number };
  signature: { name: string; signed_at: string; accepted: boolean } | null;
  pdf_available: boolean;
}
export type ApplicationSummary = Pick<Application, 'id' | 'reference_code' | 'applicant_name' | 'applicant_email' | 'status' | 'completion_pct' | 'version' | 'updated_at'>;
export interface Condition { path?: string; equals?: Json; scope?: string; all?: Condition[]; any?: Condition[] }
export type Help = string | { items: Help[] };
export interface SchemaNode {
  title?: string; type: string | string[]; properties?: Record<string, SchemaNode>;
  items?: SchemaNode; enum?: Json[]; format?: string; pattern?: string;
  'x-ui'?: string; 'x-section'?: number; 'x-number'?: number; 'x-help'?: Help[];
  'x-activeWhen'?: Condition; 'x-optionalWhen'?: Condition;
  'x-pdf'?: { estimatedCharacters?: number; visibleRows?: number };
}
export interface FormSchema extends SchemaNode {
  properties: Record<string, SchemaNode>;
  'x-sections': { id: number; title: string }[];
  'x-instructions': string[];
}
export type AuditEntry = { id: number; actor_type: string; actor_id: string; action: string; created_at: string; diff: Record<string, Json> };
export type OwnershipEntry = { id: number; actor_user_id: number | null; owner_user_id: number; created_at: string };
