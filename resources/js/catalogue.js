/*
 * Catalogue admin behaviour: picture library, product gallery, MRP readout, options and their
 * variant table, product details rows, category checklist, tags, collection product picker.
 * Plain script with no imports, like platform.js: design/pages/catalogue-*.html load it from disk
 * and the Blade views inline it (resources/views/sites/catalogue/script.blade.php). Every widget
 * works as plain HTML without it: the server renders the same rows and regenerates variants.
 */
(function () {
  'use strict';
  const $ = (sel, ctx) => (ctx || document).querySelector(sel);
  const $$ = (sel, ctx) => Array.from((ctx || document).querySelectorAll(sel));
  const csrf = () => { const m = $('meta[name="csrf-token"]'); return m ? m.content : ''; };
  const dirty = (el) => { const form = el && el.closest('form'); if (form) form.dispatchEvent(new Event('input', { bubbles: true })); };
  const lower = (s) => String(s || '').trim().toLocaleLowerCase();
  const rupees = (text) => {
    const clean = String(text || '').replace(/₹|rs\.?|inr/gi, '').replace(/,/g, '').trim();
    return /^\d+(\.\d{1,2})?$/.test(clean) ? Number(clean) : null;
  };
  const money = (value) => '₹' + Number(value).toLocaleString('en-IN', { maximumFractionDigits: 2, minimumFractionDigits: value % 1 ? 2 : 0 });
  const el = (tag, attrs, children) => {
    const node = document.createElement(tag);
    Object.entries(attrs || {}).forEach(([k, v]) => {
      if (v === null || v === undefined || v === false) return;
      if (k === 'text') node.textContent = v; else if (k === 'class') node.className = v; else node.setAttribute(k, v === true ? '' : v);
    });
    (children || []).forEach((c) => node.append(c));
    return node;
  };
  const svg = (paths) => {
    const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    s.setAttribute('class', 'icon'); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('aria-hidden', 'true');
    s.innerHTML = paths;
    return s;
  };
  const ICON = { up: '<path d="M6 15l6-6 6 6"/>', down: '<path d="M6 9l6 6 6-6"/>', left: '<path d="M15 6l-6 6 6 6"/>', right: '<path d="M9 6l6 6-6 6"/>', close: '<path d="M6 6l12 12M18 6L6 18"/>', trash: '<path d="M4 7h16M10 7V4h4v3M6 7l1 13h10l1-13"/>' };
  const iconButton = (label, icon, attrs) => el('button', Object.assign({ type: 'button', class: 'cat-ib', 'aria-label': label, title: label }, attrs || {}), [svg(ICON[icon])]);

  /* ---------- Media library dialog (shared by gallery and picture fields) ---------- */
  const library = (() => {
    const dialog = $('[data-library]');
    if (!dialog) return null;
    const grid = $('[data-library-grid]', dialog);
    const status = $('[data-library-status]', dialog);
    const more = $('[data-library-more]', dialog);
    const count = $('[data-library-count]', dialog);
    const ok = $('[data-library-ok]', dialog);
    const upload = $('[data-library-upload]', dialog);
    const title = $('[data-library-title]', dialog);
    let state = { multiple: true, exclude: [], picked: new Map(), onPick: null, next: 1, loaded: false, items: new Map(), max: 20 };

    const say = (text, bad) => { status.textContent = text; status.classList.toggle('is-bad', !!bad); };
    const refresh = () => {
      const n = state.picked.size;
      count.textContent = n === 0 ? (state.multiple ? 'Choose one or more pictures' : 'Choose a picture') : (n === 1 ? '1 picture chosen' : n + ' pictures chosen');
      ok.disabled = n === 0;
      ok.textContent = state.multiple ? (n > 1 ? 'Add ' + n + ' pictures' : 'Add picture') : 'Use picture';
      $$('.cat-lib__item', grid).forEach((b) => {
        const id = Number(b.dataset.mediaId);
        b.setAttribute('aria-pressed', String(state.picked.has(id)));
        b.disabled = state.exclude.includes(id);
      });
    };
    const tile = (item, prepend) => {
      state.items.set(item.id, item);
      const existing = $('[data-media-id="' + item.id + '"]', grid);
      if (existing) return existing;
      const button = el('button', { type: 'button', class: 'cat-lib__item', 'data-media-id': item.id, 'aria-pressed': 'false' }, [
        el('img', { src: item.thumb || item.url, alt: '', loading: 'lazy', width: 160, height: 160 }),
        el('span', { class: 'sr-only', text: (item.alt || item.name || 'Picture ' + item.id) }),
      ]);
      wireTile(button, item);
      const li = el('li', {}, [button]);
      if (prepend) grid.prepend(li); else grid.append(li);
      return button;
    };
    function wireTile(button, item) {
      button.addEventListener('click', () => {
        if (state.multiple) {
          if (state.picked.has(item.id)) state.picked.delete(item.id); else state.picked.set(item.id, item);
        } else {
          state.picked = new Map([[item.id, item]]);
        }
        refresh();
      });
    }
    // Pictures already in the markup (design files) work like loaded ones.
    $$('.cat-lib__item', grid).forEach((b) => {
      const item = { id: Number(b.dataset.mediaId), thumb: b.dataset.thumb || ($('img', b) || {}).src, name: b.dataset.name || '', alt: '' };
      state.items.set(item.id, item);
      wireTile(b, item);
    });
    if (!dialog.dataset.listUrl) state.loaded = true;
    const load = async () => {
      if (!dialog.dataset.listUrl || state.next === null) return;
      say('Loading pictures…');
      more.hidden = true;
      try {
        const res = await fetch(dialog.dataset.listUrl + '?page=' + state.next, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        const body = await res.json();
        (body.data || []).forEach((item) => tile(item));
        state.next = body.next || null;
        state.loaded = true;
        more.hidden = state.next === null;
        say(state.items.size === 0 ? 'No pictures yet. Upload one to start your library.' : '');
        refresh();
      } catch (e) {
        say('Your pictures could not be loaded. Check your connection and try again.', true);
        more.hidden = false;
      }
    };
    more.addEventListener('click', load);
    upload.addEventListener('change', async () => {
      const files = Array.from(upload.files || []);
      for (const file of files) {
        say('Uploading ' + file.name + '…');
        const item = await uploadFile(dialog.dataset.uploadUrl, file).catch((msg) => { say(msg, true); return null; });
        if (!item) return;
        tile(item, true);
        if (!state.multiple) state.picked = new Map();
        state.picked.set(item.id, item);
        refresh();
        say('Uploaded ' + file.name + '.');
      }
      upload.value = '';
    });
    ok.addEventListener('click', (e) => {
      e.preventDefault();
      const picked = Array.from(state.picked.values());
      dialog.close();
      if (state.onPick) state.onPick(picked);
    });
    $$('[data-library-close]', dialog).forEach((b) => b.addEventListener('click', (e) => { e.preventDefault(); dialog.close(); }));

    return {
      open(options) {
        state = Object.assign(state, { multiple: true, exclude: [], picked: new Map(), onPick: null }, options || {});
        if (title) title.textContent = state.multiple ? 'Add pictures' : 'Choose a picture';
        upload.multiple = state.multiple;
        refresh();
        if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', '');
        if (!state.loaded) load();
      },
      known: (id) => state.items.get(id),
    };
  })();

  function uploadFile(url, file) {
    return new Promise((resolve, reject) => {
      if (!url) { reject('Uploads work in the app, not in this design file.'); return; }
      const data = new FormData();
      data.append('file', file);
      fetch(url, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } })
        .then(async (res) => {
          const body = await res.json().catch(() => ({}));
          if (res.ok) { resolve(body); return; }
          const first = body.errors ? Object.values(body.errors)[0] : null;
          reject((Array.isArray(first) ? first[0] : first) || body.message || 'The picture did not upload. Try again.');
        })
        .catch(() => reject('The picture did not upload. Check your connection and try again.'));
    });
  }

  /* ---------- One picture from the library (category and collection pictures) ---------- */
  $$('[data-media-field]').forEach((field) => {
    const input = $('input[type="hidden"]', field);
    const choose = $('[data-media-choose]', field);
    const clear = $('[data-media-clear]', field);
    const name = $('.cat-media__name', field);
    const show = (item) => {
      const old = $('.cat-media__img', field);
      const img = item
        ? el('img', { class: 'cat-media__img', src: item.thumb || item.url, alt: '', width: 160, height: 160 })
        : el('span', { class: 'cat-media__img cat-media__img--empty', 'aria-hidden': 'true' }, [svg('<rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-9 8.5"/>')]);
      old.replaceWith(img);
      input.value = item ? String(item.id) : '';
      name.textContent = item ? (item.name || item.alt || 'Picture ' + item.id) : (field.dataset.emptyText || 'No picture');
      clear.hidden = !item;
      choose.textContent = item ? 'Change picture' : 'Choose picture';
      dirty(field);
    };
    if (choose && library) choose.addEventListener('click', () => library.open({ multiple: false, onPick: (items) => show(items[0] || null) }));
    if (clear) clear.addEventListener('click', () => show(null));
  });

  /* ---------- Product gallery ---------- */
  const gallery = $('[data-gallery]');
  function galleryItems() {
    if (!gallery) return [];
    return $$('.cat-pic', gallery).map((li, i) => ({ id: Number(li.dataset.mediaId), label: i === 0 ? 'Main picture' : 'Picture ' + (i + 1) }));
  }
  function announceGallery() { document.dispatchEvent(new CustomEvent('cat:gallery', { detail: galleryItems() })); }
  if (gallery) {
    const status = $('[data-gallery-status]');
    const max = Number(gallery.dataset.max || 20);
    const say = (text, bad) => { if (!status) return; status.textContent = text; status.classList.toggle('is-bad', !!bad); };
    const renumber = () => {
      $$('.cat-pic', gallery).forEach((li, i) => {
        $$('[data-name]', li).forEach((input) => { input.name = input.dataset.name.replace('#', String(i)); });
        const alt = $('input[data-name$="[alt]"]', li);
        if (alt) { alt.id = 'pic-alt-' + i; const label = $('label', li); if (label) { label.htmlFor = alt.id; label.textContent = 'Describe picture ' + (i + 1); } }
        $$('[data-move]', li).forEach((b) => { b.disabled = (b.dataset.move === '-1' && i === 0) || (b.dataset.move === '1' && i === $$('.cat-pic', gallery).length - 1); });
      });
      announceGallery();
    };
    const add = (item) => {
      if ($('[data-media-id="' + item.id + '"]', gallery)) return;
      if ($$('.cat-pic', gallery).length >= max) { say('A product can have up to ' + max + ' pictures.', true); return; }
      const template = $('template[data-gallery-item]');
      const li = template.content.firstElementChild.cloneNode(true);
      li.dataset.mediaId = String(item.id);
      $('img', li).src = item.thumb || item.url;
      $('input[data-name$="[media_id]"]', li).value = String(item.id);
      $('input[data-name$="[alt]"]', li).value = item.alt || '';
      gallery.append(li);
      wire(li);
    };
    const wire = (li) => {
      $$('[data-move]', li).forEach((b) => b.addEventListener('click', () => {
        const step = Number(b.dataset.move);
        const sibling = step < 0 ? li.previousElementSibling : li.nextElementSibling;
        if (!sibling) return;
        if (step < 0) gallery.insertBefore(li, sibling); else gallery.insertBefore(sibling, li);
        renumber();
        li.classList.add('is-moved'); window.setTimeout(() => li.classList.remove('is-moved'), 600);
        const again = $('[data-move="' + step + '"]', li);
        (again && !again.disabled ? again : $('[data-move]:not(:disabled)', li) || b).focus();
        say(li === gallery.firstElementChild ? 'This is now the main picture.' : 'Moved to position ' + (Array.from(gallery.children).indexOf(li) + 1) + '.');
        dirty(gallery);
      }));
      const remove = $('[data-remove]', li);
      if (remove) remove.addEventListener('click', () => {
        const next = li.nextElementSibling || li.previousElementSibling;
        li.remove(); renumber(); dirty(gallery);
        say('Picture removed from this product. It stays in your media library.');
        const focus = next ? $('[data-remove]', next) : $('[data-library-open]');
        if (focus) focus.focus();
      });
    };
    $$('.cat-pic', gallery).forEach(wire);
    renumber();

    const openButton = $('[data-library-open]');
    if (openButton && library) openButton.addEventListener('click', () => library.open({
      multiple: true,
      exclude: galleryItems().map((g) => g.id),
      onPick: (items) => { items.forEach(add); renumber(); dirty(gallery); if (items.length) say(items.length === 1 ? 'Picture added.' : items.length + ' pictures added.'); },
    }));
    const upload = $('[data-gallery-upload]');
    if (upload) upload.addEventListener('change', async () => {
      const files = Array.from(upload.files || []);
      let failed = false;
      for (const file of files) {
        say('Uploading ' + file.name + '…');
        const item = await uploadFile(gallery.dataset.uploadUrl, file).catch((msg) => { failed = true; say(msg + ' The file stays chosen and uploads when you save.', true); return null; });
        if (!item) break;
        add(item); renumber();
      }
      if (!failed) { upload.value = ''; say(files.length === 1 ? 'Picture uploaded and added.' : files.length + ' pictures uploaded and added.'); }
      dirty(gallery);
    });
  }

  /* ---------- MRP readout ---------- */
  $$('[data-price-readout]').forEach((out) => {
    const price = document.getElementById(out.dataset.price);
    const mrp = document.getElementById(out.dataset.mrp);
    if (!price || !mrp) return;
    const sync = () => {
      const p = rupees(price.value);
      const m = rupees(mrp.value);
      out.classList.remove('is-bad');
      if (p === null) { out.innerHTML = '<span>Enter a price to see how it shows in your shop.</span>'; return; }
      if (mrp.value.trim() === '') { out.innerHTML = '<span>Shows as <b></b>. Add an MRP above the price to show a discount.</span>'; $('b', out).textContent = money(p); return; }
      if (m === null || m <= p) { out.innerHTML = '<span class="cat-out">The MRP must be more than the price, or leave it empty.</span>'; return; }
      const off = Math.round((1 - p / m) * 100);
      out.innerHTML = '<span>Shows as <b class="p"></b> <s class="cat-was"></s></span><span class="cat-off"></span><span class="cat-note"></span>';
      $('.p', out).textContent = money(p);
      $('s', out).textContent = money(m);
      $('.cat-off', out).textContent = off + '% off';
      $('.cat-note', out).textContent = 'Shoppers save ' + money(Math.round((m - p) * 100) / 100);
    };
    price.addEventListener('input', sync); mrp.addEventListener('input', sync); sync();
  });

  /* ---------- Options and the variant table ---------- */
  const optionsBox = $('[data-options]');
  const variantsBox = $('[data-variants]');
  if (optionsBox && variantsBox) {
    const single = $('[data-single]');
    const rowsBody = $('[data-variant-rows]', variantsBox);
    const rowTemplate = $('template[data-variant-row]');
    const valueTemplate = $('template[data-option-value]');
    const optionTemplate = $('template[data-option]');
    const warn = $('[data-variants-warning]');
    const totals = $('[data-variant-totals]');
    const priceInput = document.getElementById(variantsBox.dataset.price || 'price');
    const MAX_OPTIONS = 3; const MAX_VALUES = 30; const MAX_VARIANTS = 100;
    let pictures = galleryItems();

    const readOptions = () => $$('.cat-option:not(.cat-option--new)', optionsBox).map((fs) => ({
      name: ($('[data-option-name]', fs).value || '').trim(),
      swatches: fs.classList.contains('has-swatches'),
      values: $$('.cat-value:not(.cat-value--new)', fs).map((li) => ({
        label: ($('[data-value-label]', li).value || '').trim(),
        swatch: ($('[data-value-hex]', li).value || '').trim().toLowerCase(),
      })).filter((v) => v.label !== ''),
    })).filter((o) => o.name !== '' && o.values.length > 0);

    const combos = (options) => options.reduce((acc, option) => {
      const out = [];
      acc.forEach((partial) => option.values.forEach((v) => out.push(partial.concat([{ name: option.name, label: v.label, swatch: option.swatches && /^#[0-9a-f]{6}$/.test(v.swatch) ? v.swatch : '' }]))));
      return out;
    }, [[]]).filter((c) => c.length > 0);

    const readRows = () => {
      const rows = $$('tr', rowsBody).map((tr) => ({
        id: $('[data-f="id"]', tr).value,
        values: JSON.parse(tr.dataset.values || '{}'),
        sku: $('[data-f="sku"]', tr).value,
        price: $('[data-f="price"]', tr).value,
        stock: Number($('[data-f="stock"]', tr).value || 0),
        stockWas: $('[data-f="stock_was"]', tr).value,
        media: $('[data-f="media_id"]', tr).value,
        active: $('[data-f="active"]', tr).checked,
      }));
      if (rows.length === 0 && single) {
        rows.push({ id: single.dataset.variantId || '', values: {}, sku: $('[data-single-sku]', single).value, price: '', stock: Number($('[data-single-stock]', single).value || 0), stockWas: '', media: '', active: true });
      }
      return rows;
    };

    const compatible = (a, b) => Object.keys(a).every((name) => {
      const key = Object.keys(b).find((k) => lower(k) === lower(name));
      return key === undefined || lower(b[key]) === lower(a[name]);
    });
    const same = (a, b) => Object.keys(a).length === Object.keys(b).length && compatible(a, b);

    const pictureSelect = (select, value) => {
      select.replaceChildren(el('option', { value: '', text: 'Main picture' }));
      pictures.forEach((p, i) => { if (i > 0) select.append(el('option', { value: String(p.id), text: p.label })); });
      if (value && pictures.some((p, i) => i > 0 && String(p.id) === String(value))) select.value = String(value);
    };

    const render = (renames) => {
      const options = readOptions();
      const list = combos(options);
      const old = readRows();
      if (renames) old.forEach((row) => renames(row));
      if (list.length > MAX_VARIANTS) {
        warn.hidden = false;
        warn.textContent = 'These options make ' + list.length + ' variants. A product can have up to ' + MAX_VARIANTS + '; remove some values.';
        return;
      }
      warn.hidden = true;
      if (list.length === 0) {
        const total = old.reduce((sum, r) => sum + (Number(r.stock) || 0), 0);
        if (single && single.hidden) {
          $('[data-single-stock]', single).value = String(total);
          $('[data-single-sku]', single).value = (old[0] && old[0].sku) || '';
          single.dataset.variantId = (old[0] && old[0].id) || '';
        }
        rowsBody.replaceChildren();
        if (single) single.hidden = false;
        variantsBox.hidden = true;
        return;
      }
      const targets = list.map((combo) => ({ combo, values: Object.fromEntries(combo.map((c) => [c.name, c.label])), source: null, extra: 0 }));
      const used = new Set();
      targets.forEach((t) => { const i = old.findIndex((r, n) => !used.has(n) && same(r.values, t.values)); if (i >= 0) { t.source = old[i]; used.add(i); } });
      old.forEach((row, n) => {
        if (used.has(n)) return;
        const t = targets.find((x) => x.source === null && compatible(row.values, x.values)) || targets.find((x) => x.carried && compatible(row.values, x.values));
        if (!t) return;
        if (t.source === null) { t.source = Object.assign({}, row); t.carried = true; } else { t.extra += Number(row.stock) || 0; }
        used.add(n);
      });
      rowsBody.replaceChildren();
      targets.forEach((t, i) => {
        const tr = rowTemplate.content.firstElementChild.cloneNode(true);
        const title = t.combo.map((c) => c.label).join(' / ');
        const swatch = (t.combo.find((c) => c.swatch) || {}).swatch;
        tr.dataset.values = JSON.stringify(t.values);
        $('[data-f="title"]', tr).textContent = title;
        const dot = $('.cat-dot', tr);
        if (swatch) dot.style.setProperty('--c', swatch); else dot.remove();
        $$('[data-name]', tr).forEach((input) => { input.name = input.dataset.name.replace('#', String(i)); });
        $$('[data-aria]', tr).forEach((input) => { input.setAttribute('aria-label', input.dataset.aria.replace('#', title)); });
        $('[data-f="key"]', tr).value = JSON.stringify(t.combo.map((c) => c.label));
        const s = t.source || {};
        $('[data-f="id"]', tr).value = s.id || '';
        $('[data-f="sku"]', tr).value = s.sku || '';
        $('[data-f="price"]', tr).value = s.price || '';
        $('[data-f="price"]', tr).placeholder = priceInput && rupees(priceInput.value) !== null ? Number(rupees(priceInput.value)).toLocaleString('en-IN') : '';
        $('[data-f="stock"]', tr).value = String((Number(s.stock) || 0) + t.extra);
        $('[data-f="stock_was"]', tr).value = t.carried ? '' : (s.stockWas || '');
        $('[data-f="active"]', tr).checked = s.active === undefined ? true : !!s.active;
        pictureSelect($('[data-f="media_id"]', tr), s.media);
        tr.classList.toggle('is-off', !$('[data-f="active"]', tr).checked);
        rowsBody.append(tr);
      });
      if (single) single.hidden = true;
      variantsBox.hidden = false;
      sum();
    };

    const sum = () => {
      if (!totals) return;
      const rows = $$('tr', rowsBody);
      const on = rows.filter((tr) => $('[data-f="active"]', tr).checked);
      const stock = on.reduce((s, tr) => s + (Number($('[data-f="stock"]', tr).value) || 0), 0);
      const out = on.filter((tr) => (Number($('[data-f="stock"]', tr).value) || 0) === 0).length;
      totals.innerHTML = '<span><b></b> variants, <b></b> on sale</span><span><b></b> in stock across variants on sale</span>';
      const b = $$('b', totals);
      b[0].textContent = String(rows.length); b[1].textContent = String(on.length);
      b[2].textContent = stock.toLocaleString('en-IN') + (stock === 1 ? ' piece' : ' pieces');
      if (out > 0) totals.append(el('span', { class: 'cat-out', text: out + ' sold out' }));
    };
    rowsBody.addEventListener('input', sum);
    rowsBody.addEventListener('change', (e) => {
      if (e.target.matches('[data-f="active"]')) e.target.closest('tr').classList.toggle('is-off', !e.target.checked);
      sum();
    });
    if (priceInput) priceInput.addEventListener('input', () => {
      const p = rupees(priceInput.value);
      $$('[data-f="price"]', rowsBody).forEach((i) => { i.placeholder = p === null ? '' : Number(p).toLocaleString('en-IN'); });
    });
    document.addEventListener('cat:gallery', (e) => {
      pictures = e.detail;
      $$('[data-f="media_id"]', rowsBody).forEach((s) => pictureSelect(s, s.value));
    });

    let timer = null;
    const later = (renames) => { window.clearTimeout(timer); timer = window.setTimeout(() => render(renames), 250); };

    const renumberOptions = () => {
      $$('.cat-option', optionsBox).forEach((fs, o) => {
        $$('[data-name]', fs).forEach((input) => {
          const li = input.closest('.cat-value');
          const v = li ? $$('.cat-value', fs).indexOf(li) : 0;
          input.name = input.dataset.name.replace('{o}', String(o)).replace('{v}', String(v));
        });
        const legend = $('legend', fs);
        if (legend) legend.textContent = fs.classList.contains('cat-option--new') ? 'New option' : 'Option ' + (o + 1);
        const nameInput = $('[data-option-name]', fs);
        if (nameInput) { nameInput.id = 'option-' + o + '-name'; const label = $('label[for^="option-"]', fs); if (label) label.htmlFor = nameInput.id; }
      });
    };
    const ensureNewValue = (fs) => {
      const values = $('[data-values]', fs);
      const count = $$('.cat-value:not(.cat-value--new)', fs).length;
      if (!$('.cat-value--new', fs) && count < MAX_VALUES) {
        const li = valueTemplate.content.firstElementChild.cloneNode(true);
        values.append(li); wireValue(li); renumberOptions();
      }
    };
    const ensureNewOption = () => {
      const real = $$('.cat-option:not(.cat-option--new)', optionsBox).length;
      if (!$('.cat-option--new', optionsBox) && real < MAX_OPTIONS) {
        const fs = optionTemplate.content.firstElementChild.cloneNode(true);
        optionsBox.append(fs); wireOption(fs); renumberOptions();
      }
    };
    const wireValue = (li) => {
      const label = $('[data-value-label]', li);
      const hex = $('[data-value-hex]', li);
      const color = $('[data-value-color]', li);
      const dot = $('.cat-dot', li);
      const fs = () => li.closest('.cat-option');
      label.dataset.prev = label.value.trim();
      label.addEventListener('input', () => {
        if (li.classList.contains('cat-value--new') && label.value.trim() !== '') {
          li.classList.remove('cat-value--new'); ensureNewValue(fs());
        }
        const prev = label.dataset.prev; const next = label.value.trim();
        label.dataset.prev = next;
        const optName = ($('[data-option-name]', fs()).value || '').trim();
        later(prev ? (row) => { Object.keys(row.values).forEach((k) => { if (lower(k) === lower(optName) && lower(row.values[k]) === lower(prev)) row.values[k] = next; }); } : null);
      });
      const paint = (value) => {
        const ok = /^#[0-9a-fA-F]{6}$/.test(value);
        dot.classList.toggle('cat-dot--none', !ok);
        if (ok) dot.style.setProperty('--c', value); else dot.style.removeProperty('--c');
      };
      if (color) {
        color.hidden = false;
        if (/^#[0-9a-fA-F]{6}$/.test(hex.value)) color.value = hex.value.toLowerCase();
        color.addEventListener('input', () => { hex.value = color.value; paint(color.value); later(); dirty(li); });
      }
      hex.addEventListener('input', () => { paint(hex.value.trim()); if (color && /^#[0-9a-fA-F]{6}$/.test(hex.value.trim())) color.value = hex.value.trim().toLowerCase(); later(); });
      paint(hex.value.trim());
      const remove = $('[data-value-remove]', li);
      if (remove) remove.addEventListener('click', () => {
        const option = fs();
        const next = li.nextElementSibling;
        li.remove(); renumberOptions(); ensureNewValue(option); later(); dirty(option);
        const focus = next ? $('[data-value-label]', next) : null; if (focus) focus.focus();
      });
    };
    const wireOption = (fs) => {
      const name = $('[data-option-name]', fs);
      const toggle = $('[data-swatch-toggle]', fs);
      name.dataset.prev = name.value.trim();
      name.addEventListener('input', () => {
        if (fs.classList.contains('cat-option--new') && name.value.trim() !== '') {
          fs.classList.remove('cat-option--new'); fs.classList.add('is-filled');
          ensureNewValue(fs); ensureNewOption();
          if (toggle && /colou?r|shade/i.test(name.value)) { toggle.checked = true; fs.classList.add('has-swatches'); }
        }
        const prev = name.dataset.prev; const next = name.value.trim();
        name.dataset.prev = next;
        later(prev ? (row) => { Object.keys(row.values).forEach((k) => { if (lower(k) === lower(prev)) { const v = row.values[k]; delete row.values[k]; row.values[next] = v; } }); } : null);
      });
      if (toggle) toggle.addEventListener('change', () => { fs.classList.toggle('has-swatches', toggle.checked); later(); });
      const remove = $('[data-option-remove]', fs);
      if (remove) remove.addEventListener('click', () => {
        fs.remove(); renumberOptions(); ensureNewOption(); later(); dirty(optionsBox);
        const first = $('[data-option-name]', optionsBox); if (first) first.focus();
      });
      $$('.cat-value', fs).forEach(wireValue);
    };
    $$('.cat-option', optionsBox).forEach(wireOption);
    renumberOptions();
    sum();
  }

  /* ---------- Product details rows ---------- */
  $$('[data-rows]').forEach((list) => {
    const template = $('template[data-row]', list.parentElement);
    const max = Number(list.dataset.max || 30);
    const renumber = () => $$('.cat-row', list).forEach((li, i) => {
      $$('[data-name]', li).forEach((input) => { input.name = input.dataset.name.replace('#', String(i)); input.setAttribute('aria-label', input.dataset.aria.replace('#', String(i + 1))); });
    });
    const wire = (li) => {
      $$('input', li).forEach((input) => input.addEventListener('input', () => {
        if (li.classList.contains('cat-row--new') && input.value.trim() !== '') {
          li.classList.remove('cat-row--new');
          if ($$('.cat-row', list).length < max && template) { const fresh = template.content.firstElementChild.cloneNode(true); list.append(fresh); wire(fresh); renumber(); }
        }
      }));
      const remove = $('.cat-row__remove', li);
      if (remove) remove.addEventListener('click', () => {
        const next = li.nextElementSibling; li.remove();
        if (!$('.cat-row--new', list) && template) { const fresh = template.content.firstElementChild.cloneNode(true); list.append(fresh); wire(fresh); }
        renumber(); dirty(list);
        const focus = next ? $('input', next) : null; if (focus) focus.focus();
      });
    };
    $$('.cat-row', list).forEach(wire);
  });

  /* ---------- Categories checklist with one primary ---------- */
  $$('[data-cat-pick]').forEach((box) => {
    const sync = (changed) => {
      const boxes = $$('input[type="checkbox"]', box);
      const checked = boxes.filter((b) => b.checked);
      const primary = $('input[type="radio"]:checked', box);
      if (primary && !primary.closest('li').querySelector('input[type="checkbox"]').checked) primary.checked = false;
      if (!$('input[type="radio"]:checked', box) && checked.length) {
        const first = changed && changed.checked ? changed : checked[0];
        $('input[type="radio"]', first.closest('li')).checked = true;
      }
      const out = $('[data-cat-count]', box.closest('.panel') || box);
      if (out) out.textContent = checked.length === 0 ? 'None chosen' : checked.length + ' chosen';
    };
    box.addEventListener('change', (e) => { if (e.target.matches('input[type="checkbox"]')) sync(e.target); });
    sync(null);
  });

  /* ---------- Tags preview ---------- */
  $$('[data-tags]').forEach((input) => {
    const out = document.getElementById(input.dataset.tags);
    if (!out) return;
    const sync = () => {
      const tags = [];
      input.value.split(',').map((t) => t.replace(/^#+/, '').replace(/\s+/g, ' ').trim().toLocaleLowerCase()).forEach((t) => { if (t && !tags.includes(t)) tags.push(t); });
      out.replaceChildren(...tags.slice(0, 20).map((t) => el('span', { class: 'cat-tag', text: t })));
      if (tags.length > 20) out.append(el('span', { class: 'cat-out', text: 'Only the first 20 are kept' }));
    };
    input.addEventListener('input', sync); sync();
  });

  /* ---------- Category address preview ---------- */
  $$('[data-cat-address]').forEach((out) => {
    const parent = document.getElementById(out.dataset.parent);
    const slug = document.getElementById(out.dataset.slug);
    const name = document.getElementById(out.dataset.name);
    const strong = $('strong', out);
    const sync = () => {
      const opt = parent ? parent.options[parent.selectedIndex] : null;
      const base = opt && opt.dataset.path ? opt.dataset.path + '/' : '';
      const fallback = name ? name.value.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80) : '';
      strong.textContent = base + ((slug && slug.value.trim()) || fallback || 'category-name');
    };
    [parent, slug, name].forEach((i) => { if (i) { i.addEventListener('input', sync); i.addEventListener('change', sync); } });
    sync();
  });

  /* ---------- Collection: product finder and ordered list ---------- */
  $$('[data-product-picker]').forEach((picker) => {
    const search = $('[data-picker-search]', picker);
    const results = $('[data-picker-results]', picker);
    const list = $('[data-picker-list]', picker);
    const countOut = $('[data-picker-count]', picker);
    const status = $('[data-picker-status]', picker);
    const max = Number(picker.dataset.max || 200);
    const ids = () => $$('input[name="products[]"]', list).map((i) => Number(i.value));
    const refresh = () => {
      const items = $$('li', list);
      items.forEach((li, i) => {
        $('[data-move="-1"]', li).disabled = i === 0;
        $('[data-move="1"]', li).disabled = i === items.length - 1;
      });
      if (countOut) countOut.textContent = items.length === 1 ? '1 product' : items.length + ' products';
      $$('button[data-add]', results).forEach((b) => { const on = ids().includes(Number(b.dataset.add)); b.disabled = on; $('.cat-add', b).textContent = on ? 'Added' : 'Add'; });
    };
    const wire = (li) => {
      $$('[data-move]', li).forEach((b) => b.addEventListener('click', () => {
        const step = Number(b.dataset.move);
        const sibling = step < 0 ? li.previousElementSibling : li.nextElementSibling;
        if (!sibling) return;
        if (step < 0) list.insertBefore(li, sibling); else list.insertBefore(sibling, li);
        refresh(); dirty(list);
        li.classList.add('is-moved'); window.setTimeout(() => li.classList.remove('is-moved'), 600);
        const again = $('[data-move="' + step + '"]', li); (again && !again.disabled ? again : b).focus();
      }));
      $('[data-remove]', li).addEventListener('click', () => {
        const next = li.nextElementSibling || li.previousElementSibling;
        li.remove(); refresh(); dirty(list);
        if (next) $('[data-remove]', next).focus(); else if (search) search.focus();
      });
    };
    const add = (item) => {
      if (ids().includes(item.id)) return;
      if (ids().length >= max) { if (status) status.textContent = 'A collection can hold up to ' + max + ' products.'; return; }
      const li = $('template[data-picker-item]', picker).content.firstElementChild.cloneNode(true);
      const img = $('img', li);
      if (item.thumb) img.src = item.thumb; else img.replaceWith(el('span', { class: 'thumb thumb--empty', 'aria-hidden': 'true' }));
      $('strong', li).textContent = item.name;
      $('.cat-sub', li).textContent = money(item.price_minor / 100) + ' · ' + (item.status === 'published' ? 'Published' : 'Draft');
      $('input', li).value = String(item.id);
      $$('[data-aria]', li).forEach((b) => b.setAttribute('aria-label', b.dataset.aria.replace('#', item.name)));
      list.append(li); wire(li); refresh(); dirty(list);
      if (status) status.textContent = item.name + ' added at the end.';
    };
    $$('li', list).forEach(wire);
    refresh();
    let timer = null; let seq = 0;
    if (search) search.addEventListener('input', () => {
      window.clearTimeout(timer);
      const q = search.value.trim();
      if (q === '') { results.replaceChildren(); return; }
      timer = window.setTimeout(async () => {
        const mine = ++seq;
        try {
          const res = await fetch(picker.dataset.searchUrl + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
          const body = await res.json();
          if (mine !== seq) return;
          const items = body.data || [];
          results.replaceChildren(...items.map((item) => {
            const button = el('button', { type: 'button', 'data-add': item.id }, [
              item.thumb ? el('img', { class: 'thumb', src: item.thumb, alt: '', width: 36, height: 36 }) : el('span', { class: 'thumb thumb--empty', 'aria-hidden': 'true' }),
              el('span', {}, [el('strong', { text: item.name }), el('span', { class: 'cat-sub', text: money(item.price_minor / 100) + ' · ' + (item.status === 'published' ? 'Published' : 'Draft') })]),
              el('span', { class: 'cat-add', text: 'Add' }),
            ]);
            button.addEventListener('click', () => add(item));
            return el('li', {}, [button]);
          }));
          if (status) status.textContent = items.length === 0 ? 'No products match “' + q + '”.' : items.length + (items.length === 1 ? ' product matches.' : ' products match.');
          refresh();
        } catch (e) {
          if (status) status.textContent = 'Search did not work. Check your connection and try again.';
        }
      }, 250);
    });
  });
})();
