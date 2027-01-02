/*
 * Plans and paying on one page (billing/checkout.blade.php). Choosing costs no request: prices, add-ons and what the
 * wallet has came with the page, and this counts the way WalletBilling::quote() does. The server counts again and takes
 * only the amount that stood here.
 */
const form = document.querySelector('[data-checkout]');
const $ = (sel, ctx) => (ctx || document).querySelector(sel);
const $$ = (sel, ctx) => Array.from((ctx || document).querySelectorAll(sel));
const money = (minor) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', minimumFractionDigits: minor % 100 === 0 ? 0 : 2, maximumFractionDigits: 2 }).format(minor / 100);

if (form) {
  const state = JSON.parse($('[data-state]', form).textContent);
  const addons = $$('[data-addon]', form).map((row) => ({
    row, id: row.dataset.addon, name: $('strong', row).textContent, input: $('input', row), have: Number(row.dataset.have), most: Number(row.dataset.most), repeats: row.dataset.repeats === '1',
    price: { monthly: row.dataset.monthly, annual: row.dataset.annual, once: row.dataset.once },
  }));
  const lines = $('[data-lines]', form);
  const buttons = $$('[data-pay]', form);
  const error = $('[data-error]', form);
  const say = $('[data-say]', form);
  const notes = $('[data-notes]', form);
  let order = null;
  let busy = false;

  const picked = (name) => $(`input[name="${name}"][type="hidden"]`, form)?.value || $(`input[name="${name}"]:checked`, form)?.value;
  const many = (a) => (a.input.type === 'checkbox' ? Number(a.input.checked) : Math.max(0, Math.trunc(Number(a.input.value)) || 0));
  const set = (a, n) => { if (a.input.type === 'checkbox') a.input.checked = n > 0; else a.input.value = String(n); };
  const line = (name, amount, kind) => {
    const li = document.createElement('li');
    const what = document.createElement('span');
    const sum = document.createElement('b');
    what.textContent = name;
    sum.textContent = amount;
    if (kind) li.className = kind;
    li.append(what, sum);
    return li;
  };

  /* ---------- What it costs ---------- */
  function count() {
    const plan = picked('plan');
    const interval = picked('interval');
    const now = state.current;
    const change = !now || now.plan !== plan || now.interval !== interval;
    const out = { plan, interval, change, addons: {}, lines: [], total: 0, renews: 0 };
    const price = change ? state.plans[plan]?.prices[interval] : now.price;
    if (!plan || price === undefined) return { ...out, due: 0, missing: true };
    if (change) out.lines.push([`${state.plans[plan].name} plan, ${interval === 'annual' ? '1 year' : '1 month'}`, price]);
    out.renews = price;
    addons.forEach((a) => {
      const n = many(a);
      const each = a.repeats ? a.price[interval] : a.price.once;
      if (each === '') return;
      if (a.repeats) out.renews += Number(each) * n;
      const add = a.repeats && !change ? n - a.have : n;
      if (n > 0) out.addons[a.id] = n;
      if (add <= 0) return;
      const full = Number(each) * add;
      out.lines.push([(add > 1 ? `${add} × ` : '') + a.name, a.repeats && !change ? Math.floor((full * now.left) / now.whole) : full]);
    });
    out.total = out.lines.reduce((sum, l) => sum + l[1], 0);
    out.credit = change ? state.credit : 0;
    out.due = out.total - out.credit;
    out.short = Math.max(0, out.due - state.wallet);
    // Less than ₹1 cannot be paid online; what is over stays in the wallet.
    if (out.short > 0) out.short = Math.max(100, out.short);
    return out;
  }

  function show() {
    const interval = picked('interval');
    form.dataset.interval = interval || 'monthly';
    const same = state.current && state.current.plan === picked('plan') && state.current.interval === interval;
    addons.forEach((a) => {
      const least = same && a.repeats ? a.have : 0;
      if (a.input.type === 'checkbox') {
        if (least > 0) a.input.checked = true;
        a.input.disabled = least > 0;
      } else {
        a.input.min = String(least);
        const n = Math.min(a.most, Math.max(least, many(a)));
        if (document.activeElement !== a.input || n !== many(a)) set(a, n);
        $('[data-less]', a.row).disabled = n <= least;
        $('[data-more]', a.row).disabled = n >= a.most;
      }
      a.row.classList.toggle('is-on', many(a) > 0);
    });
    order = count();
    const nothing = order.missing || order.lines.length === 0;
    const now = state.current;
    lines.replaceChildren(...(nothing ? [line(order.missing ? 'Choose a plan' : 'Nothing new yet', '')] : order.lines.map(([name, amount]) => line(name, money(amount)))));
    if (!nothing && !order.change) lines.append(line(`Add-ons are counted for the time left until ${now.ends}`, '', 'is-note'));
    if (order.credit > 0) lines.append(line('Unused time of your plan', `−${money(order.credit)}`, 'is-less'));
    const fromWallet = order.due > 0 ? Math.min(order.due, state.wallet) : 0;
    if (order.short > 0 && fromWallet > 0) lines.append(line('From your wallet', `−${money(fromWallet)}`, 'is-less'));

    const pay = nothing ? 0 : order.short > 0 ? order.short : Math.max(0, order.due);
    $$('[data-total]', form).forEach((el) => { el.textContent = money(pay); });
    const blocked = !nothing && order.short > 0 && !state.card;
    $('[data-no-card]', form).hidden = !blocked;
    const label = nothing ? (now && !order.missing ? 'You have this plan' : 'Choose a plan') : pay === 0 ? 'Change my plan' : `Pay ${money(pay)}`;
    buttons.forEach((b) => { $('span', b).textContent = label; b.disabled = nothing || blocked || state.closing || busy; });

    const list = [];
    if (!nothing) {
      if (order.short > 0) { if (state.card) list.push('UPI, card or netbanking.'); }
      else if (pay > 0) list.push(`Paid from your wallet, which has ${money(state.wallet)}.`);
      if (order.due < 0) list.push(`${money(-order.due)} goes back to your wallet.`);
      if (!order.change && !now.renews) list.push(`Your plan and its add-ons end on ${now.ends}.`);
      else if (order.renews > 0) list.push(`Renews on ${order.change ? state.ends[order.interval] : now.ends} for ${money(order.renews)} from your wallet. You can stop it at any time.`);
      const perMonth = (price, every) => price / (every === 'annual' ? 12 : 1);
      if (order.change && now && now.plan !== order.plan && perMonth(order.lines[0][1], order.interval) < perMonth(now.price, now.interval)) list.push('Nothing you made is deleted in a smaller plan. You only can’t add more than it has.');
    }
    notes.replaceChildren(...list.map((text) => { const li = document.createElement('li'); li.textContent = text; return li; }));
    if (order.short > 0 && state.card && picked('provider') === 'razorpay') razorpay().catch(() => {});
  }

  /* ---------- Choosing ---------- */
  form.addEventListener('input', () => { fail(''); show(); });
  form.addEventListener('change', () => {
    addons.forEach((a) => { if (a.input.type !== 'checkbox') set(a, many(a)); });
    show();
    const here = new URL(window.location.href);
    here.searchParams.set('plan', picked('plan') || '');
    here.searchParams.set('interval', picked('interval') || 'monthly');
    window.history.replaceState(null, '', here);
  });
  form.addEventListener('click', (e) => {
    const step = e.target.closest('[data-less], [data-more]');
    if (!step) return;
    const a = addons.find((x) => x.row.contains(step));
    set(a, many(a) + (step.hasAttribute('data-more') ? 1 : -1));
    fail('');
    show();
  });
  $('[data-site]')?.addEventListener('change', (e) => { window.location.href = e.target.value; });

  /* ---------- Paying ---------- */
  let script = null;
  function razorpay() {
    if (window.Razorpay) return Promise.resolve();
    script ??= new Promise((resolve, reject) => {
      const s = document.createElement('script');
      s.src = 'https://checkout.razorpay.com/v1/checkout.js';
      s.async = true;
      s.onload = () => (window.Razorpay ? resolve() : reject(new Error('missing')));
      s.onerror = () => { script = null; s.remove(); reject(new Error('blocked')); };
      document.head.append(s);
    });
    return script;
  }

  async function send(url, body) {
    const response = await fetch(url, {
      method: body ? 'POST' : 'GET', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').content },
      body: body ? JSON.stringify(body) : undefined, cache: 'no-store', signal: AbortSignal.timeout(30000),
    });
    const data = await response.json().catch(() => ({}));
    if (response.ok) return data;
    if (response.status === 419 || response.status === 401) throw new Error('You were signed out. Load this page again, then pay.');
    if (response.status === 429) throw new Error('That was a lot of tries. Wait a minute, then try again.');
    const problem = new Error(response.status === 422 && data.message ? data.message : 'Something went wrong on our side. Nothing was charged. Try again.');
    problem.state = data.state;
    throw problem;
  }

  const fail = (text) => { error.textContent = text; error.hidden = text === ''; };
  const work = (on, text = '') => {
    busy = on;
    say.textContent = text;
    form.toggleAttribute('data-busy', on);
    buttons.forEach((b) => { b.classList.toggle('is-pending', on); b.toggleAttribute('aria-busy', on); });
    $$('fieldset', form).forEach((f) => { f.disabled = on; });
    show();
  };
  const trouble = (e, fallback) => {
    work(false);
    if (e.state) { Object.assign(state, { ...e.state, plans: { ...state.plans, ...e.state.plans } }); show(); }
    fail(e.name === 'TimeoutError' || e instanceof TypeError ? fallback : e.message);
    error.scrollIntoView({ block: 'center', behavior: 'smooth' });
  };

  form.addEventListener('submit', async (e) => {
    // The free trial is an ordinary form: nothing is paid.
    if (e.submitter?.hasAttribute('data-trial')) return;
    e.preventDefault();
    if (busy || !order || order.lines.length === 0) return;
    fail('');
    work(true, 'One moment…');
    try {
      const answer = await send(form.action, { plan: order.plan, interval: order.interval, addons: order.addons, due: order.due, provider: picked('provider') || null, reference: form.dataset.reference });
      if (answer.done || answer.go) { window.location.assign(answer.done || answer.go); return; }
      await razorpay();
      say.textContent = 'Pay in the window that opened.';
      open(answer);
    } catch (problem) {
      trouble(problem.message === 'blocked' || problem.message === 'missing' ? new Error('The payment window could not open. Check your connection or ad blocker, then try again.') : problem, 'We could not reach the server. Check your connection, then try again.');
    }
  });

  function open(answer) {
    let paid = false;
    new window.Razorpay({
      ...answer.pay, description: $('h1').textContent.trim(), theme: { color: '#0e1822' },
      handler: async (response) => {
        paid = true;
        say.textContent = 'Payment received. Starting your plan…';
        try { await finish(await send(answer.paid, response), answer.status); } catch (problem) { await finish({ wait: true }, answer.status, problem); }
      },
      modal: { ondismiss: () => { if (!paid) { work(false); fail('The payment window was closed. Nothing was charged.'); } } },
    }).open();
  }

  /** The payment may take a few seconds to reach us: ask until it is there. */
  async function finish(answer, url, problem) {
    for (let tries = 0; tries < 40; tries++) {
      if (answer.done) { window.location.assign(answer.done); return; }
      if (answer.failed) { trouble(new Error(answer.failed)); return; }
      await new Promise((next) => { window.setTimeout(next, 2000); });
      answer = await send(url).catch(() => ({ wait: true }));
    }
    say.textContent = '';
    fail((problem ? `${problem.message} ` : '') + 'Your payment has not reached us yet. We start your plan as soon as it does, also when you close this page. You can see it under Billing.');
  }

  // Back from the next page: the browser may show the old one, whose order is paid already.
  window.addEventListener('pageshow', (e) => { if (e.persisted) window.location.reload(); });
  show();
}
