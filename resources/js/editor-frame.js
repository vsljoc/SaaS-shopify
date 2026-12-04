/*
 * Visual editor, inside the preview frame. Loaded by the storefront layout only while the draft
 * preview is opened with ?editing=1 inside the editor. Plain script without imports, so the design
 * files can load it too.
 *
 * The page marks its parts (App\Site\Sections\Renderer and RenderContext::edit):
 *   <div class="ed-section" data-section-id="s3f9…" data-section-type="hero" data-section-name="Hero">
 *   <h1 data-field="heading">…</h1>   <p data-field="blocks.2.question">…</p>   <img data-field="image">
 *
 * Messages, same origin only (window.postMessage with an explicit target origin):
 *   frame -> editor  {type:'ready'}
 *                    {type:'select', sectionId, field}          a section (and maybe one field) was clicked
 *                    {type:'edit', sectionId, field, value}     text typed in place
 *                    {type:'commit', sectionId, field}          typing in place ended (blur)
 *                    {type:'image', sectionId, field}           a picture in the selected section was clicked
 *                    {type:'key', action:'save'|'undo'|'redo'}  shortcuts pressed while the frame has focus
 *   editor -> frame  {type:'init', fields:{[sectionId]:{[path]:{type, max}}}}
 *                    {type:'select', sectionId, scroll}         outline (and scroll to) a section; null clears
 *                    {type:'set', sectionId, field, value}      mirror text typed in the settings panel
 *                    {type:'hidden', sectionId, hidden}
 *                    {type:'order', ids:[…]}                    page sections in their new order
 *                    {type:'remove', sectionId}
 *                    {type:'style', id, className, style, fontUrls}   restyle a section's wrapper
 *                         (<div data-section-id> > <div class="sf-sx …">, design/notes/STYLE.md §2)
 *                    {type:'site-style', className, style, fontUrls}  site style on <body> (STYLE.md §4)
 */
(function () {
  'use strict';

  const params = new URLSearchParams(window.location.search);
  if (!params.has('editing') || window.parent === window) return;
  const parentWin = window.parent;
  const ORIGIN = window.location.origin;
  try {
    if (parentWin.location.origin !== ORIGIN) return;
  } catch (e) {
    return; // a different origin is framing the preview: stay a plain page
  }

  const SECTION = '[data-section-id]';
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  let fields = null; // {sectionId: {path: {type, max}}} from the editor
  let selectedId = null;
  let hoverEl = null;

  const post = (message) => parentWin.postMessage(message, ORIGIN);
  const sectionEl = (id) => (id ? document.querySelector('[data-section-id="' + CSS.escape(String(id)) + '"]') : null);
  const sectionOf = (el) => (el && el.closest ? el.closest(SECTION) : null);

  /* ---------- Styles: outlines are drawn on overlay boxes so section styles never interfere ---------- */
  const style = document.createElement('style');
  style.id = 'ed-frame-style';
  style.textContent = [
    '.ed-ol{position:absolute;z-index:2147483000;pointer-events:none;box-sizing:border-box;display:none}',
    '.ed-ol.is-on{display:block}',
    '.ed-ol--hover{border:1px dashed rgba(31,111,184,.9)}',
    '.ed-ol--sel{border:2px solid #1f6fb8}',
    '.ed-ol span{position:absolute;left:-2px;top:-2px;max-width:calc(100% + 4px);padding:3px 8px;border-radius:0 0 6px 0;background:#1f6fb8;color:#fff;font:600 12px/1.4 "Libre Franklin","Segoe UI",system-ui,sans-serif;letter-spacing:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
    '.ed-ol--hover span{left:-1px;top:-1px;background:rgba(31,111,184,.85)}',
    '.ed-ol.is-below span{top:auto;bottom:100%;border-radius:6px 6px 0 0}',
    '.ed-section.is-hidden>*{opacity:.42}',
    '[data-ed-text]{cursor:text;border-radius:2px}',
    '[data-ed-text]:hover{outline:1px dashed rgba(31,111,184,.75);outline-offset:3px}',
    '[data-ed-text]:focus{outline:2px solid #1f6fb8;outline-offset:3px}',
    '[data-ed-image]{cursor:pointer}',
    '.ed-section.ed-is-selected [data-ed-image]:hover{outline:2px dashed #1f6fb8;outline-offset:-2px}',
    '.ed-section--broken,.ed-section--empty{margin:8px;padding:24px;border:1px dashed #9aa8b6;border-radius:8px;background:#f5f8fb;color:#4b5b6b;font:14px/1.5 "Libre Franklin",system-ui,sans-serif;text-align:center}',
  ].join('\n');
  document.head.appendChild(style);

  const makeBox = (cls) => {
    const box = document.createElement('div');
    box.className = 'ed-ol ' + cls;
    box.setAttribute('aria-hidden', 'true');
    box.appendChild(document.createElement('span'));
    return box;
  };
  const hoverBox = makeBox('ed-ol--hover');
  const selBox = makeBox('ed-ol--sel');

  function place(box, el) {
    if (!el || !el.isConnected) { box.classList.remove('is-on'); return; }
    const r = el.getBoundingClientRect();
    if (r.width === 0 && r.height === 0) { box.classList.remove('is-on'); return; }
    box.style.left = (r.left + window.scrollX) + 'px';
    box.style.top = (r.top + window.scrollY) + 'px';
    box.style.width = r.width + 'px';
    box.style.height = r.height + 'px';
    const name = el.dataset.sectionName || 'Section';
    box.firstChild.textContent = el.classList.contains('is-hidden') ? name + ' · hidden' : name;
    box.classList.toggle('is-below', r.top + window.scrollY > 24 && r.height < 48);
    box.classList.add('is-on');
  }
  let frameReq = 0;
  function redraw() {
    if (frameReq) return;
    frameReq = window.requestAnimationFrame(() => {
      frameReq = 0;
      const sel = sectionEl(selectedId);
      place(selBox, sel);
      place(hoverBox, hoverEl && hoverEl !== sel ? hoverEl : null);
    });
  }

  /* ---------- Editable fields ---------- */
  let plainOnly = false;
  try {
    const probe = document.createElement('div');
    probe.contentEditable = 'plaintext-only';
    plainOnly = probe.contentEditable === 'plaintext-only';
  } catch (e) { plainOnly = false; }

  function typeOf(el) {
    const section = sectionOf(el);
    const path = el.getAttribute('data-field');
    const known = fields && section && fields[section.dataset.sectionId] ? fields[section.dataset.sectionId][path] : null;
    if (known) return known;
    if (/^(IMG|PICTURE|VIDEO)$/.test(el.tagName) || (el.children.length === 1 && el.querySelector(':scope > img, :scope > picture'))) return { type: 'image' };
    if (fields) return { type: 'unknown' };
    return { type: el.querySelector('*:not(br)') ? 'unknown' : 'text' };
  }

  function prepare(root) {
    (root || document).querySelectorAll('[data-field]').forEach((el) => {
      if (!sectionOf(el)) return;
      const info = typeOf(el);
      el.removeAttribute('data-ed-text');
      el.removeAttribute('data-ed-image');
      if (info.type === 'text' || info.type === 'textarea') {
        el.setAttribute('data-ed-text', info.type);
        if (info.max) el.setAttribute('data-ed-max', String(info.max)); else el.removeAttribute('data-ed-max');
        el.contentEditable = plainOnly ? 'plaintext-only' : 'true';
        el.spellcheck = true;
        el.setAttribute('role', 'textbox');
        if (info.type === 'textarea') el.setAttribute('aria-multiline', 'true');
      } else {
        if (el.isContentEditable) el.removeAttribute('contenteditable');
        if (info.type === 'image') el.setAttribute('data-ed-image', '');
      }
    });
  }

  const valueOf = (el) => {
    let text = el.innerText.replace(/ /g, ' ');
    if (el.getAttribute('data-ed-text') === 'text') text = text.replace(/\s+/g, ' ');
    return text.replace(/\n$/, '');
  };

  function sendEdit(el) {
    const section = sectionOf(el);
    if (!section) return;
    post({ type: 'edit', sectionId: section.dataset.sectionId, field: el.getAttribute('data-field'), value: valueOf(el) });
  }

  document.addEventListener('input', (e) => {
    const el = e.target.closest && e.target.closest('[data-ed-text]');
    if (el) { sendEdit(el); redraw(); }
  });

  document.addEventListener('beforeinput', (e) => {
    const el = e.target.closest && e.target.closest('[data-ed-text]');
    if (!el) return;
    const kind = el.getAttribute('data-ed-text');
    if (kind === 'text' && (e.inputType === 'insertParagraph' || e.inputType === 'insertLineBreak')) { e.preventDefault(); return; }
    const max = Number(el.getAttribute('data-ed-max') || 0);
    if (!max || !e.inputType.startsWith('insert')) return;
    const sel = window.getSelection();
    const replacing = sel && !sel.isCollapsed ? sel.toString().length : 0;
    const adding = typeof e.data === 'string' ? e.data.length : 1;
    if (valueOf(el).length - replacing + adding > max) e.preventDefault();
  });

  document.addEventListener('paste', (e) => {
    const el = e.target.closest && e.target.closest('[data-ed-text]');
    if (!el) return;
    e.preventDefault();
    let text = (e.clipboardData || window.clipboardData).getData('text/plain') || '';
    if (el.getAttribute('data-ed-text') === 'text') text = text.replace(/\s+/g, ' ');
    const max = Number(el.getAttribute('data-ed-max') || 0);
    if (max) {
      const sel = window.getSelection();
      const room = max - valueOf(el).length + (sel && !sel.isCollapsed ? sel.toString().length : 0);
      text = text.slice(0, Math.max(0, room));
    }
    if (text) document.execCommand('insertText', false, text);
  });

  document.addEventListener('keydown', (e) => {
    const mod = e.ctrlKey || e.metaKey;
    const key = e.key.toLowerCase();
    if (mod && key === 's') { e.preventDefault(); post({ type: 'key', action: 'save' }); return; }
    const el = e.target.closest && e.target.closest('[data-ed-text]');
    if (!el) {
      if (mod && key === 'z') { e.preventDefault(); post({ type: 'key', action: e.shiftKey ? 'redo' : 'undo' }); }
      else if (mod && key === 'y') { e.preventDefault(); post({ type: 'key', action: 'redo' }); }
      return;
    }
    if (e.key === 'Escape' || (e.key === 'Enter' && el.getAttribute('data-ed-text') === 'text')) {
      e.preventDefault();
      el.blur();
    }
  });

  document.addEventListener('focusout', (e) => {
    const el = e.target.closest && e.target.closest('[data-ed-text]');
    if (!el) return;
    const section = sectionOf(el);
    if (section) post({ type: 'commit', sectionId: section.dataset.sectionId, field: el.getAttribute('data-field') });
  });

  /* ---------- Selection, hover, no navigation ---------- */
  document.addEventListener('click', (e) => {
    const link = e.target.closest('a[href]');
    if (link) e.preventDefault();
    const section = sectionOf(e.target);
    if (!section) return;
    const id = section.dataset.sectionId;
    const fieldEl = e.target.closest('[data-field]');
    const field = fieldEl && sectionOf(fieldEl) === section ? fieldEl.getAttribute('data-field') : null;
    if (fieldEl && fieldEl.hasAttribute('data-ed-image') && selectedId === id) {
      e.preventDefault();
      post({ type: 'image', sectionId: id, field });
      return;
    }
    if (fieldEl && fieldEl.hasAttribute('data-ed-text')) {
      if (selectedId !== id) { select(id, false); post({ type: 'select', sectionId: id, field }); }
      return;
    }
    if (link || e.target.closest('button, summary, label, input, select, textarea')) e.preventDefault();
    select(id, false);
    post({ type: 'select', sectionId: id, field });
  }, true);

  document.addEventListener('submit', (e) => { e.preventDefault(); }, true);

  document.addEventListener('mouseover', (e) => {
    const section = sectionOf(e.target);
    if (section !== hoverEl) { hoverEl = section; redraw(); }
  });
  document.documentElement.addEventListener('mouseleave', () => { hoverEl = null; redraw(); });
  window.addEventListener('scroll', redraw, { passive: true });
  window.addEventListener('resize', redraw);
  if ('ResizeObserver' in window) new ResizeObserver(redraw).observe(document.body);

  function select(id, scroll) {
    document.querySelectorAll('.ed-is-selected').forEach((el) => el.classList.remove('ed-is-selected'));
    selectedId = id || null;
    const el = sectionEl(selectedId);
    if (el) {
      el.classList.add('ed-is-selected');
      if (scroll) {
        const r = el.getBoundingClientRect();
        const fits = r.top >= 0 && r.bottom <= window.innerHeight;
        if (!fits) window.scrollTo({ top: Math.max(0, r.top + window.scrollY - 24), behavior: reduceMotion ? 'auto' : 'smooth' });
      }
    }
    redraw();
  }

  /* ---------- Styles: section wrappers and the body (classes and CSS variables from the editor) ---------- */
  const SITE_VARS = ['--canvas', '--ink', '--accent', '--surface', '--accent-ink', '--font-display', '--font-text', '--sx-base', '--radius'];
  const SITE_CLASSES = ['sf-btn-pill', 'sf-btn-square', 'sf-base-size'];
  function addFonts(urls) {
    (Array.isArray(urls) ? urls : []).forEach((url) => {
      if (typeof url !== 'string' || url.indexOf('https://fonts.googleapis.com/') !== 0) return;
      if (Array.from(document.querySelectorAll('link[rel="stylesheet"]')).some((l) => l.getAttribute('href') === url)) return;
      const link = document.createElement('link');
      link.rel = 'stylesheet';
      link.href = url;
      document.head.appendChild(link);
    });
  }
  function restyle(id, className, styleText) {
    const host = sectionEl(id);
    const box = host ? host.querySelector(':scope > .sf-sx') : null;
    if (!box) return;
    // Keep "sf-sx" first and the header's "sf-sx--contents"; take only style classes from the message.
    const wanted = String(className || '').split(' ').filter((c) => /^sf-sx--[a-z0-9-]+$/.test(c));
    if (box.classList.contains('sf-sx--contents') && !wanted.includes('sf-sx--contents')) wanted.unshift('sf-sx--contents');
    box.className = ['sf-sx'].concat(wanted.filter((c, i) => wanted.indexOf(c) === i)).join(' ');
    if (styleText) box.setAttribute('style', String(styleText)); else box.removeAttribute('style');
  }
  function siteStyle(className, styleText) {
    const body = document.body;
    SITE_CLASSES.forEach((c) => body.classList.remove(c));
    String(className || '').split(' ').filter((c) => SITE_CLASSES.includes(c)).forEach((c) => body.classList.add(c));
    SITE_VARS.forEach((v) => body.style.removeProperty(v));
    String(styleText || '').split(';').forEach((part) => {
      const at = part.indexOf(':');
      if (at < 1) return;
      const name = part.slice(0, at).trim();
      if (SITE_VARS.includes(name)) body.style.setProperty(name, part.slice(at + 1).trim());
    });
  }

  /* ---------- Messages from the editor ---------- */
  window.addEventListener('message', (e) => {
    if (e.origin !== ORIGIN || e.source !== parentWin) return;
    const m = e.data;
    if (!m || typeof m.type !== 'string') return;
    switch (m.type) {
      case 'init':
        fields = m.fields && typeof m.fields === 'object' ? m.fields : null;
        prepare();
        break;
      case 'select':
        select(m.sectionId, m.scroll !== false);
        break;
      case 'set': {
        const section = sectionEl(m.sectionId);
        if (!section) break;
        section.querySelectorAll('[data-field="' + CSS.escape(String(m.field)) + '"]').forEach((el) => {
          if (sectionOf(el) === section && el !== document.activeElement) el.textContent = String(m.value ?? '');
        });
        redraw();
        break;
      }
      case 'hidden': {
        const el = sectionEl(m.sectionId);
        if (el) el.classList.toggle('is-hidden', !!m.hidden);
        redraw();
        break;
      }
      case 'order': {
        const els = (Array.isArray(m.ids) ? m.ids : []).map(sectionEl).filter(Boolean);
        if (els.length < 2) break;
        const parent = els[0].parentNode;
        if (els.some((el) => el.parentNode !== parent)) break;
        const first = els.reduce((a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_PRECEDING ? b : a));
        const anchor = document.createComment('');
        parent.insertBefore(anchor, first);
        els.forEach((el) => parent.insertBefore(el, anchor));
        anchor.remove();
        redraw();
        break;
      }
      case 'remove': {
        const el = sectionEl(m.sectionId);
        if (el) el.remove();
        if (m.sectionId === selectedId) selectedId = null;
        redraw();
        break;
      }
      case 'style':
        restyle(m.id, m.className, m.style);
        addFonts(m.fontUrls);
        redraw();
        break;
      case 'site-style':
        siteStyle(m.className, m.style);
        addFonts(m.fontUrls);
        redraw();
        break;
      case 'scroll':
        window.scrollTo(0, Number(m.y) || 0);
        break;
    }
  });

  function start() {
    document.body.appendChild(hoverBox);
    document.body.appendChild(selBox);
    prepare();
    post({ type: 'ready' });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
