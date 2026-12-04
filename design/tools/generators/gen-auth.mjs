// Generates the auth group's static design pages into design/pages/.
// Run: node gen-auth.mjs C:/xampp/htdocs/SaaS-shopify/design/pages
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';

const OUT = process.argv[2];
if (!OUT) { console.error('usage: node gen-auth.mjs <design/pages dir>'); process.exit(1); }

const FONTS_PUB = `<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Libre+Franklin:wght@400;500;600;700&family=Source+Serif+4:ital,opsz,wght@0,8..60,400;0,8..60,600;1,8..60,400&family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">`;
const FONTS_APP = `<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Libre+Franklin:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,400;8..60,600&display=swap" rel="stylesheet">`;

const head = (title, { fonts = FONTS_APP, extra = '' } = {}) => `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${title} · Studio</title>
${extra}${fonts}
<link rel="stylesheet" href="../../resources/css/platform.css">
<script defer src="../../resources/js/platform.js"></script>
</head>`;

const I = {
  ok: '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
  bad: '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5v5.5M12 16.2v.3"/></svg>',
  info: '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 11v5.5M12 7.8v.3"/></svg>',
  clock: '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>',
  back: '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M14.5 6l-6 6 6 6"/></svg>',
};

const WORDMARK = `<a class="wordmark" href="home.html" aria-label="Studio home">Studio<i>.</i></a>`;

/* ---------- Auth layout pieces ---------- */
const uiSite = `<div class="ui-site" data-ui role="img" aria-label="A store built on Studio: Kora Ceramics on the Modern Store template, with a hero picture and four products">
        <div class="ui-site__bar"><span>Free delivery on orders over ₹1,500</span><span>kora-ceramics.studiosites.in</span></div>
        <div class="ui-site__head"><span class="ui-site__brand">Kora Ceramics</span><nav><span>Shop</span><span>About</span><span>Contact</span></nav><span>Cart (2)</span></div>
        <div class="ui-site__hero">
          <div><p class="ui-site__title">Thrown by hand, glazed in small batches.</p><p>Stoneware for the table, made in our Pune studio and shipped across India.</p><span class="ui-site__btn">Shop the collection</span></div>
          <img src="../../public/images/demo/bowl-sage.svg" alt="" width="800" height="450" style="background:#dde6e1">
        </div>
        <div class="ui-site__grid">
          <figure><img src="../../public/images/demo/mug-ink.svg" alt="" width="400" height="400"><figcaption><span>Ink mug</span><span>₹890</span></figcaption></figure>
          <figure><img src="../../public/images/demo/vase-sand.svg" alt="" width="400" height="400"><figcaption><span>Sand vase</span><span>₹1,450</span></figcaption></figure>
          <figure><img src="../../public/images/demo/plate-clay.svg" alt="" width="400" height="400"><figcaption><span>Clay plate</span><span>₹1,100</span></figcaption></figure>
          <figure><img src="../../public/images/demo/jug-stone.svg" alt="" width="400" height="400"><figcaption><span>Stone jug</span><span>₹1,980</span></figcaption></figure>
        </div>
      </div>`;

// The real Laravel mails, drawn as an interface fragment so people know what to look for.
const mailUi = ({ label, subject, to, lines, button, after }) => `<div class="mail-ui" data-ui role="img" aria-label="${label}">
        <div class="mail-ui__head">
          <p class="mail-ui__subject">${subject}</p>
          <p><span>From</span> Studio</p>
          <p><span>To</span> ${to}</p>
        </div>
        <div class="mail-ui__body">
          <p class="mail-ui__brand">Studio</p>
          <div class="mail-ui__card">
            <p class="mail-ui__hello">Hello!</p>
            ${lines.map((l) => `<p>${l}</p>`).join('\n            ')}
            <span class="mail-ui__btn">${button}</span>
            ${after.map((l) => `<p>${l}</p>`).join('\n            ')}
            <p>Regards,<br>Studio</p>
          </div>
        </div>
      </div>`;

const verifyMail = mailUi({
  label: 'The confirmation email from Studio, subject Verify Email Address, with a Verify Email Address button',
  subject: 'Verify Email Address',
  to: 'aarti@koraceramics.in',
  lines: ['Please click the button below to verify your email address.'],
  button: 'Verify Email Address',
  after: ['If you did not create an account, no further action is required.'],
});
const inviteMail = mailUi({
  label: 'The invitation email from Studio, subject Invitation to Kora Ceramics, with a Review invitation button',
  subject: 'Invitation to Kora Ceramics',
  to: 'rohan@koraceramics.in',
  lines: ['You have been invited to join a workspace.'],
  button: 'Review invitation',
  after: ['The invitation expires in seven days. Sign in with this email address and verify it first.'],
});

const logoutForm = (label = 'Log out') => `<form method="post" action="login.html"><button class="auth-linkbtn" type="submit">${label}</button></form>`;

const authPage = ({ title, top, body, say, aside, asideLabel, comment = '' }) => `${head(title, { fonts: FONTS_PUB })}
<body>
<a class="skip-link" href="#main">Skip to content</a>
${comment}<div class="auth">
  <div class="auth__form">
    <header class="auth__top">
      ${WORDMARK}
      ${top}
    </header>
    <main class="auth__body" id="main">
${body}
    </main>
    <footer class="auth__foot"><p>© 2026 Studio · Stores and websites on your own address</p></footer>
  </div>
  <aside class="auth__aside" aria-label="${asideLabel}">
    <p class="auth-say">${say}</p>
    ${aside}
  </aside>
</div>
</body>
</html>
`;

/* ---------- Login ---------- */
const loginBody = ({ alert = '', email = '' } = {}) => `      <h1>Log in to Studio</h1>
      <p>Your sites, orders and team are where you left them.</p>
      <form method="post" action="dashboard.html">
        <!-- @csrf · POST /auth/login (auth.login), throttle:central-login -->
${alert}        <div class="field">
          <label class="label" for="email">Email address</label>
          <input class="input" id="email" name="email" type="email" value="${email}" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false" required${alert ? ' aria-describedby="login-alert"' : ''}>
        </div>
        <div class="field">
          <label class="label" for="password">Password</label>
          <div class="password-wrap">
            <input class="input" id="password" name="password" type="password" autocomplete="current-password" required${alert ? ' aria-describedby="login-alert"' : ''}>
            <button class="reveal" type="button" data-reveal="password" aria-controls="password" aria-pressed="false">Show</button>
          </div>
        </div>
        <!-- No password reset route exists yet; add "Forgot your password?" here once it does. -->
        <div class="form-actions"><button class="btn btn--action btn--lg btn--block" type="submit">Log in</button></div>
      </form>`;

const loginTop = `<p class="auth__switch"><span>New to Studio?</span> <a href="register.html">Create an account</a></p>`;

const login = (opts) => authPage({
  title: opts.title, top: loginTop, body: loginBody(opts),
  say: 'Everything is where you left it.', aside: uiSite, asideLabel: 'A store built on Studio',
});

/* ---------- Register ---------- */
const field = ({ id, label, type = 'text', value = '', auto, hint, error, extra = '', max }) => {
  const desc = [hint && `${id}-hint`, error && `${id}-error`].filter(Boolean).join(' ');
  return `<div class="field">
          <label class="label" for="${id}">${label}</label>
          <input class="input" id="${id}" name="${id}" type="${type}" value="${value}"${auto ? ` autocomplete="${auto}"` : ''}${max ? ` maxlength="${max}"` : ''} required${desc ? ` aria-describedby="${desc}"` : ''}${error ? ' aria-invalid="true"' : ''}${extra}>
          ${hint ? `<p class="hint" id="${id}-hint">${hint}</p>` : ''}${error ? `<p class="error" id="${id}-error">${error}</p>` : ''}
        </div>`.replace(/\n\s+\n/g, '\n');
};

const pwShim = `<script>
/* Design shim: platform.js [data-pw-rules] knows min:N and match only. Move these three into it. */
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-pw-rules]').forEach(function (list) {
    var input = document.getElementById(list.dataset.pwRules);
    if (!input) return;
    var tests = { mixed: function (v) { return /[a-z]/.test(v) && /[A-Z]/.test(v); }, number: function (v) { return /\\d/.test(v); }, symbol: function (v) { return /[^\\p{L}\\p{N}\\s]/u.test(v); } };
    var check = function () { list.querySelectorAll('li[data-rule]').forEach(function (li) { var t = tests[li.dataset.rule]; if (t) li.classList.toggle('is-met', t(input.value)); }); };
    input.addEventListener('input', check); check();
  });
});
</script>`;

const registerBody = ({ errors = false } = {}) => {
  const v = errors
    ? { name: 'Aarti Shah', email: 'aarti@koraceramics.in', city: 'Pune', state: 'Maharashtra', postal: '411001', country: 'India' }
    : { name: '', email: '', city: '', state: '', postal: '', country: '' };
  const summary = errors ? `        <div class="errors-summary" id="error-summary" role="alert" tabindex="-1" aria-labelledby="error-summary-title">
          <h2 id="error-summary-title">2 fields need changes</h2>
          <ul>
            <li><a href="#email">Email address: the email has already been taken.</a></li>
            <li><a href="#password">Password: it must contain at least one symbol.</a></li>
          </ul>
        </div>
` : '';
  return `      <h1>Create your account</h1>
      <p>It takes two minutes. Next you confirm your email, then name your first site.</p>
      <form method="post" action="verify-email.html">
        <!-- @csrf · POST /auth/register (auth.register), throttle:5,1 -->
${summary}        ${field({ id: 'name', label: 'Your name', value: v.name, auto: 'name', max: 255 })}
        ${errors
    ? `<div class="field">
          <label class="label" for="email">Email address</label>
          <input class="input" id="email" name="email" type="email" value="${v.email}" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false" maxlength="255" required aria-invalid="true" aria-describedby="email-error">
          <p class="error" id="email-error">The email has already been taken. <a class="link" href="login.html">Log in instead</a></p>
        </div>`
    : `<div class="field">
          <label class="label" for="email">Email address</label>
          <input class="input" id="email" name="email" type="email" value="" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false" maxlength="255" required aria-describedby="email-hint">
          <p class="hint" id="email-hint">We send a confirmation link here.</p>
        </div>`}
        <div class="field">
          <label class="label" for="password">Password</label>
          <div class="password-wrap">
            <input class="input" id="password" name="password" type="password" autocomplete="new-password" required aria-describedby="pw-rules${errors ? ' password-error' : ''}"${errors ? ' aria-invalid="true"' : ''}>
            <button class="reveal" type="button" data-reveal="password" aria-controls="password" aria-pressed="false">Show</button>
          </div>
          ${errors ? '<p class="error" id="password-error">The password field must contain at least one symbol.</p>\n          ' : ''}<ul class="pw-rules" id="pw-rules" data-pw-rules="password" data-pw-confirm="password_confirmation" aria-label="Password needs">
            <li data-rule="min:8">At least 8 characters</li>
            <li data-rule="mixed">Upper and lower case letters</li>
            <li data-rule="number">A number</li>
            <li data-rule="symbol">A symbol, such as ! or #</li>
            <li data-rule="match">Both passwords match</li>
          </ul>
        </div>
        <div class="field">
          <label class="label" for="password_confirmation">Confirm password</label>
          <div class="password-wrap">
            <input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
            <button class="reveal" type="button" data-reveal="password_confirmation" aria-controls="password_confirmation" aria-pressed="false">Show</button>
          </div>
        </div>
        <fieldset class="auth-group" aria-describedby="where-hint">
          <legend>Where you are based</legend>
          <p class="hint" id="where-hint">Kept on your account for billing. Your sites can sell anywhere.</p>
          <div class="field-row">
            ${field({ id: 'city', label: 'City', value: v.city, auto: 'address-level2', max: 255 })}
            ${field({ id: 'state', label: 'State', value: v.state, auto: 'address-level1', max: 255 })}
          </div>
          <div class="field-row">
            ${field({ id: 'postal_code', label: 'Postal code', value: v.postal, auto: 'postal-code', max: 20 })}
            ${field({ id: 'country', label: 'Country', value: v.country, auto: 'country-name', max: 255 })}
          </div>
        </fieldset>
        <div class="form-actions"><button class="btn btn--action btn--lg btn--block" type="submit">Create account</button></div>
      </form>
${pwShim}`;
};

const register = (opts) => authPage({
  title: opts.title,
  top: `<p class="auth__switch"><span>Have an account?</span> <a href="login.html">Log in</a></p>`,
  body: registerBody(opts),
  say: 'An account first, then your own address.', aside: uiSite, asideLabel: 'A store built on Studio',
});

/* ---------- Verify email ---------- */
const verifyBody = ({ sent = false } = {}) => `      <h1>Check your inbox</h1>
      <p>Open the link we sent to confirm your email. Then you can create your first site.</p>
${sent ? `      <div class="alert alert--ok auth-flash" role="status">${I.ok}<span><strong>Verification link sent.</strong> A new one is on its way. Earlier links still work until they expire.</span></div>
` : ''}      <div class="verify-mail">
        <span class="muted">Sent to</span>
        <strong>aarti@koraceramics.in</strong>
        <span class="hint">The link works for 60 minutes. Check spam if it has not arrived.</span>
      </div>
      <form class="auth-resend" method="post" action="verify-email--sent.html">
        <!-- @csrf · POST /email/verification-notification (verification.send), throttle:6,1 -->
        <button class="btn btn--secondary" type="submit">Send a new link</button>
      </form>
      <form class="auth-wrong" method="post" action="register.html">
        <!-- @csrf · POST /auth/logout -->
        <span>Wrong address?</span> <button class="auth-linkbtn" type="submit">Log out and sign up again</button>
      </form>

      <!-- Only when app()->environment('local') && config('mail.default') === 'log' -->
      <section class="local-tool" aria-labelledby="local-title">
        <h2 id="local-title">Local testing</h2>
        <p>This copy of Studio writes email to the log instead of sending it, so you can skip the inbox.</p>
        <form method="post" action="dashboard.html">
          <!-- @csrf · POST /email/verify-local (verification.local) -->
          <button class="btn btn--secondary" type="submit">Verify for local testing</button>
        </form>
        <p class="local-tool__why">Shown because APP_ENV is local and MAIL_MAILER is log.</p>
      </section>`;

const verify = (opts) => authPage({
  title: opts.title,
  top: logoutForm(),
  body: verifyBody(opts),
  say: 'Look for this email from Studio.', aside: verifyMail, asideLabel: 'The email to look for',
});

/* ---------- Accept invitation ---------- */
const inviteBody = `      <h1>Join Kora Ceramics</h1>
      <p>Aarti Shah invited you to help run this store on Studio.</p>
      <!-- Needs backend: showAccept() passes only the token today. Look the invitation up by token_hash
           and pass the site name and address, role, inviter, expires_at and the signed-in email. -->
      <div class="panel panel--flat auth-facts">
        <dl class="dl">
          <dt>Site</dt><dd><strong>Kora Ceramics</strong><br>kora-ceramics.studiosites.in</dd>
          <dt>Your role</dt><dd><strong>Admin</strong><br>Edit the design, products, orders and payment settings. Only the owner invites or removes people.</dd>
          <dt>Invited by</dt><dd>Aarti Shah</dd>
          <dt>Expires</dt><dd><span class="num">10 December 2026, 6:40 pm</span></dd>
          <dt>Signed in as</dt><dd>rohan@koraceramics.in</dd>
        </dl>
      </div>
      <form method="post" action="dashboard.html">
        <!-- @csrf · POST /invitations/{token} (invitations.accept), throttle:10,1 -->
        <div class="form-actions">
          <button class="btn btn--action btn--lg" type="submit">Accept and join</button>
          <a class="btn btn--ghost btn--lg" href="dashboard.html">Not now</a>
        </div>
      </form>
      <p class="auth-note">Kora Ceramics will appear in your sites next to any of your own. You keep one login for all of them.</p>`;

const inviteBadBody = `      <h1>This invitation can’t be used</h1>
      <p>It may have expired after seven days, been accepted already, or been sent to a different email address.</p>
      <!-- Needs backend: accept() and showAccept() answer 404 for all of these today. Render this page instead. -->
      <div class="panel panel--flat auth-facts">
        <dl class="dl">
          <dt>Signed in as</dt><dd>rohan@koraceramics.in</dd>
          <dt>What to do</dt><dd>Ask the person who invited you to send a new invitation to the email you log in with.</dd>
        </dl>
      </div>
      <div class="form-actions">
        <a class="btn btn--lg" href="dashboard.html">Go to your sites</a>
      </div>
      <form class="auth-wrong" method="post" action="login.html">
        <!-- @csrf · POST /auth/logout -->
        <span>Invited at another address?</span> <button class="auth-linkbtn" type="submit">Log out and switch account</button>
      </form>`;

const invite = ({ title, body, say }) => authPage({
  title, top: logoutForm(), body, say, aside: inviteMail, asideLabel: 'The invitation email',
});

/* ---------- Wizard (create site, provisioning) ---------- */
const steps = (now) => {
  const names = ['Account created', 'Email confirmed', 'Name, template and address', 'Design and publish'];
  return `<ol class="wizard__steps" aria-label="Getting started">
    ${names.map((n, i) => {
      const cls = i < now ? ' class="is-done"' : i === now ? ' class="is-now" aria-current="step"' : '';
      const state = i < now ? ', done' : i === now ? ', current' : '';
      return `<li${cls}><span class="sr-only">${n}${state}</span></li>`;
    }).join('\n    ')}
  </ol>`;
};

const wizardPage = ({ title, now, body, extraHead = '', comment = '' }) => `${head(title, { extra: extraHead })}
<body>
<a class="skip-link" href="#main">Skip to content</a>
${comment}<div class="wizard">
  <header class="wizard__top">
    ${WORDMARK.replace('home.html', 'dashboard.html').replace('Studio home', 'Studio, your sites')}
    <a class="btn btn--ghost" href="dashboard.html">${I.back}Your sites</a>
  </header>
  ${steps(now)}
  <main class="wizard__body" id="main">
${body}
  </main>
</div>
</body>
</html>
`;

const TEMPLATES = {
  ecommerce: [
    { key: 'ecommerce-modern-store', name: 'Modern Store', desc: 'A crisp, product-first storefront.', preview: 'store-modern-home.html' },
    { key: 'ecommerce-editorial-boutique', name: 'Editorial Boutique', desc: 'An editorial setting for a focused collection.', preview: 'store-editorial-home.html' },
  ],
  website: [
    { key: 'dynamic-business-professional', name: 'Business Professional', desc: 'A direct, service-led business website.', preview: 'site-business-home.html' },
    { key: 'dynamic-creative-portfolio', name: 'Creative Portfolio', desc: 'A typographic showcase for creative work.', preview: 'site-creative-home.html' },
  ],
};

const tplCard = (t, checked) => `<div class="tpl-card">
              <label>
                <input type="radio" name="template_key" value="${t.key}"${checked ? ' checked' : ''} required>
                <span class="tpl-card__shot"><img src="../../public/images/templates/${t.key}.png" alt="" width="640" height="440" loading="lazy"></span>
                <span class="tpl-card__body"><strong>${t.name}<span class="tpl-card__tick">Selected</span></strong><span>${t.desc}</span></span>
              </label>
              <!-- /templates/${t.key}/preview (templates.preview) -->
              <a class="link tpl-card__preview" href="${t.preview}" target="_blank" rel="noopener">Preview ${t.name}<span class="sr-only"> (opens in a new tab)</span></a>
            </div>`;

const createBody = ({ kind, values, selected, errors = false }) => {
  const store = kind === 'ecommerce';
  const noun = store ? 'store' : 'website';
  const nameLabel = store ? 'Store name' : 'Website name';
  const fallback = store ? 'your-store' : 'your-website';
  const nameErr = errors ? 'Use 20 characters or fewer.' : '';
  const domErr = errors ? 'This subdomain is unavailable.' : '';
  const summary = errors ? `        <div class="errors-summary" id="error-summary" role="alert" tabindex="-1" aria-labelledby="error-summary-title">
          <h2 id="error-summary-title">2 fields need changes before we create your ${noun}</h2>
          <ul>
            <li><a href="#store_name">${nameLabel}: use 20 characters or fewer.</a></li>
            <li><a href="#domain">Address: this subdomain is unavailable.</a></li>
          </ul>
        </div>
` : '';
  return `    <h1>Create a new ${noun}</h1>
    <p class="lead">Pick a template and an address. Setup takes about a minute, then you make it yours in the editor.</p>
    <nav class="kind-switch" aria-label="Kind of site">
      <!-- route('makecommerce') / route('makewebsite') -->
      <a href="create-site.html"${store ? ' aria-current="page"' : ''}><strong>Online store</strong><span>Products, cart and orders</span></a>
      <a href="create-site--website.html"${store ? '' : ' aria-current="page"'}><strong>Business website</strong><span>Services, projects and contact</span></a>
    </nav>
    <form method="post" action="provisioning.html" class="create-form">
      <!-- @csrf · POST ${store ? '/build-ecommerce (buildecommerce)' : '/build-website (buildwebsite)'} -->
${summary}      <section class="wizard__card" aria-labelledby="tpl-title">
        <fieldset class="bare-set">
          <legend id="tpl-title">Template</legend>
          <p class="wizard__sub">Preview each one first. You can switch later in the editor without losing your ${store ? 'products' : 'projects'}.</p>
          <div class="tpl-pick">
            ${TEMPLATES[store ? 'ecommerce' : 'website'].map((t) => tplCard(t, t.key === selected)).join('\n            ')}
          </div>
        </fieldset>
      </section>

      <section class="wizard__card" aria-labelledby="name-title">
        <h2 id="name-title">Name and address</h2>
        <p>The address is permanent once the ${noun} is created.</p>
        <div class="create-fields">
          <div>
          <div class="field">
            <label class="label" for="store_name">${nameLabel}</label>
            <input class="input" id="store_name" name="store_name" value="${values.name}" minlength="3" maxlength="20" autocomplete="organization" required aria-describedby="store_name-hint${errors ? ' store_name-error' : ''}"${errors ? ' aria-invalid="true"' : ''}>
            <p class="hint" id="store_name-hint">3 to 20 characters. The name shown on the ${noun} can be longer; you set it in the editor.</p>
            ${errors ? `<p class="error" id="store_name-error">${nameErr}</p>` : ''}
          </div>
          <div class="field">
            <label class="label" for="domain">Address</label>
            <div class="input-affix"${errors ? ' data-invalid' : ''}>
              <input class="input" id="domain" name="domain" value="${values.domain}" minlength="3" maxlength="63" pattern="[a-z0-9][a-z0-9\\-]{1,61}[a-z0-9]" autocapitalize="off" autocomplete="off" spellcheck="false" required aria-describedby="domain-hint domain-preview${errors ? ' domain-error' : ''}"${errors ? ' aria-invalid="true"' : ''} data-slug-from="store_name" data-address-input="site" data-fallback="${fallback}">
              <span class="affix" aria-hidden="true">.studiosites.in</span>
            </div>
            <p class="hint" id="domain-hint">3 to 63 lowercase letters, numbers or hyphens, starting and ending with a letter or number. Words such as admin and www are reserved.</p>
            ${errors ? `<p class="error" id="domain-error">${domErr}</p>` : ''}
          </div>
          </div>
          <div class="addr-live" id="domain-preview">
            <p>Your ${noun}’s address</p>
            <p class="addr-live__url"><b data-address-out="site">${values.domain || fallback}</b><span>.studiosites.in</span></p>
            <p class="addr-live__note">Visitors see it once you publish.</p>
          </div>
        </div>
      </section>

      <div class="create-actions">
        <p>Next we set up its own database. You can follow along, then open the editor.</p>
        <button class="btn btn--action btn--lg" type="submit">Create site</button>
      </div>
    </form>`;
};

/* ---------- Provisioning ---------- */
const provBody = (status) => {
  const tl = {
    provisioning: [
      ['is-done', 'Name and address reserved', 'hari-tea.studiosites.in is held for this store'],
      ['is-now', 'Creating its database', 'A schema of its own, apart from every other site'],
      ['is-now', 'Adding the store tables', 'Products, orders, customers and reviews'],
      ['is-now', 'Connecting the address', 'So hari-tea.studiosites.in points to this store'],
      ['', 'Ready to design', 'The editor opens with Editorial Boutique'],
    ],
    active: [
      ['is-done', 'Name and address reserved', 'hari-tea.studiosites.in is held for this store'],
      ['is-done', 'Database created', 'A schema of its own, apart from every other site'],
      ['is-done', 'Store tables added', 'Products, orders, customers and reviews'],
      ['is-done', 'Address connected', 'hari-tea.studiosites.in points to this store'],
      ['is-done', 'Ready to design', 'The editor opens with Editorial Boutique'],
    ],
    provisioning_failed: [
      ['is-done', 'Name and address reserved', 'hari-tea.studiosites.in stays held for this store'],
      ['is-failed', 'Database not created', 'Stopped and rolled back'],
      ['is-failed', 'Store tables not added', 'Rolled back with the database'],
      ['is-failed', 'Address not connected', 'Rolled back with the database'],
      ['', 'Ready to design', 'Waiting on the steps above'],
    ],
  }[status];
  const timeline = `<ol class="timeline setup__steps">
            ${tl.map(([c, s, t]) => {
              const sr = { 'is-done': 'done', 'is-now': 'in progress', 'is-failed': 'failed', '': 'not started' }[c];
              return `<li${c ? ` class="${c}"` : ''}><div><strong>${s}<span class="sr-only">, ${sr}</span></strong><span>${t}</span></div></li>`;
            }).join('\n            ')}
          </ol>`;
  const facts = `<div class="setup__site">
          <div class="setup__shot"><img src="../../public/images/templates/ecommerce-editorial-boutique.png" alt="Editorial Boutique template home page" width="640" height="440"></div>
          <dl class="dl">
            <dt>Name</dt><dd>Hari Tea</dd>
            <dt>Address</dt><dd>hari-tea.studiosites.in</dd>
            <dt>Kind</dt><dd>Online store</dd>
            <dt>Template</dt><dd>Editorial Boutique</dd>
            <dt>${status === 'active' ? 'Ready' : 'Started'}</dt><dd><span class="num">${status === 'active' ? '4 December 2026, 6:41 pm' : '4 December 2026, 6:40 pm'}</span></dd>
          </dl>
        </div>`;

  if (status === 'provisioning') {
    return `    <h1>Setting up Hari Tea</h1>
    <p class="lead">Your store’s address is reserved. We are building its own database, which usually takes under a minute.</p>
    <div class="alert setup__alert" role="status">${I.clock}<span>This page checks again every 5 seconds. You can leave it: Hari Tea shows in your sites as soon as it is ready.</span></div>
    <section class="wizard__card setup" aria-labelledby="setup-title">
      <div>
        <h2 id="setup-title">Setup</h2>
        ${timeline}
        <p class="setup__note">The database, its tables and the address are made in one go. If anything fails, nothing is left half-built.</p>
      </div>
      ${facts}
    </section>
    <div class="form-actions"><a class="btn btn--secondary" href="dashboard.html">Back to your sites</a></div>`;
  }
  if (status === 'active') {
    return `    <h1>Hari Tea is ready</h1>
    <p class="lead">Your store has its own database and address. It stays private until you publish, so take your time in the editor.</p>
    <div class="alert alert--ok setup__alert" role="status">${I.ok}<span><strong>Your site setup is complete.</strong> Next, choose colours, add your logo and write the words for your home page.</span></div>
    <div class="form-actions">
      <!-- route('sites.design', ['tenantId' => $tenant->id, 'template' => $template]) -->
      <a class="btn btn--action btn--lg" href="site-design.html">Customise Editorial Boutique</a>
      <a class="btn btn--ghost btn--lg" href="dashboard.html">Back to your sites</a>
    </div>
    <section class="wizard__card setup" aria-labelledby="setup-title">
      <div>
        <h2 id="setup-title">Setup</h2>
        ${timeline}
      </div>
      ${facts}
    </section>`;
  }
  return `    <h1>Hari Tea couldn’t be set up</h1>
    <p class="lead">Building its database stopped part way, so everything after the reservation was rolled back. Nothing is half-built.</p>
    <div class="alert alert--bad setup__alert" role="alert">${I.bad}<span><strong>Site setup could not finish.</strong> Send this reference to Studio support so we can look into it: <span class="setup__ref">3f9c2a71-8d4e-4b0a-9c55-1e7a0d6b2f84</span></span></div>
    <!-- incident_id only. Never show the exception message or class. -->
    <section class="wizard__card setup" aria-labelledby="setup-title">
      <div>
        <h2 id="setup-title">Setup</h2>
        ${timeline}
        <p class="setup__note">The address stays reserved for Hari Tea while support looks into it. Meanwhile you can create another site at a different address.</p>
      </div>
      ${facts}
    </section>
    <div class="form-actions"><a class="btn btn--lg" href="dashboard.html">Back to your sites</a><a class="btn btn--secondary btn--lg" href="create-site.html">Create another site</a></div>`;
};

/* ---------- State pages ---------- */
const statePage = ({ title, code, h1, text, actions }) => `${head(title)}
<body>
<a class="skip-link" href="#main">Skip to content</a>
<main class="state-page" id="main">
  <div class="state-page__card">
    ${WORDMARK}
    <div class="state-page__code" aria-hidden="true">${code}</div>
    <h1>${h1}</h1>
    ${text.map((t) => `<p>${t}</p>`).join('\n    ')}
    <div class="form-actions">
      ${actions}
    </div>
  </div>
</main>
</body>
</html>
`;

/* ---------- Write ---------- */
const pages = {
  'login.html': login({ title: 'Log in' }),
  'login--error.html': login({
    title: 'Log in',
    email: 'aarti@koraceramics.in',
    alert: `        <div class="alert alert--bad auth-flash" id="login-alert" role="alert">${I.bad}<span>That email and password do not match an account. Check both and try again.</span></div>
`,
  }),
  'login--throttled.html': login({
    title: 'Log in',
    email: 'aarti@koraceramics.in',
    alert: `        <div class="alert alert--warn auth-flash" id="login-alert" role="alert">${I.clock}<span><strong>Too many attempts.</strong> Wait one minute, then try again. This limit protects your account.</span></div>
`,
  }),
  'register.html': register({ title: 'Create an account' }),
  'register--errors.html': register({ title: 'Create an account', errors: true }),
  'verify-email.html': verify({ title: 'Check your inbox' }),
  'verify-email--sent.html': verify({ title: 'Check your inbox', sent: true }),
  'accept-invitation.html': invite({ title: 'Join Kora Ceramics', body: inviteBody, say: 'One login works for every site you help run.' }),
  'accept-invitation--unavailable.html': invite({ title: 'Invitation unavailable', body: inviteBadBody, say: 'Each invitation lasts seven days.' }),
  'create-site.html': wizardPage({ title: 'Create a new store', now: 2, body: createBody({ kind: 'ecommerce', values: { name: 'Hari Tea', domain: 'hari-tea' }, selected: 'ecommerce-editorial-boutique' }) }),
  'create-site--website.html': wizardPage({ title: 'Create a new website', now: 2, body: createBody({ kind: 'website', values: { name: '', domain: '' }, selected: 'dynamic-business-professional' }) }),
  'create-site--errors.html': wizardPage({ title: 'Create a new store', now: 2, body: createBody({ kind: 'ecommerce', values: { name: 'Kora Ceramics Wholesale', domain: 'kora-ceramics' }, selected: 'ecommerce-modern-store', errors: true }) }),
  'provisioning.html': wizardPage({ title: 'Setting up Hari Tea', now: 2, body: provBody('provisioning'), comment: '<!-- Blade adds <meta http-equiv="refresh" content="5"> while status is provisioning. Left out here so the static page holds still. -->\n' }),
  'provisioning--ready.html': wizardPage({ title: 'Hari Tea is ready', now: 3, body: provBody('active') }),
  'provisioning--failed.html': wizardPage({ title: 'Setup could not finish', now: 2, body: provBody('provisioning_failed') }),
  'error-404.html': statePage({
    title: 'Page not found', code: '404', h1: 'We can’t find that page',
    text: ['The link may be old or mistyped. You also see this for a site you don’t have access to.'],
    actions: '<a class="btn" href="dashboard.html">Go to your sites</a>\n      <a class="btn btn--secondary" href="home.html">Studio home</a>',
  }),
  'error-403.html': statePage({
    title: 'No access', code: '403', h1: 'You don’t have access to this',
    text: ['Your account or your role on this site doesn’t allow it. Creating a site needs a confirmed email, and only a site’s owner can invite people.'],
    actions: '<a class="btn" href="dashboard.html">Go to your sites</a>\n      <a class="btn btn--secondary" href="verify-email.html">Confirm your email</a>',
  }),
  'error-419.html': statePage({
    title: 'Page expired', code: '419', h1: 'This page expired',
    text: ['Forms stop working after two hours without activity, to keep your account safe. Go back, reload the page and send it again.'],
    actions: '<!-- href="{{ url()->previous() }}" -->\n      <a class="btn" href="login.html">Go back and reload</a>\n      <a class="btn btn--secondary" href="dashboard.html">Your sites</a>',
  }),
};

for (const [name, html] of Object.entries(pages)) {
  writeFileSync(join(OUT, name), html.replace(/\n[ \t]+(?=\n)/g, ''), 'utf8');
  console.log('wrote', name);
}
