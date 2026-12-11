// Shared state: the signed-in user, the catalog (names and prices the cart needs) and the cart.
import { api, ApiError } from './api.js';

const subs = new Map();
export function sub(key, fn) { if (!subs.has(key)) subs.set(key, new Set()); subs.get(key).add(fn); return () => subs.get(key).delete(fn); }
const emit = (key, v) => subs.get(key)?.forEach((fn) => fn(v));

export const state = { user: null, catalog: null, cart: { merchant_id: null, items: {} }, maxQty: 10 };

/* ---------------------------------------------------------------- session */
export async function loadUser() {
  try {
    const me = await api.get('me');
    state.user = me && me.user_id ? me : null;
  } catch (e) {
    if (!(e instanceof ApiError) || (e.status !== 401 && e.status !== 0)) console.warn(e);
    state.user = null;
  }
  emit('user', state.user);
  return state.user;
}
export function setUser(u) { state.user = u; emit('user', u); }
export const role = () => state.user?.role || null;
export const homeFor = (r) => ({ CUSTOMER: '/menu', MERCHANT: '/dapur', STAFF: '/dapur', SUPER_ADMIN: '/panel' }[r] || '/menu');

export async function logout() {
  try { await api.post('logout'); } catch { /* the session is gone either way */ }
  state.user = null; state.cart = { merchant_id: null, items: {} };
  emit('user', null); emit('cart', state.cart);
}

/* ---------------------------------------------------------------- catalog */
let catalogAt = 0;
export async function loadCatalog(force = false) {
  if (!force && state.catalog && Date.now() - catalogAt < 20000) return state.catalog;
  const data = await api.get('/');
  state.catalog = {
    tenants: data.tenants || [],
    menus: data.menus || [],
    categories: data.categories || [],
  };
  catalogAt = Date.now();
  emit('catalog', state.catalog);
  return state.catalog;
}
export const menuById = (id) => state.catalog?.menus.find((m) => Number(m.id) === Number(id)) || null;
export const tenantById = (id) => state.catalog?.tenants.find((t) => Number(t.id) === Number(id)) || null;

/* ---------------------------------------------------------------- cart (session-stored on the server) */
const setCart = (c) => { state.cart = { merchant_id: c?.merchant_id ?? null, items: c?.items || {} }; emit('cart', state.cart); return state.cart; };
export async function loadCart() {
  if (role() !== 'CUSTOMER') return setCart(null);
  try { return setCart(await api.get('cart')); } catch { return setCart(null); }
}
export const cartAdd = async (menuId, quantity = 1, note = null) => setCart(await api.post('cart', { menu_id: menuId, quantity, note }));
export const cartUpdate = async (menuId, quantity, note) => setCart(await api.patch(`cart/${menuId}`, note === undefined ? { quantity } : { quantity, note }));
export const cartRemove = async (menuId) => setCart(await api.del(`cart/${menuId}`));
export const cartClear = async () => setCart(await api.del('cart'));
export const cartReset = () => setCart(null);
export function cartLines() {
  return Object.values(state.cart.items || {}).map((it) => {
    const m = menuById(it.menu_id);
    return { ...it, quantity: Number(it.quantity), menu: m, price: Number(m?.price || 0), total: Number(m?.price || 0) * Number(it.quantity) };
  });
}
export const cartCount = () => Object.values(state.cart.items || {}).reduce((n, it) => n + Number(it.quantity || 0), 0);
export const cartTotal = () => cartLines().reduce((n, l) => n + l.total, 0);
export const qtyOf = (menuId) => Number(state.cart.items?.[menuId]?.quantity || state.cart.items?.[String(menuId)]?.quantity || 0);
