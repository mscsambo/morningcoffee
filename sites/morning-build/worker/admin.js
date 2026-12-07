import { compare } from 'bcryptjs';
import { all, customerOrder, dollars, hex, hmac, html, imageUrl, matchesSecret, nextStatus, now, one, orderNumber, page, redirect, rememberCustomer, requireThat, sql, actions } from './core.js';
import { importProducts, saveMenuOption, saveProduct } from './catalog.js';
import { bot, deliverPromotions, notifyOrder, queuePromotion, setOrderStatus } from './telegram.js';

const cookieName = '__Host-morning-admin';
const cookieFlags = 'Secure; HttpOnly; SameSite=Lax; Path=/';
const labelOf = status => ({ ready: 'Ready for pickup', delivered: 'Delivered · Picked up' }[status] ?? status);
const input = (label, name, value = '', type = 'text', attrs = 'required') =>
  `<label>${label}<input name="${name}" type="${type}" value="${html(value)}" ${attrs}></label>`;
const button = (label, extra = '') => `<button type="submit" ${extra}>${html(label)}</button>`;
const anchor = (href, title) => `<a href="${html(href)}">${html(title)}</a>`;
const post = (path, body, options = '') => `<form class="fields" method="post" action="${html(path)}" ${options}>${body}</form>`;
const pager = (tab, rows) => rows.length === 26 ? anchor('/admin?tab=' + tab + '&before=' + rows[24].id, 'Earlier records') : '';
const customerId = (order) => /^telegram:(\d+)$/.exec(order.customer_key)?.[1];

async function fillMissingProfiles(env, orders) {
  const unlisted = orders.filter(order => !order.first_name && !order.last_name && !order.username);
  const ids = [...new Set(unlisted.map(customerId).filter(Boolean))].slice(0, 5);
  if (!env.TELEGRAM_BOT_TOKEN || !ids.length) return;
  const profiles = new Map(await Promise.all(ids.map(async id => {
    try {
      const chat = await bot(env, 'getChat', { chat_id: id });
      if (chat.type === 'private' && String(chat.id) === id) return [id, await rememberCustomer(env, id, chat)];
    } catch {
      // A customer who hasn't shared a profile can still be identified by their Telegram ID.
    }
    return [id, null];
  })));
  for (const order of unlisted) {
    const profile = profiles.get(customerId(order));
    if (profile) Object.assign(order, profile);
  }
}

function customerCell(order) {
  const id = customerId(order);
  if (!id) return '<small>—</small>';
  const name = [order.first_name, order.last_name].filter(Boolean).join(' ') || 'Telegram customer';
  const username = /^[A-Za-z0-9_]{1,32}$/.test(order.username ?? '') ? order.username : null;
  return `<strong>${html(name)}</strong>${username ? `<small><a href="https://t.me/${username}" target="_blank" rel="noopener noreferrer">@${username}</a></small>` : ''}
    <small>Telegram ID ${html(id)}</small>`;
}

function shell(title, content, { login = false, notice = '', error = '' } = {}) {
  const feedback = (notice ? `<p class="notice" role="status">${html(notice)}</p>` : '')
    + (error ? `<p class="error" role="alert">${html(error)}</p>` : '');
  return `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex"><title>${html(title)} · Morning Coffee</title><link rel="stylesheet" href="/admin.css">
  <style>:lang(km){font-family:Krasar,"Noto Sans Khmer","Khmer OS System",sans-serif}</style></head>
  <body${login ? ' class="admin-login"' : ''}>${login ? '' : `<header class="top"><a class="brand" href="/admin">Morning Coffee <span>Admin</span></a>
    <nav aria-label="Admin sections"><a href="/admin">Orders</a><a href="/admin?tab=menu">Menu items</a><a href="/admin?tab=promotions">Promotions</a></nav>
    <form action="/admin/logout" method="post"><button class="secondary">Sign out</button></form></header>`}
  <main>${login ? content : feedback + content}</main></body></html>`;
}

function loginPage(email = '', error = '', status = 200) {
  return page(shell('Sign in', `<section class="login-card" aria-labelledby="login-title"><div class="login-brand">
    <strong>Morning Coffee</strong><a href="/">Back to shop</a></div><div class="login-content"><h1 id="login-title">Admin sign in</h1>
    ${error ? `<p class="error" role="alert">${html(error)}</p>` : ''}
    ${post('/admin/login', input('Email', 'email', email, 'email', 'required autocomplete="username"')
      + input('Password', 'password', '', 'password', 'required autocomplete="current-password"') + button('Sign in'))}</div></section>`, { login: true }), status);
}

async function validSession(request, env) {
  if (!env.ADMIN_SESSION_KEY || !env.ADMIN_EMAIL) return false;
  const token = request.headers.get('Cookie')?.split(';').map(cookie => cookie.trim())
    .find(cookie => cookie.startsWith(cookieName + '='))?.slice(cookieName.length + 1);
  const parts = token?.split('.') ?? [];
  const [expires, nonce, signature] = parts;
  if (parts.length !== 3 || !/^\d+$/.test(expires) || !/^[a-f\d-]{36}$/.test(nonce) || Number(expires) <= Date.now()) return false;
  const expected = hex(await hmac(env.ADMIN_SESSION_KEY, env.ADMIN_EMAIL + '.' + expires + '.' + nonce));
  return matchesSecret(signature, expected);
}

function sameOrigin(request, env) {
  const origin = request.headers.get('Origin');
  return origin === new URL(request.url).origin || (env.SHOP_URL && origin === new URL(env.SHOP_URL).origin);
}

async function signIn(request, env) {
  const form = await request.formData();
  const email = String(form.get('email') ?? '').trim().toLowerCase();
  const password = String(form.get('password') ?? '');
  if (!env.ADMIN_PASSWORD_HASH || !env.ADMIN_SESSION_KEY || !env.ADMIN_EMAIL) {
    return loginPage(email, 'The admin account is being configured.', 503);
  }
  const minute = Math.floor(Date.now() / (15 * 60 * 1000));
  const ip = request.headers.get('CF-Connecting-IP') ?? 'unknown';
  const limiter = hex(await hmac(env.ADMIN_SESSION_KEY, ip + ':' + minute));
  const attempt = await sql(env, `INSERT INTO admin_login_attempts (window_key,hits,expires_at) VALUES (?,1,?)
    ON CONFLICT(window_key) DO UPDATE SET hits=hits+1 RETURNING hits`, limiter, minute + 1).first();
  if (attempt.hits > 5) return loginPage(email, 'Too many attempts. Try again in a few minutes.', 429);
  const inRange = new TextEncoder().encode(password).length <= 72;
  const passwordOK = inRange && await compare(password, env.ADMIN_PASSWORD_HASH.replace(/^\$2y\$/, '$2b$'));
  if (email !== env.ADMIN_EMAIL || !passwordOK) {
    await sql(env, 'DELETE FROM admin_login_attempts WHERE expires_at < ?', minute).run();
    return loginPage(email, 'The email or password is incorrect.', 401);
  }
  await sql(env, 'DELETE FROM admin_login_attempts WHERE window_key = ? OR expires_at < ?', limiter, minute).run();
  const expires = Date.now() + 8 * 60 * 60 * 1000;
  const nonce = crypto.randomUUID();
  const signature = hex(await hmac(env.ADMIN_SESSION_KEY, env.ADMIN_EMAIL + '.' + expires + '.' + nonce));
  return redirect('/admin', { 'Set-Cookie': cookieName + '=' + expires + '.' + nonce + '.' + signature + '; Max-Age=28800; ' + cookieFlags });
}

function dashboardTable(title, headings, rows, content = '', footer = '', notice = '') {
  return page(shell(title, (content || `<h1>${title}</h1>`)
    + `<div class="panel table-wrap"><table><thead><tr>${headings.map(value => `<th scope="col">${value}</th>`).join('')}</tr></thead>
      <tbody>${rows.join('') || `<tr><td colspan="${headings.length}">No records yet.</td></tr>`}</tbody></table></div><div class="pager">${footer}</div>`, { notice }));
}

async function dashboard(env, query) {
  const tab = query.get('tab') ?? 'orders';
  const before = Number(query.get('before')) || Number.MAX_SAFE_INTEGER;
  const notice = query.get('notice') ?? '';
  if (tab === 'menu') {
    const rows = await all(env, `SELECT m.*, c.name_en AS category_name FROM menu_items m JOIN menu_categories c ON c.slug=m.category
      WHERE m.id < ? ORDER BY m.id DESC LIMIT 26`, before);
    const heading = '<div class="page-head"><h1>Menu items</h1><div class="row"><a class="button secondary" href="/admin/menu/import">Import Excel</a><a class="button" href="/admin/menu/new">Add item</a></div></div>';
    const markup = rows.slice(0, 25).map(row => `<tr><td><div class="item-name">
      ${row.active && imageUrl(row) ? `<img src="${html(imageUrl(row))}" width="54" height="54" alt="">` : ''}
      <div><strong>${html(row.name_en)}</strong><small lang="km">${html(row.name_km)}</small></div></div></td>
      <td>${html(row.category_name)}</td><td>${dollars(row.price_cents)}</td><td>${row.active ? 'Visible' : 'Hidden'}</td>
      <td>${anchor('/admin/menu/' + row.id + '/edit', 'Edit')}</td></tr>`);
    return dashboardTable('Menu items', ['Item', 'Category', 'Price', 'Visibility', 'Edit'], markup, heading, pager('menu', rows), notice);
  }
  if (tab === 'promotions') {
    const rows = await all(env, 'SELECT * FROM promotions WHERE id < ? ORDER BY id DESC LIMIT 26', before);
    const compose = '<h1>Promotions</h1><section class="panel narrow">'
      + post('/admin/promotions', '<label>Message<textarea name="message" required maxlength="1600"></textarea></label>' + button('Save draft')) + '</section>';
    return dashboardTable('Promotions', ['Promotion', 'Message', 'Status'], rows.slice(0, 25).map(row =>
      `<tr><td>${anchor('/admin/promotions/' + row.id, '#' + row.id)}</td><td>${html(row.message.slice(0, 100))}</td><td>${row.queued_at ? 'Queued' : 'Draft'}</td></tr>`),
    compose, pager('promotions', rows), notice);
  }
  const rows = await all(env, `SELECT o.*, c.first_name, c.last_name, c.username
    FROM orders o LEFT JOIN telegram_customers c ON o.customer_key = 'telegram:' || c.telegram_user_id
    WHERE o.id < ? ORDER BY o.id DESC LIMIT 26`, before);
  const displayed = rows.slice(0, 25);
  await fillMissingProfiles(env, displayed);
  return dashboardTable('Pickup orders', ['Order', 'Telegram customer', 'Items', 'Total', 'Pickup (Phnom Penh)', 'Status'], displayed.map(order => {
    const view = customerOrder(order);
    const next = nextStatus[order.status];
    const form = next ? post('/admin/orders/' + order.id, `<div class="order-actions">
      ${button(actions[next], `name="status" value="${next}"`)}${button('Cancel', 'class="secondary" name="status" value="cancelled"')}</div>`) : '';
    const items = view.items.map(item => `<div>${item.qty} × ${html(item.name_en)}
      ${item.size ? `<small>${html(item.size)} · ${html(item.sugar)}% sweetness</small>` : ''}</div>`).join('');
    const pickup = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Phnom_Penh', dateStyle: 'medium', timeStyle: 'short' }).format(new Date(view.pickup_at));
    return `<tr><td><strong>${html(view.id)}</strong></td><td>${customerCell(order)}</td><td>${items}</td><td>${dollars(view.total)}</td><td>${pickup}</td>
      <td><strong style="text-transform:capitalize">${html(labelOf(order.status))}</strong>${form}</td></tr>`;
  }), '', pager('orders', rows), notice);
}

async function itemForm(env, id, query) {
  const item = id ? await one(env, 'SELECT * FROM menu_items WHERE id = ?', id) : {};
  requireThat(item, 404, 'Item not found.');
  const [categories, options] = await Promise.all([
    all(env, 'SELECT * FROM menu_categories ORDER BY name_en'),
    all(env, 'SELECT * FROM serving_options ORDER BY name_en'),
  ]);
  const menuPath = id ? '/admin/menu/' + id + '/edit' : '/admin/menu/new';
  const back = '?return=' + encodeURIComponent(menuPath);
  const optionsHtml = (rows, current, drinkFlags = false) => rows.map(row =>
    `<option value="${html(row.slug)}" ${row.slug === current ? 'selected' : ''} ${drinkFlags ? 'data-drink="' + row.is_drink + '"' : ''}>${html(row.name_en)}</option>`).join('');
  const usd = value => value == null ? '' : (value / 100).toFixed(2);
  const amountAttrs = 'inputmode="decimal" placeholder="0.00"';
  const title = id ? 'Edit item' : 'Add item';
  const action = id ? '/admin/menu/' + id : '/admin/menu/new';
  const kind = query.get('category') ?? item.category;
  const served = query.get('served') ?? item.temperature;
  return page(shell(title, `<div class="page-head"><h1>${title}</h1>${anchor('/admin?tab=menu', 'Back to menu items')}</div>
    <section class="panel narrow"><details class="item-add"><summary class="button secondary">Add</summary><div class="row">
    ${anchor('/admin/menu/categories/new' + back, 'Category')} ${anchor('/admin/menu/serving-options/new' + back, 'Serving')}</div></details>
    ${post(action, input('English name', 'name_en', item.name_en) + input('Khmer name', 'name_km', item.name_km)
      + `<label>Category<select required id="category" name="category"><option value="">Choose category</option>${optionsHtml(categories, kind, true)}</select></label>
        <label id="served-row">Served<select id="served" name="served"><option value="">Choose serving option</option>${optionsHtml(options, served)}</select></label>
        <div class="row">${input('S price', 'price_s', usd(item.small_price_cents), 'text', amountAttrs)}
        ${input('<span id="price-label">Price</span>', 'price', usd(item.price_cents), 'text', 'required ' + amountAttrs)}
        ${input('L price', 'price_l', usd(item.large_price_cents), 'text', amountAttrs)}</div>
        <label>Poster image<input type="file" name="poster" accept="image/jpeg,image/png,image/webp"></label>
        <label>Visible in the Mini App<select name="active"><option value="yes">Yes</option><option value="no" ${item.active === 0 ? 'selected' : ''}>No</option></select></label>`
      + button('Save item'), 'enctype="multipart/form-data"')}</section>
    <script>
      const category = document.getElementById('category');
      function updateType() {
        const drink = category.selectedOptions[0]?.dataset.drink === '1';
        document.getElementById('price-label').textContent = drink ? 'M price' : 'Price';
        const controls = Array.from(document.querySelectorAll('#served, [name="price_s"], [name="price_l"]'));
        for (const control of controls) {
          control.closest('label').hidden = !drink;
          control.disabled = !drink;
          control.required = drink;
        }
      }
      category.addEventListener('change', updateType);
      updateType();
    </script>`, { notice: query.get('notice') }));
}

function menuOptionForm(mode, safeReturn) {
  const category = mode === 'categories';
  const title = category ? 'Add category' : 'Add serving option';
  const params = '?return=' + encodeURIComponent(safeReturn);
  return page(shell(title, `<div class="page-head"><h1>${title}</h1>${anchor(safeReturn, 'Back to item')}</div>
    <section class="panel narrow">${post('/admin/menu/' + mode + '/new' + params, input('English name', 'name_en') + input('Khmer name', 'name_km')
    + (category ? '<label>Item type<select name="category_type"><option value="standard">Fixed-price item</option><option value="drink">Customizable drink</option></select></label>' : '')
    + button('Save'))}</section>`));
}

async function importForm(env) {
  const [categories, serving] = await Promise.all([all(env, 'SELECT * FROM menu_categories ORDER BY name_en'), all(env, 'SELECT slug FROM serving_options ORDER BY slug')]);
  return page(shell('Import items', `<div class="page-head"><h1>Import items</h1>${anchor('/admin?tab=menu', 'Back to menu items')}</div>
    <section class="panel narrow"><a class="button secondary" href="/admin/menu/import/template">Download sample Excel file</a>
    <p>Replace the sample rows on the Items sheet. Keep the headings and upload up to 500 products.</p>
    ${post('/admin/menu/import', '<label>Excel workbook (.xlsx)<input type="file" name="workbook" accept=".xlsx" required></label>' + button('Import items'), 'enctype="multipart/form-data"')}
    </section><section class="panel narrow import-guide"><h2>Category and serving values</h2>
    <ul>${categories.map(row => '<li>' + html(row.name_en) + ' · ' + html(row.slug) + ' · ' + (row.is_drink ? 'drink' : 'standard') + '</li>').join('')}</ul>
    <p>Serving options: ${html(serving.map(row => row.slug).join(', '))}</p></section>`));
}

export async function admin(request, env, ctx, asset) {
  const { pathname: path, searchParams: query } = new URL(request.url);
  const method = request.method;
  const signedIn = await validSession(request, env);
  if (path === '/admin/login' && method === 'GET') return signedIn ? redirect('/admin') : loginPage();
  if (method !== 'GET' && (method !== 'POST' || !sameOrigin(request, env))) return page('This request could not be verified.', 403);
  if (path === '/admin/login') return signIn(request, env);
  if (!signedIn) return redirect('/admin/login');
  if (path === '/admin/logout' && method === 'POST') return redirect('/admin/login', { 'Set-Cookie': cookieName + '=; Max-Age=0; ' + cookieFlags });
  const menuNotice = text => redirect('/admin?tab=menu&notice=' + encodeURIComponent(text));
  const promoNotice = text => redirect('/admin?tab=promotions&notice=' + encodeURIComponent(text));
  try {
    if (path === '/admin' && method === 'GET') return dashboard(env, query);
    if (path === '/admin/menu/import/template' && method === 'GET') return asset('morning-coffee-item-import.xlsx', true);
    if (path === '/admin/menu/import') {
      if (method === 'GET') return importForm(env);
      const count = await importProducts(env, (await request.formData()).get('workbook'));
      return menuNotice(count + (count === 1 ? ' item imported.' : ' items imported.'));
    }
    const option = /^\/admin\/menu\/(categories|serving-options)\/new$/.exec(path);
    if (option) {
      const candidate = query.get('return') ?? '';
      const safeReturn = /^\/admin\/menu\/(new|\d+\/edit)$/.test(candidate) ? candidate : '/admin/menu/new';
      if (method === 'GET') return menuOptionForm(option[1], safeReturn);
      const code = await saveMenuOption(env, option[1], await request.formData());
      return redirect(safeReturn + '?' + (option[1] === 'categories' ? 'category' : 'served') + '=' + encodeURIComponent(code));
    }
    const edit = /^\/admin\/menu\/(\d+)\/edit$/.exec(path);
    if (method === 'GET' && (edit || path === '/admin/menu/new')) return itemForm(env, edit ? Number(edit[1]) : null, query);
    const item = /^\/admin\/menu\/(\d+)$/.exec(path);
    if (method === 'POST' && (item || path === '/admin/menu/new')) {
      await saveProduct(env, await request.formData(), item ? Number(item[1]) : null);
      return menuNotice('Menu item saved.');
    }
    const number = /^\/admin\/orders\/(\d+)$/.exec(path);
    if (number && method === 'POST') {
      const { order, changed } = await setOrderStatus(env, Number(number[1]), (await request.formData()).get('status'));
      const result = changed ? await notifyOrder(env, order) : {};
      const failed = [result.customer === false && 'customer', result.staff === false && 'staff group'].filter(Boolean);
      return redirect('/admin?notice=' + encodeURIComponent(orderNumber(order) + ' · ' + labelOf(order.status)
        + (failed.length ? '. Telegram could not notify ' + failed.join(' and ') + '.' : '.')));
    }
    if (path === '/admin/promotions' && method === 'POST') {
      const text = String((await request.formData()).get('message') ?? '').trim();
      requireThat(text && text.length <= 1600, 422, 'Enter a promotion of up to 1,600 characters.');
      const draft = await sql(env, 'INSERT INTO promotions (message, created_at) VALUES (?, ?) RETURNING id', text, now()).first();
      return redirect('/admin/promotions/' + draft.id);
    }
    const promotion = /^\/admin\/promotions\/(\d+)(?:\/(queue|deliver))?$/.exec(path);
    if (promotion) {
      const id = Number(promotion[1]);
      const draft = await one(env, 'SELECT * FROM promotions WHERE id = ?', id);
      requireThat(draft, 404, 'Promotion not found.');
      if (method === 'POST' && promotion[2] === 'queue') {
        const queued = await queuePromotion(env, id);
        if (queued) ctx.waitUntil(deliverPromotions(env));
        return promoNotice(queued ? 'Promotion queued for subscribed customers.' : 'This promotion is already queued.');
      }
      if (method === 'POST' && promotion[2] === 'deliver') {
        const count = await deliverPromotions(env);
        return promoNotice(count + ' promotion messages sent.');
      }
      if (method === 'GET') {
        const counts = await all(env, 'SELECT state, count(*) AS total FROM promotion_deliveries WHERE promotion_id = ? GROUP BY state', id);
        const summary = counts.map(row => `<li>${html(row.state)} · ${row.total}</li>`).join('');
        return page(shell('Promotion #' + id, `<h1>Promotion #${id}</h1><section class="panel narrow"><p class="message">${html(draft.message)}</p>
        ${summary ? '<ul>' + summary + '</ul>' : ''}
        ${draft.queued_at ? post(path + '/deliver', button('Send next batch')) : post(path + '/queue', button('Queue promotion'))}</section>`));
      }
    }
    return page(shell('Page not found', '<h1>Page not found</h1>'), 404);
  } catch (error) {
    if (!error.status) throw error;
    const back = path.includes('/import') ? '/admin/menu/import' : path.includes('/menu') ? '/admin?tab=menu' : '/admin';
    return page(shell('Check your request', `<h1>Check your request</h1><p>${anchor(back, 'Go back')}</p>`, { error: error.message }), error.status);
  }
}
