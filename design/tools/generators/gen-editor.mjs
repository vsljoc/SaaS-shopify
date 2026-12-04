// Generates the visual editor's static design pages into design/pages/.
// Run from the repo root: node design/tools/generators/gen-editor.mjs
// The markup mirrors resources/views/editor/* (same classes from resources/css/parts/editor.css);
// the preview frame loads the real storefront design and the real resources/js/editor-frame.js.
import { writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const OUT = join(dirname(fileURLToPath(import.meta.url)), '..', '..', 'pages');

const FONTS = `<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Libre+Franklin:wght@400;500;600;700&family=Source+Serif+4:opsz,wght@8..60,400;8..60,600&display=swap" rel="stylesheet">`;

const head = (title) => `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>${title} · Kora Ceramics · Studio</title>
${FONTS}
<link rel="stylesheet" href="../../resources/css/platform.css">
<script defer src="../../resources/js/platform.js"></script>
</head>`;

/* ---------- Icon sprite (24px grid, 1.7 stroke, one outline family) ---------- */
export const SPRITE = `<svg class="ed-sprite" aria-hidden="true" focusable="false">
  <symbol id="i-grip" viewBox="0 0 24 24"><g fill="currentColor" stroke="none"><circle cx="9" cy="6" r="1.4"/><circle cx="15" cy="6" r="1.4"/><circle cx="9" cy="12" r="1.4"/><circle cx="15" cy="12" r="1.4"/><circle cx="9" cy="18" r="1.4"/><circle cx="15" cy="18" r="1.4"/></g></symbol>
  <symbol id="i-up" viewBox="0 0 24 24"><path d="M12 19V5M6 11l6-6 6 6"/></symbol>
  <symbol id="i-down" viewBox="0 0 24 24"><path d="M12 5v14M6 13l6 6 6-6"/></symbol>
  <symbol id="i-eye" viewBox="0 0 24 24"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/></symbol>
  <symbol id="i-eye-off" viewBox="0 0 24 24"><path d="M3.5 3.5l17 17"/><path d="M10.4 5.7A9 9 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a16.6 16.6 0 0 1-3 3.8M6.6 7.5A16.3 16.3 0 0 0 2.5 12S6 18.5 12 18.5a8.8 8.8 0 0 0 4.2-1.1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></symbol>
  <symbol id="i-more" viewBox="0 0 24 24"><g fill="currentColor" stroke="none"><circle cx="6" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="18" cy="12" r="1.6"/></g></symbol>
  <symbol id="i-copy" viewBox="0 0 24 24"><rect x="8.5" y="8.5" width="11" height="11" rx="2"/><path d="M15.5 8.5V6A1.5 1.5 0 0 0 14 4.5H6A1.5 1.5 0 0 0 4.5 6v8A1.5 1.5 0 0 0 6 15.5h2.5"/></symbol>
  <symbol id="i-trash" viewBox="0 0 24 24"><path d="M4 7h16M10 7V4h4v3M6 7l1 13h10l1-13"/></symbol>
  <symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
  <symbol id="i-close" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></symbol>
  <symbol id="i-check" viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></symbol>
  <symbol id="i-alert" viewBox="0 0 24 24"><path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17v.5"/></symbol>
  <symbol id="i-info" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 11v5M12 8v.5"/></symbol>
  <symbol id="i-external" viewBox="0 0 24 24"><path d="M14 5h5v5M19 5l-8 8"/><path d="M17 14v5H5V7h5"/></symbol>
  <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></symbol>
  <symbol id="i-upload" viewBox="0 0 24 24"><path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v4h16v-4"/></symbol>
  <symbol id="i-globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.5 2.5 3.5 5.5 3.5 8.5s-1 6-3.5 8.5c-2.5-2.5-3.5-5.5-3.5-8.5s1-6 3.5-8.5z"/></symbol>
  <symbol id="i-back" viewBox="0 0 24 24"><path d="M14.5 6l-6 6 6 6"/></symbol>
  <symbol id="i-undo" viewBox="0 0 24 24"><path d="M9 14L4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></symbol>
  <symbol id="i-redo" viewBox="0 0 24 24"><path d="M15 14l5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 0 0 0 11H13"/></symbol>
  <symbol id="i-desktop" viewBox="0 0 24 24"><rect x="3" y="4.5" width="18" height="12" rx="1.5"/><path d="M8.5 20h7M12 16.5V20"/></symbol>
  <symbol id="i-tablet" viewBox="0 0 24 24"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M11 17.5h2"/></symbol>
  <symbol id="i-phone" viewBox="0 0 24 24"><rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 17.5h2"/></symbol>
  <symbol id="i-page" viewBox="0 0 24 24"><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v4h4"/></symbol>
  <symbol id="i-layers" viewBox="0 0 24 24"><path d="M12 4l8.5 4.5L12 13 3.5 8.5z"/><path d="M3.5 12.5L12 17l8.5-4.5"/><path d="M3.5 16.5L12 21l8.5-4.5"/></symbol>
  <symbol id="i-sliders" viewBox="0 0 24 24"><path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/></symbol>
  <symbol id="i-menu" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h10"/></symbol>
  <symbol id="i-drop" viewBox="0 0 24 24"><path d="M12 3.5s6 6.2 6 10.5a6 6 0 0 1-12 0c0-4.3 6-10.5 6-10.5z"/></symbol>
  <symbol id="i-history" viewBox="0 0 24 24"><path d="M4 12a8 8 0 1 0 2.4-5.7"/><path d="M4 4.5v3.8h3.8"/><path d="M12 8v4.5l3 1.8"/></symbol>
  <symbol id="i-image" viewBox="0 0 24 24"><rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-9 8.5"/></symbol>
  <symbol id="i-link" viewBox="0 0 24 24"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/></symbol>
  <symbol id="i-ul" viewBox="0 0 24 24"><path d="M9.5 7H20M9.5 12H20M9.5 17H20"/><g fill="currentColor" stroke="none"><circle cx="5" cy="7" r="1.3"/><circle cx="5" cy="12" r="1.3"/><circle cx="5" cy="17" r="1.3"/></g></symbol>
  <symbol id="i-ol" viewBox="0 0 24 24"><path d="M10 7h10M10 12h10M10 17h10"/><path d="M4 5.5l1.5-1V9.5M4 9.5h3M4 14.5c.4-.6 1-.9 1.6-.9.9 0 1.4.6 1.4 1.2 0 1-3 1.7-3 3.2h3"/></symbol>
  <symbol id="i-home" viewBox="0 0 24 24"><path d="M4 11l8-6.5 8 6.5"/><path d="M6 9.5V20h12V9.5"/></symbol>
  <symbol id="i-settings" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5.3 5.3l2.1 2.1M16.6 16.6l2.1 2.1M5.3 18.7l2.1-2.1M16.6 7.4l2.1-2.1"/></symbol>
  <symbol id="i-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></symbol>
</svg>`;

const ic = (name, cls = 'icon') => `<svg class="${cls}" aria-hidden="true" focusable="false"><use href="#i-${name}"/></svg>`;

/* ---------- Demo content (Kora Ceramics, Modern Store, accent forest) ---------- */
const PAGES = [
  { title: 'Home', slug: '/', status: 'changed', current: true },
  { title: 'About', slug: '/about', status: 'live' },
  { title: 'Shipping and returns', slug: '/shipping-and-returns', status: 'live' },
  { title: 'Contact', slug: '/contact', status: 'live' },
  { title: 'Studio visits', slug: '/studio-visits', status: 'draft', hidden: true },
];
const SECTIONS = [
  { name: 'Hero', sub: 'Thrown by hand, glazed in small batches.', id: 'hero' },
  { name: 'Product grid', sub: 'The collection · 8 products', id: 'shop' },
  { name: 'Text', sub: 'About Kora', id: 'about' },
  { name: 'Image with text', sub: 'Workshops this winter', hidden: true, id: 'workshops' },
  { name: 'Contact', sub: 'Questions about an order or a custom piece?', id: 'contact' },
];

/* ---------- Top bar ---------- */
const topBar = ({ state = 'saved', count = 3, undo = true } = {}) => {
  const stateText = {
    saved: '<span class="ed-state__long">Saved 1 min ago</span><span class="ed-state__short">Saved</span>',
    dirty: '<span class="ed-state__long">Unsaved changes</span><span class="ed-state__short">Unsaved</span>',
    saving: '<span>Saving…</span>',
    error: '<span class="ed-state__long">Not saved · <button type="button">2 fields need fixing</button></span><span class="ed-state__short"><button type="button">Not saved</button></span>',
  }[state];
  return `<header class="ed-top">
    <a class="ed-back" href="site-design.html"><svg class="icon" aria-hidden="true"><use href="#i-back"/></svg><span class="site-mark" style="background:#d9ece6;color:#075b50" aria-hidden="true">K</span><span class="ed-back__text"><span class="ed-back__name">Kora Ceramics</span><span class="ed-back__sub">Back to site admin</span></span><span class="sr-only"> (leave the editor)</span></a>
    <h1 class="sr-only">Editing Home</h1>
    <div class="ed-pagepick">
      <label class="sr-only" for="ed-page">Page you are editing</label>
      <select class="select" id="ed-page">${PAGES.map((p) => `<option${p.current ? ' selected' : ''}>${p.title}</option>`).join('')}</select>
    </div>
    <p class="ed-state" data-state="${state}" role="status">${stateText}</p>
    <div class="ed-top__devices">
      <div class="ed-devices" role="group" aria-label="Preview width">
        <button class="ed-ib" type="button" aria-pressed="true" title="Desktop, 1280 px wide">${ic('desktop')}<span class="sr-only">Desktop</span></button>
        <button class="ed-ib" type="button" aria-pressed="false" title="Tablet, 768 px wide">${ic('tablet')}<span class="sr-only">Tablet</span></button>
        <button class="ed-ib" type="button" aria-pressed="false" title="Phone, 390 px wide">${ic('phone')}<span class="sr-only">Phone</span></button>
        <span class="ed-devices__zoom" data-zoom title="The desktop page is scaled to fit">100%</span>
      </div>
    </div>
    <div class="ed-top__right">
      <div class="ed-top__history">
        <button class="ed-ib" type="button" title="Undo (Ctrl+Z)"${undo ? '' : ' disabled'}>${ic('undo')}<span class="sr-only">Undo</span></button>
        <button class="ed-ib" type="button" title="Redo (Ctrl+Shift+Z)" disabled>${ic('redo')}<span class="sr-only">Redo</span></button>
      </div>
      <a class="btn btn--ghost ed-top__preview" href="store-modern-home.html" target="_blank" rel="noopener">${ic('external')}<span class="ed-preview__text">Preview</span><span class="sr-only"> the saved draft (opens in a new tab)</span></a>
      <button class="btn btn--secondary ed-save${state === 'dirty' ? ' is-dirty' : ''}" type="button" title="Save draft (Ctrl+S)"><span class="ed-save__long">Save draft</span><span class="ed-save__short">Save</span></button>
      <button class="btn ed-publish" type="button" aria-haspopup="dialog">Publish${count ? `<span class="count" aria-label="${count} changes">${count}</span>` : ''}</button>
      <details class="menu account-menu">
        <summary class="account-btn" aria-label="Account menu"><span class="avatar">AS</span></summary>
        <div class="menu__list" role="menu">
          <a role="menuitem" href="dashboard.html">Your sites</a>
          <a role="menuitem" href="account-settings.html">Account settings</a>
          <hr>
          <form action="login.html"><button type="submit" role="menuitem">Log out</button></form>
        </div>
      </details>
    </div>
  </header>`;
};

/* ---------- Left panel: pages, sections, site ---------- */
const pageRow = (p) => {
  const badge = p.status === 'changed' ? '<span class="badge badge--warn">Changed</span>'
    : p.status === 'draft' ? '<span class="badge">Not published</span>' : '';
  return `<li class="ed-pg${p.current ? ' is-current' : ''}">
          <button class="ed-pg__main" type="button" title="${p.title} · ${p.slug}"${p.current ? ' aria-current="page"' : ''}><span class="ed-pg__title">${p.title}</span></button>
          ${p.hidden ? `<span class="ed-pg__hidden" title="Hidden from visitors">${ic('eye-off')}<span class="sr-only">Hidden from visitors</span></span>` : ''}${badge}
          <details class="menu ed-more"><summary aria-label="Actions for ${p.title}">${ic('more')}</summary><div class="menu__list" role="menu">
            <button type="button" role="menuitem">${ic('settings')}Page settings</button>
            <button type="button" role="menuitem">${ic('copy')}Duplicate</button>
            <button type="button" role="menuitem">${ic('history')}Published versions</button>
            ${p.slug === '/' ? '' : `<hr><button type="button" role="menuitem" class="is-bad">${ic('trash')}Delete page</button>`}
          </div></details>
        </li>`;
};

const secRow = (s, i, n, current) => `<li class="ed-sec${s.id === current ? ' is-current' : ''}${s.hidden ? ' is-hidden' : ''}${s.error ? ' has-error' : ''}" draggable="true">
          <button class="ed-sec__grip" type="button" aria-label="Reorder ${s.name}, position ${i + 1} of ${n}. Press the up or down arrow to move it.">${ic('grip')}</button>
          <button class="ed-sec__main" type="button"${s.id === current ? ' aria-current="true"' : ''}><span class="ed-sec__name">${s.name}</span><span class="ed-sec__sub">${s.hidden ? 'Hidden · ' : ''}${s.sub}</span></button>
          <span class="ed-sec__tools">
            <button class="ed-ib ed-move" type="button" aria-label="Move ${s.name} up"${i === 0 ? ' disabled' : ''}>${ic('up')}</button>
            <button class="ed-ib ed-move" type="button" aria-label="Move ${s.name} down"${i === n - 1 ? ' disabled' : ''}>${ic('down')}</button>
            <button class="ed-ib ed-eye" type="button" aria-pressed="${s.hidden ? 'true' : 'false'}" title="${s.hidden ? 'Hidden from visitors' : 'Hide from visitors'}">${ic(s.hidden ? 'eye-off' : 'eye')}<span class="sr-only">Hide ${s.name}</span></button>
            <details class="menu ed-more"><summary aria-label="More actions for ${s.name}">${ic('more')}</summary><div class="menu__list" role="menu">
              <button type="button" role="menuitem">${ic('copy')}Duplicate</button>
              <button type="button" role="menuitem">${ic('plus')}Add a section below</button>
              <hr><button type="button" role="menuitem" class="is-bad">${ic('trash')}Remove section</button>
            </div></details>
          </span>
        </li>`;

const globalRow = (name, sub, current = false) => `<li class="ed-sec ed-sec--global${current ? ' is-current' : ''}">
          <span class="ed-sec__kind" title="Shown on every page">${ic('globe')}</span>
          <button class="ed-sec__main" type="button"${current ? ' aria-current="true"' : ''}><span class="ed-sec__name">${name}</span><span class="ed-sec__sub">${sub}</span></button>
        </li>`;

const leftPanel = ({ current = 'hero', sections = SECTIONS, pageTitle = 'Home', siteCurrent = '' } = {}) => `<aside class="ed-left" id="ed-left" aria-label="Pages and sections">
      <section class="ed-group" data-part="pages" aria-labelledby="ed-pages-h">
        <div class="ed-group__head"><h2 id="ed-pages-h">Pages</h2>
          <span><button class="ed-ib ed-ib--sm" type="button" title="Add a page">${ic('plus')}<span class="sr-only">Add a page</span></button><button class="ed-ib ed-sheet-close" type="button" aria-label="Close pages">${ic('close')}</button></span></div>
        <ul class="ed-pages" role="list">
        ${PAGES.map((p) => pageRow({ ...p, current: p.title === pageTitle })).join('\n        ')}
        </ul>
      </section>
      <section class="ed-group" data-part="sections" aria-labelledby="ed-secs-h">
        <div class="ed-group__head"><h2 id="ed-secs-h">Sections <span>on ${pageTitle}</span></h2><button class="ed-ib ed-sheet-close" type="button" aria-label="Close sections">${ic('close')}</button></div>
        <ul class="ed-tree" role="list" aria-label="Above every page">
        ${globalRow('Announcement bar', 'Free delivery on orders over ₹1,500', current === 'announcement')}
        ${globalRow('Header', 'Kora Ceramics · 4 menu links', current === 'header')}
        </ul>
        ${sections.length ? `<ol class="ed-tree" aria-label="Sections on ${pageTitle}">
        ${sections.map((s, i) => secRow(s, i, sections.length, current)).join('\n        ')}
        </ol>` : `<p class="ed-empty-page">${pageTitle} has no sections yet. Add one to start, or copy another page.</p>`}
        <button class="ed-add" type="button" aria-haspopup="dialog">${ic('plus')}Add section</button>
        <ul class="ed-tree" role="list" aria-label="Below every page">
        ${globalRow('Footer', 'Handmade stoneware from Pune', current === 'footer')}
        </ul>
      </section>
      <section class="ed-group" data-part="site" aria-labelledby="ed-site-h">
        <div class="ed-group__head"><h2 id="ed-site-h">Site</h2></div>
        <ul class="ed-links" role="list">
          <li><button class="ed-link-row" type="button"${siteCurrent === 'menus' ? ' aria-current="true"' : ''}>${ic('menu')}Menus<small>Header 4 · Footer 5</small></button></li>
          <li><button class="ed-link-row" type="button"${siteCurrent === 'theme' ? ' aria-current="true"' : ''}>${ic('drop')}Theme<small>Modern Store</small></button></li>
          <li><button class="ed-link-row" type="button"${siteCurrent === 'revisions' ? ' aria-current="true"' : ''}>${ic('history')}Published versions</button></li>
        </ul>
      </section>
      <section class="ed-group ed-account" data-part="account" aria-label="Account">
        <ul class="ed-links" role="list">
          <li><a class="ed-link-row" href="dashboard.html">${ic('home')}Your sites</a></li>
          <li><a class="ed-link-row" href="account-settings.html">${ic('user')}Account settings<small>Aarti Shah</small></a></li>
        </ul>
      </section>
    </aside>`;

/* ---------- Settings panels ---------- */
const count = (n, max) => `<span class="ed-count">${n} / ${max}</span>`;
const textField = (id, label, value, max, { inline = true, area = false, rows = 3, error = '', hint = '' } = {}) => `<div class="field">
            <div class="ed-label-row"><label class="label" for="${id}">${label}</label>${count(value.length, max)}</div>
            ${error ? `<p class="error" id="${id}-err">${error}</p>` : ''}
            ${area
    ? `<textarea class="textarea" id="${id}" rows="${rows}" maxlength="${max}"${error ? ` aria-invalid="true" aria-describedby="${id}-err"` : ''}>${value}</textarea>`
    : `<input class="input" id="${id}" value="${value}" maxlength="${max}"${error ? ` aria-invalid="true" aria-describedby="${id}-err"` : ''}>`}
            ${hint ? `<p class="hint">${hint}</p>` : ''}
          </div>`;
const selectField = (id, label, options, selected) => `<div class="field">
            <label class="label" for="${id}">${label}</label>
            <select class="select" id="${id}">${options.map((o) => `<option${o === selected ? ' selected' : ''}>${o}</option>`).join('')}</select>
          </div>`;
const linkField = (id, label, kind, value = '') => `<fieldset class="ed-fieldset">
            <legend class="label">${label}</legend>
            <div class="seg">
              <label><input type="radio" name="${id}-kind" value="none"${kind === 'none' ? ' checked' : ''}><span>None</span></label>
              <label><input type="radio" name="${id}-kind" value="page"${kind === 'page' ? ' checked' : ''}><span>Page</span></label>
              <label><input type="radio" name="${id}-kind" value="url"${kind === 'url' ? ' checked' : ''}><span>Web address</span></label>
            </div>
            ${kind === 'page' ? `<label class="sr-only" for="${id}-page">Page</label><select class="select" id="${id}-page">${PAGES.map((p) => `<option${p.title === value ? ' selected' : ''}>${p.title}</option>`).join('')}</select>` : ''}
            ${kind === 'url' ? `<label class="sr-only" for="${id}-url">Web address</label><input class="input" id="${id}-url" value="${value}" inputmode="url" aria-describedby="${id}-url-hint"><p class="hint" id="${id}-url-hint">A path such as /products, or https://, mailto: or tel:</p>` : ''}
          </fieldset>`;
const rangeField = (id, label, value, min, max, unit) => `<div class="field">
            <div class="range-head"><label class="label" for="${id}">${label}</label><output for="${id}">${value}${unit}</output></div>
            <input type="range" id="${id}" min="${min}" max="${max}" value="${value}">
            <p class="hint range-ends" aria-hidden="true"><span>${min}${unit}</span><span>${max}${unit}</span></p>
          </div>`;
const imageField = (id, label, src, name, alt) => `<div class="field">
            <p class="label" id="${id}-l">${label}</p>
            <div class="ed-img" role="group" aria-labelledby="${id}-l">
              <span class="ed-img__thumb">${src ? `<img src="${src}" alt="">` : ic('image')}</span>
              <div class="ed-img__meta">
                <p class="ed-img__name">${src ? name : 'No picture'}</p>
                <p class="ed-img__alt${alt ? '' : ' is-missing'}">${src ? (alt ? `Alt text: ${alt}` : 'No alt text yet. Add it in the library.') : 'A designed placeholder shows until you choose one.'}</p>
                <div class="ed-img__actions"><button class="btn btn--secondary" type="button" aria-haspopup="dialog">${src ? 'Change' : 'Choose picture'}</button>${src ? '<button class="btn btn--ghost" type="button">Remove</button>' : ''}</div>
              </div>
            </div>
          </div>`;
const toggleField = (id, label, on, hint = '') => `<div class="switch-row">
            <div><label class="label" for="${id}">${label}</label>${hint ? `<p class="hint">${hint}</p>` : ''}</div>
            <span class="switch"><input type="checkbox" id="${id}"${on ? ' checked' : ''}><span></span></span>
          </div>`;

const panel = ({ title, sub, body, foot = '', more = true }) => `<aside class="ed-right" id="ed-right" aria-labelledby="ed-right-h">
        <div class="ed-right__head">
          <div class="ed-right__title"><h2 id="ed-right-h">${title}</h2>${sub ? `<p>${sub}</p>` : ''}</div>
          ${more ? `<details class="menu ed-more"><summary aria-label="More actions for ${title}">${ic('more')}</summary><div class="menu__list" role="menu"><button type="button" role="menuitem">${ic('copy')}Duplicate</button><button type="button" role="menuitem">${ic('plus')}Add a section below</button><hr><button type="button" role="menuitem" class="is-bad">${ic('trash')}Remove section</button></div></details>` : ''}
          <button class="ed-ib ed-right__close" type="button" aria-label="Close settings">${ic('close')}</button>
        </div>
        <div class="ed-right__body">
          ${body}
        </div>
        ${foot ? `<div class="ed-right__foot">${foot}</div>` : ''}
      </aside>`;

const sectionFoot = (name) => `<button class="btn btn--secondary" type="button" aria-pressed="false">${ic('eye-off')}Hide</button><button class="btn btn--secondary" type="button">${ic('copy')}Duplicate</button><button class="btn btn--danger" type="button">${ic('trash')}Remove<span class="sr-only"> ${name}</span></button>`;

const heroPanel = ({ error = false } = {}) => panel({
  title: 'Hero',
  sub: 'Home · section 1 of 5',
  body: `<p class="ed-intro">Click a heading or a line of text in the preview to type over it.</p>
          <div class="ed-fields">
          ${textField('f-heading', 'Heading', error ? '' : 'Thrown by hand, glazed in small batches.', 140, { error: error ? 'Heading cannot be empty.' : '' })}
          ${textField('f-text', 'Text under the heading', 'Stoneware bowls, cups and vases for the everyday table, made in our Pune studio and shipped across India.', 360, { area: true })}
          ${imageField('f-image', 'Picture', '../../public/images/demo/bowl-sage.svg', 'bowl-sage.webp · 1600 × 1200 px', 'Sage glazed serving bowl on a pale green ground')}
          ${selectField('f-layout', 'Layout', ['Template style', 'Text beside the picture', 'Picture below the text', 'Text on the picture', 'Text only'], 'Text beside the picture')}
          ${textField('f-btn', 'Button label', 'Shop the collection', 40)}
          ${linkField('f-btnlink', 'Button link', 'url', '/products')}
          ${textField('f-btn2', 'Second button label', '', 40)}
          ${linkField('f-btn2link', 'Second button link', 'none')}
          ${rangeField('f-height', 'Picture height', 440, 280, 700, ' px')}
          ${selectField('f-fit', 'Picture fit', ['Fill the area', 'Show the whole picture'], 'Fill the area')}
          ${rangeField('f-fx', 'Focal point across', 50, 0, 100, '%')}
          ${rangeField('f-fy', 'Focal point down', 42, 0, 100, '%')}
          </div>`,
  foot: sectionFoot('Hero'),
});

const richTextPanel = () => panel({
  title: 'Text',
  sub: 'Home · section 3 of 5',
  body: `<div class="ed-fields">
          ${textField('t-heading', 'Heading', 'About Kora', 140)}
          <div class="field">
            <p class="label" id="t-body-l">Text</p>
            <div class="ed-rte">
              <div class="ed-rte__bar" role="toolbar" aria-label="Text formatting" aria-controls="t-body">
                <button type="button" aria-pressed="true" title="Bold (Ctrl+B)"><span aria-hidden="true">B</span><span class="sr-only">Bold</span></button>
                <button type="button" aria-pressed="false" title="Italic (Ctrl+I)"><i aria-hidden="true">I</i><span class="sr-only">Italic</span></button>
                <button type="button" aria-pressed="false" title="Link">${ic('link')}<span class="sr-only">Link</span></button>
                <span class="ed-sep" aria-hidden="true"></span>
                <button type="button" aria-pressed="false" title="Bulleted list">${ic('ul')}<span class="sr-only">Bulleted list</span></button>
                <button type="button" aria-pressed="false" title="Numbered list">${ic('ol')}<span class="sr-only">Numbered list</span></button>
                <button type="button" aria-pressed="false" title="Heading"><span aria-hidden="true">H</span><span class="sr-only">Heading</span></button>
              </div>
              <div class="ed-rte__link"><label class="sr-only" for="t-link">Link address</label><input class="input" id="t-link" value="https://koraceramics.in/care" placeholder="https://… or /about"><button class="btn btn--sm" type="button">Apply</button><button class="btn btn--ghost btn--sm" type="button">Remove</button></div>
              <div class="ed-rte__area" id="t-body" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="t-body-l"><p>Kora is a <strong>two-person studio in Pune</strong>. Every piece is thrown on the wheel, trimmed by hand and fired twice in our own kiln.</p><ul><li>Batches of forty to sixty pieces</li><li>Next batch ready within three weeks</li></ul><p>Read how to <a href="#">care for your stoneware</a>.</p></div>
            </div>
          </div>
          ${selectField('t-width', 'Width', ['Reading width', 'Full width'], 'Reading width')}
          ${selectField('t-align', 'Alignment', ['Left', 'Centred'], 'Left')}
          <fieldset class="ed-fieldset">
            <legend class="label">Background</legend>
            <div class="ed-colors">
              <label class="ed-color ed-color--none"><input type="radio" name="t-bg"><span>Template default</span></label>
              <label class="ed-color" style="--c:#075b50"><input type="radio" name="t-bg"><span>Accent</span></label>
              <label class="ed-color" style="--c:#182623"><input type="radio" name="t-bg"><span>Dark</span></label>
              <label class="ed-color" style="--c:#ffffff"><input type="radio" name="t-bg" checked><span>Light</span></label>
              <label class="ed-color" style="--c:#f7f9f7"><input type="radio" name="t-bg"><span>Background</span></label>
            </div>
          </fieldset>
          ${textField('t-anchor', 'Section link name (optional)', 'about', 40, { hint: 'Lets menus link to this section, e.g. “about” for /#about.' })}
          </div>`,
  foot: sectionFoot('Text'),
});

const productsPanel = () => panel({
  title: 'Product grid',
  sub: 'Home · section 2 of 5',
  body: `<div class="ed-fields">
          ${textField('p-heading', 'Heading', 'The collection', 140)}
          <div class="field">
            <div class="ed-label-row"><p class="label" id="p-list-l">Products</p><span class="ed-count">3 of 12</span></div>
            <ol class="ed-prods" aria-labelledby="p-list-l">
              <li class="ed-prod"><img class="ed-prod__thumb" src="../../public/images/demo/mug-ink.svg" alt=""><span class="ed-prod__text"><span class="ed-prod__name">Ink mug</span><span class="ed-prod__meta">₹890 · Published</span></span><button class="ed-ib" type="button" aria-label="Move Ink mug up" disabled>${ic('up')}</button><button class="ed-ib" type="button" aria-label="Move Ink mug down">${ic('down')}</button><button class="ed-ib ed-ib--bad" type="button" aria-label="Remove Ink mug">${ic('close')}</button></li>
              <li class="ed-prod"><img class="ed-prod__thumb" src="../../public/images/demo/vase-sand.svg" alt=""><span class="ed-prod__text"><span class="ed-prod__name">Sand bud vase</span><span class="ed-prod__meta">₹1,450 · Published</span></span><button class="ed-ib" type="button" aria-label="Move Sand bud vase up">${ic('up')}</button><button class="ed-ib" type="button" aria-label="Move Sand bud vase down">${ic('down')}</button><button class="ed-ib ed-ib--bad" type="button" aria-label="Remove Sand bud vase">${ic('close')}</button></li>
              <li class="ed-prod"><img class="ed-prod__thumb" src="../../public/images/demo/plate-clay.svg" alt=""><span class="ed-prod__text"><span class="ed-prod__name">Clay dinner plate</span><span class="ed-prod__meta">₹1,100 · Draft, hidden in the shop</span></span><button class="ed-ib" type="button" aria-label="Move Clay dinner plate up">${ic('up')}</button><button class="ed-ib" type="button" aria-label="Move Clay dinner plate down" disabled>${ic('down')}</button><button class="ed-ib ed-ib--bad" type="button" aria-label="Remove Clay dinner plate">${ic('close')}</button></li>
            </ol>
            <div class="ed-search" style="margin-top:6px">${ic('search')}<label class="sr-only" for="p-q">Search your products</label><input class="input" id="p-q" type="search" value="jug" placeholder="Search your products" autocomplete="off"></div>
            <ul class="ed-results" role="list" aria-label="Matching products">
              <li><button class="ed-result" type="button" aria-pressed="false"><img class="ed-prod__thumb" src="../../public/images/demo/jug-stone.svg" alt=""><span class="ed-prod__text"><span class="ed-prod__name">Stone pouring jug</span><span class="ed-prod__meta">₹1,980</span></span><span class="ed-result__tick">${ic('plus')}</span></button></li>
              <li><button class="ed-result" type="button" aria-pressed="false"><img class="ed-prod__thumb" src="../../public/images/demo/cups-stack.svg" alt=""><span class="ed-prod__text"><span class="ed-prod__name">Milk jug and three cups</span><span class="ed-prod__meta">₹2,600</span></span><span class="ed-result__tick">${ic('plus')}</span></button></li>
            </ul>
            <p class="hint">Products show in this order. Drafts are left out on the live site.</p>
          </div>
          ${selectField('p-cols', 'Products per row on desktop', ['3', '4'], '4')}
          ${toggleField('p-price', 'Show prices', true)}
          </div>`,
  foot: sectionFoot('Product grid'),
});

const footerPanel = () => panel({
  title: 'Footer',
  sub: 'On every page',
  more: false,
  body: `<div class="ed-fields">
          ${textField('ft-heading', 'Name in the footer', 'Kora Ceramics', 80)}
          ${textField('ft-text', 'Footer text', 'Handmade stoneware from Pune. Prices include GST.', 280, { area: true, rows: 2 })}
          ${textField('ft-email', 'Contact email (optional)', 'hello@koraceramics.in', 254)}
          ${toggleField('ft-menu', 'Show the footer menu', true)}
          </div>
          <div class="ed-sub">
            <div class="ed-items__head"><h3>Social links</h3><span>2 of 8</span></div>
            <ol class="ed-items">
              <li><div class="ed-item"><div class="ed-item__head"><button class="ed-item__toggle" type="button" aria-expanded="true"><span class="ed-item__name">Instagram <small>· instagram.com/koraceramics</small></span></button><button class="ed-ib" type="button" aria-label="Move Instagram up" disabled>${ic('up')}</button><button class="ed-ib" type="button" aria-label="Move Instagram down">${ic('down')}</button><button class="ed-ib ed-ib--bad" type="button" aria-label="Remove Instagram">${ic('trash')}</button></div>
                <div class="ed-item__body ed-fields">
                  ${selectField('ft-net1', 'Network', ['Instagram', 'Facebook', 'X', 'YouTube', 'Pinterest', 'WhatsApp'], 'Instagram')}
                  ${linkField('ft-link1', 'Profile address', 'url', 'https://instagram.com/koraceramics')}
                </div></div></li>
              <li><div class="ed-item"><div class="ed-item__head"><button class="ed-item__toggle" type="button" aria-expanded="false"><span class="ed-item__name">Pinterest <small>· pinterest.com/koraceramics</small></span></button><button class="ed-ib" type="button" aria-label="Move Pinterest up">${ic('up')}</button><button class="ed-ib" type="button" aria-label="Move Pinterest down" disabled>${ic('down')}</button><button class="ed-ib ed-ib--bad" type="button" aria-label="Remove Pinterest">${ic('trash')}</button></div></div></li>
            </ol>
            <button class="ed-add-item" type="button">${ic('plus')}Add social link</button>
          </div>`,
});

const pageSettingsPanel = () => panel({
  title: 'Page settings',
  sub: 'Studio visits · not published yet',
  more: false,
  body: `<div class="ed-fields">
          ${textField('pg-title', 'Page title', 'Studio visits', 120)}
          <div class="field">
            <label class="label" for="pg-slug">Address</label>
            <div class="input-affix"><span class="affix">/</span><input class="input" id="pg-slug" value="studio-visits" maxlength="80" aria-describedby="pg-slug-h"></div>
            <p class="hint" id="pg-slug-h">kora-ceramics.studiosites.in/studio-visits · lower-case letters, numbers and dashes</p>
          </div>
          ${toggleField('pg-vis', 'Visitors can open this page', false, 'Hidden pages answer “page not found”, even after you publish.')}
          </div>
          <div class="ed-sub ed-fields">
            <h3>Search engines</h3>
            ${textField('pg-seo-t', 'SEO title', 'Studio visits · Kora Ceramics', 70, { hint: 'Empty uses the page title.' })}
            ${textField('pg-seo-d', 'SEO description', 'Visit our Pune studio on Saturdays: watch a firing and pick seconds at a lower price.', 160, { area: true, rows: 3 })}
          </div>`,
  foot: `<button class="btn btn--secondary" type="button">${ic('copy')}Duplicate page</button><button class="btn btn--danger" type="button">${ic('trash')}Delete page</button>`,
});

const ACCENTS = [['template', '#075b50', 'Template'], ['forest', '#075b50', 'Forest'], ['navy', '#194c71', 'Navy'], ['plum', '#623044', 'Plum'], ['teal', '#0f6b6b', 'Teal'], ['sunset', '#a23b1e', 'Sunset'], ['berry', '#7b1e52', 'Berry'], ['slate', '#37474f', 'Slate']];
const themePanel = () => panel({
  title: 'Theme',
  sub: 'Template, colour and search · every page',
  more: false,
  body: `<fieldset class="ed-fieldset">
            <legend class="label">Template</legend>
            <div class="tpl-pick tpl-pick--compact">
              <label class="tpl-card"><input type="radio" name="th-tpl" checked><span class="tpl-card__shot" style="background-image:url(&quot;../../public/images/templates/ecommerce-modern-store.png&quot;)" aria-hidden="true"></span><span class="tpl-card__body"><strong>Modern Store<span class="tpl-card__tick">In use</span></strong><span>A crisp, product-first storefront.</span></span></label>
              <label class="tpl-card"><input type="radio" name="th-tpl"><span class="tpl-card__shot" style="background-image:url(&quot;../../public/images/templates/ecommerce-editorial-boutique.png&quot;)" aria-hidden="true"></span><span class="tpl-card__body"><strong>Editorial Boutique<span class="tpl-card__tick">In use</span></strong><span>An editorial setting for a focused collection.</span></span></label>
            </div>
            <p class="hint">Changes the fonts, colours and layout of every page. Your words and pictures stay.</p>
          </fieldset>
          <fieldset class="ed-fieldset ed-sub">
            <legend class="label">Accent colour</legend>
            <div class="accent-pick">${ACCENTS.map(([k, hex, name]) => `<label class="swatch"><input type="radio" name="accent" value="${k}"${k === 'forest' ? ' checked' : ''}><span style="--c:${hex}"></span><small>${name}</small></label>`).join('')}</div>
            <p class="hint">Buttons, links and highlights. Every colour here is dark enough for white text on it.</p>
          </fieldset>
          <div class="ed-sub ed-fields">
            <h3>Search engines</h3>
            ${textField('th-seo-t', 'Site title', 'Kora Ceramics · handmade stoneware from Pune', 70, { hint: 'Used when a page has no SEO title of its own.' })}
            ${textField('th-seo-d', 'Site description', 'Stoneware bowls, cups and vases thrown by hand in Pune and shipped across India.', 160, { area: true, rows: 3 })}
          </div>`,
});

const menusPanel = () => panel({
  title: 'Menus',
  sub: 'Header and footer, on every page',
  more: false,
  body: `<div class="seg" role="group" aria-label="Menu"><label><input type="radio" name="menu-which" checked><span>Header · 4</span></label><label><input type="radio" name="menu-which"><span>Footer · 5</span></label></div>
          <ol class="ed-items" style="margin-top:14px">
            <li><div class="ed-item"><div class="ed-item__head"><button class="ed-item__toggle" type="button" aria-expanded="false"><span class="ed-item__name">Shop <small>· /products</small></span></button><button class="ed-ib" type="button" aria-label="Move Shop up" disabled>${ic('up')}</button><button class="ed-ib" type="button" aria-label="Move Shop down">${ic('down')}</button><button class="ed-ib ed-ib--bad" type="button" aria-label="Remove Shop">${ic('trash')}</button></div></div></li>
            <li><div class="ed-item"><div class="ed-item__head"><button class="ed-item__toggle" type="button" aria-expanded="true"><span class="ed-item__name">About <small>· About page</small></span></button><button class="ed-ib" type="button" aria-label="Move About up">${ic('up')}</button><button class="ed-ib" type="button" aria-label="Move About down">${ic('down')}</button><button class="ed-ib ed-ib--bad" type="button" aria-label="Remove About">${ic('trash')}</button></div>
              <div class="ed-item__body ed-fields">
                ${textField('m-label', 'Label', 'About', 60)}
                ${linkField('m-link', 'Link', 'page', 'About')}
                <ol class="ed-items">
                  <li><div class="ed-item"><div class="ed-item__head"><button class="ed-item__toggle" type="button" aria-expanded="false"><span class="ed-item__name">Studio visits <small>· Studio visits page</small></span></button><button class="ed-ib ed-ib--bad" type="button" aria-label="Remove Studio visits">${ic('trash')}</button></div></div></li>
                </ol>
                <button class="ed-add-item" type="button">${ic('plus')}Add a link under About</button>
              </div></div></li>
            <li><div class="ed-item"><div class="ed-item__head"><button class="ed-item__toggle" type="button" aria-expanded="false"><span class="ed-item__name">Shipping <small>· Shipping and returns page</small></span></button><button class="ed-ib" type="button" aria-label="Move Shipping up">${ic('up')}</button><button class="ed-ib" type="button" aria-label="Move Shipping down">${ic('down')}</button><button class="ed-ib ed-ib--bad" type="button" aria-label="Remove Shipping">${ic('trash')}</button></div></div></li>
            <li><div class="ed-item"><div class="ed-item__head"><button class="ed-item__toggle" type="button" aria-expanded="false"><span class="ed-item__name">Contact <small>· Contact page</small></span></button><button class="ed-ib" type="button" aria-label="Move Contact up">${ic('up')}</button><button class="ed-ib" type="button" aria-label="Move Contact down" disabled>${ic('down')}</button><button class="ed-ib ed-ib--bad" type="button" aria-label="Remove Contact">${ic('trash')}</button></div></div></li>
          </ol>
          <button class="ed-add-item" type="button">${ic('plus')}Add menu link</button>
          <p class="hint" style="margin-top:12px">Up to 40 links. Header links can hold one level of links under them.</p>`,
});

const revisionsPanel = () => panel({
  title: 'Published versions',
  sub: 'Home',
  more: false,
  body: `<div class="field"><label class="label" for="rv-doc">Versions of</label><select class="select" id="rv-doc"><option selected>Home</option><option>About</option><option>Shipping and returns</option><option>Contact</option><option>Header, footer, menus and colour</option></select></div>
          <ol class="ed-revs" style="margin-top:14px">
            <li class="ed-rev"><span class="ed-rev__text"><span class="ed-rev__when">2 Dec at 16:40</span><span class="ed-rev__by">Aarti Shah · live now</span></span><span class="badge badge--ok">Live</span></li>
            <li class="ed-rev"><span class="ed-rev__text"><span class="ed-rev__when">28 Nov at 11:05</span><span class="ed-rev__by">Rohan Mehta</span></span><button class="btn btn--secondary" type="button">Restore<span class="sr-only"> the version of 28 Nov</span></button></li>
            <li class="ed-rev"><span class="ed-rev__text"><span class="ed-rev__when">21 Nov at 09:12</span><span class="ed-rev__by">Aarti Shah</span></span><button class="btn btn--secondary" type="button">Restore<span class="sr-only"> the version of 21 Nov</span></button></li>
            <li class="ed-rev"><span class="ed-rev__text"><span class="ed-rev__when">14 Nov at 18:30</span><span class="ed-rev__by">Aarti Shah · first publish</span></span><button class="btn btn--secondary" type="button">Restore<span class="sr-only"> the version of 14 Nov</span></button></li>
          </ol>
          <p class="hint" style="margin-top:14px">Restoring copies that version into your draft. Visitors keep seeing the live version until you publish. The newest 30 versions are kept.</p>`,
});

/* ---------- Canvas, bottom bar ---------- */
const canvas = () => `<main class="ed-canvas" id="ed-canvas" aria-label="Live preview of Home">
        <div class="ed-stage"><div class="ed-device" data-width="1280"><iframe src="store-modern-home.html?editing=1" title="Home, editable preview"></iframe></div></div>
      </main>`;

const bottomBar = (sheet) => `<nav class="ed-bottom" aria-label="Editor panels">
    <button type="button" aria-controls="ed-left" aria-expanded="${sheet === 'pages'}">${ic('page')}Pages</button>
    <button type="button" aria-controls="ed-left" aria-expanded="${sheet === 'sections'}">${ic('layers')}Sections</button>
    <button type="button" aria-controls="ed-right" aria-expanded="${sheet === 'settings'}">${ic('sliders')}<span class="ed-bottom__sel">Settings</span><span class="sr-only"> for Hero</span></button>
  </nav>`;

const editor = ({ sheet = '', right = heroPanel(), left = leftPanel(), top = topBar(), overlay = '' } = {}) => `<div class="ed" data-sheet="${sheet}" data-panel="open">
  ${top}
  ${left}
  <div class="ed-work">
      ${canvas()}
      ${right}
  </div>
  ${sheet ? '<div class="ed-scrim" aria-hidden="true"></div>' : ''}
  ${bottomBar(sheet)}
  ${overlay}
</div>`;

/* The design file stands in for resources/js/editor.js: fit the desktop width, mark the sample
 * storefront up the way the real preview is (section wrappers, data-field), load the real frame
 * script and select the hero. */
const DEMO_SCRIPT = `<script>
(function () {
  var frame = document.querySelector('.ed-device iframe');
  if (!frame) return;
  var device = frame.parentElement, stage = device.parentElement, zoom = document.querySelector('[data-zoom]');
  function fit() {
    if (window.innerWidth < 990) { device.classList.remove('is-scaled'); device.removeAttribute('style'); return; }
    var cs = getComputedStyle(stage), w = Number(device.dataset.width || 1280);
    var aw = stage.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
    var ah = stage.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
    var s = Math.min(1, (aw - 2) / w);
    device.classList.toggle('is-scaled', s < 1);
    device.style.setProperty('--s', s); device.style.setProperty('--fw', w + 'px'); device.style.setProperty('--fh', ((ah - 2) / s) + 'px');
    device.style.setProperty('--dw', Math.round(w * s + 2) + 'px'); device.style.setProperty('--dh', ah + 'px');
    if (zoom) zoom.textContent = Math.round(s * 100) + '%';
  }
  fit(); window.addEventListener('resize', fit);
  frame.addEventListener('load', function () {
    var d = frame.contentDocument; if (!d) return;
    function wrap(el, id, type, name) { if (!el) return; var w = d.createElement('div'); w.className = 'ed-section' + (id === 'workshops' ? ' is-hidden' : ''); w.dataset.sectionId = id; w.dataset.sectionType = type; w.dataset.sectionName = name; el.parentNode.insertBefore(w, el); w.appendChild(el); }
    function field(sel, path) { var el = d.querySelector(sel); if (el) el.setAttribute('data-field', path); }
    field('.sf-hero h1', 'heading'); field('.sf-hero p', 'text'); field('.sf-hero__media img', 'image'); field('#shop-title', 'heading'); field('#about-title', 'heading'); field('#contact-title', 'heading'); field('.sf-announce', 'text'); field('.sf-footer__brand', 'heading');
    wrap(d.querySelector('.sf-announce'), 'announcement', 'announcement', 'Announcement bar');
    wrap(d.querySelector('.sf-header'), 'header', 'header', 'Header');
    wrap(d.querySelector('.sf-hero'), 'hero', 'hero', 'Hero');
    wrap(d.querySelector('#shop'), 'shop', 'product-grid', 'Product grid');
    wrap(d.querySelector('#about'), 'about', 'rich-text', 'Text');
    wrap(d.querySelector('#contact'), 'contact', 'contact', 'Contact');
    wrap(d.querySelector('.sf-footer'), 'footer', 'footer', 'Footer');
    var s = d.createElement('script'); s.type = 'module'; s.src = '../../resources/js/editor-frame.js';
    s.onload = function () { setTimeout(function () { frame.contentWindow.postMessage({ type: 'select', sectionId: 'hero', scroll: false }, location.origin); }, 60); };
    d.head.appendChild(s);
  });
})();
</script>`;

const page = (title, body, { states = '', script = true } = {}) => `${head(title)}
<body>
<a class="skip-link" href="#ed-canvas">Skip to the preview</a>
${SPRITE}
${body}
${states}
${script ? DEMO_SCRIPT : ''}
</body>
</html>
`;

const divider = (label) => `<p class="state-divider">${label}</p>`;
const mock = (cap, inner, cls = '') => `<div><p class="ed-mock__cap">${cap}</p><div class="ed-mock ${cls}">${inner}</div></div>`;

/* ---------- Dialog pieces ---------- */
const overlay = (dialog) => `<div class="ed-overlay">${dialog}</div>`;

const LIB = [
  ['intro', 'Intro', [
    ['Hero', 'A large heading with a picture and up to two buttons.', 'hero'],
    ['Banner', 'One short line on a coloured band, with a button.', 'banner'],
  ]],
  ['text', 'Text', [
    ['Text', 'A heading and formatted paragraphs, lists and links.', 'text'],
    ['Columns', 'Two to four short columns, each with a heading.', 'columns'],
    ['Questions and answers', 'Questions that open to show their answers.', 'faq'],
  ]],
  ['media', 'Pictures', [
    ['Image with text', 'A picture beside a heading, text and a button.', 'split'],
    ['Gallery', 'A grid of pictures with optional captions.', 'gallery'],
  ]],
  ['commerce', 'Shop', [
    ['Product grid', 'Products you choose, or your newest, in a grid.', 'grid'],
    ['Featured product', 'One product with its picture, price and Add to cart.', 'featured'],
  ]],
  ['people', 'People', [
    ['Testimonials', 'Short quotes from customers, with their names.', 'quotes'],
  ]],
  ['contact', 'Contact', [
    ['Contact', 'Your email, phone and address, with a button to write.', 'contact'],
  ]],
];
const ART = {
  hero: '<rect class="s" x="1" y="1" width="82" height="52" rx="4"/><rect class="f" x="8" y="14" width="30" height="4" rx="1"/><rect class="f" x="8" y="21" width="24" height="4" rx="1"/><rect class="a" x="8" y="32" width="14" height="6" rx="1.5"/><rect class="a" x="46" y="8" width="30" height="38" rx="2"/>',
  banner: '<rect class="s" x="1" y="1" width="82" height="52" rx="4"/><rect class="a" x="1" y="18" width="82" height="18"/><rect class="f" x="10" y="25" width="36" height="4" rx="1"/><rect class="s" x="58" y="23" width="16" height="8" rx="1.5"/>',
  text: '<rect class="s" x="1" y="1" width="82" height="52" rx="4"/><rect class="f" x="20" y="10" width="30" height="4" rx="1"/><path d="M20 21h44M20 27h44M20 33h38M20 39h42"/>',
  columns: '<rect class="s" x="1" y="1" width="82" height="52" rx="4"/><rect class="f" x="8" y="12" width="16" height="3" rx="1"/><rect class="f" x="34" y="12" width="16" height="3" rx="1"/><rect class="f" x="60" y="12" width="16" height="3" rx="1"/><path d="M8 21h18M8 26h16M34 21h18M34 26h15M60 21h17M60 26h14"/>',
  faq: '<rect class="s" x="1" y="1" width="82" height="52" rx="4"/><rect class="f" x="10" y="10" width="34" height="3" rx="1"/><path d="M10 20h64M10 30h64M10 40h64"/><path d="M70 15l2 2 2-2M70 25l2 2 2-2M70 35l2 2 2-2"/>',
  split: '<rect class="s" x="1" y="1" width="82" height="52" rx="4"/><rect class="a" x="8" y="8" width="32" height="38" rx="2"/><rect class="f" x="48" y="16" width="26" height="4" rx="1"/><path d="M48 26h26M48 31h22"/><rect class="a" x="48" y="37" width="12" height="5" rx="1.5"/>',
  gallery: '<rect class="s" x="1" y="1" width="82" height="52" rx="4"/><rect class="a" x="8" y="9" width="20" height="16" rx="1.5"/><rect class="a" x="32" y="9" width="20" height="16" rx="1.5"/><rect class="a" x="56" y="9" width="20" height="16" rx="1.5"/><rect class="a" x="8" y="29" width="20" height="16" rx="1.5"/><rect class="a" x="32" y="29" width="20" height="16" rx="1.5"/><rect class="a" x="56" y="29" width="20" height="16" rx="1.5"/>',
  grid: '<rect class="s" x="1" y="1" width="82" height="52" rx="4"/><rect class="a" x="7" y="9" width="15" height="15" rx="1.5"/><rect class="a" x="26" y="9" width="15" height="15" rx="1.5"/><rect class="a" x="45" y="9" width="15" height="15" rx="1.5"/><rect class="a" x="64" y="9" width="13" height="15" rx="1.5"/><path d="M7 29h10M26 29h10M45 29h10M64 29h9"/><rect class="a" x="7" y="35" width="15" height="12" rx="1.5"/><rect class="a" x="26" y="35" width="15" height="12" rx="1.5"/><rect class="a" x="45" y="35" width="15" height="12" rx="1.5"/><rect class="a" x="64" y="35" width="13" height="12" rx="1.5"/>',
  featured: '<rect class="s" x="1" y="1" width="82" height="52" rx="4"/><rect class="a" x="8" y="8" width="34" height="38" rx="2"/><rect class="f" x="50" y="12" width="22" height="4" rx="1"/><path d="M50 21h14"/><rect class="f" x="50" y="34" width="24" height="7" rx="1.5"/>',
  quotes: '<rect class="s" x="1" y="1" width="82" height="52" rx="4"/><path d="M10 14h26M10 19h22M10 24h24M48 14h26M48 19h22M48 24h24"/><circle class="a" cx="13" cy="36" r="4"/><circle class="a" cx="51" cy="36" r="4"/><path d="M20 36h12M58 36h12"/>',
  contact: '<rect class="s" x="1" y="1" width="82" height="52" rx="4"/><rect class="f" x="10" y="13" width="34" height="4" rx="1"/><path d="M10 24h28M10 30h22"/><rect class="a" x="56" y="20" width="18" height="8" rx="1.5"/>',
};
const libraryDialog = () => `<dialog class="dialog ed-dialog ed-dialog--wide dialog--static" open aria-labelledby="lib-h">
    <div class="ed-dialog__inner">
      <div class="ed-dialog__head"><div style="flex:1;min-width:0"><h2 id="lib-h">Add a section</h2><p>It goes after Hero on Home. You can move it later.</p></div><button class="ed-ib" type="button" aria-label="Close">${ic('close')}</button></div>
      <div class="ed-lib">
        <nav class="ed-lib__nav" aria-label="Section groups">
          <a href="#lib-all" aria-current="true">All<small>11</small></a>
          ${LIB.map(([k, name, items]) => `<a href="#lib-${k}">${name}<small>${items.length}</small></a>`).join('\n          ')}
        </nav>
        <div class="ed-lib__main">
          <div class="ed-search ed-lib__search">${ic('search')}<label class="sr-only" for="lib-q">Search sections</label><input class="input" id="lib-q" type="search" placeholder="Search sections, for example “questions”"></div>
          ${LIB.map(([k, name, items]) => `<section class="ed-lib__group" id="lib-${k}" aria-labelledby="lib-${k}-h">
            <h3 id="lib-${k}-h">${name}</h3>
            <ul class="ed-lib__list" role="list">
              ${items.map(([n, d, art]) => `<li><button class="ed-lib-card" type="button"><span class="ed-lib-card__art" aria-hidden="true"><svg viewBox="0 0 84 54">${ART[art]}</svg></span><span><strong>${n}</strong><span>${d}</span></span></button></li>`).join('\n              ')}
            </ul>
          </section>`).join('\n          ')}
        </div>
      </div>
    </div>
  </dialog>`;

const mediaDialog = () => `<dialog class="dialog ed-dialog ed-dialog--wide dialog--static" open aria-labelledby="media-h">
    <div class="ed-dialog__inner">
      <div class="ed-dialog__head"><div style="flex:1;min-width:0"><h2 id="media-h">Choose a picture</h2><p>For Hero · Picture</p></div><button class="ed-ib" type="button" aria-label="Close">${ic('close')}</button></div>
      <div class="ed-media">
        <div class="ed-media__main ed-drop">
          <div class="ed-media__bar">
            <label class="btn btn--secondary" for="media-file">${ic('upload')}Upload pictures</label><input class="sr-only" id="media-file" type="file" accept="image/jpeg,image/png,image/webp" multiple>
            <p class="hint">JPG, PNG or WebP, up to 8 MB each. Drop files here too. Large pictures are resized for every screen.</p>
          </div>
          <ul class="ed-grid" role="list" aria-label="Your pictures, newest first">
            <li><div class="ed-tile ed-tile--up" role="status"><img src="../../public/images/demo/cloth-fold.svg" alt=""><span>cloth-fold.jpg</span><div class="meter__track" role="progressbar" aria-label="Uploading cloth-fold.jpg" aria-valuenow="64" aria-valuemin="0" aria-valuemax="100"><div class="meter__fill" style="width:64%"></div></div><span class="num" style="font-weight:500;color:var(--muted)">64% of 3.1 MB</span></div></li>
            <li><div class="ed-tile ed-tile--up ed-tile--bad" role="alert"><span>studio-day.png is 11.2 MB. Pictures can be up to 8 MB.</span></div></li>
            <li><button class="ed-tile" type="button" aria-pressed="true"><img src="../../public/images/demo/bowl-sage.svg" alt=""><span class="sr-only">Sage glazed serving bowl on a pale green ground</span></button></li>
            <li><button class="ed-tile" type="button" aria-pressed="false"><img src="../../public/images/demo/vase-sand.svg" alt=""><span class="sr-only">Sand bud vase</span></button></li>
            <li><button class="ed-tile" type="button" aria-pressed="false"><img src="../../public/images/demo/mug-ink.svg" alt=""><span class="sr-only">Ink mug</span></button></li>
            <li><button class="ed-tile" type="button" aria-pressed="false"><img src="../../public/images/demo/plate-clay.svg" alt=""><span class="ed-tile__noalt">No alt text</span><span class="sr-only">plate-clay.webp, no alt text</span></button></li>
            <li><button class="ed-tile" type="button" aria-pressed="false"><img src="../../public/images/demo/jug-stone.svg" alt=""><span class="sr-only">Stone pouring jug</span></button></li>
            <li><button class="ed-tile" type="button" aria-pressed="false"><img src="../../public/images/demo/cups-stack.svg" alt=""><span class="sr-only">Three stacking cups</span></button></li>
            <li><button class="ed-tile" type="button" aria-pressed="false"><img src="../../public/images/demo/studio-window.svg" alt=""><span class="sr-only">The studio window in the morning</span></button></li>
            <li><button class="ed-tile" type="button" aria-pressed="false"><img src="../../public/images/demo/paper-diptych.svg" alt=""><span class="ed-tile__noalt">No alt text</span><span class="sr-only">paper-diptych.webp, no alt text</span></button></li>
          </ul>
          <div class="ed-media__more"><button class="btn btn--secondary btn--sm" type="button">Show more pictures</button></div>
        </div>
        <aside class="ed-media__aside is-open" aria-labelledby="media-sel-h">
          <h3 class="sr-only" id="media-sel-h">Selected picture</h3>
          <div class="ed-media__preview"><img src="../../public/images/demo/bowl-sage.svg" alt=""></div>
          <p class="ed-media__facts">bowl-sage.webp · 1600 × 1200 px · 412 KB</p>
          <div class="field">
            <div class="ed-label-row"><label class="label" for="media-alt">Alt text</label>${count(46, 200)}</div>
            <textarea class="textarea" id="media-alt" rows="3" maxlength="200" aria-describedby="media-alt-h">Sage glazed serving bowl on a pale green ground</textarea>
            <p class="hint" id="media-alt-h">Say what the picture shows for people who cannot see it. Saved for every place the picture is used.</p>
            <div><button class="btn btn--secondary btn--sm" type="button">Save alt text</button></div>
          </div>
          <div class="alert alert--bad" role="alert">${ic('alert')}<div><strong>This picture is in use, so it was not deleted.</strong> It shows on:<ul><li>Home</li><li>About</li></ul>Choose another picture there first.</div></div>
          <button class="btn btn--danger btn--sm ed-media__del" type="button">${ic('trash')}Delete picture</button>
        </aside>
      </div>
      <div class="dialog__foot"><p class="grow">1 picture selected</p><button class="btn btn--secondary" type="button">Cancel</button><button class="btn" type="button">Use this picture</button></div>
    </div>
  </dialog>`;

const publishDialog = ({ nothing = false, pending = false } = {}) => `<dialog class="dialog ed-dialog${nothing ? '' : ''} dialog--static" open aria-labelledby="pub-h${nothing ? '-0' : ''}">
    <div class="ed-dialog__inner">
      <div class="ed-dialog__head"><div style="flex:1;min-width:0"><h2 id="pub-h${nothing ? '-0' : ''}">${nothing ? 'Everything is live' : 'Publish 3 changes?'}</h2><p>${nothing ? 'Your drafts match kora-ceramics.studiosites.in.' : 'Visitors to kora-ceramics.studiosites.in see them straight away.'}</p></div><button class="ed-ib" type="button" aria-label="Close">${ic('close')}</button></div>
      <div class="ed-dialog__body">
        ${nothing ? '<p class="hint">There is nothing new to publish. Edit a page and save it, then publish here.</p>' : `<ul class="ed-changes" role="list">
          <li class="ed-change"><span class="ed-change__text"><strong>Home</strong><span>Changed since 2 Dec at 16:40</span></span><span class="badge badge--warn">Changed</span></li>
          <li class="ed-change"><span class="ed-change__text"><strong>Studio visits</strong><span>New page · hidden, visitors get “page not found”</span></span><span class="badge">First publish</span></li>
          <li class="ed-change"><span class="ed-change__text"><strong>Header, footer, menus and colour</strong><span>Changed since 2 Dec at 16:40</span></span><span class="badge badge--warn">Changed</span></li>
        </ul>
        <div class="ed-publish-note">
          <p>${ic('info')}<span>Your unsaved edits on Home are saved first.</span></p>
          <p>${ic('check')}<span>About, Shipping and returns and Contact have no changes and stay as they are.</span></p>
          <p>${ic('history')}<span>The live versions are kept, so you can restore any of them later.</span></p>
        </div>`}
      </div>
      <div class="dialog__foot">${nothing ? '<button class="btn" type="button">Close</button>' : `<button class="btn btn--secondary" type="button">Cancel</button><button class="btn${pending ? ' is-pending' : ''}" type="button"${pending ? ' aria-busy="true"' : ''}>Publish 3 changes</button>`}</div>
    </div>
  </dialog>`;

const addPageDialog = () => `<dialog class="dialog ed-dialog dialog--static" open aria-labelledby="add-h">
    <form class="ed-dialog__inner">
      <div class="ed-dialog__head"><h2 id="add-h">Add a page</h2><button class="ed-ib" type="button" aria-label="Close">${ic('close')}</button></div>
      <div class="ed-dialog__body">
        <div class="field"><label class="label" for="ap-title">Page title</label><input class="input" id="ap-title" value="Care guide" maxlength="120"></div>
        <div class="field"><label class="label" for="ap-slug">Address</label><div class="input-affix"><span class="affix">/</span><input class="input" id="ap-slug" value="care-guide" maxlength="80" aria-describedby="ap-slug-h"></div><p class="hint" id="ap-slug-h">kora-ceramics.studiosites.in/care-guide</p></div>
        <fieldset class="ed-fieldset"><legend class="label">Start from</legend>
          <label class="choice choice--radio"><input type="radio" name="ap-from" checked><span class="choice__title">A blank page</span><span class="choice__text">Header and footer only. Add sections next.</span></label>
          <label class="choice choice--radio"><input type="radio" name="ap-from"><span class="choice__title">A copy of another page</span><span class="choice__text">Every section and its words and pictures.</span></label>
        </fieldset>
      </div>
      <div class="dialog__foot"><button class="btn btn--secondary" type="button">Cancel</button><button class="btn" type="submit">Add page</button></div>
    </form>
  </dialog>`;

const OVERLAY_CSS = `<style>
/* Design files only: show a dialog over the editor as it looks when open. */
.ed-overlay { position: absolute; inset: 0; z-index: 100; display: grid; place-items: center; padding: 12px; background: rgba(14, 24, 34, .45); }
.ed-overlay > .dialog { position: relative; margin: 0; box-shadow: 0 24px 60px -20px rgba(14, 24, 34, .45); }
@media (max-width: 749px) { .ed-overlay { padding: 0; } }
</style>`;

/* ---------- Pages ---------- */
const files = {};

files['editor.html'] = page('Editing Home', editor(), {
  states: `<div class="ed-states">
  ${divider('State: other kinds of settings (rich text, colour preset, products picker, repeatable items)')}
  <div class="ed-states__row">
    ${mock('Text section: rich text with its toolbar, link being edited, colour preset', richTextPanel())}
    ${mock('Product grid: chosen products in order, search results to add', productsPanel())}
    ${mock('Footer (site-wide): fields and repeatable social links', footerPanel())}
  </div>
  ${divider('State: page settings, theme (template, colour, search), menus')}
  <div class="ed-states__row">
    ${mock('Page settings: title, address, visibility, SEO', pageSettingsPanel())}
    ${mock('Theme: template, accent presets, site-wide search text', themePanel())}
    ${mock('Menus: header links with one level under them', menusPanel())}
  </div>
  ${divider('State: not saved, a field needs fixing; a page with no sections; saving')}
  <div class="ed-states__row">
    ${mock('Server said no: error next to the field, a dot on the section', heroPanel({ error: true }))}
    ${mock('Sections list: Hero has an error; a new page with no sections', leftPanel({ sections: SECTIONS.map((s, i) => i === 0 ? { ...s, error: true, sub: 'Heading is empty' } : s) }), 'ed-mock--frame')}
    ${mock('A new page, nothing added yet', leftPanel({ sections: [], pageTitle: 'Care guide' }), 'ed-mock--frame')}
  </div>
  <div class="ed-states__row" style="margin-top:24px">
    <div style="flex:1 1 100%"><p class="ed-mock__cap">Top bar while saving, with unsaved changes, and after a refused save</p>
      <div class="ed" style="height:auto;display:block;border:1px solid var(--edge);border-radius:12px;overflow:hidden">${topBar({ state: 'saving' })}</div>
      <div class="ed" style="height:auto;display:block;margin-top:8px;border:1px solid var(--edge);border-radius:12px;overflow:hidden">${topBar({ state: 'dirty' })}</div>
      <div class="ed" style="height:auto;display:block;margin-top:8px;border:1px solid var(--edge);border-radius:12px;overflow:hidden">${topBar({ state: 'error' })}</div>
    </div>
  </div>
</div>`,
});

files['editor--phone.html'] = page('Editing Home on a phone', editor({ sheet: 'sections' }), {
  states: `<div class="ed-states">
  ${divider('State: the other two sheets at 390 px')}
  <div class="ed-states__row">
    ${mock('Pages sheet: pages, then site-wide menus, colour and versions, then the account', leftPanel(), 'ed-mock--phone ed-mock--pages')}
    ${mock('Settings sheet: the selected section’s settings', heroPanel(), 'ed-mock--phone')}
  </div>
</div>
<style>
/* Design file only: show each sheet's part on its own. */
.ed-mock--pages .ed-left > [data-part="sections"] { display: none; }
.ed-mock--pages .ed-account { display: block; }
.ed-mock--phone .ed-sheet-close { display: inline-grid !important; }
.ed-mock--phone .ed-right__close { display: inline-grid !important; }
</style>`,
});

files['editor--media.html'] = page('Choose a picture', editor({ overlay: overlay(mediaDialog()) }), { states: OVERLAY_CSS });
files['editor--library.html'] = page('Add a section', editor({ overlay: overlay(libraryDialog()) }), { states: OVERLAY_CSS });
files['editor--publish.html'] = page('Publish', editor({ overlay: overlay(publishDialog()), top: topBar({ state: 'dirty' }) }), {
  states: `${OVERLAY_CSS}<div class="ed-states">
  ${divider('State: published versions, publishing, nothing to publish, add a page')}
  <div class="ed-states__row">
    ${mock('Published versions of a page, with restore', revisionsPanel())}
    <div class="dialog-stage" style="flex:1 1 420px">${publishDialog({ pending: true }).replace('id="pub-h"', 'id="pub-h-2"').replace('aria-labelledby="pub-h"', 'aria-labelledby="pub-h-2"')}</div>
  </div>
  <div class="ed-states__row" style="margin-top:24px">
    <div class="dialog-stage" style="flex:1 1 420px">${publishDialog({ nothing: true })}</div>
    <div class="dialog-stage" style="flex:1 1 420px">${addPageDialog()}</div>
  </div>
  <div class="ed-states__row" style="margin-top:24px">
    <div style="position:relative;flex:1 1 100%;min-height:96px;border-radius:12px;background:var(--panel)"><div class="alert alert--ok ed-toast" role="status" style="position:absolute;bottom:24px">${ic('check')}<span>Published 3 changes. <a href="store-modern-home.html" target="_blank" rel="noopener">View the live site</a></span></div></div>
  </div>
</div>`,
});

for (const [name, html] of Object.entries(files)) {
  writeFileSync(join(OUT, name), html);
  console.log('wrote', name);
}
