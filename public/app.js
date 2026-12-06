const $ = id => document.getElementById(id);
const tr = (en, km) => lang === 'km' ? km : en;
const money = cents => '$' + (cents / 100).toFixed(2);
const {menu: catalog, categories, servingOptions, localCheckout, sizes, sweetness: sweetnessLevels, pickupMinutes} = window.shopConfig;
const categoryNames = new Map(categories.map(([key, en, km]) => [key, [en, km]]));
const servingNames = new Map(servingOptions.map(([key, en, km]) => [key, [en, km]]));
const webApp = window.Telegram?.WebApp;
const initData = webApp?.initData || '';
webApp?.ready();
webApp?.expand();
const defaultSize = 'M';
const defaultSweetness = '100';
const cart = new Map();
let lang = webApp?.initDataUnsafe?.user?.language_code?.startsWith('km') ? 'km' : 'en';
let category = '', active = null, timer, pendingOrder = null, placing = false;
let screen = 'shop';
const orderHistory = {orders: [], next: null, loading: false, error: '', request: 0};
const account = {profile: null, loading: false, error: ''};

async function request(path, body = {}) {
  const response = await fetch(path, {
    method: 'POST',
    headers: {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
      'X-Telegram-Init-Data': initData
    },
    body: JSON.stringify(body)
  });
  if (response.status === 419) throw new Error(tr('Refresh the page and open your order history before trying again.','សូមបើកទំព័រឡើងវិញ រួចពិនិត្យប្រវត្តិការកម្មង់មុនសាកល្បងម្ដងទៀត។'));
  const result = await response.json();
  if (!response.ok) throw new Error(result.message || tr('Could not complete your request.','មិនអាចបំពេញសំណើបានទេ។'));
  return {data: result, headers: response.headers};
}
const nameOf = id => tr(...catalog[id].slice(0, 2));
const optionName = ({size, sugar}) => {
  if (!size) return '';
  return size + ' · ' + tr('Sweetness','កម្រិតផ្អែម') + ' ' + sugar + '%';
};
const priceOf = ({id, size}) => catalog[id][6][size] ?? catalog[id][2];
const sum = items => items.reduce((total, item) => total + priceOf(item) * item.qty, 0);
function escapeHtml(value) {
  const span = document.createElement('span');
  span.textContent = value;
  return span.innerHTML;
}
function renderProduct(id, item) {
  const [, , price, categoryKey, servingKey, photo, sizePrices] = item;
  const categoryName = categoryNames.get(categoryKey);
  const servingName = servingNames.get(servingKey);
  const details = [categoryName, servingName].filter(Boolean).map(names => tr(...names)).join(' · ');
  const prices = Object.values(sizePrices);
  const lowestPrice = prices.length ? Math.min(...prices) : price;
  const pricePrefix = prices.some(amount => amount > lowestPrice) ? tr('From ', 'ចាប់ពី ') : '';
  const card = document.createElement('button');
  card.type = 'button';
  card.className = 'product';
  card.dataset.item = id;
  card.innerHTML = '<span class="product-media"></span>'
    + '<span class="product-info">'
    + (details ? '<span class="product-meta">' + escapeHtml(details) + '</span>' : '')
    + '<span class="product-name">' + escapeHtml(nameOf(id)) + '</span>'
    + '<span class="product-bottom"><span class="product-price">' + pricePrefix + money(lowestPrice)
    + '</span><span class="product-action" aria-hidden="true">+</span></span></span>';
  const media = card.querySelector('.product-media');
  media.setAttribute('aria-hidden', 'true');
  media.textContent = servingKey ? '☕︎' : '◇';
  if (photo) {
    const image = document.createElement('img');
    image.src = photo;
    image.alt = '';
    image.loading = 'lazy';
    image.decoding = 'async';
    image.addEventListener('error', () => image.remove(), {once: true});
    media.append(image);
  }
  return card;
}
function render() {
  document.documentElement.lang = lang;
  document.querySelectorAll('[data-en]').forEach(el => el.textContent = el.dataset[lang]);
  $('language').textContent = tr('ខ្មែរ','English');
  $('language').setAttribute('aria-label', tr('Switch to Khmer','Switch to English'));
  const filters = [['', 'All', 'ទាំងអស់'], ...categories].map(([key, en, km]) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.dataset.category = key;
    button.classList.toggle('selected', key === category);
    button.setAttribute('aria-pressed', key === category);
    button.textContent = tr(en, km);
    return button;
  });
  $('filters').replaceChildren(...filters);
  const products = Object.entries(catalog)
    .filter(([, item]) => !category || category === item[3])
    .map(([id, item]) => renderProduct(id, item));
  $('products').replaceChildren(...products);
  if (!products.length) {
    const empty = document.createElement('p');
    empty.className = 'menu-empty';
    empty.textContent = tr('No items in this category.','មិនមានមុខម្ហូបក្នុងប្រភេទនេះទេ។');
    $('products').append(empty);
  }
  renderCart();
  if (screen === 'order') renderHistory();
  if (screen === 'profile') renderProfile();
}
function renderCart() {
  const items = [...cart.values()];
  const count = items.reduce((qty, item) => qty + item.qty, 0);
  $('cart').disabled = count === 0;
  $('cart-tray').hidden = screen !== 'shop' || count === 0;
  $('cart').innerHTML = '<span>' + tr('View cart','មើលកន្ត្រក') + ' · ' + count + '</span><span>' + money(sum(items)) + '</span>';
}
function notify(message) {
  $('notice').textContent = message;
  clearTimeout(timer);
  timer = setTimeout(() => $('notice').textContent = '', 2400);
}
function show(title, content) {
  $('panel').innerHTML = '<div class="modal-head"><h2 id="dialog-title">' + title + '</h2><button class="close" type="button" data-close aria-label="' + tr('Close','បិទ') + '">×</button></div>' + content;
  $('dialog').setAttribute('aria-labelledby','dialog-title');
  if (!$('dialog').open) $('dialog').showModal();
}
const choice = (field, value, label, checked = false) => '<label><input type="radio" name="' + field + '" value="' + value + '"' + (checked ? ' checked' : '') + '>' + label + '</label>';
function customize(id) {
  active = id;
  const drink = catalog[id][4];
  const itemCategory = categoryNames.get(catalog[id][3]);
  const servingOption = servingNames.get(drink);
  let choices = '';
  if (drink) {
    const sizeOptions = sizes.map(size =>
      choice('size', size, size + ' · ' + money(priceOf({id, size})), size === defaultSize)
    );
    const sweetnessOptions = sweetnessLevels.map(level => choice('sugar', level, level + '%', level === defaultSweetness));
    choices = `<fieldset><legend>${tr('Size','ទំហំ')}</legend><div class="choices">${sizeOptions.join('')}</div></fieldset>
      <fieldset><legend>${tr('Sweetness','កម្រិតផ្អែម')}</legend><div class="choices">${sweetnessOptions.join('')}</div></fieldset>`;
  }
  const serving = drink === 'iced' ? tr('Served over ice','បម្រើជាមួយទឹកកក')
    : drink === 'hot' ? tr('Served hot','បម្រើក្តៅ')
    : servingOption ? tr(...servingOption)
    : itemCategory && tr(...itemCategory);
  const initialPrice = priceOf({id, size: drink ? defaultSize : null});
  show(escapeHtml(nameOf(id)), '<form id="customize">' + (serving ? '<p class="muted">' + escapeHtml(serving) + '</p>' : '') + choices + '<button class="primary"><span>' + tr('Add to cart','បន្ថែមទៅកន្ត្រក') + '</span><span id="item-price">' + money(initialPrice) + '</span></button></form>');
}
function checkout(selected = pickupMinutes[0]) {
  if (!initData && !localCheckout) {
    show(tr('Open in Telegram','បើកក្នុង Telegram'), '<p>' + tr('Open this menu from the shop’s Telegram bot to place your order.','សូមបើកម៉ឺនុយពី Telegram Bot របស់ហាង ដើម្បីកម្មង់។') + '</p>');
    return;
  }
  const items = [...cart.values()];
  if (!items.length) {
    show(tr('Your cart','កន្ត្រករបស់អ្នក'), '<p>' + tr('Your cart is empty.','កន្ត្រកនៅទទេ។') + '</p>');
    return;
  }
  const rows = [...cart.entries()].map(([key, item]) => '<div class="line"><div><b>' + escapeHtml(nameOf(item.id)) + '</b><small>' + [optionName(item),money(priceOf(item))].filter(Boolean).join(' · ') + '</small></div><div class="step"><button type="button" data-key="' + key + '" data-delta="-1" aria-label="' + tr('Remove one','ដកចេញមួយ') + '">−</button><span>' + item.qty + '</span><button type="button" data-key="' + key + '" data-delta="1" aria-label="' + tr('Add one','បន្ថែមមួយ') + '">+</button></div></div>').join('');
  const options = pickupMinutes.map(minutes => '<option value="' + minutes + '"' + (minutes === selected ? ' selected' : '') + '>' + tr('In ' + minutes + ' minutes', 'ក្នុងរយៈពេល ' + minutes + ' នាទី') + '</option>').join('');
  show(tr('Your cart','កន្ត្រករបស់អ្នក'), '<form id="checkout">' + rows + '<label class="pickup">' + tr('Pickup time','ពេលមកយក') + '<select name="pickup">' + options + '</select></label><p class="muted">' + tr('Pay at pickup','បង់ប្រាក់ពេលមកយក') + '</p><p class="muted" id="checkout-error" role="alert"></p><button class="primary"><span>' + tr('Place order','ដាក់ការកម្មង់') + '</span><b>' + money(sum(items)) + '</b></button></form>');
}
function orderSummary(order) {
  const statuses = {
    placed:tr('Placed','បានកម្មង់'), preparing:tr('Preparing','កំពុងរៀបចំ'),
    ready:tr('Ready for pickup','រួចរាល់សម្រាប់មកយក'), completed:tr('Completed','បានបញ្ចប់'), cancelled:tr('Cancelled','បានលុបចោល')
  };
  const status = Object.hasOwn(statuses, order.status) ? order.status : 'placed';
  const time = new Intl.DateTimeFormat(lang === 'km' ? 'km-KH' : 'en-GB', {
    dateStyle:'medium', timeStyle:'short', timeZone:'Asia/Phnom_Penh'
  }).format(new Date(order.pickup_at));
  return '<span class="order-summary"><strong>#' + escapeHtml(order.id) + '</strong>'
    + '<span class="order-badge is-' + status + '">' + statuses[status] + '</span>'
    + '<strong class="order-total">' + money(order.total) + '</strong></span>'
    + '<span class="order-time">' + tr('Pickup','មកយក') + ' · ' + time + '</span>';
}
function orderItems(order) {
  return order.items.map(item => '<div class="order-line"><span>' + item.qty + ' × '
    + escapeHtml(tr(item.name_en,item.name_km))
    + (item.size ? '<small>' + escapeHtml(optionName(item)) + '</small>' : '')
    + '</span><strong>' + money(item.unit_cents * item.qty) + '</strong></div>').join('');
}
function renderHistory() {
  const list = $('order-history');
  const expanded = new Set([...list.querySelectorAll('details[open]')].map(order => order.dataset.order));
  const firstDraw = list.childElementCount === 0;
  list.replaceChildren(...orderHistory.orders.map((order, index) => {
    const details = document.createElement('details');
    details.className = 'order-card';
    details.dataset.order = order.id;
    details.open = expanded.has(order.id) || (firstDraw && index === 0);
    details.innerHTML = '<summary>' + orderSummary(order) + '</summary>' + orderItems(order);
    return details;
  }));
  const available = initData || localCheckout;
  let message = '';
  if (!available) message = tr('Open the Mini App in Telegram to see your orders.','សូមបើកកម្មវិធីក្នុង Telegram ដើម្បីមើលការកម្មង់របស់អ្នក។');
  else if (orderHistory.loading) message = tr('Loading orders…','កំពុងផ្ទុកការកម្មង់…');
  else if (orderHistory.error) message = orderHistory.error;
  else if (!orderHistory.orders.length) message = tr('You have no orders yet.','អ្នកមិនទាន់មានការកម្មង់ទេ។');
  $('order-status').textContent = message;
  const more = $('order-more');
  more.hidden = !available || (!orderHistory.next && !orderHistory.error);
  more.disabled = orderHistory.loading;
  more.textContent = orderHistory.error ? tr('Try again','សាកល្បងម្តងទៀត') : tr('Load older orders','ផ្ទុកការកម្មង់ចាស់ៗ');
}
async function loadHistory(before = null) {
  const requestId = ++orderHistory.request;
  if (before === null) {
    orderHistory.orders = [];
    orderHistory.next = null;
  }
  orderHistory.error = '';
  orderHistory.loading = Boolean(initData || localCheckout);
  renderHistory();
  if (!orderHistory.loading) return;
  try {
    const {data, headers} = await request('/orders/query', before === null ? {} : {before});
    if (requestId !== orderHistory.request) return;
    orderHistory.orders.push(...data);
    orderHistory.next = headers.get('X-Next-Order-Cursor');
  } catch (error) {
    if (requestId === orderHistory.request) orderHistory.error = error.message;
  } finally {
    if (requestId === orderHistory.request) {
      orderHistory.loading = false;
      renderHistory();
    }
  }
}
function renderProfile() {
  const content = $('profile-content');
  const status = $('profile-status');
  content.replaceChildren();
  status.textContent = '';
  if (!initData && !localCheckout) {
    status.textContent = tr('Open the Mini App in Telegram to see your profile.','សូមបើកកម្មវិធីក្នុង Telegram ដើម្បីមើលព័ត៌មានផ្ទាល់ខ្លួន។');
    return;
  }
  if (account.loading || account.error) {
    status.textContent = account.error || tr('Loading profile…','កំពុងផ្ទុកព័ត៌មានផ្ទាល់ខ្លួន…');
    return;
  }
  const names = [account.profile?.first_name, account.profile?.last_name].filter(Boolean);
  const username = account.profile?.username;
  const label = initData ? tr('Telegram account','គណនី Telegram') : tr('Local test session','សម័យសាកល្បងក្នុងមូលដ្ឋាន');
  const name = names.join(' ') || (username && '@' + username) || label;
  const initials = names.map(part => Array.from(part)[0]).join('') || '●';
  content.innerHTML = '<div class="profile-card"><span class="profile-avatar" aria-hidden="true">' + escapeHtml(initials)
    + '</span><div><strong>' + escapeHtml(name) + '</strong>'
    + (name !== label ? '<p>' + label + '</p>' : '')
    + (username && names.length ? '<p>' + escapeHtml('@' + username) + '</p>' : '') + '</div></div>';
}
async function loadProfile() {
  if (!initData || account.profile || account.loading) {
    renderProfile();
    return;
  }
  account.loading = true;
  account.error = '';
  renderProfile();
  try {
    const {data} = await request('/customer/profile');
    account.profile = data;
  } catch (error) {
    account.error = error.message;
  } finally {
    account.loading = false;
    renderProfile();
  }
}
function selectScreen(next) {
  screen = next;
  for (const tab of $('bottom-nav').querySelectorAll('[data-screen]')) {
    const selected = tab.dataset.screen === screen;
    $(tab.getAttribute('aria-controls')).hidden = !selected;
    if (selected) tab.setAttribute('aria-current', 'page');
    else tab.removeAttribute('aria-current');
  }
  window.scrollTo(0, 0);
  renderCart();
  if (next === 'order') loadHistory();
  if (next === 'profile') loadProfile();
}
$('filters').addEventListener('click', e => {
  const button = e.target.closest('[data-category]');
  if (!button) return;
  category = button.dataset.category;
  render();
  $('filters').querySelector('.selected').focus();
});
$('products').addEventListener('click', e => {
  const button = e.target.closest('[data-item]');
  if (button) customize(Number(button.dataset.item));
});
if ($('featured')) $('featured').onclick = () => customize(Number($('featured').dataset.featured));
$('cart').onclick = () => checkout();
$('bottom-nav').addEventListener('click', event => {
  const tab = event.target.closest('[data-screen]');
  if (tab) selectScreen(tab.dataset.screen);
});
$('order-more').onclick = () => loadHistory(orderHistory.next);
$('language').onclick = () => { lang = lang === 'en' ? 'km' : 'en'; render(); };
$('dialog').addEventListener('click', e => {
  if (placing) return;
  if (e.target.closest('[data-view-order]')) {
    $('dialog').close();
    selectScreen('order');
    $('bottom-nav').querySelector('[data-screen="order"]').focus({preventScroll:true});
    return;
  }
  if (e.target.closest('[data-close]') || e.target === $('dialog')) $('dialog').close();
  const step = e.target.closest('[data-delta]');
  if (!step) return;
  const selected = Number($('checkout').elements.pickup.value);
  const item = cart.get(step.dataset.key);
  item.qty += Number(step.dataset.delta);
  if (item.qty === 0) cart.delete(step.dataset.key);
  checkout(selected);
  const next = [...$('panel').querySelectorAll('[data-delta]')].find(button => button.dataset.key === step.dataset.key && button.dataset.delta === step.dataset.delta);
  (next || $('panel').querySelector('[data-close]')).focus();
  render();
});
$('dialog').addEventListener('change', e => {
  if (e.target.name === 'size') $('item-price').textContent = money(priceOf({id:active, size:e.target.value}));
});
$('dialog').addEventListener('cancel', e => { if (placing) e.preventDefault(); });
$('dialog').addEventListener('submit', async e => {
  e.preventDefault();
  const fields = new FormData(e.target);
  if (e.target.id === 'customize') {
    const size = fields.get('size');
    const sugar = fields.get('sugar');
    const key = [active,size,sugar].join('-');
    const item = cart.get(key) || {id:active,size,sugar,qty:0};
    item.qty += 1;
    cart.set(key,item);
    $('dialog').close();
    render();
    $('cart').focus({preventScroll:true});
    notify(tr('Added to cart','បានបន្ថែមទៅកន្ត្រក'));
  } else if (cart.size && !placing) {
    const payload = {pickup:Number(fields.get('pickup')), items:[...cart.values()]};
    const snapshot = JSON.stringify(payload);
    if (pendingOrder?.snapshot !== snapshot) {
      pendingOrder = {snapshot, key:crypto.randomUUID()};
    }
    const controls = [...$('panel').querySelectorAll('button, select')];
    placing = true;
    controls.forEach(control => control.disabled = true);
    $('checkout-error').textContent = '';
    try {
      const {data: order} = await request('/orders', {...payload, request_key:pendingOrder.key});
      cart.clear();
      pendingOrder = null;
      render();
      show(tr('Order received','បានទទួលការកម្មង់'), '<article class="receipt"><div class="receipt-summary">'
        + orderSummary(order) + '</div>' + orderItems(order) + '</article>'
        + '<button class="primary" type="button" data-view-order>' + tr('View order','មើលការកម្មង់') + '</button>');
      $('panel').querySelector('[data-view-order]').focus();
    } catch (error) {
      $('checkout-error').textContent = error.message;
    } finally {
      placing = false;
      controls.forEach(control => control.disabled = false);
    }
  }
});
render();
