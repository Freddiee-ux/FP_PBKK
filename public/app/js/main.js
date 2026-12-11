// Antrenol browser app: router, shells (customer top bar / tenant + admin sidebar) and boot.
import { api, appPath, url, onUnauthorized } from './api.js';
import { html, raw, icon, logo, avatar, on, $, $$, toast, clean, ROLE, mount } from './ui.js';
import { state, sub, loadUser, loadCart, loadCatalog, logout, role, homeFor, cartCount } from './store.js';

const app = document.getElementById('app');

/* ---------------------------------------------------------------- routes */
const P = (file, name) => async () => (await import(`./pages/${file}.js`))[name];
const CUST = { layout: 'cust' };
const TENANT = { layout: 'side', roles: ['MERCHANT', 'STAFF'] };
const OWNER = { layout: 'side', roles: ['MERCHANT'] };
const ADMIN = { layout: 'side', roles: ['SUPER_ADMIN'] };
const routes = [
  ['/', null, { redirect: () => homeFor(role()) }],
  ['/app', null, { redirect: () => homeFor(role()) }],
  ['/menu', P('public', 'menu'), CUST],
  ['/kios/:slug', P('public', 'kios'), CUST],
  ['/masuk', P('public', 'masuk'), { ...CUST, guest: true }],
  ['/daftar', P('public', 'daftar'), { ...CUST, guest: true }],
  ['/keranjang', P('customer', 'keranjang'), { ...CUST, roles: ['CUSTOMER'] }],
  ['/pesanan', P('customer', 'pesanan'), { ...CUST, roles: ['CUSTOMER'] }],
  ['/pesanan/:code', P('customer', 'pesananDetail'), { ...CUST, roles: ['CUSTOMER'] }],
  ['/dapur', P('kitchen', 'dapur'), TENANT],
  ['/kasir', P('kitchen', 'kasir'), TENANT],
  ['/ambil', P('kitchen', 'ambil'), TENANT],
  ['/stok', P('kitchen', 'stok'), TENANT],
  ['/refund', P('kitchen', 'refund'), TENANT],
  ['/kelola', P('merchant', 'ringkasan'), OWNER],
  ['/kelola/menu', P('merchant', 'menu'), OWNER],
  ['/kelola/staf', P('merchant', 'staf'), OWNER],
  ['/kelola/profil', P('merchant', 'profil'), OWNER],
  ['/kelola/laporan', P('merchant', 'laporan'), OWNER],
  ['/panel', P('admin', 'ringkasan'), ADMIN],
  ['/panel/tenant', P('admin', 'tenant'), ADMIN],
  ['/panel/pengguna', P('admin', 'pengguna'), ADMIN],
  ['/panel/refund', P('admin', 'refund'), ADMIN],
  ['/panel/kategori', P('admin', 'kategori'), ADMIN],
  ['/panel/pengaturan', P('admin', 'pengaturan'), ADMIN],
  ['/panel/audit', P('admin', 'audit'), ADMIN],
  ['/panel/laporan', P('admin', 'laporan'), ADMIN],
].map(([path, load, opts]) => {
  const keys = [];
  const re = new RegExp('^' + path.replace(/:(\w+)/g, (_, k) => { keys.push(k); return '([^/]+)'; }) + '/?$');
  return { path, load, opts, re, keys };
});
const match = (path) => {
  for (const r of routes) {
    const m = path.match(r.re);
    if (m) return { r, params: Object.fromEntries(r.keys.map((k, i) => [k, decodeURIComponent(m[i + 1])])) };
  }
  return null;
};

/* ---------------------------------------------------------------- navigation */
let cleanup = null;
let current = { path: null };
let navToken = 0;
export function nav(to, { replace = false } = {}) {
  const u = new URL(url(to.replace(/^\//, '')));
  const method = replace ? 'replaceState' : 'pushState';
  history[method]({}, '', u);
  render();
}
window.addEventListener('popstate', () => render());

document.addEventListener('click', (e) => {
  if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
  const a = e.target.closest('a[href]');
  if (!a || a.target || a.hasAttribute('download') || a.dataset.reload !== undefined) return;
  const u = new URL(a.href, document.baseURI);
  if (u.origin !== location.origin) return;
  const path = appPath(u.href);
  if (!match(path)) return;
  e.preventDefault();
  if (u.href === location.href) return;
  nav(path + u.search);
});

/* ---------------------------------------------------------------- shells */
let shellKind = null; let shellUser = undefined;
const custLinks = () => [
  ['/menu', 'Menu', 'bowl'],
  ...(role() === 'CUSTOMER' ? [['/pesanan', 'Pesanan', 'receipt']] : []),
];
function custShell() {
  const u = state.user;
  const isCust = role() === 'CUSTOMER';
  return html`<div class="shell shell--cust">
    <header class="top" id="top">
      <div class="top__bar">
        <a class="logo" href="./" data-reload aria-label="Antrenol, ke halaman depan">${logo()}</a>
        <nav class="top__nav" aria-label="Utama">${custLinks().map(([h, t, i]) => html`<a class="top__link" href="${h.slice(1)}" data-nav="${h}">${icon(i)}${t}</a>`)}</nav>
        <span class="top__sp"></span>
        <div class="top__acts">
          ${isCust ? html`<a class="btn btn--icon cartbtn" href="keranjang" data-cart aria-label="Keranjang">${icon('cart')}<span class="badge" data-cart-count hidden>0</span></a>` : ''}
          ${u ? html`<div style="position:relative">
              <button class="who" type="button" data-act="who" aria-expanded="false" aria-haspopup="menu">${avatar(u.name)}<span class="who__name">${clean(u.name) || 'Akun'}</span>${icon('chevR')}</button>
            </div>`
            : html`<a class="btn btn--ghost" href="masuk">Masuk</a><a class="btn btn--primary" href="daftar">Daftar</a>`}
        </div>
      </div>
    </header>
    <main class="view" id="view" tabindex="-1"></main>
    ${isCust ? html`<nav class="tabs-m" aria-label="Navigasi bawah">
      <a href="menu" data-nav="/menu">${icon('bowl')}Menu</a>
      <a href="keranjang" data-nav="/keranjang">${icon('cart')}Keranjang<span class="badge" data-cart-count hidden>0</span></a>
      <a href="pesanan" data-nav="/pesanan">${icon('receipt')}Pesanan</a>
      <a href="#" data-act="who">${icon('user')}Akun</a>
    </nav>` : ''}
  </div>`;
}
const sideLinks = () => {
  const r = role();
  if (r === 'SUPER_ADMIN') {
    return [
      ['Ikhtisar', [['/panel', 'Ringkasan', 'chart'], ['/panel/tenant', 'Tenant', 'store'], ['/panel/pengguna', 'Pengguna', 'users'], ['/panel/refund', 'Refund online', 'undo']]],
      ['Sistem', [['/panel/kategori', 'Kategori menu', 'tag'], ['/panel/pengaturan', 'Pengaturan', 'gear'], ['/panel/audit', 'Audit log', 'shield'], ['/panel/laporan', 'Laporan', 'file']]],
    ];
  }
  const ops = ['Operasional', [['/dapur', 'Papan dapur', 'chef', 'board'], ['/kasir', 'Kasir tunai', 'cash', 'cash'], ['/ambil', 'Serahkan pesanan', 'qr'], ['/stok', 'Stok harian', 'box'], ['/refund', 'Refund tunai', 'undo']]];
  if (r === 'MERCHANT') return [ops, ['Kelola tenant', [['/kelola', 'Ringkasan', 'chart'], ['/kelola/menu', 'Menu', 'bowl'], ['/kelola/staf', 'Staf', 'users'], ['/kelola/profil', 'Profil & jam buka', 'store'], ['/kelola/laporan', 'Laporan', 'file']]]];
  return [ops];
};
function sideShell() {
  const u = state.user; const m = u?.merchant; const r = role();
  return html`<div class="shell shell--side">
    <div class="scrim" data-act="drawer-close"></div>
    <aside class="side" aria-label="Navigasi">
      <div class="side__brand"><a class="logo" href="./" data-reload aria-label="Antrenol, ke halaman depan">${logo()}</a><button class="btn btn--ghost btn--icon btn--sm side-close" type="button" data-act="drawer-close" aria-label="Tutup menu" style="--b-ink:#dbe8e8">${icon('x')}</button></div>
      ${m ? html`<div class="side__tenant">
        <div><b>${clean(m.name)}</b><small>${m.stall_number || ''} · ${ROLE[r]}</small></div>
        <label class="side__open"><span data-open-label>${Number(m.is_open) ? 'Menerima pesanan' : 'Tutup sementara'}</span>
          ${r === 'MERCHANT' ? html`<span class="switch"><input type="checkbox" data-act="open" ${Number(m.is_open) ? 'checked' : ''} aria-label="Buka atau tutup tenant"><span></span></span>` : html`<span class="chip ${Number(m.is_open) ? 'chip--ok' : 'chip--bad'}" style="background:rgba(255,255,255,.12);color:#fff">${Number(m.is_open) ? 'Buka' : 'Tutup'}</span>`}
        </label>
      </div>` : r === 'SUPER_ADMIN' ? html`<div class="side__tenant"><div><b>Panel kantin</b><small>Super Admin</small></div></div>` : ''}
      ${sideLinks().map(([label, links]) => html`<div class="side__label">${label}</div>${links.map(([h, t, i, badge]) => html`<a class="side__link" href="${h.slice(1)}" data-nav="${h}">${icon(i)}${t}${badge ? html`<span class="badge" data-badge="${badge}" hidden>0</span>` : ''}</a>`)}`)}
      <span class="side__sp"></span>
      <a class="side__link" href="menu">${icon('bowl')}Lihat katalog</a>
      <div class="side__me">${avatar(u?.name)}<div><b>${clean(u?.name) || '-'}</b><small>${u?.email || ''}</small></div><button class="btn btn--ghost btn--icon btn--sm" type="button" data-act="logout" aria-label="Keluar" title="Keluar">${icon('logout')}</button></div>
    </aside>
    <div class="side-main">
      <div class="side-top"><button class="btn btn--icon btn--ghost" type="button" data-act="drawer" aria-label="Buka menu" aria-expanded="false">${icon('menu')}</button><a class="logo" href="./" data-reload>${logo()}</a></div>
      <main class="view" id="view" tabindex="-1"></main>
    </div>
  </div>`;
}

let badgeStop = null;
function ensureShell(kind) {
  if (shellKind === kind && shellUser === state.user) return $('#view');
  badgeStop?.(); badgeStop = null;
  mount(app, kind === 'side' ? sideShell() : custShell());
  shellKind = kind; shellUser = state.user;
  if (kind === 'cust') {
    const top = $('#top');
    const onScroll = () => top?.classList.toggle('is-scrolled', scrollY > 4);
    addEventListener('scroll', onScroll, { passive: true }); onScroll();
    paintCart(false);
  } else if (['MERCHANT', 'STAFF'].includes(role())) {
    badgeStop = startBadges();
  }
  return $('#view');
}

function paintCart(bump = true) {
  const n = cartCount();
  $$('[data-cart-count]').forEach((b) => {
    const was = b.textContent;
    b.textContent = n; b.hidden = n === 0;
    if (bump && String(n) !== was && n > 0) { b.classList.remove('is-bump'); void b.offsetWidth; b.classList.add('is-bump'); }
  });
}
sub('cart', () => paintCart(true));

function startBadges() {
  let stop = false; let t;
  const tick = async () => {
    if (stop) return;
    if (!document.hidden) {
      try {
        const [board, cash] = await Promise.all([api.get('kitchen/board'), api.get('cashier/pending')]);
        setBadge('board', (board.PAID || []).length);
        setBadge('cash', (cash || []).length);
      } catch { /* the page shows errors */ }
    }
    t = setTimeout(tick, 15000);
  };
  tick();
  return () => { stop = true; clearTimeout(t); };
}
export function setBadge(name, n) { $$(`[data-badge="${name}"]`).forEach((b) => { b.textContent = n; b.hidden = !n; }); }

// shell-level actions
on(app, 'click', '[data-act]', async (el, e) => {
  const act = el.dataset.act;
  if (act === 'who') { e.preventDefault(); whoMenu(el); }
  if (act === 'logout') doLogout();
  if (act === 'drawer') { $('.shell--side')?.classList.add('is-drawer'); el.setAttribute('aria-expanded', 'true'); $('.side .side__link')?.focus(); }
  if (act === 'drawer-close') closeDrawer();
});
on(app, 'change', '[data-act="open"]', async (el) => {
  const want = el.checked;
  try {
    const res = await api.post('merchant/open', { is_open: want });
    if (state.user?.merchant) state.user.merchant.is_open = res?.is_open ?? (want ? 1 : 0);
    const lab = $('[data-open-label]'); if (lab) lab.textContent = want ? 'Menerima pesanan' : 'Tutup sementara';
    toast(want ? 'Tenant dibuka' : 'Tenant ditutup sementara', { text: want ? 'Pelanggan bisa memesan lagi.' : 'Menu tetap tampil, tetapi tidak bisa dipesan.' });
  } catch (err) { el.checked = !want; toast('Gagal mengubah status', { text: err.message, type: 'bad' }); }
});
const closeDrawer = () => { $('.shell--side')?.classList.remove('is-drawer'); $('[data-act="drawer"]')?.setAttribute('aria-expanded', 'false'); };

function whoMenu(btn) {
  const host = btn.closest('div[style]') || btn.parentElement;
  const open = $('.menu-pop');
  if (open) { open.remove(); btn.setAttribute('aria-expanded', 'false'); return; }
  const u = state.user;
  const pop = document.createElement('div');
  pop.className = 'menu-pop'; pop.setAttribute('role', 'menu');
  pop.innerHTML = String(html`<div class="menu-pop__head"><b>${clean(u?.name)}</b><small>${u?.email} · ${ROLE[u?.role] || ''}</small></div>
    ${role() === 'CUSTOMER' ? html`<a href="pesanan" role="menuitem">${icon('receipt')}Pesanan saya</a><a href="keranjang" role="menuitem">${icon('cart')}Keranjang</a>` : html`<a href="${homeFor(role()).slice(1)}" role="menuitem">${icon('chart')}Buka dasbor</a>`}
    <button type="button" role="menuitem" data-act="logout">${icon('logout')}Keluar</button>`);
  if (btn.closest('.tabs-m')) { Object.assign(pop.style, { position: 'fixed', right: '12px', bottom: '78px', top: 'auto', transformOrigin: 'bottom right' }); document.body.append(pop); on(pop, 'click', '[data-act="logout"]', doLogout); }
  else host.append(pop);
  btn.setAttribute('aria-expanded', 'true');
  setTimeout(() => {
    const off = (ev) => { if (!pop.contains(ev.target) && ev.target !== btn) { pop.remove(); btn.setAttribute('aria-expanded', 'false'); document.removeEventListener('click', off); } };
    document.addEventListener('click', off);
    pop.addEventListener('click', (ev) => { if (ev.target.closest('a')) { pop.remove(); document.removeEventListener('click', off); } });
  });
}
async function doLogout() {
  await logout();
  toast('Kamu sudah keluar', { text: 'Sampai jumpa di jam istirahat berikutnya.' });
  location.href = url('masuk');
}

onUnauthorized(() => {
  if (!state.user) return;
  state.user = null;
  toast('Sesi berakhir', { text: 'Silakan masuk lagi untuk melanjutkan.', type: 'warn' });
  const here = appPath(location.href);
  nav(`/masuk?next=${encodeURIComponent(here)}`, { replace: true });
});

/* ---------------------------------------------------------------- render */
async function render() {
  const token = ++navToken;
  const path = appPath(location.href);
  const query = new URLSearchParams(location.search);
  const hit = match(path);
  closeDrawer(); $('.menu-pop')?.remove();

  if (!hit) return show(token, 'cust', notFound, {}, query, path);
  const { r, params } = hit;
  if (r.opts.redirect) return nav(r.opts.redirect(), { replace: true });
  const rl = role();
  if (r.opts.guest && rl) return nav(homeFor(rl), { replace: true });
  if (r.opts.roles && !rl) return nav(`/masuk?next=${encodeURIComponent(path + location.search)}`, { replace: true });
  if (r.opts.roles && !r.opts.roles.includes(rl)) return show(token, rl === 'CUSTOMER' ? 'cust' : 'side', forbidden, params, query, path);

  let page;
  try { page = await r.load(); } catch (e) { console.error(e); page = () => broken(e); }
  if (token !== navToken) return;
  return show(token, r.opts.layout === 'side' && rl ? 'side' : 'cust', page, params, query, path);
}

async function show(token, kind, page, params, query, path) {
  const swap = async () => {
    cleanup?.(); cleanup = null;
    const view = ensureShell(kind);
    view.innerHTML = '';
    $$('[data-nav]').forEach((a) => {
      const n = a.dataset.nav;
      const on = n === path || (n !== '/' && path.startsWith(n + '/') && !['/kelola', '/panel'].includes(n));
      a.classList.toggle('is-on', on);
      if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    const ctx = {
      root: view, params, query, path, nav,
      title: (t) => { document.title = t ? `${t} · Antrenol` : 'Antrenol'; },
      alive: () => token === navToken,
    };
    try { cleanup = (await page(ctx)) || null; } catch (e) { console.error(e); mount(view, broken(e)); }
  };
  const same = current.path === path;
  current = { path };
  if (!same) scrollTo({ top: 0, behavior: 'instant' });
  if (document.startViewTransition && !matchMedia('(prefers-reduced-motion: reduce)').matches && shellKind === kind && !same) {
    await document.startViewTransition(swap).updateCallbackDone.catch(() => {});
  } else await swap();
  if (!same) requestAnimationFrame(() => $('#view')?.focus({ preventScroll: true }));
}

function notFound({ root, title }) {
  title('Halaman tidak ada');
  mount(root, html`<div class="page"><div class="err-page enter"><div class="stack-sm" style="justify-items:center"><b>404</b><h1>Halaman ini tidak ada</h1><p class="muted">Alamatnya mungkin salah ketik, atau halaman sudah dipindah.</p><p style="margin-top:12px"><a class="btn btn--primary" href="${homeFor(role()).slice(1)}">Kembali ke awal</a></p></div></div></div>`);
}
function forbidden({ root, title }) {
  title('Tidak ada akses');
  mount(root, html`<div class="page"><div class="err-page enter"><div class="stack-sm" style="justify-items:center"><b>403</b><h1>Halaman ini untuk peran lain</h1><p class="muted">Kamu masuk sebagai ${ROLE[role()] || '-'}.</p><p style="margin-top:12px"><a class="btn btn--primary" href="${homeFor(role()).slice(1)}">Buka halamanmu</a></p></div></div></div>`);
}
function broken(e) {
  return html`<div class="page"><div class="err-page"><div class="stack-sm" style="justify-items:center"><b>:(</b><h1>Halaman gagal dimuat</h1><p class="muted">${e?.message || e}</p><p style="margin-top:12px"><button class="btn btn--primary" type="button" onclick="location.reload()">Muat ulang</button></p></div></div></div>`;
}

/* ---------------------------------------------------------------- boot */
(async function boot() {
  await loadUser();
  sub('user', () => { shellUser = undefined; });
  if (role() === 'CUSTOMER') { loadCatalog().catch(() => {}); loadCart(); }
  render();
})();
export { raw };
