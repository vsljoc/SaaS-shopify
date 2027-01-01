/*
 * Checkout and pay page (design/notes/PAYMENTS.md §2, §3). Loaded only on those two pages.
 *
 * Checkout: when the state, PIN code or payment method changes, ask the store for a fresh quote
 * (GET data-quote-url?state=&pincode=&method=) and update the summary rows, the total, the place-order
 * button and the cash-on-delivery option; changes are announced politely. Without this script the
 * summary shows the quote for the saved address and the server works it out again on submit.
 * "Deliver to" (saved addresses) fills the delivery fields from the chosen address.
 *
 * Pay page: load Razorpay Checkout.js (only here), open it with the order's options, and post the
 * signed result to the store through a hidden form. The visible "Pay" button opens it again.
 *
 * Plain script with no imports, so design/pages/*.html can load it from disk and Vite can bundle it.
 */
(function () {
  'use strict';
  const $ = (sel, ctx) => (ctx || document).querySelector(sel);
  const $$ = (sel, ctx) => Array.from((ctx || document).querySelectorAll(sel));
  const setText = (el, text) => { if (el && el.textContent !== text) el.textContent = text; };

  function announcer(el) {
    return (text) => {
      if (!el) return;
      el.textContent = '';
      window.setTimeout(() => { el.textContent = text; }, 60);
    };
  }

  /* ---------- Checkout summary ---------- */
  const form = $('form[data-quote-url]');
  if (form) {
    const url = form.dataset.quoteUrl;
    const summary = $('[data-quote-summary]');
    const state = $('[name="shipping_state"]', form);
    const pin = $('[name="shipping_postal_code"]', form);
    const place = $('[data-place]', form);
    const problem = $('[data-quote-problem]');
    const problemText = problem ? ($('[data-quote-problem-text]', problem) || problem) : null;
    const etaBox = $('[data-quote-eta]');
    const say = announcer($('[data-quote-live]'));
    const field = (name) => (summary ? $('[data-quote="' + name + '"]', summary) : null);
    const methodInputs = () => $$('input[name="payment_method"]', form);
    const method = () => { const c = methodInputs().find((i) => i.checked); return c ? c.value : ''; };
    const coupon = $('[name="coupon"]', form);
    const couponNote = $('[data-coupon-note]', form);
    const code = () => (coupon ? coupon.value.replace(/\s+/g, '').toUpperCase() : '');
    let quote = null;
    let controller = null;
    let timer = 0;
    let lastKey = '';

    try { quote = JSON.parse(summary && summary.dataset.quoteInitial ? summary.dataset.quoteInitial : 'null'); } catch (err) { quote = null; }

    // Ask only once there is a whole PIN code; until then the summary keeps what it shows.
    const pinReady = () => !pin || /^\d{6}$/.test(pin.value.replace(/\s+/g, ''));

    function shippingText(q) {
      if (!q.deliverable) return '—';
      return Number(q.shipping) === 0 ? 'Free' : (q.shipping_text || '');
    }

    function render(q, announce) {
      if (!q || !summary) return;
      quote = q;
      const chosen = method();
      setText(field('subtotal'), q.subtotal_text || '');
      const ship = field('shipping');
      if (ship) {
        setText(ship, shippingText(q));
        ship.classList.toggle('sfc-free', !!q.deliverable && Number(q.shipping) === 0);
        ship.classList.toggle('sfc-na', !q.deliverable);
      }
      setText(field('shipping_label'), q.shipping_label || 'Shipping');
      const codRow = $('[data-quote-row="cod"]', summary);
      const showCod = chosen === 'cod' && Number(q.cod_fee) > 0;
      if (codRow) codRow.hidden = !showCod;
      setText(field('cod_fee'), q.cod_fee_text || '');
      setText(field('total'), q.total_text || '');
      [['discount', q.discount], ['tax', q.tax]].forEach(([name, amount]) => {
        const row = $('[data-quote-row="' + name + '"]', summary);
        if (row) row.hidden = !(Number(amount) > 0);
        setText(field(name), q[name + '_text'] || '');
      });
      if (couponNote && announce) {
        setText(couponNote, q.coupon_problem || (q.coupon ? q.coupon_text + ' is taken off.' : ''));
        couponNote.className = q.coupon_problem ? 'sf-error' : 'sf-hint';
        if (q.coupon_problem) coupon.setAttribute('aria-invalid', 'true'); else coupon.removeAttribute('aria-invalid');
      }

      if (etaBox) {
        const showEta = !!q.deliverable && !!q.eta;
        etaBox.hidden = !showEta;
        setText($('[data-quote="eta"]', etaBox), q.eta || '');
      }
      if (problem) {
        problem.hidden = !q.problem;
        setText(problemText, q.problem || '');
      }

      // Methods follow the address: cash on delivery is offered, or shown off with the reason.
      const offers = Array.isArray(q.methods) ? q.methods
        : (q.cod ? [{ key: 'cod', available: !!q.cod.available, note: q.cod.available ? null : (q.cod.reason || null) }] : []);
      offers.forEach((offer) => {
        const input = methodInputs().find((i) => i.value === offer.key);
        if (!input) return;
        const available = offer.available !== false;
        input.disabled = !available;
        const note = $('[data-method-note]', input.closest('label') || form);
        if (note && typeof offer.note === 'string') {
          setText(note, offer.note);
          note.hidden = offer.note === '';
        }
        if (note) note.classList.toggle('sfc-pay-why', !available);
      });
      const checked = methodInputs().find((i) => i.checked);
      if (checked && checked.disabled) {
        const next = methodInputs().find((i) => !i.disabled);
        checked.checked = false;
        if (next) { next.checked = true; schedule(0); }
      }

      if (place) {
        const blocked = !q.deliverable;
        place.disabled = blocked;
        const label = blocked ? (place.dataset.labelBlocked || 'We can’t deliver to this address')
          : (method() === 'cod' ? (place.dataset.labelCod || 'Place order') : (place.dataset.labelOnline || 'Continue to payment')) + (q.total_text ? ' · ' + q.total_text : '');
        setText(place, label);
      }
      const note = $('[data-place-note]', form);
      if (note) setText(note, method() === 'cod' ? (note.dataset.noteCod || note.textContent) : (note.dataset.noteOnline || note.textContent));

      if (announce) {
        if (!q.deliverable) say(q.problem || 'This address is outside the delivery area.');
        else say((q.shipping_label || 'Shipping') + ' ' + shippingText(q) + (showCod ? ', cash on delivery fee ' + q.cod_fee_text : '') + '. Total ' + (q.total_text || '') + '.');
      }
    }

    function request() {
      if (!url || !pinReady()) return;
      const params = new URLSearchParams({
        state: state ? state.value : '',
        pincode: pin ? pin.value.replace(/\s+/g, '') : '',
        method: method(),
        coupon: code(),
      });
      const key = params.toString();
      if (key === lastKey) { render(quote, false); return; }
      if (controller) controller.abort();
      controller = 'AbortController' in window ? new AbortController() : null;
      if (summary) summary.classList.add('is-updating');
      fetch(url + (url.indexOf('?') === -1 ? '?' : '&') + key, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        signal: controller ? controller.signal : undefined,
      }).then((res) => {
        if (!res.ok) throw new Error('Quote failed: ' + res.status);
        return res.json();
      }).then((json) => {
        lastKey = key;
        render(json && json.data ? json.data : json, true);
      }).catch((err) => {
        if (err && err.name === 'AbortError') return;
        say('We couldn’t update the delivery charge just now. It is worked out again when you place your order.');
      }).finally(() => {
        if (summary) summary.classList.remove('is-updating');
      });
    }

    function schedule(delay) {
      window.clearTimeout(timer);
      timer = window.setTimeout(request, delay);
    }

    const applyCoupon = $('[data-coupon-apply]', form);
    if (coupon && applyCoupon) {
      applyCoupon.hidden = false;
      // Without a whole PIN code yet, the code is checked when the order is placed.
      const ask = () => { if (pinReady()) schedule(0); else setText(couponNote, 'Enter your PIN code first, then we check the code.'); };
      applyCoupon.addEventListener('click', ask);
      coupon.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); ask(); } });
      coupon.addEventListener('change', ask);
    }
    if (state) state.addEventListener('change', () => schedule(0));
    if (pin) {
      pin.addEventListener('input', () => { if (/^\d{6}$/.test(pin.value.replace(/\s+/g, ''))) schedule(350); });
      pin.addEventListener('change', () => schedule(0));
    }
    // Without a quote yet (no address), only the button wording follows the method.
    function relabel() {
      const cod = method() === 'cod';
      if (place && !place.disabled) {
        const parts = place.textContent.split(' · ');
        const total = parts.length > 1 ? ' · ' + parts.slice(1).join(' · ') : '';
        setText(place, (cod ? (place.dataset.labelCod || 'Place order') : (place.dataset.labelOnline || 'Continue to payment')) + total);
      }
      const note = $('[data-place-note]', form);
      if (note) setText(note, cod ? (note.dataset.noteCod || note.textContent) : (note.dataset.noteOnline || note.textContent));
    }

    methodInputs().forEach((input) => input.addEventListener('change', () => {
      // The fee row and the button label change at once; the totals follow from the store.
      if (quote) render(quote, false); else relabel();
      schedule(0);
    }));

    if (quote) {
      // The server's quote was worked out for data-quote-method; ask again when another method is chosen.
      const quotedFor = summary ? (summary.dataset.quoteMethod || '') : '';
      if (quotedFor === method()) {
        lastKey = new URLSearchParams({ state: state ? state.value : '', pincode: pin ? pin.value.replace(/\s+/g, '') : '', method: method(), coupon: code() }).toString();
      }
      render(quote, false);
      if (quotedFor !== method()) schedule(0);
    }
  }

  /* ---------- Checkout: "Deliver to" saved addresses (design/notes/ACCOUNT.md §3) ---------- */
  // Choosing a saved address fills the delivery fields and asks for a fresh quote (the summary
  // above listens for change on the state and PIN code); "A new address" empties them, keeping the
  // shopper's own name and phone. Editing the fields picks the matching saved address, or "A new
  // address" when none matches, and "Save this address" shows only for a new one. Without this
  // script the choice is hidden (CSS) and the default address stays filled in.
  const picker = $('[data-saved-addresses]');
  if (picker) {
    const scope = picker.form || picker.closest('form') || document;
    const fields = {
      name: $('[name="shipping_name"]', scope),
      phone: $('[name="shipping_phone"]', scope),
      address: $('[name="shipping_address"]', scope),
      city: $('[name="shipping_city"]', scope),
      state: $('[name="shipping_state"]', scope),
      postal_code: $('[name="shipping_postal_code"]', scope),
    };
    const keys = Object.keys(fields).filter((k) => fields[k]);
    const radios = $$('input[name="saved_address"]', picker);
    const fresh = radios.find((r) => r.value === 'new');
    const saveBox = $('[data-save-address]', scope);
    const say = announcer($('[data-saved-live]', picker));
    const parse = (text) => { try { return JSON.parse(text || 'null'); } catch (err) { return null; } };
    const own = parse(picker.dataset.own) || {};
    const norm = (v) => String(v == null ? '' : v).replace(/\s+/g, ' ').trim().toLowerCase();
    const same = (data) => !!data && keys.every((k) => norm(fields[k].value) === norm(data[k]));

    const setValue = (el, value) => {
      const v = value == null ? '' : String(value);
      // A saved state spelled differently from the list stays choosable.
      if (el.tagName === 'SELECT' && v !== '' && !Array.from(el.options).some((o) => o.value === v)) el.add(new Option(v, v));
      if (el.value !== v) el.value = v;
    };
    const showSave = () => {
      if (saveBox) saveBox.hidden = !!fresh && !fresh.checked;
    };
    const fill = (data) => {
      keys.forEach((k) => {
        setValue(fields[k], data[k]);
        fields[k].removeAttribute('aria-invalid');
      });
      ['state', 'postal_code'].forEach((k) => { if (fields[k]) fields[k].dispatchEvent(new Event('change', { bubbles: true })); });
    };
    // The saved address the fields now hold, else "A new address".
    const sync = () => {
      const match = radios.find((r) => r !== fresh && same(parse(r.dataset.fill)));
      const pick = match || fresh;
      if (pick && !pick.checked) {
        pick.checked = true;
        // A match among the addresses behind "Show more" opens it, so the choice stays visible.
        const more = pick.closest('details');
        if (more && !more.open) more.open = true;
      }
      showSave();
    };

    radios.forEach((radio) => radio.addEventListener('change', () => {
      if (!radio.checked) return;
      if (radio === fresh) {
        fill({ name: own.name || '', phone: own.phone || '', address: '', city: '', state: '', postal_code: '' });
        say('Delivery fields emptied for a new address.');
      } else {
        const data = parse(radio.dataset.fill);
        if (!data) return;
        fill(data);
        say('Delivering to ' + (radio.dataset.label || 'the saved address') + '. The fields are filled in.');
      }
      showSave();
    }));
    keys.forEach((k) => fields[k].addEventListener(fields[k].tagName === 'SELECT' ? 'change' : 'input', sync));
    sync();
  }

  /* ---------- Pay page: Razorpay Checkout.js ---------- */
  const box = $('[data-razorpay]');
  if (box) {
    let options = null;
    try { options = JSON.parse(box.dataset.razorpay || 'null'); } catch (err) { options = null; }
    const button = $('[data-rzp-open]');
    const result = $('form[data-rzp-form]');
    const say = announcer($('[data-rzp-status]'));
    let loading = null;
    let busy = false;

    const pending = (on) => {
      busy = on;
      if (!button) return;
      button.classList.toggle('is-pending', on);
      if (on) button.setAttribute('aria-busy', 'true'); else button.removeAttribute('aria-busy');
    };

    const load = () => {
      if (window.Razorpay) return Promise.resolve();
      if (!loading) {
        loading = new Promise((resolve, reject) => {
          const s = document.createElement('script');
          s.src = 'https://checkout.razorpay.com/v1/checkout.js';
          s.async = true;
          s.onload = () => (window.Razorpay ? resolve() : reject(new Error('Razorpay missing')));
          s.onerror = () => { loading = null; s.remove(); reject(new Error('Razorpay did not load')); };
          document.head.appendChild(s);
        });
      }
      return loading;
    };

    const open = () => {
      if (!options || !result || busy) return;
      pending(true);
      load().then(() => {
        const accent = getComputedStyle(document.body).getPropertyValue('--accent').trim();
        const checkout = new window.Razorpay({
          key: options.key,
          amount: options.amount,
          currency: options.currency,
          name: options.name,
          description: options.description,
          order_id: options.order_id,
          prefill: options.prefill || {},
          theme: accent ? { color: accent } : undefined,
          handler: (response) => {
            ['razorpay_payment_id', 'razorpay_order_id', 'razorpay_signature'].forEach((name) => {
              const input = result.querySelector('input[name="' + name + '"]');
              if (input) input.value = response[name] || '';
            });
            pending(true);
            say('Payment received. Confirming your order…');
            result.submit();
          },
          modal: {
            ondismiss: () => {
              pending(false);
              say('The payment window is closed and nothing was charged. Your order is saved: press Pay when you are ready, or choose another way to pay.');
              if (button) button.focus();
            },
          },
        });
        checkout.on('payment.failed', (response) => {
          const reason = response && response.error && response.error.description ? response.error.description : 'the payment was declined';
          say('That payment didn’t go through: ' + reason + '. You can try again in the same window or close it to choose another way.');
        });
        checkout.open();
        pending(false);
        busy = true; // the window is open; ondismiss or the handler releases it
      }).catch(() => {
        pending(false);
        say('Razorpay didn’t load. Check your connection and press Pay again, or choose another way to pay.');
      });
    };

    if (button) { button.hidden = false; button.addEventListener('click', open); }
    if (box.hasAttribute('data-autoopen')) open();
  }
})();
