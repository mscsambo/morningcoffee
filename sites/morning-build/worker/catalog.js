import { DOMParser } from '@xmldom/xmldom';
import { strFromU8, unzipSync } from 'fflate';
import { all, one, requireThat, slug, sql } from './core.js';

const headings = ['name_en', 'name_km', 'category', 'category_km', 'category_type', 'price', 'price_s', 'price_l', 'served', 'active'];
const price = (value, label) => {
  requireThat(/^\d{1,5}(?:\.\d{1,2})?$/.test(value), 422, 'Enter a USD amount for ' + label + '.');
  const [whole, fraction = ''] = value.split('.');
  return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
};
export function textField(value) {
  const text = String(value ?? '').trim();
  requireThat(text && text.length <= 100, 422, 'Enter a name between 1 and 100 characters.');
  return text;
}

export async function saveMenuOption(env, mode, form) {
  const en = textField(form.get('name_en'));
  const km = textField(form.get('name_km'));
  const code = slug(en);
  requireThat(code, 422, 'Use an English name with letters or numbers.');
  if (mode === 'categories') {
    const exists = await one(env, 'SELECT slug FROM menu_categories WHERE slug = ?', code);
    requireThat(!exists, 422, 'This category already exists.');
    await sql(env, 'INSERT INTO menu_categories (slug, name_en, name_km, is_drink) VALUES (?, ?, ?, ?)',
      code, en, km, Number(form.get('category_type') === 'drink')).run();
  } else {
    const exists = await one(env, 'SELECT slug FROM serving_options WHERE slug = ?', code);
    requireThat(!exists, 422, 'This serving option already exists.');
    await sql(env, 'INSERT INTO serving_options (slug, name_en, name_km) VALUES (?, ?, ?)', code, en, km).run();
  }
  return code;
}

function product(data, category, served) {
  const drink = category.is_drink === 1;
  requireThat(!drink || served, 422, 'Choose a valid serving option for this drink.');
  return {
    name_en: textField(data.name_en), name_km: textField(data.name_km), category: category.slug,
    temperature: drink ? served : null, price_cents: price(data.price, drink ? 'M price' : 'price'),
    small_price_cents: drink ? price(data.price_s, 'S price') : null,
    large_price_cents: drink ? price(data.price_l, 'L price') : null,
    active: Number(data.active === 'yes'),
  };
}

export async function saveProduct(env, form, id) {
  const category = await one(env, 'SELECT slug, is_drink FROM menu_categories WHERE slug = ?', String(form.get('category') ?? ''));
  requireThat(category, 422, 'Choose a valid category.');
  const served = category.is_drink ? await one(env, 'SELECT slug FROM serving_options WHERE slug = ?', String(form.get('served') ?? '')) : null;
  const row = product(Object.fromEntries(form), category, served?.slug);
  const existing = id ? await one(env, 'SELECT poster FROM menu_items WHERE id = ?', id) : null;
  requireThat(!id || existing, 404, 'Item not found.');
  const duplicate = await one(env, 'SELECT id FROM menu_items WHERE category = ? AND lower(name_en) = lower(?)', row.category, row.name_en);
  requireThat(!duplicate || duplicate.id === id, 422, 'This item already exists in the category.');
  const file = form.get('poster');
  let newPoster = null;
  if (file && typeof file !== 'string' && file.size) {
    requireThat(file.size <= 4 * 1024 * 1024, 422, 'Choose a poster no larger than 4 MB.');
    const bytes = new Uint8Array(await file.arrayBuffer());
    const head = Array.from(bytes.subarray(0, 12));
    const format = head[0] === 255 && head[1] === 216 && head[2] === 255 ? 'jpeg'
      : [137, 80, 78, 71, 13, 10, 26, 10].every((value, index) => value === head[index]) ? 'png'
        : String.fromCharCode(...head.slice(0, 4)) === 'RIFF' && String.fromCharCode(...head.slice(8, 12)) === 'WEBP' ? 'webp' : null;
    requireThat(format, 422, 'Choose a JPG, PNG, or WebP image.');
    newPoster = 'menu/' + crypto.randomUUID() + '.' + format;
    await env.POSTERS.put(newPoster, bytes, { httpMetadata: { contentType: 'image/' + format } });
  }
  try {
    const values = [...Object.values(row), newPoster ?? existing?.poster ?? null];
    if (id) {
      await sql(env, `UPDATE menu_items SET name_en=?, name_km=?, category=?, temperature=?, price_cents=?,
        small_price_cents=?, large_price_cents=?, active=?, poster=? WHERE id=?`, ...values, id).run();
    } else {
      await sql(env, `INSERT INTO menu_items (name_en,name_km,category,temperature,price_cents,small_price_cents,large_price_cents,active,poster)
        VALUES (?,?,?,?,?,?,?,?,?)`, ...values).run();
    }
  } catch (error) {
    if (newPoster) await env.POSTERS.delete(newPoster);
    throw error;
  }
  if (newPoster && existing?.poster) await env.POSTERS.delete(existing.poster).catch(() => {});
}

function workbookRows(bytes) {
  let total = 0;
  let entries = 0;
  let archive;
  try {
    archive = unzipSync(bytes, {
      filter(file) {
        total += file.originalSize;
        entries++;
        if (total > 12 * 1024 * 1024 || entries > 80) throw new Error('Archive too large');
        return /^xl\/(?:workbook\.xml|_rels\/workbook\.xml\.rels|sharedStrings\.xml|worksheets\/[^/]+\.xml)$/.test(file.name);
      },
    });
  } catch {
    requireThat(false, 422, 'Choose a readable Excel .xlsx file.');
  }
  const parser = new DOMParser();
  const xml = (name) => {
    const source = archive[name] && strFromU8(archive[name]);
    requireThat(source && !/<!DOCTYPE|<!ENTITY/i.test(source), 422, 'Choose a readable Excel .xlsx file.');
    try {
      return parser.parseFromString(source, 'application/xml');
    } catch {
      requireThat(false, 422, 'Choose a readable Excel .xlsx file.');
    }
  };
  const elements = (element, tag) => Array.from(element.getElementsByTagNameNS('*', tag));
  const strings = archive['xl/sharedStrings.xml']
    ? elements(xml('xl/sharedStrings.xml'), 'si').map(item => elements(item, 't').map(node => node.textContent).join('')) : [];
  const worksheet = elements(xml('xl/workbook.xml'), 'sheet').find(sheet => sheet.getAttribute('name') === 'Items');
  requireThat(worksheet, 422, 'Use the Items sheet from the sample.');
  const relationship = elements(xml('xl/_rels/workbook.xml.rels'), 'Relationship')
    .find(target => target.getAttribute('Id') === worksheet.getAttribute('r:id'));
  const target = relationship?.getAttribute('Target');
  requireThat(target && !relationship.getAttribute('TargetMode'), 422, 'The Items sheet is unavailable.');
  const path = new URL(target, 'https://workbook.invalid/xl/workbook.xml').pathname.slice(1);
  requireThat(/^xl\/worksheets\/[^/]+\.xml$/.test(path), 422, 'The Items sheet is unavailable.');
  const rows = new Map();
  for (const row of elements(xml(path), 'row')) {
    const number = Number(row.getAttribute('r'));
    const values = Array(headings.length).fill('');
    for (const cell of elements(row, 'c')) {
      const type = cell.getAttribute('t');
      requireThat(!elements(cell, 'f').length, 422, 'Row ' + number + ': paste values in place of formulas.');
      const raw = elements(cell, 'v')[0]?.textContent ?? '';
      const value = String(type === 's' ? strings[Number(raw)] ?? '' : type === 'inlineStr'
        ? elements(cell, 't').map(node => node.textContent).join('') : raw).trim();
      if (!value) continue;
      const coordinate = /^([A-J])(\d+)$/.exec(cell.getAttribute('r'));
      requireThat(coordinate && Number(coordinate[2]) === number && number > 0 && number <= 501,
        422, 'Use the columns in the sample with up to 500 item rows.');
      values[coordinate[1].charCodeAt(0) - 65] = value;
    }
    if (values.some(Boolean)) rows.set(number, values);
  }
  requireThat(JSON.stringify(rows.get(1)) === JSON.stringify(headings), 422, 'Keep the column headings on row 1.');
  rows.delete(1);
  requireThat(rows.size, 422, 'Add at least one item below the headings.');
  return rows;
}

export async function importProducts(env, file) {
  requireThat(file && typeof file !== 'string' && file.size <= 4 * 1024 * 1024 && /\.xlsx$/i.test(file.name), 422, 'Choose an Excel .xlsx file up to 4 MB.');
  const rows = workbookRows(new Uint8Array(await file.arrayBuffer()));
  const [existingCategories, existingOptions, names] = await Promise.all([
    all(env, 'SELECT * FROM menu_categories'),
    all(env, 'SELECT slug FROM serving_options'),
    all(env, 'SELECT category, lower(name_en) AS name FROM menu_items'),
  ]);
  const categories = new Map(existingCategories.map(category => [category.slug, category]));
  const serving = new Set(existingOptions.map(option => option.slug));
  const used = new Set(names.map(row => JSON.stringify([row.category, row.name])));
  const newCategories = [];
  const products = [];
  for (const [number, values] of rows) {
    try {
      const data = Object.fromEntries(headings.map((key, index) => [key, values[index]]));
      const code = slug(textField(data.category));
      const type = data.category_type.toLowerCase();
      requireThat(code && ['drink', 'standard'].includes(type), 422, 'Use a category name and choose drink or standard.');
      const drink = Number(type === 'drink');
      if (!categories.has(code)) {
        const category = { slug: code, name_en: data.category, name_km: textField(data.category_km || data.category), is_drink: drink };
        categories.set(code, category);
        newCategories.push(category);
      }
      const category = categories.get(code);
      requireThat(category.is_drink === drink, 422, 'This category already uses a different item type.');
      const served = data.served ? slug(data.served) : null;
      requireThat(drink ? serving.has(served) : !data.served && !data.price_s && !data.price_l, 422, 'Check the serving option and size prices for this category.');
      const active = (data.active || 'yes').toLowerCase();
      requireThat(['yes', 'no', '1', '0', 'true', 'false'].includes(active), 422, 'Enter yes or no in active.');
      const row = product({ ...data, active: ['yes', '1', 'true'].includes(active) ? 'yes' : 'no' }, category, served);
      const key = JSON.stringify([row.category, row.name_en.toLowerCase()]);
      requireThat(!used.has(key), 422, 'This item already exists in the category.');
      used.add(key);
      products.push(row);
    } catch (error) {
      requireThat(false, error.status ?? 422, 'Row ' + number + ': ' + error.message);
    }
  }
  await env.DB.batch([
    sql(env, `INSERT INTO menu_categories (slug,name_en,name_km,is_drink)
      SELECT value->>'slug',value->>'name_en',value->>'name_km',value->>'is_drink' FROM json_each(?)`, JSON.stringify(newCategories)),
    sql(env, `INSERT INTO menu_items (name_en,name_km,category,temperature,price_cents,small_price_cents,large_price_cents,active)
      SELECT value->>'name_en',value->>'name_km',value->>'category',value->>'temperature',value->>'price_cents',
        value->>'small_price_cents',value->>'large_price_cents',value->>'active' FROM json_each(?)`, JSON.stringify(products)),
  ]);
  return products.length;
}
