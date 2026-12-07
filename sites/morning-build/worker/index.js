import {
  RequestError, all, customerOrder, dollars, html, imageUrl, json, languageOf, now,
  one, page, pickupMinutes, priceFor, readJson, rememberCustomer, requireThat,
  scriptValue, sizes, sql, sweetness, telegramUser,
} from './core.js';
import { handleWebhook, notifyOrder, telegramPage, welcome } from './telegram.js';
import { admin } from './admin.js';

const types = {
  css: 'text/css; charset=utf-8', js: 'text/javascript; charset=utf-8', webp: 'image/webp',
  xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
};

export function asset(name, download = false) {
  const content = EMBEDDED_ASSETS[name];
  if (!Object.hasOwn(EMBEDDED_ASSETS, name)) return null;
  const headers = {
    'Content-Type': types[name.split('.').at(-1)], 'X-Content-Type-Options': 'nosniff',
    'Cache-Control': 'public, max-age=300',
  };
  if (download) headers['Content-Disposition'] = 'attachment; filename="' + name + '"';
  return new Response(Uint8Array.from(atob(content), character => character.charCodeAt(0)), { headers });
}

async function shop(env) {
  const [items, categories, servingOptions] = await Promise.all([
    all(env, 'SELECT * FROM menu_items WHERE active = 1 ORDER BY id'),
    all(env, 'SELECT slug, name_en, name_km FROM menu_categories ORDER BY rowid'),
    all(env, 'SELECT slug, name_en, name_km FROM serving_options ORDER BY rowid'),
  ]);
  const lookup = Object.fromEntries(items.map(item => [item.id, [
    item.name_en, item.name_km, item.price_cents, item.category, item.temperature, imageUrl(item),
    item.temperature ? Object.fromEntries(sizes.map(size => [size, priceFor(item, size)])) : {},
  ]]));
  const featured = items.find(imageUrl);
  const hero = featured ? `<div class="hero-visual">
    <img class="hero-photo" src="${html(imageUrl(featured))}" alt="" fetchpriority="high">
    <button type="button" class="featured" id="featured" data-featured="${featured.id}">
      <span data-en="${html(featured.name_en)}" data-km="${html(featured.name_km)}">${html(featured.name_en)}</span>
      <span class="featured-price">${dollars(featured.temperature ? Math.min(...sizes.map(size => priceFor(featured, size))) : featured.price_cents)}</span>
    </button></div>` : '';
  const labels = rows => rows.map(row => [row.slug, row.name_en, row.name_km]);
  return page(STOREFRONT_HTML.replace('%%HERO_CLASS%%', featured ? ' has-photo' : '')
    .replace('%%HERO_PRODUCT%%', () => hero)
    .replace('%%SHOP_CONFIG%%', () => scriptValue({
      menu: lookup, categories: labels(categories), servingOptions: labels(servingOptions),
      localCheckout: false, sizes, sweetness, pickupMinutes,
    })));
}

async function checkout(env, input, customerKey) {
  requireThat(input && /^[a-f\d]{8}-[a-f\d]{4}-[a-f\d]{4}-[a-f\d]{4}-[a-f\d]{12}$/i.test(input.request_key ?? '')
    && pickupMinutes.includes(Number(input.pickup)) && Array.isArray(input.items)
    && input.items.length >= 1 && input.items.length <= 30, 422, 'Choose items and a valid pickup time.');
  const key = input.request_key.toLowerCase();
  const existing = await one(env, 'SELECT * FROM orders WHERE customer_key = ? AND request_key = ?', customerKey, key);
  if (existing) return json(customerOrder(existing));
  const ids = [...new Set(input.items.map(item => Number(item?.id)))];
  requireThat(ids.every(id => Number.isSafeInteger(id) && id > 0), 422, 'Choose valid menu items.');
  const products = await all(env, 'SELECT * FROM menu_items WHERE active = 1 AND id IN (' + ids.map(() => '?').join(',') + ')', ...ids);
  const menu = new Map(products.map(product => [product.id, product]));
  const items = input.items.map(item => {
    const product = menu.get(Number(item.id));
    const quantity = Number(item.qty);
    requireThat(product && Number.isInteger(quantity) && quantity >= 1 && quantity <= 20, 422, 'An item or quantity is unavailable.');
    const size = item.size ?? null;
    const sugar = item.sugar == null ? null : String(item.sugar);
    requireThat(product.temperature ? sizes.includes(size) && sweetness.includes(sugar) : size === null && sugar === null,
      422, 'Choose valid size and sweetness options.');
    return { id: product.id, name_en: product.name_en, name_km: product.name_km, qty: quantity, size, sugar, unit_cents: priceFor(product, size) };
  });
  const total = items.reduce((sum, item) => sum + item.unit_cents * item.qty, 0);
  const pickup = Number(input.pickup);
  const order = await sql(env, `INSERT INTO orders (customer_key, request_key, items, total_cents, pickup_minutes, pickup_at, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?) ON CONFLICT(customer_key, request_key) DO NOTHING RETURNING *`,
    customerKey, key, JSON.stringify(items), total, pickup, new Date(Date.now() + pickup * 60000).toISOString(), now()).first();
  if (!order) return json(customerOrder(await one(env, 'SELECT * FROM orders WHERE customer_key = ? AND request_key = ?', customerKey, key)));
  await notifyOrder(env, order);
  return json(customerOrder(order), 201);
}

async function customerAPI(request, env, path) {
  const user = await telegramUser(request, env);
  requireThat(user, 401, 'Open the Mini App from Telegram and try again.');
  const customer = await rememberCustomer(env, user.id, user);
  const language = customer.language ?? languageOf(user.language_code);
  const customerKey = 'telegram:' + user.id;
  if (path === '/customer/profile') {
    return json({
      first_name: typeof user.first_name === 'string' ? user.first_name : '',
      last_name: typeof user.last_name === 'string' ? user.last_name : '',
      username: typeof user.username === 'string' ? user.username : '',
      joined_at: customer.joined_at, can_message: user.allows_write_to_pm === true, language,
    });
  }
  if (path === '/telegram/start') {
    const ok = await welcome(env, user.id, language);
    return json({ ok }, ok ? 200 : 502);
  }
  const input = await readJson(request);
  if (path === '/customer/language') {
    requireThat(['en', 'km'].includes(input?.language), 422, 'Choose English or Khmer.');
    await sql(env, 'UPDATE telegram_customers SET language = ? WHERE telegram_user_id = ?', input.language, String(user.id)).run();
    if (input.language !== customer.language) await welcome(env, user.id, input.language, true);
    return json({ language: input.language });
  }
  if (path === '/orders') return checkout(env, input, customerKey);
  const before = input?.before == null ? Number.MAX_SAFE_INTEGER : Number(input.before);
  requireThat(Number.isSafeInteger(before) && before > 0, 422, 'Invalid order history cursor.');
  const rows = await all(env, 'SELECT * FROM orders WHERE customer_key = ? AND id < ? ORDER BY id DESC LIMIT 51', customerKey, before);
  return json(rows.slice(0, 50).map(customerOrder), 200, rows.length > 50 ? { 'X-Next-Order-Cursor': String(rows[49].id) } : {});
}

async function routes(request, env, ctx) {
  const { pathname: path, searchParams } = new URL(request.url);
  if (request.method === 'GET') {
    if (path === '/up') {
      await one(env, 'SELECT 1 AS ok');
      return json({ ok: true });
    }
    if (path === '/') return shop(env);
    if (path === '/telegram/open' || path === '/telegram/start') {
      return page(telegramPage(path === '/telegram/start' ? 'start' : 'open', env, languageOf(searchParams.get('lang'))));
    }
    const picture = /^\/menu\/(\d+)\/poster$/.exec(path);
    if (picture) {
      const item = await one(env, 'SELECT poster FROM menu_items WHERE id = ? AND active = 1', Number(picture[1]));
      const object = item?.poster && await env.POSTERS.get(item.poster);
      if (!object) return json({ message: 'Image unavailable.' }, 404);
      const headers = new Headers({ 'Cache-Control': 'public, max-age=300', 'X-Content-Type-Options': 'nosniff' });
      object.writeHttpMetadata(headers);
      return new Response(object.body, { headers });
    }
    if (/^\/(app\.js|style\.css|admin\.css|coffee-[0-5]\.webp)$/.test(path)) return asset(path.slice(1));
  }
  if (path === '/admin' || path.startsWith('/admin/')) return admin(request, env, ctx, asset);
  if (request.method === 'POST') {
    if (path === '/telegram/webhook') return handleWebhook(request, env, ctx);
    if (['/customer/profile', '/customer/language', '/orders', '/orders/query', '/telegram/start'].includes(path)) {
      return customerAPI(request, env, path);
    }
  }
  return json({ message: 'Page not found.' }, 404);
}

export default {
  async fetch(request, env, ctx) {
    try {
      return await routes(request, env, ctx);
    } catch (error) {
      if (error instanceof RequestError) return json({ message: error.message }, error.status);
      console.error('Morning Coffee:', error.name, error.message?.slice(0, 240));
      return json({ message: 'Could not complete this request.' }, 500);
    }
  },
};
