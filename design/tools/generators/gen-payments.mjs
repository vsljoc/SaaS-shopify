// Generates the payments / shipping / fulfilment designs into design/pages (design/notes/PAYMENTS.md §6).
import fs from 'node:fs';
import path from 'node:path';

const out = process.argv[2];
if (!out) throw new Error('usage: node gen-payments.mjs <design/pages dir>');

const ic = {
  close: '<path d="M6 6l12 12M18 6L6 18"/>',
  menu: '<path d="M4 7h16M4 12h16M4 17h16"/>',
  orders: '<path d="M6 3.5h12v17l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
  products: '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/>',
  categories: '<rect x="3.5" y="4" width="7" height="5" rx="1.2"/><rect x="13.5" y="10" width="7" height="4.5" rx="1.2"/><rect x="13.5" y="16" width="7" height="4.5" rx="1.2"/><path d="M7 9v9.2h6.5M7 12.2h6.5"/>',
  collections: '<rect x="4" y="8.5" width="16" height="11.5" rx="2"/><path d="M6.5 5.5h11M9 2.8h6"/>',
  payments: '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18M7 15h3"/>',
  shipping: '<path d="M3.5 6.5h10v9.5h-10z"/><path d="M13.5 9.5h4l3 3.5v3h-7"/><circle cx="7.5" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/>',
  design: '<path d="M4 20l4-1 11-11-3-3L5 16z"/><path d="M14 6l3 3"/>',
  team: '<circle cx="9" cy="8.5" r="3.5"/><path d="M2.5 20c1-3.5 3.5-5.5 6.5-5.5s5.5 2 6.5 5.5"/><path d="M15.5 5.5a3.5 3.5 0 0 1 0 6.5M18 14.5c1.8.8 3 2.6 3.5 5.5"/>',
  external: '<path d="M14 5h5v5M19 5l-8 8"/><path d="M17 14v5H5V7h5"/>',
  sites: '<rect x="3.5" y="4.5" width="17" height="15" rx="2"/><path d="M3.5 9h17"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
  check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
  alert: '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17v.5"/>',
  info: '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5M12 8v.5"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  trash: '<path d="M4 7h16M10 7V4h4v3M6 7l1 13h10l1-13"/>',
  copy: '<rect x="8.5" y="8.5" width="11" height="11" rx="2"/><path d="M15.5 8.5V6a1.5 1.5 0 0 0-1.5-1.5H6A1.5 1.5 0 0 0 4.5 6v8A1.5 1.5 0 0 0 6 15.5h2.5"/>',
  chev: '<path d="M6 9l6 6 6-6"/>',
  plans: '<path d="M4 5h16v14H4z"/><path d="M4 9h16M9 9v10"/>',
  templates: '<rect x="3.5" y="4" width="17" height="7" rx="1.5"/><rect x="3.5" y="14" width="7.5" height="6" rx="1.5"/><rect x="14" y="14" width="6.5" height="6" rx="1.5"/>',
  search: '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/>',
  bag: '<path d="M5 8h14l-1.2 12H6.2z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
};
const svg = (name, cls = 'icon') => `<svg class="${cls}" viewBox="0 0 24 24" aria-hidden="true" focusable="false">${ic[name]}</svg>`;
const sfsvg = (name) => `<svg viewBox="0 0 24 24" aria-hidden="true">${ic[name]}</svg>`;
const write = (name, html) => { fs.writeFileSync(path.join(out, name + '.html'), html.replace(/\n{3,}/g, '\n\n')); console.log('wrote', name); };

/* ------------------------------------------------------------------ admin shell (Varnam) */
function admin({ title, nav, body, scripts = true }) {
  const item = (key, href, icon, label, extra = '') => `      <a class="nav-item" href="${href}"${nav === key ? ' aria-current="page"' : ''}>${svg(icon)}${label}${extra}</a>`;
  return `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${title} · Varnam Handlooms · Studio</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Libre+Franklin:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,400;8..60,600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../resources/css/platform.css">
<script defer src="../../resources/js/platform.js"></script>
${scripts ? '<script defer src="../../resources/js/admin-ops.js"></script>\n' : ''}</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<div class="app">
  <aside class="app-side" id="app-side" aria-label="Main navigation">
    <div class="app-side__brand">
      <a class="wordmark" href="dashboard.html">Studio<i>.</i></a>
      <button class="menu-toggle" type="button" data-side-toggle aria-label="Close navigation">${svg('close')}</button>
    </div>
    <details class="menu site-switch">
      <summary><span class="site-mark" style="background:#efe3e8;color:#623044" aria-hidden="true">V</span><span class="site-switch__text"><span class="sr-only">Current site: </span><span class="site-name">Varnam Handlooms</span><span class="site-host">varnam.studiosites.in</span></span>${svg('chev', 'icon site-switch__chev')}<span class="sr-only">Switch site</span></summary>
      <div class="menu__list" role="menu">
        <a role="menuitem" href="orders.html"><span class="site-mark" style="background:#d9ece6;color:#075b50" aria-hidden="true">K</span><span class="site-switch__text"><span class="site-name">Kora Ceramics</span><span class="site-host">kora-ceramics.studiosites.in</span></span></a>
        <a role="menuitem" href="site-design--website.html"><span class="site-mark" style="background:#e3eaf2;color:#194c71" aria-hidden="true">N</span><span class="site-switch__text"><span class="site-name">Northline Studio</span><span class="site-host">northline.studiosites.in</span></span></a>
        <hr>
        <a role="menuitem" href="dashboard.html">${svg('sites')}All sites</a>
      </div>
    </details>
    <nav class="nav-group" aria-label="Varnam Handlooms">
${item('orders', 'orders.html', 'orders', 'Orders', '<span class="count" aria-label="2 orders need action">2</span>')}
${item('products', 'catalogue-products.html', 'products', 'Products')}
${item('categories', 'catalogue-categories.html', 'categories', 'Categories')}
${item('collections', 'catalogue-collections.html', 'collections', 'Collections')}
${item('payments', 'admin-payments.html', 'payments', 'Payments')}
${item('shipping', 'admin-shipping.html', 'shipping', 'Shipping')}
${item('design', 'editor.html', 'design', 'Design')}
${item('team', 'team.html', 'team', 'Team')}
      <a class="nav-item" href="store-editorial-home.html" target="_blank" rel="noopener">${svg('external')}View live site<span class="sr-only"> (opens in a new tab)</span></a>
    </nav>
    <div class="app-side__foot">
      <nav aria-label="Account">
        <a class="nav-item" href="dashboard.html">${svg('sites')}All sites</a>
        <a class="nav-item" href="account-settings.html">${svg('user')}Account settings</a>
      </nav>
    </div>
  </aside>

  <header class="app-top">
    <button class="menu-toggle" type="button" data-side-toggle aria-controls="app-side" aria-expanded="false" aria-label="Open navigation">${svg('menu')}</button>
    <span class="app-top__title">Varnam Handlooms</span>
    <div class="app-top__right">
      <span class="badge badge--ok">Live</span>
      <a class="top-link" href="store-editorial-home.html" target="_blank" rel="noopener">${svg('external')}<span class="top-link__text">View site</span><span class="sr-only"> varnam.studiosites.in (opens in a new tab)</span></a>
      <details class="menu">
        <summary class="account-btn" aria-label="Account menu"><span class="avatar">AS</span><span class="who">Aarti Shah</span></summary>
        <div class="menu__list" role="menu">
          <a role="menuitem" href="dashboard.html">Your sites</a>
          <a role="menuitem" href="account-settings.html">Account settings</a>
          <hr>
          <form action="login.html"><button type="submit" role="menuitem">Log out</button></form>
        </div>
      </details>
    </div>
  </header>

  <div class="app-sheet">
    <main class="app-main" id="main">
${body}
    </main>
  </div>
</div>
<dialog class="dialog" id="confirm-dialog" aria-labelledby="confirm-title">
  <form method="dialog">
    <div class="dialog__body">
      <h2 id="confirm-title">Please confirm</h2>
      <p data-confirm-text></p>
    </div>
    <div class="dialog__foot">
      <button class="btn btn--secondary" value="cancel" data-confirm-cancel data-no-pending>Cancel</button>
      <button class="btn" value="ok" data-confirm-ok data-no-pending>Confirm</button>
    </div>
  </form>
</dialog>
</body>
</html>
`;
}

/* ------------------------------------------------------------------ console shell */
function consoleShell({ title, body }) {
  return `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${title} · Platform console · Studio</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Libre+Franklin:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,400;8..60,600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../resources/css/platform.css">
<script defer src="../../resources/js/platform.js"></script>
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<div class="app app--ops">
  <div class="ops-env">Platform console<span class="sep" aria-hidden="true">·</span><b>Local</b></div>
  <!-- Sidebar: platform console. Blade: layouts/admin.blade.php, nav key "shipping" (route platform.shipping, @can('manage-templates')). -->
  <aside class="app-side" id="app-side" aria-label="Console navigation">
    <div class="app-side__brand">
      <a class="wordmark" href="plans.html">Studio<i>.</i></a>
      <button class="menu-toggle" type="button" data-side-toggle aria-label="Close navigation">${svg('close')}</button>
    </div>
    <nav class="nav-group" aria-label="Platform">
      <p class="nav-group__label">Platform</p>
      <a class="nav-item" href="plans.html">${svg('plans')}Plans</a>
      <a class="nav-item" href="platform-templates.html">${svg('templates')}Templates</a>
      <a class="nav-item" href="platform-shipping.html" aria-current="page">${svg('shipping')}Shipping</a>
    </nav>
  </aside>

  <header class="app-top">
    <button class="menu-toggle" type="button" data-side-toggle aria-controls="app-side" aria-expanded="false" aria-label="Open navigation">${svg('menu')}</button>
    <span class="app-top__title">${title}</span>
    <div class="app-top__right">
      <details class="menu">
        <summary class="account-btn" aria-label="Account menu"><span class="avatar" style="background:var(--navy);color:var(--white)">PA</span><span class="who">Platform Admin</span></summary>
        <div class="menu__list" role="menu">
          <a role="menuitem" href="account-settings.html">Account settings</a>
          <hr>
          <form action="login.html"><button type="submit" role="menuitem">Log out</button></form>
        </div>
      </details>
    </div>
  </header>

  <div class="app-sheet">
    <main class="app-main" id="main">
${body}
    </main>
  </div>
</div>
</body>
</html>
`;
}

/* ------------------------------------------------------------------ storefront shell (Varnam, Editorial Boutique) */
function store({ title, body, checkout = false, cart = 3 }) {
  return `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${title} · Varnam Handlooms</title>
<meta name="robots" content="noindex">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,400;0,9..144,500;1,9..144,400&family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../resources/css/storefront.css">
<script defer src="../../resources/js/storefront.js"></script>
${checkout ? '<script defer src="../../resources/js/storefront-checkout.js"></script>\n' : ''}</head>
<body data-template="ecommerce-editorial-boutique" style="--accent:#623044">
<a class="skip-link" href="#main">Skip to content</a>
<div class="sf-announce">Free shipping on orders over ₹7,500 · Handwoven in Chanderi, Varanasi and Maheshwar</div>
<header class="sf-header sf-header--centered">
  <div class="wrap">
    <button class="sf-icon sf-menu-btn" type="button" data-sf-open="sf-menu" aria-expanded="false" aria-controls="sf-menu" aria-label="Open menu">${sfsvg('menu')}</button>
    <a class="sf-brand" href="store-editorial-home.html"><span>Varnam Handlooms</span></a>
    <nav class="sf-nav" aria-label="Main"><a href="store-listing.html">Vastra</a><a href="store-listing.html">Aangan</a><a href="store-listing.html">New arrivals</a><a href="store-listing.html">Wedding edit</a></nav>
    <div class="sf-tools">
      <a class="sf-icon" href="store-editorial-home--search.html" aria-label="Search products">${sfsvg('search')}</a>
      <a class="sf-icon" href="store-account.html" aria-label="Your account">${sfsvg('user')}</a>
      <a class="sf-icon" href="store-cart.html" aria-label="Cart, ${cart} ${cart === 1 ? 'item' : 'items'}">${sfsvg('bag')}${cart ? `<span class="badge">${cart}</span>` : ''}</a>
    </div>
  </div>
</header>
<div class="sf-drawer" id="sf-menu" hidden>
  <div class="sf-drawer__scrim" data-sf-close></div>
  <div class="sf-drawer__panel" role="dialog" aria-modal="true" aria-label="Menu">
    <div class="sf-drawer__head"><strong>Varnam Handlooms</strong><button class="sf-icon" type="button" data-sf-close aria-label="Close menu">${sfsvg('close')}</button></div>
    <nav aria-label="Mobile"><a href="store-listing.html">Vastra</a><a href="store-listing.html">Aangan</a><a href="store-listing.html">New arrivals</a><a href="store-listing.html">Wedding edit</a><a href="store-account.html">Account</a><a href="store-cart.html">Cart (${cart})</a></nav>
  </div>
</div>

<main id="main">
${body}
</main>

<footer class="sf-footer">
  <div class="wrap">
    <div><p class="sf-footer__brand">Varnam Handlooms</p><p class="sf-footer__meta" style="margin-top:10px">Handloom sarees and home cloth from weavers in Chanderi, Varanasi and Maheshwar.</p></div>
    <nav aria-label="Footer"><a href="store-listing.html">Vastra</a><a href="store-listing.html">Aangan</a><a href="store-account.html">Account</a><span class="sf-footer__meta">Made with Studio</span></nav>
  </div>
</footer>
</body>
</html>
`;
}

/* ------------------------------------------------------------------ shared admin pieces */
const states = ['Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh', 'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal'];
const stateOptions = (selected, placeholder) => (placeholder ? `<option value="">${placeholder}</option>` : '') + states.map((s) => `<option${s === selected ? ' selected' : ''}>${s}</option>`).join('');
const money = (id, name, value, opts = {}) => `<div class="input-affix money"><span class="affix" aria-hidden="true">₹</span><input class="input" id="${id}" name="${name}" type="text" inputmode="decimal" autocomplete="off" value="${value}"${opts.placeholder ? ` placeholder="${opts.placeholder}"` : ''}${opts.describe ? ` aria-describedby="${opts.describe}"` : ''}${opts.invalid ? ' aria-invalid="true"' : ''}></div>`;

const rateCard = `<dl class="rate-card">
                <div><dt>Within Rajasthan</dt><dd>₹49 an order</dd></div>
                <div><dt>Rest of India</dt><dd>₹79 an order</dd></div>
                <div><dt>Each extra 500 g over the first 500 g</dt><dd>₹30</dd></div>
                <div><dt>Free shipping over</dt><dd><span class="dash">—</span></dd></div>
                <div><dt>Cash on delivery fee</dt><dd>₹40</dd></div>
                <div><dt>Delivery estimate</dt><dd>4–7 working days</dd></div>
              </dl>`;

function slabRow(i, grams, price, opts = {}) {
  const gErr = opts.gramsErr, pErr = opts.priceErr;
  return `<div class="rep__row" data-rep-row>
                    <div class="rep__cell">
                      <label class="sr-only" for="slab-${i}-up">Weight slab <span data-rep-n>${i + 1}</span>: up to, in grams</label>
                      <div class="input-affix"><input class="input" id="slab-${i}-up" name="rates[slabs][${i}][up_to_grams]" type="text" inputmode="numeric" autocomplete="off" value="${grams}"${gErr ? ` aria-invalid="true" aria-describedby="slab-${i}-up-err"` : ''}><span class="affix">g</span></div>
                      ${gErr ? `<p class="error" id="slab-${i}-up-err">${gErr}</p>` : ''}
                    </div>
                    <div class="rep__cell">
                      <label class="sr-only" for="slab-${i}-price">Weight slab ${i + 1}: price in rupees</label>
                      <div class="input-affix"><span class="affix" aria-hidden="true">₹</span><input class="input" id="slab-${i}-price" name="rates[slabs][${i}][price]" type="text" inputmode="decimal" autocomplete="off" value="${price}"${pErr ? ` aria-invalid="true" aria-describedby="slab-${i}-price-err"` : ''}></div>
                      ${pErr ? `<p class="error" id="slab-${i}-price-err">${pErr}</p>` : ''}
                    </div>
                    <button class="rep__del" type="button" data-rep-del aria-label="Remove weight slab ${i + 1}">${svg('trash')}</button>
                  </div>`;
}
function stateRow(i, state, price) {
  return `<div class="rep__row" data-rep-row>
                    <div class="rep__cell">
                      <label class="sr-only" for="sx-${i}-state">State extra <span data-rep-n>${i + 1}</span>: state</label>
                      <select class="select" id="sx-${i}-state" name="rates[state_extra][${i}][state]">${stateOptions(state, 'Choose a state')}</select>
                    </div>
                    <div class="rep__cell">
                      <label class="sr-only" for="sx-${i}-price">State extra ${i + 1}: extra charge in rupees</label>
                      <div class="input-affix"><span class="affix" aria-hidden="true">₹</span><input class="input" id="sx-${i}-price" name="rates[state_extra][${i}][price]" type="text" inputmode="decimal" autocomplete="off" value="${price}"></div>
                    </div>
                    <button class="rep__del" type="button" data-rep-del aria-label="Remove state extra ${i + 1}">${svg('trash')}</button>
                  </div>`;
}

function shippingPage(mode) {
  const own = mode === 'own';
  return `      <div class="page-head">
        <div>
          <h1>Shipping</h1>
          <p>What shoppers pay for delivery on <span class="nowrap">varnam.studiosites.in</span>, where you deliver and how long it takes.</p>
        </div>
      </div>
${own ? '' : `      <div class="alert alert--ok page-flash" role="status">${svg('check')}<span>Shipping saved. Checkout now uses Studio shipping.</span></div>\n`}
      <!-- Blade: PUT admin.shipping-settings (same address as the page), @csrf, @method('PUT') -->
      <form class="ship-form" action="admin-shipping${own ? '' : '--studio'}.html" data-dirty-guard novalidate>
        <input type="hidden" name="_method" value="PUT">
        <div class="settings">
          <section class="settings__row" aria-labelledby="mode-h">
            <div class="settings__label">
              <h2 id="mode-h">Who delivers</h2>
              <p>Studio shipping uses Studio's rates and Studio arranges the courier. With your own shipping you send parcels with your courier and set the charges.</p>
            </div>
            <div class="settings__panel">
              <fieldset class="field ship-mode">
                <legend class="sr-only">Who delivers</legend>
                <div class="choice-grid choice-grid--2">
                  <label class="choice choice--radio"><input type="radio" name="mode" value="platform"${own ? '' : ' checked'}><span class="choice__title">Studio shipping</span><span class="choice__text">Studio's rate card. Studio books a courier for every order and adds the tracking number.</span><span class="ship-mode__rates">₹49 within Rajasthan, ₹79 to the rest of India</span></label>
                  <label class="choice choice--radio"><input type="radio" name="mode" value="own"${own ? ' checked' : ''}><span class="choice__title">My own shipping</span><span class="choice__text">Your courier and your rates, set below. You add the tracking number when you ship.</span></label>
                </div>
              </fieldset>
            </div>
          </section>

          <section class="settings__row ship-studio" aria-labelledby="studio-h">
            <div class="settings__label">
              <h2 id="studio-h">Studio rates</h2>
              <p>Set by Studio for every store on Studio shipping. Shoppers see the charge at checkout before they pay.</p>
            </div>
            <div class="settings__panel">
              ${rateCard}
              <p class="hint">Orders to an address in your own state pay the within-state rate.</p>
            </div>
          </section>

          <section class="settings__row" aria-labelledby="origin-h">
            <div class="settings__label">
              <h2 id="origin-h">Ships from</h2>
              <p>Where parcels start. Studio shipping charges the within-state rate for orders to this state.</p>
            </div>
            <div class="settings__panel">
              <div class="field-row">
                <div class="field">
                  <label class="label" for="origin_state">State</label>
                  <select class="select" id="origin_state" name="origin_state">${stateOptions('Rajasthan', 'Choose a state')}</select>
                </div>
                <div class="field">
                  <label class="label" for="origin_pincode">PIN code</label>
                  <input class="input" id="origin_pincode" name="origin_pincode" type="text" inputmode="numeric" maxlength="6" autocomplete="postal-code" value="302001" aria-describedby="origin_pincode-hint">
                  <p class="hint" id="origin_pincode-hint">Six digits.</p>
                </div>
              </div>
            </div>
          </section>

          <section class="settings__row ship-own" aria-labelledby="rate-h">
            <div class="settings__label">
              <h2 id="rate-h">Shipping charge</h2>
              <p>One price for every order, or a price by parcel weight. Order weight is the total of the products' shipping weights; a product without a weight counts as 500 g.</p>
            </div>
            <div class="settings__panel">
              <fieldset class="field">
                <legend class="label">Charge</legend>
                <div class="seg-radio">
                  <label><input type="radio" name="rates[type]" value="flat"><span>Flat rate</span></label>
                  <label><input type="radio" name="rates[type]" value="weight" checked><span>By weight</span></label>
                </div>
              </fieldset>

              <div class="field ship-flat" style="margin-top:18px">
                <label class="label" for="rates-flat">Flat rate per order</label>
                ${money('rates-flat', 'rates[flat]', '99', { describe: 'rates-flat-hint' })}
                <p class="hint" id="rates-flat-hint">Charged once per order, whatever it weighs.</p>
              </div>

              <div class="ship-sub ship-weight">
                <span class="label" id="slabs-label">Weight slabs</span>
                <p class="hint" id="slabs-hint">Each slab covers parcels up to its weight. Clear a row to remove it.</p>
                <div class="rep" data-rep="rates[slabs]" data-rep-prefix="slab" data-rep-noun="weight slab" role="group" aria-labelledby="slabs-label" aria-describedby="slabs-hint">
                  <div class="rep__head" aria-hidden="true"><span>Up to</span><span>Price</span><span></span></div>
                  ${slabRow(0, '500', '60')}
                  ${slabRow(1, '1000', '90')}
                  ${slabRow(2, '2000', '140')}
                  ${slabRow(3, '', '')}
                  <button class="btn btn--secondary btn--sm rep__add" type="button" data-rep-add>${svg('plus')}Add a weight slab</button>
                </div>
                <div class="field" style="margin-top:18px">
                  <label class="label" for="rates-extra">Each extra 500 g above the last slab</label>
                  ${money('rates-extra', 'rates[extra_per_500g]', '35', { describe: 'rates-extra-hint' })}
                  <p class="hint" id="rates-extra-hint">A 2.3 kg parcel pays the 2,000 g price plus one extra 500 g.</p>
                </div>
              </div>

              <div class="field ship-sub">
                <label class="label" for="rates-free">Free shipping on orders over <span class="opt">(optional)</span></label>
                ${money('rates-free', 'rates[free_over]', '7500', { describe: 'rates-free-hint' })}
                <p class="hint" id="rates-free-hint">Compared with the order before shipping. Leave empty to always charge shipping.</p>
              </div>
            </div>
          </section>

          <section class="settings__row ship-own" aria-labelledby="sx-h">
            <div class="settings__label">
              <h2 id="sx-h">Extra by state</h2>
              <p>Added on top of the charge for addresses in these states, for example where couriers charge more.</p>
            </div>
            <div class="settings__panel">
              <div class="rep rep--states" data-rep="rates[state_extra]" data-rep-prefix="sx" data-rep-noun="state extra" role="group" aria-labelledby="sx-h">
                <div class="rep__head" aria-hidden="true"><span>State</span><span>Extra</span><span></span></div>
                ${stateRow(0, 'Assam', '50')}
                ${stateRow(1, 'Jammu and Kashmir', '80')}
                ${stateRow(2, 'Ladakh', '120')}
                ${stateRow(3, '', '')}
                <button class="btn btn--secondary btn--sm rep__add" type="button" data-rep-add>${svg('plus')}Add a state</button>
              </div>
            </div>
          </section>

          <section class="settings__row ship-own" aria-labelledby="eta-h">
            <div class="settings__label">
              <h2 id="eta-h">Delivery estimate</h2>
              <p>Shown at checkout and on the shopper's order page.</p>
            </div>
            <div class="settings__panel">
              <div class="field">
                <label class="label" for="eta">Estimate</label>
                <input class="input" id="eta" name="eta" type="text" maxlength="60" value="3–6 working days" aria-describedby="eta-hint" style="max-width:320px">
                <p class="hint" id="eta-hint">For example: 3–6 working days. Up to 60 characters.</p>
              </div>
            </div>
          </section>

          <section class="settings__row" aria-labelledby="pin-h">
            <div class="settings__label">
              <h2 id="pin-h">Where you deliver</h2>
              <p>Shoppers outside this area see "We don't deliver to this PIN code yet" at checkout and can't place the order.</p>
            </div>
            <div class="settings__panel">
              <fieldset class="field">
                <legend class="label">Deliver to</legend>
                <div class="choice-grid">
                  <label class="choice choice--radio"><input type="radio" name="pincodes[mode]" value="all"><span class="choice__title">All of India</span></label>
                  <label class="choice choice--radio"><input type="radio" name="pincodes[mode]" value="only"><span class="choice__title">Only the PIN codes below</span></label>
                  <label class="choice choice--radio"><input type="radio" name="pincodes[mode]" value="except" checked><span class="choice__title">All of India except the PIN codes below</span></label>
                </div>
              </fieldset>
              <div class="field">
                <label class="label" for="pincodes-list">PIN codes</label>
                <textarea class="textarea" id="pincodes-list" name="pincodes[list]" rows="4" spellcheck="false" aria-describedby="pincodes-list-hint">744*
6825*</textarea>
                <p class="hint" id="pincodes-list-hint">One per line or separated by commas. End with * to cover a range: 744* is every PIN code starting with 744 (Andaman and Nicobar Islands).</p>
              </div>
            </div>
          </section>
        </div>

        <div class="savebar">
          <span class="state" data-save-state>${own ? 'Saved 2 Dec, 11:20' : 'Saved just now'}</span>
          <div class="form-actions" style="margin:0"><button class="btn" type="submit">Save shipping</button></div>
        </div>
      </form>
${own ? `
      <!-- State: errors in the slab rows (Blade keys rates.slabs.1.up_to_grams, rates.slabs.1.price) -->
      <div class="state-divider" role="separator">State: a slab row that does not add up</div>
      <div class="errors-summary" role="alert" style="margin-bottom:18px"><p><strong>Shipping was not saved.</strong></p><ul><li><a href="#slab-e1-up">Weight slab 2, up to</a>: each slab must be heavier than the one before it.</li><li><a href="#slab-e1-price">Weight slab 2, price</a>: enter an amount in rupees, like 90 or 90.50.</li></ul></div>
      <div class="settings__panel" style="max-width:640px">
        <div class="rep">
          <div class="rep__head" aria-hidden="true"><span>Up to</span><span>Price</span><span></span></div>
          ${slabRow(0, '500', '60').replace(/slab-0-/g, 'slab-e0-')}
          ${slabRow(1, '400', 'ninety', { gramsErr: 'Each slab must be heavier than the one before it.', priceErr: 'Enter an amount in rupees, like 90 or 90.50.' }).replace(/slab-1-/g, 'slab-e1-')}
        </div>
      </div>` : ''}`;
}

/* ------------------------------------------------------------------ admin-shipping, --studio */
write('admin-shipping', admin({ title: 'Shipping', nav: 'shipping', body: shippingPage('own') }));
write('admin-shipping--studio', admin({ title: 'Shipping', nav: 'shipping', body: shippingPage('platform') }));

/* ------------------------------------------------------------------ admin-payments */
function secret(id, name, label, opts = {}) {
  const type = opts.type || 'password';
  if (opts.saved) {
    return `<div class="field">
                <label class="label" for="${id}">${label}${opts.optional ? ' <span class="opt">(optional)</span>' : ''}</label>
                <details class="secret">
                  <summary><span class="secret__saved"><span class="secret__dots" aria-hidden="true">••••••••••••</span><span class="badge badge--ok">Saved</span></span><span class="secret__btn"><span class="when-closed">Replace key</span><span class="when-open">Keep saved key</span></span></summary>
                  <div class="secret__new">
                    <input class="input" id="${id}" name="${name}" type="${type}" autocomplete="off" spellcheck="false" maxlength="500" aria-describedby="${id}-hint">
                    <p class="hint" id="${id}-hint">Paste the new value. Leave empty to keep the saved one.</p>
                  </div>
                </details>
              </div>`;
  }
  return `<div class="field">
                <label class="label" for="${id}">${label}${opts.optional ? ' <span class="opt">(optional)</span>' : ''}</label>
                <input class="input" id="${id}" name="${name}" type="${type}" autocomplete="off" spellcheck="false" maxlength="500"${opts.placeholder ? ` placeholder="${opts.placeholder}"` : ''} aria-describedby="${id}-hint">
                <p class="hint" id="${id}-hint">${opts.hint || 'Not saved yet. Once saved, it is never shown again.'}</p>
              </div>`;
}
function hook(id, url, hint) {
  return `<div class="hook">
                <h3>Webhook</h3>
                <p class="hint">${hint}</p>
                <div class="field">
                  <label class="label" for="${id}">Webhook address</label>
                  <div class="copy-field">
                    <input class="input" id="${id}" type="text" readonly value="${url}" spellcheck="false">
                    <button class="btn btn--secondary" type="button" data-copy="${id}" hidden>${svg('copy')}<span data-copy-label>Copy</span><span class="sr-only"> webhook address</span></button>
                  </div>
                </div>`;
}
function provider({ key, label, about, state, active, test, fields, hookHtml, primary }) {
  return `        <section class="settings__row" aria-labelledby="${key}-h">
          <div class="settings__label">
            <h2 id="${key}-h">${label}</h2>
            <p>${about}</p>
          </div>
          <div class="settings__panel">
            <!-- Blade: PUT admin.payment-settings.update, provider=${key} -->
            <form action="admin-payments.html" data-dirty-guard>
              <input type="hidden" name="_method" value="PUT">
              <input type="hidden" name="provider" value="${key}">
              <div class="provider-state">${state}</div>

              <div class="switch-row">
                <div><label class="label" for="${key}-active">Offer ${label} at checkout</label><p class="hint" id="${key}-active-hint">Needs the keys below. Shoppers see ${label} as a way to pay.</p></div>
                <span class="switch"><input type="hidden" name="is_active" value="0"><input type="checkbox" id="${key}-active" name="is_active" value="1" aria-describedby="${key}-active-hint"${active ? ' checked' : ''}><span></span></span>
              </div>

              <fieldset class="field" aria-describedby="${key}-mode-hint">
                <legend class="label">Mode</legend>
                <div class="seg-radio">
                  <label><input type="radio" name="is_test_mode" value="1"${test ? ' checked' : ''}><span>Test</span></label>
                  <label><input type="radio" name="is_test_mode" value="0"${test ? '' : ' checked'}><span>Live</span></label>
                </div>
                <p class="hint" id="${key}-mode-hint">${fields.modeHint}</p>
              </fieldset>

              ${fields.html}

              ${hookHtml}
              </div>

              <div class="form-actions"><button class="btn${primary ? '' : ' btn--secondary'}" type="submit">Save ${label} settings</button></div>
            </form>
          </div>
        </section>`;
}

const paymentsBody = `      <div class="page-head">
        <div>
          <h1>Payments</h1>
          <p>How shoppers pay at checkout on <span class="nowrap">varnam.studiosites.in</span>. Online payments go straight to your own Razorpay, Stripe or PhonePe account.</p>
        </div>
      </div>

      <div class="settings">
        <section class="settings__row" aria-labelledby="checkout-h">
          <div class="settings__label">
            <h2 id="checkout-h">At checkout now</h2>
            <p>What shoppers can pick when they place an order. Online orders wait as Unpaid until the gateway confirms the payment.</p>
          </div>
          <div class="settings__panel">
            <ul class="list-rows method-list" role="list">
              <li><div class="grow"><strong>Cash on delivery</strong><span class="sub">Fee <span class="num">₹49</span>, for orders up to <span class="num">₹10,000</span></span></div><span class="badge badge--ok">On</span></li>
              <li><div class="grow"><strong>Razorpay</strong><span class="sub">UPI, cards, netbanking and wallets</span></div><span class="badge badge--ok">Live</span></li>
              <li><div class="grow"><strong>PhonePe</strong><span class="sub">Test mode: shoppers can only pay with PhonePe's test app, and no money moves</span></div><span class="badge badge--warn">Test mode</span></li>
              <li><div class="grow"><strong>Stripe</strong><span class="sub">Not set up</span></div><span class="badge badge--plain">Off</span></li>
            </ul>
          </div>
        </section>

        <section class="settings__row" aria-labelledby="cod-h">
          <div class="settings__label">
            <h2 id="cod-h">Cash on delivery</h2>
            <p>The shopper pays the courier in cash. Orders arrive as Pending and Unpaid; you mark them paid when the cash is in.</p>
          </div>
          <div class="settings__panel">
            <!-- Blade: PUT /sites/{tenantId}/payment-settings/cod -->
            <form action="admin-payments.html" data-dirty-guard>
              <input type="hidden" name="_method" value="PUT">
              <div class="switch-row">
                <div><label class="label" for="cod-enabled">Offer cash on delivery</label><p class="hint" id="cod-enabled-hint">Only for PIN codes you deliver to.</p></div>
                <span class="switch"><input type="hidden" name="enabled" value="0"><input type="checkbox" id="cod-enabled" name="enabled" value="1" aria-describedby="cod-enabled-hint" checked><span></span></span>
              </div>
              <div class="field-row">
                <div class="field">
                  <label class="label" for="cod-fee">Fee</label>
                  ${money('cod-fee', 'fee', '49', { describe: 'cod-fee-hint' })}
                  <p class="hint" id="cod-fee-hint">Added to the order when the shopper picks cash on delivery. 0 for no fee.</p>
                </div>
                <div class="field">
                  <label class="label" for="cod-max">Largest order <span class="opt">(optional)</span></label>
                  ${money('cod-max', 'max_order', '10000', { describe: 'cod-max-hint' })}
                  <p class="hint" id="cod-max-hint">Orders above this, before the fee, must be paid online. Leave empty for no limit.</p>
                </div>
              </div>
              <div class="form-actions"><button class="btn btn--secondary" type="submit">Save cash on delivery</button></div>
            </form>
          </div>
        </section>

${provider({
  key: 'razorpay', label: 'Razorpay', primary: true,
  about: 'UPI, cards, netbanking and wallets in rupees. Copy the keys from Account and settings, API keys in your Razorpay dashboard. Saved keys are never shown again.',
  state: '<span class="badge badge--ok">Live mode</span><span class="badge badge--plain">3 of 3 keys saved</span><span class="badge badge--plain">On at checkout</span>',
  active: true, test: false,
  fields: { modeHint: 'Use keys that start with rzp_test in test mode and rzp_live in live mode. Live mode and checkout need the key ID and key secret.', html: [secret('razorpay-api-key', 'api_key', 'Key ID', { saved: true, type: 'text' }), secret('razorpay-api-secret', 'api_secret', 'Key secret', { saved: true })].join('\n              ') },
  hookHtml: hook('razorpay-webhook-url', 'https://varnam.studiosites.in/webhooks/payments/razorpay', 'Confirms payments even when a shopper closes the window before coming back to your shop. In Razorpay, open Webhooks, add this address with the events payment.captured and order.paid, and choose a secret.') + `
                ${secret('razorpay-webhook-secret', 'webhook_secret', 'Webhook secret', { saved: true })}`,
})}

${provider({
  key: 'stripe', label: 'Stripe',
  about: 'Cards, including cards issued outside India. Copy the keys from Developers, API keys in your Stripe dashboard. Saved keys are never shown again.',
  state: '<span class="badge badge--plain">Not set up</span>',
  active: false, test: true,
  fields: { modeHint: 'Test keys start with pk_test and sk_test; live keys with pk_live and sk_live. Live mode and checkout need the publishable key and secret key.', html: [secret('stripe-api-key', 'api_key', 'Publishable key', { type: 'text', placeholder: 'pk_test_…' }), secret('stripe-api-secret', 'api_secret', 'Secret key')].join('\n              ') },
  hookHtml: hook('stripe-webhook-url', 'https://varnam.studiosites.in/webhooks/payments/stripe', 'In Stripe, open Developers, Webhooks and add an endpoint with this address for the event checkout.session.completed. Paste its signing secret below.') + `
                ${secret('stripe-webhook-secret', 'webhook_secret', 'Webhook signing secret', { optional: true, placeholder: 'whsec_…', hint: 'Not saved yet. Shown as the signing secret on the endpoint in Stripe.' })}`,
})}

${provider({
  key: 'phonepe', label: 'PhonePe',
  about: 'UPI through PhonePe Standard Checkout. Copy the client ID, client secret and client version from Developer settings in your PhonePe business dashboard.',
  state: '<span class="badge badge--warn">Test mode</span><span class="badge badge--plain">3 of 3 keys saved</span><span class="badge badge--plain">On at checkout</span>',
  active: true, test: true,
  fields: { modeHint: 'Test mode uses PhonePe\'s sandbox and its test app; no money moves. Live mode and checkout need the client ID and client secret.', html: [secret('phonepe-api-key', 'api_key', 'Client ID', { saved: true, type: 'text' }), secret('phonepe-api-secret', 'api_secret', 'Client secret', { saved: true }), `<div class="field">
                <label class="label" for="phonepe-client-version">Client version</label>
                <input class="input" id="phonepe-client-version" name="extra[client_version]" type="text" inputmode="numeric" maxlength="10" autocomplete="off" value="1" aria-describedby="phonepe-client-version-hint" style="max-width:160px">
                <p class="hint" id="phonepe-client-version-hint">Shown next to the client ID in PhonePe, usually 1.</p>
              </div>`].join('\n              ') },
  hookHtml: hook('phonepe-webhook-url', 'https://varnam.studiosites.in/webhooks/payments/phonepe', 'In the PhonePe dashboard, add this address as the webhook for the event checkout.order.completed, with a username and password you choose. Enter the same two below.') + `
                <div class="field">
                  <label class="label" for="phonepe-webhook-username">Webhook username</label>
                  <input class="input" id="phonepe-webhook-username" name="extra[webhook_username]" type="text" maxlength="100" autocomplete="off" spellcheck="false" value="varnam-phonepe">
                </div>
                ${secret('phonepe-webhook-secret', 'webhook_secret', 'Webhook password', { saved: true })}`,
})}
      </div>

      <div class="state-divider" role="separator">State: saved</div>
      <div class="alert alert--ok" role="status">${svg('check')}<span>PhonePe settings saved. Test mode, 3 of 3 keys saved.</span></div>

      <div class="state-divider" role="separator">State: a cash on delivery fee that is not an amount</div>
      <div class="settings__panel state-sample" style="max-width:560px">
        <div class="errors-summary" role="alert" style="margin-bottom:18px"><p><strong>Cash on delivery was not saved.</strong></p><ul><li><a href="#cod-fee-e">Fee</a>: enter an amount in rupees, like 49 or 49.50.</li></ul></div>
        <div class="field">
          <label class="label" for="cod-fee-e">Fee</label>
          ${money('cod-fee-e', 'fee', '49 rupees', { describe: 'cod-fee-e-err', invalid: true })}
          <p class="error" id="cod-fee-e-err">Enter an amount in rupees, like 49 or 49.50.</p>
        </div>
      </div>`;
write('admin-payments', admin({ title: 'Payments', nav: 'payments', body: paymentsBody }));

/* ------------------------------------------------------------------ admin-order--shipping */
const couriers = [['delhivery', 'Delhivery'], ['bluedart', 'Blue Dart'], ['dtdc', 'DTDC'], ['ekart', 'Ekart'], ['xpressbees', 'Xpressbees'], ['shadowfax', 'Shadowfax'], ['indiapost', 'India Post'], ['other', 'Other courier']];
const courierJson = JSON.stringify({
  delhivery: { label: 'Delhivery', url_pattern: 'https://www.delhivery.com/track/package/{number}' },
  bluedart: { label: 'Blue Dart', url_pattern: 'https://www.bluedart.com/tracking?trackFor=0&trackNo={number}' },
  dtdc: { label: 'DTDC', url_pattern: 'https://www.dtdc.in/tracking.asp?strCnno={number}' },
  ekart: { label: 'Ekart', url_pattern: 'https://ekartlogistics.com/shipmenttrack/{number}' },
  xpressbees: { label: 'Xpressbees', url_pattern: 'https://www.xpressbees.com/shipment/tracking?awbNo={number}' },
  shadowfax: { label: 'Shadowfax', url_pattern: 'https://tracker.shadowfax.in/#/track/{number}' },
  indiapost: { label: 'India Post', url_pattern: 'https://www.indiapost.gov.in/_layouts/15/dop.portal.tracking/trackconsignment.aspx' },
  other: { label: 'Other courier', url_pattern: null },
}).replace(/"/g, '&quot;');

function shipForm(sfx, { courier = 'delhivery', other = '', number = '', url = '', numberErr = '', button = 'Mark as shipped', heading = 'Mark as shipped' } = {}) {
  return `<form class="ship-form-order" id="ship${sfx}" action="admin-order--shipping.html" data-ship-form data-couriers="${courierJson}" novalidate>
                    <!-- Blade: POST admin.orders.ship, @csrf -->
                    ${heading ? `<h3>${heading}</h3>` : ''}
                    <div class="field-row">
                      <div class="field">
                        <label class="label" for="courier${sfx}">Courier</label>
                        <select class="select" id="courier${sfx}" name="courier">${couriers.map(([k, l]) => `<option value="${k}"${k === courier ? ' selected' : ''}>${l}</option>`).join('')}</select>
                      </div>
                      <div class="field courier-other">
                        <label class="label" for="courier-other${sfx}">Courier name</label>
                        <input class="input" id="courier-other${sfx}" name="courier_other" type="text" maxlength="60" value="${other}">
                      </div>
                    </div>
                    <div class="field">
                      <label class="label" for="tracking-number${sfx}">Tracking number</label>
                      <input class="input" id="tracking-number${sfx}" name="tracking_number" type="text" maxlength="60" autocomplete="off" spellcheck="false" value="${number}"${numberErr ? ` aria-invalid="true" aria-describedby="tracking-number${sfx}-err tracking-number${sfx}-hint"` : ` aria-describedby="tracking-number${sfx}-hint"`}>
                      ${numberErr ? `<p class="error" id="tracking-number${sfx}-err">${numberErr}</p>` : ''}
                      <p class="hint" id="tracking-number${sfx}-hint">The AWB or consignment number on the courier's receipt.</p>
                    </div>
                    <div class="field">
                      <label class="label" for="tracking-url${sfx}">Tracking link <span class="opt">(optional)</span></label>
                      <input class="input" id="tracking-url${sfx}" name="tracking_url" type="url" maxlength="500" autocomplete="off" spellcheck="false" value="${url}" aria-describedby="tracking-url${sfx}-hint">
                      <p class="hint" id="tracking-url${sfx}-hint">Filled in from the courier and number. Paste your own link to replace it.</p>
                    </div>
                    <div class="form-actions"><button class="btn" type="submit">${button}</button><span class="hint">Priya sees the courier and the tracking link on her order page.</span></div>
                  </form>`;
}

const orderItems = `<section class="panel" aria-labelledby="items-h">
            <div class="panel__head"><h2 id="items-h">3 items</h2></div>
            <div class="panel__body">
              <table class="line-items">
                <caption class="sr-only">Items in this order with quantity, unit price and line total</caption>
                <tbody>
                  <tr>
                    <td style="width:64px"><img class="thumb" src="../../public/images/demo/png/dupatta-ivory.png" alt="" width="52" height="52"></td>
                    <td><span class="name">Chanderi dupatta with zari stripes</span><span class="variant">Ivory · SKU VAR-DUP-IVO</span><span class="qty">1 × ₹2,450</span></td>
                    <td class="r">₹2,450</td>
                  </tr>
                  <tr>
                    <td><img class="thumb" src="../../public/images/demo/png/cushion-indigo.png" alt="" width="52" height="52"></td>
                    <td><span class="name">Block-printed cushion cover</span><span class="variant">Indigo / 50 × 50 cm · SKU VAR-CUS-IND-50</span><span class="qty">2 × ₹1,350</span></td>
                    <td class="r">₹2,700</td>
                  </tr>
                </tbody>
              </table>
              <dl class="totals">
                <div><dt>Subtotal</dt><dd>₹5,150</dd></div>
                <div><dt>Shipping</dt><dd>₹90</dd></div>
                <div><dt>Tax</dt><dd>₹0</dd></div>
                <div class="grand"><dt>Total</dt><dd>₹5,240</dd></div>
              </dl>
            </div>
          </section>`;

const orderBody = `      <div class="page-head order-detail-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="orders.html">Orders</a><span aria-hidden="true">/</span><span aria-current="page">ORD-3B7E0A54</span></nav>
        <div>
          <h1>ORD-3B7E0A54</h1>
          <div class="order-meta">
            <span class="badge badge--info">Processing</span>
            <span class="badge badge--ok">Paid</span>
            <span>Placed 3 Dec 2026, 18:05 by Priya Nair</span>
          </div>
        </div>
        <div class="page-head__actions">
          <a class="btn" href="#courier">Mark as shipped</a>
        </div>
      </div>

      <div class="grid-rail">
        <div class="stack">
          ${orderItems}

          <section class="panel ship-panel" aria-labelledby="shipping-h">
            <div class="panel__head"><h2 id="shipping-h">Shipping</h2><span class="badge badge--plain">Your own courier</span></div>
            <div class="panel__body">
              <dl class="dl ship-facts">
                <dt>Charged</dt><dd class="num">₹90</dd>
                <dt>Shipped</dt><dd><span class="muted">Not yet</span></dd>
              </dl>
              ${shipForm('', { number: '14902283612', url: 'https://www.delhivery.com/track/package/14902283612' })}
            </div>
          </section>

          <div class="grid-2 order-people">
            <section class="panel" aria-labelledby="cust-h">
              <div class="panel__head"><h2 id="cust-h">Customer</h2></div>
              <div class="panel__body">
                <div class="who-cell" style="margin-bottom:12px"><span class="avatar tint-0" aria-hidden="true">PN</span><div><strong>Priya Nair</strong><span>Signed in at checkout</span></div></div>
                <div class="contact-lines">
                  <a href="mailto:priya.nair@mailbox.in">priya.nair@mailbox.in</a>
                  <a href="tel:+919845031872">+91 98450 31872</a>
                </div>
              </div>
            </section>
            <section class="panel" aria-labelledby="shipto-h">
              <div class="panel__head"><h2 id="shipto-h">Ship to</h2></div>
              <div class="panel__body">
                <address class="address">
                  Priya Nair<br>
                  <span class="lines">14, 2nd Cross, Indiranagar</span><br>
                  Bengaluru, Karnataka 560038<br>
                  India<br>
                  <a href="tel:+919845031872">+91 98450 31872</a>
                </address>
              </div>
            </section>
          </div>
        </div>

        <aside class="stack rail" aria-label="Status, payment and history">
          <section class="panel" aria-labelledby="status-h">
            <div class="panel__head"><h2 id="status-h">Status</h2></div>
            <div class="panel__body">
              <p class="status-now"><span class="badge badge--info">Processing</span>since 4 Dec, 09:30</p>
              <form class="status-form" action="admin-order--shipping.html">
                <input type="hidden" name="_method" value="PATCH">
                <div class="field">
                  <label class="label" for="status">New status</label>
                  <select class="select" id="status" name="status" aria-describedby="status-hint">
                    <option value="out_for_delivery" selected>Out for delivery</option>
                    <option value="delivered">Delivered</option>
                  </select>
                  <p class="hint" id="status-hint">To mark it shipped, use Mark as shipped so Priya gets the tracking details.</p>
                </div>
                <div class="field">
                  <label class="label" for="note">Note for Priya <span class="opt">(optional)</span></label>
                  <textarea class="textarea" id="note" name="note" maxlength="500" rows="3" aria-describedby="note-hint" placeholder="For example: packed today, ships on Monday"></textarea>
                  <p class="hint" id="note-hint">Priya sees this on her order page next to the new status. Up to 500 characters.</p>
                </div>
                <div class="form-actions"><button class="btn btn--secondary btn--block" type="submit">Update status</button></div>
              </form>
              <form class="status-stop" action="admin-order--shipping.html" data-confirm="Cancelling puts the 3 items back in stock and changes the status Priya sees. It does not refund the ₹5,240 already paid." data-confirm-danger data-confirm-title="Cancel this order?" data-confirm-ok-label="Cancel order" data-confirm-cancel-label="Keep order">
                <input type="hidden" name="_method" value="PATCH">
                <input type="hidden" name="status" value="cancelled">
                <p>Cancelling puts the items back in stock. It does not refund a payment.</p>
                <button class="btn btn--danger btn--sm" type="submit">Cancel order</button>
              </form>
            </div>
          </section>

          <section class="panel" aria-labelledby="pay-h">
            <div class="panel__head"><h2 id="pay-h">Payment</h2></div>
            <div class="panel__body">
              <dl class="dl">
                <dt>Status</dt><dd><div class="pay pay--paid"><b>Paid</b></div></dd>
                <dt>Method</dt><dd>Razorpay, live</dd>
                <dt>Amount</dt><dd class="num">₹5,240</dd>
                <dt>Paid</dt><dd>3 Dec 2026, 18:06</dd>
                <dt>Reference</dt><dd class="masked"><span aria-label="Reference ending in Q8wZ">pay_••••••••Q8wZ</span></dd>
              </dl>
              <div class="attempts">
                <h3>Payment attempts</h3>
                <ol>
                  <li><div class="attempts__who"><strong>Razorpay</strong><span class="badge badge--ok">Paid</span></div><span class="attempts__amt">₹5,240</span><span class="attempts__sub">3 Dec 2026, 18:06 · pay_Nq8LzT0yQ8wZ</span></li>
                  <li><div class="attempts__who"><strong>Razorpay</strong><span class="badge badge--bad">Failed</span></div><span class="attempts__amt">₹5,240</span><span class="attempts__sub">3 Dec 2026, 18:05</span><span class="attempts__err">Your bank declined the payment.</span></li>
                </ol>
              </div>
            </div>
          </section>

          <section class="panel" aria-labelledby="hist-h">
            <div class="panel__head"><h2 id="hist-h">History</h2></div>
            <div class="panel__body">
              <ol class="timeline">
                <li class="is-now"><div><strong>Processing</strong><span class="note">Packing today</span><span class="by">4 Dec 2026, 09:30 · Aarti Shah</span></div></li>
                <li class="is-done"><div><strong>Confirmed</strong><span class="note">Payment received (Razorpay)</span><span class="by">3 Dec 2026, 18:06 · Automatic</span></div></li>
                <li class="is-done"><div><strong>Pending</strong><span class="note">Order placed</span><span class="by">3 Dec 2026, 18:05 · Automatic</span></div></li>
              </ol>
              <p class="hint">Priya sees these notes on her order page too.</p>
            </div>
          </section>
        </aside>
      </div>

      <div class="state-divider" role="separator">State: shipped, waiting for delivery</div>
      <div style="max-width:760px">
        <section class="panel ship-panel" aria-labelledby="shipping-h2">
          <div class="panel__head"><h2 id="shipping-h2">Shipping</h2><span class="badge badge--plain">Your own courier</span></div>
          <div class="panel__body">
            <dl class="dl ship-facts">
              <dt>Courier</dt><dd>Delhivery</dd>
              <dt>Tracking number</dt><dd class="num">14902283612</dd>
              <dt>Tracking link</dt><dd><a class="track-out" href="https://www.delhivery.com/track/package/14902283612" target="_blank" rel="noopener noreferrer">Track parcel${svg('external')}<span class="sr-only"> (opens in a new tab)</span></a></dd>
              <dt>Shipped</dt><dd>4 Dec 2026, 17:40</dd>
              <dt>Charged</dt><dd class="num">₹90</dd>
            </dl>
            <form class="ship-done" action="admin-order--shipping.html">
              <!-- Blade: PATCH admin.orders.update-status with status=delivered -->
              <input type="hidden" name="_method" value="PATCH">
              <input type="hidden" name="status" value="delivered">
              <button class="btn" type="submit">Mark as delivered</button>
              <p>When Delhivery shows the parcel as delivered. Priya can then review the pieces.</p>
            </form>
            <details class="ship-edit">
              <summary>Change tracking details</summary>
              ${shipForm('-2', { number: '14902283612', url: 'https://www.delhivery.com/track/package/14902283612', heading: '', button: 'Save tracking details' })}
            </details>
          </div>
        </section>
      </div>

      <div class="state-divider" role="separator">State: Studio shipping, tracking number missing</div>
      <div style="max-width:760px">
        <section class="panel ship-panel" aria-labelledby="shipping-h3">
          <div class="panel__head"><h2 id="shipping-h3">Shipping</h2><span class="badge badge--info">Studio shipping</span></div>
          <div class="panel__body">
            <div class="alert ship-studio-note" role="note">${svg('info')}<span>Studio arranges the courier for this order. Add the tracking details here when the parcel is collected.</span></div>
            ${shipForm('-3', { courier: 'other', other: 'Professional Couriers', numberErr: 'Enter the tracking number from the courier\'s receipt.' })}
          </div>
        </section>
      </div>

      <div class="state-divider" role="separator">State: online order still waiting for payment</div>
      <div style="max-width:760px">
        <section class="panel ship-panel" aria-labelledby="shipping-h4">
          <div class="panel__head"><h2 id="shipping-h4">Shipping</h2><span class="badge badge--plain">Your own courier</span></div>
          <div class="panel__body">
            <dl class="dl ship-facts"><dt>Charged</dt><dd class="num">₹90</dd></dl>
            <p class="ship-wait">Ship once Priya has paid ₹5,240 with Razorpay.</p>
          </div>
        </section>
      </div>`;
write('admin-order--shipping', admin({ title: 'ORD-3B7E0A54 · Orders', nav: 'orders', body: orderBody }));

/* ------------------------------------------------------------------ platform-shipping */
const platformBody = `      <div class="page-head">
        <div>
          <h1>Shipping</h1>
          <p>Studio's rate card for stores that choose Studio shipping. New checkouts use it straight away; placed orders keep what they were charged.</p>
        </div>
      </div>

      <!-- Blade: PUT platform.shipping, @csrf -->
      <form action="platform-shipping.html" data-dirty-guard novalidate>
        <input type="hidden" name="_method" value="PUT">
        <div class="settings">
          <section class="settings__row" aria-labelledby="rates-h">
            <div class="settings__label">
              <h2 id="rates-h">Rates per order</h2>
              <p>In rupees, before GST. The store's own state comes from its shipping settings.</p>
            </div>
            <div class="settings__panel">
              <div class="field-row">
                <div class="field">
                  <label class="label" for="within_state">Within the store's state</label>
                  ${money('within_state', 'within_state', '49', { describe: 'within_state-hint' })}
                  <p class="hint" id="within_state-hint">For parcels up to 500 g.</p>
                </div>
                <div class="field">
                  <label class="label" for="rest_of_india">Rest of India</label>
                  ${money('rest_of_india', 'rest_of_india', '79', { describe: 'rest_of_india-hint' })}
                  <p class="hint" id="rest_of_india-hint">For parcels up to 500 g.</p>
                </div>
              </div>
              <div class="field-row">
                <div class="field">
                  <label class="label" for="extra_per_500g">Each extra 500 g</label>
                  ${money('extra_per_500g', 'extra_per_500g', '30', { describe: 'extra_per_500g-hint' })}
                  <p class="hint" id="extra_per_500g-hint">Per started 500 g over the first 500 g.</p>
                </div>
                <div class="field">
                  <label class="label" for="free_over">Free shipping over <span class="opt">(optional)</span></label>
                  ${money('free_over', 'free_over', '', { describe: 'free_over-hint' })}
                  <p class="hint" id="free_over-hint">Order value before shipping. Leave empty to always charge.</p>
                </div>
              </div>
            </div>
          </section>

          <section class="settings__row" aria-labelledby="cod-h">
            <div class="settings__label">
              <h2 id="cod-h">Cash on delivery</h2>
              <p>What the courier charges to collect cash, passed on to the shopper on Studio shipping.</p>
            </div>
            <div class="settings__panel">
              <div class="field">
                <label class="label" for="cod_fee">Cash on delivery fee</label>
                ${money('cod_fee', 'cod_fee', '40', { describe: 'cod_fee-hint' })}
                <p class="hint" id="cod_fee-hint">0 for no fee.</p>
              </div>
            </div>
          </section>

          <section class="settings__row" aria-labelledby="eta-h">
            <div class="settings__label">
              <h2 id="eta-h">Delivery estimate</h2>
              <p>Shown to shoppers at checkout and on their order page.</p>
            </div>
            <div class="settings__panel">
              <div class="field">
                <label class="label" for="eta">Estimate</label>
                <input class="input" id="eta" name="eta" type="text" maxlength="60" value="4–7 working days" aria-describedby="eta-hint" style="max-width:320px">
                <p class="hint" id="eta-hint">For example: 4–7 working days. Up to 60 characters.</p>
              </div>
            </div>
          </section>
        </div>

        <div class="savebar">
          <span class="state" data-save-state>Saved 1 Dec, 16:02 by Platform Admin</span>
          <div class="form-actions" style="margin:0"><button class="btn" type="submit">Save rate card</button></div>
        </div>
      </form>

      <div class="state-divider" role="separator">State: saved</div>
      <div class="alert alert--ok" role="status">${svg('check')}<span>Studio shipping rates saved. New checkouts use them now.</span></div>

      <div class="state-divider" role="separator">State: an amount that is not a number</div>
      <div class="settings__panel state-sample" style="max-width:560px">
        <div class="errors-summary" role="alert" style="margin-bottom:18px"><p><strong>The rate card was not saved.</strong></p><ul><li><a href="#rest_of_india-e">Rest of India</a>: enter an amount in rupees, like 79 or 79.50.</li></ul></div>
        <div class="field">
          <label class="label" for="rest_of_india-e">Rest of India</label>
          ${money('rest_of_india-e', 'rest_of_india', 'seventy nine', { describe: 'rest_of_india-e-err', invalid: true })}
          <p class="error" id="rest_of_india-e-err">Enter an amount in rupees, like 79 or 79.50.</p>
        </div>
      </div>`;
write('platform-shipping', consoleShell({ title: 'Shipping', body: platformBody }));

/* ------------------------------------------------------------------ storefront pieces */
const lines = `<ul class="sf-lines sfc-mini" role="list">
          <li class="sf-line">
            <div class="sf-line__img"><img src="../../public/images/demo/png/dupatta-ivory.png" alt="" width="112" height="112"></div>
            <div><div class="sf-line__top"><h3>Chanderi dupatta with zari stripes</h3><span class="num">₹2,450</span></div><p class="sf-line__meta sfc-variant">Ivory</p><p class="sf-line__meta">Qty 1</p></div>
          </li>
          <li class="sf-line">
            <div class="sf-line__img"><img src="../../public/images/demo/png/cushion-indigo.png" alt="" width="112" height="112"></div>
            <div><div class="sf-line__top"><h3>Block-printed cushion cover</h3><span class="num">₹2,700</span></div><p class="sf-line__meta sfc-variant">Indigo / 50 × 50 cm</p><p class="sf-line__meta">Qty 2</p></div>
          </li>
        </ul>`;

const methods = (chosen, { codOff = '' } = {}) => `<fieldset class="sf-panel sfc-fieldset" id="payment-options">
            <legend>Payment</legend>
            <div class="sf-pay">
              <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="cod"${chosen === 'cod' ? ' checked' : ''}${codOff ? ' disabled' : ''}><span class="sfc-pay-text"><strong class="sfc-pay-name">Cash on delivery</strong><span class="sfc-fine${codOff ? ' sfc-pay-why' : ''}" data-method-note>${codOff || 'Pay in cash when the parcel arrives · ₹49 cash-handling fee.'}</span></span></label>
              <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="razorpay"${chosen === 'razorpay' ? ' checked' : ''}><span class="sfc-pay-text"><strong class="sfc-pay-name">Razorpay</strong><span class="sfc-fine" data-method-note>UPI, cards, net banking and wallets.</span></span></label>
              <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="stripe"${chosen === 'stripe' ? ' checked' : ''}><span class="sfc-pay-text"><strong class="sfc-pay-name">Card payment</strong><span class="sfc-fine" data-method-note>Visa, Mastercard and American Express, through Stripe.</span></span></label>
              <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="phonepe"${chosen === 'phonepe' ? ' checked' : ''}><span class="sfc-pay-text"><strong class="sfc-pay-name">PhonePe</strong><span class="sfc-fine" data-method-note>UPI, cards and net banking with PhonePe.</span></span></label>
            </div>
          </fieldset>`;

function checkout({ city, state, pin, address, chosen, undeliverable }) {
  const total = undeliverable ? '₹5,150' : chosen === 'cod' ? '₹5,289' : '₹5,240';
  const place = undeliverable ? 'We can’t deliver to this PIN code' : chosen === 'cod' ? `Place order · ${total}` : `Continue to payment · ${total}`;
  return `<div class="sf-page">
  <div class="wrap">
    <div class="sfc-title-row">
      <h1 class="sf-page__title display">Checkout</h1>
      <ol class="sf-steps sfc-steps" aria-label="Checkout progress">
        <li><a href="store-cart.html">Cart</a></li>
        <li aria-current="step">Delivery and payment</li>
        <li>Confirmation</li>
      </ol>
    </div>
    <div class="sf-two">
      <div class="sfc-stack">
        <section class="sf-panel" aria-labelledby="who-title">
          <h2 id="who-title">Contact</h2>
          <div class="sfc-who">
            <p>Priya Nair · priya.nair@mailbox.in</p>
            <form action="store-editorial-home.html" method="get"><button type="submit">Not you? Sign out</button></form>
          </div>
        </section>

        <!-- Blade: POST storefront.checkout.place; data-quote-url = $quoteUrl (GET ?state=&pincode=&method=) -->
        <form class="sfc-stack sfc-form" id="checkout" action="store-confirmation.html" method="get" novalidate>
          <fieldset class="sf-panel sfc-fieldset">
            <legend>Delivery address</legend>
            <div class="sf-field">
              <label class="sf-label" for="shipping_name">Full name</label>
              <input class="sf-input" id="shipping_name" name="shipping_name" type="text" autocomplete="name" maxlength="255" required value="Priya Nair">
            </div>
            <div class="sf-field">
              <label class="sf-label" for="shipping_phone">Phone</label>
              <input class="sf-input" id="shipping_phone" name="shipping_phone" type="tel" autocomplete="tel" maxlength="20" required value="+91 98450 31872" aria-describedby="phone-hint">
              <p class="sf-hint" id="phone-hint">Used only for questions about this delivery.</p>
            </div>
            <div class="sf-field">
              <label class="sf-label" for="shipping_address">Address</label>
              <textarea class="sf-textarea" id="shipping_address" name="shipping_address" rows="3" autocomplete="street-address" maxlength="255" required aria-describedby="address-hint" style="min-height:96px">${address}</textarea>
              <p class="sf-hint" id="address-hint">House or flat number, building, street and area.</p>
            </div>
            <div class="sf-fields">
              <div>
                <label class="sf-label" for="shipping_city">City</label>
                <input class="sf-input" id="shipping_city" name="shipping_city" type="text" autocomplete="address-level2" maxlength="100" required value="${city}">
              </div>
              <div>
                <label class="sf-label" for="shipping_state">State</label>
                <select class="sf-select sfc-select" id="shipping_state" name="shipping_state" autocomplete="address-level1" required>${stateOptions(state, 'Choose a state')}</select>
              </div>
            </div>
            <div class="sf-field">
              <label class="sf-label" for="shipping_postal_code">PIN code</label>
              <input class="sf-input sfc-postal" id="shipping_postal_code" name="shipping_postal_code" type="text" inputmode="numeric" autocomplete="postal-code" maxlength="20" required value="${pin}"${undeliverable ? ' aria-describedby="quote-problem"' : ''}>
            </div>
            <div class="sf-alert sf-alert--bad sfc-quote-problem" id="quote-problem" data-quote-problem${undeliverable ? '' : ' hidden'}><p data-quote-problem-text>${undeliverable ? 'We don’t deliver to 744101 yet.' : ''}</p></div>
            <div class="sf-field">
              <label class="sf-check"><input type="checkbox" name="save_address" value="1" checked> <span>Save this address to my account for next time</span></label>
            </div>
          </fieldset>

          ${methods(chosen, { codOff: undeliverable ? 'We don’t deliver to 744101 yet.' : '' })}

          <div class="sf-panel">
            <label class="sf-label" for="notes">Order notes <span class="sfc-optional">(optional)</span></label>
            <textarea class="sf-textarea" id="notes" name="notes" rows="3" maxlength="1000" aria-describedby="notes-hint" style="min-height:96px"></textarea>
            <p class="sf-hint" id="notes-hint">Anything the shop should know, such as a gift message. Up to 1,000 characters.</p>
          </div>

          <div class="sfc-stack" style="gap:10px">
            <button class="sf-btn sf-btn--block sfc-place" type="submit" data-place data-label-cod="Place order" data-label-online="Continue to payment" data-label-blocked="We can’t deliver to this PIN code"${undeliverable ? ' disabled' : ''}>${place}</button>
            <p class="sfc-fine" style="text-align:center">${chosen === 'cod' ? 'You can follow the order from your account once it’s placed.' : 'Next, you pay on a secure page. The order is saved first, so nothing is lost if you step away.'}</p>
          </div>
        </form>
      </div>

      <aside class="sf-panel sf-summary sfc-quote" aria-labelledby="sum-title" data-quote-summary>
        <div class="sfc-panel-head"><h2 id="sum-title">Order summary</h2><a class="sf-link" href="store-cart.html">Edit cart</a></div>
        ${lines}
        <dl class="sf-totals">
          <div><dt>Subtotal, 3 items</dt><dd data-quote="subtotal">₹5,150</dd></div>
          <div><dt data-quote="shipping_label">Shipping</dt><dd data-quote="shipping"${undeliverable ? ' class="sfc-na"' : ''}>${undeliverable ? '—' : '₹90'}</dd></div>
          <div data-quote-row="cod"${chosen === 'cod' && !undeliverable ? '' : ' hidden'}><dt>Cash on delivery fee</dt><dd data-quote="cod_fee">₹49</dd></div>
          <div class="total"><dt>Total</dt><dd data-quote="total">${total}</dd></div>
        </dl>
        <p class="sfc-eta" data-quote-eta${undeliverable ? ' hidden' : ''}><span>Delivery</span><strong data-quote="eta">3–6 working days</strong></p>
        <p class="sr-only" aria-live="polite" data-quote-live></p>
      </aside>
    </div>
  </div>
${undeliverable ? '' : `
  <div class="sfc-state"><div class="wrap"><p>State: paying online (no cash on delivery fee; the button continues to payment)</p></div></div>
  <div class="wrap sfc-state-body">
    <div class="sf-two">
      <div class="sfc-stack">
        <button class="sf-btn sf-btn--block" type="button">Continue to payment · ₹5,240</button>
        <p class="sfc-fine" style="text-align:center">Next, you pay on a secure page. The order is saved first, so nothing is lost if you step away.</p>
      </div>
      <div class="sf-panel">
        <dl class="sf-totals">
          <div><dt>Subtotal, 3 items</dt><dd>₹5,150</dd></div>
          <div><dt>Shipping</dt><dd>₹90</dd></div>
          <div class="total"><dt>Total</dt><dd>₹5,240</dd></div>
        </dl>
        <p class="sfc-eta"><span>Delivery</span><strong>3–6 working days</strong></p>
      </div>
    </div>
  </div>

  <div class="sfc-state"><div class="wrap"><p>State: free shipping (order over ₹7,500)</p></div></div>
  <div class="wrap sfc-state-body">
    <div class="sf-panel" style="max-width:420px">
      <dl class="sf-totals">
        <div><dt>Subtotal, 2 items</dt><dd>₹10,890</dd></div>
        <div><dt>Shipping</dt><dd class="sfc-free">Free</dd></div>
        <div class="total"><dt>Total</dt><dd>₹10,890</dd></div>
      </dl>
    </div>
  </div>`}
</div>`;
}

write('store-checkout--quote', store({ title: 'Checkout', checkout: true, body: checkout({ city: 'Bengaluru', state: 'Karnataka', pin: '560038', address: '14, 2nd Cross, Indiranagar', chosen: 'cod' }) }));
write('store-checkout--undeliverable', store({ title: 'Checkout', checkout: true, body: checkout({ city: 'Port Blair', state: 'Andaman and Nicobar Islands', pin: '744101', address: 'House 12, Aberdeen Bazaar', chosen: 'razorpay', undeliverable: true }) }));

/* ------------------------------------------------------------------ pay page */
const paySide = `<aside class="sf-panel sfc-pay-side" aria-label="Order details">
        <div>
          <h2>Order ORD-3B7E0A54</h2>
          ${lines}
          <dl class="sf-totals" style="margin-top:14px;padding-top:14px;border-top:1px solid var(--line)">
            <div><dt>Subtotal</dt><dd>₹5,150</dd></div>
            <div><dt>Shipping</dt><dd>₹90</dd></div>
            <div class="total"><dt>Total</dt><dd>₹5,240</dd></div>
          </dl>
        </div>
        <div>
          <h2>Delivering to</h2>
          <address class="sfc-address">Priya Nair
14, 2nd Cross, Indiranagar
Bengaluru, Karnataka 560038
+91 98450 31872</address>
        </div>
      </aside>`;

const otherMethods = `<section class="sfc-alt" aria-labelledby="alt-title">
          <h2 id="alt-title">Pay another way</h2>
          <!-- Blade: POST storefront.order.pay.switch with payment_method -->
          <form action="store-pay.html" method="get">
            <fieldset class="sfc-fieldset" style="border:0;padding:0">
              <legend class="sr-only">Other ways to pay</legend>
              <div class="sf-pay">
                <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="phonepe" checked><span class="sfc-pay-text"><strong>PhonePe</strong><span class="sfc-fine">UPI, cards and net banking with PhonePe.</span></span></label>
                <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="stripe"><span class="sfc-pay-text"><strong>Card payment</strong><span class="sfc-fine">Visa, Mastercard and American Express, through Stripe.</span></span></label>
                <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="cod"><span class="sfc-pay-text"><strong>Cash on delivery</strong><span class="sfc-fine">Pay in cash when the parcel arrives · ₹49 cash-handling fee.</span></span></label>
              </div>
            </fieldset>
            <button class="sf-btn sf-btn--ghost" type="submit">Use this way to pay</button>
          </form>
        </section>
        <div class="sfc-cancel">
          <!-- Blade: POST storefront.order.cancel -->
          <form action="store-cart.html" method="get"><button type="submit">Cancel this order</button></form>
          <p class="sfc-fine">The pieces go back on sale and nothing is charged.</p>
        </div>`;

function payPage(failed) {
  return `<div class="sf-page">
  <div class="wrap">
    <div class="sfc-paypage">
      <div class="sfc-paybox">
        <!-- Blade: data-razorpay holds $razorpay as JSON (data-autoopen while the payment is new); storefront-checkout.js loads Checkout.js and opens it. -->
        <h1 class="display">${failed ? 'Payment didn’t go through' : 'Pay for your order'}</h1>
        ${failed ? `<div class="sf-alert sf-alert--bad" role="alert"><p><strong>Razorpay:</strong> Your bank declined the payment.</p><p>Your order ORD-3B7E0A54 is still saved. Try again, or pay another way below.</p></div>` : `<p class="sfc-paybox__lead">Your order <strong>ORD-3B7E0A54</strong> is saved. Pay <strong>₹5,240</strong> with Razorpay to confirm it.</p>`}
        <div class="sfc-paynow">
          <button class="sf-btn" type="button" data-rzp-open>${failed ? 'Try again · ₹5,240' : 'Pay ₹5,240'}</button>
          <p class="sfc-fine">Razorpay opens in a secure window on this page: UPI, cards, netbanking or wallets. We hold the pieces for you for 60 minutes.</p>
          <p class="sf-alert sfc-paystatus" aria-live="polite" data-rzp-status></p>
        </div>
        <form method="post" action="store-confirmation.html" data-rzp-form hidden>
          <input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_signature">
        </form>
        ${otherMethods}
      </div>
      ${paySide}
    </div>
  </div>
${failed ? '' : `
  <div class="sfc-state"><div class="wrap"><p>State: the Razorpay window was closed</p></div></div>
  <div class="wrap sfc-state-body">
    <div class="sfc-paynow">
      <button class="sf-btn" type="button">Pay ₹5,240</button>
      <p class="sf-alert">The payment window is closed and nothing was charged. Your order is saved: press Pay when you are ready, or choose another way to pay.</p>
    </div>
  </div>

  <div class="sfc-state"><div class="wrap"><p>State: Stripe or PhonePe (the button takes the shopper to the gateway)</p></div></div>
  <div class="wrap sfc-state-body">
    <div class="sfc-paybox">
      <p class="sfc-paybox__lead">Your order <strong>ORD-3B7E0A54</strong> is saved. Pay <strong>₹5,240</strong> with PhonePe to confirm it.</p>
      <!-- Blade: POST $redirectUrl (storefront.order.pay.start) -->
      <form class="sfc-paynow" action="store-pay.html" method="get">
        <button class="sf-btn" type="submit">Pay ₹5,240 with PhonePe</button>
        <p class="sfc-fine">You go to PhonePe to pay with UPI, then come back here.</p>
      </form>
    </div>
  </div>`}
</div>`;
}
write('store-pay', store({ title: 'Pay for your order', body: payPage(false), cart: 0 }));
write('store-pay--failed', store({ title: 'Payment didn’t go through', body: payPage(true), cart: 0 }));

/* ------------------------------------------------------------------ order detail with tracking */
const trackingBody = `<div class="sf-page" style="padding-top:clamp(8px,2vw,20px)">
  <div class="wrap">
    <nav aria-label="Breadcrumb"><ol class="sf-crumbs sfc-crumbs"><li><a href="store-account.html">Account</a></li><li><a href="store-orders.html">Orders</a></li><li><span aria-current="page">ORD-3B7E0A54</span></li></ol></nav>
    <div class="sfc-od-head">
      <h1 class="display">Order ORD-3B7E0A54</h1>
      <div class="sfc-actions"><span class="sf-status">Shipped</span><span class="muted">Placed 3 Dec 2026, 6:05 PM</span></div>
    </div>
    <div class="sf-two">
      <div class="sfc-stack">
        <section class="sf-panel" aria-labelledby="track-title">
          <h2 id="track-title">Tracking</h2>
          <div class="sfc-parcel">
            <dl>
              <dt>Courier</dt><dd>Delhivery</dd>
              <dt>Tracking number</dt><dd>14902283612</dd>
              <dt>Delivery</dt><dd>3–6 working days</dd>
            </dl>
            <a class="sf-btn sf-btn--ghost" href="https://www.delhivery.com/track/package/14902283612" target="_blank" rel="noopener noreferrer">Track parcel ${sfsvg('external')}<span class="sr-only"> on Delhivery (opens in a new tab)</span></a>
          </div>
          <ol class="sf-track sfc-track">
            <li class="is-done"><div><strong>Placed</strong><span>3 Dec 2026, 6:05 PM</span></div></li>
            <li class="is-done"><div><strong>Confirmed</strong><p>Payment received (Razorpay)</p><span>3 Dec 2026, 6:06 PM</span></div></li>
            <li class="is-done"><div><strong>Processing</strong><p>Packing today</p><span>4 Dec 2026, 9:30 AM</span></div></li>
            <li class="is-done is-current" aria-current="step"><div><strong>Shipped</strong><p>Sent with Delhivery, tracking number 14902283612</p><span>4 Dec 2026, 5:40 PM</span></div></li>
            <li><div><strong>Out for delivery</strong><span>Not yet</span></div></li>
            <li><div><strong>Delivered</strong><span>Not yet</span></div></li>
          </ol>
        </section>
        <section class="sf-panel" aria-labelledby="items-title">
          <h2 id="items-title">Items</h2>
          <ul class="sf-lines" role="list">
            <li class="sf-line">
              <div class="sf-line__img"><img src="../../public/images/demo/png/dupatta-ivory.png" alt="" width="176" height="176"></div>
              <div><div class="sf-line__top"><h3><a href="store-editorial-product.html">Chanderi dupatta with zari stripes</a></h3><span class="num">₹2,450</span></div><p class="sf-line__meta sfc-variant">Ivory</p><p class="sf-line__meta">Qty 1 × ₹2,450</p></div>
            </li>
            <li class="sf-line">
              <div class="sf-line__img"><img src="../../public/images/demo/png/cushion-indigo.png" alt="" width="176" height="176"></div>
              <div><div class="sf-line__top"><h3><a href="store-editorial-product.html">Block-printed cushion cover</a></h3><span class="num">₹2,700</span></div><p class="sf-line__meta sfc-variant">Indigo / 50 × 50 cm</p><p class="sf-line__meta">Qty 2 × ₹1,350</p></div>
            </li>
          </ul>
          <dl class="sf-totals" style="margin-top:18px;padding-top:18px;border-top:1px solid var(--line)">
            <div><dt>Subtotal</dt><dd>₹5,150</dd></div>
            <div><dt>Shipping</dt><dd>₹90</dd></div>
            <div class="total"><dt>Total</dt><dd>₹5,240</dd></div>
          </dl>
          <p class="sfc-fine" style="margin-top:16px">You can review these pieces once the order is delivered.</p>
        </section>
      </div>

      <div class="sfc-stack">
        <section class="sf-panel" aria-labelledby="pay-title">
          <div class="sfc-panel-head"><h2 id="pay-title">Payment</h2><span class="sf-status sf-status--ok">Paid</span></div>
          <p>Paid with Razorpay on 3 Dec 2026.</p>
          <p class="sfc-fine sfc-ref" style="margin-top:6px">Reference pay_Nq8LzT0yQ8wZ</p>
        </section>
        <section class="sf-panel" aria-labelledby="addr-title">
          <h2 id="addr-title">Delivering to</h2>
          <address class="sfc-address">Priya Nair
14, 2nd Cross, Indiranagar
Bengaluru, Karnataka 560038
+91 98450 31872</address>
        </section>
      </div>
    </div>
  </div>

  <div class="sfc-state"><div class="wrap"><p>State: not shipped yet</p></div></div>
  <div class="wrap sfc-state-body">
    <section class="sf-panel" style="max-width:760px" aria-label="Tracking, not shipped yet">
      <div class="sfc-parcel sfc-parcel--wait"><p>Varnam Handlooms usually delivers in <strong>3–6 working days</strong>. The courier and tracking number show here once your parcel leaves.</p></div>
    </section>
  </div>

  <div class="sfc-state"><div class="wrap"><p>State: online order not paid yet</p></div></div>
  <div class="wrap sfc-state-body">
    <section class="sf-panel" style="max-width:420px" aria-label="Payment, not paid yet">
      <div class="sfc-panel-head"><h3 style="font:600 18px/1.3 var(--font-text)">Payment</h3><span class="sf-status sf-status--warn">Unpaid</span></div>
      <p>Razorpay. We hold the pieces for 60 minutes after you order.</p>
      <a class="sf-btn sfc-paylink" href="store-pay.html">Pay ₹5,240</a>
    </section>
  </div>
</div>`;
write('store-order-detail--tracking', store({ title: 'Order ORD-3B7E0A54', body: trackingBody, cart: 0 }));
