// Public pages: the menu catalog, a tenant's page, sign in and sign up.
import { api, ApiError, apiUrl, url } from '../api.js';
import {
  html, raw, icon, mount, on, $, $$, money, int, toast, toastError, confirmBox, dishImg, dishPhoto, clean, initials,
  empty, skeleton, errorBox, flyTo, stagger, busy, fieldErrors, formData, shake, chip, time,
} from '../ui.js';
import { state, sub, role, loadCatalog, loadCart, loadUser, cartAdd, cartUpdate, cartRemove, cartClear, qtyOf, cartCount, cartTotal, tenantById, homeFor } from '../store.js';

const DAYS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const hhmm = (t) => String(t || '').slice(0, 5);

/* ---------------------------------------------------------------- shared dish card */
function dishFoot(m, tenantOpen) {
  const q = qtyOf(m.id);
  if (m.is_sold_out) return html`<span class="chip chip--bad chip--plain">Habis hari ini</span>`;
  if (!tenantOpen) return html`<span class="chip chip--plain">Tenant tutup</span>`;
  if (q > 0) {
    return html`<div class="qty" role="group" aria-label="Jumlah ${clean(m.name)}">
      <button type="button" data-act="dec" data-id="${m.id}" aria-label="Kurangi">${icon(q === 1 ? 'trash' : 'minus')}</button>
      <output class="tick" aria-live="polite">${q}</output>
      <button type="button" data-act="inc" data-id="${m.id}" aria-label="Tambah" ${q >= Math.min(state.maxQty, m.remaining_qty) ? 'disabled' : ''}>${icon('plus')}</button>
    </div>`;
  }
  return html`<button class="btn btn--tonal btn--sm" type="button" data-act="add" data-id="${m.id}">${icon('plus')}Tambah</button>`;
}
export function dishCard(m, i, { showTenant = true } = {}) {
  const t = tenantById(m.merchant_id);
  const open = t ? Boolean(t.currently_open) : true;
  const low = !m.is_sold_out && m.remaining_qty <= 5;
  return html`<article class="card dish ${m.is_sold_out ? 'is-out' : ''}" data-dish="${m.id}" ${stagger(i)}>
    <div class="dish__pic">${dishImg(m, 500, clean(m.name))}
      <span class="dish__tag">${m.is_sold_out ? html`<span class="chip chip--bad">Habis</span>` : low ? html`<span class="chip chip--warn">Sisa ${m.remaining_qty}</span>` : ''}</span>
    </div>
    <div class="dish__body">
      <h3 class="dish__name">${clean(m.name)}</h3>
      ${showTenant ? html`<a class="dish__tenant link" href="kios/${m.merchant_slug}">${clean(m.merchant_name)}</a>` : ''}
      ${m.description ? html`<p class="dish__desc">${m.description}</p>` : ''}
      <span class="dish__eta">${icon('clock')}masak ±${m.prep_minutes || 10} menit</span>
      <div class="dish__foot"><span class="dish__price">${money(m.price)}</span><span class="sp"></span><span data-foot="${m.id}">${dishFoot(m, open)}</span></div>
    </div>
  </article>`;
}

// add / inc / dec handlers shared by the catalog and the tenant page
function wireDishes(root, ctx) {
  const refreshFoot = (id) => {
    const m = state.catalog?.menus.find((x) => Number(x.id) === Number(id));
    const slot = root.querySelector(`[data-foot="${id}"]`);
    if (m && slot) { const t = tenantById(m.merchant_id); slot.innerHTML = String(dishFoot(m, t ? Boolean(t.currently_open) : true)); }
  };
  const offCart = sub('cart', () => { $$('[data-foot]', root).forEach((s) => refreshFoot(s.dataset.foot)); paintBar(root); });
  const off = on(root, 'click', '[data-act="add"],[data-act="inc"],[data-act="dec"]', async (btn) => {
    const id = Number(btn.dataset.id);
    if (!state.user) { toast('Masuk dulu untuk memesan', { text: 'Keranjang tersimpan di akunmu.', type: 'info' }); return ctx.nav(`/masuk?next=${encodeURIComponent(ctx.path)}`); }
    if (role() !== 'CUSTOMER') return toast('Hanya akun pelanggan yang bisa memesan', { type: 'info', text: 'Masuk dengan akun pelanggan untuk mencoba alur pesan.' });
    const act = btn.dataset.act; const q = qtyOf(id);
    try {
      if (act === 'add') {
        const img = btn.closest('.dish')?.querySelector('.dish__pic img');
        await busy(btn, async () => {
          try { await cartAdd(id, 1); }
          catch (e) {
            if (e instanceof ApiError && /satu tenant/i.test(e.message)) {
              const ok = await confirmBox({ title: 'Ganti tenant?', text: 'Keranjang hanya berisi menu dari satu tenant. Kosongkan keranjang lalu tambahkan menu ini?', ok: 'Kosongkan dan tambah' });
              if (!ok) return;
              await cartClear(); await cartAdd(id, 1);
            } else throw e;
          }
          flyTo(img, document.querySelector('.tabs-m [data-nav="/keranjang"]')?.offsetParent ? document.querySelector('.tabs-m [data-nav="/keranjang"]') : document.querySelector('[data-cart]'));
        });
      } else if (act === 'inc') await cartUpdate(id, q + 1);
      else if (q <= 1) await cartRemove(id);
      else await cartUpdate(id, q - 1);
    } catch (e) { toastError(e, 'Keranjang tidak berubah'); loadCatalog(true).then(() => refreshFoot(id)).catch(() => {}); }
  });
  return () => { offCart(); off(); };
}
function paintBar(root) {
  let bar = root.querySelector('.cartbar');
  const n = cartCount();
  if (!n || role() !== 'CUSTOMER') { bar?.remove(); return; }
  const t = tenantById(state.cart.merchant_id);
  const inner = html`<div><b>${n} item · ${money(cartTotal())}</b><small>${t ? clean(t.name) : 'Keranjang'}</small></div><span class="sp"></span><a class="btn btn--primary" href="keranjang">Lihat keranjang ${icon('arrowR')}</a>`;
  if (!bar) { bar = document.createElement('div'); bar.className = 'cartbar'; root.append(bar); }
  bar.innerHTML = String(inner);
}

/* ---------------------------------------------------------------- /menu */
export async function menu(ctx) {
  const { root, query, title } = ctx;
  title('Menu kantin');
  let cat = query.get('kategori') || '';
  let q = query.get('q') || '';
  mount(root, html`<div class="page">
    <section class="hero-cat enter">
      <div>
        <h1>Mau makan apa di jam istirahat?</h1>
        <p>Pilih dari tenant kantin, bayar online atau di kasir, lalu ambil saat statusnya Siap.</p>
        <div class="hero-cat__search input-icon">${icon('search')}<input class="input" type="search" placeholder="Cari bakso, nasi goreng, es teh…" value="${q}" aria-label="Cari menu" data-q></div>
      </div>
      <div class="hero-cat__pics" aria-hidden="true">
        <img src="${url('assets/img/photo-f141518916-500.jpg')}" alt=""><img src="${url('assets/img/photo-f98641632-500.jpg')}" alt=""><img src="${url('assets/img/photo-f1752757-500.jpg')}" alt="">
      </div>
    </section>
    <div data-body>${skeleton(3, 96)}</div>
  </div>`);
  const body = $('[data-body]', root);
  let data;
  const load = async () => {
    try { data = await loadCatalog(true); if (role() === 'CUSTOMER') await loadCart(); draw(); }
    catch (e) { mount(body, errorBox(e)); }
  };
  const draw = () => {
    const openCount = data.tenants.filter((t) => t.currently_open).length;
    mount(body, html`
      <div class="sec-head enter"><h2>Tenant</h2><span class="chip chip--ok">${openCount} buka sekarang</span><span class="sp"></span></div>
      <div class="tenants stagger">${data.tenants.map((t, i) => {
        const first = data.menus.find((m) => Number(m.merchant_id) === Number(t.id));
        const src = t.logo ? apiUrl(t.logo) : dishPhoto(first, 128);
        return html`<a class="card tenant" href="kios/${t.slug}" ${stagger(i)}>
          <span class="tenant__logo">${src ? html`<img src="${src}" alt="" loading="lazy">` : initials(clean(t.name))}</span>
          <b>${clean(t.name)}</b>
          <span class="tenant__meta">${t.stall_number ? html`<span>${icon('pin')} ${t.stall_number}</span>` : ''}${t.currently_open ? html`<span class="chip chip--ok">Buka${t.today_hours ? ` · tutup ${hhmm(t.today_hours.close_time)}` : ''}</span>` : html`<span class="chip chip--bad">Tutup</span>`}</span>
        </a>`;
      })}</div>
      <div class="sec-head"><h2>Menu hari ini</h2><span class="sp"></span>
        <div class="chips" role="group" aria-label="Kategori">
          <button class="fchip ${cat ? '' : 'is-on'}" type="button" data-cat="">Semua</button>
          ${data.categories.filter((c) => data.menus.some((m) => m.category_slug === c.slug)).map((c) => html`<button class="fchip ${cat === c.slug ? 'is-on' : ''}" type="button" data-cat="${c.slug}">${c.name}</button>`)}
        </div>
      </div>
      <div data-grid></div>`);
    drawGrid();
  };
  const drawGrid = () => {
    const grid = $('[data-grid]', root); if (!grid) return;
    const needle = q.toLowerCase();
    const list = data.menus.filter((m) => (!cat || m.category_slug === cat) && (!needle || `${m.name} ${m.merchant_name} ${m.description || ''}`.toLowerCase().includes(needle)));
    mount(grid, list.length ? html`<div class="menus stagger">${list.map((m, i) => dishCard(m, i))}</div>`
      : empty('search', 'Menu tidak ditemukan', q ? `Tidak ada menu yang cocok dengan “${q}”.` : 'Belum ada menu di kategori ini.', html`<button class="btn btn--tonal" type="button" data-cat="">Lihat semua menu</button>`));
    paintBar(root);
  };
  const syncUrl = () => { const u = new URL(location.href); cat ? u.searchParams.set('kategori', cat) : u.searchParams.delete('kategori'); q ? u.searchParams.set('q', q) : u.searchParams.delete('q'); history.replaceState({}, '', u); };
  const offs = [
    on(root, 'click', '[data-cat]', (b) => { cat = b.dataset.cat; $$('[data-cat].fchip', root).forEach((x) => x.classList.toggle('is-on', x.dataset.cat === cat)); syncUrl(); drawGrid(); }),
    on(root, 'input', '[data-q]', (inp) => { q = inp.value.trim(); syncUrl(); drawGrid(); }),
    on(root, 'click', '[data-act="retry"]', load),
    wireDishes(root, ctx),
  ];
  await load();
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- /kios/:slug */
export async function kios(ctx) {
  const { root, params, title } = ctx;
  mount(root, html`<div class="page"><div class="sk" style="height:132px;margin-bottom:24px"></div>${skeleton(2, 220)}</div>`);
  let data;
  const load = async () => {
    try {
      const [d] = await Promise.all([api.get(`tenants/${encodeURIComponent(params.slug)}`), loadCatalog()]);
      data = d;
      if (role() === 'CUSTOMER') await loadCart();
      draw();
    } catch (e) { mount(root, html`<div class="page">${errorBox(e, e.status !== 404)}<p style="margin-top:16px"><a class="link" href="menu">Kembali ke menu</a></p></div>`); }
  };
  const draw = () => {
    const t = data.tenant; const cat = tenantById(t.id) || t;
    title(clean(t.name));
    const today = new Date(Date.now() + 7 * 3600e3).getUTCDay();
    const hours = Object.fromEntries((data.hours || []).map((h) => [Number(h.day_of_week), h]));
    const menus = data.menus.map((m) => ({ ...m, merchant_id: t.id, merchant_slug: t.slug, merchant_name: t.name }));
    menus.forEach((m) => { const c = state.catalog?.menus.find((x) => Number(x.id) === Number(m.id)); if (!c && state.catalog) state.catalog.menus.push(m); });
    const groups = [...new Set(menus.map((m) => m.category_name))];
    const first = menus[0];
    const src = t.logo ? apiUrl(t.logo) : dishPhoto(first, 128);
    mount(root, html`<div class="page">
      <a class="crumb enter" href="menu">${icon('arrowL')} Semua tenant</a>
      <section class="card tenant-hero enter" style="margin-top:12px">
        <span class="tenant__logo">${src ? html`<img src="${src}" alt="">` : initials(clean(t.name))}</span>
        <div class="stack-sm">
          <h1 style="font-size:clamp(26px,2vw + 14px,36px);letter-spacing:-.03em">${clean(t.name)}</h1>
          <div class="row">${t.stall_number ? html`<span class="muted row" style="gap:4px">${icon('pin')} ${t.stall_number}</span>` : ''}${cat.currently_open ? html`<span class="chip chip--ok chip--live">Buka sekarang</span>` : html`<span class="chip chip--bad">Tutup</span>`}</div>
          ${t.description ? html`<p class="muted" style="max-width:60ch">${t.description}</p>` : ''}
        </div>
        <div class="hours" aria-label="Jam buka">${[1, 2, 3, 4, 5, 6, 0].map((d) => html`<span class="${d === today ? 'is-today' : ''}">${DAYS[d]}</span><span class="num ${d === today ? 'is-today' : ''}">${hours[d] ? `${hhmm(hours[d].open_time)}–${hhmm(hours[d].close_time)}` : 'Tutup'}</span>`)}</div>
      </section>
      ${menus.length ? groups.map((g) => html`<div class="sec-head"><h2>${g}</h2></div><div class="menus stagger" style="margin-bottom:28px">${menus.filter((m) => m.category_name === g).map((m, i) => dishCard(m, i, { showTenant: false }))}</div>`)
        : empty('bowl', 'Belum ada menu', 'Tenant ini belum menambahkan menu hari ini.')}
    </div>`);
    paintBar(root);
  };
  const offs = [wireDishes(root, ctx), on(root, 'click', '[data-act="retry"]', load)];
  await load();
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- /masuk */
const DEMO = [
  ['Pelanggan', 'customer1@foodorder.test'], ['Pemilik tenant', 'merchant1@foodorder.test'],
  ['Staf dapur', 'staff1@foodorder.test'], ['Super Admin', 'admin@foodorder.test'],
];
const authArt = (h, steps) => html`<div class="auth__art" aria-hidden="true">
  <img src="${url('assets/img/photo-f155853463-960.jpg')}" alt="">
  <div class="auth__quote"><h2>${h}</h2><div class="auth__steps">${steps.map((s) => html`<span>${s}</span>`)}</div></div>
</div>`;
const pwField = (name, label, auto) => html`<div class="field"><label for="f-${name}">${label}</label>
  <div style="position:relative"><input class="input" id="f-${name}" name="${name}" type="password" autocomplete="${auto}" required minlength="8" style="padding-right:48px">
  <button class="btn btn--ghost btn--icon btn--sm" type="button" data-act="peek" aria-label="Tampilkan kata sandi" style="position:absolute;right:4px;top:5px">${icon('eye')}</button></div></div>`;
function wirePeek(root) {
  return on(root, 'click', '[data-act="peek"]', (b) => { const i = b.previousElementSibling; const show = i.type === 'password'; i.type = show ? 'text' : 'password'; b.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'); });
}
async function afterLogin(ctx) {
  const u = await loadUser();
  if (u?.role === 'CUSTOMER') { await loadCatalog(true).catch(() => {}); await loadCart(); }
  toast(`Halo, ${clean(u?.name) || 'kamu'}`, { text: u?.role === 'CUSTOMER' ? 'Pilih menu, lalu ambil saat pesanan siap.' : 'Papan kerjamu sudah siap.' });
  const next = ctx.query.get('next');
  const safe = next && next.startsWith('/') && !next.startsWith('//') && !/^\/(masuk|daftar)/.test(next) ? next : homeFor(u?.role);
  ctx.nav(safe, { replace: true });
}
export async function masuk(ctx) {
  const { root, title } = ctx;
  title('Masuk');
  mount(root, html`<div class="auth">
    ${authArt('Pesan makanan dulu, ambil nanti.', ['1 Pilih menu', '2 Bayar', '3 Ambil dengan kode'])}
    <div class="auth__form"><form class="auth__box enter" novalidate>
      <div class="stack-sm"><h1>Masuk ke Antrenol</h1><p class="muted">Pelanggan, staf tenant dan admin kantin masuk di sini.</p></div>
      <div class="notice notice--bad" data-err hidden></div>
      <div class="field"><label for="f-email">Email</label><input class="input" id="f-email" name="email" type="email" autocomplete="email" required autofocus></div>
      ${pwField('password', 'Kata sandi', 'current-password')}
      <button class="btn btn--primary btn--lg btn--block" type="submit"><span>Masuk</span></button>
      <p class="muted" style="text-align:center">Belum punya akun? <a class="link" href="daftar${ctx.query.get('next') ? `?next=${encodeURIComponent(ctx.query.get('next'))}` : ''}">Daftar sebagai pelanggan</a></p>
      <div class="demo"><span class="label">Akun demo dari seeder (kata sandi password123)</span><div class="demo__list">${DEMO.map(([l, e]) => html`<button type="button" data-demo="${e}">${l}</button>`)}</div></div>
    </form></div>
  </div>`);
  const form = $('form', root); const err = $('[data-err]', root);
  const offs = [
    wirePeek(root),
    on(root, 'click', '[data-demo]', (b) => { form.email.value = b.dataset.demo; form.password.value = 'password123'; form.querySelector('[type="submit"]').focus(); }),
  ];
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    err.hidden = true;
    const d = formData(form);
    if (!d.email || !d.password) { err.hidden = false; err.textContent = 'Email dan kata sandi wajib diisi.'; shake(form); return; }
    await busy(form.querySelector('[type="submit"]'), async () => {
      try { await api.post('login', { email: d.email, password: d.password }); await afterLogin(ctx); }
      catch (ex) { err.hidden = false; err.textContent = ex.message; shake(form); form.password.select(); }
    });
  });
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- /daftar */
export async function daftar(ctx) {
  const { root, title } = ctx;
  title('Daftar');
  mount(root, html`<div class="auth">
    ${authArt('Daftar sekali, pesan tiap jam istirahat.', ['Nama', 'Email', 'Nomor ponsel'])}
    <div class="auth__form"><form class="auth__box enter" novalidate>
      <div class="stack-sm"><h1>Buat akun pelanggan</h1><p class="muted">Untuk memesan dan melihat status pesanan dari ponselmu.</p></div>
      <div class="notice notice--bad" data-err hidden></div>
      <div class="field"><label for="f-name">Nama</label><input class="input" id="f-name" name="name" autocomplete="name" required minlength="2" autofocus></div>
      <div class="field"><label for="f-email">Email</label><input class="input" id="f-email" name="email" type="email" autocomplete="email" required></div>
      <div class="field"><label for="f-phone">Nomor ponsel</label><input class="input" id="f-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required minlength="8"></div>
      ${pwField('password', 'Kata sandi (minimal 8 karakter)', 'new-password')}
      <div class="stockbar" style="width:100%;margin-top:-8px" aria-hidden="true"><i data-strength style="width:0"></i></div>
      <button class="btn btn--primary btn--lg btn--block" type="submit"><span>Buat akun</span></button>
      <p class="muted" style="text-align:center">Sudah punya akun? <a class="link" href="masuk">Masuk</a></p>
    </form></div>
  </div>`);
  const form = $('form', root); const err = $('[data-err]', root); const bar = $('[data-strength]', root);
  form.password.addEventListener('input', () => {
    const v = form.password.value; let s = 0;
    if (v.length >= 8) s++; if (v.length >= 12) s++; if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++; if (/\d/.test(v) && /\W/.test(v)) s++;
    bar.style.width = `${Math.max(v ? 12 : 0, s * 25)}%`;
    bar.parentElement.className = `stockbar ${s <= 1 ? 'is-out' : s === 2 ? 'is-low' : ''}`;
  });
  const offs = [wirePeek(root)];
  form.addEventListener('submit', async (e) => {
    e.preventDefault(); err.hidden = true; fieldErrors(form, null);
    const d = formData(form);
    const local = {};
    if (!d.name || d.name.length < 2) local.name = 'Nama minimal 2 karakter';
    if (!/^\S+@\S+\.\S+$/.test(d.email || '')) local.email = 'Email belum benar';
    if (!d.phone || d.phone.length < 8) local.phone = 'Nomor ponsel minimal 8 digit';
    if (!d.password || d.password.length < 8) local.password = 'Kata sandi minimal 8 karakter';
    if (Object.keys(local).length) { fieldErrors(form, local); shake(form); return; }
    await busy(form.querySelector('[type="submit"]'), async () => {
      try {
        await api.post('register', d);
        await api.post('login', { email: d.email, password: d.password });
        await afterLogin(ctx);
      } catch (ex) {
        if (ex.errors) fieldErrors(form, ex.errors);
        err.hidden = false; err.textContent = ex.message; shake(form);
      }
    });
  });
  return () => offs.forEach((f) => f());
}
export { chip, time, int, raw };
