// Customer pages: cart and checkout, order list, the live order screen.
import { api, apiUrl, url } from '../api.js';
import {
  html, icon, mount, on, $, $$, money, toast, toastError, confirmBox, dishImg, dishPhoto, clean, initials, empty, skeleton,
  errorBox, stagger, busy, chip, time, ago, dateTime, mmss, toDate, confetti, poll, statusLabel, phead,
} from '../ui.js';
import { state, sub, loadCatalog, loadCart, cartLines, cartCount, cartTotal, cartUpdate, cartRemove, cartClear, tenantById } from '../store.js';

const ACTIVE = ['PENDING_PAYMENT', 'PENDING_CASH_CONFIRMATION', 'PAID', 'PROCESSING', 'READY'];
const tenantPic = (t) => {
  const first = state.catalog?.menus.find((m) => Number(m.merchant_id) === Number(t?.id));
  const src = t?.logo ? apiUrl(t.logo) : dishPhoto(first, 128);
  return src ? html`<img src="${src}" alt="" loading="lazy">` : initials(clean(t?.name));
};

/* ---------------------------------------------------------------- /keranjang */
export async function keranjang(ctx) {
  const { root, title, nav } = ctx;
  title('Keranjang');
  mount(root, html`<div class="page">${phead({ title: 'Keranjang', text: 'Satu keranjang berisi menu dari satu tenant.' })}<div data-body>${skeleton(3, 96)}</div></div>`);
  const body = $('[data-body]', root);
  let method = 'ONLINE';
  const timers = new Map();
  const load = async () => {
    try { await Promise.all([loadCatalog(true), loadCart()]); draw(); } catch (e) { mount(body, errorBox(e)); }
  };
  const draw = () => {
    const lines = cartLines();
    if (!lines.length) {
      mount(body, empty('cart', 'Keranjang masih kosong', 'Pilih menu dari tenant kantin, lalu kembali ke sini untuk membayar.', html`<a class="btn btn--primary" href="menu">${icon('bowl')}Lihat menu</a>`));
      return;
    }
    const t = tenantById(state.cart.merchant_id);
    const open = t ? Boolean(t.currently_open) : true;
    const missing = lines.some((l) => !l.menu || l.menu.is_sold_out);
    mount(body, html`<div class="cart">
      <section class="card enter">
        <div class="card__head">
          <span class="thumb">${tenantPic(t)}</span>
          <div><h2>${clean(t?.name) || 'Tenant'}</h2><small class="muted">${t?.stall_number || ''}</small></div>
          <span class="sp"></span>
          ${open ? html`<span class="chip chip--ok">Buka</span>` : html`<span class="chip chip--bad">Tutup</span>`}
        </div>
        <div class="stagger">${lines.map((l, i) => html`<div class="line" data-line="${l.menu_id}" ${stagger(i)}>
          <span class="line__pic">${dishImg(l.menu || { name: '?' }, 128)}</span>
          <div><div class="line__name">${l.menu ? clean(l.menu.name) : 'Menu tidak tersedia'}</div><div class="line__price">${l.menu ? `${money(l.price)} · masak ±${l.menu.prep_minutes || 10} menit` : 'Hapus item ini untuk lanjut'}</div>
            ${l.menu?.is_sold_out ? html`<span class="chip chip--bad" style="margin-top:6px">Habis hari ini</span>` : ''}</div>
          <div class="line__total">${money(l.total)}</div>
          <div class="line__ctl">
            <div class="qty" role="group" aria-label="Jumlah">
              <button type="button" data-act="dec" data-id="${l.menu_id}" aria-label="Kurangi">${icon(l.quantity === 1 ? 'trash' : 'minus')}</button>
              <output>${l.quantity}</output>
              <button type="button" data-act="inc" data-id="${l.menu_id}" aria-label="Tambah" ${!l.menu || l.quantity >= Math.min(state.maxQty, l.menu.remaining_qty) ? 'disabled' : ''}>${icon('plus')}</button>
            </div>
          </div>
          <div class="line__note"><input class="input" data-note="${l.menu_id}" maxlength="100" placeholder="Catatan untuk dapur (opsional)" value="${l.note || ''}" aria-label="Catatan untuk ${l.menu ? clean(l.menu.name) : 'menu'}"></div>
        </div>`)}</div>
        <div class="card__head" style="border-top:1px solid var(--line);border-bottom:0"><a class="link" href="${t ? `kios/${t.slug}` : 'menu'}">${icon('plus')} Tambah menu lain</a><span class="sp"></span><button class="btn btn--ghost btn--sm" type="button" data-act="clear">${icon('trash')}Kosongkan</button></div>
      </section>
      <aside class="card card--pad sum enter" style="animation-delay:.08s">
        <div class="stack">
          <h2 style="font-size:18px">Ringkasan</h2>
          <div class="sum__rows">
            <div class="sum__row"><span>Subtotal (${cartCount()} porsi)</span><b>${money(cartTotal())}</b></div>
            <div class="sum__row muted"><span>Biaya layanan</span><span>dihitung saat pesan</span></div>
            <div class="sum__row sum__total"><span>Perkiraan total</span><b>${money(cartTotal())}</b></div>
          </div>
          <div class="stack-sm"><span class="label">Cara bayar</span>
            <div class="rcards" role="radiogroup">
              <label class="rcard"><input type="radio" name="pm" value="ONLINE" ${method === 'ONLINE' ? 'checked' : ''}><span class="rcard__dot"></span><b>Bayar online</b><small>QRIS, Virtual Account, atau e-Wallet · selesaikan dalam 15 menit</small><span class="rcard__side">${icon('card')}</span></label>
              <label class="rcard"><input type="radio" name="pm" value="CASH" ${method === 'CASH' ? 'checked' : ''}><span class="rcard__dot"></span><b>Tunai di kasir</b><small>Tunjukkan kode pesanan ke kasir tenant</small><span class="rcard__side">${icon('cash')}</span></label>
            </div>
          </div>
          ${!open ? html`<div class="notice notice--warn">${icon('clock')}<span>Tenant sedang tutup. Pesanan bisa dibuat saat tenant buka lagi.</span></div>` : ''}
          ${missing ? html`<div class="notice notice--warn">${icon('alert')}<span>Ada menu yang habis atau tidak tersedia. Hapus dulu untuk lanjut.</span></div>` : ''}
          <button class="btn btn--primary btn--lg btn--block" type="button" data-act="checkout" ${!open || missing ? 'disabled' : ''}><span>Buat pesanan · ${money(cartTotal())}</span></button>
          <p class="muted" style="font-size:13px;text-align:center">Porsi kamu disimpan setelah pesanan dibuat.</p>
        </div>
      </aside>
    </div>`);
  };
  const offs = [
    sub('cart', () => { if (!$('[data-note]:focus', root)) draw(); }),
    on(root, 'change', 'input[name="pm"]', (r) => { method = r.value; }),
    on(root, 'click', '[data-act="inc"],[data-act="dec"]', async (b) => {
      const id = Number(b.dataset.id); const l = cartLines().find((x) => Number(x.menu_id) === id); if (!l) return;
      try {
        if (b.dataset.act === 'inc') await cartUpdate(id, l.quantity + 1);
        else if (l.quantity <= 1) { const row = b.closest('.line'); row?.classList.add('is-out'); await new Promise((r) => setTimeout(r, 260)); await cartRemove(id); }
        else await cartUpdate(id, l.quantity - 1);
      } catch (e) { toastError(e, 'Keranjang tidak berubah'); draw(); }
    }),
    on(root, 'input', '[data-note]', (inp) => {
      const id = Number(inp.dataset.note);
      clearTimeout(timers.get(id));
      timers.set(id, setTimeout(async () => {
        const l = cartLines().find((x) => Number(x.menu_id) === id); if (!l) return;
        try { await cartUpdate(id, l.quantity, inp.value.trim()); } catch (e) { toastError(e, 'Catatan tidak tersimpan'); }
      }, 650));
    }),
    on(root, 'click', '[data-act="clear"]', async () => {
      if (!(await confirmBox({ title: 'Kosongkan keranjang?', text: 'Semua menu di keranjang akan dihapus.', ok: 'Kosongkan', danger: true }))) return;
      try { await cartClear(); toast('Keranjang dikosongkan'); } catch (e) { toastError(e); }
    }),
    on(root, 'click', '[data-act="checkout"]', async (b) => {
      await busy(b, async () => {
        try {
          const res = await api.post('checkout', { payment_method: method });
          await loadCart();
          toast('Pesanan dibuat', { text: method === 'ONLINE' ? 'Selesaikan pembayaran dalam 15 menit.' : 'Tunjukkan kode pesanan ke kasir tenant.' });
          nav(`/pesanan/${res.order.order_code}`);
        } catch (e) { toastError(e, 'Pesanan belum dibuat'); loadCatalog(true).then(draw).catch(() => {}); }
      });
    }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  return () => { offs.forEach((f) => f()); timers.forEach((t) => clearTimeout(t)); };
}

/* ---------------------------------------------------------------- /pesanan */
export async function pesanan(ctx) {
  const { root, title } = ctx;
  title('Pesanan saya');
  let filter = 'aktif'; let rows = [];
  mount(root, html`<div class="page page--mid">
    ${phead({ title: 'Pesanan saya', text: 'Status berubah sendiri saat dapur memasak dan menandai pesananmu siap.', acts: html`<div class="segment" role="tablist" aria-label="Saring pesanan">
      <button type="button" role="tab" class="is-on" data-f="aktif">Aktif</button><button type="button" role="tab" data-f="selesai">Riwayat</button><button type="button" role="tab" data-f="semua">Semua</button></div>` })}
    <div data-body>${skeleton(4, 84)}</div>
  </div>`);
  const body = $('[data-body]', root);
  const draw = () => {
    const list = rows.filter((o) => filter === 'semua' || (filter === 'aktif' ? ACTIVE.includes(o.status) : !ACTIVE.includes(o.status)));
    if (!list.length) {
      return mount(body, filter === 'aktif'
        ? empty('receipt', 'Tidak ada pesanan aktif', 'Pesanan yang sedang dibayar, dimasak atau siap diambil muncul di sini.', html`<a class="btn btn--primary" href="menu">Pesan makanan</a>`)
        : empty('receipt', 'Belum ada riwayat', 'Pesanan yang selesai atau dibatalkan muncul di sini.'));
    }
    mount(body, html`<div class="olist stagger">${list.map((o, i) => {
      const t = tenantById(o.merchant_id);
      return html`<a class="card orow" href="pesanan/${o.order_code}" ${stagger(i)}>
        <span class="orow__pic">${tenantPic(t)}</span>
        <b>${clean(t?.name) || 'Tenant'}</b>
        <span class="orow__meta"><span class="mono">${o.order_code}</span><span>·</span><span>${ago(o.created_at)}</span><span>·</span><span>${o.payment_method === 'CASH' ? 'Tunai' : 'Online'}</span></span>
        <span class="orow__side">${chip(o.status, ['PROCESSING', 'READY'].includes(o.status))}<b>${money(o.total_amount)}</b></span>
      </a>`;
    })}</div>`);
  };
  const load = async () => {
    try { const [r] = await Promise.all([api.get('orders'), loadCatalog()]); rows = r || []; draw(); } catch (e) { mount(body, errorBox(e)); }
  };
  const stop = poll(async () => { if (rows.some((o) => ACTIVE.includes(o.status))) { rows = await api.get('orders'); draw(); } }, 10000);
  const offs = [
    on(root, 'click', '[data-f]', (b) => { filter = b.dataset.f; $$('[data-f]', root).forEach((x) => { x.classList.toggle('is-on', x === b); x.setAttribute('aria-selected', x === b); }); draw(); }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  return () => { stop(); offs.forEach((f) => f()); };
}

/* ---------------------------------------------------------------- /pesanan/:code */
const STEPS = [['Dibayar', 'paid_at'], ['Dimasak', null], ['Siap', 'ready_at'], ['Diambil', 'completed_at']];
const stepIndex = { PENDING_PAYMENT: 0, PENDING_CASH_CONFIRMATION: 0, PAID: 1, PROCESSING: 2, READY: 3, COMPLETED: 4 };
function headline(o, d, t) {
  const exp = time(o.expired_at);
  const eta = d.estimated_ready_at ? time(d.estimated_ready_at) : null;
  const pay = (d.payments || []).at(-1);
  const refunded = (d.payments || []).some((p) => ['REFUND_PENDING', 'REFUNDED'].includes(p.status));
  return {
    PENDING_PAYMENT: ['Selesaikan pembayaran', `Pesanan batal otomatis bila belum dibayar sampai pukul ${exp}.`],
    PENDING_CASH_CONFIRMATION: ['Bayar di kasir tenant', `Tunjukkan kode pesanan ke kasir ${clean(t?.name) || 'tenant'} sebelum pukul ${exp}.`],
    PAID: ['Pesanan masuk antrean dapur', eta ? `Perkiraan siap pukul ${eta}. Dapur mulai memasak sebentar lagi.` : 'Dapur mulai memasak sebentar lagi.'],
    PROCESSING: ['Pesananmu sedang dimasak', eta ? `Perkiraan siap pukul ${eta}.` : 'Sebentar lagi siap.'],
    READY: ['Pesananmu siap diambil', `Tunjukkan kode ambil di kios ${t?.stall_number || clean(t?.name) || ''}.`],
    COMPLETED: ['Selamat makan', `Pesanan diambil pukul ${time(o.completed_at)}.`],
    CANCELLED: ['Pesanan dibatalkan', refunded ? 'Pembayaranmu dikembalikan.' : 'Tidak ada pembayaran yang ditagih.'],
    EXPIRED: ['Waktu bayar habis', pay?.status === 'REFUND_PENDING' ? 'Pembayaran yang terlambat masuk akan dikembalikan.' : 'Porsinya dilepas ke stok. Kamu bisa memesan lagi.'],
    REJECTED: ['Pesanan ditolak dapur', `${o.rejected_reason ? `Alasan: ${o.rejected_reason}. ` : ''}${refunded ? 'Uangmu sedang dikembalikan.' : ''}`],
    NOT_COLLECTED: ['Pesanan tidak diambil', 'Pesanan lewat batas waktu ambil.'],
  }[o.status] || [statusLabel(o.status), ''];
}
export async function pesananDetail(ctx) {
  const { root, params, title } = ctx;
  const code = params.code;
  title(`Pesanan ${code}`);
  mount(root, html`<div class="page"><div class="sk" style="height:320px;margin-bottom:16px"></div>${skeleton(2, 140)}</div>`);
  let d = null; let sig = ''; let tick = null; let first = true; let quiet = false;
  const signature = (x) => [x.order.status, x.payments.map((p) => p.status).join(','), x.timeline.length, x.pickup?.status, x.estimated_ready_at].join('|');

  const draw = () => {
    const o = d.order; const t = tenantById(o.merchant_id);
    const [h, p] = headline(o, d, t);
    const idx = stepIndex[o.status];
    const bad = idx === undefined;
    const pay = d.payments.at(-1);
    const subtotal = Number(o.subtotal); const fee = Number(o.service_fee);
    title(`${statusLabel(o.status)} · ${code}`);
    mount(root, html`<div class="page">
      <a class="crumb enter" href="pesanan">${icon('arrowL')} Pesanan saya</a>
      <div class="order" style="margin-top:12px">
        <div class="stack">
          <section class="card ostat enter ${o.status === 'READY' ? 'is-ready' : ''} ${bad ? 'ostat--bad' : ''}" aria-live="polite">
            <div class="ostat__top">${chip(o.status, ['PROCESSING', 'READY', 'PAID'].includes(o.status))}<span class="mono muted">${o.order_code}</span><span class="sp"></span><span class="muted" style="font-size:13.5px">${clean(t?.name) || ''}${t?.stall_number ? ` · ${t.stall_number}` : ''}</span></div>
            <h2>${h}</h2>${p ? html`<p>${p}</p>` : ''}
            <div class="steps">${STEPS.map(([label, at], i) => {
              const cls = bad ? (o.paid_at && i === 0 ? 'is-done' : '') : i < idx ? 'is-done' : i === idx ? 'is-now' : '';
              const when = at && o[at] ? time(o[at]) : i === 1 && o.status === 'PROCESSING' ? 'sedang berjalan' : i === 2 && d.estimated_ready_at && idx < 3 ? `±${time(d.estimated_ready_at)}` : '';
              return html`<div class="step ${cls}"><div class="step__bar"><i></i></div><b>${label}</b><small>${when || ' '}</small></div>`;
            })}</div>
            ${o.status === 'PENDING_PAYMENT' ? (() => {
              const isXendit = pay?.method === 'XENDIT';
              return html`<div class="paybox">
                <div class="ring" data-ring><svg viewBox="0 0 84 84"><circle class="bg" cx="42" cy="42" r="36"/><circle class="fg" cx="42" cy="42" r="36" stroke-dasharray="226.2" stroke-dashoffset="0"/></svg><b data-left>--:--</b></div>
                <div><p><b>${money(o.total_amount)}</b> ${isXendit ? 'lewat Xendit (QRIS / VA / e-Wallet)' : 'lewat simulator pembayaran'}${pay ? html` · <span class="mono">${pay.payment_reference}</span>` : ''}</p>
                  ${pay?.status === 'FAILED' ? html`<p style="color:var(--bad);margin-top:4px">Percobaan ke-${pay.attempt_no} gagal${pay.failure_reason ? ` (${pay.failure_reason})` : ''}. Buat percobaan baru untuk membayar.</p>` : ''}
                  <div class="paybox__acts">
                    ${pay?.status === 'PENDING'
                      ? (isXendit && pay.payment_url
                        ? html`<a class="btn btn--primary" href="${pay.payment_url}" target="_blank" rel="noopener noreferrer">${icon('card')}Bayar lewat Xendit</a><button class="btn btn--ghost" type="button" data-act="syncpay"><span>${icon('refresh')}Cek status bayar</span></button>`
                        : html`<button class="btn btn--primary" type="button" data-act="pay"><span>${icon('card')}Bayar sekarang</span></button><button class="btn btn--ghost" type="button" data-act="fail"><span>Simulasikan gagal</span></button>`)
                      : html`<button class="btn btn--primary" type="button" data-act="retrypay"><span>${icon('refresh')}Coba bayar lagi</span></button>`}
                    <button class="btn btn--danger" type="button" data-act="cancel"><span>Batalkan</span></button>
                  </div></div>
              </div>`;
            })() : ''}
            ${o.status === 'PENDING_CASH_CONFIRMATION' ? html`<div class="paybox">
                <div class="ring" data-ring><svg viewBox="0 0 84 84"><circle class="bg" cx="42" cy="42" r="36"/><circle class="fg" cx="42" cy="42" r="36" stroke-dasharray="226.2" stroke-dashoffset="0"/></svg><b data-left>--:--</b></div>
                <div><small class="muted">Kode pesanan untuk kasir</small><div class="pick__code" style="font-size:clamp(22px,2vw + 12px,30px);letter-spacing:.06em">${o.order_code}</div>
                  <p style="margin-top:6px">Bayar <b>${money(o.total_amount)}</b> tunai. Setelah kasir mengonfirmasi, kode ambil muncul di sini.</p>
                  <div class="paybox__acts"><button class="btn btn--danger btn--sm" type="button" data-act="cancel"><span>Batalkan pesanan</span></button></div></div>
              </div>` : ''}
            ${d.pickup && ['PAID', 'PROCESSING', 'READY', 'COMPLETED'].includes(o.status) ? html`<div class="pick ${d.pickup.status === 'USED' ? 'is-used' : ''}">
                <div><small>${d.pickup.status === 'USED' ? `Kode sudah dipakai ${time(d.pickup.used_at)}` : 'Kode ambil, tunjukkan di kios'}</small>
                  <div class="pick__code" aria-label="Kode ambil ${d.pickup.code}">${[...d.pickup.code].map((c, i) => html`<span style="--i:${i}">${c}</span>`)}</div></div>
                ${d.pickup.status !== 'USED' ? html`<div class="pick__qr"><img src="${apiUrl(`orders/${encodeURIComponent(code)}/qr.svg`)}" alt="QR kode ambil ${d.pickup.code}" width="116" height="116"></div>` : ''}
              </div>` : ''}
            ${bad && t ? html`<p style="margin-top:20px"><a class="btn btn--tonal" href="kios/${t.slug}">${icon('bowl')}Pesan lagi dari ${clean(t.name)}</a></p>` : ''}
          </section>
        </div>
        <div class="stack">
          <section class="card enter" style="animation-delay:.06s">
            <div class="card__head"><h3>Isi pesanan</h3><span class="sp"></span><span class="chip chip--plain">${o.payment_method === 'CASH' ? 'Tunai' : 'Online'}</span></div>
            <div class="card__body" style="padding-top:4px"><div class="items">${d.items.map((it) => html`<div class="item"><span class="item__q">${it.quantity}×</span><span>${clean(it.menu_name)}</span><b>${money(it.line_total)}</b>${it.note ? html`<span class="item__note">${icon('note')} ${it.note}</span>` : ''}</div>`)}</div>
              <div class="sum__rows" style="margin-top:12px">
                <div class="sum__row"><span class="muted">Subtotal</span><b>${money(subtotal)}</b></div>
                ${fee ? html`<div class="sum__row"><span class="muted">Biaya layanan</span><b>${money(fee)}</b></div>` : ''}
                <div class="sum__row sum__total"><span>Total</span><b>${money(o.total_amount)}</b></div>
              </div></div>
          </section>
          <section class="card enter" style="animation-delay:.12s">
            <div class="card__head"><h3>Riwayat status</h3></div>
            <div class="card__body"><ol class="timeline">${d.timeline.map((e) => html`<li><i></i><b>${statusLabel(e.to_status)}</b><small>${dateTime(e.created_at)}${e.reason ? ` · ${e.reason}` : ''}</small></li>`)}</ol></div>
          </section>
        </div>
      </div>
    </div>`);
    startTick();
  };
  const startTick = () => {
    clearInterval(tick);
    const ring = $('[data-ring]', root); if (!ring) return;
    const end = toDate(d.order.expired_at).getTime();
    const created = toDate(d.order.created_at).getTime();
    const total = Math.max(60e3, end - created);
    const fg = ring.querySelector('.fg'); const left = ring.querySelector('[data-left]');
    const step = () => {
      const ms = end - Date.now();
      left.textContent = mmss(ms / 1000);
      fg.style.strokeDashoffset = String(226.2 * (1 - Math.max(0, ms) / total));
      ring.classList.toggle('is-low', ms < 120e3);
      if (ms <= 0) { clearInterval(tick); refresh(); }
    };
    step(); tick = setInterval(step, 1000);
  };
  const refresh = async () => {
    const next = await api.get(`orders/${encodeURIComponent(code)}`);
    const s = signature(next);
    const was = d?.order.status;
    d = next;
    if (s !== sig) {
      sig = s; draw();
      if (!first && was !== d.order.status && (!quiet || d.order.status === 'READY')) {
        if (d.order.status === 'READY') { confetti(); navigator.vibrate?.([120, 60, 120]); toast('Pesananmu siap!', { text: 'Tunjukkan kode ambil di kios.', ms: 7000 }); }
        else toast(statusLabel(d.order.status), { text: headline(d.order, d, tenantById(d.order.merchant_id))[0], type: ['CANCELLED', 'EXPIRED', 'REJECTED', 'NOT_COLLECTED'].includes(d.order.status) ? 'warn' : 'ok' });
      }
    }
    first = false;
  };
  const act = async (b, fn, okMsg) => busy(b, async () => {
    quiet = true;
    try { await fn(); if (okMsg) toast(okMsg[0], { text: okMsg[1] }); await refresh(); } catch (e) { toastError(e); await refresh().catch(() => {}); } finally { quiet = false; }
  });
  const pay = () => d.payments.at(-1);
  const offs = [
    on(root, 'click', '[data-act="pay"]', (b) => act(b, () => api.post(`pay/${pay().payment_reference}/simulate`, { action: 'PAY' }), ['Pembayaran berhasil', 'Pesanan masuk antrean dapur.'])),
    on(root, 'click', '[data-act="fail"]', (b) => act(b, () => api.post(`pay/${pay().payment_reference}/simulate`, { action: 'FAIL' }), ['Pembayaran gagal', 'Kamu bisa mencoba lagi sebelum waktunya habis.'])),
    on(root, 'click', '[data-act="syncpay"]', (b) => act(b, async () => {
      const res = await api.post(`pay/${pay().payment_reference}/sync`);
      if (res?.order?.status === 'PAID') toast('Pembayaran terkonfirmasi', { text: 'Pesanan masuk antrean dapur.' });
      else toast('Status diperbarui', { text: `Status di Xendit: ${res?.gateway_status || 'PENDING'}` });
    })),
    on(root, 'click', '[data-act="retrypay"]', (b) => act(b, () => api.post(`orders/${encodeURIComponent(code)}/payments`), ['Percobaan bayar baru dibuat', 'Lanjutkan pembayaran.'])),
    on(root, 'click', '[data-act="cancel"]', async (b) => {
      if (!(await confirmBox({ title: 'Batalkan pesanan?', text: 'Porsi yang disimpan untukmu akan dilepas ke stok.', ok: 'Batalkan pesanan', danger: true }))) return;
      act(b, () => api.post(`orders/${encodeURIComponent(code)}/cancel`), ['Pesanan dibatalkan', '']);
    }),
    on(root, 'click', '[data-act="retry"]', () => refresh().catch(() => {})),
  ];
  try {
    await loadCatalog();
    await refresh();
    const qPay = new URLSearchParams(location.search).get('payment');
    const latest = pay();
    if (qPay && d?.order?.status === 'PENDING_PAYMENT' && latest?.method === 'XENDIT' && latest?.status === 'PENDING') {
      await api.post(`pay/${latest.payment_reference}/sync`).catch(() => {});
      await refresh();
    }
  }
  catch (e) { mount(root, html`<div class="page">${errorBox(e, e.status !== 404)}<p style="margin-top:16px"><a class="link" href="pesanan">Kembali ke pesanan</a></p></div>`); }
  const stop = poll(async () => { if (d && ACTIVE.includes(d.order.status)) await refresh(); }, 4000);
  return () => { stop(); clearInterval(tick); offs.forEach((f) => f()); };
}
