export const sizes = ['S', 'M', 'L'];
export const sweetness = ['0', '25', '50', '75', '100'];
export const pickupMinutes = [15, 30, 45];
export const nextStatus = { placed: 'accepted', accepted: 'ready', ready: 'delivered' };
export const actions = {
  accepted: 'Accept order · ទទួលការកម្មង់',
  ready: 'Ready for pickup · រួចរាល់សម្រាប់មកយក',
  delivered: 'Delivered · បានប្រគល់ជូន',
};
const thailandDate = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Phnom_Penh' });
const encoder = new TextEncoder();

export class RequestError extends Error {
  constructor(status, message) {
    super(message);
    this.status = status;
  }
}
export function requireThat(condition, status, message) {
  if (!condition) throw new RequestError(status, message);
}
export const now = () => new Date().toISOString();
export const sql = (env, statement, ...values) => env.DB.prepare(statement).bind(...values);
export const all = async (env, statement, ...values) => (await sql(env, statement, ...values).all()).results;
export const one = (env, statement, ...values) => sql(env, statement, ...values).first();
export const changed = (result) => result.meta.changes > 0;
export const slug = (value) => value.trim().normalize('NFKD').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
export const html = (value) => String(value ?? '').replace(/[&<>"']/g, character => ({
  '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
}[character]));
export const scriptValue = (value) => JSON.stringify(value).replaceAll('<', '\\u003c');
export const dollars = (value) => '$' + (value / 100).toFixed(2);
export const orderNumber = (order) => 'ORD-' + thailandDate.format(new Date(order.created_at)).replaceAll('-', '') + '-' + String(order.id).padStart(4, '0');
export const customerOrder = (order) => ({
  id: orderNumber(order), items: JSON.parse(order.items), total: order.total_cents,
  pickup: order.pickup_minutes, pickup_at: order.pickup_at, status: order.status,
});
export const imageUrl = (item) => item.poster ? '/menu/' + item.id + '/poster?v=' + encodeURIComponent(item.poster) : item.sample_image ? '/' + item.sample_image : null;
export const priceFor = (item, size) => ({
  S: item.small_price_cents ?? item.price_cents,
  M: item.price_cents,
  L: item.large_price_cents ?? item.price_cents + 50,
}[size] ?? item.price_cents);
export const json = (data, status = 200, headers = {}) => Response.json(data, {
  status, headers: { 'Cache-Control': 'no-store', ...headers },
});
export const page = (body, status = 200, headers = {}) => new Response(body, {
  status, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store', 'X-Content-Type-Options': 'nosniff', ...headers },
});
export const redirect = (path, headers = {}) => new Response(null, { status: 303, headers: { Location: path, 'Cache-Control': 'no-store', ...headers } });

export function matchesSecret(left, right) {
  if (typeof left !== 'string' || typeof right !== 'string' || !right.length || left.length !== right.length) return false;
  let mismatch = 0;
  for (let i = 0; i < left.length; i++) mismatch |= left.charCodeAt(i) ^ right.charCodeAt(i);
  return mismatch === 0;
}

export async function hmac(key, value) {
  const imported = await crypto.subtle.importKey('raw', typeof key === 'string' ? encoder.encode(key) : key, { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
  return new Uint8Array(await crypto.subtle.sign('HMAC', imported, encoder.encode(value)));
}
export const hex = (bytes) => Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');

export async function telegramUser(request, env) {
  const data = request.headers.get('X-Telegram-Init-Data') ?? '';
  if (!env.TELEGRAM_BOT_TOKEN || !data || data.length > 8192) return null;
  const params = new Map();
  for (const [key, value] of new URLSearchParams(data)) {
    if (!/^[a-z_]+$/.test(key) || params.has(key)) return null;
    params.set(key, value);
  }
  const supplied = params.get('hash');
  params.delete('hash');
  const age = Date.now() / 1000 - Number(params.get('auth_date'));
  if (!/^\d+$/.test(params.get('auth_date') ?? '') || age < -60 || age > 3600) return null;
  const fields = [...params].sort(([a], [b]) => a < b ? -1 : a > b ? 1 : 0).map(([key, value]) => key + '=' + value);
  const expected = hex(await hmac(await hmac('WebAppData', env.TELEGRAM_BOT_TOKEN), fields.join('\n')));
  if (!matchesSecret(supplied, expected)) return null;
  try {
    const user = JSON.parse(params.get('user'));
    return Number.isSafeInteger(user?.id) && user.id > 0 ? user : null;
  } catch {
    return null;
  }
}

export async function rememberCustomer(env, id, profile) {
  const field = (value) => typeof value === 'string' ? value.trim().slice(0, 128) || null : null;
  if (!profile) {
    await sql(env, 'INSERT OR IGNORE INTO telegram_customers (telegram_user_id, joined_at) VALUES (?, ?)', String(id), now()).run();
    return one(env, 'SELECT joined_at, language, first_name, last_name, username FROM telegram_customers WHERE telegram_user_id = ?', String(id));
  }

  return one(env, `INSERT INTO telegram_customers (telegram_user_id, joined_at, first_name, last_name, username) VALUES (?, ?, ?, ?, ?)
    ON CONFLICT(telegram_user_id) DO UPDATE SET first_name = excluded.first_name, last_name = excluded.last_name, username = excluded.username
    RETURNING joined_at, language, first_name, last_name, username`, String(id), now(), field(profile.first_name),
  field(profile.last_name), field(profile.username));
}
export function languageOf(value) {
  return typeof value === 'string' && value.toLowerCase().startsWith('km') ? 'km' : 'en';
}
export async function readJson(request) {
  requireThat((request.headers.get('Content-Type') ?? '').startsWith('application/json'), 415, 'Send a JSON request.');
  const body = await request.text();
  requireThat(body.length <= 32000, 413, 'Request too large.');
  try { return JSON.parse(body); } catch { throw new RequestError(400, 'Invalid JSON.'); }
}
