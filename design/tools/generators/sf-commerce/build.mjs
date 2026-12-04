// Wraps body fragments in the exact Modern Store chrome copied from design/pages/store-modern-home.html.
// usage: node build.mjs <bodiesDir> <outDir>
import { readFileSync, writeFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

const [bodiesDir, outDir] = process.argv.slice(2);

const head = (m) => `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${m.title}</title>
${m.desc ? `<meta name="description" content="${m.desc}">\n` : ''}${m.noindex ? '<meta name="robots" content="noindex">\n' : ''}<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../resources/css/storefront.css">
<script defer src="../../resources/js/storefront.js"></script>
</head>
<body data-template="ecommerce-modern-store" style="--accent:#075b50">
<a class="skip-link" href="#main">Skip to content</a>
`;

const header = (m) => {
  const n = m.cart || 0;
  const cur = m.nav === 'shop' ? ' aria-current="page"' : '';
  const label = n === 0 ? 'Cart, empty' : `Cart, ${n} item${n === 1 ? '' : 's'}`;
  const badge = n > 0 ? `<span class="badge">${n}</span>` : '';
  const drawerCart = n > 0 ? `Cart (${n})` : 'Cart';
  return `<div class="sf-announce">Free delivery on orders over ₹1,500 · Dispatched from Pune in 2 days</div>
<header class="sf-header">
  <div class="wrap">
    <button class="sf-icon sf-menu-btn" type="button" data-sf-open="sf-menu" aria-expanded="false" aria-controls="sf-menu" aria-label="Open menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
    <a class="sf-brand" href="store-modern-home.html"><span>Kora Ceramics</span></a>
    <nav class="sf-nav" aria-label="Main"><a href="store-modern-home.html#shop"${cur}>Shop</a><a href="store-modern-home.html#about">About</a><a href="store-modern-home.html#contact">Contact</a></nav>
    <div class="sf-tools">
      <a class="sf-icon" href="store-modern-home.html#shop-search" aria-label="Search products"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg></a>
      <a class="sf-icon" href="store-account.html" aria-label="Your account"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg></a>
      <a class="sf-icon" href="store-cart.html" aria-label="${label}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l-1.2 12H6.2z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/></svg>${badge}</a>
    </div>
  </div>
</header>
<div class="sf-drawer" id="sf-menu" hidden>
  <div class="sf-drawer__scrim" data-sf-close></div>
  <div class="sf-drawer__panel" role="dialog" aria-modal="true" aria-label="Menu">
    <div class="sf-drawer__head"><strong>Kora Ceramics</strong><button class="sf-icon" type="button" data-sf-close aria-label="Close menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
    <nav aria-label="Mobile"><a href="store-modern-home.html#shop">Shop</a><a href="store-modern-home.html#about">About</a><a href="store-modern-home.html#contact">Contact</a><a href="store-account.html">Account</a><a href="store-cart.html">${drawerCart}</a></nav>
  </div>
</div>
`;
};

const footer = `<footer class="sf-footer">
  <div class="wrap">
    <div><p class="sf-footer__brand">Kora Ceramics</p><p class="sf-footer__meta" style="margin-top:10px">Handmade stoneware from Pune. Prices include GST.</p></div>
    <nav aria-label="Footer"><a href="store-modern-home.html#shop">Shop</a><a href="store-modern-home.html#about">About</a><a href="store-modern-home.html#contact">Contact</a><a href="store-account.html">Account</a><span class="sf-footer__meta">Made with Studio</span></nav>
  </div>
</footer>
`;

for (const f of readdirSync(bodiesDir).filter((x) => x.endsWith('.html'))) {
  const src = readFileSync(join(bodiesDir, f), 'utf8');
  const match = src.match(/^<!--meta (\{.*?\})-->\r?\n/);
  if (!match) throw new Error('missing meta in ' + f);
  const m = JSON.parse(match[1]);
  const body = src.slice(match[0].length).trimEnd() + '\n';
  const chrome = m.chrome === 'none' ? '' : header(m);
  const foot = m.chrome === 'none' ? '' : footer;
  writeFileSync(join(outDir, f), head(m) + chrome + '\n' + body + '\n' + foot + '</body>\n</html>\n');
  console.log('built', f);
}
