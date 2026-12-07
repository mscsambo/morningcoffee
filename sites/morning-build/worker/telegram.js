import {
  actions, all, changed, customerOrder, dollars, html, json, languageOf,
  matchesSecret, nextStatus, now, one, orderNumber, rememberCustomer, requireThat, scriptValue, sql,
} from './core.js';

const openLabels = { en: 'Open App', km: 'បើកអេប' };
const startLabels = { en: 'Start', km: 'ចាប់ផ្តើម' };
const statusLabels = { placed: '🛒 New order', accepted: '✅ Accepted', ready: '☕ Ready for pickup', delivered: '📦 Delivered · Picked up', cancelled: 'Cancelled' };
const customerMessages = {
  placed: "We received your order. Pay at pickup.\nយើងបានទទួលការកម្មង់របស់អ្នក។ បង់ប្រាក់ពេលមកយក។",
  accepted: 'Seller accept order\nកាម្មង់របស់អ្នក ត្រូវបានលក់ទទួល បាននឹងកំពុងរៀបចំ',
  ready: 'Order ready\nកាម្មង់របស់អ្នក ត្រូវបានរៀបចំរួចរាល់អ្នកអាចទៅយកបាន',
  delivered: 'Order delivered\nអរគុណការកម្មង់របស់អ្នកបានទទួលរួចរាល់ អរគុណសម្រាប់ការគាំទ្រ Morning Cafe',
};

export function mainAppLink(env) {
  return 'https://t.me/' + (env.TELEGRAM_BOT_USERNAME || 'MorningCafe8Bot') + '?startapp';
}
export async function bot(env, method, body) {
  requireThat(/^\d+:[A-Za-z0-9_-]+$/.test(env.TELEGRAM_BOT_TOKEN ?? ''), 503, 'Telegram is being configured.');
  const response = await fetch('https://api.telegram.org/bot' + env.TELEGRAM_BOT_TOKEN + '/' + method, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body),
    signal: AbortSignal.timeout(6000),
  });
  const result = await response.json();
  if (!response.ok || !result.ok) {
    const problem = new Error('Telegram ' + method + ' returned HTTP ' + response.status);
    problem.retryAfter = result.parameters?.retry_after;
    throw problem;
  }
  return result.result;
}

async function send(env, chat, text, reply_markup) {
  try {
    await bot(env, 'sendMessage', { chat_id: chat, text, reply_markup });
    return true;
  } catch (error) {
    console.error('Telegram message failed:', error.name);
    return false;
  }
}

function shopRoot(env) {
  return new URL(env.SHOP_URL).origin;
}
async function installChatMenu(env, chat, language, hasMainApp) {
  await bot(env, 'setChatMenuButton', {
    chat_id: chat,
    menu_button: {
      type: 'web_app',
      text: hasMainApp ? startLabels[language] : openLabels[language],
      web_app: { url: shopRoot(env) + (hasMainApp ? '/telegram/start?lang=' + language : '/') },
    },
  });
}
export async function welcome(env, chat, language, refreshOnly = false) {
  const text = refreshOnly
    ? (language === 'km' ? 'ចុច បើកអេប ដើម្បីមើលម៉ឺនុយ។' : 'Use Open App to browse the menu.')
    : 'Welcome to Morning Coffee! ☕ Browse the menu and order for pickup.\nសូមស្វាគមន៍មកកាន់ Morning Coffee!\nSend /offers if you would like to receive promotions.';
  const botProfile = await bot(env, 'getMe', {}).catch(() => null);
  const hasMainApp = botProfile?.has_main_web_app === true;
  const instructions = hasMainApp ? '' : (language === 'km'
    ? '\nសម្រាប់កម្មង់ ឬមើលប្រវត្តិ សូមចុច បើកអេប នៅខាងឆ្វេងប្រអប់សារ។'
    : '\nTo order or see order history, tap Open App to the left of the message box.');
  const keyboard = {
    keyboard: [[{ text: openLabels[language], web_app: { url: shopRoot(env) + (hasMainApp ? '/telegram/open?lang=' + language : '/?lang=' + language) } }]],
    is_persistent: true, resize_keyboard: true,
  };
  const result = await Promise.allSettled([send(env, chat, text + instructions, keyboard), installChatMenu(env, chat, language, hasMainApp)]);
  return result[0].status === 'fulfilled' && result[0].value;
}

export async function announceOrder(env, order, customerNotified = null) {
  if (!/^-\d+$/.test(env.TELEGRAM_ADMIN_CHAT_ID ?? '')) return null;
  const orderView = customerOrder(order);
  const pickup = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Phnom_Penh', dateStyle: 'medium', timeStyle: 'short' }).format(new Date(order.pickup_at));
  const items = orderView.items.map(item => item.qty + ' × ' + item.name_en
    + (item.size ? ' (' + item.size + ', ' + item.sugar + '% sweetness)' : '')).join('\n');
  const body = (statusLabels[order.status] + ' · #' + orderView.id + '\nPickup ' + pickup + ' · ' + dollars(orderView.total) + '\n' + items).slice(0, 3900)
    + (customerNotified === false ? '\nCustomer notification could not be sent in Telegram.' : '');
  const next = nextStatus[order.status];
  const keyboard = next ? { inline_keyboard: [[{ text: actions[next], callback_data: 'order:' + next + ':' + order.id }]] } : undefined;
  return send(env, env.TELEGRAM_ADMIN_CHAT_ID, body, keyboard);
}

export async function notifyOrder(env, order) {
  const chat = /^telegram:(\d+)$/.exec(order.customer_key)?.[1];
  const message = customerMessages[order.status];
  const customer = chat && message
    ? await send(env, chat, 'Morning Coffee · #' + orderNumber(order) + '\n' + message)
    : null;
  return { customer, staff: await announceOrder(env, order, customer) };
}

export async function setOrderStatus(env, id, status) {
  const order = await one(env, 'SELECT * FROM orders WHERE id = ?', id);
  requireThat(order, 404, 'Order not found.');
  if (order.status === status) return { order, changed: false };
  const next = nextStatus[order.status];
  requireThat(next && (status === next || status === 'cancelled'), 409, 'This action is unavailable for the current order status.');
  const result = await sql(env, 'UPDATE orders SET status = ? WHERE id = ? AND status = ?', status, id, order.status).run();
  requireThat(changed(result), 409, 'The order changed. Refresh and try again.');
  return { order: { ...order, status }, changed: true };
}

async function isStaff(env, chat, user) {
  try {
    const membership = await bot(env, 'getChatMember', { chat_id: chat, user_id: user });
    return ['creator', 'administrator'].includes(membership.status);
  } catch {
    return false;
  }
}

export async function queuePromotion(env, id) {
  const stamp = now();
  const [update] = await env.DB.batch([
    sql(env, 'UPDATE promotions SET queued_at = ? WHERE id = ? AND queued_at IS NULL', stamp, id),
    sql(env, `INSERT OR IGNORE INTO promotion_deliveries (promotion_id, chat_id, updated_at)
      SELECT ?, s.chat_id, ? FROM offer_subscribers s JOIN promotions p ON p.id = ? AND p.queued_at = ?
      WHERE s.subscribed = 1`, id, stamp, id, stamp),
  ]);
  return changed(update);
}

export async function deliverPromotions(env, limit = 12) {
  const rows = await all(env, `SELECT d.promotion_id, d.chat_id, p.message, s.subscribed FROM promotion_deliveries d
    JOIN promotions p ON p.id = d.promotion_id LEFT JOIN offer_subscribers s ON s.chat_id = d.chat_id
    WHERE d.state = 'pending' ORDER BY d.promotion_id, d.chat_id LIMIT ?`, limit);
  let sent = 0;
  for (const row of rows) {
    const update = async (state, from) => sql(env, 'UPDATE promotion_deliveries SET state = ?, updated_at = ? WHERE promotion_id = ? AND chat_id = ? AND state = ?',
      state, now(), row.promotion_id, row.chat_id, from).run();
    const claim = await update(row.subscribed ? 'sending' : 'skipped', 'pending');
    if (!row.subscribed || !changed(claim)) continue;
    try {
      const current = await one(env, 'SELECT subscribed FROM offer_subscribers WHERE chat_id = ?', row.chat_id);
      if (!current?.subscribed) {
        await update('skipped', 'sending');
        continue;
      }
      await bot(env, 'sendMessage', { chat_id: row.chat_id, text: row.message });
      await update('sent', 'sending');
      sent++;
    } catch (error) {
      await update(error.retryAfter ? 'pending' : 'failed', 'sending');
      if (error.retryAfter) break;
    }
  }
  return sent;
}

export async function handleWebhook(request, env, ctx) {
  requireThat(matchesSecret(request.headers.get('X-Telegram-Bot-Api-Secret-Token'), env.TELEGRAM_WEBHOOK_SECRET), 403, 'Invalid webhook.');
  const update = await request.json();
  const cb = update.callback_query;
  if (cb) {
    const chat = cb.message?.chat?.id;
    const respond = async text => bot(env, 'answerCallbackQuery', { callback_query_id: cb.id, text }).catch(() => {});
    if (String(chat) !== env.TELEGRAM_ADMIN_CHAT_ID || !await isStaff(env, chat, cb.from?.id)) {
      await respond('Only admins in the configured staff group can do this.');
      return json({ ok: true });
    }
    const action = /^(order:(accepted|ready|delivered)|promotion:queue):(\d+)$/.exec(cb.data ?? '');
    if (!action) {
      await respond('This action is unavailable.');
      return json({ ok: true });
    }
    const id = Number(action[3]);
    try {
      if (action[1] === 'promotion:queue') {
        const didQueue = await queuePromotion(env, id);
        await respond(didQueue ? 'Promotion queued.' : 'Promotion already queued.');
        if (didQueue) ctx.waitUntil(deliverPromotions(env));
      } else {
        const result = await setOrderStatus(env, id, action[2]);
        await respond(result.changed ? actions[result.order.status] : 'Order already updated.');
        if (result.changed) await notifyOrder(env, result.order);
      }
      await bot(env, 'editMessageReplyMarkup', {
        chat_id: chat, message_id: cb.message.message_id, reply_markup: { inline_keyboard: [] },
      }).catch(() => {});
    } catch (error) {
      await respond(error.status === 409 ? 'This action is no longer available for the order.' : 'Could not update this order.');
    }
    return json({ ok: true });
  }

  const message = update.message;
  const id = message?.chat?.id;
  if (!Number.isSafeInteger(id) || typeof message.text !== 'string') return json({ ok: true });
  const text = message.text.trim();
  const command = text.split(/\s/, 1)[0].split('@', 1)[0].toLowerCase();
  if (['group', 'supergroup'].includes(message.chat.type)) {
    if (message.sender_chat || !['/staffid', '/promotion', '/broadcast'].includes(command)) return json({ ok: true });
    if ((command !== '/staffid' && String(id) !== env.TELEGRAM_ADMIN_CHAT_ID) || !await isStaff(env, id, message.from?.id)) return json({ ok: true });
    if (command === '/staffid') await send(env, id, 'Staff group ID: ' + id);
    else {
      const draft = text.replace(/^\S+\s*/, '');
      if (!draft || draft.length > 1600) await send(env, id, 'Send /promotion followed by up to 1,600 characters.');
      else {
        await sql(env, 'INSERT OR IGNORE INTO promotions (source_update, message, created_at) VALUES (?, ?, ?)', String(update.update_id), draft, now()).run();
        const row = await one(env, 'SELECT id FROM promotions WHERE source_update = ?', String(update.update_id));
        await send(env, id, 'Promotion preview\n\n' + draft, { inline_keyboard: [[{ text: 'Queue promotion', callback_data: 'promotion:queue:' + row.id }]] });
      }
    }
  } else if (message.chat.type === 'private') {
    if (['/start', '/menu'].includes(command) || Object.values(openLabels).includes(text)) {
      const saved = await rememberCustomer(env, id, message.from?.id === id ? message.from : null);
      const ok = await welcome(env, id, saved.language ?? languageOf(message.from?.language_code));
      return json({ ok }, ok ? 200 : 502);
    }
    if (['/offers', '/stopoffers'].includes(command)) {
      const subscribed = command === '/offers';
      await sql(env, 'INSERT INTO offer_subscribers (chat_id, subscribed) VALUES (?, ?) ON CONFLICT(chat_id) DO UPDATE SET subscribed=excluded.subscribed', String(id), Number(subscribed)).run();
      await send(env, id, subscribed ? 'Subscribed to Morning Coffee offers. Send /stopoffers anytime to unsubscribe.' : 'Unsubscribed from Morning Coffee offers.');
    }
    if (command === '/orders') {
      const recent = await all(env, 'SELECT * FROM orders WHERE customer_key = ? ORDER BY id DESC LIMIT 5', 'telegram:' + id);
      await send(env, id, recent.map(order => '#' + orderNumber(order) + ' · ' + statusLabels[order.status] + ' · ' + dollars(order.total_cents)).join('\n') || 'You have no orders yet.');
    }
  }
  return json({ ok: true });
}

export function telegramPage(kind, env, lang) {
  const start = kind === 'start';
  const title = start ? startLabels[lang] : openLabels[lang];
  const link = mainAppLink(env);
  const pending = lang === 'km' ? 'កំពុងធ្វើបច្ចុប្បន្នភាពបត…' : 'Refreshing the bot…';
  const error = lang === 'km' ? 'សូមចុច ចាប់ផ្តើម ក្នុងការជជែកជាមួយបត។' : 'Open Start from your Telegram bot chat.';
  return `<!doctype html><html lang="${lang}"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>${title} · Morning Coffee</title><style>body{min-height:95vh;display:grid;place-items:center;margin:0;background:var(--tg-theme-bg-color,#fff8ee);color:var(--tg-theme-text-color,#302419);font:1rem system-ui}a{color:inherit}</style>
  <script src="https://telegram.org/js/telegram-web-app.js"></script>
  ${start ? `<p id="status" role="status">${pending}</p>` : `<a href="${html(link)}">${title}</a>`}
  <script>
    const app = window.Telegram?.WebApp;
    app?.ready();
    ${start ? `(async () => {
      try {
        if (!app?.initData) throw Error();
        const response = await fetch('/telegram/start',{method:'POST',headers:{'Content-Type':'application/json','X-Telegram-Init-Data':app.initData},body:'{}'});
        if (!response.ok) throw Error();
        app.close();
      } catch {document.getElementById('status').textContent=${scriptValue(error)};}
    })();` : `if (app?.platform && app.platform !== 'unknown') app.openTelegramLink(${scriptValue(link)});`}
  </script></html>`;
}
