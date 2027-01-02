/*
 * Studio platform behaviour. Plain script with no imports so design/pages/*.html can load it
 * from disk and Vite can bundle it for the app. Every enhancement degrades to plain HTML.
 */
(function () {
  'use strict';
  const root = document.documentElement;
  // Fetch balances separately so a billing outage cannot prevent the application shell rendering.
  let balancesBusy = false;
  async function refreshBalances() {
    if (balancesBusy || document.hidden) return;
    balancesBusy = true;
    try {
      await Promise.all(Array.from(document.querySelectorAll('[data-ai-balance]')).map(async (link) => {
        const value = link.querySelector('[data-ai-available]');
        try {
          const response = await fetch(link.dataset.aiBalance, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: AbortSignal.timeout(8000) });
          if (!response.ok) throw new Error('unavailable');
          const data = await response.json();
          value.textContent = data.available;
          link.href = data.history_url;
          link.title = data.reserved + ' reserved · View usage';
          link.dataset.state = 'ready';
        } catch (_) {
          if (value.textContent === '…') value.textContent = 'Unavailable';
          link.title = 'Balance could not refresh. Open usage history to retry.';
          link.dataset.state = 'stale';
        }
      }));
      const wallet = document.querySelector('[data-wallet-available]');
      if (wallet) {
        try {
          const response = await fetch(wallet.dataset.walletAvailable, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: AbortSignal.timeout(8000) });
          if (!response.ok) throw new Error('unavailable');
          const data = await response.json();
          wallet.textContent = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(data.available_minor / 100);
        } catch (_) { if (wallet.textContent === '…') wallet.textContent = 'Unavailable'; }
      }
      // Chats waiting for this person: a badge in the menu and a count in the tab title.
      const badge = document.querySelector('[data-inbox-count]');
      if (badge) {
        try {
          const response = await fetch(badge.dataset.inboxCount, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: AbortSignal.timeout(8000) });
          if (!response.ok) throw new Error('unavailable');
          const n = Number((await response.json()).count) || 0;
          badge.hidden = n === 0;
          badge.textContent = n > 99 ? '99+' : String(n);
          badge.setAttribute('aria-label', n + (n === 1 ? ' chat needs' : ' chats need') + ' a reply');
          document.title = document.title.replace(/^\(\d+\+?\) /, '');
          if (n > 0) document.title = '(' + badge.textContent + ') ' + document.title;
        } catch (_) { /* keep the last count */ }
      }
    } finally { balancesBusy = false; }
  }
  window.addEventListener('focus', refreshBalances);
  window.addEventListener('ai-balance-refresh', refreshBalances);
  document.addEventListener('visibilitychange', refreshBalances);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', refreshBalances); else refreshBalances();
  setInterval(refreshBalances, 30000);
  root.classList.add('js');
  const $ = (sel, ctx) => (ctx || document).querySelector(sel);
  const $$ = (sel, ctx) => Array.from((ctx || document).querySelectorAll(sel));

  /* ---------- Drawers (public menu) and the app sidebar ---------- */
  let lastOpener = null;
  function openDrawer(drawer, opener) {
    lastOpener = opener || document.activeElement;
    drawer.hidden = false;
    drawer.classList.add('is-open');
    document.body.classList.add('no-scroll');
    const focusable = $('a, button, input', drawer.querySelector('.drawer__panel') || drawer);
    if (focusable) focusable.focus();
  }
  function closeDrawer(drawer) {
    drawer.classList.remove('is-open');
    drawer.hidden = true;
    document.body.classList.remove('no-scroll');
    if (lastOpener) lastOpener.focus();
  }
  $$('[data-drawer-open]').forEach((btn) => btn.addEventListener('click', () => {
    const drawer = document.getElementById(btn.dataset.drawerOpen);
    if (drawer) { openDrawer(drawer, btn); btn.setAttribute('aria-expanded', 'true'); }
  }));
  $$('[data-drawer-close]').forEach((btn) => btn.addEventListener('click', () => {
    const drawer = btn.closest('.drawer');
    if (drawer) closeDrawer(drawer);
    $$('[data-drawer-open]').forEach((b) => b.setAttribute('aria-expanded', 'false'));
  }));

  const side = $('.app-side');
  function setSide(open) {
    if (!side) return;
    side.classList.toggle('is-open', open);
    document.body.classList.toggle('no-scroll', open && window.innerWidth < 990);
    $$('[data-side-toggle]').forEach((b) => b.setAttribute('aria-expanded', String(open)));
    if (open) { const first = $('.nav-item, a, button', side); if (first) first.focus(); }
  }
  $$('[data-side-toggle]').forEach((btn) => btn.addEventListener('click', () => setSide(!side.classList.contains('is-open'))));
  if (side) side.addEventListener('click', (e) => { if (e.target === side) setSide(false); });

  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    $$('.drawer.is-open').forEach(closeDrawer);
    if (side && side.classList.contains('is-open')) setSide(false);
    $$('details.menu[open], details[data-menu][open]').forEach((d) => { d.open = false; const s = $('summary', d); if (s) s.focus(); });
  });
  document.addEventListener('click', (e) => {
    $$('details.menu[open], details[data-menu][open]').forEach((d) => { if (!d.contains(e.target)) d.open = false; });
  });

  /* ---------- Password reveal and live rules ---------- */
  $$('[data-reveal]').forEach((btn) => btn.addEventListener('click', () => {
    const input = document.getElementById(btn.dataset.reveal);
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.textContent = show ? 'Hide' : 'Show';
    btn.setAttribute('aria-pressed', String(show));
  }));
  $$('[data-pw-rules]').forEach((list) => {
    const input = document.getElementById(list.dataset.pwRules);
    const confirm = list.dataset.pwConfirm ? document.getElementById(list.dataset.pwConfirm) : null;
    if (!input) return;
    const check = () => {
      $$('li[data-rule]', list).forEach((li) => {
        const rule = li.dataset.rule;
        let met = false;
        if (rule.startsWith('min:')) met = input.value.length >= Number(rule.slice(4));
        if (rule === 'match' && confirm) met = input.value !== '' && input.value === confirm.value;
        // Same classes as Laravel's Password rule: letters by case, digits, and \p{Z}\p{S}\p{P}.
        if (rule === 'mixed') met = /\p{Ll}/u.test(input.value) && /\p{Lu}/u.test(input.value);
        if (rule === 'number') met = /\p{N}/u.test(input.value);
        if (rule === 'symbol') met = /[\p{Z}\p{S}\p{P}]/u.test(input.value);
        li.classList.toggle('is-met', met);
      });
    };
    input.addEventListener('input', check);
    if (confirm) confirm.addEventListener('input', check);
    check();
  });

  /* ---------- Forms: confirm, pending state, dirty guard ---------- */
  const dialog = document.getElementById('confirm-dialog');
  // `type`: a word the person writes before something big is removed, so it can't happen by one wrong click.
  function askConfirm(message, danger, title, okLabel, cancelLabel, type) {
    if (!dialog || typeof dialog.showModal !== 'function') return Promise.resolve(window.confirm(message));
    $('[data-confirm-text]', dialog).textContent = message;
    const heading = $('#confirm-title', dialog);
    if (heading) heading.textContent = title || 'Please confirm';
    const ok = $('[data-confirm-ok]', dialog);
    ok.textContent = okLabel || 'Confirm';
    ok.className = danger ? 'btn btn--danger btn--sure' : 'btn';
    dialog.classList.toggle('is-danger', Boolean(danger));
    const typeBox = $('[data-confirm-type]', dialog);
    if (typeBox) {
      typeBox.hidden = !type;
      $('b', typeBox).textContent = type || '';
      const word = $('input', typeBox);
      word.value = '';
      ok.disabled = Boolean(type);
      word.oninput = () => { ok.disabled = word.value.trim().toLowerCase() !== type.trim().toLowerCase(); };
    }
    const cancel = $('[data-confirm-cancel]', dialog);
    cancel.textContent = cancelLabel || 'Cancel';
    dialog.returnValue = '';
    dialog.showModal();
    (type && typeBox ? $('input', typeBox) : cancel).focus();
    return new Promise((resolve) => {
      dialog.addEventListener('close', () => resolve(dialog.returnValue === 'ok'), { once: true });
    });
  }
  window.askConfirm = askConfirm;
  $$('form:not([method="dialog"])').forEach((form) => {
    form.addEventListener('submit', (e) => {
      if (form.dataset.confirm && !form.dataset.confirmed) {
        e.preventDefault();
        askConfirm(form.dataset.confirm, form.dataset.confirmDanger !== undefined, form.dataset.confirmTitle, form.dataset.confirmOkLabel, form.dataset.confirmCancelLabel, form.dataset.confirmType).then((yes) => {
          if (yes) { form.dataset.confirmed = '1'; form.requestSubmit(e.submitter || undefined); }
        });
        return;
      }
      if (form.dataset.pending === '1') { e.preventDefault(); return; }
      form.dataset.pending = '1';
      form.dataset.dirty = '';
      const btn = e.submitter || $('button[type="submit"], button:not([type])', form);
      if (btn && !btn.hasAttribute('data-no-pending')) { btn.classList.add('is-pending'); btn.setAttribute('aria-busy', 'true'); }
      window.setTimeout(() => { form.dataset.pending = ''; if (btn) { btn.classList.remove('is-pending'); btn.removeAttribute('aria-busy'); } }, 8000);
    });
    if (form.hasAttribute('data-dirty-guard')) {
      form.addEventListener('input', () => { form.dataset.dirty = '1'; const st = $('[data-save-state]', form); if (st) st.textContent = 'Unsaved changes'; });
    }
  });
  window.addEventListener('beforeunload', (e) => {
    if ($$('form[data-dirty-guard]').some((f) => f.dataset.dirty === '1')) { e.preventDefault(); e.returnValue = ''; }
  });

  /* ---------- Live address preview (sign-up hero, new site form) ---------- */
  const slugify = (v) => v.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 63);
  $$('[data-address-input]').forEach((input) => {
    const key = input.dataset.addressInput;
    const outs = $$('[data-address-out="' + key + '"]');
    const names = $$('[data-name-out="' + key + '"]');
    const fallback = input.dataset.fallback || 'yourname';
    const update = () => {
      const slug = slugify(input.value) || fallback;
      outs.forEach((o) => { o.textContent = slug; });
      names.forEach((n) => { n.textContent = input.value.trim() || n.dataset.default || ''; });
    };
    input.addEventListener('input', update);
    update();
  });
  $$('[data-slug-from]').forEach((slugInput) => {
    const source = document.getElementById(slugInput.dataset.slugFrom);
    if (!source) return;
    let touched = slugInput.value !== '';
    slugInput.addEventListener('input', () => { touched = true; slugInput.value = slugify(slugInput.value); slugInput.dispatchEvent(new Event('change')); });
    source.addEventListener('input', () => { if (!touched) { slugInput.value = slugify(source.value); slugInput.dispatchEvent(new Event('input')); touched = false; } });
  });

  // New site: the chosen template stays chosen when the gallery is filtered or another page of it is opened.
  const templateChoice = $('[data-template-choice]');
  if (templateChoice) {
    const keep = (key) => {
      templateChoice.value = key;
      templateChoice.disabled = false;
      $$('[data-template-pages] a[href], a[data-template-link]').forEach((a) => {
        const url = new URL(a.href);
        url.searchParams.set('template', key);
        a.href = url.href;
      });
    };
    $$('input[name="template_key"]').forEach((radio) => radio.addEventListener('change', () => { if (radio.checked) keep(radio.value); }));
  }

  /* ---------- Editor: viewport, focal point, section order, range readouts ---------- */
  $$('[data-viewport]').forEach((btn) => btn.addEventListener('click', () => {
    const frame = $(btn.dataset.target || '.canvas-frame');
    if (!frame) return;
    frame.classList.toggle('is-mobile', btn.dataset.viewport === 'mobile');
    $$('[data-viewport]').forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
  }));
  $$('[data-readout]').forEach((input) => {
    const out = document.getElementById(input.dataset.readout);
    const sync = () => { if (out) out.textContent = input.value; };
    input.addEventListener('input', sync); sync();
  });
  $$('[data-focal]').forEach((stage) => {
    const fx = document.getElementById(stage.dataset.focalX);
    const fy = document.getElementById(stage.dataset.focalY);
    const dot = $('.focal__dot', stage);
    if (!fx || !fy || !dot) return;
    const render = () => { dot.style.left = fx.value + '%'; dot.style.top = fy.value + '%'; };
    stage.addEventListener('click', (e) => {
      const r = stage.getBoundingClientRect();
      fx.value = Math.round(Math.max(0, Math.min(100, ((e.clientX - r.left) / r.width) * 100)));
      fy.value = Math.round(Math.max(0, Math.min(100, ((e.clientY - r.top) / r.height) * 100)));
      fx.dispatchEvent(new Event('input', { bubbles: true })); fy.dispatchEvent(new Event('input', { bubbles: true }));
      render();
    });
    fx.addEventListener('input', render); fy.addEventListener('input', render); render();
  });
  $$('[data-order-list]').forEach((list) => {
    const input = document.getElementById(list.dataset.orderList);
    if (!input) return;
    const labels = JSON.parse(list.dataset.labels || '{}');
    const render = () => {
      const items = input.value.split(',').filter(Boolean);
      list.replaceChildren();
      items.forEach((block, i) => {
        const li = document.createElement('li');
        const name = document.createElement('span');
        name.textContent = labels[block] || block.replace(/_/g, ' ');
        li.append(name);
        [['Move up', -1, '↑'], ['Move down', 1, '↓']].forEach(([label, d, glyph]) => {
          const b = document.createElement('button');
          b.type = 'button'; b.textContent = glyph; b.setAttribute('aria-label', label + ': ' + name.textContent);
          b.disabled = i + d < 0 || i + d >= items.length;
          b.addEventListener('click', () => {
            const next = items.slice(); [next[i], next[i + d]] = [next[i + d], next[i]];
            input.value = next.join(','); input.dispatchEvent(new Event('input', { bubbles: true })); render();
            const again = $$('button', list)[(i + d) * 2 + (d < 0 ? 0 : 1)]; if (again && !again.disabled) again.focus();
          });
          li.append(b);
        });
        list.append(li);
      });
    };
    $$('input[name="template_key"][data-blocks]').forEach((radio) => radio.addEventListener('change', () => { input.value = radio.dataset.blocks; render(); }));
    render();
  });

  /* ---------- Section entrances on public pages ---------- */
  const reveal = $$('.reveal-ready');
  if (reveal.length && 'IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const io = new IntersectionObserver((entries) => entries.forEach((en) => {
      if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); }
    }), { rootMargin: '0px 0px -10% 0px' });
    reveal.forEach((sec) => $$('.reveal', sec).forEach((el, i) => { el.style.setProperty('--i', String(i % 6)); io.observe(el); }));
  } else {
    reveal.forEach((sec) => sec.classList.remove('reveal-ready'));
  }

  /* ---------- Flash toasts disappear after a while ---------- */
  $$('.toast[data-autohide]').forEach((t) => window.setTimeout(() => { t.hidden = true; }, 6000));

  /* ---------- Inventory ---------- */
  // Something is being read in the background: look again, as long as the page is in front.
  const again = $('[data-reload-after]');
  if (again) {
    const timer = window.setInterval(() => { if (!document.hidden) { window.clearInterval(timer); window.location.reload(); } }, Number(again.dataset.reloadAfter) * 1000);
  }

  /* ---------- Calendar ---------- */
  // Selects that apply on change (the form still has a <noscript> button).
  $$('select[data-autosubmit], input[type="checkbox"][data-autosubmit]').forEach((s) => s.addEventListener('change', () => s.form && s.form.requestSubmit()));

  // Public booking: show times in the visitor's own zone. Only when the page did not get one in the URL.
  const tzHost = $('[data-bk-detect-tz]');
  if (tzHost) {
    let zone = '';
    try { zone = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) { /* keep the host's zone */ }
    const url = new URL(tzHost.dataset.bkDetectTz, window.location.href);
    const here = new URL(window.location.href).searchParams.get('tz');
    // One try per tab: if the server does not accept this zone, stay on the host's zone instead of looping.
    let tried = false;
    try { tried = window.sessionStorage.getItem('bk-tz-tried') === zone; window.sessionStorage.setItem('bk-tz-tried', zone); } catch (e) { tried = here !== null; }
    if (zone && !tried && here !== zone && url.origin === window.location.origin) {
      url.searchParams.set('tz', zone);
      window.location.replace(url.toString());
    }
  }

  // Free times inside a frame on another website: tell it how high they are.
  if (document.body.hasAttribute('data-bk-embed') && window.parent !== window) {
    const tell = () => window.parent.postMessage({ type: 'studio-book-height', height: Math.ceil($('#main').getBoundingClientRect().height) }, '*');
    new ResizeObserver(tell).observe($('#main'));
    tell();
  }

  // Time ranges of a day: add and remove rows. The spare empty row is only for pages without JavaScript.
  $$('[data-ranges]').forEach((box) => {
    const rows = () => $$('[data-range]', box);
    const add = $('[data-range-add]', box);
    const max = Number(box.dataset.max) || 6;
    const changed = () => box.dispatchEvent(new Event('input', { bubbles: true }));
    let next = rows().length;
    $$('[data-spare]', box).forEach((row) => row.remove());
    const sync = () => {
      const list = rows();
      list.forEach((row) => { $('[data-range-remove]', row).hidden = list.length < 2; });
      add.hidden = list.length >= max;
    };
    add.addEventListener('click', () => {
      const list = rows();
      const row = list[list.length - 1].cloneNode(true);
      // Every row keeps its own number, so removing one never mixes up the others.
      const n = next++;
      $$('input', row).forEach((input) => { input.value = ''; input.placeholder = ''; input.name = input.name.replace(/\[\d+\](\[\w+\])$/, '[' + n + ']$1'); });
      add.before(row);
      sync();
      $('input', row).focus();
      changed();
    });
    box.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-range-remove]');
      if (!btn || rows().length < 2) return;
      btn.closest('[data-range]').remove();
      sync();
      add.hidden ? $('input', box).focus() : add.focus();
      changed();
    });
    sync();
  });


  // Chatbot look: the small preview follows the fields as you type.
  $$('[data-chat-look]').forEach((box) => {
    const form = box.closest('form');
    const field = (name) => $('[data-look="' + name + '"]', form);
    const preview = $('[data-look-preview]', box);
    const light = (hex) => {
      const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255).map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
      return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const ratio = (a, b) => (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    const sync = () => {
      for (const name of ['title', 'subtitle', 'launcher', 'greeting']) $('[data-look-' + name + ']', preview).textContent = field(name).value.trim() || field(name).placeholder;
      const own = field('own').checked;
      field('accent').hidden = !own;
      const hex = own ? field('accent').value : field('theme').selectedOptions[0].dataset.hex;
      preview.style.setProperty('--chat', hex);
      preview.style.setProperty('--chat-on', ratio(light(hex), 1) >= ratio(light(hex), light('#172b36')) ? '#ffffff' : '#172b36');
      preview.classList.toggle('is-left', field('position').value === 'left');
    };
    form.addEventListener('input', sync);
    form.addEventListener('change', sync);
    sync();
  });

  // A refused save: put back what was typed, into the form it came from (partials/old-input).
  const oldInput = $('script[data-old-input]');
  if (oldInput) {
    const old = JSON.parse(oldInput.textContent);
    const form = $$('form').find((f) => f.elements._form && f.elements._form.value === String(old._form));
    const flat = new Map();
    const walk = (value, name) => {
      if (value !== null && typeof value === 'object') Object.entries(value).forEach(([k, v]) => walk(v, name ? name + '[' + k + ']' : k));
      else flat.set(name, value === null ? '' : String(value));
    };
    walk(old, '');
    if (form) {
      // Hours of a day: as many rows as there were, whatever number each row had.
      $$('[data-ranges]', form).forEach((box) => {
        const base = $('input', box).name.replace(/\[\d+\]\[\w+\]$/, '');
        const typed = new Map();
        for (const [name, value] of flat) {
          const part = name.startsWith(base + '[') && /^\[(\d+)\]\[(\w+)\]$/.exec(name.slice(base.length));
          if (part) typed.set(part[1], { ...typed.get(part[1]), [part[2]]: value });
        }
        for (let i = $$('[data-range]', box).length; i < typed.size; i++) $('[data-range-add]', box).click();
        [...typed.values()].forEach((row, i) => $$('input', $$('[data-range]', box)[i]).forEach((input) => {
          flat.set(input.name, row[/\[(\w+)\]$/.exec(input.name)[1]] || '');
        }));
      });
      for (const el of form.elements) {
        if (!el.name || ['_token', '_method', '_form', 'consent', 'confirm'].includes(el.name) || el.type === 'file' || el.type === 'hidden') continue;
        if (el.type === 'checkbox' || el.type === 'radio') el.checked = flat.get(el.name) === el.value;
        else if (flat.has(el.name)) el.value = flat.get(el.name);
      }
      form.dispatchEvent(new Event('input', { bubbles: true }));
      $$('select', form).forEach((el) => el.dispatchEvent(new Event('change', { bubbles: true })));
      ($('[data-form-errors]', form.closest('section') || form) || form).scrollIntoView({ block: 'center' });
    }
  }

  // Meeting type form: show the host and seat fields that fit the chosen kind.
  $$('form[data-cal-type-form]').forEach((form) => {
    const sync = () => {
      const kind = ($('input[name="kind"]:checked', form) || {}).value || 'one_on_one';
      $$('[data-cal-show]', form).forEach((el) => {
        el.hidden = !el.dataset.calShow.split(' ').includes(kind);
        // An answer that does not belong to this kind is not sent along.
        if (el.hasAttribute('data-cal-only')) $$('input, select', el).forEach((i) => { i.disabled = el.hidden; });
      });
    };
    $$('input[name="kind"]', form).forEach((r) => r.addEventListener('change', sync));
    sync();
    // Built-in video and Google Meet need no link or address.
    const where = $('[data-cal-location]', form);
    const details = $('[data-cal-locdet]', form);
    if (where && details) {
      const syncWhere = () => { details.hidden = ['built_in_video', 'google_meet'].includes(where.value); };
      where.addEventListener('change', syncWhere);
      syncWhere();
    }
  });

  // Copy a value (e.g. the private calendar link) to the clipboard.
  $$('[data-copy]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const field = $(btn.dataset.copy);
      if (!field) return;
      const label = btn.textContent;
      try { await navigator.clipboard.writeText(field.value); } catch { field.select(); document.execCommand('copy'); }
      btn.textContent = 'Copied';
      setTimeout(() => { btn.textContent = label; }, 1600);
    });
  });

  // Payment settings: show only the chosen provider's key fields.
  const payForm = $('[data-pay-form]');
  if (payForm) {
    const showFields = () => {
      const chosen = ($('[data-pay-provider]:checked', payForm) || {}).value;
      $$('[data-pay-fields]', payForm).forEach((box) => {
        const on = box.dataset.payFields === chosen;
        box.hidden = !on;
        $$('input', box).forEach((i) => { i.disabled = !on; i.required = on; });
      });
    };
    $$('[data-pay-provider]', payForm).forEach((r) => r.addEventListener('change', showFields));
    showFields();
  }

  /* ---------- Push notifications in this browser: settings, chat inbox, and the card on Home ---------- */
  document.querySelectorAll('[data-push]').forEach((pushBox) => {
    const ask = 'pushAsk' in pushBox.dataset, test = pushBox.querySelector('[data-push-test]'), later = pushBox.querySelector('[data-push-later]');
    const keep = { get: (k) => { try { return localStorage.getItem(k); } catch (_) { return null; } }, set: (k, v) => { try { localStorage.setItem(k, v); } catch (_) { /* private window */ } } };
    const putAway = 'push.later.' + pushBox.dataset.user;
    const stateText = pushBox.querySelector('[data-push-state]'), on = pushBox.querySelector('[data-push-on]'), off = pushBox.querySelector('[data-push-off]');
    const token = pushBox.dataset.csrf || '';
    const send = (method, body) => fetch(pushBox.dataset.subscribe, { method, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(body) });
    const keyBytes = (b64) => { const s = atob(b64.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - b64.length % 4) % 4)); return Uint8Array.from(s, (c) => c.charCodeAt(0)); };
    const show = (text, sub) => { stateText.textContent = text; on.hidden = sub !== false; off.hidden = sub !== true; if (test) test.hidden = sub !== true; };
    async function current() {
      const reg = await navigator.serviceWorker.getRegistration(pushBox.dataset.sw);
      return reg ? reg.pushManager.getSubscription() : null;
    }
    (async () => {
      if (!pushBox.dataset.key) { show('Notifications cannot be sent at the moment. Emails still work.', null); return; }
      if (!window.isSecureContext || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        const phone = /iPhone|iPad/.test(navigator.userAgent) && !navigator.standalone;
        show(phone ? 'On an iPhone or iPad: tap Share, then “Add to Home Screen”. Open it from there and turn notifications on.' : 'This browser cannot show notifications from this address. Open the site over HTTPS to use them.', null);
        if (ask && phone) pushBox.hidden = Number(keep.get(putAway) || 0) > Date.now();
        return;
      }
      if (Notification.permission === 'denied') { show('Notifications are blocked for this site in your browser settings.', null); return; }
      const sub = await current().catch(() => null);
      // Somebody else may have signed in on this browser since: it belongs to whoever uses it now.
      const mine = 'push.user', me = pushBox.dataset.user;
      if (sub && me && keep.get(mine) !== me) { const r = await send('POST', sub.toJSON()).catch(() => null); if (r && r.ok) keep.set(mine, me); }
      if (ask) { show('', !!sub); pushBox.hidden = !!sub || Number(keep.get(putAway) || 0) > Date.now(); return; }
      show(sub ? 'Notifications are on in this browser.' : 'Notifications are off in this browser.', !!sub);
    })();
    if (later) later.addEventListener('click', () => { keep.set(putAway, String(Date.now() + 14 * 864e5)); pushBox.hidden = true; });
    if (test) test.addEventListener('click', async () => {
      test.disabled = true;
      const r = await fetch(pushBox.dataset.test, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } }).catch(() => null);
      stateText.textContent = r && r.ok ? 'Sent. It shows up within a minute. If not, look at the notification settings of your phone or computer.' : 'The test could not be sent. Try again in a minute.';
      test.disabled = false;
    });
    on.addEventListener('click', async () => {
      on.disabled = true;
      try {
        if (await Notification.requestPermission() !== 'granted') { show('Notifications were not allowed.', null); return; }
        const reg = await navigator.serviceWorker.register(pushBox.dataset.sw);
        await navigator.serviceWorker.ready;
        const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(pushBox.dataset.key) });
        const response = await send('POST', sub.toJSON());
        if (!response.ok) { await sub.unsubscribe(); throw new Error('rejected'); }
        if (pushBox.dataset.user) keep.set("push.user", pushBox.dataset.user);
        show('Notifications are on in this browser.', true);
        if (later) later.hidden = true;
      } catch (_) { show('Notifications could not be turned on. Try again, or use another browser.', false); }
      finally { on.disabled = false; }
    });
    off.addEventListener('click', async () => {
      off.disabled = true;
      try {
        const sub = await current();
        if (sub) { await send('DELETE', { endpoint: sub.endpoint }); await sub.unsubscribe(); }
        show('Notifications are off in this browser.', false);
      } catch (_) { show('Notifications could not be turned off. Try again.', true); }
      finally { off.disabled = false; }
    });
  });

  /* ---------- Chat inbox ---------- */
  // New messages appear within a few seconds without a reload, and a half-written reply stays.
  const inbox = $('[data-inbox]');
  if (inbox) {
    const box = $('[data-inbox-messages]', inbox);
    const list = $('[data-inbox-list]', inbox);
    const state = $('[data-inbox-state]', inbox);
    const typing = $('[data-inbox-typing]', inbox);
    const reply = $('[data-inbox-reply]', inbox);
    const presence = $('[data-inbox-presence]', inbox);
    let last = Number(inbox.dataset.last || 0);
    // Others see "writing a reply" for a few seconds after each keystroke.
    let keyAt = 0;
    if (reply) reply.elements.text.addEventListener('input', () => { keyAt = Date.now(); });
    let busy = false;
    let tick = 0;
    if (box) box.scrollTop = box.scrollHeight;
    const get = (url) => fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' });
    async function poll() {
      if (busy || document.hidden) return;
      busy = true;
      try {
        if (inbox.dataset.pollUrl && box) {
          const url = new URL(inbox.dataset.pollUrl, location.href); url.searchParams.set('after', String(last));
          if (Date.now() - keyAt < 6000 && reply && reply.elements.text.value.trim()) url.searchParams.set('typing', '1');
          const response = await get(url);
          if (response.ok) {
            const data = await response.json();
            if (data.html) {
              const near = box.scrollHeight - box.scrollTop - box.clientHeight < 120;
              box.insertAdjacentHTML('beforeend', data.html);
              if (near) box.scrollTop = box.scrollHeight;
            }
            last = data.last;
            if (typing) typing.hidden = !data.typing;
            if (presence) { presence.hidden = !data.presence; presence.textContent = data.presence || ''; }
            // Someone else assigned, replied or closed: show it, unless this person is using those controls.
            if (state && !state.contains(document.activeElement) && state.innerHTML.trim() !== data.state.trim()) state.innerHTML = data.state;
          }
        }
        if (list && tick++ % 3 === 0) {
          const response = await fetch(inbox.dataset.listUrl, { cache: 'no-store', credentials: 'same-origin' });
          if (response.ok) list.innerHTML = await response.text();
        }
      } catch (_) { /* try again on the next tick */ } finally { busy = false; }
    }
    window.setInterval(poll, 3000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
    inbox.addEventListener('change', (e) => { if (e.target.matches('[data-inbox-autosubmit]')) e.target.form.requestSubmit(); });
    if (reply) {
      const text = reply.elements.text;
      const error = $('[data-inbox-error]', reply);
      text.addEventListener('keydown', (e) => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); reply.requestSubmit(); } });
      reply.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!text.value.trim()) return;
        const button = $('button', reply);
        button.disabled = true;
        try {
          const response = await fetch(reply.action, { method: 'POST', body: new FormData(reply), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
          if (!response.ok) throw new Error(response.status === 419 ? 'This page expired. Copy your reply and reload.' : 'The reply was not sent. Try again.');
          text.value = '';
          if (error) error.textContent = '';
          await poll();
        } catch (err) {
          if (error) error.textContent = err.message;
        } finally { button.disabled = false; text.focus(); }
      });
    }
  }
})();
