// Small UI kit: safe templating, icons, formatting, toasts, modals and the motion helpers.
import { apiUrl, url } from './api.js';

/* ---------------------------------------------------------------- templating */
export class Raw { constructor(s) { this.s = String(s); } toString() { return this.s; } }
export const raw = (s) => new Raw(s);
export const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const part = (v) => (v instanceof Raw ? v.s : Array.isArray(v) ? v.map(part).join('') : v === false || v === null || v === undefined ? '' : esc(v));
export function html(strings, ...vals) {
  let out = '';
  strings.forEach((s, i) => { out += s + (i < vals.length ? part(vals[i]) : ''); });
  return new Raw(out);
}
export const $ = (sel, root = document) => root.querySelector(sel);
export const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
export function mount(el, view) { el.innerHTML = String(view); return el; }
export function on(root, type, sel, fn) {
  const h = (e) => { const t = e.target.closest(sel); if (t && root.contains(t)) fn(t, e); };
  root.addEventListener(type, h);
  return () => root.removeEventListener(type, h);
}
export const stagger = (i) => raw(`style="--i:${i}"`);

/* ---------------------------------------------------------------- icons (stroke, 24 grid) */
const P = {
  home: '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/><path d="M10 20v-6h4v6"/>',
  menu: '<path d="M4 7h16M4 12h16M4 17h10"/>',
  bowl: '<path d="M3 12h18a9 9 0 0 1-18 0Z"/><path d="M7 8c0-1.5 1-2 1-3.5M12 8c0-1.5 1-2 1-3.5M17 8c0-1.5 1-2 1-3.5"/>',
  cart: '<path d="M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 8H6.2"/><circle cx="9.5" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/>',
  receipt: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2Z"/><path d="M9 8h6M9 12h6M9 16h3"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
  users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c1-3.5 3.5-5.5 6.5-5.5s5.5 2 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5c1.8.7 3 2.6 3.5 5.5"/>',
  logout: '<path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4"/><path d="M10 16l-4-4 4-4M6 12h10"/>',
  search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  minus: '<path d="M5 12h14"/>',
  x: '<path d="M6 6l12 12M18 6 6 18"/>',
  check: '<path d="m5 12.5 4.5 4.5L19 7"/>',
  clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
  flame: '<path d="M12 3c1 3.5 5 5.5 5 10a5 5 0 0 1-10 0c0-2.5 1.5-4 2.5-5 .3 1.6 1 2.6 2 3 0-3 0-5.5.5-8Z"/>',
  bell: '<path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15Z"/><path d="M10 21h4"/>',
  chef: '<path d="M7 14a4 4 0 1 1 1.5-7.7A4 4 0 0 1 15.5 6 4 4 0 1 1 17 14"/><path d="M7 14v6h10v-6M7 17h10"/>',
  cash: '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/>',
  card: '<rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path d="M2.5 10h19M6 15h4"/>',
  qr: '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M14 14h3v3M21 14v7h-4M14 18v3"/>',
  box: '<path d="M3.5 7.5 12 3l8.5 4.5v9L12 21l-8.5-4.5Z"/><path d="M3.5 7.5 12 12l8.5-4.5M12 12v9"/>',
  undo: '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>',
  chart: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
  store: '<path d="M4 9.5 5.5 4h13L20 9.5"/><path d="M4 9.5a2.7 2.7 0 0 0 5.3 0 2.7 2.7 0 0 0 5.4 0 2.7 2.7 0 0 0 5.3 0"/><path d="M5 11.5V20h14v-8.5M10 20v-5h4v5"/>',
  tag: '<path d="M3 12V4h8l10 10-8 8Z"/><circle cx="7.5" cy="8.5" r="1.3"/>',
  gear: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.6 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.6-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/>',
  shield: '<path d="M12 3 4.5 6v6c0 4.5 3.2 7.8 7.5 9 4.3-1.2 7.5-4.5 7.5-9V6Z"/><path d="m9 12 2 2 4-4"/>',
  list: '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
  file: '<path d="M14 3H6.5A1.5 1.5 0 0 0 5 4.5v15A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V8Z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
  download: '<path d="M12 4v11M7 10l5 5 5-5M4 20h16"/>',
  edit: '<path d="M4 20h4L19 9l-4-4L4 16Z"/><path d="m13.5 6.5 4 4"/>',
  trash: '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
  archive: '<rect x="3" y="4" width="18" height="5" rx="1.5"/><path d="M5 9v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9M10 13h4"/>',
  arrowR: '<path d="M5 12h14M13 6l6 6-6 6"/>',
  arrowL: '<path d="M19 12H5M11 6l-6 6 6 6"/>',
  chevR: '<path d="m9 6 6 6-6 6"/>',
  refresh: '<path d="M20 11a8 8 0 0 0-14.6-4.5L4 8M4 4v4h4M4 13a8 8 0 0 0 14.6 4.5L20 16M20 20v-4h-4"/>',
  alert: '<path d="M12 3 2 20h20Z"/><path d="M12 9v5M12 17.2v.1"/>',
  info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.1"/>',
  note: '<path d="M5 4h14v11l-5 5H5Z"/><path d="M14 20v-5h5"/>',
  image: '<rect x="3" y="4" width="18" height="16" rx="2.5"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
  power: '<path d="M12 3v8"/><path d="M6.3 7a8 8 0 1 0 11.4 0"/>',
  pin: '<path d="M12 21s7-6 7-11.5A7 7 0 0 0 5 9.5C5 15 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.5"/>',
  eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
  sparkle: '<path d="M12 3c.5 4 2 5.5 6 6-4 .5-5.5 2-6 6-.5-4-2-5.5-6-6 4-.5 5.5-2 6-6Z"/><path d="M19 15c.2 1.5.8 2.1 2.3 2.3-1.5.2-2.1.8-2.3 2.3-.2-1.5-.8-2.1-2.3-2.3 1.5-.2 2.1-.8 2.3-2.3Z"/>',
};
export const icon = (name, cls = '') => raw(`<svg class="i ${cls}" viewBox="0 0 24 24" aria-hidden="true">${P[name] || ''}</svg>`);
export const logo = (text = 'Antrenol') => html`<span class="logo__mark" aria-hidden="true"><i></i><i></i><i></i><i></i></span>${text}`;

/* ---------------------------------------------------------------- formatting */
const rp = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
export const money = (v) => 'Rp' + rp.format(Math.round(Number(v || 0)));
export const int = (v) => rp.format(Number(v || 0));
const parseWib = (s) => {
  if (!s) return null;
  if (s instanceof Date) return s;
  const m = String(s).match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/);
  if (!m) return new Date(s);
  // the API speaks Asia/Jakarta (UTC+7) wall-clock times
  return new Date(Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4] - 7, +m[5], +(m[6] || 0)));
};
export const toDate = parseWib;
const fmtTime = new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' });
const fmtDate = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', timeZone: 'Asia/Jakarta' });
const fmtFull = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' });
export const time = (s) => { const d = parseWib(s); return d ? fmtTime.format(d).replace('.', ':') : '-'; };
export const date = (s) => { const d = parseWib(s); return d ? fmtDate.format(d) : '-'; };
export const dateTime = (s) => { const d = parseWib(s); return d ? fmtFull.format(d).replace(/(\d{2})\.(\d{2})$/, '$1:$2') : '-'; };
export const todayWib = () => new Date(Date.now() + 7 * 3600e3).toISOString().slice(0, 10);
export function ago(s) {
  const d = parseWib(s); if (!d) return '-';
  const sec = Math.max(0, Math.round((Date.now() - d.getTime()) / 1000));
  if (sec < 45) return 'baru saja';
  if (sec < 3600) return `${Math.round(sec / 60)} menit lalu`;
  if (sec < 86400) return `${Math.round(sec / 3600)} jam lalu`;
  return date(s);
}
export const mmss = (sec) => { sec = Math.max(0, Math.floor(sec)); const m = Math.floor(sec / 60); return `${m}:${String(sec % 60).padStart(2, '0')}`; };
export const initials = (name) => String(name || '?').replace(/\(.*?\)/g, '').trim().split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase() || '?';
export const hue = (s) => { let h = 0; for (const c of String(s || '')) h = (h * 31 + c.charCodeAt(0)) % 360; return [168, 190, 200, 150, 30, 15, 210, 120][h % 8]; };
export const avatar = (name, cls = '') => html`<span class="avatar ${cls}" style="--hue:${hue(name)}" aria-hidden="true">${initials(name)}</span>`;
export const clean = (name) => String(name || '').replace(/\s*\(contoh\)\s*/gi, '').trim();

/* ---------------------------------------------------------------- statuses */
export const STATUS = {
  PENDING_PAYMENT: ['Menunggu bayar', 'warn'],
  PENDING_CASH_CONFIRMATION: ['Bayar di kasir', 'warn'],
  PAID: ['Dibayar', 'info'],
  PROCESSING: ['Dimasak', 'hot'],
  READY: ['Siap diambil', 'ok'],
  COMPLETED: ['Selesai', 'teal'],
  CANCELLED: ['Dibatalkan', 'bad'],
  EXPIRED: ['Kedaluwarsa', 'bad'],
  REJECTED: ['Ditolak dapur', 'bad'],
  NOT_COLLECTED: ['Tidak diambil', 'bad'],
  PENDING: ['Menunggu', 'warn'],
  REFUNDED: ['Dikembalikan', 'ok'],
  FAILED: ['Gagal', 'bad'],
  REFUND_PENDING: ['Refund menunggu', 'warn'],
  REFUND_FAILED: ['Refund gagal', 'bad'],
  ACTIVE: ['Aktif', 'ok'],
  ARCHIVED: ['Diarsipkan', 'bad'],
  USED: ['Terpakai', 'teal'],
};
export const statusLabel = (s) => (STATUS[s] || [s])[0];
export const chip = (s, live = false) => { const [l, t] = STATUS[s] || [s, '']; return html`<span class="chip chip--${t} ${live ? 'chip--live' : ''}">${l}</span>`; };
export const ROLE = { CUSTOMER: 'Pelanggan', MERCHANT: 'Pemilik tenant', STAFF: 'Staf tenant', SUPER_ADMIN: 'Super Admin' };

/* ---------------------------------------------------------------- food photographs
   Menus without an uploaded photo get a stand-in of the same dish from the landing page's set. */
const PHOTOS = [
  [/bakso|baso/i, 'f141518916'], [/mie|mi |bakmi|noodle/i, 'f142508353'], [/nasi goreng|goreng/i, 'f98641632'],
  [/nasi|campur|rames|ayam/i, 'f155853463'], [/teh|tea/i, 'f98884869'], [/jeruk|es |jus|minum|kopi|susu/i, 'f1752757'],
];
export function dishPhoto(menu, size = 500) {
  if (menu?.photo) return apiUrl(menu.photo);
  const name = `${menu?.name || menu?.menu_name || ''} ${menu?.category_name || ''}`;
  const hit = PHOTOS.find(([re]) => re.test(name));
  if (!hit) return null;
  return url(size <= 128 ? `assets/img/thumb-${hit[1]}.jpg` : `assets/img/photo-${hit[1]}-${size >= 960 && ['f141518916', 'f98641632', 'f155853463', 'f1752757'].includes(hit[1]) ? 960 : 500}.jpg`);
}
export const dishImg = (menu, size = 500, alt = '') => {
  const src = dishPhoto(menu, size);
  return src ? html`<img src="${src}" alt="${alt}" loading="lazy" decoding="async">` : html`<span class="ph" aria-hidden="true">${initials(clean(menu?.name || menu?.menu_name))}</span>`;
};

/* ---------------------------------------------------------------- toasts */
export function toast(title, { text = '', type = 'ok', ms = 4200 } = {}) {
  const box = document.getElementById('toasts');
  const ico = { ok: 'check', bad: 'alert', warn: 'bell', info: 'info' }[type] || 'info';
  const el = document.createElement('div');
  el.className = `toast toast--${type}`;
  el.setAttribute('role', type === 'bad' ? 'alert' : 'status');
  el.innerHTML = String(html`<span class="toast__ico">${icon(ico)}</span><b>${title}</b><button type="button" aria-label="Tutup">${icon('x')}</button>${text ? html`<p>${text}</p>` : ''}<span class="toast__bar" style="animation-duration:${ms}ms"></span>`);
  const close = () => { el.classList.add('is-out'); setTimeout(() => el.remove(), 300); };
  el.querySelector('button').onclick = close;
  let t = setTimeout(close, ms);
  el.onmouseenter = () => { clearTimeout(t); el.querySelector('.toast__bar').style.animationPlayState = 'paused'; };
  el.onmouseleave = () => { t = setTimeout(close, 1600); };
  box.append(el);
  while (box.children.length > 4) box.firstElementChild.remove();
}
export const toastError = (e, title = 'Gagal') => toast(title, { text: e?.message || String(e), type: 'bad', ms: 6000 });

/* ---------------------------------------------------------------- modal, confirm, prompt, drawer */
export function modal({ title, body, foot = '', wide = false, onOpen } = {}) {
  const layer = document.getElementById('layer');
  const wrap = document.createElement('div');
  wrap.className = 'modal-wrap';
  wrap.innerHTML = String(html`<div class="modal ${wide ? 'modal--wide' : ''}" role="dialog" aria-modal="true" aria-labelledby="m-title">
    <div class="modal__head"><h2 id="m-title">${title}</h2><button class="btn btn--ghost btn--icon btn--sm" type="button" data-close aria-label="Tutup">${icon('x')}</button></div>
    <div class="modal__body">${body}</div>
    ${foot ? html`<div class="modal__foot">${foot}</div>` : ''}
  </div>`);
  const prev = document.activeElement;
  let done;
  const result = new Promise((r) => { done = r; });
  const close = (val) => {
    if (wrap.classList.contains('is-closing')) return;
    wrap.classList.add('is-closing');
    document.removeEventListener('keydown', onKey);
    setTimeout(() => { wrap.remove(); prev?.focus?.(); }, 180);
    done(val);
  };
  const onKey = (e) => {
    if (e.key === 'Escape') close(null);
    if (e.key === 'Tab') {
      const f = $$('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])', wrap).filter((x) => !x.disabled && x.offsetParent);
      if (!f.length) return;
      if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f.at(-1).focus(); }
      else if (!e.shiftKey && document.activeElement === f.at(-1)) { e.preventDefault(); f[0].focus(); }
    }
  };
  wrap.addEventListener('mousedown', (e) => { if (e.target === wrap) close(null); });
  on(wrap, 'click', '[data-close]', () => close(null));
  document.addEventListener('keydown', onKey);
  layer.append(wrap);
  const m = wrap.querySelector('.modal');
  requestAnimationFrame(() => (m.querySelector('[autofocus], input, select, textarea') || m.querySelector('.modal__foot .btn--primary, .modal__foot .btn') || m).focus?.());
  onOpen?.(m, close);
  return { el: m, close, result };
}
export function confirmBox({ title, text, ok = 'Lanjutkan', danger = false }) {
  const m = modal({
    title,
    body: html`<p>${text}</p>`,
    foot: html`<button class="btn btn--ghost" type="button" data-close>Batal</button><button class="btn ${danger ? 'btn--danger' : 'btn--primary'}" type="button" data-ok>${ok}</button>`,
  });
  m.el.querySelector('[data-ok]').onclick = () => m.close(true);
  return m.result.then((v) => v === true);
}
export function promptBox({ title, text = '', label, placeholder = '', ok = 'Kirim', danger = false, required = true, max = 255, presets = [] }) {
  const m = modal({
    title,
    body: html`${text ? html`<p>${text}</p>` : ''}
      ${presets.length ? html`<div class="chips">${presets.map((p) => html`<button class="fchip" type="button" data-preset="${p}">${p}</button>`)}</div>` : ''}
      <div class="field"><label for="pb-in">${label}</label><textarea id="pb-in" class="textarea" maxlength="${max}" placeholder="${placeholder}" autofocus></textarea><span class="field__error" hidden></span></div>`,
    foot: html`<button class="btn btn--ghost" type="button" data-close>Batal</button><button class="btn ${danger ? 'btn--danger' : 'btn--primary'}" type="button" data-ok>${ok}</button>`,
  });
  const ta = m.el.querySelector('textarea');
  on(m.el, 'click', '[data-preset]', (b) => { ta.value = b.dataset.preset; ta.focus(); });
  m.el.querySelector('[data-ok]').onclick = () => {
    const v = ta.value.trim();
    if (required && !v) { const er = m.el.querySelector('.field__error'); er.hidden = false; er.textContent = 'Wajib diisi'; ta.closest('.field').classList.add('has-error'); ta.focus(); return; }
    m.close(v);
  };
  return m.result;
}
export function drawer({ title, body }) {
  const layer = document.getElementById('layer');
  const wrap = document.createElement('div');
  wrap.className = 'drawer-wrap';
  wrap.innerHTML = String(html`<aside class="drawer" role="dialog" aria-modal="true" aria-label="${title}"><div class="drawer__head"><h2>${title}</h2><button class="btn btn--ghost btn--icon btn--sm" data-close type="button" aria-label="Tutup">${icon('x')}</button></div><div class="drawer__body">${body}</div></aside>`);
  const close = () => { wrap.classList.add('is-closing'); document.removeEventListener('keydown', key); setTimeout(() => wrap.remove(), 220); };
  const key = (e) => { if (e.key === 'Escape') close(); };
  wrap.addEventListener('mousedown', (e) => { if (e.target === wrap) close(); });
  on(wrap, 'click', '[data-close]', close);
  document.addEventListener('keydown', key);
  layer.append(wrap);
  wrap.querySelector('[data-close]').focus();
  return { el: wrap.querySelector('.drawer__body'), close };
}

/* ---------------------------------------------------------------- forms */
export function formData(form) {
  const o = {};
  new FormData(form).forEach((v, k) => { if (!(v instanceof File)) o[k] = typeof v === 'string' ? v.trim() : v; });
  return o;
}
export function fieldErrors(form, errors) {
  $$('.field', form).forEach((f) => { f.classList.remove('has-error'); f.querySelector('.field__error')?.remove(); });
  if (!errors) return;
  let first = null;
  Object.entries(errors).forEach(([k, msg]) => {
    const input = form.querySelector(`[name="${k}"]`);
    const f = input?.closest('.field');
    if (!f) return;
    f.classList.add('has-error');
    f.insertAdjacentHTML('beforeend', String(html`<span class="field__error">${msg}</span>`));
    first ||= input;
  });
  first?.focus();
}
export async function busy(btn, fn) {
  if (!btn) return fn();
  btn.classList.add('is-busy'); btn.setAttribute('aria-busy', 'true');
  try { return await fn(); } finally { btn.classList.remove('is-busy'); btn.removeAttribute('aria-busy'); }
}
export const shake = (el) => { el.classList.remove('shake'); void el.offsetWidth; el.classList.add('shake'); };

/* ---------------------------------------------------------------- motion helpers */
export const reduced = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
export function countUp(el, to, { format = int, ms = 900 } = {}) {
  if (reduced()) { el.textContent = format(to); return; }
  const from = 0; const t0 = performance.now();
  const tick = (t) => {
    const k = Math.min(1, (t - t0) / ms); const e = 1 - Math.pow(1 - k, 4);
    el.textContent = format(from + (to - from) * e);
    if (k < 1) requestAnimationFrame(tick);
  };
  requestAnimationFrame(tick);
}
export function countAll(root) { $$('[data-count]', root).forEach((el) => countUp(el, Number(el.dataset.count), { format: el.dataset.money !== undefined ? money : int })); }
export function growBars(root) { requestAnimationFrame(() => requestAnimationFrame(() => $$('[data-w]', root).forEach((el) => { el.style.width = el.dataset.w; }))); }

// Fly a picture from a card to the cart button.
export function flyTo(fromEl, toEl) {
  if (!fromEl || !toEl || reduced()) return Promise.resolve();
  const a = fromEl.getBoundingClientRect(); const b = toEl.getBoundingClientRect();
  if (!b.width) return Promise.resolve();
  const img = document.createElement('img');
  img.className = 'flyer'; img.src = fromEl.currentSrc || fromEl.src || '';
  if (!img.src) return Promise.resolve();
  img.alt = '';
  const s = 56;
  Object.assign(img.style, { left: `${a.left + a.width / 2 - s / 2}px`, top: `${a.top + a.height / 2 - s / 2}px` });
  document.body.append(img);
  const dx = b.left + b.width / 2 - (a.left + a.width / 2); const dy = b.top + b.height / 2 - (a.top + a.height / 2);
  const anim = img.animate([
    { transform: 'translate(0,0) scale(1.4)', opacity: 0 },
    { transform: 'translate(0,-10px) scale(1.2)', opacity: 1, offset: 0.15 },
    { transform: `translate(${dx * 0.5}px, ${dy * 0.5 - 90}px) scale(.8)`, opacity: 1, offset: 0.6 },
    { transform: `translate(${dx}px, ${dy}px) scale(.25)`, opacity: 0.2 },
  ], { duration: 780, easing: 'cubic-bezier(.45,.05,.3,1)' });
  return anim.finished.then(() => img.remove()).catch(() => img.remove());
}

// FLIP: animate elements (keyed by data-key) from their old to new positions after a re-render.
export function flipSnapshot(root) {
  const m = new Map();
  $$('[data-key]', root).forEach((el) => m.set(el.dataset.key, el.getBoundingClientRect()));
  return m;
}
export function flipPlay(root, before) {
  if (reduced()) return;
  $$('[data-key]', root).forEach((el) => {
    const a = before.get(el.dataset.key);
    const b = el.getBoundingClientRect();
    if (!a) { el.classList.add('is-new'); return; }
    const dx = a.left - b.left; const dy = a.top - b.top;
    if (Math.abs(dx) < 1 && Math.abs(dy) < 1) return;
    el.animate([{ transform: `translate(${dx}px, ${dy}px)` }, { transform: 'none' }], { duration: 520, easing: 'cubic-bezier(.22,1,.36,1)' });
  });
}

export function confetti(n = 70) {
  if (reduced()) return;
  const box = document.createElement('div');
  box.className = 'confetti';
  const colors = ['#06525c', '#17794a', '#9fd2cf', '#f7c873', '#e8805a', '#cfe6f2'];
  document.body.append(box);
  for (let i = 0; i < n; i++) {
    const p = document.createElement('i');
    p.style.background = colors[i % colors.length];
    p.style.left = `${50 + (Math.random() - 0.5) * 20}%`; p.style.top = '38%';
    box.append(p);
    const x = (Math.random() - 0.5) * innerWidth * 0.9; const y = -Math.random() * innerHeight * 0.45 - 60;
    p.animate([
      { transform: 'translate(0,0) rotate(0)', opacity: 1 },
      { transform: `translate(${x * 0.6}px, ${y}px) rotate(${Math.random() * 360}deg)`, opacity: 1, offset: 0.4 },
      { transform: `translate(${x}px, ${innerHeight * 0.7}px) rotate(${Math.random() * 900}deg)`, opacity: 0 },
    ], { duration: 1800 + Math.random() * 1200, easing: 'cubic-bezier(.2,.6,.4,1)', fill: 'forwards' });
  }
  setTimeout(() => box.remove(), 3400);
}

/* ---------------------------------------------------------------- shared bits */
export const empty = (ico, title, text = '', action = '') => html`<div class="empty enter"><span class="empty__art">${icon(ico)}</span><h3>${title}</h3>${text ? html`<p>${text}</p>` : ''}${action}</div>`;
export const skeleton = (rows = 4, h = 72) => html`<div class="stack-sm">${Array.from({ length: rows }, () => html`<div class="sk" style="height:${h}px"></div>`)}</div>`;
export const phead = ({ title, text = '', acts = '', crumb = '' }) => html`<header class="phead enter"><div class="phead__t">${crumb}<h1>${title}</h1>${text ? html`<p>${text}</p>` : ''}</div>${acts ? html`<div class="phead__acts">${acts}</div>` : ''}</header>`;
export const errorBox = (e, retry = true) => html`<div class="notice notice--bad enter">${icon('alert')}<div><b>${e?.status === 404 ? 'Tidak ditemukan' : 'Gagal memuat'}</b><p>${e?.message || e}</p>${retry ? html`<p style="margin-top:8px"><button class="link" data-act="retry" type="button">Coba lagi</button></p>` : ''}</div></div>`;

// Poll while the tab is visible; returns a stop function.
export function poll(fn, ms) {
  let t = null; let stopped = false;
  const loop = async () => { if (stopped) return; if (!document.hidden) { try { await fn(); } catch { /* shown by fn */ } } t = setTimeout(loop, ms); };
  t = setTimeout(loop, ms);
  const vis = () => { if (!document.hidden && !stopped) { clearTimeout(t); loop(); } };
  document.addEventListener('visibilitychange', vis);
  return () => { stopped = true; clearTimeout(t); document.removeEventListener('visibilitychange', vis); };
}
