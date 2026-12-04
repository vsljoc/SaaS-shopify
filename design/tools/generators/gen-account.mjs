// Generates the shopper-account design pages (design/notes/ACCOUNT.md) into design/pages/.
// Run: node gen-account.mjs C:/xampp/htdocs/SaaS-shopify/design/pages
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';

const OUT = process.argv[2];
if (!OUT) { console.error('usage: node gen-account.mjs <design/pages dir>'); process.exit(1); }

const BRAND = 'Varnam Handlooms';
const ME = { name: 'Priya Nair', email: 'priya.nair@mailbox.in', phone: '+91 98450 31872' };
const ADDR = [
  { id: 41, key: 'home', label: 'Home', isDefault: true, name: 'Priya Nair', phone: '+91 98450 31872', line1: 'Flat 3B, Sunflower Apartments, Lane 6', line2: 'Koregaon Park', city: 'Pune', state: 'Maharashtra', pin: '411001' },
  { id: 42, key: 'work', label: 'Work', isDefault: false, name: 'Priya Nair', phone: '+91 98450 31872', line1: '702, Panchshil Tech Park, Airport Road', line2: 'Yerawada', city: 'Pune', state: 'Maharashtra', pin: '411006' },
  { id: 43, key: 'other', label: 'Mom’s place', isDefault: false, name: 'Lakshmi Nair', phone: '+91 94470 52318', line1: 'TC 15/1123, Sreevihar, Sasthamangalam', line2: 'Near Pipeline Road', city: 'Thiruvananthapuram', state: 'Kerala', pin: '695010' },
];
const STATES = ['Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh', 'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal'];
const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

const page = ({ title, body, cart = 0, checkout = false }) => `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${title} · ${BRAND}</title>
<meta name="robots" content="noindex">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,400;0,9..144,500;1,9..144,400&family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../resources/css/storefront.css">
<script defer src="../../resources/js/storefront.js"></script>${checkout ? '\n<script defer src="../../resources/js/storefront-checkout.js"></script>' : ''}
</head>
<body data-template="ecommerce-editorial-boutique" style="--accent:#623044">
<a class="skip-link" href="#main">Skip to content</a>
<div class="sf-announce">Free shipping on orders over ₹7,500 · Handwoven in Chanderi, Varanasi and Maheshwar</div>
<header class="sf-header sf-header--centered">
  <div class="wrap">
    <button class="sf-icon sf-menu-btn" type="button" data-sf-open="sf-menu" aria-expanded="false" aria-controls="sf-menu" aria-label="Open menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
    <a class="sf-brand" href="store-editorial-home.html"><span>${BRAND}</span></a>
    <nav class="sf-nav" aria-label="Main"><a href="store-listing.html">Vastra</a><a href="store-listing.html">Aangan</a><a href="store-listing.html">New arrivals</a><a href="store-listing.html">Wedding edit</a></nav>
    <div class="sf-tools">
      <a class="sf-icon" href="store-editorial-home--search.html" aria-label="Search products"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg></a>
      <a class="sf-icon" href="store-account.html" aria-label="Your account"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg></a>
      <a class="sf-icon" href="store-cart.html" aria-label="${cart ? `Cart, ${cart} items` : 'Cart, empty'}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l-1.2 12H6.2z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/></svg>${cart ? `<span class="badge">${cart}</span>` : ''}</a>
    </div>
  </div>
</header>
<div class="sf-drawer" id="sf-menu" hidden>
  <div class="sf-drawer__scrim" data-sf-close></div>
  <div class="sf-drawer__panel" role="dialog" aria-modal="true" aria-label="Menu">
    <div class="sf-drawer__head"><strong>${BRAND}</strong><button class="sf-icon" type="button" data-sf-close aria-label="Close menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
    <nav aria-label="Mobile"><a href="store-listing.html">Vastra</a><a href="store-listing.html">Aangan</a><a href="store-listing.html">New arrivals</a><a href="store-listing.html">Wedding edit</a><a href="store-account.html">Account</a><a href="store-cart.html">${cart ? `Cart (${cart})` : 'Cart'}</a></nav>
  </div>
</div>

<main id="main">
${body}
</main>

<footer class="sf-footer">
  <div class="wrap">
    <div><p class="sf-footer__brand">${BRAND}</p><p class="sf-footer__meta" style="margin-top:10px">Handloom sarees and home cloth from weavers in Chanderi, Varanasi and Maheshwar.</p></div>
    <nav aria-label="Footer"><a href="store-listing.html">Vastra</a><a href="store-listing.html">Aangan</a><a href="store-account.html">Account</a><span class="sf-footer__meta">Made with Studio</span></nav>
  </div>
</footer>
</body>
</html>
`;

const state = (label, inner) => `
  <div class="sfc-state"><div class="wrap"><p>State: ${label}</p></div></div>
  <div class="wrap sfc-state-body">
${inner}
  </div>`;

const nav = (current) => `<nav class="sf-account__nav sfc-account-nav" aria-label="Account">
        <a href="store-account.html"${current === 'account' ? ' aria-current="page"' : ''}>Overview</a>
        <a href="store-orders.html"${current === 'orders' ? ' aria-current="page"' : ''}>Orders</a>
        <a href="store-account-addresses.html"${current === 'addresses' ? ' aria-current="page"' : ''}>Addresses</a>
        <a href="store-account-settings.html"${current === 'settings' ? ' aria-current="page"' : ''}>Settings</a>
        <form action="store-editorial-home.html" method="get" data-backend="POST /account/logout"><button type="submit">Sign out</button></form>
      </nav>`;

const accountPage = ({ title, current, content }) => `<div class="sf-page">
  <div class="wrap">
    <h1 class="sf-page__title display">${title}</h1>
    <div class="sf-account">
      ${nav(current)}
${content}
    </div>
  </div>`;

/* ---------- Overview ---------- */
const overview = page({
  title: 'Your account',
  body: `${accountPage({
    title: 'Your account', current: 'account', content: `      <div class="sfc-stack">
        <section class="sf-panel" aria-labelledby="recent-title">
          <div class="sfc-panel-head"><h2 id="recent-title">Recent orders</h2><a class="sf-link" href="store-orders.html">All orders</a></div>
          <table class="sf-table sfc-table">
            <caption class="sr-only">Your most recent orders</caption>
            <thead><tr><th scope="col">Order</th><th scope="col">Placed</th><th scope="col">Status</th><th scope="col" class="r">Total</th></tr></thead>
            <tbody>
              <tr><td><a href="store-order-detail--tracking.html">ORD-3B7E0A54</a></td><td data-label="Placed">3 Dec 2026</td><td data-label="Status"><span class="sf-status">Shipped</span></td><td class="r" data-label="Total">₹5,240</td></tr>
              <tr><td><a href="store-order-detail.html">ORD-A70F3C95</a></td><td data-label="Placed">12 Nov 2026</td><td data-label="Status"><span class="sf-status sf-status--ok">Delivered</span></td><td class="r" data-label="Total">₹8,900</td></tr>
              <tr><td><a href="store-order-detail.html">ORD-C18E6B20</a></td><td data-label="Placed">21 Oct 2026</td><td data-label="Status"><span class="sf-status sf-status--ok">Delivered</span></td><td class="r" data-label="Total">₹1,440</td></tr>
            </tbody>
          </table>
        </section>

        <div class="sfc-cols">
          <section class="sf-panel" aria-labelledby="profile-title">
            <div class="sfc-panel-head"><h2 id="profile-title">Profile</h2><a class="sf-link" href="store-account-settings.html">Edit<span class="sr-only"> profile</span></a></div>
            <dl class="sf-notes">
              <div><dt>Name</dt><dd>${ME.name}</dd></div>
              <div><dt>Email</dt><dd class="sfc-wrap-any">${ME.email}</dd></div>
              <div><dt>Phone</dt><dd>${ME.phone}</dd></div>
              <div><dt>Member since</dt><dd>Sep 2026</dd></div>
            </dl>
          </section>
          <section class="sf-panel" aria-labelledby="address-title">
            <div class="sfc-panel-head"><h2 id="address-title">Addresses</h2><a class="sf-link" href="store-account-addresses.html">Manage<span class="sr-only"> addresses</span></a></div>
            <p class="sfc-addr-sum__label"><strong>Home</strong> <span class="sf-status">Default</span></p>
            <address class="sfc-address">${ADDR[0].name}<br>${ADDR[0].line1}<br>${ADDR[0].line2}<br>${ADDR[0].city}, ${ADDR[0].state} ${ADDR[0].pin}</address>
            <p class="sfc-fine sfc-addr-sum__note">3 saved addresses. Choose one at checkout.</p>
          </section>
        </div>
      </div>`,
  })}
${state('after a password reset (signed in, flash message)', `    <div class="sfc-stack" style="max-width:820px">
      <p class="sf-alert sf-alert--ok" role="status">Your password was changed and you are signed in.</p>
    </div>`)}
${state('new account (no orders, no phone, no saved address)', `    <div class="sfc-stack" style="max-width:820px">
      <section class="sf-panel" aria-labelledby="recent-title-2">
        <h2 id="recent-title-2">Recent orders</h2>
        <p class="muted">No orders yet. When you place one, it shows up here with its delivery progress.</p>
        <a class="sf-link sfc-continue" href="store-editorial-home.html#shop">Start shopping</a>
      </section>
      <div class="sfc-cols">
        <section class="sf-panel" aria-labelledby="profile-title-2">
          <div class="sfc-panel-head"><h2 id="profile-title-2">Profile</h2><a class="sf-link" href="store-account-settings.html">Edit<span class="sr-only"> profile</span></a></div>
          <dl class="sf-notes">
            <div><dt>Name</dt><dd>Arjun Rao</dd></div>
            <div><dt>Email</dt><dd class="sfc-wrap-any">arjun.rao@fastmail.in</dd></div>
            <div><dt>Phone</dt><dd><span class="sfc-dash" aria-label="Not given">—</span></dd></div>
            <div><dt>Member since</dt><dd>Dec 2026</dd></div>
          </dl>
        </section>
        <section class="sf-panel" aria-labelledby="address-title-2">
          <div class="sfc-panel-head"><h2 id="address-title-2">Addresses</h2></div>
          <p class="muted">No saved addresses yet. Add one now, or tick "Save this address" at checkout.</p>
          <a class="sf-link sfc-continue" href="store-account-address-form.html">Add an address</a>
        </section>
      </div>
    </div>`)}
</div>`,
});

/* ---------- Addresses ---------- */
const addressCard = (a, count = 3) => {
  const pop = `delete-${a.id}`;
  return `          <li>
            <article class="sf-panel sfc-addr${a.isDefault ? ' sfc-addr--default' : ''}" aria-labelledby="addr-${a.id}">
              <div class="sfc-addr__head">
                <h2 id="addr-${a.id}">${a.label}</h2>${a.isDefault ? '\n                <span class="sf-status">Default</span>' : ''}
              </div>
              <div class="sfc-addr__body">
                <p class="sfc-addr__name">${a.name}</p>
                <address class="sfc-address">${a.line1}<br>${a.line2}<br>${a.city}, ${a.state} ${a.pin}</address>
                <p class="sfc-addr__phone"><span class="sr-only">Phone </span>${a.phone}</p>
              </div>
              <div class="sfc-addr__actions">
                <a class="sfc-textbtn" href="store-account-address-form.html">Edit<span class="sr-only"> ${a.label}</span></a>${a.isDefault ? '' : `
                <form action="store-account-addresses.html" method="get" data-backend="POST /account/addresses/${a.id}/default"><button class="sfc-textbtn" type="submit">Make default<span class="sr-only">: ${a.label}</span></button></form>`}
                <button class="sfc-textbtn sfc-textbtn--bad" type="button" popovertarget="${pop}">Delete<span class="sr-only"> ${a.label}</span></button>
                <div class="sfc-pop" id="${pop}" popover role="dialog" aria-labelledby="${pop}-title">
                  <h3 id="${pop}-title">Delete “${a.label}”?</h3>
                  <p>${a.line1}, ${a.city} is removed from your saved addresses. Orders already sent there keep their delivery details.</p>${a.isDefault && count > 1 ? '\n                  <p>The address you saved or changed most recently becomes your default.</p>' : ''}
                  <div class="sfc-pop__actions">
                    <form action="store-account-addresses.html" method="get" data-backend="DELETE /account/addresses/${a.id}"><button class="sf-btn sfc-btn-bad" type="submit">Delete address</button></form>
                    <button class="sf-btn sf-btn--ghost" type="button" popovertarget="${pop}" popovertargetaction="hide">Keep it</button>
                  </div>
                </div>
              </div>
            </article>
          </li>`;
};

const addresses = page({
  title: 'Your addresses',
  body: `${accountPage({
    title: 'Your addresses', current: 'addresses', content: `      <div class="sfc-stack">
        <p class="sf-alert sf-alert--ok" role="status">Address saved.</p>
        <div class="sfc-addr-bar">
          <p class="sfc-fine">3 of 20 saved. Your default is filled in at checkout, and you can pick any other there.</p>
          <a class="sf-btn" href="store-account-address-form.html">Add an address</a>
        </div>
        <ul class="sfc-addrs" role="list">
${ADDR.map((a) => addressCard(a)).join('\n')}
        </ul>
      </div>`,
  })}
${state('Delete pressed on “Mom’s place” (a dialog over the page; Esc or Keep it closes it)', `    <div style="display:grid;place-items:center;padding:clamp(24px,5vw,56px) 0;background:rgba(0,0,0,.4);border-radius:var(--radius)">
      <div class="sfc-pop" role="dialog" aria-labelledby="pop-demo-title" style="display:block;margin:0">
        <h3 id="pop-demo-title">Delete “Mom’s place”?</h3>
        <p>TC 15/1123, Sreevihar, Sasthamangalam, Thiruvananthapuram is removed from your saved addresses. Orders already sent there keep their delivery details.</p>
        <div class="sfc-pop__actions">
          <button class="sf-btn sfc-btn-bad" type="button">Delete address</button>
          <button class="sf-btn sf-btn--ghost" type="button">Keep it</button>
        </div>
      </div>
    </div>`)}
${state('20 addresses saved, the most a shopper can keep', `    <div class="sfc-stack" style="max-width:980px">
      <div class="sfc-addr-bar">
        <p class="sfc-fine">You have saved 20 addresses, the most you can keep. Delete one you no longer use to add another.</p>
      </div>
    </div>`)}
</div>`,
});

const addressesEmpty = page({
  title: 'Your addresses',
  body: `${accountPage({
    title: 'Your addresses', current: 'addresses', content: `      <div class="sfc-stack">
        <div class="sf-empty sfc-empty">
          <h2>No saved addresses yet</h2>
          <p>Save the places you send parcels to, like home, work or family, and pick one at checkout instead of typing it again.</p>
          <a class="sf-btn sfc-empty-action" href="store-account-address-form.html">Add an address</a>
        </div>
      </div>`,
  })}
</div>`,
});

/* ---------- Address form ---------- */
const stateSelect = (id, chosen, invalid) => `<select class="sf-select sfc-select" id="${id}" name="state" autocomplete="address-level1" required${invalid ? ` aria-invalid="true" aria-describedby="${id}-error"` : ''}><option value="">Choose a state</option>${STATES.map((s) => `<option${s === chosen ? ' selected' : ''}>${s}</option>`).join('')}</select>`;

const addressForm = ({ v, errors = {}, editing = false, defaultNote = null, idp = '' }) => {
  const e = (f) => errors[f];
  const inv = (f) => (e(f) ? ' aria-invalid="true"' : '');
  const desc = (f, hint) => [e(f) ? `${idp}${f}-error` : '', hint ? `${idp}${hint}` : ''].filter(Boolean).join(' ');
  const err = (f) => (e(f) ? `\n              <p class="sf-error" id="${idp}${f}-error">${e(f)}</p>` : '');
  const keys = Object.keys(errors);
  const summary = keys.length ? `
            <div class="sf-alert sf-alert--bad sfc-errors" id="${idp}error-summary" role="alert" tabindex="-1" aria-labelledby="${idp}error-title">
              <h2 id="${idp}error-title">Check ${keys.length} ${keys.length === 1 ? 'field' : 'fields'} to save this address</h2>
              <ul>
                ${keys.map((k) => `<li><a href="#${idp}${k === 'label' ? 'label-home' : k}">${errors[k]}</a></li>`).join('\n                ')}
              </ul>
            </div>
` : '';
  const radio = (k, t, first) => `<label><input type="radio" id="${idp}label-${k}" name="label" value="${k}"${v.label === k ? ' checked' : ''}${first ? ' required' : ''}> <span>${t}</span></label>`;
  return `          <form class="sf-panel sfc-form sfc-acct-form" action="store-account-addresses.html" method="get" data-backend="${editing ? 'PUT /account/addresses/43' : 'POST /account/addresses'}" novalidate>${summary}
            <fieldset class="sfc-choice-set">
              <legend>Label</legend>
              <div class="sfc-choices">
                ${radio('home', 'Home', true)}
                ${radio('work', 'Work')}
                ${radio('other', 'Other')}
              </div>
            </fieldset>

            <div class="sf-field sfc-label-other">
              <label class="sf-label" for="${idp}label_other">Name for this address</label>
              <input class="sf-input" id="${idp}label_other" name="label_other" type="text" maxlength="40" autocomplete="off" value="${esc(v.labelOther || '')}"${inv('label_other')} aria-describedby="${desc('label_other', 'label_other-hint')}">${err('label_other')}
              <p class="sf-hint" id="${idp}label_other-hint">For example, Mom’s place. Up to 40 characters.</p>
            </div>

            <div class="sf-fields">
              <div>
                <label class="sf-label" for="${idp}name">Full name</label>
                <input class="sf-input" id="${idp}name" name="name" type="text" autocomplete="name" maxlength="120" required value="${esc(v.name)}"${inv('name')} aria-describedby="${desc('name', 'name-hint')}">${err('name')}
                <p class="sf-hint" id="${idp}name-hint">Who receives the parcel.</p>
              </div>
              <div>
                <label class="sf-label" for="${idp}phone">Phone</label>
                <input class="sf-input" id="${idp}phone" name="phone" type="tel" autocomplete="tel" maxlength="20" required value="${esc(v.phone)}"${inv('phone')} aria-describedby="${desc('phone', 'phone-hint')}">${err('phone')}
                <p class="sf-hint" id="${idp}phone-hint">For the courier, on the day of delivery.</p>
              </div>
            </div>

            <div class="sf-field">
              <label class="sf-label" for="${idp}line_1">Address</label>
              <input class="sf-input" id="${idp}line_1" name="line_1" type="text" autocomplete="address-line1" maxlength="255" required value="${esc(v.line1)}"${inv('line_1')} aria-describedby="${desc('line_1', 'line_1-hint')}">${err('line_1')}
              <p class="sf-hint" id="${idp}line_1-hint">House or flat number, building and street.</p>
            </div>
            <div class="sf-field">
              <label class="sf-label" for="${idp}line_2">Area or landmark <span class="sfc-optional">(optional)</span></label>
              <input class="sf-input" id="${idp}line_2" name="line_2" type="text" autocomplete="address-line2" maxlength="255" value="${esc(v.line2)}">
            </div>

            <div class="sf-fields">
              <div>
                <label class="sf-label" for="${idp}city">City</label>
                <input class="sf-input" id="${idp}city" name="city" type="text" autocomplete="address-level2" maxlength="100" required value="${esc(v.city)}"${inv('city')}>${err('city')}
              </div>
              <div>
                <label class="sf-label" for="${idp}state">State</label>
                ${stateSelect(`${idp}state`, v.state, !!e('state'))}${err('state')}
              </div>
            </div>

            <div class="sf-field">
              <label class="sf-label" for="${idp}postal_code">PIN code</label>
              <input class="sf-input sfc-postal" id="${idp}postal_code" name="postal_code" type="text" inputmode="numeric" autocomplete="postal-code" maxlength="7" pattern="[0-9 ]{6,7}" required value="${esc(v.pin)}"${inv('postal_code')} aria-describedby="${desc('postal_code', 'postal_code-hint')}">${err('postal_code')}
              <p class="sf-hint" id="${idp}postal_code-hint">6 digits.</p>
            </div>
${defaultNote ? `
            <p class="sfc-default-note">${defaultNote}</p>
` : `
            <div class="sf-field">
              <label class="sf-check" for="${idp}is_default"><input type="checkbox" id="${idp}is_default" name="is_default" value="1"${v.isDefault ? ' checked' : ''} aria-describedby="${idp}is_default-hint"> <span>Make this my default address</span></label>
              <p class="sf-hint sfc-check-hint" id="${idp}is_default-hint">The default is filled in for you at checkout.</p>
            </div>
`}
            <div class="sfc-form-actions">
              <button class="sf-btn" type="submit">Save address</button>
              <a class="sf-link" href="store-account-addresses.html">Cancel</a>
            </div>
          </form>`;
};

const newValues = { label: 'home', labelOther: '', name: ME.name, phone: ME.phone, line1: '', line2: '', city: '', state: '', pin: '' };
const mom = ADDR[2];
const momValues = { label: 'other', labelOther: mom.label, name: mom.name, phone: mom.phone, line1: mom.line1, line2: mom.line2, city: mom.city, state: mom.state, pin: mom.pin };

const addressFormPage = page({
  title: 'Add an address',
  body: `${accountPage({
    title: 'Add an address', current: 'addresses', content: `      <div class="sfc-stack sfc-narrow">
${addressForm({ v: newValues })}
      </div>`,
  })}
${state('Edit address: “Mom’s place”, label Other with its own name', `    <div class="sfc-stack sfc-narrow">
${addressForm({ v: momValues, editing: true, idp: 'e-' })}
    </div>`)}
${state('the first address (it becomes the default), or editing the default', `    <div class="sfc-stack sfc-narrow">
      <p class="sfc-default-note">Your first address becomes your default. It is filled in for you at checkout.</p>
      <p class="sfc-default-note">This is your default address. To change that, make another address the default.</p>
    </div>`)}
</div>`,
});

const errValues = { label: 'other', labelOther: '', name: mom.name, phone: mom.phone, line1: mom.line1, line2: mom.line2, city: mom.city, state: '', pin: '69501' };
const addressFormErrors = page({
  title: 'Add an address',
  body: `${accountPage({
    title: 'Add an address', current: 'addresses', content: `      <div class="sfc-stack sfc-narrow">
${addressForm({ v: errValues, errors: { label_other: 'Give this address a name, like "Mom\'s place".', state: 'Choose a state from the list.', postal_code: 'Enter a 6-digit PIN code.' } })}
      </div>`,
  })}
${state('20 addresses saved already (the error comes back on the address line)', `    <div class="sfc-stack sfc-narrow">
      <div class="sf-alert sf-alert--bad sfc-errors" role="alert" aria-labelledby="full-title">
        <h2 id="full-title">Check 1 field to save this address</h2>
        <ul><li><a href="#line_1">You can save up to 20 addresses. Delete one you no longer use first.</a></li></ul>
      </div>
    </div>`)}
</div>
<script>document.getElementById('error-summary')?.focus();</script>`,
});

/* ---------- Settings ---------- */
const summaryBox = (form, verb, errs) => {
  const keys = Object.keys(errs);
  if (!keys.length) return '';
  return `
            <div class="sf-alert sf-alert--bad sfc-errors" id="${form}-error-summary" role="alert" tabindex="-1" aria-labelledby="${form}-error-title">
              <h3 id="${form}-error-title">Check ${keys.length} ${keys.length === 1 ? 'field' : 'fields'} to ${verb}</h3>
              <ul>
                ${keys.map((k) => `<li><a href="#${form}-${k}">${errs[k]}</a></li>`).join('\n                ')}
              </ul>
            </div>`;
};
const fieldErr = (form, errs, f) => (errs[f] ? `\n              <p class="sf-error" id="${form}-${f}-error">${errs[f]}</p>` : '');
const invd = (errs, f) => (errs[f] ? ' aria-invalid="true"' : '');
const descr = (form, errs, f, hint) => [errs[f] ? `${form}-${f}-error` : '', hint || ''].filter(Boolean).join(' ');

const profilePanel = ({ errs = {}, marketing = true } = {}) => `        <section class="sf-panel sfc-setting" id="profile" aria-labelledby="profile-title">
          <div class="sfc-setting__intro">
            <h2 id="profile-title">Profile</h2>
            <p>Your name and phone fill in the delivery details at checkout.</p>
          </div>
          <form class="sfc-form" action="store-account-settings.html" method="get" data-backend="PUT /account/settings/profile" novalidate>${summaryBox('profile', 'save your profile', errs)}
            <div class="sf-field">
              <label class="sf-label" for="profile-name">Full name</label>
              <input class="sf-input" id="profile-name" name="name" type="text" autocomplete="name" maxlength="120" required value="${ME.name}"${invd(errs, 'name')}>${fieldErr('profile', errs, 'name')}
            </div>
            <div class="sf-field">
              <label class="sf-label" for="profile-phone">Phone <span class="sfc-optional">(optional)</span></label>
              <input class="sf-input" id="profile-phone" name="phone" type="tel" autocomplete="tel" maxlength="20" value="${ME.phone}"${invd(errs, 'phone')} aria-describedby="${descr('profile', errs, 'phone', 'profile-phone-hint')}">${fieldErr('profile', errs, 'phone')}
              <p class="sf-hint" id="profile-phone-hint">For questions about your orders.</p>
            </div>
            <div class="sf-field">
              <label class="sfc-switch" for="profile-marketing">
                <span class="sfc-switch__text"><strong>Store news by email</strong><span class="sfc-fine" id="profile-marketing-hint">New arrivals and offers from ${BRAND}. Order updates come either way.</span></span>
                <input type="checkbox" role="switch" id="profile-marketing" name="marketing_opt_in" value="1"${marketing ? ' checked' : ''} aria-describedby="profile-marketing-hint">
              </label>
            </div>
            <button class="sf-btn" type="submit">Save profile</button>
          </form>
        </section>`;

const emailPanel = ({ errs = {}, value = '' } = {}) => `        <section class="sf-panel sfc-setting" id="email" aria-labelledby="email-title">
          <div class="sfc-setting__intro">
            <h2 id="email-title">Email</h2>
            <p>You sign in with <strong class="sfc-wrap-any">${ME.email}</strong>. Order updates go there too.</p>
          </div>
          <form class="sfc-form" action="store-account-settings.html" method="get" data-backend="PUT /account/settings/email" novalidate>${summaryBox('email', 'change your email', errs)}
            <div class="sf-field">
              <label class="sf-label" for="email-email">New email</label>
              <input class="sf-input" id="email-email" name="email" type="email" autocomplete="email" maxlength="254" required value="${value}"${invd(errs, 'email')}${errs.email ? ' aria-describedby="email-email-error"' : ''}>${fieldErr('email', errs, 'email')}
            </div>
            <div class="sf-field">
              <label class="sf-label" for="email-current_password">Current password</label>
              <input class="sf-input" id="email-current_password" name="current_password" type="password" autocomplete="current-password" required${invd(errs, 'current_password')} aria-describedby="${descr('email', errs, 'current_password', 'email-current_password-hint')}">${fieldErr('email', errs, 'current_password')}
              <p class="sf-hint" id="email-current_password-hint">To check it’s you.</p>
            </div>
            <button class="sf-btn sf-btn--ghost" type="submit">Change email</button>
          </form>
        </section>`;

const passwordPanel = ({ errs = {} } = {}) => `        <section class="sf-panel sfc-setting" id="password" aria-labelledby="password-title">
          <div class="sfc-setting__intro">
            <h2 id="password-title">Password</h2>
            <p>Changing it signs you out on your other devices. This one stays signed in.</p>
          </div>
          <form class="sfc-form" action="store-account-settings.html" method="get" data-backend="PUT /account/settings/password" novalidate>
            <input type="email" autocomplete="username" value="${ME.email}" readonly hidden>${summaryBox('password', 'change your password', errs)}
            <div class="sf-field">
              <label class="sf-label" for="password-current_password">Current password</label>
              <input class="sf-input" id="password-current_password" name="current_password" type="password" autocomplete="current-password" required${invd(errs, 'current_password')}${errs.current_password ? ' aria-describedby="password-current_password-error"' : ''}>${fieldErr('password', errs, 'current_password')}
            </div>
            <div class="sf-field">
              <label class="sf-label" for="password-password">New password</label>
              <input class="sf-input" id="password-password" name="password" type="password" autocomplete="new-password" minlength="8" required${invd(errs, 'password')} aria-describedby="${descr('password', errs, 'password', 'password-rules')}">${fieldErr('password', errs, 'password')}
              <ul class="sfc-rules" id="password-rules">
                <li>At least 8 characters</li>
                <li>Not your email address</li>
                <li>Different from your current password</li>
              </ul>
            </div>
            <div class="sf-field">
              <label class="sf-label" for="password-password_confirmation">Type the new password again</label>
              <input class="sf-input" id="password-password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
            </div>
            <button class="sf-btn sf-btn--ghost" type="submit">Change password</button>
          </form>
        </section>`;

const deletePanel = ({ errs = {} } = {}) => `        <section class="sf-panel sfc-setting sfc-danger" id="delete" aria-labelledby="delete-title">
          <div class="sfc-setting__intro">
            <h2 id="delete-title">Delete account</h2>
            <p>What happens when you delete it:</p>
            <ul class="sfc-consequences">
              <li>Your name, email, phone and saved addresses are removed.</li>
              <li>Your orders stay with ${BRAND} for its records.</li>
              <li>You are signed out, and you can’t undo it.</li>
            </ul>
          </div>
          <form class="sfc-form" action="store-editorial-home.html" method="get" data-backend="DELETE /account" novalidate>${summaryBox('delete', 'delete your account', errs)}
            <div class="sf-field">
              <label class="sf-label" for="delete-current_password">Current password</label>
              <input class="sf-input" id="delete-current_password" name="current_password" type="password" autocomplete="current-password" required${invd(errs, 'current_password')}${errs.current_password ? ' aria-describedby="delete-current_password-error"' : ''}>${fieldErr('delete', errs, 'current_password')}
            </div>
            <div class="sf-field">
              <label class="sf-label" for="delete-confirm">Type DELETE to confirm</label>
              <input class="sf-input sfc-confirm-word" id="delete-confirm" name="confirm" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20" required${invd(errs, 'confirm')}${errs.confirm ? ' aria-describedby="delete-confirm-error"' : ''}>${fieldErr('delete', errs, 'confirm')}
            </div>
            <button class="sf-btn sfc-btn-bad" type="submit">Delete my account</button>
          </form>
        </section>`;

const settings = page({
  title: 'Account settings',
  body: `${accountPage({
    title: 'Account settings', current: 'settings', content: `      <div class="sfc-stack sfc-settings">
${profilePanel()}

${emailPanel()}

${passwordPanel()}

${deletePanel()}
      </div>`,
  })}
${state('after saving (each form returns here with a message)', `    <div class="sfc-stack" style="max-width:980px">
      <p class="sf-alert sf-alert--ok" role="status">Profile saved.</p>
      <p class="sf-alert sf-alert--ok" role="status">Email changed. Use priya.n@workmail.in to sign in from now on.</p>
      <p class="sf-alert sf-alert--ok" role="status">Password changed. You are signed out on your other devices.</p>
    </div>`)}
${state('no orders yet (what deleting keeps)', `    <div class="sfc-stack" style="max-width:980px">
      <ul class="sfc-consequences">
        <li>Your name, email, phone and saved addresses are removed.</li>
        <li>You have no orders here, so nothing else is kept.</li>
        <li>You are signed out, and you can’t undo it.</li>
      </ul>
    </div>`)}
</div>`,
});

const settingsErrors = page({
  title: 'Account settings',
  body: `${accountPage({
    title: 'Account settings', current: 'settings', content: `      <div class="sfc-stack sfc-settings">
${profilePanel()}

${emailPanel()}

${passwordPanel({ errs: { password: 'The two new passwords do not match.' } })}

${deletePanel()}
      </div>`,
  })}
${state('wrong current password (checked once the new password is valid)', `    <div class="sfc-stack" style="max-width:980px">
${passwordPanel({ errs: { current_password: 'That is not your current password.' } }).replace(/id="password/g, 'id="s2-password').replace(/for="password/g, 'for="s2-password').replace(/#password-/g, '#s2-password-').replace(/"password-(rules|current_password-error|password-error)"/g, '"s2-password-$1"')}
    </div>`)}
${state('email already used by another account', `    <div class="sfc-stack" style="max-width:980px">
${emailPanel({ errs: { email: 'Another account already uses this email address.' }, value: 'arjun.rao@fastmail.in' }).replace(/id="email/g, 'id="s3-email').replace(/for="email/g, 'for="s3-email').replace(/#email-/g, '#s3-email-').replace(/"email-(email-error|current_password-hint)"/g, '"s3-email-$1"')}
    </div>`)}
${state('delete without typing DELETE', `    <div class="sfc-stack" style="max-width:980px">
${deletePanel({ errs: { confirm: 'Type DELETE in capital letters to confirm.' } }).replace(/id="delete/g, 'id="s4-delete').replace(/for="delete/g, 'for="s4-delete').replace(/#delete-/g, '#s4-delete-').replace(/"delete-confirm-error"/g, '"s4-delete-confirm-error"')}
    </div>`)}
</div>
<script>document.getElementById('password-error-summary')?.focus();</script>`,
});

/* ---------- Forgot / reset password ---------- */
const authCard = (inner) => `<div class="wrap"><div class="sf-auth sfc-auth">
    <div class="sf-auth__card">
${inner}
    </div>
  </div></div>`;

const forgotForm = ({ sent = false, value = '', idp = '' } = {}) => `      <form class="sfc-form" action="store-forgot-password--sent.html" method="get" data-backend="POST /account/forgot-password" novalidate>
        <div class="sf-field">
          <label class="sf-label" for="${idp}email">Email</label>
          <input class="sf-input" id="${idp}email" name="email" type="email" autocomplete="email" maxlength="254" required value="${value}">
        </div>
        <button class="sf-btn sf-btn--block${sent ? ' sf-btn--ghost' : ''}" type="submit">${sent ? 'Send the link again' : 'Email me a link'}</button>
      </form>
      <p class="sfc-auth-alt">Remembered it? <a class="sf-link" href="store-login.html">Sign in</a></p>`;

const forgot = page({
  title: 'Forgot your password?',
  body: `${authCard(`      <h1 class="display">Forgot your password?</h1>
      <p>Enter the email you use here and we’ll send you a link to choose a new one.</p>
${forgotForm()}`)}
${state('email missing or mistyped', `  <div class="sf-auth sfc-auth" style="padding-top:clamp(24px,4vw,48px)"><div class="sf-auth__card">
      <form class="sfc-form" action="store-forgot-password--sent.html" method="get" novalidate>
        <div class="sf-field">
          <label class="sf-label" for="e2-email">Email</label>
          <input class="sf-input" id="e2-email" name="email" type="email" autocomplete="email" maxlength="254" required value="priya.nair@mailbox" aria-invalid="true" aria-describedby="e2-email-error">
          <p class="sf-error" id="e2-email-error">Enter the email address you signed up with.</p>
        </div>
        <button class="sf-btn sf-btn--block" type="submit">Email me a link</button>
      </form>
  </div></div>`)}`,
});

const forgotSent = page({
  title: 'Forgot your password?',
  body: authCard(`      <h1 class="display">Check your email</h1>
      <p class="sf-alert sf-alert--ok sfc-auth-status" role="status">If ${ME.email} has an account here, we have emailed a link to choose a new password. It works for 60 minutes.</p>
      <p class="sfc-fine sfc-auth-after">Nothing after a few minutes? Look in spam, or send it again.</p>
${forgotForm({ sent: true })}`),
});

const resetForm = ({ errs = {}, idp = '' } = {}) => {
  const keys = Object.keys(errs);
  return `      <form class="sfc-form" action="store-account.html" method="get" data-backend="POST /account/reset-password" novalidate>
        <input type="hidden" name="token" value="">${keys.length ? `
        <div class="sf-alert sf-alert--bad sfc-errors" id="${idp}error-summary" role="alert" tabindex="-1" aria-labelledby="${idp}error-title">
          <h2 id="${idp}error-title">Check ${keys.length} ${keys.length === 1 ? 'field' : 'fields'} to save your password</h2>
          <ul>
            ${keys.map((k) => `<li><a href="#${idp}${k}">${errs[k]}</a></li>`).join('\n            ')}
          </ul>${errs.email ? `
          <p><a class="sf-link" href="store-forgot-password.html">Ask for a new link</a></p>` : ''}
        </div>` : ''}
        <div class="sf-field">
          <label class="sf-label" for="${idp}email">Email</label>
          <input class="sf-input" id="${idp}email" name="email" type="email" autocomplete="username" maxlength="254" required value="${ME.email}"${errs.email ? ` aria-invalid="true" aria-describedby="${idp}email-error"` : ''}>${errs.email ? `
          <p class="sf-error" id="${idp}email-error">${errs.email}</p>` : ''}
        </div>
        <div class="sf-field">
          <label class="sf-label" for="${idp}password">New password</label>
          <input class="sf-input" id="${idp}password" name="password" type="password" autocomplete="new-password" minlength="8" required aria-describedby="${idp}password-rules">
          <ul class="sfc-rules" id="${idp}password-rules">
            <li>At least 8 characters</li>
            <li>Not your email address</li>
          </ul>
        </div>
        <div class="sf-field">
          <label class="sf-label" for="${idp}password_confirmation">Type it again</label>
          <input class="sf-input" id="${idp}password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
        </div>
        <button class="sf-btn sf-btn--block" type="submit">Save and sign in</button>
      </form>`;
};

const reset = page({
  title: 'Choose a new password',
  body: `${authCard(`      <h1 class="display">Choose a new password</h1>
      <p>For your account at ${BRAND}. You’re signed in once it’s saved.</p>
${resetForm()}
      <p class="sfc-auth-alt">Link not working? <a class="sf-link" href="store-forgot-password.html">Ask for a new one</a></p>`)}
${state('the link expired or was already used', `  <div class="sf-auth sfc-auth" style="padding-top:clamp(24px,4vw,48px)"><div class="sf-auth__card">
${resetForm({ errs: { email: 'This reset link has expired or was already used. Ask for a new one.' }, idp: 'x-' })}
  </div></div>`)}`,
});

/* ---------- Checkout with saved addresses ---------- */
const fillOf = (a) => ({ name: a.name, phone: a.phone, address: `${a.line1}\n${a.line2}`, city: a.city, state: a.state, postal_code: a.pin });
const json = (o) => esc(JSON.stringify(o));
const savedOpt = (a, checked) => `                <label class="sfc-saved-opt">
                  <input type="radio" name="saved_address" value="${a.id}" data-label="${a.label}" data-fill="${json(fillOf(a))}"${checked ? ' checked' : ''}>
                  <span class="sfc-saved-text">
                    <strong>${a.label}${a.isDefault ? ' <span class="sf-status">Default</span>' : ''}</strong>
                    <span class="sfc-fine">${a.name} · ${a.line1}, ${a.city} ${a.pin}</span>
                  </span>
                </label>`;
const picker = (chosen, name = 'saved_address') => `            <fieldset class="sfc-deliver-to" data-saved-addresses data-own="${json({ name: ME.name, phone: ME.phone })}">
              <legend class="sf-label">Deliver to</legend>
              <div class="sfc-saved">
${ADDR.map((a) => savedOpt(a, chosen === a.id)).join('\n').replace(/name="saved_address"/g, `name="${name}"`)}
                <label class="sfc-saved-opt">
                  <input type="radio" name="${name}" value="new"${chosen === 'new' ? ' checked' : ''}>
                  <span class="sfc-saved-text"><strong>A new address</strong><span class="sfc-fine">Type it in below</span></span>
                </label>
              </div>
              <p class="sr-only" aria-live="polite" data-saved-live></p>
            </fieldset>`;
const stateOptions = (chosen) => `<option value="">Choose a state</option>${STATES.map((s) => `<option${s === chosen ? ' selected' : ''}>${s}</option>`).join('')}`;
const home = ADDR[0];

const checkout = page({
  title: 'Checkout',
  cart: 3,
  checkout: true,
  body: `<div class="sf-page">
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
            <p>${ME.name} · ${ME.email}</p>
            <form action="store-editorial-home.html" method="get"><button type="submit">Not you? Sign out</button></form>
          </div>
        </section>

        <!-- Blade: POST storefront.checkout.place; "Deliver to" from $addresses (default first) -->
        <form class="sfc-stack sfc-form" id="checkout" action="store-confirmation.html" method="get" novalidate>
          <fieldset class="sf-panel sfc-fieldset">
            <legend>Delivery address</legend>
${picker(home.id)}
            <div class="sf-field">
              <label class="sf-label" for="shipping_name">Full name</label>
              <input class="sf-input" id="shipping_name" name="shipping_name" type="text" autocomplete="name" maxlength="255" required value="${home.name}">
            </div>
            <div class="sf-field">
              <label class="sf-label" for="shipping_phone">Phone</label>
              <input class="sf-input" id="shipping_phone" name="shipping_phone" type="tel" autocomplete="tel" maxlength="20" required value="${home.phone}" aria-describedby="phone-hint">
              <p class="sf-hint" id="phone-hint">Used only for questions about this delivery.</p>
            </div>
            <div class="sf-field">
              <label class="sf-label" for="shipping_address">Address</label>
              <textarea class="sf-textarea" id="shipping_address" name="shipping_address" rows="3" autocomplete="street-address" maxlength="255" required aria-describedby="address-hint" style="min-height:96px">${home.line1}
${home.line2}</textarea>
              <p class="sf-hint" id="address-hint">House or flat number, building, street and area.</p>
            </div>
            <div class="sf-fields">
              <div>
                <label class="sf-label" for="shipping_city">City</label>
                <input class="sf-input" id="shipping_city" name="shipping_city" type="text" autocomplete="address-level2" maxlength="100" required value="${home.city}">
              </div>
              <div>
                <label class="sf-label" for="shipping_state">State</label>
                <select class="sf-select sfc-select" id="shipping_state" name="shipping_state" autocomplete="address-level1" required>${stateOptions(home.state)}</select>
              </div>
            </div>
            <div class="sf-field">
              <label class="sf-label" for="shipping_postal_code">PIN code</label>
              <input class="sf-input sfc-postal" id="shipping_postal_code" name="shipping_postal_code" type="text" inputmode="numeric" autocomplete="postal-code" maxlength="20" required value="${home.pin}">
            </div>
            <div class="sf-alert sf-alert--bad sfc-quote-problem" id="quote-problem" data-quote-problem hidden><p data-quote-problem-text></p></div>
            <div class="sf-field" data-save-address hidden>
              <label class="sf-check"><input type="checkbox" name="save_address" value="1" checked> <span>Save this address to my account for next time</span></label>
            </div>
          </fieldset>

          <fieldset class="sf-panel sfc-fieldset" id="payment-options">
            <legend>Payment</legend>
            <div class="sf-pay">
              <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="cod" checked><span class="sfc-pay-text"><strong class="sfc-pay-name">Cash on delivery</strong><span class="sfc-fine" data-method-note>Pay in cash when the parcel arrives · ₹49 cash-handling fee.</span></span></label>
              <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="razorpay"><span class="sfc-pay-text"><strong class="sfc-pay-name">Razorpay</strong><span class="sfc-fine" data-method-note>UPI, cards, net banking and wallets.</span></span></label>
            </div>
          </fieldset>

          <div class="sfc-stack" style="gap:10px">
            <button class="sf-btn sf-btn--block sfc-place" type="submit" data-place data-label-cod="Place order" data-label-online="Continue to payment" data-label-blocked="We can’t deliver to this PIN code">Place order · ₹5,289</button>
            <p class="sfc-fine" style="text-align:center">You can follow the order from your account once it’s placed.</p>
          </div>
        </form>
      </div>

      <aside class="sf-panel sf-summary sfc-quote" aria-labelledby="sum-title" data-quote-summary>
        <div class="sfc-panel-head"><h2 id="sum-title">Order summary</h2><a class="sf-link" href="store-cart.html">Edit cart</a></div>
        <ul class="sf-lines sfc-mini" role="list">
          <li class="sf-line">
            <div class="sf-line__img"><img src="../../public/images/demo/png/dupatta-ivory.png" alt="" width="112" height="112"></div>
            <div><div class="sf-line__top"><h3>Chanderi dupatta with zari stripes</h3><span class="num">₹2,450</span></div><p class="sf-line__meta sfc-variant">Ivory</p><p class="sf-line__meta">Qty 1</p></div>
          </li>
          <li class="sf-line">
            <div class="sf-line__img"><img src="../../public/images/demo/png/cushion-indigo.png" alt="" width="112" height="112"></div>
            <div><div class="sf-line__top"><h3>Block-printed cushion cover</h3><span class="num">₹2,700</span></div><p class="sf-line__meta sfc-variant">Indigo / 50 × 50 cm</p><p class="sf-line__meta">Qty 2</p></div>
          </li>
        </ul>
        <dl class="sf-totals">
          <div><dt>Subtotal, 3 items</dt><dd data-quote="subtotal">₹5,150</dd></div>
          <div><dt data-quote="shipping_label">Shipping</dt><dd data-quote="shipping">₹90</dd></div>
          <div data-quote-row="cod"><dt>Cash on delivery fee</dt><dd data-quote="cod_fee">₹49</dd></div>
          <div class="total"><dt>Total</dt><dd data-quote="total">₹5,289</dd></div>
        </dl>
        <p class="sfc-eta" data-quote-eta><span>Delivery</span><strong data-quote="eta">3–6 working days</strong></p>
        <p class="sr-only" aria-live="polite" data-quote-live></p>
      </aside>
    </div>
  </div>
${state('“A new address” chosen: the fields empty (your own name and phone stay) and “Save this address” shows', `    <div class="sf-two">
      <div class="sf-panel sfc-fieldset" role="group" aria-label="Delivery address, a new address">
${picker('new', 'saved_address_demo')}
        <div class="sf-field">
          <label class="sf-label" for="n-name">Full name</label>
          <input class="sf-input" id="n-name" type="text" autocomplete="name" value="${ME.name}">
        </div>
        <div class="sf-field">
          <label class="sf-label" for="n-address">Address</label>
          <textarea class="sf-textarea" id="n-address" rows="3" autocomplete="street-address" style="min-height:96px"></textarea>
        </div>
        <div class="sf-fields">
          <div><label class="sf-label" for="n-city">City</label><input class="sf-input" id="n-city" type="text" autocomplete="address-level2"></div>
          <div><label class="sf-label" for="n-state">State</label><select class="sf-select sfc-select" id="n-state" autocomplete="address-level1">${stateOptions('')}</select></div>
        </div>
        <div class="sf-field">
          <label class="sf-check"><input type="checkbox" checked> <span>Save this address to my account for next time</span></label>
        </div>
      </div>
      <div></div>
    </div>`)}
</div>`,
});

const files = {
  'store-account.html': overview,
  'store-account-addresses.html': addresses,
  'store-account-addresses--empty.html': addressesEmpty,
  'store-account-address-form.html': addressFormPage,
  'store-account-address-form--errors.html': addressFormErrors,
  'store-account-settings.html': settings,
  'store-account-settings--errors.html': settingsErrors,
  'store-forgot-password.html': forgot,
  'store-forgot-password--sent.html': forgotSent,
  'store-reset-password.html': reset,
  'store-checkout--saved-addresses.html': checkout,
};
for (const [name, html] of Object.entries(files)) {
  writeFileSync(join(OUT, name), html);
  console.log('wrote', name);
}
