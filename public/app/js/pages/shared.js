// Screens shared by tenant owners and the Super Admin: refunds and reports.
import { api, download } from '../api.js';
import {
  html, icon, mount, on, $, $$, money, int, toast, toastError, promptBox, confirmBox, empty, skeleton, errorBox, stagger, busy,
  chip, dateTime, phead, todayWib, clean, countAll,
} from '../ui.js';

/* ---------------------------------------------------------------- refunds */
const REASON = { REJECTED: 'Ditolak dapur', CANCELLED: 'Dibatalkan', LATE_PAYMENT: 'Bayar terlambat', EXPIRED: 'Kedaluwarsa' };
export async function refundsPage(ctx, { base, title: t, text }) {
  const { root, title } = ctx;
  title(t);
  let rows = []; let filter = 'PENDING';
  mount(root, html`<div class="page">
    ${phead({ title: t, text, acts: html`<div class="segment" role="tablist" aria-label="Saring refund">
      <button type="button" class="is-on" data-f="PENDING">Menunggu</button><button type="button" data-f="FAILED">Gagal</button><button type="button" data-f="REFUNDED">Selesai</button><button type="button" data-f="">Semua</button></div>` })}
    <div data-body>${skeleton(4, 64)}</div>
  </div>`);
  const body = $('[data-body]', root);
  const draw = () => {
    const list = rows.filter((r) => !filter || r.status === filter);
    if (!list.length) return mount(body, empty('undo', filter === 'PENDING' ? 'Tidak ada refund yang menunggu' : 'Belum ada refund di sini', 'Refund dibuat otomatis saat pesanan yang sudah dibayar ditolak atau batal.'));
    mount(body, html`<section class="card enter"><div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Pesanan</th><th>Alasan</th><th class="num">Nominal</th><th>Status</th><th>Percobaan</th><th>Diperbarui</th><th class="r">Aksi</th></tr></thead>
      <tbody>${list.map((r) => html`<tr>
        <td><b class="mono">${r.order_code}</b><br><small class="muted">${r.payment_method === 'CASH' ? 'Tunai' : 'Online'}${r.refund_reference ? html` · <span class="mono">${r.refund_reference}</span>` : ''}</small></td>
        <td>${REASON[r.reason_type] || r.reason_type}${r.reason_note ? html`<br><small class="muted">${r.reason_note}</small>` : ''}${r.failure_reason ? html`<br><small style="color:var(--bad)">Gagal: ${r.failure_reason}</small>` : ''}</td>
        <td class="num"><b>${money(r.amount)}</b></td>
        <td>${chip(r.status)}</td>
        <td class="num">${int(r.attempt_count)}×</td>
        <td><small>${dateTime(r.processed_at || r.updated_at || r.created_at)}</small></td>
        <td><div class="acts">
          ${r.status === 'PENDING' ? html`<button class="btn btn--sm btn--danger" type="button" data-act="fail" data-id="${r.id}"><span>Gagal</span></button><button class="btn btn--sm btn--primary" type="button" data-act="process" data-id="${r.id}"><span>${icon('check')}Sudah dikembalikan</span></button>` : ''}
          ${r.status === 'FAILED' ? html`<button class="btn btn--sm btn--tonal" type="button" data-act="retry-refund" data-id="${r.id}"><span>${icon('refresh')}Coba lagi</span></button>` : ''}
        </div></td>
      </tr>`)}</tbody></table></div></section>`);
  };
  const load = async () => { try { rows = await api.get(base) || []; draw(); } catch (e) { mount(body, errorBox(e)); } };
  const run = (b, path, payload, msg) => busy(b, async () => { try { await api.post(path, payload); toast(msg[0], { text: msg[1] }); } catch (e) { toastError(e); } await load(); });
  const offs = [
    on(root, 'click', '[data-f]', (b) => { filter = b.dataset.f; $$('[data-f]', root).forEach((x) => x.classList.toggle('is-on', x === b)); draw(); }),
    on(root, 'click', '[data-act="process"]', async (b) => {
      const r = rows.find((x) => String(x.id) === b.dataset.id);
      if (!(await confirmBox({ title: `Refund ${money(r.amount)} selesai?`, text: `Tandai refund pesanan ${r.order_code} sudah dikembalikan ke pelanggan.`, ok: 'Tandai selesai' }))) return;
      run(b, `${base}/${r.id}/process`, {}, ['Refund selesai', `${r.order_code} ditandai sudah dikembalikan.`]);
    }),
    on(root, 'click', '[data-act="fail"]', async (b) => {
      const reason = await promptBox({ title: 'Tandai refund gagal', label: 'Alasan gagal', presets: ['Pelanggan tidak bisa dihubungi', 'Rekening tujuan ditolak'], ok: 'Tandai gagal', danger: true });
      if (reason) run(b, `${base}/${b.dataset.id}/fail`, { reason }, ['Refund ditandai gagal', 'Kamu bisa mencobanya lagi nanti.']);
    }),
    on(root, 'click', '[data-act="retry-refund"]', (b) => run(b, `${base}/${b.dataset.id}/retry`, {}, ['Refund dicoba lagi', 'Statusnya kembali menunggu.'])),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- reports */
const TYPES = [
  ['sales_by_tenant', 'Penjualan per tenant', 'range', true],
  ['sales_by_menu', 'Penjualan per menu', 'range'],
  ['payments', 'Transaksi pembayaran', 'range'],
  ['unfulfilled_orders', 'Pesanan tidak terpenuhi', 'range'],
  ['refunds', 'Refund', 'range'],
  ['daily_inventory', 'Stok harian', 'date'],
];
const SUMMARY = {
  total_orders: 'Pesanan', total_portions: 'Porsi', total_revenue: 'Pendapatan', total_amount: 'Nominal', total_transactions: 'Transaksi',
  total_refunds: 'Refund', total_count: 'Jumlah', count: 'Jumlah', total_paid: 'Dibayar', total_refunded: 'Dikembalikan', total_daily_stock: 'Stok',
  total_sold: 'Terjual', total_waste: 'Terbuang', total_remaining: 'Sisa', total_menus: 'Menu',
};
const isMoney = (k) => /revenue|amount|paid|refunded|subtotal|fee|total$/.test(k) && !/orders|portions|count|transactions|menus|sold|waste|remaining|stock|refunds$/.test(k);
export async function reportsPage(ctx, { base, admin = false }) {
  const { root, title } = ctx;
  title('Laporan');
  const firstOfMonth = todayWib().slice(0, 8) + '01';
  let type = ctx.query.get('jenis') || (admin ? 'sales_by_tenant' : 'sales_by_menu');
  let merchants = [];
  if (admin) { try { merchants = await api.get('admin/merchants'); } catch { merchants = []; } }
  const types = TYPES.filter(([k, , , adminOnly]) => !adminOnly || admin);
  mount(root, html`<div class="page">
    ${phead({ title: 'Laporan', text: 'Lihat di layar, lalu unduh sebagai CSV untuk spreadsheet atau PDF untuk dicetak.' })}
    <section class="card card--pad enter" style="margin-bottom:16px">
      <form class="stack" data-form>
        <div class="chips" role="radiogroup" aria-label="Jenis laporan">${types.map(([k, l]) => html`<button class="fchip ${k === type ? 'is-on' : ''}" type="button" data-type="${k}" role="radio" aria-checked="${k === type}">${l}</button>`)}</div>
        <div class="row" style="align-items:flex-end;gap:12px">
          <div class="field" data-range><label for="r-from">Dari</label><input class="input" id="r-from" type="date" name="from" value="${firstOfMonth}"></div>
          <div class="field" data-range><label for="r-to">Sampai</label><input class="input" id="r-to" type="date" name="to" value="${todayWib()}"></div>
          <div class="field" data-date hidden><label for="r-date">Tanggal</label><input class="input" id="r-date" type="date" name="date" value="${todayWib()}"></div>
          <div class="field" data-only="payments" hidden><label for="r-method">Metode</label><select class="select" id="r-method" name="method"><option value="">Semua</option><option value="SIMULATOR">Online</option><option value="CASH">Tunai</option></select></div>
          <div class="field" data-only="payments,refunds" hidden><label for="r-status">Status</label><select class="select" id="r-status" name="status"><option value="">Semua</option><option value="PAID">Dibayar</option><option value="PENDING">Menunggu</option><option value="FAILED">Gagal</option><option value="REFUNDED">Dikembalikan</option><option value="REFUND_PENDING">Refund menunggu</option></select></div>
          ${admin ? html`<div class="field"><label for="r-m">Tenant</label><select class="select" id="r-m" name="merchant_id"><option value="">Semua tenant</option>${merchants.map((m) => html`<option value="${m.id}">${clean(m.name)}</option>`)}</select></div>` : ''}
          <span class="sp"></span>
          <button class="btn btn--primary" type="submit"><span>${icon('chart')}Tampilkan</span></button>
          <button class="btn" type="button" data-dl="csv"><span>${icon('download')}CSV</span></button>
          <button class="btn" type="button" data-dl="pdf"><span>${icon('download')}PDF</span></button>
        </div>
      </form>
    </section>
    <div data-body></div>
  </div>`);
  const form = $('[data-form]', root); const body = $('[data-body]', root);
  const sync = () => {
    const kind = TYPES.find(([k]) => k === type)?.[2];
    $$('[data-range]', root).forEach((el) => { el.hidden = kind !== 'range'; });
    $('[data-date]', root).hidden = kind !== 'date';
    $$('[data-only]', root).forEach((el) => { el.hidden = !el.dataset.only.split(',').includes(type); });
  };
  const params = () => {
    const fd = new FormData(form); const kind = TYPES.find(([k]) => k === type)?.[2]; const q = {};
    fd.forEach((v, k) => { if (!v) return; if (kind === 'range' && k === 'date') return; if (kind === 'date' && (k === 'from' || k === 'to')) return; if ((k === 'method' && type !== 'payments') || (k === 'status' && !['payments', 'refunds'].includes(type))) return; q[k] = v; });
    return q;
  };
  const show = async () => {
    mount(body, skeleton(5, 48));
    try {
      const r = await api.get(`${base}/${type}`, { ...params(), format: 'json' });
      const sum = Object.entries(r.summary || {});
      mount(body, html`
        ${sum.length ? html`<div class="stats stagger">${sum.map(([k, v], i) => html`<div class="card stat ${i === sum.length - 1 ? 'stat--accent' : ''}" ${stagger(i)}><small>${SUMMARY[k] || k.replace(/_/g, ' ')}</small><b ${isNaN(Number(v)) ? '' : `data-count="${Number(v)}"`} ${isMoney(k) ? 'data-money' : ''}>${isNaN(Number(v)) ? v : '0'}</b></div>`)}</div>` : ''}
        <section class="card enter"><div class="card__head"><h3>${r.title}</h3><span class="sp"></span><span class="muted" style="font-size:13px">${(r.rows || []).length} baris</span></div>
          ${(r.rows || []).length ? html`<div class="tbl-wrap" style="max-height:560px"><table class="tbl"><thead><tr>${r.headers.map((h) => html`<th>${h}</th>`)}</tr></thead>
            <tbody>${r.rows.map((row) => html`<tr>${Object.entries(row).map(([k, v]) => {
              const n = typeof v === 'number' || (/^-?\d+(\.\d+)?$/.test(String(v ?? '')) && !/code|reference|referensi/i.test(k));
              return html`<td class="${n ? 'num' : ''}">${n && /amount|revenue|total|subtotal|fee|nominal|price/i.test(k) ? money(v) : n ? int(v) : (STATUS_TXT[v] || clean(v ?? '-'))}</td>`;
            })}</tr>`)}</tbody></table></div>` : html`<div class="card__body">${empty('file', 'Tidak ada data', 'Coba rentang tanggal lain.')}</div>`}
        </section>`);
      countAll(body);
    } catch (e) { mount(body, errorBox(e, false)); }
  };
  const STATUS_TXT = {};
  const offs = [
    on(root, 'click', '[data-type]', (b) => {
      type = b.dataset.type;
      $$('[data-type]', root).forEach((x) => { x.classList.toggle('is-on', x === b); x.setAttribute('aria-checked', x === b); });
      const u = new URL(location.href); u.searchParams.set('jenis', type); history.replaceState({}, '', u);
      sync(); show();
    }),
    on(root, 'click', '[data-dl]', (b) => busy(b, async () => {
      try { await download(`${base}/${type}`, { ...params(), format: b.dataset.dl }, `${type}.${b.dataset.dl}`); toast('Laporan diunduh', { text: `${type}.${b.dataset.dl}` }); }
      catch (e) { toastError(e, 'Unduhan gagal'); }
    })),
  ];
  form.addEventListener('submit', (e) => { e.preventDefault(); show(); });
  sync(); show();
  return () => offs.forEach((f) => f());
}
