import { serverMessage } from './errors';
export const BASE = import.meta.env.BASE_URL.replace(/\/$/, '');
export const API = `${BASE}/api`;
// The sandbox ignores .htaccess (AllowOverride None): address the real PHP file.
export function apiUrl(route: string): string {
  const [path, query] = route.split('?', 2);
  return `${API}/index.php?r=${encodeURIComponent(path).replaceAll('%2F', '/')}${query ? '&' + query : ''}`;
}
export const SESSION_EXPIRED = 'm17:session-expired';
let csrf = '';
// Per document, deliberately not sessionStorage: duplicated tabs must not inherit a lock.
const editSession = Array.from(crypto.getRandomValues(new Uint8Array(24)), n => n.toString(16).padStart(2, '0')).join('');
export class ApiError extends Error {
  constructor(public status: number, message: string, public details: Record<string, unknown> = {}) { super(message); }
}
export function message(error: unknown): string { return error instanceof Error ? error.message : 'Unable to complete the request.'; }
export async function request<T>(path: string, method = 'GET', body?: unknown, options: { keepalive?: boolean; signal?: AbortSignal } = {}): Promise<T> {
  let response: Response;
  try {
    response = await fetch(apiUrl(path), {
      method, credentials: 'same-origin', cache: 'no-store', ...options,
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf, 'X-Edit-Session': editSession },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
  } catch { throw new ApiError(0, 'Unable to connect. Your unsaved changes are still in this tab.'); }
  const data = await response.json().catch(() => null);
  if (!response.ok) {
    if ((response.status === 401 && !path.startsWith('/auth/')) || data?.error === 'CSRF inválido.') {
      // The server rotated the session: resync CSRF and notify the shell, keeping unsaved work mounted.
      await fetch(apiUrl('/session'), { credentials: 'same-origin', cache: 'no-store' }).then(r => r.json())
        .then(d => { if (d?.csrf_token) csrf = d.csrf_token; }).catch(() => {});
      window.dispatchEvent(new Event(SESSION_EXPIRED));
    }
    throw new ApiError(response.status, serverMessage(response.status, data?.error), data?.details || {});
  }
  if (data?.csrf_token) csrf = data.csrf_token;
  return data as T;
}
export async function downloadPdf(id: string, reference: string) {
  const response = await fetch(apiUrl(`/applications/${id}/pdf`), { credentials: 'same-origin', cache: 'no-store' });
  if (!response.ok) {
    const data = await response.json().catch(() => ({}));
    throw new ApiError(response.status, serverMessage(response.status, data.error));
  }
  downloadBlob(await response.blob(), `${reference}.pdf`);
}
export function downloadBlob(blob: Blob, filename: string) {
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a'); a.href = url; a.download = filename;
  a.click(); window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}
