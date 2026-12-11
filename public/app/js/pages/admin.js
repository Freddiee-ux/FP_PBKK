// Super Admin pages: summary, tenants, users, online refunds, categories, settings, audit log, reports.
import { api } from '../api.js';
import {
  html, icon, mount, on, $, $$, money, int, toast, toastError, confirmBox, modal, drawer, clean, empty, skeleton, errorBox, stagger,
  busy, chip, dateTime, ago, phead, avatar, fieldErrors, formData, countAll, growBars, poll, statusLabel, ROLE, dishImg,
} from '../ui.js';
import { refundsPage, reportsPage } from './shared.js';

/* ---------------------------------------------------------------- /panel */
export async function ringkasan(ctx) {
  const { root, title } = ctx;
  title('Ringkasan kantin');
  mount(root, html`<div class="page">${phead({ title: 'Ringkasan kantin', text: 'Pendapatan dan pesanan dari semua tenant.', acts: html`<a class="btn" href="panel/laporan">${icon('file')}Laporan</a><a class="btn btn--primary" href="panel/tenant">${icon('store')}Kelola tenant</a>` })}<div data-body>${skeleton(3, 110)}</div></div>`);
  const body = $('[data-body]', root);
  let firstDraw = true;
  const draw = (d) => {
    const top = d.top_tenants || []; const max = Math.max(1, ...top.map((t) => t.revenue));
    const st = d.active_orders_by_status || {};
    mount(body, html`
      <div class="stats ${firstDraw ? 'stagger' : ''}">
        <div class="card stat stat--accent" ${stagger(0)}><small>${icon('chart')}Pendapatan hari ini</small><b data-count="${d.today_revenue}" data-money>${money(0)}</b></div>
        <div class="card stat" ${stagger(1)}><small>${icon('chart')}Pendapatan bulan ini</small><b data-count="${d.month_revenue}" data-money>${money(0)}</b></div>
        <div class="card stat" ${stagger(2)}><small>${icon('flame')}Pesanan aktif</small><b data-count="${d.active_orders_total}">0</b></div>
        <a class="card stat" href="panel/refund" ${stagger(3)}><small>${icon('undo')}Refund online menunggu</small><b data-count="${d.pending_online_refunds}">0</b></a>
      </div>
      <div class="grid-3">
        <section class="card enter"><div class="card__head"><h3>Tenant teratas bulan ini</h3><span class="sp"></span><span class="muted" style="font-size:13px">pendapatan</span></div>
          <div class="card__body">${top.length ? html`<div class="bars">${top.map((t) => html`<div class="bar"><span>${clean(t.merchant_name)} <small class="muted">· ${int(t.order_count)} pesanan</small></span><b>${money(t.revenue)}</b><div class="bar__track"><i data-w="${(t.revenue / max) * 100}%"></i></div></div>`)}</div>`
            : empty('chart', 'Belum ada penjualan bulan ini')}</div></section>
        <section class="card enter"><div class="card__head"><h3>Pesanan aktif</h3></div><div class="card__body"><div class="statusgrid">
          ${['PENDING_PAYMENT', 'PENDING_CASH_CONFIRMATION', 'PAID', 'PROCESSING', 'READY'].map((s) => html`<div><b data-count="${st[s] || 0}">0</b><small>${statusLabel(s)}</small></div>`)}
        </div></div></section>
      </div>`);
    if (firstDraw) countAll(body); else $$('[data-count]', body).forEach((el) => { el.textContent = el.dataset.money !== undefined ? money(el.dataset.count) : int(el.dataset.count); });
    growBars(body); firstDraw = false;
  };
  const load = async () => { try { draw(await api.get('admin/dashboard')); } catch (e) { mount(body, errorBox(e)); } };
  const off = on(root, 'click', '[data-act="retry"]', load);
  await load();
  const stop = poll(load, 30000);
  return () => { stop(); off(); };
}

/* ---------------------------------------------------------------- /panel/tenant */
export async function tenant(ctx) {
  const { root, title } = ctx;
  title('Tenant');
  let rows = []; let q = ''; let t = null;
  mount(root, html`<div class="page">
    ${phead({ title: 'Tenant', text: 'Membuat tenant juga membuat akun pemiliknya.', acts: html`<button class="btn btn--primary" type="button" data-act="new">${icon('plus')}Tambah tenant</button>` })}
    <div class="input-icon enter" style="max-width:380px;margin-bottom:16px">${icon('search')}<input class="input" type="search" placeholder="Cari nama tenant" data-q aria-label="Cari tenant"></div>
    <div data-body>${skeleton(4, 64)}</div>
  </div>`);
  const body = $('[data-body]', root);
  const draw = () => {
    if (!rows.length) return mount(body, empty('store', q ? 'Tenant tidak ditemukan' : 'Belum ada tenant', q ? `Tidak ada tenant bernama “${q}”.` : 'Tambahkan tenant pertama beserta akun pemiliknya.'));
    mount(body, html`<section class="card enter"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Tenant</th><th>Pemilik</th><th>Kios</th><th>Status</th><th class="r">Aksi</th></tr></thead>
      <tbody>${rows.map((m) => html`<tr>
        <td><div class="cell-main">${avatar(m.name)}<div><b>${clean(m.name)}</b><small class="mono">${m.slug}</small></div></div></td>
        <td>${clean(m.owner_name)}<br><small class="muted">${m.owner_email}</small></td>
        <td>${m.stall_number || '-'}</td>
        <td>${chip(m.status)} ${m.status === 'ACTIVE' ? (Number(m.is_open) ? html`<span class="chip chip--plain">buka</span>` : html`<span class="chip chip--plain">tutup</span>`) : ''}</td>
        <td><div class="acts"><button class="btn btn--sm" type="button" data-act="detail" data-id="${m.id}"><span>Detail</span></button>${m.status === 'ACTIVE' ? html`<button class="btn btn--sm btn--danger" type="button" data-act="archive" data-id="${m.id}"><span>Arsipkan</span></button>` : ''}</div></td>
      </tr>`)}</tbody></table></div></section>`);
  };
  const load = async () => { try { rows = await api.get('admin/merchants', { q }) || []; draw(); } catch (e) { mount(body, errorBox(e)); } };
  const offs = [
    on(root, 'input', '[data-q]', (i) => { clearTimeout(t); t = setTimeout(() => { q = i.value.trim(); load(); }, 300); }),
    on(root, 'click', '[data-act="new"]', () => {
      const md = modal({
        title: 'Tambah tenant', wide: true,
        body: html`<form class="form-grid" data-f novalidate>
          <div class="field"><label for="t-name">Nama tenant</label><input class="input" id="t-name" name="name" required autofocus></div>
          <div class="field"><label for="t-stall">Nomor kios</label><input class="input" id="t-stall" name="stall_number" placeholder="Kios C-03"></div>
          <div class="field full"><label for="t-desc">Deskripsi</label><textarea class="textarea" id="t-desc" name="description" style="min-height:70px"></textarea></div>
          <div class="full divider"></div>
          <div class="field"><label for="t-on">Nama pemilik</label><input class="input" id="t-on" name="owner_name" required></div>
          <div class="field"><label for="t-oe">Email pemilik</label><input class="input" id="t-oe" name="owner_email" type="email" required></div>
          <div class="field"><label for="t-op">Ponsel pemilik</label><input class="input" id="t-op" name="owner_phone" type="tel"></div>
          <div class="field"><label for="t-pw">Kata sandi awal</label><input class="input" id="t-pw" name="owner_password" type="text" minlength="8" required></div>
        </form>`,
        foot: html`<button class="btn btn--ghost" type="button" data-close>Batal</button><button class="btn btn--primary" type="button" data-save><span>Buat tenant</span></button>`,
      });
      const form = $('[data-f]', md.el);
      $('[data-save]', md.el).onclick = (e) => busy(e.currentTarget, async () => {
        try { await api.post('admin/merchants', formData(form)); md.close(true); toast('Tenant dibuat', { text: 'Pemilik bisa masuk dengan email dan kata sandi awal.' }); await load(); }
        catch (ex) { fieldErrors(form, ex.errors); toastError(ex, 'Tenant belum dibuat'); }
      });
    }),
    on(root, 'click', '[data-act="archive"]', async (b) => {
      const m = rows.find((x) => String(x.id) === b.dataset.id);
      if (!(await confirmBox({ title: `Arsipkan ${clean(m.name)}?`, text: 'Tenant hilang dari katalog dan tidak bisa menerima pesanan baru.', ok: 'Arsipkan tenant', danger: true }))) return;
      await busy(b, async () => { try { await api.post(`admin/merchants/${m.id}/archive`); toast('Tenant diarsipkan'); await load(); } catch (e) { toastError(e); } });
    }),
    on(root, 'click', '[data-act="detail"]', async (b) => {
      const m = rows.find((x) => String(x.id) === b.dataset.id);
      const dr = drawer({ title: clean(m.name), body: skeleton(3, 90) });
      try {
        const d = await api.get(`admin/merchants/${m.id}`);
        mount(dr.el, html`
          <div class="row">${chip(d.merchant.status)}<span class="muted">${d.merchant.stall_number || ''}</span><span class="sp"></span><span class="muted mono" style="font-size:12.5px">${d.merchant.slug}</span></div>
          ${d.merchant.description ? html`<p class="muted">${d.merchant.description}</p>` : ''}
          <section class="card"><div class="card__head"><h3>Menu</h3><span class="badge">${(d.menus || []).length}</span></div><div class="card__body" style="padding:6px 20px">${(d.menus || []).length ? html`<div class="items">${d.menus.map((x) => html`<div class="item"><span class="item__q">${Number(x.is_active) ? icon('check') : icon('x')}</span><span>${clean(x.name)}</span><b>${money(x.price)}</b></div>`)}</div>` : html`<p class="muted">Belum ada menu.</p>`}</div></section>
          <section class="card"><div class="card__head"><h3>Stok hari ini</h3></div><div class="card__body" style="padding:6px 20px">${(d.inventory || []).length ? html`<div class="items">${d.inventory.map((x) => html`<div class="item"><span class="item__q">${icon('box')}</span><span>${clean(x.menu_name || x.name || `Menu #${x.menu_id}`)}</span><b>${int(x.remaining_qty ?? (x.daily_stock - x.reserved_qty - x.sold_qty - x.waste_qty))} / ${int(x.daily_stock)}</b></div>`)}</div>` : html`<p class="muted">Belum ada stok hari ini.</p>`}</div></section>
          <section class="card"><div class="card__head"><h3>Pesanan terbaru</h3></div><div class="card__body" style="padding:6px 20px">${(d.orders || []).length ? html`<div class="items">${d.orders.slice(0, 15).map((o) => html`<div class="item"><span class="item__q">${icon('receipt')}</span><span class="mono">${o.order_code}</span><b>${money(o.total_amount)}</b><span class="item__note">${statusLabel(o.status)} · ${ago(o.created_at)}</span></div>`)}</div>` : html`<p class="muted">Belum ada pesanan.</p>`}</div></section>`);
      } catch (e) { mount(dr.el, errorBox(e, false)); }
    }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- /panel/pengguna */
export async function pengguna(ctx) {
  const { root, title } = ctx;
  title('Pengguna');
  let rows = []; let q = ''; let r = ''; let t = null;
  mount(root, html`<div class="page">
    ${phead({ title: 'Pengguna', text: 'Akun yang dinonaktifkan langsung keluar dan tidak bisa masuk lagi.' })}
    <div class="row enter" style="margin-bottom:16px">
      <div class="input-icon" style="flex:1 1 280px;max-width:380px">${icon('search')}<input class="input" type="search" placeholder="Cari nama atau email" data-q aria-label="Cari pengguna"></div>
      <div class="chips" role="group" aria-label="Peran"><button class="fchip is-on" type="button" data-r="">Semua</button>${Object.entries(ROLE).map(([k, v]) => html`<button class="fchip" type="button" data-r="${k}">${v}</button>`)}</div>
    </div>
    <div data-body>${skeleton(5, 60)}</div>
  </div>`);
  const body = $('[data-body]', root);
  const draw = () => {
    const list = rows.filter((u) => !r || u.role === r);
    if (!list.length) return mount(body, empty('users', 'Tidak ada pengguna', 'Coba kata kunci atau peran lain.'));
    mount(body, html`<section class="card enter"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Pengguna</th><th>Peran</th><th>Ponsel</th><th>Terakhir masuk</th><th>Status</th><th class="r">Aksi</th></tr></thead>
      <tbody>${list.map((u) => html`<tr>
        <td><div class="cell-main">${avatar(u.name)}<div><b>${clean(u.name)}</b><small>${u.email}</small></div></div></td>
        <td><span class="chip chip--plain">${ROLE[u.role] || u.role}</span></td><td>${u.phone || '-'}</td>
        <td><small>${u.last_login_at ? ago(u.last_login_at) : 'belum pernah'}</small></td>
        <td>${Number(u.is_active) ? html`<span class="chip chip--ok">Aktif</span>` : html`<span class="chip chip--bad">Nonaktif</span>`}</td>
        <td><div class="acts">${u.role === 'SUPER_ADMIN' ? '' : Number(u.is_active)
          ? html`<button class="btn btn--sm btn--danger" type="button" data-act="off" data-id="${u.id}"><span>Nonaktifkan</span></button>`
          : html`<button class="btn btn--sm btn--tonal" type="button" data-act="on" data-id="${u.id}"><span>Aktifkan</span></button>`}</div></td>
      </tr>`)}</tbody></table></div></section>`);
  };
  const load = async () => { try { rows = await api.get('admin/users', { q }) || []; draw(); } catch (e) { mount(body, errorBox(e)); } };
  const offs = [
    on(root, 'input', '[data-q]', (i) => { clearTimeout(t); t = setTimeout(() => { q = i.value.trim(); load(); }, 300); }),
    on(root, 'click', '[data-r]', (b) => { r = b.dataset.r; $$('[data-r]', root).forEach((x) => x.classList.toggle('is-on', x === b)); draw(); }),
    on(root, 'click', '[data-act="off"],[data-act="on"]', async (b) => {
      const u = rows.find((x) => String(x.id) === b.dataset.id); const off = b.dataset.act === 'off';
      if (off && !(await confirmBox({ title: `Nonaktifkan ${clean(u.name)}?`, text: 'Sesi aktifnya berakhir di permintaan berikutnya.', ok: 'Nonaktifkan', danger: true }))) return;
      await busy(b, async () => { try { await api.post(`admin/users/${u.id}/${off ? 'deactivate' : 'activate'}`); toast(off ? 'Akun dinonaktifkan' : 'Akun diaktifkan', { text: clean(u.name) }); await load(); } catch (e) { toastError(e); } });
    }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- /panel/refund */
export const refund = (ctx) => refundsPage(ctx, { base: 'admin/refunds', title: 'Refund online', text: 'Pembayaran online dari pesanan yang ditolak, batal atau terlambat dibayar. Tandai setelah dana dikembalikan.' });

/* ---------------------------------------------------------------- /panel/kategori */
export async function kategori(ctx) {
  const { root, title } = ctx;
  title('Kategori menu');
  let rows = [];
  mount(root, html`<div class="page page--narrow">
    ${phead({ title: 'Kategori menu', text: 'Dipakai semua tenant. Urutan menentukan urutan di katalog.' })}
    <form class="card card--pad row enter" data-new style="margin-bottom:16px;align-items:flex-end" novalidate>
      <div class="field" style="flex:1 1 220px"><label for="c-name">Kategori baru</label><input class="input" id="c-name" name="name" placeholder="Misal: Sarapan" required minlength="2" maxlength="80"></div>
      <div class="field" style="width:110px"><label for="c-sort">Urutan</label><input class="input num" id="c-sort" name="sort_order" type="number" value="0"></div>
      <button class="btn btn--primary" type="submit"><span>${icon('plus')}Tambah</span></button>
    </form>
    <div data-body>${skeleton(3, 60)}</div>
  </div>`);
  const body = $('[data-body]', root);
  const draw = () => {
    if (!rows.length) return mount(body, empty('tag', 'Belum ada kategori'));
    mount(body, html`<section class="card enter"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kategori</th><th class="num">Urutan</th><th class="num">Menu</th><th class="r">Aksi</th></tr></thead>
      <tbody>${rows.map((c) => html`<tr data-row="${c.id}">
        <td><b>${c.name}</b><br><small class="muted mono">${c.slug}</small></td><td class="num">${c.sort_order}</td><td class="num">${int(c.menu_count)}</td>
        <td><div class="acts"><button class="btn btn--sm btn--ghost btn--icon" type="button" data-act="edit" data-id="${c.id}" aria-label="Ubah ${c.name}">${icon('edit')}</button><button class="btn btn--sm btn--ghost btn--icon" type="button" data-act="del" data-id="${c.id}" aria-label="Hapus ${c.name}" ${Number(c.menu_count) ? 'disabled title="Masih dipakai menu"' : ''}>${icon('trash')}</button></div></td>
      </tr>`)}</tbody></table></div></section>`);
  };
  const load = async () => { try { rows = await api.get('admin/categories') || []; draw(); } catch (e) { mount(body, errorBox(e)); } };
  const offs = [
    on(root, 'submit', '[data-new]', async (f, e) => {
      e.preventDefault();
      await busy(f.querySelector('[type="submit"]'), async () => {
        try { await api.post('admin/categories', { name: f.name.value.trim(), sort_order: Number(f.sort_order.value || 0) }); toast('Kategori ditambahkan'); f.reset(); f.sort_order.value = 0; await load(); }
        catch (ex) { fieldErrors(f, ex.errors); toastError(ex, 'Kategori belum ditambahkan'); }
      });
    }),
    on(root, 'click', '[data-act="edit"]', (b) => {
      const c = rows.find((x) => String(x.id) === b.dataset.id);
      const md = modal({
        title: `Ubah ${c.name}`,
        body: html`<form class="stack" data-f novalidate><div class="field"><label for="ce-n">Nama</label><input class="input" id="ce-n" name="name" value="${c.name}" autofocus></div><div class="field"><label for="ce-s">Urutan</label><input class="input num" id="ce-s" name="sort_order" type="number" value="${c.sort_order}"></div></form>`,
        foot: html`<button class="btn btn--ghost" type="button" data-close>Batal</button><button class="btn btn--primary" type="button" data-save><span>Simpan</span></button>`,
      });
      const form = $('[data-f]', md.el);
      $('[data-save]', md.el).onclick = (e) => busy(e.currentTarget, async () => {
        try { await api.put(`admin/categories/${c.id}`, { name: form.name.value.trim(), sort_order: Number(form.sort_order.value || 0) }); md.close(true); toast('Kategori diperbarui'); await load(); }
        catch (ex) { fieldErrors(form, ex.errors); toastError(ex); }
      });
    }),
    on(root, 'click', '[data-act="del"]', async (b) => {
      const c = rows.find((x) => String(x.id) === b.dataset.id);
      if (!(await confirmBox({ title: `Hapus ${c.name}?`, text: 'Kategori yang belum dipakai menu bisa dihapus.', ok: 'Hapus', danger: true }))) return;
      try { await api.del(`admin/categories/${c.id}`); toast('Kategori dihapus'); await load(); } catch (e) { toastError(e); }
    }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- /panel/pengaturan */
const SETTING = {
  service_fee: ['Biaya layanan per pesanan', 'Rp', 'Ditambahkan ke total setiap pesanan.', 'card'],
  payment_timeout_minutes: ['Batas waktu bayar', 'menit', 'Pesanan yang belum dibayar kedaluwarsa setelah ini.', 'clock'],
  not_collected_minutes: ['Batas waktu ambil', 'menit', 'Pesanan Siap yang tidak diambil ditandai Tidak diambil.', 'bell'],
  max_qty_per_item: ['Maksimal porsi per menu', 'porsi', 'Batas jumlah satu menu dalam satu pesanan.', 'bowl'],
};
export async function pengaturan(ctx) {
  const { root, title } = ctx;
  title('Pengaturan');
  mount(root, html`<div class="page page--narrow">${phead({ title: 'Pengaturan sistem', text: 'Berlaku untuk semua tenant. Setiap perubahan dicatat di audit log.' })}<div data-body>${skeleton(4, 80)}</div></div>`);
  const body = $('[data-body]', root);
  let rows = [];
  const draw = () => mount(body, html`<form class="card enter" data-f novalidate>
    ${rows.map((s, i) => { const [label, unit, hint, ic] = SETTING[s.setting_key] || [s.setting_key, '', s.description, 'gear']; return html`<div class="row" style="padding:18px 20px;${i ? 'border-top:1px solid var(--line)' : ''};flex-wrap:nowrap">
      <span class="thumb">${icon(ic)}</span><div style="flex:1;min-width:0"><label for="s-${s.setting_key}" style="font-weight:600">${label}</label><p class="muted" style="font-size:13px">${hint}</p></div>
      <div class="row" style="gap:8px;flex-wrap:nowrap"><input class="input num" id="s-${s.setting_key}" name="${s.setting_key}" type="number" min="${s.setting_key === 'service_fee' ? 0 : 1}" step="${s.value_type === 'decimal' ? '500' : '1'}" value="${Number(s.value)}" style="width:120px;text-align:right"><span class="muted" style="width:44px">${unit}</span></div>
    </div>`; })}
    <div class="card__head" style="border-top:1px solid var(--line);border-bottom:0;justify-content:flex-end"><button class="btn btn--primary" type="submit"><span>Simpan pengaturan</span></button></div>
  </form>`);
  const load = async () => { try { rows = await api.get('admin/settings') || []; draw(); } catch (e) { mount(body, errorBox(e)); } };
  const offs = [
    on(root, 'submit', '[data-f]', async (f, e) => {
      e.preventDefault();
      const settings = {};
      rows.forEach((s) => { const v = f[s.setting_key].value; if (String(Number(s.value)) !== v) settings[s.setting_key] = v; });
      if (!Object.keys(settings).length) return toast('Tidak ada yang berubah', { type: 'info', ms: 2000 });
      await busy(f.querySelector('[type="submit"]'), async () => {
        try { await api.put('admin/settings', { settings }); toast('Pengaturan disimpan', { text: `${Object.keys(settings).length} nilai berubah.` }); await load(); }
        catch (ex) { toastError(ex, 'Pengaturan belum tersimpan'); }
      });
    }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- /panel/audit */
const EVENTS = ['ORDER_STATUS_CHANGED', 'PAYMENT_STATUS_CHANGED', 'REFUND_REQUESTED', 'REFUND_PROCESSED', 'REFUND_FAILED', 'PICKUP_REDEEMED', 'PICKUP_VALIDATION_FAILED',
  'USER_LOGIN', 'USER_LOGIN_FAILED', 'USER_ACTIVATED', 'USER_DEACTIVATED', 'MERCHANT_CREATED', 'MERCHANT_UPDATED', 'MERCHANT_ARCHIVED', 'MERCHANT_OPEN_CHANGED',
  'MENU_CREATED', 'MENU_UPDATED', 'MENU_ARCHIVED', 'INVENTORY_ADJUSTED', 'STAFF_ADDED', 'STAFF_REMOVED', 'SETTING_CHANGED'];
const pretty = (s) => { if (!s) return ''; try { return JSON.stringify(JSON.parse(s), null, 2); } catch { return s; } };
export async function audit(ctx) {
  const { root, title } = ctx;
  title('Audit log');
  const limit = 50; let offset = 0; let data = null;
  mount(root, html`<div class="page">
    ${phead({ title: 'Audit log', text: 'Setiap perubahan status, uang dan akses tercatat di sini.' })}
    <form class="card card--pad row enter" data-f style="margin-bottom:16px;align-items:flex-end;gap:12px" novalidate>
      <div class="field" style="flex:1 1 220px"><label for="a-ev">Kejadian</label><select class="select" id="a-ev" name="event_type"><option value="">Semua kejadian</option>${EVENTS.map((e) => html`<option value="${e}">${e.replace(/_/g, ' ').toLowerCase()}</option>`)}</select></div>
      <div class="field" style="width:160px"><label for="a-en">Entitas</label><select class="select" id="a-en" name="entity_type"><option value="">Semua</option>${['order', 'payment', 'refund', 'pickup_code', 'user', 'merchant', 'menu', 'inventory', 'setting'].map((e) => html`<option>${e}</option>`)}</select></div>
      <div class="field"><label for="a-from">Dari</label><input class="input" id="a-from" type="date" name="from"></div>
      <div class="field"><label for="a-to">Sampai</label><input class="input" id="a-to" type="date" name="to"></div>
      <button class="btn btn--primary" type="submit"><span>${icon('search')}Saring</span></button>
    </form>
    <div data-body>${skeleton(6, 52)}</div>
  </div>`);
  const body = $('[data-body]', root); const form = $('[data-f]', root);
  const draw = () => {
    const items = data.items || [];
    if (!items.length) return mount(body, empty('shield', 'Tidak ada catatan', 'Coba saringan lain.'));
    mount(body, html`<section class="card enter"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Waktu</th><th>Pelaku</th><th>Kejadian</th><th>Entitas</th><th>Perubahan</th></tr></thead>
      <tbody>${items.map((a) => html`<tr>
        <td><small>${dateTime(a.created_at)}</small></td>
        <td>${a.actor_name ? html`<div class="cell-main">${avatar(a.actor_name)}<div><b style="font-weight:500">${clean(a.actor_name)}</b><small>${a.ip_address || ''}</small></div></div>` : html`<span class="muted">Sistem</span>`}</td>
        <td><span class="chip chip--plain mono" style="font-size:11.5px">${a.event_type}</span></td>
        <td><span class="mono" style="font-size:13px">${a.entity_type} #${a.entity_id}</span></td>
        <td>${a.old_value || a.new_value ? html`<details class="json"><summary>${summary(a)}</summary>${a.old_value ? html`<pre>sebelum: ${pretty(a.old_value)}</pre>` : ''}${a.new_value ? html`<pre>sesudah: ${pretty(a.new_value)}</pre>` : ''}</details>` : '-'}</td>
      </tr>`)}</tbody></table></div>
      <div class="tbl-foot"><span>${int(offset + 1)}–${int(offset + items.length)} dari ${int(data.total)}</span><span class="row" style="gap:6px"><button class="btn btn--sm" type="button" data-pg="-1" ${offset === 0 ? 'disabled' : ''}>${icon('arrowL')}Sebelumnya</button><button class="btn btn--sm" type="button" data-pg="1" ${offset + items.length >= data.total ? 'disabled' : ''}>Berikutnya${icon('arrowR')}</button></span></div>
    </section>`);
  };
  const summary = (a) => { try { const n = JSON.parse(a.new_value || '{}'); const o = JSON.parse(a.old_value || '{}'); if (n.status) return `${o.status ? statusLabel(o.status) + ' → ' : ''}${statusLabel(n.status)}`; return Object.keys(n).slice(0, 3).join(', ') || 'lihat'; } catch { return 'lihat'; } };
  const load = async () => {
    const q = { limit, offset }; new FormData(form).forEach((v, k) => { if (v) q[k] = v; });
    try { data = await api.get('admin/audit-logs', q); draw(); } catch (e) { mount(body, errorBox(e)); }
  };
  const offs = [
    on(root, 'click', '[data-pg]', (b) => { offset = Math.max(0, offset + Number(b.dataset.pg) * limit); load(); scrollTo({ top: 0, behavior: 'smooth' }); }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  form.addEventListener('submit', (e) => { e.preventDefault(); offset = 0; load(); });
  await load();
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- /panel/laporan */
export const laporan = (ctx) => reportsPage(ctx, { base: 'admin/reports', admin: true });
export { dishImg };
