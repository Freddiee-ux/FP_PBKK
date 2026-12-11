// Tenant operations (owner and staff): kitchen board, cash desk, pickup, daily stock, cash refunds.
import { api } from '../api.js';
import {
  html, icon, mount, on, $, $$, money, int, toast, toastError, promptBox, confirmBox, clean, empty, skeleton, errorBox, stagger,
  busy, chip, time, ago, mmss, toDate, poll, phead, flipSnapshot, flipPlay, shake, dishImg, countAll,
} from '../ui.js';
import { setBadge } from '../main.js';
import { refundsPage } from './shared.js';

const REJECT_REASONS = ['Bahan habis', 'Dapur tutup lebih awal', 'Menu tidak bisa dibuat sekarang'];

/* ---------------------------------------------------------------- chime for new orders (opt-in) */
let audio = null;
const chime = () => {
  if (localStorage.getItem('antrenol.chime') !== '1') return;
  try {
    audio ||= new (window.AudioContext || window.webkitAudioContext)();
    const t = audio.currentTime;
    [880, 1320].forEach((f, i) => {
      const o = audio.createOscillator(); const g = audio.createGain();
      o.frequency.value = f; o.type = 'sine';
      g.gain.setValueAtTime(0.0001, t + i * 0.16); g.gain.exponentialRampToValueAtTime(0.18, t + i * 0.16 + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + i * 0.16 + 0.35);
      o.connect(g).connect(audio.destination); o.start(t + i * 0.16); o.stop(t + i * 0.16 + 0.4);
    });
  } catch { /* no audio */ }
};

/* ---------------------------------------------------------------- /dapur */
const COLS = [
  ['PAID', 'Dibayar', 'col--paid', 'Pesanan yang sudah dibayar muncul di sini.'],
  ['PROCESSING', 'Dimasak', 'col--proc', 'Tekan Mulai masak pada pesanan di kolom Dibayar.'],
  ['READY', 'Siap diambil', 'col--ready', 'Pesanan yang siap menunggu pelanggan di sini.'],
];
export async function dapur(ctx) {
  const { root, title } = ctx;
  title('Papan dapur');
  let board = null; let fetchedAt = 0; let known = null; let timer = null;
  const chimeOn = () => localStorage.getItem('antrenol.chime') === '1';
  mount(root, html`<div class="page">
    ${phead({ title: 'Papan dapur', text: 'Urut dari yang paling lama menunggu. Papan memperbarui diri tiap 5 detik.', acts: html`
      <span class="live" data-live>Langsung</span>
      <button class="btn btn--sm ${chimeOn() ? 'btn--tonal' : ''}" type="button" data-act="chime" aria-pressed="${chimeOn()}">${icon('bell')}Bunyi pesanan baru</button>
      <button class="btn btn--sm" type="button" data-act="refresh">${icon('refresh')}Muat ulang</button>` })}
    <div data-board>${html`<div class="board">${COLS.map(() => html`<div class="col"><div class="sk" style="height:24px;width:50%"></div><div class="sk" style="height:150px"></div><div class="sk" style="height:150px"></div></div>`)}</div>`}</div>
  </div>`);
  const host = $('[data-board]', root);
  const wait = (o) => Number(o.waiting_seconds || 0) + (Date.now() - fetchedAt) / 1000;
  const ticket = (o, status) => {
    const w = wait(o);
    const late = (status === 'PAID' && w > 600) || (status === 'PROCESSING' && w > 1500);
    return html`<article class="ticket ${late ? 'is-late' : ''}" data-key="${o.id}">
      <div class="ticket__head"><span class="ticket__code">${o.order_code}</span><span class="sp"></span><span class="ticket__wait" data-wait="${o.id}" title="Menunggu sejak dibayar">${icon('clock')}${mmss(w)}</span></div>
      <div class="ticket__items">${(o.items || []).map((it) => html`<div><b>${it.quantity}×</b><span>${clean(it.menu_name)}</span>${it.note ? html`<em>${icon('note')}${it.note}</em>` : ''}</div>`)}</div>
      <div class="ticket__foot">
        <span class="ticket__pay">${o.payment_method === 'CASH' ? 'Tunai' : 'Online'} · ${money(o.total_amount)}${status === 'READY' && o.ready_at ? ` · siap ${time(o.ready_at)}` : ''}</span><span class="sp"></span>
        ${status === 'PAID' ? html`<button class="btn btn--ghost btn--sm btn--icon" type="button" data-act="reject" data-id="${o.id}" aria-label="Tolak ${o.order_code}" title="Tolak">${icon('x')}</button><button class="btn btn--primary btn--sm" type="button" data-act="start" data-id="${o.id}"><span>${icon('flame')}Mulai masak</span></button>` : ''}
        ${status === 'PROCESSING' ? html`<button class="btn btn--ghost btn--sm btn--icon" type="button" data-act="reject" data-id="${o.id}" aria-label="Tolak ${o.order_code}" title="Tolak">${icon('x')}</button><button class="btn btn--ok btn--sm" type="button" data-act="ready" data-id="${o.id}"><span>${icon('check')}Tandai siap</span></button>` : ''}
        ${status === 'READY' ? html`<a class="btn btn--tonal btn--sm" href="ambil">${icon('qr')}Serahkan</a>` : ''}
      </div>
    </article>`;
  };
  const draw = () => {
    const before = flipSnapshot(host);
    const isFirst = !host.querySelector('.ticket') && !host.querySelector('.col__empty');
    mount(host, html`<div class="board">${COLS.map(([k, label, cls, hint]) => html`<section class="col ${cls}" aria-label="${label}">
      <div class="col__head"><span class="col__dot"></span><h2>${label}</h2><span class="badge">${(board[k] || []).length}</span></div>
      ${(board[k] || []).length ? (board[k] || []).map((o) => ticket(o, k)) : html`<div class="col__empty">${hint}</div>`}
    </section>`)}</div>`);
    if (isFirst) $$('.ticket', host).forEach((t, i) => { t.style.animation = `rise .5s var(--settle) both ${i * 40}ms`; });
    else flipPlay(host, before);
    setBadge('board', (board.PAID || []).length);
  };
  const load = async () => {
    const live = $('[data-live]', root);
    try {
      const next = await api.get('kitchen/board');
      const ids = new Set([...(next.PAID || []), ...(next.PROCESSING || []), ...(next.READY || [])].map((o) => String(o.id)));
      const fresh = known ? (next.PAID || []).filter((o) => !known.has(String(o.id))) : [];
      known = ids; board = next; fetchedAt = Date.now();
      draw();
      if (fresh.length) { chime(); toast(fresh.length === 1 ? `Pesanan baru ${fresh[0].order_code}` : `${fresh.length} pesanan baru`, { text: 'Masuk ke kolom Dibayar.', type: 'info' }); }
      live.classList.remove('is-off'); live.textContent = `Diperbarui ${time(new Date())}`;
    } catch (e) {
      live.classList.add('is-off'); live.textContent = 'Terputus';
      if (!board) mount(host, errorBox(e));
    }
  };
  const act = (b, path, body, msg) => busy(b, async () => {
    try { await api.post(path, body); toast(msg[0], { text: msg[1] }); }
    catch (e) { toastError(e, 'Status tidak berubah'); }
    await load();
  });
  const find = (id) => [...(board.PAID || []), ...(board.PROCESSING || []), ...(board.READY || [])].find((o) => String(o.id) === String(id));
  const offs = [
    on(root, 'click', '[data-act="start"]', (b) => act(b, `kitchen/orders/${b.dataset.id}/start`, { from_status: 'PAID' }, [`${find(b.dataset.id)?.order_code} dimasak`, 'Pelanggan melihat statusnya berubah.'])),
    on(root, 'click', '[data-act="ready"]', (b) => act(b, `kitchen/orders/${b.dataset.id}/ready`, { from_status: 'PROCESSING' }, [`${find(b.dataset.id)?.order_code} siap diambil`, 'Pelanggan mendapat kabar di ponselnya.'])),
    on(root, 'click', '[data-act="reject"]', async (b) => {
      const o = find(b.dataset.id);
      const reason = await promptBox({ title: `Tolak ${o?.order_code}?`, text: 'Pesanan yang sudah dibayar dikembalikan uangnya lewat refund.', label: 'Alasan untuk pelanggan', presets: REJECT_REASONS, ok: 'Tolak pesanan', danger: true });
      if (!reason) return;
      act(b, `kitchen/orders/${b.dataset.id}/reject`, { reason }, ['Pesanan ditolak', 'Refund dibuat otomatis.']);
    }),
    on(root, 'click', '[data-act="refresh"]', (b) => busy(b, load)),
    on(root, 'click', '[data-act="chime"]', (b) => {
      const v = !chimeOn(); localStorage.setItem('antrenol.chime', v ? '1' : '0');
      b.classList.toggle('btn--tonal', v); b.setAttribute('aria-pressed', v);
      if (v) chime(); toast(v ? 'Bunyi aktif' : 'Bunyi mati', { type: 'info', ms: 2000 });
    }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  timer = setInterval(() => { $$('[data-wait]', root).forEach((el) => { const o = find(el.dataset.wait); if (o) el.lastChild.textContent = mmss(wait(o)); }); }, 1000);
  const stop = poll(load, 5000);
  return () => { stop(); clearInterval(timer); offs.forEach((f) => f()); };
}

/* ---------------------------------------------------------------- /kasir */
export async function kasir(ctx) {
  const { root, title } = ctx;
  title('Kasir tunai');
  let rows = []; let q = ''; let tick = null;
  mount(root, html`<div class="page page--mid">
    ${phead({ title: 'Kasir tunai', text: 'Pelanggan yang memilih tunai menunjukkan kode pesanan. Konfirmasi setelah uang diterima.', acts: html`<span class="live" data-live>Langsung</span>` })}
    <div class="input-icon enter" style="max-width:420px;margin-bottom:16px">${icon('search')}<input class="input" type="search" placeholder="Ketik kode pesanan, mis. FO-261211-4C1A9" data-q aria-label="Cari kode pesanan"></div>
    <div data-body>${skeleton(3, 96)}</div>
  </div>`);
  const body = $('[data-body]', root);
  const draw = () => {
    const list = rows.filter((o) => !q || o.order_code.toLowerCase().includes(q));
    if (!list.length) return mount(body, rows.length ? empty('search', 'Kode tidak ditemukan', `Tidak ada pesanan tunai dengan kode “${q}”.`) : empty('cash', 'Tidak ada yang menunggu di kasir', 'Pesanan tunai baru muncul di sini sampai kamu mengonfirmasinya.'));
    mount(body, html`<div class="olist stagger">${list.map((o, i) => html`<div class="card orow" data-row="${o.id}" ${stagger(i)}>
      <span class="orow__pic">${icon('cash')}</span>
      <b class="mono" style="font-size:16px;letter-spacing:.02em">${o.order_code}</b>
      <span class="orow__meta"><span>dibuat ${ago(o.created_at)}</span><span>·</span><span>batas <span data-left="${o.id}">${time(o.expired_at)}</span></span></span>
      <span class="orow__side"><b style="font-size:18px">${money(o.total_amount)}</b><button class="btn btn--primary btn--sm" type="button" data-act="confirm" data-id="${o.id}"><span>${icon('check')}Uang diterima</span></button></span>
    </div>`)}</div>`);
  };
  const load = async () => {
    const live = $('[data-live]', root);
    try { rows = await api.get('cashier/pending') || []; draw(); setBadge('cash', rows.length); live.classList.remove('is-off'); live.textContent = `Diperbarui ${time(new Date())}`; }
    catch (e) { live.classList.add('is-off'); live.textContent = 'Terputus'; if (!rows.length) mount(body, errorBox(e)); }
  };
  const offs = [
    on(root, 'input', '[data-q]', (i) => { q = i.value.trim().toLowerCase(); draw(); }),
    on(root, 'click', '[data-act="confirm"]', async (b) => {
      const o = rows.find((x) => String(x.id) === b.dataset.id);
      if (!(await confirmBox({ title: `Terima ${money(o.total_amount)}?`, text: `Pesanan ${o.order_code} langsung masuk papan dapur setelah dikonfirmasi.`, ok: 'Konfirmasi tunai' }))) return;
      await busy(b, async () => {
        try {
          await api.post(`cashier/orders/${o.id}/confirm`);
          const row = b.closest('.orow'); row?.animate([{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateX(40px)' }], { duration: 320, easing: 'ease-in' });
          toast(`${o.order_code} lunas`, { text: 'Pesanan masuk ke kolom Dibayar di papan dapur.' });
          await new Promise((r) => setTimeout(r, 300));
        } catch (e) { toastError(e, 'Belum terkonfirmasi'); }
        await load();
      });
    }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  tick = setInterval(() => $$('[data-left]', root).forEach((el) => {
    const o = rows.find((x) => String(x.id) === el.dataset.left); if (!o) return;
    const s = (toDate(o.expired_at).getTime() - Date.now()) / 1000;
    el.textContent = s > 0 ? `${time(o.expired_at)} (${mmss(s)} lagi)` : 'lewat';
    el.style.color = s < 120 ? 'var(--bad)' : '';
  }), 1000);
  const stop = poll(load, 8000);
  return () => { stop(); clearInterval(tick); offs.forEach((f) => f()); };
}

/* ---------------------------------------------------------------- /ambil */
export async function ambil(ctx) {
  const { root, title } = ctx;
  title('Serahkan pesanan');
  mount(root, html`<div class="page">
    <form class="redeem enter" novalidate autocomplete="off">
      <span class="empty__art" style="animation:none">${icon('qr')}</span>
      <h1>Serahkan pesanan</h1>
      <p class="muted">Ketik kode ambil 6 karakter dari layar pelanggan. Kode hanya berlaku sekali.</p>
      <div class="otp" role="group" aria-label="Kode ambil">${Array.from({ length: 6 }, (_, i) => html`<input inputmode="text" maxlength="1" aria-label="Karakter ${i + 1}" data-i="${i}" ${i === 0 ? 'autofocus' : ''}>`)}</div>
      <div class="notice notice--bad" data-err hidden></div>
      <button class="btn btn--primary btn--lg" type="submit" style="min-width:240px"><span>${icon('check')}Serahkan pesanan</span></button>
      <div data-done style="width:100%"></div>
    </form>
    <section class="card" style="max-width:620px;margin:28px auto 0" data-ready></section>
  </div>`);
  const form = $('form', root); const boxes = $$('.otp input', root); const err = $('[data-err]', root);
  const code = () => boxes.map((b) => b.value).join('').toUpperCase();
  const set = (str) => { [...str.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 6)].forEach((c, i) => { boxes[i].value = c; }); boxes.forEach((b) => b.classList.toggle('has-v', !!b.value)); };
  boxes.forEach((b, i) => {
    b.addEventListener('input', () => {
      if (b.value.length > 1) set(b.value);
      b.value = b.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 1);
      b.classList.toggle('has-v', !!b.value);
      if (b.value && i < 5) boxes[i + 1].focus();
      if (code().length === 6) form.requestSubmit();
    });
    b.addEventListener('keydown', (e) => {
      if (e.key === 'Backspace' && !b.value && i > 0) { boxes[i - 1].focus(); boxes[i - 1].value = ''; boxes[i - 1].classList.remove('has-v'); }
      if (e.key === 'ArrowLeft' && i > 0) boxes[i - 1].focus();
      if (e.key === 'ArrowRight' && i < 5) boxes[i + 1].focus();
    });
    b.addEventListener('paste', (e) => { e.preventDefault(); set(e.clipboardData.getData('text')); boxes[Math.min(5, code().length)].focus(); if (code().length === 6) form.requestSubmit(); });
    b.addEventListener('focus', () => b.select());
  });
  const readyList = async () => {
    try {
      const board = await api.get('kitchen/board');
      const list = board.READY || [];
      mount($('[data-ready]', root), html`<div class="card__head"><h3>Menunggu diambil</h3><span class="badge">${list.length}</span></div>
        ${list.length ? html`<div class="card__body" style="padding:8px 20px">${list.map((o) => html`<div class="item"><span class="item__q">${icon('check')}</span><span class="mono">${o.order_code}</span><span class="muted">siap ${o.ready_at ? ago(o.ready_at) : ''}</span><span class="item__note">${(o.items || []).map((it) => `${it.quantity}× ${clean(it.menu_name)}`).join(', ')}</span></div>`)}</div>`
          : html`<div class="card__body muted">Belum ada pesanan berstatus Siap.</div>`}`);
    } catch { /* optional panel */ }
  };
  form.addEventListener('submit', async (e) => {
    e.preventDefault(); err.hidden = true;
    const c = code();
    if (c.length !== 6) { err.hidden = false; err.textContent = 'Kode ambil terdiri dari 6 karakter.'; shake($('.otp', root)); return; }
    await busy(form.querySelector('[type="submit"]'), async () => {
      try {
        const o = await api.post('pickup/redeem', { code: c });
        mount($('[data-done]', root), html`<div class="card done">
          <svg class="check-draw" viewBox="0 0 76 76" aria-hidden="true"><circle cx="38" cy="38" r="35"/><path d="m24 39 9 9 19-20"/></svg>
          <h2>Pesanan diserahkan</h2>
          <p class="muted"><span class="mono">${o?.order_code || c}</span>${o?.total_amount ? ` · ${money(o.total_amount)}` : ''} · ${chip(o?.status || 'COMPLETED')}</p>
        </div>`);
        toast('Pesanan diserahkan', { text: `Kode ${c} sudah dipakai.` });
        boxes.forEach((b) => { b.value = ''; b.classList.remove('has-v'); }); boxes[0].focus();
        readyList();
      } catch (ex) {
        err.hidden = false; err.textContent = ex.message; shake($('.otp', root)); boxes[5].focus();
      }
    });
  });
  await readyList();
  const stop = poll(readyList, 10000);
  return () => stop();
}

/* ---------------------------------------------------------------- /stok */
export async function stok(ctx) {
  const { root, title } = ctx;
  title('Stok harian');
  let rows = [];
  mount(root, html`<div class="page">
    ${phead({ title: 'Stok harian', text: 'Porsi yang bisa dipesan hari ini. Porsi di keranjang yang belum dibayar ikut tercatat sebagai dipesan.' })}
    <div data-stats></div><div data-body>${skeleton(5, 64)}</div>
  </div>`);
  const body = $('[data-body]', root);
  const draw = () => {
    const sold = rows.reduce((n, r) => n + Number(r.sold_qty), 0);
    const left = rows.reduce((n, r) => n + Math.max(0, Number(r.remaining_qty)), 0);
    const out = rows.filter((r) => r.is_sold_out).length;
    mount($('[data-stats]', root), html`<div class="stats stagger">
      <div class="card stat stat--accent" ${stagger(0)}><small>${icon('box')}Sisa porsi</small><b data-count="${left}">0</b></div>
      <div class="card stat" ${stagger(1)}><small>${icon('check')}Terjual hari ini</small><b data-count="${sold}">0</b></div>
      <div class="card stat" ${stagger(2)}><small>${icon('alert')}Menu habis</small><b data-count="${out}">0</b></div>
    </div>`);
    countAll(root);
    if (!rows.length) return mount(body, empty('box', 'Belum ada menu', 'Tambahkan menu di halaman Kelola, lalu atur stok hariannya di sini.'));
    mount(body, html`<section class="card enter"><div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Menu</th><th>Stok harian</th><th class="num">Dipesan</th><th class="num">Terjual</th><th class="num">Terbuang</th><th>Sisa</th></tr></thead>
      <tbody>${rows.map((r) => {
        const pct = Number(r.daily_stock) ? Math.max(0, Number(r.remaining_qty)) / Number(r.daily_stock) * 100 : 0;
        return html`<tr data-menu="${r.menu_id}">
          <td><div class="cell-main"><span class="thumb">${dishImg({ name: r.menu_name }, 128)}</span><div><b>${clean(r.menu_name)}</b><small>${money(r.price)}${Number(r.is_active) ? '' : ' · nonaktif'}</small></div></div></td>
          <td><form class="row" data-save="${r.menu_id}" style="gap:6px;flex-wrap:nowrap"><input class="input input--sm num" type="number" min="${Number(r.reserved_qty) + Number(r.sold_qty) + Number(r.waste_qty)}" step="1" name="daily_stock" value="${r.daily_stock}" style="width:90px" aria-label="Stok harian ${clean(r.menu_name)}"><button class="btn btn--sm btn--tonal" type="submit" hidden><span>Simpan</span></button></form></td>
          <td class="num">${int(r.reserved_qty)}</td><td class="num">${int(r.sold_qty)}</td><td class="num">${int(r.waste_qty)}</td>
          <td><div class="row" style="gap:10px;flex-wrap:nowrap"><span class="stockbar ${r.is_sold_out ? 'is-out' : Number(r.remaining_qty) <= 5 ? 'is-low' : ''}"><i data-w="${pct}%" style="width:0"></i></span><b class="num">${int(Math.max(0, r.remaining_qty))}</b></div></td>
        </tr>`;
      })}</tbody></table></div></section>`);
    requestAnimationFrame(() => requestAnimationFrame(() => $$('[data-w]', body).forEach((el) => { el.style.width = el.dataset.w; })));
  };
  const load = async () => { try { rows = await api.get('merchant/inventory') || []; draw(); } catch (e) { mount(body, errorBox(e)); } };
  const offs = [
    on(root, 'input', '[data-save] input', (i) => { const b = i.form.querySelector('button'); const r = rows.find((x) => String(x.menu_id) === i.form.dataset.save); b.hidden = String(r?.daily_stock) === i.value; }),
    on(root, 'submit', '[data-save]', async (f, e) => {
      e.preventDefault();
      const id = f.dataset.save; const v = Number(f.daily_stock.value);
      await busy(f.querySelector('button'), async () => {
        try {
          await api.put(`merchant/inventory/${id}`, { daily_stock: v });
          await load();
          $(`tr[data-menu="${id}"]`, root)?.classList.add('is-saved');
          toast('Stok disimpan', { text: `Stok harian jadi ${int(v)} porsi.` });
        } catch (ex) { toastError(ex, 'Stok tidak berubah'); }
      });
    }),
    on(root, 'click', '[data-act="retry"]', load),
  ];
  await load();
  return () => offs.forEach((f) => f());
}

/* ---------------------------------------------------------------- /refund */
export function refund(ctx) {
  return refundsPage(ctx, { base: 'merchant/refunds', title: 'Refund tunai', text: 'Pesanan tunai yang ditolak atau batal setelah dibayar. Tandai setelah uang dikembalikan ke pelanggan.' });
}
