/*
 * Store catalogue behaviour (design/notes/STORE.md): filter drawer and sort sheet, desktop filters
 * that apply on change, "Load more", product tabs, the product gallery, variant pickers and the
 * sticky buy bar. Everything works without this file: sheets open with :target, filters have an
 * Apply button, "Load more" is a link to the next page, tab panels stack, the gallery scrolls and
 * the buy form has a plain variant list.
 */
(function () {
  'use strict';
  const $ = (s, c) => (c || document).querySelector(s);
  const $$ = (s, c) => Array.from((c || document).querySelectorAll(s));
  const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
  const live = (() => {
    let el = $('[data-cat-live]');
    if (!el) {
      el = document.createElement('p');
      el.className = 'sr-only';
      el.setAttribute('aria-live', 'polite');
      el.setAttribute('data-cat-live', '');
      document.body.appendChild(el);
    }
    return (text) => { el.textContent = ''; setTimeout(() => { el.textContent = text; }, 30); };
  })();

  /* ---------- Sheets: filter drawer and sort sheet ---------- */
  let openSheet = null;
  let sheetOpener = null;
  const sheets = $$('[data-cat-sheet]');
  const closeSheet = (restore = true) => {
    if (!openSheet) return;
    openSheet.classList.remove('is-open');
    document.body.classList.remove('cat-locked');
    if (location.hash === '#' + openSheet.id) history.replaceState(null, '', location.pathname + location.search);
    const opener = sheetOpener;
    openSheet = null;
    sheetOpener = null;
    if (restore && opener) opener.focus();
  };
  const showSheet = (sheet, opener) => {
    if (openSheet && openSheet !== sheet) closeSheet(false);
    openSheet = sheet;
    sheetOpener = opener || document.activeElement;
    sheet.classList.add('is-open');
    document.body.classList.add('cat-locked');
    const panel = $('[data-cat-panel]', sheet) || sheet;
    const first = $('[data-cat-focus]', panel) || $$(FOCUSABLE, panel)[0];
    if (first) first.focus();
  };
  document.addEventListener('click', (e) => {
    const link = e.target.closest('a[href^="#"], [data-cat-open]');
    if (link) {
      const id = link.dataset.catOpen || link.getAttribute('href').slice(1);
      const sheet = id ? document.getElementById(id) : null;
      if (sheet && sheet.hasAttribute('data-cat-sheet')) {
        e.preventDefault();
        showSheet(sheet, link);
        return;
      }
    }
    if (openSheet && e.target.closest('[data-cat-close]')) {
      e.preventDefault();
      closeSheet();
    }
  });
  document.addEventListener('keydown', (e) => {
    if (!openSheet) return;
    if (e.key === 'Escape') { e.preventDefault(); closeSheet(); return; }
    if (e.key !== 'Tab') return;
    const items = $$(FOCUSABLE, $('[data-cat-panel]', openSheet) || openSheet).filter((el) => el.offsetParent !== null);
    if (!items.length) return;
    const first = items[0];
    const last = items[items.length - 1];
    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  });
  // Arriving with #cat-filters in the address (the no-script link) opens the sheet properly.
  const hashed = location.hash ? document.getElementById(location.hash.slice(1)) : null;
  if (hashed && hashed.hasAttribute('data-cat-sheet')) showSheet(hashed, null);
  // A sheet that stops being a sheet (the sidebar from 990px) closes quietly.
  const wide = window.matchMedia('(min-width: 990px)');
  const onWide = () => { if (wide.matches && openSheet && openSheet.classList.contains('cat-side')) closeSheet(false); };
  if (wide.addEventListener) wide.addEventListener('change', onWide);
  sheets.forEach((s) => s.setAttribute('data-ready', ''));

  /* ---------- Filters: apply on change beside the grid; send only the values in use ---------- */
  $$('form[data-cat-filters]').forEach((form) => {
    form.addEventListener('change', (e) => {
      if (!wide.matches || form.closest('.cat-side.is-open')) return;
      if (e.target.matches('input[type="number"]')) return; // prices apply on Enter or with the button
      form.requestSubmit ? form.requestSubmit() : form.submit();
    });
    form.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && e.target.matches('input[type="number"]')) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.submit(); }
    });
  });
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!form.matches('form[data-cat-filters], form[data-cat-sort]')) return;
    $$('input, select', form).forEach((el) => {
      if (el.name && !el.disabled && el.value === '' && (el.type === 'number' || el.type === 'hidden' || el.tagName === 'SELECT')) el.disabled = true;
    });
  }, true);
  window.addEventListener('pageshow', () => $$('form[data-cat-filters] [disabled], form[data-cat-sort] [disabled]').forEach((el) => { el.disabled = false; }));

  /* ---------- Load more: fetch the next page and append its cards ---------- */
  document.addEventListener('click', async (e) => {
    const more = e.target.closest('[data-cat-more]');
    if (!more) return;
    const grid = $('[data-cat-grid]');
    const wrap = more.closest('[data-cat-more-wrap]');
    if (!grid || !wrap) return;
    e.preventDefault();
    if (more.getAttribute('aria-busy') === 'true') return;
    more.setAttribute('aria-busy', 'true');
    const label = more.textContent;
    more.textContent = 'Loading…';
    try {
      const res = await fetch(more.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
      if (!res.ok) throw new Error(String(res.status));
      const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
      const items = $$('[data-cat-grid] > li', doc);
      const nextWrap = $('[data-cat-more-wrap]', doc);
      if (!items.length || !nextWrap) throw new Error('empty');
      const firstNew = document.importNode(items[0], true);
      grid.appendChild(firstNew);
      items.slice(1).forEach((li) => grid.appendChild(document.importNode(li, true)));
      wrap.innerHTML = nextWrap.innerHTML;
      const link = $('a', firstNew);
      if (link) link.focus({ preventScroll: true });
      // The next page says "Showing 25 to 48 of 60"; on this page all of them are showing now.
      const shown = $('[data-cat-shown]', wrap);
      if (shown) shown.textContent = shown.textContent.trim().replace(/^Showing\s+\d+\s+to\s+\d+\s+of/, 'Showing ' + grid.children.length + ' of');
      live((shown ? shown.textContent.trim() : items.length + ' more products') + '.');
    } catch (err) {
      more.textContent = label;
      more.removeAttribute('aria-busy');
      window.location.href = more.href;
    }
  });

  /* ---------- Product tabs: one panel at a time, arrow keys move between tabs ---------- */
  $$('[data-cat-tabs]').forEach((root) => {
    const tabs = $$('[role="tab"]', root);
    const panels = tabs.map((t) => document.getElementById(t.getAttribute('aria-controls')));
    if (!tabs.length || panels.some((p) => !p)) return;
    const select = (i, focus) => {
      tabs.forEach((t, j) => {
        const on = i === j;
        t.setAttribute('aria-selected', on ? 'true' : 'false');
        t.tabIndex = on ? 0 : -1;
        panels[j].hidden = !on;
      });
      if (focus) tabs[i].focus();
    };
    tabs.forEach((t, i) => {
      t.addEventListener('click', () => select(i, false));
      t.addEventListener('keydown', (e) => {
        const n = tabs.length;
        const to = { ArrowRight: (i + 1) % n, ArrowLeft: (i - 1 + n) % n, Home: 0, End: n - 1 }[e.key];
        if (to === undefined) return;
        e.preventDefault();
        select(to, true);
      });
    });
    select(Math.max(0, tabs.findIndex((t) => t.getAttribute('aria-selected') === 'true')), false);
  });

  /* ---------- Gallery: swipe or scroll the track; thumbnails and dots follow ---------- */
  const galleries = new Map();
  $$('[data-cat-gallery]').forEach((root) => {
    const track = $('[data-cat-track]', root);
    if (!track) return;
    const slides = $$('[data-cat-slide]', track);
    const thumbs = $$('[data-cat-thumb]', root);
    const dots = $$('[data-cat-dot]', root);
    let current = 0;
    const mark = (i) => {
      current = i;
      thumbs.forEach((t, j) => t.setAttribute('aria-current', j === i ? 'true' : 'false'));
      dots.forEach((d, j) => d.classList.toggle('is-active', j === i));
    };
    const goTo = (i, smooth = true) => {
      if (i < 0 || i >= slides.length) return;
      const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      track.scrollTo({ left: slides[i].offsetLeft - track.offsetLeft, behavior: smooth && !reduce ? 'smooth' : 'auto' });
      mark(i);
    };
    let frame = 0;
    track.addEventListener('scroll', () => {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(() => {
        const i = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
        if (i !== current && i >= 0 && i < slides.length) mark(i);
      });
    }, { passive: true });
    thumbs.forEach((t, i) => t.addEventListener('click', (e) => { e.preventDefault(); goTo(i); }));
    track.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowRight') { e.preventDefault(); goTo(Math.min(slides.length - 1, current + 1)); }
      if (e.key === 'ArrowLeft') { e.preventDefault(); goTo(Math.max(0, current - 1)); }
    });
    galleries.set(root, { goTo });
  });

  /* ---------- Variant pickers ---------- */
  $$('[data-cat-product]').forEach((root) => {
    const json = $('script[data-cat-json]', root);
    let data = null;
    try { data = json ? JSON.parse(json.textContent || '{}') : null; } catch (err) { data = null; }
    if (!data || !Array.isArray(data.variants)) return;
    const options = Array.isArray(data.options) ? data.options : [];
    const variants = data.variants;
    const sets = options.map((o, i) => $('[data-cat-opt="' + i + '"]', root));
    const select = $('[data-cat-variant]', root);
    const priceEl = $$('[data-cat-price]');
    const mrpEl = $$('[data-cat-mrp]');
    const offEl = $$('[data-cat-off]');
    const stockEl = $('[data-cat-stock]', root);
    const skuEl = $('[data-cat-sku]', root);
    const qty = $('[data-cat-qty]', root);
    const add = $('[data-cat-add]', root);
    const form = add ? add.form : null;
    const error = $('[data-cat-error]', root);
    const gallery = galleries.get($('[data-cat-gallery]')) || null;
    const sel = options.map((o, i) => {
      const checked = sets[i] ? $('input:checked', sets[i]) : null;
      return checked ? checked.value : null;
    });

    const matches = (v, upto, value) => {
      for (let j = 0; j < upto; j++) {
        if (sel[j] !== null && v.option_values[options[j].name] !== sel[j]) return false;
      }
      return v.option_values[options[upto].name] === value;
    };
    const available = (i, value) => variants.some((v) => v.stock > 0 && matches(v, i, value));
    const chosen = () => (sel.every((s) => s !== null) ? variants.find((v) => options.every((o, i) => v.option_values[o.name] === sel[i])) || null : null);
    const missing = () => options.filter((o, i) => sel[i] === null).map((o) => o.name.toLowerCase());
    const words = (list) => (list.length < 2 ? list.join('') : list.slice(0, -1).join(', ') + ' and ' + list[list.length - 1]);
    const setText = (els, text, show) => els.forEach((el) => { el.textContent = text; el.hidden = !show; });

    const render = (fromUser) => {
      options.forEach((o, i) => {
        if (!sets[i]) return;
        $$('input', sets[i]).forEach((input) => {
          input.disabled = !available(i, input.value);
          input.checked = sel[i] === input.value;
          const label = input.closest('label');
          if (label) label.title = input.disabled ? input.value + ', sold out' : input.value;
        });
        const shown = $('[data-cat-chosen]', sets[i]);
        if (shown) shown.textContent = sel[i] === null ? 'choose one' : sel[i];
      });
      const v = chosen();
      if (select) select.value = v ? String(v.id) : '';
      if (skuEl) {
        skuEl.textContent = v && v.sku ? v.sku : '';
        if (skuEl.parentElement) skuEl.parentElement.hidden = !(v && v.sku);
      }
      if (v) {
        setText(priceEl, v.price_label, true);
        setText(mrpEl, v.compare_at_label ? 'MRP ' + v.compare_at_label : '', !!v.off);
        setText(offEl, v.off ? v.off + '% off' : '', !!v.off);
        if (stockEl) {
          stockEl.textContent = v.stock > 0 ? v.stock_label : 'Sold out in this choice';
          stockEl.className = 'cat-stock' + (v.stock <= 0 ? ' cat-stock--out' : v.stock_state === 'low' ? ' cat-stock--low' : '');
        }
        if (qty) {
          qty.max = String(Math.max(1, Math.min(data.max_quantity || 99, v.stock)));
          if (Number(qty.value) > Number(qty.max)) qty.value = qty.max;
        }
        if (add) add.textContent = v.stock > 0 ? 'Add to cart' : 'Sold out';
        if (add) add.disabled = v.stock <= 0;
        if (fromUser && gallery && v.media_index !== null && v.media_index !== undefined) gallery.goTo(v.media_index);
        if (fromUser) {
          const url = new URL(window.location.href);
          url.searchParams.set('variant', String(v.id));
          history.replaceState(null, '', url.pathname + url.search + url.hash);
          live(v.title + ', ' + v.price_label + ', ' + (v.stock > 0 ? v.stock_label : 'sold out') + '.');
        }
      } else {
        setText(priceEl, data.price_label, true);
        setText(mrpEl, data.compare_at_label ? 'MRP ' + data.compare_at_label : '', !!data.off);
        setText(offEl, data.off ? data.off + '% off' : '', !!data.off);
        const anyStock = variants.some((x) => x.stock > 0);
        if (stockEl) {
          stockEl.textContent = anyStock ? 'Choose a ' + words(missing()) + ' to see availability' : 'Sold out';
          stockEl.className = 'cat-stock ' + (anyStock ? 'cat-stock--wait' : 'cat-stock--out');
        }
        if (add) { add.textContent = anyStock ? 'Add to cart' : 'Sold out'; add.disabled = !anyStock; }
      }
      $$('[data-cat-sticky-add]').forEach((b) => { if (add) { b.textContent = add.textContent; b.disabled = add.disabled; } });
      if (error && fromUser) { error.hidden = true; error.textContent = ''; }
    };

    sets.forEach((set, i) => {
      if (!set) return;
      set.addEventListener('change', (e) => {
        if (!e.target.matches('input[type="radio"]')) return;
        sel[i] = e.target.value;
        // A later choice that no longer exists with this one is cleared, never silently kept.
        for (let k = i + 1; k < options.length; k++) {
          if (sel[k] !== null && !available(k, sel[k])) sel[k] = null;
        }
        render(true);
      });
    });

    if (form) {
      form.addEventListener('submit', (e) => {
        if (chosen() || !options.length) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        const first = sets.find((s, i) => s && sel[i] === null);
        const message = 'Choose a ' + words(missing()) + ' first.';
        if (error) { error.textContent = message; error.hidden = false; }
        live(message);
        if (first) {
          first.scrollIntoView({ behavior: 'smooth', block: 'center' });
          const input = $('input:not(:disabled)', first);
          if (input) input.focus({ preventScroll: true });
        }
      }, true);
    }
    render(false);
  });

  /* ---------- Sticky buy bar: shows once the main button has scrolled out of view ---------- */
  const sticky = $('[data-cat-sticky]');
  const mainAdd = $('[data-cat-add]');
  if (sticky && mainAdd && 'IntersectionObserver' in window) {
    sticky.classList.add('is-hidden');
    new IntersectionObserver(([entry]) => {
      const past = !entry.isIntersecting && entry.boundingClientRect.top < 0;
      sticky.classList.toggle('is-hidden', !past);
    }).observe(mainAdd);
  }
})();
