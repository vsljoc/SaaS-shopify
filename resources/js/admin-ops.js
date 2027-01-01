/*
 * Store operations helpers for the site admin (design/notes/PAYMENTS.md): repeatable rows on the
 * shipping page (weight slabs, state extras), copy buttons for webhook addresses, and the tracking
 * link helper in the order page's "Mark as shipped" form.
 *
 * Plain script with no imports, so design/pages/*.html can load it from disk and Vite can bundle it.
 * Everything works without it: the rows already present plus one empty row post as they are, the
 * webhook address is a read-only field you can select, and the tracking link is a normal input.
 */
(function () {
  'use strict';
  const $ = (sel, ctx) => (ctx || document).querySelector(sel);
  const $$ = (sel, ctx) => Array.from((ctx || document).querySelectorAll(sel));

  /* One polite live region for short confirmations ("Row removed", "Copied"). */
  let liveEl = null;
  function say(text) {
    if (!liveEl) {
      liveEl = document.createElement('p');
      liveEl.className = 'sr-only';
      liveEl.setAttribute('aria-live', 'polite');
      document.body.appendChild(liveEl);
    }
    liveEl.textContent = '';
    window.setTimeout(() => { liveEl.textContent = text; }, 40);
  }

  /* ---------- Coupons: only the fields of the chosen kind ---------- */
  $$('input[data-kind]').forEach((radio) => {
    const form = radio.form;
    const show = () => {
      const on = $('input[data-kind]:checked', form);
      $$('[data-for]', form).forEach((part) => { part.hidden = !on || part.dataset.for !== on.value; });
    };
    radio.addEventListener('change', show);
    if (radio.checked) show();
  });

  /* ---------- Repeatable rows ----------
     <div data-rep="rates[slabs]" data-rep-prefix="slab" data-rep-noun="weight slab">
       <div data-rep-row> … inputs named rates[slabs][0][…], ids slab-0-…, <span data-rep-n>1</span> …
         <button data-rep-del> </div>
       <button data-rep-add>
     </div>
     Rows are renumbered after every change so the posted indexes stay 0, 1, 2 … */
  const escape = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  $$('[data-rep]').forEach((rep) => {
    const base = rep.dataset.rep;
    const prefix = rep.dataset.repPrefix || 'row';
    const noun = rep.dataset.repNoun || 'row';
    const nameRe = new RegExp('^' + escape(base) + '\\[\\d+\\]');
    const idRe = new RegExp('^' + escape(prefix) + '-\\d+-');
    const rows = () => $$('[data-rep-row]', rep);

    function renumber() {
      rows().forEach((row, i) => {
        $$('[name]', row).forEach((el) => { el.name = el.name.replace(nameRe, base + '[' + i + ']'); });
        $$('[id]', row).forEach((el) => { el.id = el.id.replace(idRe, prefix + '-' + i + '-'); });
        $$('[for]', row).forEach((el) => { el.htmlFor = el.htmlFor.replace(idRe, prefix + '-' + i + '-'); });
        $$('[aria-describedby]', row).forEach((el) => {
          el.setAttribute('aria-describedby', el.getAttribute('aria-describedby').split(/\s+/).map((t) => t.replace(idRe, prefix + '-' + i + '-')).join(' '));
        });
        $$('[data-rep-n]', row).forEach((el) => { el.textContent = String(i + 1); });
        const del = $('[data-rep-del]', row);
        if (del) del.setAttribute('aria-label', 'Remove ' + noun + ' ' + (i + 1));
      });
    }

    function clear(row) {
      $$('input, select, textarea', row).forEach((el) => {
        if (el.type === 'hidden') return;
        if (el.tagName === 'SELECT') el.selectedIndex = 0; else el.value = '';
        el.removeAttribute('aria-invalid');
        const described = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter((t) => t && !/-err$/.test(t));
        if (described.length) el.setAttribute('aria-describedby', described.join(' ')); else el.removeAttribute('aria-describedby');
      });
      $$('.error', row).forEach((el) => el.remove());
      $$('.msg', row).forEach((el) => { el.hidden = true; });
    }

    function dirty() { const form = rep.closest('form'); if (form) form.dispatchEvent(new Event('input', { bubbles: true })); }

    rep.addEventListener('click', (e) => {
      const del = e.target.closest('[data-rep-del]');
      if (del && rep.contains(del)) {
        const row = del.closest('[data-rep-row]');
        const list = rows();
        const index = list.indexOf(row);
        if (list.length <= 1) {
          clear(row);
          const first = $('input, select', row); if (first) first.focus();
        } else {
          row.remove();
          renumber();
          const next = rows()[Math.min(index, rows().length - 1)];
          const focus = next ? $('[data-rep-del]', next) : $('[data-rep-add]', rep);
          if (focus) focus.focus();
        }
        say(noun.charAt(0).toUpperCase() + noun.slice(1) + ' removed.');
        dirty();
        return;
      }
      const add = e.target.closest('[data-rep-add]');
      if (add && rep.contains(add)) {
        const list = rows();
        const source = list[list.length - 1];
        if (!source) return;
        const row = source.cloneNode(true);
        clear(row);
        $$('.msg', row).forEach((el) => el.remove());   // the words under a field belong to the row above (tool.js)
        row.classList.add('is-new');
        source.after(row);
        renumber();
        const first = $('input:not([type="hidden"]), select', row);
        if (first) first.focus();
        say(noun.charAt(0).toUpperCase() + noun.slice(1) + ' ' + rows().length + ' added.');
      }
    });
    // Add and Remove only work with script, so they are hidden in the markup until now.
    $$('[data-rep-add], [data-rep-del]', rep).forEach((b) => { b.hidden = false; });
    $$('[data-rep-nojs]', rep).forEach((el) => { el.hidden = true; });
    renumber();
  });

  /* ---------- Copy buttons (webhook addresses) ---------- */
  $$('[data-copy]').forEach((btn) => {
    const field = document.getElementById(btn.dataset.copy);
    if (!field) return;
    btn.hidden = false;
    const label = $('[data-copy-label]', btn) || btn;
    const idle = label.textContent;
    let timer = 0;
    btn.addEventListener('click', () => {
      const text = field.value;
      const done = () => {
        label.textContent = 'Copied';
        btn.classList.add('is-copied');
        say('Webhook address copied.');
        window.clearTimeout(timer);
        timer = window.setTimeout(() => { label.textContent = idle; btn.classList.remove('is-copied'); }, 2000);
      };
      const fallback = () => {
        field.focus(); field.select();
        try { if (document.execCommand('copy')) { done(); return; } } catch (err) { /* select it for the owner instead */ }
        say('Press Control and C to copy the selected address.');
      };
      if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, fallback);
      else fallback();
    });
    field.addEventListener('focus', () => field.select());
  });

  /* ---------- Tracking link from the courier's pattern ----------
     <form data-ship-form data-couriers='{"delhivery":{"label":"Delhivery","url_pattern":"https://…{number}"}}'>
     The link follows the courier and number until the owner types a link of their own; clearing
     the link hands it back to the helper. */
  $$('[data-ship-form]').forEach((form) => {
    let couriers = {};
    try { couriers = JSON.parse(form.dataset.couriers || '{}') || {}; } catch (err) { couriers = {}; }
    const courier = $('select[name="courier"]', form);
    const number = $('input[name="tracking_number"]', form);
    const link = $('input[name="tracking_url"]', form);
    const other = $('.courier-other', form);
    if (!courier || !number || !link) return;
    const build = () => {
      const pattern = (couriers[courier.value] || {}).url_pattern || '';
      const n = number.value.trim();
      return pattern && n ? pattern.split('{number}').join(encodeURIComponent(n)) : '';
    };
    let own = link.value.trim() !== '' && link.value.trim() !== build();
    const sync = () => { if (!own) link.value = build(); };
    const toggleOther = () => {
      if (!other) return;
      const show = courier.value === 'other';
      // CSS (:has) normally does this; the attribute keeps it right where :has is missing.
      other.hidden = !show;
      if (!show) { const input = $('input', other); if (input && input === document.activeElement) courier.focus(); }
    };
    courier.addEventListener('change', () => { sync(); toggleOther(); });
    number.addEventListener('input', sync);
    link.addEventListener('input', () => { own = link.value.trim() !== ''; });
    toggleOther();
  });
})();
