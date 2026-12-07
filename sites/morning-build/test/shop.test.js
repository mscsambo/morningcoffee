import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { DatabaseSync } from 'node:sqlite';
import test from 'node:test';
import { hashSync } from 'bcryptjs';
import { hex, hmac } from '../worker/core.js';
import worker from '../dist/server/index.js';

const origin = 'https://preview.test';
const fixtureToken = '100000:site-preview-fixture';
const adminPassword = 'preview-only-password';

function fixture() {
  const db = new DatabaseSync(':memory:');
  for (const path of ['drizzle/0000_shop.sql', 'drizzle/0001_catalog.sql', 'drizzle/0002_telegram_customer_profiles.sql']) db.exec(readFileSync(path, 'utf8'));
  const DB = {
    prepare(query) {
      return { bind(...values) {
        return {
          async first() { return db.prepare(query).get(...values) ?? null; },
          async all() { return { results: db.prepare(query).all(...values) }; },
          async run() { return { meta: db.prepare(query).run(...values) }; },
        };
      } };
    },
    async batch(commands) {
      db.exec('BEGIN');
      try {
        const results = [];
        for (const command of commands) results.push(await command.run());
        db.exec('COMMIT');
        return results;
      } catch (error) {
        db.exec('ROLLBACK');
        throw error;
      }
    },
  };
  const messages = [];
  const env = {
    DB, SHOP_URL: origin, ADMIN_EMAIL: 'admin@example.test', ADMIN_PASSWORD_HASH: hashSync(adminPassword, 4),
    ADMIN_SESSION_KEY: 'fixture-session-secret', TELEGRAM_BOT_TOKEN: fixtureToken,
    TELEGRAM_WEBHOOK_SECRET: 'fixture-webhook-secret', TELEGRAM_ADMIN_CHAT_ID: '-1000000001',
  };
  const pending = [];
  const make = (path, options) => worker.fetch(new Request(origin + path, options), env, {
    waitUntil(task) { pending.push(task); },
  });
  async function telegram(path, id, body = {}) {
    const fields = [['auth_date', String(Math.floor(Date.now() / 1000))], ['user', JSON.stringify({ id, first_name: 'Tester', last_name: 'Buyer', username: 'test_buyer', language_code: 'km' })]];
    const hash = hex(await hmac(await hmac('WebAppData', fixtureToken), fields.map(([key, value]) => key + '=' + value).join('\n')));
    return make(path, { method: 'POST', headers: {
      'Content-Type': 'application/json', 'X-Telegram-Init-Data': new URLSearchParams([...fields, ['hash', hash]]).toString(),
    }, body: JSON.stringify(body) });
  }
  async function webhook(update) {
    return make('/telegram/webhook', { method: 'POST', headers: {
      'Content-Type': 'application/json', 'X-Telegram-Bot-Api-Secret-Token': env.TELEGRAM_WEBHOOK_SECRET,
    }, body: JSON.stringify(update) });
  }
  function telegramFetch(url, options) {
    const method = url.split('/').at(-1);
    const body = JSON.parse(options.body);
    messages.push({ method, ...body });
    const result = {
      getChatMember: { status: 'administrator' },
      getMe: { has_main_web_app: env.TEST_MAIN_APP === true },
      getChat: { id: Number(body.chat_id), type: 'private', first_name: 'Existing', last_name: 'Buyer', username: 'older_buyer' },
    }[method] ?? true;
    return Response.json({ ok: true, result });
  }
  return { db, env, make, telegram, webhook, pending, messages, telegramFetch };
}

test('storefront, customer signature, idempotent checkout and all three pickup notifications', async (t) => {
  const shop = fixture();
  t.mock.method(globalThis, 'fetch', shop.telegramFetch);
  const storefront = await shop.make('/');
  assert.equal(storefront.status, 200);
  assert.match(await storefront.text(), /Palm Sugar Latte/);
  assert.equal((await shop.make('/coffee-0.webp')).headers.get('Content-Type'), 'image/webp');
  assert.equal((await shop.make('/customer/profile', { method: 'POST' })).status, 401);
  const profile = await (await shop.telegram('/customer/profile', 123)).json();
  assert.equal(profile.language, 'km');
  assert.ok(profile.joined_at);
  const order = { request_key: crypto.randomUUID(), pickup: 15, items: [{ id: 1, size: 'M', sugar: '50', qty: 1 }] };
  assert.equal((await shop.telegram('/orders', 123, order)).status, 201);
  assert.equal((await shop.telegram('/orders', 123, order)).status, 200);
  assert.equal((await (await shop.telegram('/orders/query', 124)).json()).length, 0);
  for (const status of ['accepted', 'ready', 'delivered']) {
    const callback_query = { id: status, from: { id: 1 }, message: { chat: { id: -1000000001 }, message_id: 1 }, data: 'order:' + status + ':1' };
    assert.equal((await shop.webhook({ callback_query })).status, 200);
  }
  const [history] = await (await shop.telegram('/orders/query', 123)).json();
  assert.match(history.id, /^ORD-\d{8}-0001$/);
  assert.equal(history.status, 'delivered');
  const customer = shop.messages.filter(message => message.method === 'sendMessage' && String(message.chat_id) === '123');
  assert.equal(customer.length, 4);
  assert.ok(customer[1].text.endsWith('Seller accept order\nកាម្មង់របស់អ្នក ត្រូវបានលក់ទទួល បាននឹងកំពុងរៀបចំ'));
  assert.ok(customer[2].text.endsWith('Order ready\nកាម្មង់របស់អ្នក ត្រូវបានរៀបចំរួចរាល់អ្នកអាចទៅយកបាន'));
  assert.ok(customer[3].text.endsWith('Order delivered\nអរគុណការកម្មង់របស់អ្នកបានទទួលរួចរាល់ អរគុណសម្រាប់ការគាំទ្រ Morning Cafe'));
});

test('admin login, customer profiles, protected workbook and categorized import', async (t) => {
  const shop = fixture();
  t.mock.method(globalThis, 'fetch', shop.telegramFetch);
  const data = { request_key: crypto.randomUUID(), pickup: 15, items: [{ id: 1, size: 'M', sugar: '50', qty: 1 }] };
  assert.equal((await shop.telegram('/orders', 123, data)).status, 201);
  shop.db.prepare("UPDATE orders SET customer_key = 'telegram:456' WHERE id = 1").run();
  assert.equal((await shop.telegram('/orders', 123, data)).status, 201);
  assert.equal((await shop.make('/admin')).status, 303);
  assert.doesNotMatch(await (await shop.make('/')).text(), /test_buyer|older_buyer/);
  const form = new URLSearchParams({ email: shop.env.ADMIN_EMAIL, password: adminPassword });
  const response = await shop.make('/admin/login', { method: 'POST', headers: { Origin: origin }, body: form });
  assert.equal(response.status, 303);
  const cookie = response.headers.get('Set-Cookie').split(';')[0];
  const headers = { Cookie: cookie, Origin: origin };
  const dashboard = await (await shop.make('/admin', { headers })).text();
  assert.match(dashboard, /Telegram customer/);
  assert.match(dashboard, /Tester Buyer/);
  assert.match(dashboard, /https:\/\/t.me\/test_buyer/);
  assert.match(dashboard, /Telegram ID 123/);
  assert.match(dashboard, /Existing Buyer/);
  assert.match(dashboard, /https:\/\/t.me\/older_buyer/);
  assert.equal(shop.db.prepare("SELECT username FROM telegram_customers WHERE telegram_user_id = '456'").get().username, 'older_buyer');
  assert.equal((await (await shop.telegram('/orders/query', 789)).json()).length, 0);
  assert.equal((await shop.make('/admin/menu/import/template', { headers })).status, 200);
  const workbook = readFileSync('assets/morning-coffee-item-import.xlsx');
  const fields = new FormData();
  fields.set('workbook', new File([workbook], 'items.xlsx'));
  const result = await shop.make('/admin/menu/import', { method: 'POST', headers, body: fields });
  assert.equal(result.status, 303, result.status !== 303 ? await result.text() : '');
  assert.equal(shop.db.prepare('SELECT COUNT(*) AS total FROM menu_items').get().total, 11);
  const water = shop.db.prepare("SELECT temperature, price_cents FROM menu_items WHERE name_en='Bottled Water 500 mL'").get();
  assert.equal(water.temperature, null);
  assert.equal(water.price_cents, 60);
  assert.equal((await shop.make('/admin/menu/import', { method: 'POST', headers, body: fields })).status, 422);
});

test('private bot refresh, Khmer Web App keyboard, and protected webhook', async (t) => {
  const shop = fixture();
  shop.env.TEST_MAIN_APP = true;
  t.mock.method(globalThis, 'fetch', shop.telegramFetch);
  const unauthorized = await shop.make('/telegram/webhook', { method: 'POST', body: '{}' });
  assert.equal(unauthorized.status, 403);
  const response = await shop.webhook({ message: { chat: { id: 123, type: 'private' }, from: { id: 123, language_code: 'km' }, text: '/start' } });
  assert.equal(response.status, 200);
  const welcome = shop.messages.find(message => message.method === 'sendMessage');
  assert.deepEqual(welcome.reply_markup.keyboard[0][0], { text: 'បើកអេប', web_app: { url: origin + '/telegram/open?lang=km' } });
  assert.match(shop.messages.find(message => message.method === 'setChatMenuButton').menu_button.web_app.url, /\/telegram\/start\?lang=km/);
});

test('a bot without a Main Mini App offers a signed chat-menu launch', async (t) => {
  const shop = fixture();
  t.mock.method(globalThis, 'fetch', shop.telegramFetch);
  const response = await shop.webhook({ message: { chat: { id: 123, type: 'private' }, from: { id: 123, language_code: 'km' }, text: '/start' } });
  assert.equal(response.status, 200);
  const welcome = shop.messages.find(message => message.method === 'sendMessage');
  assert.deepEqual(welcome.reply_markup.keyboard[0][0], { text: 'បើកអេប', web_app: { url: origin + '/?lang=km' } });
  assert.deepEqual(shop.messages.find(message => message.method === 'setChatMenuButton').menu_button, {
    type: 'web_app', text: 'បើកអេប', web_app: { url: origin + '/' },
  });
});
