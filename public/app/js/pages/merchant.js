// Tenant owner pages: summary, menus, staff, profile and opening hours, reports.
import { api, apiUrl } from '../api.js';
import {
  html, icon, mount, on, $, $$, money, int, toast, toastError, confirmBox, modal, clean, empty, skeleton, errorBox, stagger, busy,
  chip, dateTime, phead, avatar, fieldErrors, formData, dishImg, countAll, growBars, poll, statusLabel, ago,
} from '../ui.js';
import { state, loadCatalog } from '../store.js';
import { reportsPage } from './shared.js';

/* ---------------------------------------------------------------- /kelola */
export async function ringkasan(ctx) {
  const { root, title } = ctx;
  title('Ringkasan tenant');
  const m = state.user?.merchant;
  mount(root, html`<div class="page">
    ${phead({ title: `Halo, ${clean(state.user?.name).split(' ')[0] || 'pemilik'}`, text: `Hari ini di ${clean(m?.name) || 'tenantmu'}.`, acts: html`<a class="btn btn--primary" href="dapur">${icon('chef')}Buka papan dapur</a><a class="btn" href="kasir">${icon('cash')}Kasir</a>` })}
    <div data-body>${skeleton(3, 110)}</div>
  </div>`);
  const body = $('[data-body]', root);
  let firstDraw = true;
  const draw = (d) => {
    const top = d.top_menus_today || []; const max = Math.max(1, ...top.map((t) => t.qty_sold));
    const st = d.active_orders_by_status || {};
    mount(body, html`
      <div class="stats ${firstDraw ? 'stagger' : ''}">
        <div class="card stat stat--accent" ${stagger(0)}><small>${icon('chart')}Pendapatan hari ini</small><b data-count="${d.today_revenue}" data-money>${money(0)}</b></div>
        <a class="card stat" href="dapur" ${stagger(1)}><small>${icon('flame')}Pesanan aktif</small><b data-count="${d.active_orders_total}">0</b></a>
        <a class="card stat" href="stok" ${stagger(2)}><small>${icon('box')}Menu stok menipis</small><b data-count="${(d.low_stock_menus || []).length}">0</b></a>
        <a class="card stat" href="refund" ${stagger(3)}><small>${icon('undo')}Refund tunai menunggu</small><b data-count="${d.pending_cash_refunds}">0</b></a>
      </div>
      <div class="grid-3">
        <section class="card enter"><div class="card__head"><h3>Menu terlaris hari ini</h3><span class="sp"></span><span class="muted" style="font-size:13px">porsi terjual</span></div>
          <div class="card__body">${top.length ? html`<div class="bars">${top.map((t) => html`<div class="bar"><span>${clean(t.menu_name)}</span><b>${int(t.qty_sold)} · ${money(t.revenue)}</b><div class="bar__track"><i data-w="${(t.qty_sold / max) * 100}%"></i></div></div>`)}</div>`
            : empty('chart', 'Belum ada penjualan hari ini', 'Menu terlaris muncul setelah pesanan pertama dibayar.')}</div></section>
        <div class="stack">
          <section class="card enter"><div class="card__head"><h3>Pesanan aktif</h3></div><div class="card__body"><div class="statusgrid">
            ${['PENDING_CASH_CONFIRMATION', 'PAID', 'PROCESSING', 'READY'].map((s) => html`<div><b data-count="${st[s] || 0}">0</b><small>${statusLabel(s)}</small></div>`)}
          </div></div></section>
          <section class="card enter"><div class="card__head"><h3>Stok menipis</h3><span class="sp"></span><a class="link" href="stok">Atur stok</a></div>
            <div class="card__body" style="padding-top:6px">${(d.low_stock_menus || []).length ? html`<div class="items">${d.low_stock_menus.map((x) => html`<div class="item"><span class="item__q">${icon(x.remaining_qty <= 0 ? 'alert' : 'box')}</span><span>${clean(x.name)}</span><b style="color:${x.remaining_qty <= 0 ? 'var(--bad)' : 'var(--warn)'}">${x.remaining_qty <= 0 ? 'Habis' : `Sisa ${x.remaining_qty}`}</b></div>`)}</div>` : html`<p class="muted">Semua menu masih punya lebih dari 5 porsi.</p>`}</div></section>
        </div>
      </div>`);
    if (firstDraw) countAll(body); else $$('[data-count]', body).forEach((el) => { el.textContent = el.dataset.money !== undefined ? money(el.dataset.count) : int(el.dataset.count); });
    growBars(body); firstDraw = false;
  };
  const load = async () => { try { draw(await api.get('merchant/dashboard')); } catch (e) { mount(body, errorBox(e)); } };
  const off = on(root, 'click', '[data-act="retry"]', load);
  await load();
  const stop = poll(load, 20000);
  return () => { stop(); off(); };
}

/* ---------------------------------------------------------------- /kelola/menu */
export async function menu(ctx) {
  const { root, title } = ctx;
  title('Menu tenant');
  let rows = []; let cats = [];
  mount(root, html`<div class="page">
    ${phead({ title: 'Menu', text: 'Menu aktif tampil di katalog pelanggan. Stok harian diatur di halaman Stok.', acts: html`<button class="btn btn--primary" type="button" data-act="new">${icon('plus')}Tambah menu</button>` })}
    <div data-body>${skeleton(3, 120)}</div>
  </div>`);
  const body = $('[data-body]', root);
  const draw = () => {
    if (!rows.length) return mount(body, empty('bowl', 'Belum ada menu', 'Tambahkan menu pertama, lengkap dengan foto dan waktu masaknya.', html`<button class="btn btn--primary" type="button" data-act="new">${icon('plus')}Tambah menu</button>`));
    mount(body, html`<div class="menus stagger">${rows.map((m, i) => {
      const c = cats.find((x) => Number(x.id) === Number(m.category_id));
      return html`<article class="card dish ${Number(m.is_active) ? '' : 'is-out'}" ${stagger(i)}>
        <div class="dish__pic">${dishImg({ ...m, category_name: c?.name }, 500, clean(m.name))}<span class="dish__tag">${Number(m.is_active) ? '' : html`<span class="chip">Nonaktif</span>`}</span></div>
        <div class="dish__body">
          <h3 class="dish__name">${clean(m.name)}</h3>
          <span class="dish__tenant">${c?.name || 'Tanpa kategori'} · masak ±${m.prep_minutes} menit${m.default_daily_stock ? ` · stok awal ${m.default_daily_stock}` : ''}</span>
          ${m.description ? html`<p class="dish__desc">${m.description}</p>` : ''}
          <div class="dish__foot"><span class="dish__price">${money(m.price)}</span><span class="sp"></span>
            <label class="switch" title="${Number(m.is_active) ? 'Aktif' : 'Nonaktif'}"><input type="checkbox" data-act="toggle" data-id="${m.id}" ${Number(m.is_active) ? 'checked' : ''} aria-label="Aktifkan ${clean(m.name)}"><span></span></label>
            <button class="btn btn--ghost btn--icon btn--sm" type="button" data-act="edit" data-id="${m.id}" aria-label="Ubah ${clean(m.name)}">${icon('edit')}</button>
            <button class="btn btn--ghost btn--icon btn--sm" type="button" data-act="archive" data-id="${m.id}" aria-label="Arsipkan ${clean(m.name)}">${icon('archive')}</button>
          </div>
        </div>
      </article>`;
    })}</div>`);
  };
  const load = async () => {
    try { const [r, cat] = await Promise.all([api.get('merchant/menus'), loadCatalog(true)]); rows = r || []; cats = cat.categories || []; draw(); }
    catch (e) { mount(body, errorBox(e)); }
  };
  const editor = (m = null) => {
    const md = modal({
      title: m ? `Ubah ${clean(m.name)}` : 'Tambah menu', wide: true,
      body: html`<form class="form-grid" data-menu-form novalidate>
        <label class="photo-drop full" data-drop>${m?.photo ? html`<img src="${apiUrl(m.photo)}" alt="">` : ''}<span>${icon('image')}</span><span>Tarik foto ke sini atau pilih file · JPG, PNG, WEBP, maks 2 MB</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" aria-label="Foto menu"></label>
        <div class="field full"><label for="m-name">Nama menu</label><input class="input" id="m-name" name="name" required maxlength="120" value="${m?.name || ''}" autofocus></div>
        <div class="field"><label for="m-cat">Kategori</label><select class="select" id="m-cat" name="category_id" required>${cats.map((c) => html`<option value="${c.id}" ${Number(m?.category_id) === Number(c.id) ? 'selected' : ''}>${c.name}</option>`)}</select></div>
        <div class="field"><label for="m-price">Harga (Rp)</label><input class="input num" id="m-price" name="price" type="number" min="0" step="500" required value="${m ? Number(m.price) : ''}"></div>
        <div class="field"><label for="m-prep">Waktu masak (menit)</label><input class="input num" id="m-prep" name="prep_minutes" type="number" min="1" max="180" value="${m?.prep_minutes || 10}"></div>
        <div class="field"><label for="m-stock">Stok awal tiap hari</label><input class="input num" id="m-stock" name="default_daily_stock" type="number" min="0" value="${m?.default_daily_stock ?? ''}" placeholder="Kosong: atur manual"></div>
        <div class="field full"><label for="m-desc">Deskripsi</label><textarea class="textarea" id="m-desc" name="description" maxlength="2000" placeholder="Isi porsi, level pedas, pilihan tambahan">${m?.description || ''}</textarea></div>
        <label class="check full"><span class="switch"><input type="checkbox" name="is_active" ${!m || Number(m.is_active) ? 'checked' : ''}><span></span></span>Tampilkan di katalog pelanggan</label>
      </form>`,
      foot: html`<button class="btn btn--ghost" type="button" data-close>Batal</button><button class="btn btn--primary" type="button" data-save><span>${m ? 'Simpan perubahan' : 'Tambah menu'}</span></button>`,
    });
    const form = $('[data-menu-form]', md.el); const drop = $('[data-drop]', md.el); const file = form.photo;
    const preview = () => { const f = file.files[0]; if (!f) return; if (f.size > 2 * 1024 * 1024) { toast('Foto terlalu besar', { text: 'Maksimal 2 MB.', type: 'bad' }); file.value = ''; return; } let img = drop.querySelector('img'); if (!img) { img = document.createElement('img'); drop.prepend(img); } img.src = URL.createObjectURL(f); img.alt = ''; };
    file.addEventListener('change', preview);
    ['dragenter', 'dragover'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add('is-over'); }));
    ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, () => drop.classList.remove('is-over')));
    $('[data-save]', md.el).onclick = (e) => busy(e.currentTarget, async () => {
      const d = formData(form);
      const errs = {};
      if (!d.name || d.name.length < 2) errs.name = 'Nama minimal 2 karakter';
      if (d.price === '' || Number(d.price) < 0) errs.price = 'Harga wajib diisi';
      if (Object.keys(errs).length) return fieldErrors(form, errs);
      const payload = { name: d.name, category_id: Number(d.category_id), price: Number(d.price), prep_minutes: Number(d.prep_minutes || 10), description: d.description || '', is_active: form.is_active.checked ? 1 : 0 };
      if (d.default_daily_stock !== '') payload.default_daily_stock = Number(d.default_daily_stock);
      try {
        if (file.files[0] || !m) {
          const fd = new FormData();
          Object.entries(payload).forEach(([k, v]) => fd.append(k, v));
          if (file.files[0]) fd.append('photo', file.files[0]);
          if (m) fd.append('_method', 'PUT');
          await api.form(m ? `merchant/menus/${m.id}` : 'merchant/menus', fd);
        } else await api.put(`merchant/menus/${m.id}`, payload);
        md.close(true);
        toast(m ? 'Menu diperbarui' : 'Menu ditambahkan', { text: clean(d.name) });
        await load();
      } catch (ex) { fieldErrors(form, ex.errors); toastError(ex, 'Menu belum tersimpan'); }
    });
  };
  const offs = [
    on(root, 'click', '[data-act="new"]', () => editor()),
    on(root, 'click', '[data-act="edit"]', (b) => editor(rows.find((x) => String(x.id) === b.dataset.id))),
    on(root, 'change', '[data-act="toggle"]', async (i) => {
      try { await api.put(`merchant/menus/${i.dataset.id}`, { is_active: i.checked ? 1 : 0 }); toast(i.checked ? 'Menu ditampilkan' : 'Menu disembunyikan', { text: 'Katalog pelanggan ikut berubah.' }); await load(); }
      catch (e) { i.checked = !i.checked; toastError(e); }
    }),
    on(root, 'click', '[data-act="archive"]', async (b) => {
      const m = rows.find((x) => String(x.id) === b.dataset.id);
      if (!(await confirmBox({ title: `Arsipkan ${clean(m.name)}?`, text: 'Menu hilang dari katalog dan daftar ini. Riwayat pesanan tetap tersimpan.', ok: 'Arsipkan', danger: true }))) return;
      try { await api.post(`merchant/menus/${m.id}/archive`); toast('Menu diarsipkan'); await load(); } catch (e) { toastError(e); }
    }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- /kelola/staf */
export async function staf(ctx) {
  const { root, title } = ctx;
  title('Staf');
  let rows = [];
  mount(root, html`<div class="page page--mid">
    ${phead({ title: 'Staf', text: 'Staf bisa memakai papan dapur, kasir, serah pesanan, stok dan refund tunai.', acts: html`<button class="btn btn--primary" type="button" data-act="new">${icon('plus')}Tambah staf</button>` })}
    <div data-body>${skeleton(3, 72)}</div>
  </div>`);
  const body = $('[data-body]', root);
  const draw = () => {
    if (!rows.length) return mount(body, empty('users', 'Belum ada staf', 'Buat akun untuk staf dapur atau kasir.', html`<button class="btn btn--primary" type="button" data-act="new">${icon('plus')}Tambah staf</button>`));
    mount(body, html`<section class="card enter"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Staf</th><th>Ponsel</th><th>Status</th><th>Bergabung</th><th class="r">Aksi</th></tr></thead>
      <tbody>${rows.map((s) => html`<tr><td><div class="cell-main">${avatar(s.name)}<div><b>${clean(s.name)}</b><small>${s.email}</small></div></div></td><td>${s.phone || '-'}</td><td>${chip(Number(s.is_active) ? 'ACTIVE' : 'ARCHIVED')}</td><td><small>${ago(s.created_at)}</small></td>
        <td><div class="acts"><button class="btn btn--sm btn--danger" type="button" data-act="remove" data-id="${s.user_id}"><span>Lepas</span></button></div></td></tr>`)}</tbody></table></div></section>`);
  };
  const load = async () => { try { rows = await api.get('merchant/staff') || []; draw(); } catch (e) { mount(body, errorBox(e)); } };
  const offs = [
    on(root, 'click', '[data-act="new"]', () => {
      const md = modal({
        title: 'Tambah staf',
        body: html`<form class="stack" data-f novalidate>
          <div class="field"><label for="s-name">Nama</label><input class="input" id="s-name" name="name" required autofocus></div>
          <div class="field"><label for="s-email">Email untuk masuk</label><input class="input" id="s-email" name="email" type="email" required></div>
          <div class="field"><label for="s-phone">Nomor ponsel</label><input class="input" id="s-phone" name="phone" type="tel"></div>
          <div class="field"><label for="s-pw">Kata sandi awal</label><input class="input" id="s-pw" name="password" type="text" minlength="8" required><span class="field__hint">Minimal 8 karakter. Bagikan ke staf secara langsung.</span></div>
        </form>`,
        foot: html`<button class="btn btn--ghost" type="button" data-close>Batal</button><button class="btn btn--primary" type="button" data-save><span>Buat akun staf</span></button>`,
      });
      const form = $('[data-f]', md.el);
      $('[data-save]', md.el).onclick = (e) => busy(e.currentTarget, async () => {
        try { await api.post('merchant/staff', formData(form)); md.close(true); toast('Staf ditambahkan', { text: 'Akun staf siap dipakai.' }); await load(); }
        catch (ex) { fieldErrors(form, ex.errors); toastError(ex, 'Staf belum ditambahkan'); }
      });
    }),
    on(root, 'click', '[data-act="remove"]', async (b) => {
      const s = rows.find((x) => String(x.user_id) === b.dataset.id);
      if (!(await confirmBox({ title: `Lepas ${clean(s.name)}?`, text: 'Akun ini tidak bisa lagi membuka papan dapur tenantmu.', ok: 'Lepas staf', danger: true }))) return;
      await busy(b, async () => { try { await api.del(`merchant/staff/${s.user_id}`); toast('Staf dilepas'); await load(); } catch (e) { toastError(e); } });
    }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- /kelola/profil */
const DAYS = [[1, 'Senin'], [2, 'Selasa'], [3, 'Rabu'], [4, 'Kamis'], [5, 'Jumat'], [6, 'Sabtu'], [0, 'Minggu']];
export async function profil(ctx) {
  const { root, title } = ctx;
  title('Profil & jam buka');
  mount(root, html`<div class="page page--mid">${phead({ title: 'Profil & jam buka', text: 'Nama, kios dan jam buka tampil di katalog pelanggan.' })}<div data-body>${skeleton(2, 200)}</div></div>`);
  const body = $('[data-body]', root);
  let data;
  const draw = () => {
    const m = data.merchant; const hours = Object.fromEntries((data.hours || []).map((h) => [Number(h.day_of_week), h]));
    mount(body, html`<div class="stack">
      <section class="card enter"><div class="card__head"><h3>Profil tenant</h3></div><form class="card__body form-grid" data-profile novalidate>
        <div class="field"><label for="p-name">Nama tenant</label><input class="input" id="p-name" name="name" value="${m.name}" required maxlength="120"></div>
        <div class="field"><label for="p-stall">Nomor kios</label><input class="input" id="p-stall" name="stall_number" value="${m.stall_number || ''}" maxlength="30" placeholder="Kios A-01"></div>
        <div class="field full"><label for="p-desc">Deskripsi</label><textarea class="textarea" id="p-desc" name="description" maxlength="2000" placeholder="Menu andalan, kekhasan, catatan untuk pelanggan">${m.description || ''}</textarea></div>
        <div class="full row"><label class="check"><span class="switch"><input type="checkbox" data-open ${Number(m.is_open) ? 'checked' : ''}><span></span></span>Menerima pesanan sekarang</label><span class="sp"></span><button class="btn btn--primary" type="submit"><span>Simpan profil</span></button></div>
      </form></section>
      <section class="card enter" style="animation-delay:.06s"><div class="card__head"><h3>Jam buka</h3><span class="sp"></span><button class="btn btn--sm btn--ghost" type="button" data-act="copy">Samakan dengan Senin</button></div>
        <form class="card__body stack" data-hours novalidate>
          <div class="hours-edit">${DAYS.map(([d, label]) => {
            const h = hours[d];
            return html`<div class="hours-edit__row ${h ? '' : 'is-off'}" data-day="${d}"><b>${label}</b><span class="switch"><input type="checkbox" data-on ${h ? 'checked' : ''} aria-label="Buka hari ${label}"><span></span></span>
              <input class="input input--sm" type="time" name="open_${d}" value="${h ? h.open_time.slice(0, 5) : '08:00'}" aria-label="Jam buka ${label}"><input class="input input--sm" type="time" name="close_${d}" value="${h ? h.close_time.slice(0, 5) : '15:00'}" aria-label="Jam tutup ${label}"></div>`;
          })}</div>
          <div class="row"><span class="muted" style="font-size:13px">Pelanggan hanya bisa memesan di dalam jam buka dan saat tenant menerima pesanan.</span><span class="sp"></span><button class="btn btn--primary" type="submit"><span>Simpan jam buka</span></button></div>
        </form></section>
    </div>`);
  };
  const load = async () => { try { data = await api.get('merchant/profile'); draw(); } catch (e) { mount(body, errorBox(e)); } };
  const offs = [
    on(root, 'submit', '[data-profile]', async (f, e) => {
      e.preventDefault();
      await busy(f.querySelector('[type="submit"]'), async () => {
        try {
          const res = await api.put('merchant/profile', formData(f));
          if (state.user?.merchant) Object.assign(state.user.merchant, { name: res?.name || f.name.value, stall_number: res?.stall_number ?? f.stall_number.value });
          $('.side__tenant b') && ($('.side__tenant b').textContent = clean(f.name.value));
          toast('Profil disimpan');
        } catch (ex) { fieldErrors(f, ex.errors); toastError(ex, 'Profil belum tersimpan'); }
      });
    }),
    on(root, 'change', '[data-open]', async (i) => {
      try {
        await api.post('merchant/open', { is_open: i.checked });
        if (state.user?.merchant) state.user.merchant.is_open = i.checked ? 1 : 0;
        const s = $('[data-act="open"]'); if (s) s.checked = i.checked;
        const lab = $('[data-open-label]'); if (lab) lab.textContent = i.checked ? 'Menerima pesanan' : 'Tutup sementara';
        toast(i.checked ? 'Tenant dibuka' : 'Tenant ditutup sementara');
      } catch (e) { i.checked = !i.checked; toastError(e); }
    }),
    on(root, 'change', '[data-on]', (i) => i.closest('.hours-edit__row').classList.toggle('is-off', !i.checked)),
    on(root, 'click', '[data-act="copy"]', () => {
      const f = $('[data-hours]', root); const o = f.open_1.value; const c = f.close_1.value; const onMon = $('[data-day="1"] [data-on]', root).checked;
      DAYS.forEach(([d]) => { if (d === 0) return; f[`open_${d}`].value = o; f[`close_${d}`].value = c; const t = $(`[data-day="${d}"] [data-on]`, root); t.checked = onMon; t.closest('.hours-edit__row').classList.toggle('is-off', !onMon); });
      toast('Jam Selasa sampai Sabtu disamakan', { type: 'info', ms: 2200 });
    }),
    on(root, 'submit', '[data-hours]', async (f, e) => {
      e.preventDefault();
      const hours = [];
      for (const [d, label] of DAYS) {
        if (!$(`[data-day="${d}"] [data-on]`, root).checked) continue;
        const o = f[`open_${d}`].value; const c = f[`close_${d}`].value;
        if (!o || !c || o >= c) { toast(`Jam ${label} belum benar`, { text: 'Jam tutup harus setelah jam buka.', type: 'bad' }); f[`close_${d}`].focus(); return; }
        hours.push({ day_of_week: d, open_time: `${o}:00`, close_time: `${c}:00` });
      }
      await busy(f.querySelector('[type="submit"]'), async () => {
        try { const res = await api.put('merchant/hours', { hours }); data.hours = res; toast('Jam buka disimpan', { text: `${hours.length} hari buka dalam seminggu.` }); }
        catch (ex) { toastError(ex, 'Jam buka belum tersimpan'); }
      });
    }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- /kelola/laporan */
export const laporan = (ctx) => reportsPage(ctx, { base: 'merchant/reports' });
export { dateTime };
