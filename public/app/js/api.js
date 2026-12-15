// API client for the CodeIgniter JSON API.
// - Accept: application/json on every call, so the server never answers with the HTML shell.
// - CSRF: Security::$regenerate is on, so the token changes after each state-changing call.
//   The server sends the current one in X-CSRF-TOKEN (CsrfHeaderFilter); state-changing calls
//   run one at a time so each uses the token the previous one returned.
// - An expired session makes AuthFilter redirect to /login; fetch follows it, which we report as 401.

const meta = (n) => document.querySelector(`meta[name="${n}"]`)?.content || '';
let csrfToken = meta('csrf-token');
const csrfHeader = meta('csrf-header') && !meta('csrf-header').startsWith('{{') ? meta('csrf-header') : 'X-CSRF-TOKEN';
if (csrfToken.startsWith('{{')) csrfToken = '';

export const BASE = document.baseURI;
const rawApiBase = meta('api-base');
export const API_BASE = rawApiBase && !rawApiBase.startsWith('{{')
  ? new URL(rawApiBase.replace(/\/?$/, '/'), BASE).toString()
  : BASE;
export const url = (path) => new URL(String(path).replace(/^\//, ''), BASE).toString();
export const apiUrl = (path) => new URL(String(path).replace(/^\//, ''), API_BASE).toString();
export const appPath = (full) => {
  const base = new URL(BASE).pathname;
  const p = new URL(full, BASE).pathname;
  return '/' + (p.startsWith(base) ? p.slice(base.length) : p.replace(/^\//, ''));
};

export class ApiError extends Error {
  constructor(status, message, errors = null, data = null) {
    super(message || 'Terjadi kesalahan');
    this.status = status;
    this.errors = errors;
    this.data = data;
  }
}

const listeners = new Set();
export const onUnauthorized = (fn) => listeners.add(fn);

let queue = Promise.resolve();

async function send(path, { method = 'GET', body, form, query, signal } = {}) {
  let target = apiUrl(path);
  if (query) {
    const u = new URL(target);
    Object.entries(query).forEach(([k, v]) => { if (v !== undefined && v !== null && v !== '') u.searchParams.set(k, v); });
    target = u.toString();
  }
  const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
  const mutating = method !== 'GET';
  if (mutating && csrfToken) headers[csrfHeader] = csrfToken;
  let payload;
  if (form) payload = form;
  else if (body !== undefined) { headers['Content-Type'] = 'application/json'; payload = JSON.stringify(body); }

  let res;
  try {
    res = await fetch(target, { method, headers, body: payload, credentials: 'include', signal });
  } catch (e) {
    if (e.name === 'AbortError') throw e;
    throw new ApiError(0, 'Tidak bisa terhubung ke server. Periksa koneksi lalu coba lagi.');
  }
  const fresh = res.headers.get('X-CSRF-TOKEN');
  if (fresh && (mutating || !csrfToken)) csrfToken = fresh;

  if (res.redirected && /\/login\/?$/.test(new URL(res.url).pathname)) {
    let flash = null;
    try { flash = (await res.json()).error; } catch { /* ignore */ }
    const err = new ApiError(401, flash || 'Sesi berakhir. Silakan masuk lagi.');
    listeners.forEach((fn) => fn(err));
    throw err;
  }

  const type = res.headers.get('Content-Type') || '';
  let data = null;
  if (type.includes('application/json')) {
    try { data = await res.json(); } catch { data = null; }
  } else if (!res.ok) {
    data = { message: res.status === 403 ? 'Akses ditolak. Muat ulang halaman lalu coba lagi.' : `Server menjawab ${res.status}` };
  } else {
    data = await res.text();
  }
  if (!res.ok) {
    const msg = (data && (data.message || data.messages?.error)) || `Server menjawab ${res.status}`;
    throw new ApiError(res.status, msg, data?.errors || null, data);
  }
  return data;
}

export function api(path, opts = {}) {
  const method = (opts.method || 'GET').toUpperCase();
  if (method === 'GET') return send(path, { ...opts, method });
  // A 403 that is not JSON is CodeIgniter's CSRF refusal (a stale token, e.g. after another tab
  // posted): fetch the current token from a public GET and try once more.
  const run = async () => {
    if (!csrfToken) await send('login', { method: 'GET' });
    return send(path, { ...opts, method }).catch(async (e) => {
      if (!(e instanceof ApiError) || e.status !== 403 || e.data?.errors || opts.form) throw e;
      if (e.data && e.data.message && e.data.message !== 'Akses ditolak. Muat ulang halaman lalu coba lagi.') throw e;
      csrfToken = '';
      await send('login', { method: 'GET' });
      return send(path, { ...opts, method });
    });
  };
  const p = queue.then(run, run);
  queue = p.catch(() => {});
  return p;
}
api.get = (path, query, opts = {}) => api(path, { ...opts, query });
api.post = (path, body) => api(path, { method: 'POST', body: body ?? {} });
api.put = (path, body) => api(path, { method: 'PUT', body: body ?? {} });
api.patch = (path, body) => api(path, { method: 'PATCH', body: body ?? {} });
api.del = (path) => api(path, { method: 'DELETE' });
api.form = (path, form, method = 'POST') => api(path, { method, form });

// Download a report (CSV/PDF) through fetch so the session cookie and errors are handled.
export async function download(path, query, fallbackName) {
  const u = new URL(apiUrl(path));
  Object.entries(query || {}).forEach(([k, v]) => { if (v) u.searchParams.set(k, v); });
  const res = await fetch(u, { credentials: 'include', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
  if (res.redirected && /\/login\/?$/.test(new URL(res.url).pathname)) throw new ApiError(401, 'Sesi berakhir. Silakan masuk lagi.');
  if (!res.ok) {
    let msg = `Server menjawab ${res.status}`;
    try { msg = (await res.json()).message || msg; } catch { /* ignore */ }
    throw new ApiError(res.status, msg);
  }
  const blob = await res.blob();
  const cd = res.headers.get('Content-Disposition') || '';
  const name = (cd.match(/filename="?([^";]+)"?/) || [])[1] || fallbackName;
  const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: name });
  document.body.append(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(a.href), 4000);
}
