/*
 * Visual page editor (resources/views/editor/index.blade.php). Alpine.js is used only here.
 *
 * State comes from the boot JSON (same shape as GET /sites/{id}/editor/state): site, pages, theme
 * (draft), definitions (Registry::definitions), accents, urls. The editor keeps a local working copy
 * of the open page's sections and of the theme, renders every settings form from the definitions,
 * and saves with PUT (Save draft or Ctrl/Cmd+S). The preview is the real draft page in an iframe
 * (?editing=1) running resources/js/editor-frame.js; it is reloaded after each save.
 * Contract: design/notes/BUILDER.md (sections 1 and 4).
 */
import Alpine from 'alpinejs';
import { styleAttributes, siteStyleAttributes, contrast, isHex, MOTIONS, CARD_BADGES, CARD_SHAPES, HEADING_LINES } from './section-style.js';

const GLOBALS = ['announcement', 'header', 'footer'];
const GROUPS = { intro: 'Intro', text: 'Text', media: 'Pictures', commerce: 'Shop', work: 'Work', people: 'People', contact: 'Contact', layout: 'Layout' };
const DEVICES = { desktop: 1280, tablet: 768, phone: 390 };
const MEDIA_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const MEDIA_MAX = 8 * 1024 * 1024;
const MENU_MAX = 40;
const LINK_URL = /^(\/[^\s]*|https?:\/\/[^\s]+|mailto:[^\s]+|tel:[+0-9 ()-]+|#[a-z0-9_-]+)$/i;
const SLUG = /^[a-z0-9]+(-[a-z0-9]+)*$/;
const RESERVED = ['account', 'cart', 'checkout', 'order', 'products', 'collections', 'work', 'blog', 'search', 'shop', 'tenancy', 'storage', 'build', 'images', 'up', 'api', 'admin'];

/* ---------- Small helpers ---------- */
const isObj = (v) => v !== null && typeof v === 'object' && !Array.isArray(v);
const plain = (v) => (v === undefined ? undefined : JSON.parse(JSON.stringify(v)));
const newId = (prefix = 's') => prefix + Array.from(crypto.getRandomValues(new Uint8Array(5)), (b) => b.toString(16).padStart(2, '0')).join('');
const slugify = (v) => String(v || '').toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80);
const optionList = (options) => {
  if (Array.isArray(options)) return options.map((label, i) => ({ key: String(i), label: String(label) }));
  return isObj(options) ? Object.entries(options).map(([key, label]) => ({ key, label: String(label) })) : [];
};
const plural = (name) => (/s$/i.test(name) ? name : /[^aeiou]y$/i.test(name) ? name.slice(0, -1) + 'ies' : name + 's');
const formatBytes = (n) => (n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB');
const rupees = (minor) => '₹' + Math.round(Number(minor) / 100).toLocaleString('en-IN');
const when = (iso) => {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  const time = d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
  const today = new Date();
  const yesterday = new Date(Date.now() - 86400000);
  if (d.toDateString() === today.toDateString()) return 'today at ' + time;
  if (d.toDateString() === yesterday.toDateString()) return 'yesterday at ' + time;
  return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) + ' at ' + time;
};

/* Template colours for colour presets when the state does not carry them (App\Site\TemplateRegistry). */
const PALETTES = {
  'ecommerce-modern-store': { canvas: '#f7f9f7', ink: '#182623', accent: '#075b50', surface: '#ffffff' },
  'ecommerce-editorial-boutique': { canvas: '#faf6f1', ink: '#302423', accent: '#623044', surface: '#fffdf9' },
  'dynamic-business-professional': { canvas: '#f4f7fa', ink: '#182b3b', accent: '#194c71', surface: '#ffffff' },
  'dynamic-creative-portfolio': { canvas: '#f8f5ed', ink: '#25221f', accent: '#493e77', surface: '#fffdf8' },
};

/* Schematic thumbnails for the section library (decorative, by key or group). */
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
const artFor = (def) => {
  const k = def.key;
  const byKey = [[/faq|question/, 'faq'], [/galler/, 'gallery'], [/featured/, 'featured'], [/product|collection|grid/, 'grid'], [/testimon|quote|review/, 'quotes'], [/column|feature|service/, 'columns'], [/banner|cta|call/, 'banner'], [/contact|newsletter|map/, 'contact'], [/image|media|split/, 'split'], [/hero/, 'hero'], [/text|story|about/, 'text'], [/project|work|portfolio/, 'gallery']];
  for (const [re, art] of byKey) if (re.test(k)) return ART[art];
  return ART[{ intro: 'hero', text: 'text', media: 'split', commerce: 'grid', work: 'gallery', people: 'quotes', contact: 'contact', layout: 'banner' }[def.group] || 'text'];
};

/* ---------- Document normalising (stored shapes in BUILDER.md §1) ---------- */
/* Links: none, page, url; on stores also category, collection and product, which carry an id. */
const CATALOGUE_KINDS = ['category', 'collection', 'product'];
function normLink(v, fallback) {
  const d = isObj(v) ? v : isObj(fallback) ? fallback : {};
  const kind = d.kind === 'page' || d.kind === 'url' || CATALOGUE_KINDS.includes(d.kind) ? d.kind : 'none';
  const link = { kind, page: kind === 'page' && d.page != null ? Number(d.page) : null, url: kind === 'url' && typeof d.url === 'string' ? d.url : null };
  if (CATALOGUE_KINDS.includes(kind)) link.id = Number(d.id) > 0 ? Number(d.id) : null;
  return link;
}
function normValue(f, v) {
  switch (f.type) {
    case 'text': case 'textarea': case 'richtext':
      return typeof v === 'string' ? v : v == null ? (typeof f.default === 'string' ? f.default : '') : String(v);
    case 'image':
      return typeof v === 'number' || (typeof v === 'string' && v !== '') ? (typeof v === 'string' && /^\d+$/.test(v) ? Number(v) : v) : null;
    case 'link':
      return normLink(v, f.default);
    case 'select': {
      const keys = optionList(f.options).map((o) => o.key);
      return v != null && keys.includes(String(v)) ? String(v) : String(f.default ?? keys[0] ?? '');
    }
    case 'color':
      return typeof v === 'string' ? v : typeof f.default === 'string' ? f.default : '';
    case 'toggle':
      return typeof v === 'boolean' ? v : v == null ? !!f.default : !!v;
    case 'range': {
      const n = Number(v);
      const value = v === null || v === '' || !Number.isFinite(n) ? Number(f.default ?? f.min ?? 0) : n;
      return Math.max(f.min ?? -Infinity, Math.min(f.max ?? Infinity, value));
    }
    case 'products':
      return Array.isArray(v) ? v.map(Number).filter((n) => n > 0) : [];
    case 'page':
      return v == null || v === '' ? null : Number(v);
    case 'category': case 'collection': case 'booking_page':
      return Number(v) > 0 ? Number(v) : null;
    case 'categories':
      return Array.isArray(v) ? v.map(Number).filter((n) => n > 0) : [];
    default:
      return v ?? plain(f.default) ?? null;
  }
}
const blockDefs = (def) => (def && isObj(def.blocks) ? def.blocks : {});
function normSection(sec, def) {
  const s = {
    id: typeof sec.id === 'string' && sec.id ? sec.id : newId(),
    type: String(sec.type || ''),
    hidden: !!sec.hidden,
    settings: isObj(sec.settings) ? { ...sec.settings } : {},
    blocks: Array.isArray(sec.blocks) ? sec.blocks.filter(isObj) : [],
    style: normStyle(sec.style),
  };
  if (!def) return s;
  def.fields.forEach((f) => { s.settings[f.key] = normValue(f, s.settings[f.key]); });
  const bdefs = blockDefs(def);
  s.blocks = s.blocks.map((b) => {
    const out = { id: typeof b.id === 'string' && b.id ? b.id : newId(), type: String(b.type || ''), settings: isObj(b.settings) ? { ...b.settings } : {} };
    const bd = bdefs[out.type];
    if (bd) bd.fields.forEach((f) => { out.settings[f.key] = normValue(f, out.settings[f.key]); });
    return out;
  });
  return s;
}
function normMenu(items, nested) {
  return (Array.isArray(items) ? items : []).filter(isObj).map((i) => ({
    id: typeof i.id === 'string' && i.id ? i.id : newId('m'),
    label: String(i.label ?? ''),
    link: normLink(i.link),
    children: nested ? normMenu(i.children, false) : [],
  }));
}

/* ---------- Style documents (design/notes/STYLE.md §1 and §4) ----------
 * The working copy keeps `style` sparse: a key exists only when the owner set it. cleanStyle() and
 * cleanSite() build what is sent (and previewed): only the keys that matter for the chosen
 * background, no defaults, so an unstyled section sends no style at all. */
const STYLE_GROUPS = ['background', 'text', 'type', 'spacing', 'visibility'];
function normStyle(v) {
  const s = isObj(v) ? plain(v) : {};
  Object.keys(s).forEach((k) => { if (!STYLE_GROUPS.includes(k) || !isObj(s[k])) delete s[k]; });
  return s;
}
function normSiteStyle(v) {
  const s = isObj(v) ? plain(v) : {};
  if ('palette' in s && !isObj(s.palette)) delete s.palette;
  return s;
}
const lc = (hex) => String(hex).toLowerCase();
const isNum = (v) => v !== null && v !== undefined && v !== '' && Number.isFinite(Number(v));
const clampInt = (v, min, max) => Math.max(min, Math.min(max, Math.round(Number(v))));
function cleanStyle(st, header = false) {
  const s = isObj(st) ? st : {};
  const out = {};
  const bg = isObj(s.background) ? s.background : {};
  if (bg.type === 'color' && isHex(bg.color)) {
    out.background = { type: 'color', color: lc(bg.color) };
  } else if (!header && bg.type === 'gradient' && isObj(bg.gradient) && isHex(bg.gradient.from) && isHex(bg.gradient.to)) {
    const g = bg.gradient;
    out.background = { type: 'gradient', gradient: { from: lc(g.from), to: lc(g.to), angle: isNum(g.angle) ? clampInt(g.angle, 0, 360) : 135, kind: g.kind === 'radial' ? 'radial' : 'linear' } };
  } else if (!header && bg.type === 'image' && ((typeof bg.image === 'number' && bg.image > 0) || (typeof bg.image === 'string' && bg.image !== ''))) {
    const b = { type: 'image', image: bg.image };
    if (bg.size === 'contain') b.size = 'contain';
    if (['top', 'bottom', 'left', 'right'].includes(bg.position)) b.position = bg.position;
    if (bg.fixed === true) b.fixed = true;
    const ov = isObj(bg.overlay) ? bg.overlay : {};
    if (isNum(ov.opacity) && Number(ov.opacity) > 0) b.overlay = { color: isHex(ov.color) ? lc(ov.color) : '#000000', opacity: clampInt(ov.opacity, 0, 90) };
    out.background = b;
  }
  const tx = isObj(s.text) ? s.text : {};
  const text = {};
  ['color', 'heading', 'accent'].forEach((k) => { if (isHex(tx[k])) text[k] = lc(tx[k]); });
  if (['left', 'center', 'right'].includes(tx.align)) text.align = tx.align;
  if (Object.keys(text).length) out.text = text;
  const ty = isObj(s.type) ? s.type : {};
  const type = {};
  ['heading_font', 'body_font'].forEach((k) => { if (typeof ty[k] === 'string' && ty[k]) type[k] = ty[k]; });
  [['heading_size', 16, 120], ['heading_weight', 300, 900], ['heading_spacing', -5, 20], ['body_size', 12, 24], ['line_height', 110, 200]].forEach(([k, min, max]) => { if (isNum(ty[k])) type[k] = clampInt(ty[k], min, max); });
  if (type.heading_weight) type.heading_weight = Math.round(type.heading_weight / 100) * 100;
  if (ty.heading_case === 'upper' || ty.heading_case === 'none') type.heading_case = ty.heading_case;
  if (Object.keys(type).length) out.type = type;
  if (!header) {
    const sp = isObj(s.spacing) ? s.spacing : {};
    const spacing = {};
    [['top', 0, 240], ['bottom', 0, 240], ['radius', 0, 32]].forEach(([k, min, max]) => { if (isNum(sp[k])) spacing[k] = clampInt(sp[k], min, max); });
    if (['narrow', 'wide', 'full'].includes(sp.width)) spacing.width = sp.width;
    if (Object.keys(spacing).length) out.spacing = spacing;
    const vis = isObj(s.visibility) ? s.visibility : {};
    const hidden = {};
    ['phone', 'tablet', 'desktop'].forEach((d) => { if (vis[d] === false) hidden[d] = false; });
    if (Object.keys(hidden).length) out.visibility = hidden;
  }
  return out;
}
function cleanSite(st) {
  const s = isObj(st) ? st : {};
  const out = {};
  const p = isObj(s.palette) ? s.palette : null;
  if (p && ['canvas', 'ink', 'accent', 'surface'].every((r) => isHex(p[r]))) out.palette = { canvas: lc(p.canvas), ink: lc(p.ink), accent: lc(p.accent), surface: lc(p.surface) };
  ['heading_font', 'body_font'].forEach((k) => { if (typeof s[k] === 'string' && s[k]) out[k] = s[k]; });
  if (isNum(s.base_size)) out.base_size = clampInt(s.base_size, 14, 20);
  if (isNum(s.radius)) out.radius = clampInt(s.radius, 0, 24);
  if (s.button === 'pill' || s.button === 'square') out.button = s.button;
  if (MOTIONS.includes(s.motion)) out.motion = s.motion;
  if (CARD_BADGES.includes(s.card_badge)) out.card_badge = s.card_badge;
  if (s.quick_add === true) out.quick_add = true;
  if (CARD_SHAPES.includes(s.card_shape)) out.card_shape = s.card_shape;
  if (typeof s.featured_label === 'string' && s.featured_label.trim()) out.featured_label = s.featured_label.trim().slice(0, 20);
  if (HEADING_LINES.includes(s.heading_line)) out.heading_line = s.heading_line;
  return out;
}
const getPath = (o, path) => path.split('.').reduce((v, k) => (isObj(v) ? v[k] : undefined), o);
/* Sets a value by path, creating objects on the way; null/undefined/'' deletes it and prunes empty parents. */
function setPath(root, path, value) {
  const keys = path.split('.');
  const chain = [root];
  for (let i = 0; i < keys.length - 1; i++) {
    const cur = chain[i];
    if (!isObj(cur[keys[i]])) {
      if (value === null || value === undefined || value === '') return;
      cur[keys[i]] = {};
    }
    chain.push(cur[keys[i]]);
  }
  const last = keys[keys.length - 1];
  if (value === null || value === undefined || value === '') {
    delete chain[chain.length - 1][last];
    for (let i = chain.length - 1; i > 0; i--) { if (Object.keys(chain[i]).length) break; delete chain[i - 1][keys[i - 1]]; }
  } else {
    chain[chain.length - 1][last] = value;
  }
}
const inlineVars = (vars) => Object.entries(vars).map(([k, v]) => k + ':' + v).join(';');
const toHex = (css) => {
  const v = String(css || '').trim().toLowerCase();
  if (isHex(v)) return v;
  if (/^#[0-9a-f]{3}$/.test(v)) return '#' + v.slice(1).split('').map((c) => c + c).join('');
  const m = /^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)(?:[\s,/]+([\d.]+%?))?\s*\)$/.exec(v);
  if (!m) return null;
  if (m[4] !== undefined && parseFloat(m[4]) === 0) return null;
  return '#' + [m[1], m[2], m[3]].map((n) => Math.min(255, Number(n)).toString(16).padStart(2, '0')).join('');
};

/* ---------- Rich text (STYLE.md §5): what the server's sanitiser keeps ---------- */
const RT_TAGS = ['P', 'BR', 'STRONG', 'B', 'EM', 'I', 'U', 'S', 'A', 'UL', 'OL', 'LI', 'H2', 'H3', 'H4', 'BLOCKQUOTE', 'SPAN'];
const RT_STYLED = ['SPAN', 'P', 'H2', 'H3', 'H4', 'LI'];
const RT_SIZES = { small: '0.875em', normal: '', large: '1.25em', huge: '1.75em' };
function rtCss(el) {
  const st = el.style;
  const out = [];
  const color = toHex(st.getPropertyValue('color'));
  if (color) out.push('color:' + color);
  const bg = toHex(st.getPropertyValue('background-color'));
  if (bg) out.push('background-color:' + bg);
  const fs = st.getPropertyValue('font-size').trim();
  const em = /^([\d.]+)em$/.exec(fs);
  const px = /^([\d.]+)px$/.exec(fs);
  if ((em && +em[1] >= 0.5 && +em[1] <= 4) || (px && +px[1] >= 10 && +px[1] <= 96)) out.push('font-size:' + fs);
  const align = st.getPropertyValue('text-align').trim();
  if (el.tagName !== 'SPAN' && ['left', 'center', 'right', 'justify'].includes(align)) out.push('text-align:' + align);
  const deco = (st.getPropertyValue('text-decoration-line') || st.getPropertyValue('text-decoration')).split(/\s+/).filter((d) => d === 'underline' || d === 'line-through');
  if (deco.length) out.push('text-decoration:' + deco.join(' '));
  return out.join(';');
}
function rename(el, tag) {
  const n = el.ownerDocument.createElement(tag);
  while (el.firstChild) n.appendChild(el.firstChild);
  if (el.getAttribute('style')) n.setAttribute('style', el.getAttribute('style'));
  el.replaceWith(n);
  return n;
}
const unwrap = (el) => { el.replaceWith(...el.childNodes); };
/* Owner HTML from the editable area → the allowlist (tags, attributes, style properties). */
function cleanRichHtml(html) {
  const doc = new DOMParser().parseFromString('<body>' + html + '</body>', 'text/html');
  const walk = (node) => {
    Array.from(node.childNodes).forEach((ch) => {
      if (ch.nodeType === 3) return;
      if (ch.nodeType !== 1) { ch.remove(); return; }
      walk(ch);
      let el = ch;
      const tag = el.tagName;
      if (tag === 'DIV') el = rename(el, 'p');
      else if (tag === 'STRIKE' || tag === 'DEL') el = rename(el, 's');
      else if (tag === 'INS') el = rename(el, 'u');
      else if (tag === 'H1') el = rename(el, 'h2');
      else if (tag === 'H5' || tag === 'H6') el = rename(el, 'h4');
      else if (tag === 'FONT') { if (el.getAttribute('color')) el.style.color = el.getAttribute('color'); el = rename(el, 'span'); }
      else if (!RT_TAGS.includes(tag)) { unwrap(el); return; }
      const css = RT_STYLED.includes(el.tagName) ? rtCss(el) : '';
      Array.from(el.attributes).forEach((a) => { if (!(el.tagName === 'A' && (a.name === 'href' || a.name === 'title'))) el.removeAttribute(a.name); });
      if (css) el.setAttribute('style', css);
      else if (el.tagName === 'SPAN') unwrap(el);
    });
  };
  walk(doc.body);
  const out = doc.body.innerHTML;
  return out === '<p><br></p>' || out === '<br>' ? '' : out;
}

/* ---------- HTTP ---------- */
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
class ApiError extends Error {
  constructor(status, data, message) { super(message); this.status = status; this.data = data || {}; }
}
async function api(method, url, body) {
  let response;
  try {
    response = await fetch(url, {
      method,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf(), ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}) },
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });
  } catch (e) {
    throw new ApiError(0, null, 'No connection. Check your internet and try again.');
  }
  let data = null;
  const isJson = (response.headers.get('content-type') || '').includes('json');
  if (response.status !== 204 && isJson) { try { data = await response.json(); } catch (e) { data = null; } }
  if (response.ok && response.status !== 204 && !isJson) throw new ApiError(415, null, 'The server did not answer with data.');
  if (response.ok) return data ?? {};
  const message = {
    401: 'You are signed out. Sign in again in another tab, then try again.',
    403: 'Your account cannot change this site.',
    404: 'This was not found. It may have been deleted in another tab.',
    419: 'Your session expired. Copy any text you need, then reload the page.',
    429: 'Too many requests. Wait a moment and try again.',
  }[response.status] || (data && typeof data.message === 'string' && response.status !== 422 ? data.message : response.status === 422 ? 'Some fields need fixing.' : 'Something went wrong on our side. Try again.');
  throw new ApiError(response.status, data, message);
}
const firstError = (e) => {
  const errors = e && e.data && isObj(e.data.errors) ? e.data.errors : null;
  if (!errors) return e && e.message ? e.message : 'Something went wrong.';
  const v = Object.values(errors)[0];
  return Array.isArray(v) ? String(v[0]) : String(v);
};

/* ---------- The editor ---------- */
Alpine.data('editor', () => {
  // History and timers stay outside Alpine's reactive proxies.
  let past = [];
  let future = [];
  let present = '';
  let savedPage = '';
  let savedTheme = '';
  let lastGroup = null;
  let lastCommitAt = 0;
  let commitTimer = 0;
  const focusStack = [];
  let dragFrom = -1;
  let gripDown = false;
  let searchTimer = 0;
  let frameIds = [];
  let keepScroll = 0;
  let resizeObs = null;
  let confirmResolve = null;
  // What the preview frame shows: section id → "className|style", and the body's site style.
  let frameAttrs = {};
  let frameSite = '';
  const fontsLoaded = new Set();
  let rteRange = null; // the selection a toolbar popover acts on

  return {
    ready: false,
    site: {},
    urls: {},
    defs: {},
    defsList: [],
    accents: {},
    accentNames: {},
    palette: {},
    presets: {},
    templates: [],
    // Apply a template (SiteTemplateApplyService): the choice in the dialog, and the last change that can be undone.
    tpl: { key: '', name: '', mode: 'replace', busy: false, error: '' },
    templateUndo: null,
    pages: [],
    pageId: null,
    page: null,
    sections: [],
    theme: null,
    themeStatus: null,
    media: {},
    products: {},
    categories: [],     // stores: [{id, name, label ("Cloth › Wear"), depth, visible}] in tree order
    collections: [],    // stores: [{id, name, slug, status}]
    bookingPages: [],   // booking pages of the calendar: [{id, title, active}]

    sel: null,          // {scope: 'page'|'global', id}
    panel: 'page',      // section | page | theme | menus | revisions
    panelOpen: false,   // 990-1199: settings float over the preview while open
    sheet: '',          // < 990: '' | pages | sections | settings
    menusTab: 'header',
    helper: { open: false, message: '', label: '', pageId: '', proposed: false, busy: false, aiSuggested: false,
      reply: 'Describe a header link you want to add. I will suggest a change for you to review.' },
    openItem: null,     // id of the expanded block or top-level menu item
    openChild: null,    // id of the expanded menu link under another
    rteFor: null,       // id of the rich text field being typed in

    device: 'desktop',
    zoom: 100,
    fit: { s: 1, fw: 1280, fh: 800, dw: 0, dh: 0, scaled: false },
    frameLoading: true,
    frameReady: false,
    previewStale: false,
    loadingPage: false,

    dirtyPage: false,
    dirtyTheme: false,
    saving: false,
    saveAgain: false,
    savedAt: null,
    errors: {},
    lastError: '',
    canUndo: false,
    canRedo: false,
    now: Date.now(),

    announce: '',
    toast: null,

    rte: { bold: false, italic: false, underline: false, strike: false, ul: false, ol: false, h: false, h2: false, h3: false, quote: false, align: '', color: '', hilite: '', size: 'normal', link: false },
    linkBar: { open: null, url: '', error: '', range: null },
    rpop: { open: null, kind: '', hex: '', error: '' }, // rich text popover: field id, color | hilite | size

    fonts: [],          // [{key, name, category, category_name, stack, url}] (STYLE.md §3)
    ptab: 'content',    // Content | Style tab of a selected section
    sgOpen: { bg: true, text: false, type: false, space: false, vis: false },

    lib: { q: '', group: 'all', at: null },
    md: { mode: 'pick', items: [], next: null, page: 0, loading: false, error: '', sel: null, uploads: [], alt: '', altSaved: false, altBusy: false, usedOn: null, delBusy: false, over: false, target: null, label: '' },
    pub: { busy: false, error: '' },
    addPg: { title: '', slug: '', slugTouched: false, from: 'blank', copyOf: null, busy: false, errors: {} },
    dlg: { title: '', text: '', ok: 'Confirm', cancel: 'Cancel', alt: '', danger: false },
    revs: { doc: null, list: [], loading: false, error: '', busy: null },
    psearch: { key: null, q: '', results: [], loading: false, error: '' },
    lsearch: { key: null, q: '', results: [], loading: false, error: '' }, // product links

    /* ---------- Start ---------- */
    init() {
      const el = this.$el;
      let boot = {};
      try { boot = JSON.parse(document.getElementById('editor-boot').textContent || '{}'); } catch (e) { boot = {}; }
      const base = el.dataset.base || '';
      this.site = { name: boot.site?.name || el.dataset.name || '', host: boot.site?.host || el.dataset.host || '', live: boot.site?.url || boot.urls?.live || el.dataset.live || '', admin: el.dataset.admin || '', kind: boot.site?.kind || el.dataset.kind || '' };
      this.urls = {
        state: base + '/editor/state',
        pages: base + '/editor/pages',
        theme: base + '/editor/theme',
        publish: base + '/editor/publish',
        revisions: base + '/editor/revisions',
        media: base + '/media',
        products: base + '/products',
        preview: base + '/preview',
        ...(isObj(boot.urls) ? boot.urls : {}),
      };
      this.applyState(boot);

      window.addEventListener('message', (e) => this.onFrameMessage(e));
      window.addEventListener('beforeunload', (e) => { if (this.dirty) { e.preventDefault(); e.returnValue = ''; } });
      document.addEventListener('keydown', (e) => this.onKey(e));
      document.addEventListener('selectionchange', () => this.syncRte());
      document.addEventListener('pointerup', () => { gripDown = false; });
      document.addEventListener('pointerdown', (e) => { if (this.rpop.open && !e.target.closest('.ed-pop, [data-pop-btn]')) this.rpopClose(false); });
      setInterval(() => { this.now = Date.now(); }, 30000);
      window.addEventListener('resize', () => this.refit());
      // Refs exist once Alpine has walked the children.
      this.$nextTick(() => {
        const stage = this.$refs.stage;
        if (stage && 'ResizeObserver' in window) { resizeObs = new ResizeObserver(() => this.refit()); resizeObs.observe(stage); }
        this.refit();
        const fromUrl = Number(new URLSearchParams(window.location.search).get('page'));
        const start = this.pages.find((p) => p.id === fromUrl) || this.pages.find((p) => p.kind === 'home') || this.pages[0];
        if (isObj(boot.page) && Array.isArray(boot.sections) && (!start || Number(boot.page.id) === start.id)) this.usePage(boot.page, boot.sections, boot.media);
        else if (start) this.loadPage(start.id);
        else this.frameLoading = false;
        this.ready = true;
        // Arriving from a template preview ("Use this template"): offer it as an unsaved change.
        const wanted = new URLSearchParams(window.location.search).get('template');
        if (wanted && this.theme && wanted !== this.theme.template_key && this.templates.some((t) => t.key === wanted)) {
          this.theme.template_key = wanted;
          this.commitNow();
          this.previewStale = true;
          this.showPanel('theme');
          this.notify('ok', 'Template switched to ' + this.templateName(wanted) + '. Save to see it, then publish when you are ready.');
        }
        // Arriving from a booking page ("Add as a page"): the form is open with it chosen.
        const booking = this.bookingPages.find((p) => p.id === Number(new URLSearchParams(window.location.search).get('booking')));
        if (booking) { this.openAddPage(); this.addPg.from = 'booking'; this.chooseBooking(booking.id); }
      });
    },

    applyState(s) {
      this.defsList = Array.isArray(s.definitions) ? s.definitions : [];
      this.defs = Object.fromEntries(this.defsList.map((d) => [d.key, d]));
      if (Array.isArray(s.accents)) {
        this.accents = Object.fromEntries(s.accents.filter(isObj).map((a) => [String(a.key), String(a.color || '')]));
        this.accentNames = Object.fromEntries(s.accents.filter(isObj).map((a) => [String(a.key), String(a.name || a.key)]));
      } else if (isObj(s.accents)) this.accents = s.accents;
      if (isObj(s.presets)) this.presets = s.presets;
      if (Array.isArray(s.templates)) this.templates = s.templates.filter(isObj);
      if ('template_undo' in s) this.templateUndo = isObj(s.template_undo) ? s.template_undo : null;
      this.palette = isObj(s.template_theme) ? s.template_theme : isObj(s.template?.theme) ? s.template.theme : isObj(s.palette) ? s.palette : {};
      this.pages = (Array.isArray(s.pages) ? s.pages : []).map((p) => ({ id: Number(p.id), title: String(p.title ?? ''), slug: String(p.slug ?? ''), kind: p.kind === 'home' ? 'home' : 'page', visible: p.visible !== false, status: p.status || 'draft' }));
      if (s.site) this.site = { ...this.site, ...(s.site.kind || s.site.site_type ? { kind: s.site.kind || s.site.site_type } : {}) };
      if (Array.isArray(s.categories)) this.categories = s.categories.filter(isObj).map((c) => ({ id: Number(c.id), name: String(c.name ?? ''), label: String(c.label ?? c.name ?? ''), depth: Number(c.depth) || 0, visible: c.visible !== false }));
      if (Array.isArray(s.collections)) this.collections = s.collections.filter(isObj).map((c) => ({ id: Number(c.id), name: String(c.name ?? ''), slug: String(c.slug ?? ''), status: String(c.status ?? 'draft') }));
      if (Array.isArray(s.booking_pages)) this.bookingPages = s.booking_pages.filter(isObj).map((p) => ({ id: Number(p.id), title: String(p.title ?? ''), active: p.active !== false }));
      if (Array.isArray(s.fonts)) this.fonts = s.fonts.filter((f) => isObj(f) && typeof f.key === 'string').map((f) => ({ key: f.key, name: String(f.name ?? f.key), category: String(f.category ?? 'sans'), category_name: String(f.category_name ?? f.category ?? ''), stack: String(f.stack ?? ''), url: typeof f.url === 'string' ? f.url : '' }));
      if (s.theme_status) this.themeStatus = s.theme_status;
      if (s.theme && (!this.theme || !this.dirtyTheme)) {
        this.theme = this.normTheme(s.theme);
        savedTheme = JSON.stringify(this.theme);
        if (s.theme_saved_at) this.savedAt = this.savedAt || s.theme_saved_at;
      }
      if (isObj(s.media)) this.cacheMedia(s.media);
    },

    normTheme(t) {
      const theme = isObj(t) ? plain(t) : {};
      theme.accent_token = typeof theme.accent_token === 'string' && theme.accent_token ? theme.accent_token : 'template';
      theme.sections = isObj(theme.sections) ? theme.sections : {};
      GLOBALS.forEach((k) => {
        if (!this.defs[k]) { delete theme.sections[k]; return; }
        theme.sections[k] = normSection({ ...(isObj(theme.sections[k]) ? theme.sections[k] : {}), type: k }, this.defs[k]);
      });
      theme.menus = isObj(theme.menus) ? theme.menus : {};
      theme.menus.header = normMenu(theme.menus.header, true);
      theme.menus.footer = normMenu(theme.menus.footer, false);
      theme.seo = isObj(theme.seo) ? { title: String(theme.seo.title ?? ''), description: String(theme.seo.description ?? '') } : { title: '', description: '' };
      theme.style = normSiteStyle(theme.style);
      return theme;
    },

    /* ---------- Derived ---------- */
    get dirty() { return this.dirtyPage || this.dirtyTheme; },
    get isHome() { return this.page && this.page.kind === 'home'; },
    get current() {
      if (!this.sel) return null;
      if (this.sel.scope === 'global') return this.theme?.sections?.[this.sel.id] || null;
      return this.sections.find((s) => s.id === this.sel.id) || null;
    },
    get currentDef() { return this.current ? this.defs[this.current.type] || null : null; },
    get currentIndex() { return this.sel && this.sel.scope === 'page' ? this.sections.findIndex((s) => s.id === this.sel.id) : -1; },
    get curKey() { return this.sel ? this.sel.id : ''; },
    get errorCount() { return Object.keys(this.errors).length; },
    get stateKind() { return this.saving ? 'saving' : this.lastError ? 'error' : this.dirty ? 'dirty' : 'saved'; },
    get stateLong() {
      if (this.saving) return 'Saving…';
      if (this.lastError) return this.errorCount ? 'Not saved · ' + this.errorCount + (this.errorCount === 1 ? ' field needs' : ' fields need') + ' fixing' : 'Not saved · ' + this.lastError;
      if (this.dirty) return 'Unsaved changes';
      return this.savedAt ? 'Saved ' + this.ago(this.savedAt) : 'All changes saved';
    },
    get stateShort() { return { saving: 'Saving…', error: 'Not saved', dirty: 'Unsaved', saved: 'Saved' }[this.stateKind]; },
    get publishList() {
      const list = this.pages.filter((p) => p.status !== 'live' || (p.id === this.page?.id && this.dirtyPage)).map((p) => ({
        key: 'p' + p.id,
        title: p.title,
        text: p.status === 'draft' ? (p.visible ? 'New page, first publish' : 'New page · hidden, visitors get “page not found”') : (p.id === this.page?.id && this.dirtyPage ? 'Changed, unsaved edits are saved first' : 'Changed since it was last published'),
        badge: p.status === 'draft' ? 'First publish' : 'Changed',
      }));
      if ((this.themeStatus && this.themeStatus !== 'live') || this.dirtyTheme) list.push({ key: 'theme', title: 'Header, footer, menus and colour', text: this.dirtyTheme ? 'Changed, unsaved edits are saved first' : this.themeStatus === 'draft' ? 'First publish' : 'Changed since it was last published', badge: this.themeStatus === 'draft' ? 'First publish' : 'Changed' });
      return list;
    },
    get unchangedPages() { return this.pages.filter((p) => p.status === 'live' && !(p.id === this.page?.id && this.dirtyPage)).map((p) => p.title); },
    get libGroups() {
      const q = this.lib.q.trim().toLowerCase();
      const groups = {};
      this.defsList.filter((d) => !d.global && !d.off && !GLOBALS.includes(d.key)).forEach((d) => {
        if (q && !(d.name + ' ' + (d.description || '')).toLowerCase().includes(q)) return;
        const g = d.group || 'text';
        (groups[g] ||= { key: g, name: GROUPS[g] || g.charAt(0).toUpperCase() + g.slice(1), items: [] }).items.push(d);
      });
      const order = Object.keys(GROUPS);
      return Object.values(groups).sort((a, b) => (order.indexOf(a.key) + 99) % 99 - (order.indexOf(b.key) + 99) % 99);
    },
    get libCount() { return this.libGroups.reduce((n, g) => n + g.items.length, 0); },
    get mdSelected() { return this.md.items.find((m) => m.id === this.md.sel) || null; },

    /* ---------- Wording ---------- */
    ago(iso) {
      const t = new Date(iso).getTime();
      if (!t) return '';
      const min = Math.round((this.now - t) / 60000);
      if (min < 1) return 'just now';
      if (min < 60) return min + ' min ago';
      return when(iso);
    },
    when,
    rupees,
    formatBytes,
    statusBadge(p) { return p.status === 'changed' ? 'Changed' : p.status === 'draft' ? 'Not published' : ''; },
    defName(type) { return this.defs[type]?.name || 'Unknown section'; },
    secSub(sec) {
      const def = this.defs[sec.type];
      if (!def) return 'This section type is no longer available';
      for (const f of def.fields) {
        const v = sec.settings[f.key];
        if ((f.type === 'text' || f.type === 'textarea') && typeof v === 'string' && v.trim()) return v.trim();
      }
      for (const f of def.fields) {
        const v = sec.settings[f.key];
        if (f.type === 'richtext' && typeof v === 'string' && v) return v.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
      }
      const n = sec.blocks.length;
      return n ? n + ' ' + (n === 1 ? 'item' : 'items') : def.description || '';
    },
    globalSub(key) {
      const s = this.theme?.sections?.[key];
      if (!s) return '';
      if (key === 'announcement') return s.settings.enabled === false ? 'Off' : s.settings.text || 'No message yet';
      if (key === 'header') return [s.settings.brand || this.site.name, (this.theme.menus.header.length || 'no') + ' menu ' + (this.theme.menus.header.length === 1 ? 'link' : 'links')].join(' · ');
      return s.settings.text || s.settings.heading || 'On every page';
    },
    pageTitle(id) { return this.pages.find((p) => p.id === Number(id))?.title || 'a page that no longer exists'; },
    linkText(link) {
      if (!isObj(link) || link.kind === 'none') return 'No link';
      if (link.kind === 'page') return this.pageTitle(link.page) + ' page';
      if (link.kind === 'category') return link.id ? (this.categoryLabel(link.id) || 'A deleted category') : 'No category chosen';
      if (link.kind === 'collection') return link.id ? (this.collectionName(link.id) || 'A deleted') + ' collection' : 'No collection chosen';
      if (link.kind === 'product') return link.id ? (this.productInfo(link.id)?.name || 'Product #' + link.id) : 'No product chosen';
      return link.url || 'No address';
    },
    isStore() { return this.site.kind === 'ecommerce'; },
    categoryLabel(id) { return this.categories.find((c) => c.id === Number(id))?.label || ''; },
    categoryVisible(id) { return this.categories.find((c) => c.id === Number(id))?.visible !== false; },
    collectionName(id) { return this.collections.find((c) => c.id === Number(id))?.name || ''; },
    blockLabel(sec, b, i) {
      const def = this.defs[sec.type];
      const bd = blockDefs(def)[b.type];
      if (!bd) return 'Item ' + (i + 1);
      for (const f of bd.fields) {
        const v = b.settings[f.key];
        if ((f.type === 'text' || f.type === 'textarea') && typeof v === 'string' && v.trim()) return v.trim();
      }
      for (const f of bd.fields) {
        if (f.type === 'select') { const o = optionList(f.options).find((x) => x.key === b.settings[f.key]); if (o) return o.label; }
      }
      return bd.name + ' ' + (sec.blocks.filter((x) => x.type === b.type).indexOf(b) + 1);
    },
    blockSub(sec, b) {
      const bd = blockDefs(this.defs[sec.type])[b.type];
      if (this.defs[sec.type]?.block_list && bd) return bd.name;
      const link = bd?.fields.find((f) => f.type === 'link');
      if (link && b.settings[link.key]?.kind !== 'none') return this.linkText(b.settings[link.key]);
      return '';
    },
    /* The lists of items in the panel: one per kind, or one for all kinds (SectionType::blockList). */
    blockGroups(def) {
      const types = this.blockTypes(def);
      return def?.block_list && types.length ? [{ key: '*', mixed: true, heading: def.block_list, types }] : types.map((t) => ({ ...t, heading: plural(t.name) }));
    },
    blockTypes(def) { return Object.entries(blockDefs(def)).map(([key, d]) => ({ key, ...d })); },
    blockCount(sec, type) { return sec ? sec.blocks.filter((b) => b.type === type).length : 0; },
    options(f) { return optionList(f.options); },
    plural,
    art: artFor,
    knownType(t) { return ['text', 'textarea', 'richtext', 'image', 'link', 'select', 'toggle', 'range', 'color', 'products', 'page', 'category', 'categories', 'collection'].includes(t); },
    hasInline(sec) { const def = sec && this.defs[sec.type]; return !!def && def.fields.some((f) => f.inline || f.type === 'text' || f.type === 'textarea'); },
    hasErrorPrefix(prefix) { return Object.keys(this.errors).some((k) => k.startsWith(prefix)); },
    areaOf(el) { return el.closest('.ed-rte').querySelector('.ed-rte__area'); },
    closeMenu(el) { const d = el.closest('details'); if (d) d.open = false; },
    listWords(list) { return list.length < 2 ? list.join('') : list.slice(0, -1).join(', ') + ' and ' + list[list.length - 1]; },
    pageEntry() { return this.pages.find((p) => p.id === this.pageId) || { ...this.page, status: 'draft' }; },
    revBy(r) { const by = r && r.by; return (by && typeof by === 'object' ? by.name : by) || 'Someone on your team'; },
    accentTokens() { return ['template', ...Object.keys(this.accents).filter((k) => k !== 'template')]; },
    altMissing(v) { return typeof v === 'number' && this.media[v] && !this.media[v].alt; },
    altLine(v) {
      if (v == null) return 'A designed placeholder shows until you choose one.';
      if (typeof v === 'string') return 'Sample picture from the template. Replace it with your own.';
      const m = this.media[v];
      if (!m) return 'Picture #' + v;
      return m.alt ? 'Alt text: ' + m.alt : 'No alt text yet. Add it in the picture library.';
    },
    panelTitle() {
      if (this.panel === 'section') return this.current ? this.defName(this.current.type) : 'Section';
      return { page: 'Page settings', theme: 'Theme', 'site-style': 'Site style', menus: 'Menus', revisions: 'Published versions' }[this.panel] || 'Settings';
    },
    panelSub() {
      if (this.panel === 'section' && this.current) {
        if (this.sel.scope === 'global') return 'On every page';
        return (this.page ? this.page.title + ' · ' : '') + 'section ' + (this.currentIndex + 1) + ' of ' + this.sections.length + (this.current.hidden ? ' · hidden' : '');
      }
      if (this.panel === 'page' && this.page) { const p = this.pageEntry(); return p.title + ' · ' + ({ live: 'live', changed: 'changed since it was published', draft: 'not published yet' }[p.status] || ''); }
      if (this.panel === 'theme') return 'Template, colour and search · every page';
      if (this.panel === 'site-style') return 'Colours, fonts and shapes · every page';
      if (this.panel === 'menus') return 'Header and footer, on every page';
      if (this.panel === 'revisions') return this.revs.doc === 'theme' ? 'Header, footer, menus and colour' : this.pageTitle(this.revs.doc);
      return '';
    },

    /* ---------- Field rows: every settings form is generated from the definitions ---------- */
    rows(sec, bi = null) {
      if (!sec) return [];
      const def = this.defs[sec.type];
      if (!def) return [];
      const key = this.curKey;
      if (bi === null) {
        return def.fields.map((f) => ({ f, obj: sec.settings, path: f.key, err: key + ':settings.' + f.key, id: 'f-' + key + '-' + f.key }));
      }
      const b = sec.blocks[bi];
      const bd = b ? blockDefs(def)[b.type] : null;
      if (!bd) return [];
      return bd.fields.map((f) => ({ f, obj: b.settings, path: 'blocks.' + bi + '.' + f.key, err: key + ':blocks.' + bi + '.settings.' + f.key, id: 'f-' + key + '-' + b.id + '-' + f.key }));
    },
    err(k) { return this.errors[k] || ''; },
    described(row, extra = '') { return [row.f.help ? row.id + '-hint' : '', this.errors[row.err] ? row.id + '-err' : '', extra].filter(Boolean).join(' ') || null; },
    len(row) { const v = row.obj[row.f.key]; return typeof v === 'string' ? v.length : 0; },
    clearErr(k) { if (this.errors[k]) { delete this.errors[k]; this.errors = { ...this.errors }; if (!this.errorCount) this.lastError = ''; } },
    sectionHasError(key) { return Object.keys(this.errors).some((k) => k.startsWith(key + ':')); },

    fieldInput(row) {
      this.clearErr(row.err);
      this.touch('f:' + row.err);
      if (row.f.type === 'text' || row.f.type === 'textarea') this.postFrame({ type: 'set', sectionId: this.curKey, field: row.path, value: String(row.obj[row.f.key] ?? '') });
      else this.previewStale = true;
    },
    setValue(row, value) { row.obj[row.f.key] = value; this.fieldInput(row); },

    /* Links */
    setLinkKind(link, kind, errKey) {
      const was = link.kind;
      link.kind = kind;
      if (kind === 'page') { link.url = null; if (!link.page || !this.pages.some((p) => p.id === link.page)) link.page = this.pages[0]?.id ?? null; }
      else if (kind === 'url') { link.page = null; link.url = link.url || ''; }
      else { link.page = null; link.url = null; }
      if (CATALOGUE_KINDS.includes(kind)) {
        // Keep the id only when the kind did not change; a category id is not a collection id.
        const keep = was === kind && Number(link.id) > 0;
        link.id = keep ? Number(link.id) : kind === 'category' ? this.categories[0]?.id ?? null : kind === 'collection' ? this.collections[0]?.id ?? null : null;
      } else if ('id' in link) {
        delete link.id;
      }
      this.clearErr(errKey);
      this.touch('link:' + errKey);
      this.previewStale = true;
    },
    setLinkId(link, value, errKey) {
      link.id = Number(value) > 0 ? Number(value) : null;
      this.clearErr(errKey);
      this.touch('link:' + errKey);
      this.previewStale = true;
    },
    searchLinkProducts(key) {
      this.lsearch.key = key;
      clearTimeout(searchTimer);
      const q = this.lsearch.q.trim();
      searchTimer = setTimeout(async () => {
        if (!this.urls.products) { this.lsearch.error = 'Product search is not available for this site.'; return; }
        this.lsearch.loading = true;
        this.lsearch.error = '';
        try {
          const data = await api('GET', this.urls.products + '?q=' + encodeURIComponent(q));
          const list = data.data || data;
          this.cacheProducts(list);
          this.lsearch.results = (Array.isArray(list) ? list : []).slice(0, 20).map((p) => Number(p.id));
        } catch (e) {
          this.lsearch.error = e.message;
          this.lsearch.results = [];
        }
        this.lsearch.loading = false;
      }, q ? 250 : 0);
    },
    /* Ordered id lists (the categories field) */
    addListValue(row, value) {
      const id = Number(value);
      const list = row.obj[row.f.key];
      if (!(id > 0) || list.includes(id)) return;
      if (list.length >= (row.f.max || 12)) { this.say('This holds up to ' + (row.f.max || 12) + '.'); return; }
      list.push(id);
      this.fieldInput(row);
    },
    moveListValue(row, i, d) {
      const list = row.obj[row.f.key];
      const j = i + d;
      if (j < 0 || j >= list.length) return;
      [list[i], list[j]] = [list[j], list[i]];
      this.fieldInput(row);
    },
    removeListValue(row, i) {
      row.obj[row.f.key].splice(i, 1);
      this.fieldInput(row);
    },
    linkUrlProblem(link) { return link && link.kind === 'url' && link.url && !LINK_URL.test(link.url.trim()) ? 'Use a web address starting with https://, a path starting with /, mailto: or tel:.' : ''; },

    /* Rich text */
    rteFocus(el) {
      try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { /* older browsers */ }
      if (!el.innerHTML.trim()) el.innerHTML = '<p><br></p>';
      this.syncRte();
    },
    rteInput(row, el) {
      row.obj[row.f.key] = cleanRichHtml(el.innerHTML);
      this.fieldInput(row);
    },
    rteKey(e, row, el) {
      if (!(e.ctrlKey || e.metaKey) || e.altKey) return;
      const k = e.key.toLowerCase();
      if (k === 'b' || k === 'i' || k === 'u') { e.preventDefault(); this.rteCmd(k, el); }
      else if (k === 'k') { e.preventDefault(); this.rteLink(row, el); }
    },
    /* Arrow keys move along the toolbar (one tab stop for the whole bar). */
    rteBarKey(e) {
      const keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
      if (!keys.includes(e.key)) return;
      const list = Array.from(e.currentTarget.querySelectorAll('button'));
      const i = list.indexOf(document.activeElement);
      if (i < 0) return;
      e.preventDefault();
      const j = e.key === 'Home' ? 0 : e.key === 'End' ? list.length - 1 : (i + (e.key === 'ArrowRight' ? 1 : -1) + list.length) % list.length;
      list.forEach((b, n) => { b.tabIndex = n === j ? 0 : -1; });
      list[j].focus();
    },
    rteBarFocus(e) {
      const b = e.target.closest('button');
      if (!b) return;
      e.currentTarget.querySelectorAll('button').forEach((x) => { x.tabIndex = x === b ? 0 : -1; });
    },
    rtePaste(e) {
      e.preventDefault();
      const text = (e.clipboardData || window.clipboardData).getData('text/plain') || '';
      const html = text.split(/\n{2,}/).map((p) => '<p>' + p.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c])).replace(/\n/g, '<br>') + '</p>').join('');
      document.execCommand('insertHTML', false, html);
    },
    rteCmd(cmd, area) {
      area.focus();
      try { document.execCommand('styleWithCSS', false, false); } catch (e) { /* older browsers */ }
      const block = this.rteBlockOf(area);
      if (cmd === 'h' || cmd === 'h2' || cmd === 'h3') {
        const want = cmd === 'h3' ? 'h3' : 'h2';
        document.execCommand('formatBlock', false, block && block.tagName.toLowerCase() === want ? 'p' : want);
      } else if (cmd === 'quote') {
        document.execCommand('formatBlock', false, this.rteInside(area, 'blockquote') ? 'p' : 'blockquote');
      } else if (cmd === 'left' || cmd === 'center' || cmd === 'right') {
        this.rteAlign(area, cmd);
      } else if (cmd === 'clear') {
        this.rteClear(area);
      } else {
        document.execCommand({ b: 'bold', i: 'italic', u: 'underline', s: 'strikeThrough', ul: 'insertUnorderedList', ol: 'insertOrderedList' }[cmd], false, null);
      }
      area.dispatchEvent(new Event('input', { bubbles: true }));
      this.syncRte();
    },
    /* The block (p, h2–h4, li, blockquote) holding the caret. */
    rteBlockOf(area) {
      const sel = window.getSelection();
      if (!sel || !sel.rangeCount || !area.contains(sel.anchorNode)) return null;
      const n = sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement;
      const b = n ? n.closest('p, h2, h3, h4, li, blockquote') : null;
      return b && area.contains(b) ? b : null;
    },
    rteInside(area, selector) {
      const sel = window.getSelection();
      if (!sel || !sel.rangeCount || !area.contains(sel.anchorNode)) return false;
      const n = sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement;
      const hit = n ? n.closest(selector) : null;
      return !!hit && area.contains(hit);
    },
    /* Blocks that may carry text-align (the sanitiser keeps it on p, h2–h4 and li) touched by the selection. */
    rteBlocks(area) {
      const sel = window.getSelection();
      if (!sel || !sel.rangeCount) return [];
      const range = sel.getRangeAt(0);
      const all = Array.from(area.querySelectorAll('p, h2, h3, h4, li')).filter((b) => range.intersectsNode(b) && !b.querySelector('p, li'));
      const own = this.rteBlockOf(area);
      if (own && own.matches('p, h2, h3, h4, li') && !all.includes(own)) all.push(own);
      return all;
    },
    rteAlign(area, how) {
      let blocks = this.rteBlocks(area);
      if (!blocks.length) { document.execCommand('formatBlock', false, 'p'); blocks = this.rteBlocks(area); }
      const off = blocks.length && blocks.every((b) => b.style.textAlign === how);
      blocks.forEach((b) => {
        b.style.textAlign = off ? '' : how;
        if (!b.getAttribute('style')) b.removeAttribute('style');
      });
    },
    rteClear(area) {
      document.execCommand('removeFormat', false, null);
      this.rteStrip(area, ['color', 'background-color', 'font-size', 'text-decoration']);
      this.rteBlocks(area).forEach((b) => { b.style.textAlign = ''; if (!b.getAttribute('style')) b.removeAttribute('style'); });
      const block = this.rteBlockOf(area);
      if (block && /^(H2|H3|H4|BLOCKQUOTE)$/.test(block.tagName)) document.execCommand('formatBlock', false, 'p');
    },
    /* Removes style properties from spans the selection touches; spans left without style are unwrapped. */
    rteStrip(area, props) {
      const sel = window.getSelection();
      if (!sel || !sel.rangeCount) return;
      const range = sel.getRangeAt(0);
      const anchor = sel.anchorNode && (sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement);
      const spans = Array.from(area.querySelectorAll('span[style], font')).filter((s) => range.intersectsNode(s) || (anchor && s.contains(anchor)));
      spans.forEach((s) => {
        props.forEach((p) => s.style.removeProperty(p));
        if (props.includes('color')) s.removeAttribute('color');
        if (props.includes('font-size')) s.removeAttribute('size');
        if (!s.getAttribute('style')) s.removeAttribute('style');
        if (!s.attributes.length) unwrap(s);
      });
    },
    /* execCommand writes <font color|size>; turn them into the spans the sanitiser keeps, then reselect them. */
    rteFonts(area, size = null) {
      const fonts = Array.from(area.querySelectorAll('font'));
      if (!fonts.length) return;
      const made = [];
      fonts.forEach((f) => {
        const span = document.createElement('span');
        if (f.getAttribute('color')) span.style.color = f.getAttribute('color');
        if (f.getAttribute('size') && size) span.style.fontSize = size;
        if (f.getAttribute('style')) span.style.cssText += ';' + f.getAttribute('style');
        while (f.firstChild) span.appendChild(f.firstChild);
        f.replaceWith(span);
        if (f.getAttribute('size')) span.querySelectorAll('span[style]').forEach((inner) => { inner.style.removeProperty('font-size'); if (!inner.getAttribute('style')) unwrap(inner); });
        if (!span.getAttribute('style')) { made.push(...span.childNodes); unwrap(span); } else made.push(span);
      });
      if (made.length) {
        const r = document.createRange();
        r.setStartBefore(made[0]);
        r.setEndAfter(made[made.length - 1]);
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(r);
      }
    },
    /* Colour, highlight and size popovers on the toolbar */
    rtePopOpen(kind, row, area) {
      if (this.rpop.open === row.id && this.rpop.kind === kind) { this.rpopClose(true); return; }
      const sel = window.getSelection();
      if (!sel || !sel.rangeCount || !area.contains(sel.anchorNode)) { area.focus(); }
      const s2 = window.getSelection();
      rteRange = s2 && s2.rangeCount && area.contains(s2.anchorNode) ? s2.getRangeAt(0).cloneRange() : null;
      this.linkBar.open = null;
      this.rpop = { open: row.id, kind, hex: kind === 'color' ? this.rte.color : kind === 'hilite' ? this.rte.hilite : '', error: '' };
      this.$nextTick(() => document.querySelector('.ed-pop [data-pop-first]')?.focus());
    },
    rpopClose(refocus) {
      const { open, kind } = this.rpop;
      this.rpop = { open: null, kind: '', hex: '', error: '' };
      if (refocus && open) this.$nextTick(() => document.querySelector('[data-pop-btn="' + open + '-' + kind + '"]')?.focus());
    },
    rteRestore(area) {
      area.focus();
      const sel = window.getSelection();
      if (rteRange && sel) { sel.removeAllRanges(); sel.addRange(rteRange); }
    },
    rteColor(area, hex) {
      const kind = this.rpop.kind;
      if (hex !== null && !isHex(hex)) { this.rpop.error = 'Use a colour like #1a2b3c.'; return; }
      this.rteRestore(area);
      const sel = window.getSelection();
      if (hex === null) {
        this.rteStrip(area, [kind === 'hilite' ? 'background-color' : 'color']);
      } else if (sel && !sel.isCollapsed) {
        try { document.execCommand('styleWithCSS', false, kind === 'hilite'); } catch (e) { /* ignore */ }
        document.execCommand(kind === 'hilite' ? 'hiliteColor' : 'foreColor', false, hex);
        try { document.execCommand('styleWithCSS', false, false); } catch (e) { /* ignore */ }
        this.rteFonts(area);
      } else {
        this.say('Select some text first, then choose a colour.');
      }
      this.rpopClose(false);
      area.dispatchEvent(new Event('input', { bubbles: true }));
      this.syncRte();
    },
    rteSize(area, step) {
      this.rteRestore(area);
      const sel = window.getSelection();
      if (step === 'normal') {
        this.rteStrip(area, ['font-size']);
      } else if (sel && !sel.isCollapsed) {
        try { document.execCommand('styleWithCSS', false, false); } catch (e) { /* ignore */ }
        document.execCommand('fontSize', false, '7');
        this.rteFonts(area, RT_SIZES[step]);
      } else {
        this.say('Select some text first, then choose a size.');
      }
      this.rpopClose(false);
      area.dispatchEvent(new Event('input', { bubbles: true }));
      this.syncRte();
    },
    rteHexInput(v) {
      let s = String(v || '').trim().toLowerCase();
      if (s && s[0] !== '#') s = '#' + s;
      this.rpop.hex = s;
      this.rpop.error = '';
    },
    rteSwatches(kind) {
      const theme = this.themeSwatches();
      if (kind !== 'hilite') return theme;
      return [...theme, { key: 'y', name: 'Pale yellow', hex: '#fcefd2' }, { key: 'g', name: 'Pale green', hex: '#d9ece6' }, { key: 'b', name: 'Pale blue', hex: '#e4f0fb' }, { key: 'r', name: 'Pale red', hex: '#fde7e4' }];
    },
    rteLink(row, area) {
      const sel = window.getSelection();
      if (!sel || !sel.rangeCount || !area.contains(sel.anchorNode)) { area.focus(); }
      const range = sel && sel.rangeCount ? sel.getRangeAt(0).cloneRange() : null;
      const a = sel && sel.anchorNode ? (sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement)?.closest('a') : null;
      this.linkBar = { open: row.id, url: a ? a.getAttribute('href') || '' : '', error: '', range };
      this.$nextTick(() => document.getElementById(row.id + '-link')?.focus());
    },
    rteApplyLink(area, remove = false) {
      const url = this.linkBar.url.trim();
      if (!remove && !LINK_URL.test(url)) { this.linkBar.error = 'Use https://…, a path such as /about, mailto: or tel:.'; return; }
      area.focus();
      const sel = window.getSelection();
      if (this.linkBar.range && sel) { sel.removeAllRanges(); sel.addRange(this.linkBar.range); }
      if (remove) document.execCommand('unlink', false, null);
      else if (sel && sel.isCollapsed) document.execCommand('insertHTML', false, '<a href="' + url.replace(/"/g, '%22') + '">' + url.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c])) + '</a>');
      else document.execCommand('createLink', false, url);
      this.linkBar = { open: null, url: '', error: '', range: null };
      area.dispatchEvent(new Event('input', { bubbles: true }));
    },
    syncRte() {
      const active = document.activeElement;
      if (!active || !active.classList || !active.classList.contains('ed-rte__area')) return;
      const q = (c) => { try { return document.queryCommandState(c); } catch (e) { return false; } };
      const b = this.rteBlockOf(active);
      const tag = b ? b.tagName.toLowerCase() : '';
      const sel = window.getSelection();
      const node = sel && sel.anchorNode ? (sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement) : null;
      const span = (prop) => { let n = node; while (n && n !== active) { if (n.style && n.style.getPropertyValue(prop)) return n.style.getPropertyValue(prop); n = n.parentElement; } return ''; };
      const fs = span('font-size');
      const size = Object.keys(RT_SIZES).find((k) => RT_SIZES[k] && RT_SIZES[k] === fs) || 'normal';
      const alignEl = node ? node.closest('p, h2, h3, h4, li') : null;
      this.rte = {
        bold: q('bold'), italic: q('italic'), underline: q('underline'), strike: q('strikeThrough'),
        ul: q('insertUnorderedList'), ol: q('insertOrderedList'),
        h: tag === 'h2' || tag === 'h3', h2: tag === 'h2', h3: tag === 'h3', quote: this.rteInside(active, 'blockquote'),
        align: alignEl && active.contains(alignEl) ? alignEl.style.textAlign || '' : '',
        color: toHex(span('color')) || '', hilite: toHex(span('background-color')) || '', size, link: false,
      };
    },

    /* Images */
    imageInfo(v) {
      if (typeof v === 'string' && v.startsWith('demo:')) { const name = v.slice(5); return { url: '/images/demo/' + name + '.svg', thumb: '/images/demo/' + name + '.svg', alt: 'Sample picture from the template', name: 'Sample picture: ' + name.replace(/-/g, ' ') }; }
      if (typeof v === 'number') { const m = this.media[v]; return m ? { ...m, name: m.name || (m.width && m.height ? m.width + ' × ' + m.height + ' px' : 'Picture') } : { url: '', thumb: '', alt: '', name: 'Picture', missing: true }; }
      return null;
    },
    cacheMedia(list) {
      const items = Array.isArray(list) ? list : Object.entries(list).map(([id, m]) => ({ id: Number(id), ...m }));
      const next = { ...this.media };
      items.forEach((m) => { if (m && m.id != null) next[Number(m.id)] = { ...(next[Number(m.id)] || {}), ...m, id: Number(m.id) }; });
      this.media = next;
      // A background picture may only now have its address: restyle what changed.
      this.syncStyles();
    },

    /* Colour presets */
    templateName(key) { const t = this.templates.find((x) => x.key === key); return t ? t.name : this.theme && key === this.theme.template_key ? this.accentName(this.theme.accent_token) : 'the new template'; },
    paletteNow() {
      const key = this.theme ? this.theme.template_key : null;
      const base = { ...(PALETTES[key] || {}), ...this.palette };
      const t = this.templates.find((x) => x.key === key);
      if (t && t.accent) base.accent = t.accent;
      return base;
    },
    swatch(key) {
      const p = this.paletteNow();
      const accent = this.theme && this.theme.accent_token !== 'template' && this.accents[this.theme.accent_token] ? this.accents[this.theme.accent_token] : p.accent || this.accents[Object.keys(this.accents)[0]] || '#075b50';
      return { accent, ink: p.ink || '#182623', surface: p.surface || '#ffffff', canvas: p.canvas || '#f7f9f7' }[key] || '';
    },
    accentHex(token) { return token === 'template' ? this.paletteNow().accent || this.accents.template || '#075b50' : this.accents[token] || '#075b50'; },
    accentName(token) { return token === 'template' ? 'Template' : this.accentNames[token] || token.charAt(0).toUpperCase() + token.slice(1); },

    /* Products */
    productInfo(id) { return this.products[id] || null; },
    async loadProducts(ids) {
      const missing = ids.filter((id) => !this.products[id]);
      if (!missing.length || !this.urls.products) return;
      try {
        const data = await api('GET', this.urls.products + '?ids=' + missing.join(','));
        this.cacheProducts(data.data || data);
      } catch (e) { /* names stay as "Product #id" */ }
    },
    cacheProducts(list) {
      const next = { ...this.products };
      (Array.isArray(list) ? list : []).forEach((p) => { if (p && p.id != null) next[Number(p.id)] = p; });
      this.products = next;
    },
    productMeta(p) {
      if (!p) return '';
      const price = p.price_label || (p.price_minor != null ? rupees(p.price_minor) : p.price != null ? (typeof p.price === 'number' ? rupees(p.price) : String(p.price)) : '');
      const status = p.status ? (p.status === 'published' || p.status === 'active' ? 'Published' : 'Draft, hidden in the shop') : '';
      return [price, status].filter(Boolean).join(' · ');
    },
    searchProducts(row) {
      this.psearch.key = row.id;
      clearTimeout(searchTimer);
      const q = this.psearch.q.trim();
      searchTimer = setTimeout(async () => {
        if (!this.urls.products) { this.psearch.error = 'Product search is not available for this site.'; return; }
        this.psearch.loading = true;
        this.psearch.error = '';
        try {
          const data = await api('GET', this.urls.products + '?q=' + encodeURIComponent(q));
          const list = data.data || data;
          this.cacheProducts(list);
          this.psearch.results = (Array.isArray(list) ? list : []).slice(0, 20).map((p) => Number(p.id));
        } catch (e) {
          this.psearch.error = [404, 405, 415].includes(e.status) ? 'Product search is not available yet. Ask your developer to turn it on.' : e.message;
          this.psearch.results = [];
        }
        this.psearch.loading = false;
      }, q ? 250 : 0);
    },
    toggleProduct(row, id) {
      const list = row.obj[row.f.key];
      const i = list.indexOf(id);
      if (i >= 0) list.splice(i, 1);
      else if (list.length < (row.f.max || 12)) list.push(id);
      else { this.say('This section shows up to ' + (row.f.max || 12) + ' products.'); return; }
      this.fieldInput(row);
    },
    moveProduct(row, i, d) {
      const list = row.obj[row.f.key];
      const j = i + d;
      if (j < 0 || j >= list.length) return;
      [list[i], list[j]] = [list[j], list[i]];
      this.fieldInput(row);
    },

    /* ---------- Style: section style (Style tab) and site style (STYLE.md §1, §4) ---------- */
    isHex,
    setTab(t) {
      this.ptab = t;
      this.rpop.open = null;
      this.$nextTick(() => { const b = this.$el.querySelector('.ed-right__body'); if (b) b.scrollTop = 0; });
    },
    tabKey(e) {
      if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) return;
      e.preventDefault();
      const next = e.key === 'Home' ? 'content' : e.key === 'End' ? 'style' : this.ptab === 'content' ? 'style' : 'content';
      this.setTab(next);
      this.$nextTick(() => document.getElementById('ed-tab-' + next)?.focus());
    },
    isHeader() { return !!this.sel && this.sel.scope === 'global' && this.sel.id === 'header'; },
    hasStyle(sec) { return !!sec && Object.keys(cleanStyle(sec.style, sec.type === 'header')).length > 0; },
    styleErrors() { const k = this.curKey; return !!k && Object.keys(this.errors).some((e) => e.startsWith(k + ':style')); },
    contentErrors() { const k = this.curKey; return !!k && Object.keys(this.errors).some((e) => e.startsWith(k + ':') && !e.startsWith(k + ':style')); },
    /* The theme's four colours as swatches: the site style palette when set, else the template's with the accent. */
    themeSwatches() {
      const p = this.theme && isObj(this.theme.style) && isObj(this.theme.style.palette) ? this.theme.style.palette : null;
      const hex = (k) => (p && isHex(p[k]) ? lc(p[k]) : lc(this.swatch(k) || '#ffffff'));
      return [{ key: 'canvas', name: 'Background', hex: hex('canvas') }, { key: 'surface', name: 'Cards', hex: hex('surface') }, { key: 'ink', name: 'Text', hex: hex('ink') }, { key: 'accent', name: 'Accent', hex: hex('accent') }];
    },
    themeHex(key) { return (this.themeSwatches().find((s) => s.key === key) || {}).hex || '#000000'; },

    /* Fonts: grouped by category for the selects; loaded into the editor for the sample line. */
    fontInfo(key) { return this.fonts.find((f) => f.key === key) || null; },
    fontGroups() {
      const groups = [];
      this.fonts.forEach((f) => {
        let g = groups.find((x) => x.key === f.category);
        if (!g) { g = { key: f.category, name: f.category_name || f.category, fonts: [] }; groups.push(g); }
        g.fonts.push(f);
      });
      return groups;
    },
    fontSample(key) { const f = this.fontInfo(key); return f && f.category === 'devanagari' ? 'हाथ से बने बर्तन · Aa 123' : 'Thrown by hand, glazed'; },
    loadFont(key) {
      const f = this.fontInfo(key);
      if (!f || !f.url || fontsLoaded.has(f.url) || !/^https:\/\/fonts\.googleapis\.com\//.test(f.url)) return;
      fontsLoaded.add(f.url);
      const l = document.createElement('link');
      l.rel = 'stylesheet';
      l.href = f.url;
      document.head.appendChild(l);
    },
    fontUrls(keys) { return (keys || []).map((k) => this.fontInfo(k)?.url).filter((u) => typeof u === 'string' && u); },

    /* Control descriptors. Every control: {kind, path, label, id, err, scope ('section' | 'site')} plus its options. */
    sc(path, kind, label, extra = {}) {
      const site = extra.scope === 'site';
      const key = site ? 'site' : this.curKey;
      return { kind, path, label, scope: site ? 'site' : 'section', id: 'st-' + key + '-' + path.replace(/\./g, '-'), err: (site ? 'theme' : key) + ':style.' + path, ...extra };
    },
    styleGroups() {
      const sec = this.current;
      if (!sec || !this.currentDef) return [];
      const header = sec.type === 'header';
      const st = sec.style || {};
      const bg = isObj(st.background) ? st.background : {};
      const type = header ? (bg.type === 'color' ? 'color' : 'none') : (['color', 'gradient', 'image'].includes(bg.type) ? bg.type : 'none');
      const px = (v) => v + ' px';
      const bgRows = [this.sc('background.type', 'seg', 'Background', { srLabel: true, options: header ? [{ v: 'none', t: 'None' }, { v: 'color', t: 'Colour' }] : [{ v: 'none', t: 'None' }, { v: 'color', t: 'Colour' }, { v: 'gradient', t: 'Gradient' }, { v: 'image', t: 'Picture' }], fallback: 'none' })];
      if (type === 'color') {
        bgRows.push(this.sc('background.color', 'color', 'Colour'));
        if (header) bgRows.push({ kind: 'note', id: 'st-hnote', text: 'The header stays at the top while visitors scroll, so it takes a colour only.' });
      } else if (type === 'gradient') {
        bgRows.push({ kind: 'grad', id: 'st-' + this.curKey + '-grad' });
        bgRows.push(this.sc('background.gradient.kind', 'seg', 'Shape', { options: [{ v: 'linear', t: 'Linear' }, { v: 'radial', t: 'Radial' }], fallback: 'linear' }));
        bgRows.push(this.sc('background.gradient.from', 'color', 'Start colour'));
        bgRows.push(this.sc('background.gradient.to', 'color', 'End colour'));
        if (getPath(st, 'background.gradient.kind') !== 'radial') bgRows.push(this.sc('background.gradient.angle', 'slider', 'Angle', { min: 0, max: 360, step: 5, def: 135, fmt: (v) => v + '°', hint: '0° runs bottom to top, 90° left to right.' }));
      } else if (type === 'image') {
        bgRows.push(this.sc('background.image', 'image', 'Picture'));
        if (bg.image != null) {
          bgRows.push(this.sc('background.size', 'seg', 'Fit', { options: [{ v: 'cover', t: 'Fill the section' }, { v: 'contain', t: 'Whole picture' }], fallback: 'cover' }));
          bgRows.push(this.sc('background.position', 'select', 'Keep in view', { options: [{ v: 'center', t: 'Centre' }, { v: 'top', t: 'Top' }, { v: 'bottom', t: 'Bottom' }, { v: 'left', t: 'Left side' }, { v: 'right', t: 'Right side' }], fallback: 'center' }));
          bgRows.push(this.sc('background.fixed', 'toggle', 'Stays still while the page scrolls', { hint: 'On computers only. Phones scroll the picture with the page.' }));
          bgRows.push(this.sc('background.overlay.color', 'color', 'Overlay colour', { base: '#000000' }));
          bgRows.push(this.sc('background.overlay.opacity', 'slider', 'Overlay strength', { min: 0, max: 90, step: 5, def: 0, fmt: (v) => (v ? v + '%' : 'Off'), endFmt: (v) => v + '%', hint: 'A darker overlay keeps white text readable on a busy picture.' }));
        }
      }
      const textRows = [
        this.sc('text.color', 'color', 'Text colour', { optional: true, unset: 'Auto', hint: 'Auto turns text white on dark backgrounds and keeps the template’s colour on light ones.', warn: () => this.inkWarnings(sec) }),
        this.sc('text.heading', 'color', 'Heading colour', { optional: true }),
        this.sc('text.accent', 'color', 'Buttons and links', { optional: true, warn: () => { const a = getPath(sec.style, 'text.accent'); return isHex(a) && contrast(a, '#ffffff') < 4.5 ? ['White text is hard to read on this colour (' + contrast(a, '#ffffff').toFixed(1) + ':1), so buttons use dark text.'] : []; } }),
        this.sc('text.align', 'seg', 'Alignment', { options: [{ v: '', t: 'Template' }, { v: 'left', t: 'Left', icon: 'align-left' }, { v: 'center', t: 'Centre', icon: 'align-center' }, { v: 'right', t: 'Right', icon: 'align-right' }], fallback: '' }),
      ];
      const typeRows = [
        this.sc('type.heading_font', 'font', 'Heading font'),
        this.sc('type.heading_size', 'slider', 'Heading size', { min: 16, max: 120, at: 48, fmt: px, hint: 'Shrinks on smaller screens so long headings still fit.' }),
        this.sc('type.heading_weight', 'select', 'Heading weight', { num: true, options: [{ v: '', t: 'Template' }, { v: '300', t: 'Light' }, { v: '400', t: 'Regular' }, { v: '500', t: 'Medium' }, { v: '600', t: 'Semi-bold' }, { v: '700', t: 'Bold' }, { v: '800', t: 'Extra bold' }, { v: '900', t: 'Black' }], fallback: '' }),
        this.sc('type.heading_case', 'seg', 'Heading letters', { options: [{ v: '', t: 'Template' }, { v: 'none', t: 'As typed' }, { v: 'upper', t: 'Capitals' }], fallback: '' }),
        this.sc('type.heading_spacing', 'slider', 'Letter spacing', { min: -5, max: 20, at: 0, fmt: (v) => (v / 100).toFixed(2).replace(/0$/, '') + ' em' }),
        this.sc('type.body_font', 'font', 'Text font'),
        this.sc('type.body_size', 'slider', 'Text size', { min: 12, max: 24, at: 16, fmt: px }),
        this.sc('type.line_height', 'slider', 'Line height', { min: 110, max: 200, step: 5, at: 150, fmt: (v) => String(Math.round(v) / 100) }),
      ];
      const groups = [
        { key: 'bg', prefix: 'background', name: 'Background', rows: bgRows },
        { key: 'text', prefix: 'text', name: 'Text and colours', rows: textRows },
        { key: 'type', prefix: 'type', name: 'Typography', rows: typeRows },
      ];
      if (!header) {
        groups.push({ key: 'space', prefix: 'spacing', name: 'Spacing and size', rows: [
          this.sc('spacing.top', 'slider', 'Space above', { min: 0, max: 240, step: 4, at: 72, fmt: px }),
          this.sc('spacing.bottom', 'slider', 'Space below', { min: 0, max: 240, step: 4, at: 72, fmt: px }),
          this.sc('spacing.width', 'seg', 'Content width', { options: [{ v: '', t: 'Template' }, { v: 'narrow', t: 'Narrow' }, { v: 'wide', t: 'Wide' }, { v: 'full', t: 'Full' }], fallback: '' }),
          this.sc('spacing.radius', 'slider', 'Corner radius', { min: 0, max: 32, at: 8, fmt: px, hint: 'Pictures, cards and buttons in this section.' }),
        ] });
        groups.push({ key: 'vis', prefix: 'visibility', name: 'Visibility', rows: [
          { kind: 'note', id: 'st-visnote', text: 'Hidden parts stay in the editor, faded, so you can still change them.' },
          this.sc('visibility.phone', 'toggle', 'Phones', { shown: true, icon: 'phone', hint: 'Screens narrower than 750 px' }),
          this.sc('visibility.tablet', 'toggle', 'Tablets', { shown: true, icon: 'tablet', hint: '750 to 989 px' }),
          this.sc('visibility.desktop', 'toggle', 'Computers', { shown: true, icon: 'desktop', hint: '990 px and wider' }),
        ] });
      }
      const clean = cleanStyle(st, header);
      groups.forEach((g) => {
        g.bad = Object.keys(this.errors).some((k) => k.startsWith(this.curKey + ':style.' + g.prefix));
        g.set = g.prefix in clean;
        g.sum = g.bad ? 'Needs fixing' : this.groupSummary(g.prefix, clean, header);
      });
      return groups;
    },
    groupSummary(prefix, s, header) {
      const font = (k) => this.fontInfo(k)?.name || k;
      if (prefix === 'background') {
        const b = s.background;
        if (!b) return getPath(this.current?.style, 'background.type') === 'image' ? 'Picture · not chosen' : 'Template';
        if (b.type === 'color') return 'Colour ' + b.color;
        if (b.type === 'gradient') return b.gradient.kind === 'radial' ? 'Radial gradient' : 'Gradient';
        return 'Picture' + (b.overlay ? ' · overlay ' + b.overlay.opacity + '%' : '');
      }
      if (prefix === 'text') {
        const t = s.text;
        if (!t) return 'Auto';
        const bits = [];
        if (t.color) bits.push('Text ' + t.color);
        if (t.heading) bits.push('headings');
        if (t.accent) bits.push('buttons');
        if (t.align) bits.push({ left: 'left', center: 'centred', right: 'right' }[t.align]);
        return bits.join(' · ').replace(/^./, (c) => c.toUpperCase());
      }
      if (prefix === 'type') {
        const t = s.type;
        if (!t) return 'Template';
        const bits = [];
        if (t.heading_font) bits.push(font(t.heading_font));
        if (t.heading_size) bits.push(t.heading_size + ' px');
        if (t.body_font && t.body_font !== t.heading_font) bits.push(font(t.body_font));
        return bits.join(' · ') || 'Changed';
      }
      if (prefix === 'spacing') {
        const t = s.spacing;
        if (!t) return 'Template';
        const bits = [];
        if (t.top != null) bits.push(t.top + ' px above');
        if (t.bottom != null) bits.push(t.bottom + ' px below');
        if (t.width) bits.push(t.width + ' width');
        if (t.radius != null && !bits.length) bits.push(t.radius + ' px corners');
        return bits.slice(0, 2).join(' · ');
      }
      if (prefix === 'visibility') {
        const v = s.visibility;
        if (!v || header) return 'Every screen';
        const names = { phone: 'phones', tablet: 'tablets', desktop: 'computers' };
        return 'Hidden on ' + this.listWords(Object.keys(v).map((k) => names[k]));
      }
      return '';
    },
    /* Text on a custom colour over the section's background: warn below 4.5:1 (not blocking). */
    inkWarnings(sec) {
      const s = cleanStyle(sec.style, sec.type === 'header');
      if (!s.text || !s.text.color || !s.background) return [];
      const b = s.background;
      const ground = b.type === 'color' ? b.color : b.type === 'gradient' ? b.gradient.from : b.overlay && b.overlay.opacity >= 40 ? b.overlay.color : null;
      if (!ground) return [];
      const r = contrast(s.text.color, ground);
      return r < 4.5 ? ['Text and background have a contrast of ' + r.toFixed(1) + ':1. Aim for 4.5:1 so everyone can read it.'] : [];
    },
    styleTarget(c) {
      if (c.scope === 'site') { if (!isObj(this.theme.style)) this.theme.style = {}; return this.theme.style; }
      const sec = this.current;
      if (!sec) return {};
      if (!isObj(sec.style)) sec.style = {};
      return sec.style;
    },
    sval(c) {
      if (c.get) return c.get();
      const v = getPath(c.scope === 'site' ? this.theme?.style : this.current?.style, c.path);
      return v === undefined ? null : v;
    },
    sstr(c) { const v = this.sval(c); return v === null ? String(c.fallback ?? '') : String(v); },
    snum(c) { const v = this.sval(c); return v === null ? (c.def ?? null) : Number(v); },
    sset(c, v) {
      if (c.set) c.set(v);
      else if (c.path === 'background.type') this.setBgType(v);
      else setPath(this.styleTarget(c), c.path, v === undefined ? null : v);
      this.clearErr(c.err);
      this.styleChanged(c);
    },
    setBgType(type) {
      const st = this.styleTarget({ scope: 'section' });
      if (type === 'none' || !type) { delete st.background; return; }
      const bg = isObj(st.background) ? st.background : (st.background = {});
      bg.type = type;
      if (type === 'color' && !isHex(bg.color)) bg.color = this.themeHex('accent');
      if (type === 'gradient' && !(isObj(bg.gradient) && isHex(bg.gradient.from) && isHex(bg.gradient.to))) bg.gradient = { from: this.themeHex('accent'), to: this.themeHex('ink'), angle: 135, kind: 'linear' };
      if (type === 'image' && !isObj(bg.overlay)) bg.overlay = { color: '#000000', opacity: 30 };
      Object.keys(this.errors).filter((k) => k.startsWith(this.curKey + ':style.background')).forEach((k) => this.clearErr(k));
    },
    styleChanged(c) {
      this.touch('style:' + (c.scope === 'site' ? 'site' : this.curKey) + ':' + (c.path || ''));
      if (c.scope === 'site') this.pushSiteStyle();
      else this.pushStyle(this.curKey);
    },
    /* Colour fields: the hex box sets the colour once it reads as #rrggbb (or #rgb on leaving the box). */
    hexInput(c, el) {
      let v = el.value.trim().toLowerCase();
      if (v === '' && c.optional) { this.sset(c, null); return; }
      if (v && v[0] !== '#') v = '#' + v;
      if (isHex(v) && v !== this.sval(c)) this.sset(c, v);
    },
    hexBlur(c, el) {
      let v = el.value.trim().toLowerCase();
      if (v && v[0] !== '#') v = '#' + v;
      const full = toHex(v);
      if (full && full !== this.sval(c)) this.sset(c, full);
      else if (v && !full) this.say('Colours are written like #1a2b3c. The colour was not changed.');
      el.value = this.sval(c) || '';
    },
    toggleOn(c) { return c.shown ? this.sval(c) !== false : !!this.sval(c); },
    toggleSet(c, on, el) {
      if (c.shown) {
        if (!on) {
          const vis = cleanStyle(this.current?.style).visibility || {};
          if (Object.keys(vis).filter((d) => d !== c.path.split('.')[1]).length >= 2) {
            el.checked = true;
            this.notify('bad', 'Show the section on at least one kind of screen, or hide the whole section instead.');
            return;
          }
        }
        this.sset(c, on ? null : false);
      } else {
        this.sset(c, on ? true : null);
      }
    },
    gradCss() {
      const g = getPath(this.current?.style, 'background.gradient') || {};
      if (!isHex(g.from) || !isHex(g.to)) return 'var(--panel)';
      return g.kind === 'radial' ? 'radial-gradient(circle at center, ' + g.from + ', ' + g.to + ')' : 'linear-gradient(' + (isNum(g.angle) ? g.angle : 135) + 'deg, ' + g.from + ', ' + g.to + ')';
    },
    gradLabel() {
      const g = getPath(this.current?.style, 'background.gradient') || {};
      return 'Preview: ' + (g.kind === 'radial' ? 'radial' : 'linear') + ' gradient from ' + (g.from || '') + ' to ' + (g.to || '') + (g.kind === 'radial' ? '' : ' at ' + (isNum(g.angle) ? g.angle : 135) + ' degrees');
    },
    openStyleMedia(c) {
      const current = this.sval(c);
      this.md.target = (id) => { this.sset(c, id); };
      this.md.label = (this.current ? this.defName(this.current.type) + ' · ' : '') + 'Background picture';
      this.md.mode = 'pick';
      this.md.sel = typeof current === 'number' ? current : null;
      this.md.error = '';
      this.md.usedOn = null;
      this.mdSyncAlt();
      this.openDialog('media', 'mediaUpload');
      if (!this.md.items.length) this.loadMedia(true);
    },
    resetStyle() {
      const sec = this.current;
      if (!sec || !this.hasStyle(sec)) return;
      sec.style = {};
      this.dropErrors((k) => k.startsWith(this.curKey + ':style'));
      this.commitNow();
      this.pushStyle(this.curKey);
      this.say(this.defName(sec.type) + ' is back to the template’s look. Undo brings your style back.');
    },
    /* Strays: style errors the server sent for a path no control shows. */
    styleStrays() {
      const k = this.curKey;
      if (!k) return [];
      const shown = new Set();
      this.styleGroups().forEach((g) => g.rows.forEach((c) => { if (c.err) shown.add(c.err); }));
      return Object.entries(this.errors).filter(([e]) => e.startsWith(k + ':style') && !shown.has(e)).map(([, m]) => m);
    },

    /* Site style (Theme → Site style) */
    siteRows(part) {
      const S = { scope: 'site' };
      const px = (v) => v + ' px';
      if (part === 'colours') {
        const rows = [this.sc('palette', 'toggle', 'Use my own colours', { ...S, hint: 'They replace the template’s colours and the accent colour on every page.', get: () => isObj(this.theme?.style?.palette), set: (on) => this.setOwnPalette(on) })];
        if (isObj(this.theme?.style?.palette)) {
          rows.push(this.sc('palette.canvas', 'color', 'Background', S), this.sc('palette.surface', 'color', 'Cards and panels', S), this.sc('palette.ink', 'color', 'Text', S), this.sc('palette.accent', 'color', 'Accent: buttons and links', S));
        }
        return rows;
      }
      if (part === 'fonts') return [this.sc('heading_font', 'font', 'Headings', S), this.sc('body_font', 'font', 'Text', S)];
      return [
        this.sc('base_size', 'slider', 'Text size', { ...S, min: 14, max: 20, at: 16, fmt: px, hint: 'Body text on every page. Headings keep their sizes.' }),
        this.sc('radius', 'slider', 'Corner radius', { ...S, min: 0, max: 24, at: 8, fmt: px }),
        this.sc('button', 'seg', 'Buttons', { ...S, options: [{ v: '', t: 'Template' }, { v: 'pill', t: 'Rounded' }, { v: 'square', t: 'Square' }], fallback: '' }),
        this.sc('motion', 'seg', 'Animation on scroll', { ...S, options: [{ v: '', t: 'Off' }, { v: 'fade-up', t: 'Fade up' }, { v: 'fade', t: 'Fade in' }, { v: 'zoom', t: 'Zoom in' }], fallback: '', hint: 'Sections and cards ease in as visitors scroll. Shows in Preview and on the live site, not while editing.' }),
        this.sc('heading_line', 'seg', 'Section headings', { ...S, options: [{ v: '', t: 'Plain' }, { v: 'before', t: 'Line before' }, { v: 'split', t: 'Line, text beside' }, { v: 'sides', t: 'Centred, lines both sides' }], fallback: '', hint: 'A fine line with the headings of sections such as features, gallery and projects. "Text beside" puts their text to the right on computers.' }),
        this.sc('card_badge', 'seg', 'Badge on products on sale', { ...S, options: [{ v: '', t: 'None' }, { v: 'sale', t: 'Sale' }, { v: 'off', t: '% off' }, { v: 'hot', t: 'Hot pick' }], fallback: '', hint: 'Online stores: a corner label on product cards that have an MRP above the price.' }),
        this.sc('quick_add', 'toggle', 'Add to cart on product cards', { ...S, hint: 'Online stores: products without options go straight to the cart; the others open their page to choose.' }),
        this.sc('card_shape', 'seg', 'Product pictures', { ...S, options: [{ v: '', t: 'Template' }, { v: 'rounded', t: 'Rounded' }, { v: 'arch', t: 'Arch top' }], fallback: '', hint: 'Online stores: the shape of the pictures on product cards.' }),
        this.sc('featured_label', 'text', 'Label on featured products', { ...S, max: 20, hint: 'Online stores: a corner label such as "Top seller" on the products you mark as featured. Empty for none.' }),
      ];
    },
    setOwnPalette(on) {
      const st = this.styleTarget({ scope: 'site' });
      if (!on) { delete st.palette; return; }
      const p = this.paletteNow();
      st.palette = { canvas: lc(p.canvas || '#ffffff'), surface: lc(p.surface || '#ffffff'), ink: lc(p.ink || '#111111'), accent: lc(this.accentHex(this.theme.accent_token)) };
    },
    siteWarnings() {
      const p = cleanSite(this.theme?.style).palette;
      if (!p) return [];
      const out = [];
      const r1 = contrast(p.ink, p.canvas);
      const r2 = contrast(p.ink, p.surface);
      const r3 = contrast('#ffffff', p.accent);
      if (r1 < 4.5) out.push('Text on the background has a contrast of ' + r1.toFixed(1) + ':1. Aim for 4.5:1 so everyone can read it.');
      if (r2 < 4.5) out.push('Text on cards has a contrast of ' + r2.toFixed(1) + ':1. Aim for 4.5:1 so everyone can read it.');
      if (r3 < 4.5) out.push('White text on the accent has a contrast of ' + r3.toFixed(1) + ':1, so buttons use dark text. Pick a darker accent to keep white text.');
      return out;
    },
    siteStyled() { return Object.keys(cleanSite(this.theme?.style)).length > 0; },
    siteSummary() {
      const s = cleanSite(this.theme?.style);
      const bits = [];
      if (s.palette) bits.push('Own colours');
      if (s.heading_font) bits.push(this.fontInfo(s.heading_font)?.name || s.heading_font);
      if (!bits.length && Object.keys(s).length) bits.push('Changed');
      return bits.join(' · ') || 'Template';
    },
    resetSiteStyle() {
      if (!this.siteStyled()) return;
      this.theme.style = {};
      this.dropErrors((k) => k.startsWith('theme:style'));
      this.commitNow();
      this.pushSiteStyle();
      this.say('Site style is back to the template’s. Undo brings yours back.');
    },

    /* Live preview: the frame restyles a section's wrapper and the body (resources/js/editor-frame.js). */
    styleCtx(header = false) {
      return {
        header,
        image: (v) => { const i = this.imageInfo(v); return i && i.url ? i.url : null; },
        stack: (k) => this.fontInfo(k)?.stack || null,
      };
    },
    styleKey(sec) {
      const header = sec.type === 'header';
      const a = styleAttributes(cleanStyle(sec.style, header), this.styleCtx(header));
      return { a, key: a.className + '|' + a.style };
    },
    pushStyle(id) {
      if (!this.frameReady || !id) return;
      const sec = GLOBALS.includes(id) ? this.theme?.sections?.[id] : this.sections.find((s) => s.id === id);
      if (!sec) return;
      const { a, key } = this.styleKey(sec);
      if (frameAttrs[id] === key) return;
      frameAttrs[id] = key;
      this.postFrame({ type: 'style', id, className: a.className, style: a.style, fontUrls: this.fontUrls(a.fonts) });
    },
    syncStyles() {
      this.sections.forEach((s) => this.pushStyle(s.id));
      GLOBALS.forEach((k) => { if (this.theme?.sections?.[k]) this.pushStyle(k); });
      this.pushSiteStyle();
    },
    /* Body variables: what the storefront layout puts there (template palette, accent token) under the site style. */
    siteKey(style, theme) {
      const a = siteStyleAttributes(cleanSite(style), this.styleCtx());
      const base = {};
      ['canvas', 'ink', 'surface'].forEach((k) => { if (isHex(this.palette[k])) base['--' + k] = lc(this.palette[k]); });
      base['--accent'] = this.accentHex(theme ? theme.accent_token : 'template');
      const css = inlineVars({ ...base, ...a.vars });
      return { a, css, key: a.className + '|' + css };
    },
    pushSiteStyle() {
      if (!this.frameReady || !this.theme) return;
      const { a, css, key } = this.siteKey(this.theme.style, this.theme);
      if (frameSite === key) return;
      frameSite = key;
      this.postFrame({ type: 'site-style', className: a.className, style: css, fontUrls: this.fontUrls(a.fonts) });
    },
    /* At each frame load: what the server drew (the saved drafts), so only differences are pushed. */
    rememberFrame() {
      frameAttrs = {};
      frameSite = '';
      try {
        const p = JSON.parse(savedPage || '{}');
        (Array.isArray(p.sections) ? p.sections : []).forEach((s) => { frameAttrs[s.id] = this.styleKey(s).key; });
      } catch (e) { /* nothing saved yet */ }
      try {
        const t = JSON.parse(savedTheme || '{}');
        GLOBALS.forEach((g) => { if (isObj(t.sections?.[g])) frameAttrs[g] = this.styleKey(t.sections[g]).key; });
        if (isObj(t)) frameSite = this.siteKey(t.style, t).key;
      } catch (e) { /* nothing saved yet */ }
    },

    /* ---------- Addresses ("{id}" templates from the state, else built from the base) ---------- */
    url(name, id) {
      const t = this.urls[name];
      if (typeof t === 'string' && t.includes('{id}')) return t.replace('{id}', encodeURIComponent(String(id)));
      const base = { page: this.urls.pages, restore: this.urls.revisions, media_item: this.urls.media, preview_page: this.urls.preview }[name] || '';
      return base + '/' + encodeURIComponent(String(id)) + (name === 'restore' ? '/restore' : '');
    },

    /* ---------- Selection, panels, sheets ---------- */
    select(scope, id, opts = {}) {
      this.sel = { scope, id };
      this.panel = 'section';
      this.panelOpen = true;
      this.openItem = null;
      this.linkBar.open = null;
      if (opts.fromList && this.sheet) this.sheet = 'settings';
      const sec = this.current;
      if (sec) {
        const def = this.defs[sec.type];
        const pf = def?.fields.find((f) => f.type === 'products');
        if (pf) this.loadProducts(sec.settings[pf.key] || []);
      }
      if (!opts.fromFrame) this.postFrame({ type: 'select', sectionId: id, scroll: true });
      if (opts.focusField) this.$nextTick(() => this.focusField(opts.focusField));
    },
    focusField(path) {
      const m = /^blocks\.(\d+)\./.exec(path);
      if (m && this.current) { const b = this.current.blocks[Number(m[1])]; if (b) this.openItem = b.id; }
      this.$nextTick(() => {
        const row = (m ? this.rows(this.current, Number(m[1])) : this.rows(this.current)).find((r) => r.path === path);
        const el = row ? document.getElementById(row.id) : null;
        if (el) { el.focus({ preventScroll: false }); el.scrollIntoView({ block: 'nearest' }); }
      });
    },
    showPanel(name) {
      if (this.panel !== name) this.$nextTick(() => { const b = this.$el.querySelector('.ed-right__body'); if (b) b.scrollTop = 0; });
      this.panel = name;
      this.panelOpen = true;
      if (name !== 'section') { this.sel = null; this.postFrame({ type: 'select', sectionId: null, scroll: false }); }
      if (this.sheet) this.sheet = 'settings';
      if (name === 'revisions') this.loadRevisions(this.revs.doc ?? this.page?.id ?? 'theme');
      if (window.innerWidth < 1200) this.$nextTick(() => this.$refs.panelTitle?.focus());
    },
    closePanel() {
      this.panelOpen = false;
      if (this.sheet === 'settings') this.sheet = '';
    },
    toggleSheet(name) {
      const opening = this.sheet !== name;
      this.sheet = opening ? name : '';
      if (opening) {
        this.$nextTick(() => {
          const target = name === 'settings' ? this.$refs.panelTitle : document.getElementById(name === 'pages' ? 'ed-pages-h' : 'ed-secs-h');
          target?.focus();
        });
      }
    },
    closeSheet() {
      if (!this.sheet) return;
      const name = this.sheet;
      this.sheet = '';
      this.$nextTick(() => document.querySelector('.ed-bottom [data-sheet-btn="' + name + '"]')?.focus());
    },

    /* ---------- Pages ---------- */
    async openPage(id) {
      id = Number(id);
      if (!id || id === this.pageId) return;
      if (this.dirtyPage) {
        const ok = await this.save();
        if (!ok) { this.$nextTick(() => { if (this.$refs.pagePick) this.$refs.pagePick.value = String(this.pageId); }); this.say('Fix the fields marked in red, then switch pages.'); return; }
      }
      await this.loadPage(id);
      if (this.sheet === 'pages') this.sheet = 'sections';
    },
    async loadPage(id) {
      this.loadingPage = true;
      try {
        const data = await api('GET', this.url('page', id));
        this.usePage(data.page, data.sections, data.media);
      } catch (e) {
        this.notify('bad', 'The page could not be opened. ' + e.message);
      }
      this.loadingPage = false;
    },
    usePage(page, sections, media) {
      if (isObj(media) || Array.isArray(media)) this.cacheMedia(media);
      this.page = { id: Number(page.id), title: String(page.title ?? ''), slug: String(page.slug ?? ''), kind: page.kind === 'home' ? 'home' : 'page', visible: page.visible !== false, seo_title: String(page.seo_title ?? ''), seo_description: String(page.seo_description ?? '') };
      this.pageId = this.page.id;
      this.sections = (Array.isArray(sections) ? sections : []).filter(isObj).map((s) => normSection(s, this.defs[s.type]));
      if (page.draft_saved_at) this.savedAt = page.draft_saved_at;
      savedPage = this.pageSnapshot();
      this.errors = {};
      this.lastError = '';
      this.resetHistory();
      this.sel = null;
      this.panel = 'page';
      this.panelOpen = false;
      this.revs.doc = this.page.id;
      const url = new URL(window.location.href);
      url.searchParams.set('page', String(this.page.id));
      window.history.replaceState(null, '', url);
      this.loadFrame();
      this.preloadMedia();
    },
    preloadMedia() {
      const ids = new Set();
      const scan = (sec) => {
        const def = this.defs[sec.type];
        if (!def) return;
        def.fields.forEach((f) => { if (f.type === 'image' && typeof sec.settings[f.key] === 'number') ids.add(sec.settings[f.key]); });
        const styleImage = getPath(sec.style, 'background.image');
        if (typeof styleImage === 'number') ids.add(styleImage);
        sec.blocks.forEach((b) => (blockDefs(def)[b.type]?.fields || []).forEach((f) => { if (f.type === 'image' && typeof b.settings[f.key] === 'number') ids.add(b.settings[f.key]); }));
      };
      this.sections.forEach(scan);
      GLOBALS.forEach((k) => { if (this.theme?.sections?.[k]) scan(this.theme.sections[k]); });
      if ([...ids].some((id) => !this.media[id]) && !this.md.items.length) this.loadMedia(true);
    },
    async refreshState() {
      try {
        const data = await api('GET', this.urls.state);
        this.applyState({ ...data, theme: this.dirtyTheme ? null : data.theme });
      } catch (e) { /* the list keeps its last known state */ }
    },
    pageUrl(p) { return 'https://' + this.site.host + '/' + (p ? p.slug : ''); },
    slugInput(e) {
      const v = e.target.value.toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/-{2,}/g, '-').replace(/^-+/, '').slice(0, 80);
      if (e.target.value !== v) e.target.value = v;
      this.page.slug = v;
      this.clearErr('page:slug');
      this.touch('page:slug');
    },
    slugBlur() { if (this.page) this.page.slug = this.page.slug.replace(/-+$/, ''); },
    slugProblem(slug) {
      if (this.isHome) return '';
      if (!slug) return 'Give the page an address.';
      if (!SLUG.test(slug)) return 'Use lower-case letters and numbers, with single dashes between words.';
      if (RESERVED.includes(slug)) return '“/' + slug + '” is used by the store itself. Choose another address.';
      if (this.pages.some((p) => p.slug === slug && p.id !== this.page.id)) return 'Another page already uses this address.';
      return '';
    },
    pageInput(field) { this.clearErr('page:' + field); this.touch('page:' + field); },

    openAddPage(copy = null) {
      this.addPg = { title: copy ? 'Copy of ' + copy.title : '', slug: '', slugTouched: false, from: copy ? 'copy' : 'blank', copyOf: copy ? copy.id : this.page?.id ?? null, booking: this.bookingPages[0]?.id ?? null, busy: false, errors: {} };
      if (copy) this.addPg.slug = slugify(this.addPg.title);
      this.openDialog('addPage', 'addTitle');
    },
    // The page is called after the booking page until the person writes a title.
    chooseBooking(id) {
      const names = this.bookingPages.map((p) => p.title);
      this.addPg.booking = Number(id);
      const page = this.bookingPages.find((p) => p.id === this.addPg.booking);
      if (page && (!this.addPg.title.trim() || names.includes(this.addPg.title))) { this.addPg.title = page.title; this.addTitleInput(); }
    },
    addTitleInput() { if (!this.addPg.slugTouched) this.addPg.slug = slugify(this.addPg.title); },
    async submitAddPage() {
      const title = this.addPg.title.trim();
      const errors = {};
      if (!title) errors.title = 'Give the page a title.';
      if (title.length > 120) errors.title = 'A page title can be up to 120 characters.';
      if (this.addPg.slug && (!SLUG.test(this.addPg.slug) || RESERVED.includes(this.addPg.slug))) errors.slug = 'Use lower-case letters, numbers and dashes, and not a store address such as /cart.';
      this.addPg.errors = errors;
      if (Object.keys(errors).length) return;
      if (this.dirtyPage && !(await this.save())) { this.closeDialog('addPage'); return; }
      this.addPg.busy = true;
      try {
        const body = { title, from: this.addPg.from };
        if (this.addPg.slug) body.slug = this.addPg.slug;
        if (this.addPg.from === 'copy') body.copy_of = Number(this.addPg.copyOf);
        if (this.addPg.from === 'booking') body.booking_page = Number(this.addPg.booking);
        const data = await api('POST', this.urls.pages, body);
        await this.refreshState();
        this.closeDialog('addPage');
        if (isObj(data.page) && Array.isArray(data.sections)) this.usePage(data.page, data.sections);
        else if (data.id || (data.page && data.page.id)) await this.loadPage(Number(data.id || data.page.id));
        this.notify('ok', '“' + title + '” was added as a draft. Publish to make it live.');
      } catch (e) {
        const errs = e.data && isObj(e.data.errors) ? e.data.errors : null;
        this.addPg.errors = errs ? Object.fromEntries(Object.entries(errs).map(([k, v]) => [k === 'copy_of' || k === 'booking_page' || k === 'from' ? 'title' : k, Array.isArray(v) ? v[0] : String(v)])) : { title: e.message };
      }
      this.addPg.busy = false;
    },
    async duplicatePage(p) {
      if (this.dirtyPage && !(await this.save())) return;
      try {
        const data = await api('POST', this.urls.pages, { title: ('Copy of ' + p.title).slice(0, 120), from: 'copy', copy_of: p.id });
        await this.refreshState();
        if (isObj(data.page) && Array.isArray(data.sections)) this.usePage(data.page, data.sections);
        else if (data.id || (data.page && data.page.id)) await this.loadPage(Number(data.id || data.page.id));
        this.notify('ok', 'Copied “' + p.title + '”. The copy is a draft until you publish.');
      } catch (e) { this.notify('bad', 'The page was not copied. ' + firstError(e)); }
    },
    async deletePage(p) {
      if (p.kind === 'home') return;
      const yes = await this.ask({ title: 'Delete “' + p.title + '”?', text: 'The page and its draft are deleted' + (p.status !== 'draft' ? ', and visitors to /' + p.slug + ' get “page not found” straight away' : '') + '. Menu links to it stop working. This cannot be undone.', ok: 'Delete page', danger: true });
      if (yes !== 'ok') return;
      try {
        await api('DELETE', this.url('page', p.id));
        const wasCurrent = p.id === this.pageId;
        if (wasCurrent) { savedPage = this.pageSnapshot(); this.dirtyPage = false; }
        await this.refreshState();
        if (wasCurrent) { this.pageId = null; const home = this.pages.find((x) => x.kind === 'home') || this.pages[0]; if (home) await this.loadPage(home.id); }
        this.notify('ok', '“' + p.title + '” was deleted.');
      } catch (e) { this.notify('bad', 'The page was not deleted. ' + firstError(e)); }
    },
    async pageSettings(p) {
      if (p.id !== this.pageId) await this.openPage(p.id);
      if (p.id === this.pageId) this.showPanel('page');
    },
    async pageVersions(p) {
      if (p.id !== this.pageId) await this.openPage(p.id);
      this.revs.doc = p.id;
      this.showPanel('revisions');
    },

    /* ---------- Sections ---------- */
    makeSection(type) {
      const def = this.defs[type];
      const base = isObj(this.presets[type]) ? plain(this.presets[type]) : { type, hidden: false, settings: {}, blocks: [] };
      base.id = newId();
      base.type = type;
      base.blocks = (Array.isArray(base.blocks) ? base.blocks : []).map((b) => ({ ...b, id: newId() }));
      const sec = normSection(base, def);
      // Without starter content from the server, a required line starts with the section's name
      // so the new section can be saved straight away.
      if (def && !isObj(this.presets[type])) def.fields.forEach((f) => { if (f.required && f.type === 'text' && !sec.settings[f.key]) sec.settings[f.key] = def.name; });
      return sec;
    },
    openLibrary(at = null) {
      this.lib = { q: '', group: 'all', at: at === null ? (this.currentIndex >= 0 ? this.currentIndex + 1 : this.sections.length) : at };
      this.openDialog('library', 'libSearch');
    },
    libAfterText() {
      const at = this.lib.at ?? this.sections.length;
      if (!this.sections.length) return 'It goes on ' + (this.page?.title || 'this page') + '. You can move it later.';
      if (at <= 0) return 'It goes first on ' + this.page?.title + '. You can move it later.';
      const before = this.sections[at - 1];
      return 'It goes after ' + this.defName(before.type) + ' on ' + this.page?.title + '. You can move it later.';
    },
    addSection(type) {
      const sec = this.makeSection(type);
      const at = Math.max(0, Math.min(this.lib.at ?? this.sections.length, this.sections.length));
      this.sections.splice(at, 0, sec);
      this.commitNow();
      this.previewStale = true;
      this.closeDialog('library');
      this.select('page', sec.id);
      this.say(this.defName(type) + ' added as section ' + (at + 1) + ' of ' + this.sections.length + '. Save to see it in the preview.');
    },
    moveSection(i, d, refocus = null) {
      const j = i + d;
      if (j < 0 || j >= this.sections.length) return;
      const list = this.sections;
      const [moved] = list.splice(i, 1);
      list.splice(j, 0, moved);
      this.commitNow();
      this.postFrame({ type: 'order', ids: list.map((s) => s.id) });
      this.say(this.defName(moved.type) + ' moved to position ' + (j + 1) + ' of ' + list.length + '.');
      if (refocus) {
        this.$nextTick(() => {
          const row = document.querySelector('[data-sec="' + moved.id + '"]');
          const target = row && row.querySelector(refocus);
          if (target && !target.disabled) target.focus();
          else if (row) (row.querySelector('.ed-move:not(:disabled)') || row.querySelector('.ed-sec__main'))?.focus();
        });
      }
    },
    gripKey(e, i) {
      if (e.key === 'ArrowUp' || e.key === 'ArrowDown') { e.preventDefault(); this.moveSection(i, e.key === 'ArrowUp' ? -1 : 1, '.ed-sec__grip'); }
    },
    dragStart(e, i) {
      if (!gripDown) { e.preventDefault(); return; }
      dragFrom = i;
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', String(i));
      e.currentTarget.classList.add('is-dragging');
    },
    dragOver(e, i) {
      if (dragFrom < 0) return;
      e.preventDefault();
      const r = e.currentTarget.getBoundingClientRect();
      const after = e.clientY > r.top + r.height / 2;
      document.querySelectorAll('.ed-sec.is-drop-before, .ed-sec.is-drop-after').forEach((el) => el.classList.remove('is-drop-before', 'is-drop-after'));
      if (i !== dragFrom) e.currentTarget.classList.add(after ? 'is-drop-after' : 'is-drop-before');
    },
    drop(e, i) {
      if (dragFrom < 0) return;
      e.preventDefault();
      const r = e.currentTarget.getBoundingClientRect();
      let to = e.clientY > r.top + r.height / 2 ? i + 1 : i;
      if (dragFrom < to) to -= 1;
      const from = dragFrom;
      this.dragEnd();
      if (to !== from) this.moveSection(from, to - from);
    },
    dragEnd() {
      dragFrom = -1;
      gripDown = false;
      document.querySelectorAll('.ed-sec.is-dragging, .ed-sec.is-drop-before, .ed-sec.is-drop-after').forEach((el) => el.classList.remove('is-dragging', 'is-drop-before', 'is-drop-after'));
    },
    gripPress(down) { gripDown = down; },
    toggleHidden(sec) {
      sec.hidden = !sec.hidden;
      this.commitNow();
      this.postFrame({ type: 'hidden', sectionId: sec.id, hidden: sec.hidden });
      this.say(this.defName(sec.type) + (sec.hidden ? ' is hidden from visitors.' : ' shows to visitors again.'));
    },
    duplicateSection(i) {
      const src = this.sections[i];
      if (!src) return;
      const copy = normSection({ ...plain(src), id: newId(), blocks: src.blocks.map((b) => ({ ...plain(b), id: newId() })) }, this.defs[src.type]);
      this.sections.splice(i + 1, 0, copy);
      this.commitNow();
      this.previewStale = true;
      this.select('page', copy.id);
      this.say(this.defName(src.type) + ' copied below the original.');
    },
    async removeSection(i) {
      const sec = this.sections[i];
      if (!sec) return;
      const yes = await this.ask({ title: 'Remove ' + this.defName(sec.type) + '?', text: 'It is removed from your draft of ' + this.page.title + '. You can undo this until you leave the editor; visitors see the change only after you publish.', ok: 'Remove section', danger: true });
      if (yes !== 'ok') return;
      this.sections.splice(i, 1);
      Object.keys(this.errors).filter((k) => k.startsWith(sec.id + ':')).forEach((k) => delete this.errors[k]);
      this.errors = { ...this.errors };
      this.commitNow();
      this.postFrame({ type: 'remove', sectionId: sec.id });
      if (this.sel && this.sel.id === sec.id) { this.sel = null; this.panel = 'page'; }
      this.say(this.defName(sec.type) + ' removed. Undo brings it back.');
    },

    /* Blocks (repeatable items) */
    addBlock(type) {
      const sec = this.current;
      const bd = blockDefs(this.currentDef)[type];
      if (!sec || !bd) return;
      if (this.blockCount(sec, type) >= bd.max) return;
      const settings = {};
      bd.fields.forEach((f) => { settings[f.key] = normValue(f, undefined); });
      const b = { id: newId(), type, settings };
      sec.blocks.push(b);
      this.openItem = b.id;
      this.commitNow();
      this.previewStale = true;
      this.$nextTick(() => document.querySelector('[data-item="' + b.id + '"] input, [data-item="' + b.id + '"] select, [data-item="' + b.id + '"] textarea')?.focus());
    },
    moveBlock(bi, d) {
      const list = this.current.blocks;
      const j = bi + d;
      if (j < 0 || j >= list.length) return;
      const [b] = list.splice(bi, 1);
      list.splice(j, 0, b);
      this.commitNow();
      this.previewStale = true;
      this.say('Moved to position ' + (j + 1) + ' of ' + list.length + '.');
    },
    removeBlock(bi) {
      const list = this.current.blocks;
      list.splice(bi, 1);
      this.commitNow();
      this.previewStale = true;
      this.say('Item removed. Undo brings it back.');
    },

    /* Menus */
    async planHeaderLink() {
      const h = this.helper;
      if (h.busy) return;
      if (h.aiSuggested) { this.reviewHeaderLink(); return; }
      h.proposed = false;
      h.busy = true;
      h.reply = 'Thinking…';
      if (!h.requestId || h.requestMessage !== h.message.trim()) {
        h.requestId = crypto.randomUUID();
        h.requestMessage = h.message.trim();
      }
      try {
        const plan = await api('POST', this.urls.ai_plan, { message: h.message.trim(), request_id: h.requestId });
        h.reply = String(plan.reply || 'Review the suggestion.');
        if (plan.action === 'add_header_link') {
          h.label = String(plan.label || '');
          h.pageId = plan.page_id === null ? '' : String(plan.page_id);
          h.aiSuggested = true;
          if (h.pageId) this.reviewHeaderLink();
        }
      } catch (e) {
        h.reply = firstError(e);
        if (e.status === 422) h.requestId = null;
      }
      h.busy = false;
      window.dispatchEvent(new Event('ai-balance-refresh'));
    },
    reviewHeaderLink() {
      const h = this.helper;
      if (!h.label) {
        h.reply = 'What should the new header link say? Enter its name below.';
        h.proposed = false;
        return;
      }
      if (!this.pages.some((p) => String(p.id) === String(h.pageId))) {
        h.reply = 'Which existing page should “' + h.label + '” open? Select it below.';
        h.proposed = false;
        return;
      }
      if (h.label.length > 40 || this.menuCount('header') >= MENU_MAX) {
        h.reply = h.label.length > 40 ? 'Keep the link name under 40 characters.' : 'The header menu is full.';
        h.proposed = false;
        return;
      }
      const page = this.pages.find((p) => String(p.id) === String(h.pageId));
      h.reply = 'Add “' + h.label + '” to this site’s header and link it to “' + page.title + '”?';
      h.proposed = true;
    },
    async applyHeaderLink() {
      const h = this.helper;
      if (!h.proposed || h.busy || !this.theme) return;
      if (this.dirty) {
        h.reply = 'Save your current page and theme changes first, then apply this header link.';
        return;
      }
      if (this.theme.menus.header.some((item) => item.label.toLowerCase() === h.label.toLowerCase())) {
        h.reply = 'A header link with that name already exists. Edit it in Menus.';
        h.proposed = false;
        return;
      }
      h.busy = true;
      const item = { id: newId('m'), label: h.label.trim(),
        link: { kind: 'page', page: Number(h.pageId), url: null }, children: [] };
      this.theme.menus.header.push(item);
      this.commitNow();
      this.previewStale = true;
      const saved = await this.save();
      if (saved) {
        h.reply = 'Added “' + item.label + '” to this site’s draft header. Publish when you want visitors to see it.';
        h.message = ''; h.label = ''; h.pageId = ''; h.proposed = false; h.aiSuggested = false;
      } else {
        this.theme.menus.header = this.theme.menus.header.filter((link) => link.id !== item.id);
        this.commitNow();
        h.reply = 'I could not save the link. Check the editor errors and try again.';
        h.proposed = false;
      }
      h.busy = false;
    },
    menuCount(which) { return (this.theme?.menus?.[which] || []).reduce((n, i) => n + 1 + (i.children ? i.children.length : 0), 0); },
    addMenuItem(which, parent = null) {
      if (this.menuCount(which) >= MENU_MAX) { this.say('A menu holds up to ' + MENU_MAX + ' links.'); return; }
      const item = { id: newId('m'), label: '', link: { kind: 'page', page: this.pages[0]?.id ?? null, url: null }, children: [] };
      (parent ? parent.children : this.theme.menus[which]).push(item);
      if (parent) this.openChild = item.id; else this.openItem = item.id;
      this.commitNow();
      this.previewStale = true;
      this.$nextTick(() => document.getElementById('mi-' + item.id + '-label')?.focus());
    },
    moveMenuItem(list, i, d) {
      const j = i + d;
      if (j < 0 || j >= list.length) return;
      const [item] = list.splice(i, 1);
      list.splice(j, 0, item);
      this.commitNow();
      this.previewStale = true;
      this.say((item.label || 'Link') + ' moved to position ' + (j + 1) + ' of ' + list.length + '.');
    },
    removeMenuItem(list, i) {
      const [item] = list.splice(i, 1);
      this.commitNow();
      this.previewStale = true;
      this.say((item.label || 'Link') + ' removed. Undo brings it back.');
    },
    themeInput(key) { this.clearErr(key); this.touch(key); this.previewStale = true; },

    /* ---------- Undo and redo (client-side snapshots of the page and the theme) ---------- */
    pageSnapshot() { return JSON.stringify({ page: this.page, sections: this.sections }); },
    snapshot() { return JSON.stringify({ page: this.page, sections: this.sections, theme: this.theme }); },
    resetHistory() { past = []; future = []; present = this.snapshot(); lastGroup = null; this.canUndo = false; this.canRedo = false; this.recomputeDirty(); },
    touch(group) {
      this.lastError = this.errorCount ? this.lastError : '';
      clearTimeout(commitTimer);
      commitTimer = setTimeout(() => this.commit(group), 350);
      this.recomputeDirty();
    },
    commitNow() { clearTimeout(commitTimer); this.commit(null); },
    flushCommit() { if (commitTimer) { clearTimeout(commitTimer); commitTimer = 0; this.commit(lastGroup); } },
    commit(group) {
      commitTimer = 0;
      const snap = this.snapshot();
      if (snap === present) { this.recomputeDirty(); return; }
      if (group && group === lastGroup && Date.now() - lastCommitAt < 1500 && past.length) {
        present = snap;
      } else {
        past.push(present);
        if (past.length > 100) past.shift();
        present = snap;
      }
      future = [];
      lastGroup = group;
      lastCommitAt = Date.now();
      this.canUndo = past.length > 0;
      this.canRedo = false;
      this.recomputeDirty();
    },
    undo() {
      this.flushCommit();
      if (!past.length) return;
      future.push(present);
      present = past.pop();
      this.restore(present);
      this.say('Undone.');
    },
    redo() {
      if (!future.length) return;
      past.push(present);
      present = future.pop();
      this.restore(present);
      this.say('Redone.');
    },
    restore(snap) {
      const d = JSON.parse(snap);
      this.page = d.page;
      this.sections = d.sections;
      this.theme = d.theme;
      lastGroup = null;
      this.canUndo = past.length > 0;
      this.canRedo = future.length > 0;
      if (this.sel && !this.current) { this.sel = null; this.panel = 'page'; }
      this.recomputeDirty();
      this.syncFrame();
    },
    recomputeDirty() {
      this.dirtyPage = !!this.page && this.pageSnapshot() !== savedPage;
      this.dirtyTheme = !!this.theme && JSON.stringify(this.theme) !== savedTheme;
    },

    /* ---------- Save ---------- */
    async save() {
      this.flushCommit();
      if (this.saving) { this.saveAgain = true; return true; }
      if (!this.dirty) { this.say('Everything is saved.'); return true; }
      this.saving = true;
      this.lastError = '';
      let ok = true;
      let anySaved = false;
      const jobs = [];
      if (this.dirtyPage && this.page) {
        const sentSnap = this.pageSnapshot();
        // Styles go out cleaned (no defaults); an unstyled section sends no style at all.
        const sent = plain(this.sections).map((s) => { const st = cleanStyle(s.style, false); if (Object.keys(st).length) s.style = st; else delete s.style; return s; });
        const pageId = this.page.id;
        const body = { title: this.page.title, visible: this.page.visible, seo_title: this.page.seo_title, seo_description: this.page.seo_description, sections: sent };
        // The home page has no address of its own (an empty slug would arrive as null and fail validation).
        if (this.page.kind !== 'home') body.slug = this.page.slug;
        jobs.push(api('PUT', this.url('page', pageId), body).then((r) => {
          anySaved = true;
          if (this.page && this.page.id === pageId) { savedPage = sentSnap; this.dropErrors((k) => k.startsWith('page:') || sent.some((s) => k.startsWith(s.id + ':'))); }
          if (r && r.saved_at) this.savedAt = r.saved_at; else this.savedAt = new Date().toISOString();
          const p = this.pages.find((x) => x.id === pageId);
          const summary = r && isObj(r.page) ? r.page : null;
          if (p) {
            p.title = summary ? String(summary.title) : body.title;
            p.slug = summary ? String(summary.slug ?? '') : body.slug ?? p.slug;
            p.visible = summary ? summary.visible !== false : body.visible;
            p.status = summary && summary.status ? summary.status : p.status === 'live' ? 'changed' : p.status;
          }
          frameIds = sent.map((s) => s.id);
        }).catch((e) => { ok = false; this.takeErrors(e, 'page', sent); }));
      }
      if (this.dirtyTheme && this.theme) {
        const sentTheme = JSON.stringify(this.theme);
        const t = plain(this.theme);
        GLOBALS.forEach((g) => { const sec = t.sections[g]; if (!sec) return; const st = cleanStyle(sec.style, g === 'header'); if (Object.keys(st).length) sec.style = st; else delete sec.style; });
        const siteStyle = cleanSite(t.style);
        jobs.push(api('PUT', this.urls.theme, { template_key: t.template_key, accent_token: t.accent_token, sections: t.sections, menus: t.menus, seo: t.seo, style: Object.keys(siteStyle).length ? siteStyle : null }).then((r) => {
          anySaved = true;
          savedTheme = sentTheme;
          this.dropErrors((k) => k.startsWith('theme:') || k.startsWith('menus:') || GLOBALS.some((g) => k.startsWith(g + ':')));
          if (r && r.saved_at) this.savedAt = r.saved_at; else this.savedAt = new Date().toISOString();
          if (this.themeStatus !== 'draft') this.themeStatus = 'changed';
        }).catch((e) => { ok = false; this.takeErrors(e, 'theme'); }));
      }
      await Promise.all(jobs);
      this.saving = false;
      this.recomputeDirty();
      if (anySaved) { this.reloadFrame(); }
      if (ok) this.say('Draft saved.');
      else if (this.errorCount) { this.say('Not saved. ' + this.errorCount + ' ' + (this.errorCount === 1 ? 'field needs' : 'fields need') + ' fixing.'); this.showFirstError(); }
      if (this.saveAgain) { this.saveAgain = false; if (this.dirty) return this.save(); }
      return ok;
    },
    dropErrors(test) {
      const next = {};
      Object.entries(this.errors).forEach(([k, v]) => { if (!test(k)) next[k] = v; });
      this.errors = next;
    },
    takeErrors(e, doc, sent = []) {
      this.lastError = e.status === 422 ? 'fix the fields marked in red' : e.message;
      if (e.status !== 422 || !isObj(e.data.errors)) { this.notify('bad', (doc === 'page' ? 'The page was not saved. ' : 'Header, footer and menus were not saved. ') + e.message); return; }
      const next = { ...this.errors };
      Object.entries(e.data.errors).forEach(([key, msgs]) => {
        const msg = Array.isArray(msgs) ? String(msgs[0]) : String(msgs);
        next[this.errorKey(key, doc, sent)] = msg;
      });
      this.errors = next;
    },
    errorKey(key, doc, sent) {
      if (doc === 'page') {
        const m = /^sections\.(\d+)(?:\.(.+))?$/.exec(key);
        if (m) {
          const sec = sent[Number(m[1])];
          if (!sec) return 'page:sections';
          const rest = m[2] || 'section';
          if (/^blocks(\.\d+\.type)?$/.test(rest)) return sec.id + ':blocks';
          return sec.id + ':' + (rest === 'type' ? 'section' : rest);
        }
        return 'page:' + key;
      }
      const k = key.replace(/^theme\./, '').replace(/^sections\./, '');
      const g = GLOBALS.find((x) => k === x || k.startsWith(x + '.'));
      if (g) return g + ':' + (k.slice(g.length + 1) || 'section');
      if (k.startsWith('menus.')) return 'menus:' + k.slice(6);
      return 'theme:' + k;
    },
    showFirstError() {
      const keys = Object.keys(this.errors);
      if (!keys.length) return;
      const k = keys[0];
      const [scope, path] = [k.slice(0, k.indexOf(':')), k.slice(k.indexOf(':') + 1)];
      if (scope === 'page') { this.showPanel('page'); this.$nextTick(() => document.getElementById('pg-' + path.replace('seo_', 'seo-'))?.focus()); return; }
      if (scope === 'theme') {
        this.showPanel(path.startsWith('style') ? 'site-style' : 'theme');
        if (path.startsWith('style.')) this.$nextTick(() => this.$nextTick(() => document.getElementById('st-site-' + path.slice(6).replace(/\./g, '-'))?.focus()));
        return;
      }
      if (scope === 'menus') { this.menusTab = path.startsWith('footer') ? 'footer' : 'header'; this.showPanel('menus'); return; }
      const global = GLOBALS.includes(scope);
      if (!global && !this.sections.some((s) => s.id === scope)) return;
      this.select(global ? 'global' : 'page', scope);
      if (path.startsWith('style')) {
        // A style value the server refused: open the Style tab and the group, then the control.
        this.ptab = 'style';
        const group = { background: 'bg', text: 'text', type: 'type', spacing: 'space', visibility: 'vis' }[path.split('.')[1]];
        if (group) this.sgOpen[group] = true;
        this.$nextTick(() => this.$nextTick(() => {
          const el = document.getElementById('st-' + scope + '-' + path.slice(6).replace(/\./g, '-'));
          if (el) { el.focus({ preventScroll: false }); el.scrollIntoView({ block: 'nearest' }); }
        }));
        return;
      }
      const fm = /^settings\.(.+)$/.exec(path) || /^blocks\.(\d+)\.settings\.(.+)$/.exec(path);
      if (fm) this.focusField(fm.length === 3 ? 'blocks.' + fm[1] + '.' + fm[2] : fm[1]);
    },

    /* ---------- Publish ---------- */
    openPublish() {
      this.pub = { busy: false, error: '' };
      this.openDialog('publish');
    },
    async publish() {
      this.pub.busy = true;
      this.pub.error = '';
      if (this.dirty && !(await this.save())) {
        this.pub.busy = false;
        this.closeDialog('publish');
        this.notify('bad', 'Nothing was published. Fix the fields marked in red, then publish again.');
        return;
      }
      try {
        const r = await api('POST', this.urls.publish, {});
        const count = r && Array.isArray(r.pages) ? r.pages.length + (r.theme ? 1 : 0) : this.publishList.length;
        this.themeStatus = 'live';
        await this.refreshState();
        this.closeDialog('publish');
        this.notify('ok', count ? 'Published ' + count + (count === 1 ? ' change.' : ' changes.') : 'Published.', this.site.live ? { href: this.site.live, text: 'View the live site' } : null);
      } catch (e) {
        this.pub.error = e.status === 422 ? firstError(e) : e.message;
      }
      this.pub.busy = false;
    },

    /* ---------- Apply a template ---------- */
    chooseTemplate(t) {
      if (!t || t.key === this.theme?.template_key) return;
      this.tpl = { key: t.key, name: t.name, mode: 'replace', busy: false, error: '' };
      this.openDialog('template');
    },
    async applyTemplate() {
      const { key, name, mode } = this.tpl;
      if (mode === 'look') {
        this.theme.template_key = key;
        this.themeInput('theme:template_key');
        this.commitNow();
        this.closeDialog('template');
        this.notify('ok', 'Template switched to ' + name + '. Save to see it, then publish when you are ready.');
        return;
      }
      this.tpl.busy = true;
      this.tpl.error = '';
      if (this.dirty && !(await this.save())) {
        this.tpl.busy = false;
        this.tpl.error = 'Your edits could not be saved, so the template was not applied. Fix the fields marked in red first.';
        return;
      }
      try {
        const r = await api('POST', this.urls.template, { template_key: key, mode });
        await this.afterTemplateChange(r && r.home ? Number(r.home) : null);
        this.closeDialog('template');
        const added = r && Array.isArray(r.created) ? r.created.length : 0;
        this.notify('ok', mode === 'replace'
          ? name + ' is on your drafts' + (added ? ', with ' + added + (added === 1 ? ' new page' : ' new pages') : '') + '. Publish when it looks right, or undo it from Theme.'
          : (added ? added + (added === 1 ? ' page' : ' pages') + ' from ' + name + ' added as drafts.' : 'Nothing to add: ' + name + ' has only a home page.'));
      } catch (e) {
        this.tpl.error = e.status === 422 ? firstError(e) : e.message;
      }
      this.tpl.busy = false;
    },
    async undoTemplate() {
      const u = this.templateUndo;
      if (!u) return;
      const yes = await this.ask({ title: 'Undo ' + (u.template || 'the template') + '?', text: 'Your pages and theme go back to how they were before it' + (this.dirty ? ', and edits you have not saved are lost' : '') + '. Pages it added are removed, unless you published them. Visitors see nothing change until you publish.', ok: 'Undo template' });
      if (yes !== 'ok') return;
      try {
        const r = await api('POST', this.urls.template_undo, {});
        this.dirtyPage = false;
        this.dirtyTheme = false;
        await this.afterTemplateChange(r && r.home ? Number(r.home) : null);
        this.notify('ok', 'Your site is back to how it was before ' + (u.template || 'the template') + '.' + (r && Array.isArray(r.kept) && r.kept.length ? ' Pages you had published were kept.' : ''));
      } catch (e) { this.notify('bad', 'Nothing was undone. ' + (e.status === 422 ? firstError(e) : e.message)); }
    },
    /** Reloads pages, theme and the open page after a template was applied or undone on the server. */
    async afterTemplateChange(homeId) {
      const data = await api('GET', this.urls.state);
      this.dirtyTheme = false;
      this.theme = null;
      this.applyState(data);
      savedTheme = JSON.stringify(this.theme);
      this.dirtyPage = false;
      const open = this.pages.some((p) => p.id === this.pageId) ? this.pageId : (homeId || (this.pages[0] && this.pages[0].id));
      if (open) await this.loadPage(open);
      this.resetHistory();
      this.previewStale = false;
      this.reloadFrame();
    },

    /* ---------- Revisions ---------- */
    async loadRevisions(doc) {
      this.revs.doc = doc;
      this.revs.loading = true;
      this.revs.error = '';
      this.revs.list = [];
      try {
        const data = await api('GET', this.urls.revisions + '?page=' + encodeURIComponent(doc));
        this.revs.list = Array.isArray(data) ? data : Array.isArray(data.data) ? data.data : [];
      } catch (e) { this.revs.error = e.message; }
      this.revs.loading = false;
    },
    async restoreRevision(rev) {
      const docName = this.revs.doc === 'theme' ? 'the header, footer, menus and colour' : 'your draft of ' + this.pageTitle(this.revs.doc);
      const yes = await this.ask({ title: 'Restore the version of ' + when(rev.published_at) + '?', text: 'It replaces ' + docName + (this.dirty ? ', including edits you have not saved' : '') + '. Visitors keep seeing the live version until you publish.', ok: 'Restore to draft' });
      if (yes !== 'ok') return;
      this.revs.busy = rev.id;
      try {
        const r = await api('POST', this.url('restore', rev.id), {});
        if (this.revs.doc === 'theme' || (r && r.target === 'theme')) {
          this.theme = this.normTheme(isObj(r.theme) ? r.theme : (await api('GET', this.urls.state)).theme);
          savedTheme = JSON.stringify(this.theme);
          this.dirtyTheme = false;
          if (r.saved_at) this.savedAt = r.saved_at;
          this.resetHistory();
          this.reloadFrame();
          await this.refreshState();
        } else {
          const id = Number(r && r.page_id ? r.page_id : this.revs.doc);
          if (id === this.pageId && Array.isArray(r.sections)) {
            this.usePage({ ...this.page, draft_saved_at: r.saved_at }, r.sections);
          } else {
            this.dirtyPage = false;
            await this.loadPage(id);
          }
          await this.refreshState();
          this.revs.doc = id;
          this.panel = 'revisions';
          this.panelOpen = true;
        }
        this.notify('ok', 'Restored to your draft. Publish to make it live.');
        this.loadRevisions(this.revs.doc);
      } catch (e) { this.notify('bad', 'The version was not restored. ' + e.message); }
      this.revs.busy = null;
    },

    /* ---------- Media picker ---------- */
    openMedia(row) {
      const current = row.obj[row.f.key];
      this.md.target = (id) => { this.setValue(row, id); };
      this.md.label = (this.current ? this.defName(this.current.type) + ' · ' : '') + row.f.label;
      this.md.mode = 'pick';
      this.md.sel = typeof current === 'number' ? current : null;
      this.md.error = '';
      this.md.usedOn = null;
      this.mdSyncAlt();
      this.openDialog('media', 'mediaUpload');
      if (!this.md.items.length) this.loadMedia(true);
    },
    openMediaFromFrame(sectionId, path) {
      const scope = GLOBALS.includes(sectionId) ? 'global' : 'page';
      if (!this.sel || this.sel.id !== sectionId) this.select(scope, sectionId, { fromFrame: true });
      const m = /^blocks\.(\d+)\.(.+)$/.exec(path);
      const row = (m ? this.rows(this.current, Number(m[1])) : this.rows(this.current)).find((r) => r.path === path);
      if (row && row.f.type === 'image') this.openMedia(row);
    },
    async loadMedia(reset = false) {
      if (this.md.loading) return;
      this.md.loading = true;
      this.md.error = '';
      const page = reset ? 1 : Number(this.md.next) || this.md.page + 1;
      try {
        const data = await api('GET', this.urls.media + '?page=' + page);
        const list = Array.isArray(data.data) ? data.data : [];
        this.md.items = reset ? list : this.md.items.concat(list.filter((m) => !this.md.items.some((x) => x.id === m.id)));
        this.md.next = data.next ?? null;
        this.md.page = page;
        this.cacheMedia(list);
        this.mdSyncAlt();
      } catch (e) { this.md.error = 'Your pictures could not be loaded. ' + e.message; }
      this.md.loading = false;
    },
    mdPick(m) { this.md.sel = m.id; this.md.usedOn = null; this.mdSyncAlt(); },
    mdSyncAlt() { const m = this.mdSelected; this.md.alt = m ? m.alt || '' : ''; this.md.altSaved = false; },
    mdUse() {
      if (!this.md.sel || !this.md.target) return;
      this.md.target(this.md.sel);
      this.closeDialog('media');
      this.say('Picture chosen. Save to see it in the preview.');
    },
    mdFiles(files) {
      Array.from(files || []).forEach((file) => this.mdUpload(file));
    },
    mdUpload(file) {
      const up = { key: newId('u'), name: file.name, size: file.size, progress: 0, error: '', preview: '' };
      if (!MEDIA_TYPES.includes(file.type)) up.error = file.name + ' is not a JPG, PNG or WebP picture.';
      else if (file.size > MEDIA_MAX) up.error = file.name + ' is ' + formatBytes(file.size) + '. Pictures can be up to 8 MB.';
      try { up.preview = up.error ? '' : URL.createObjectURL(file); } catch (e) { up.preview = ''; }
      this.md.uploads.unshift(up);
      if (up.error) return;
      const form = new FormData();
      form.append('file', file);
      const xhr = new XMLHttpRequest();
      xhr.open('POST', this.urls.media);
      xhr.setRequestHeader('X-CSRF-TOKEN', csrf());
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      const find = () => this.md.uploads.find((u) => u.key === up.key);
      xhr.upload.addEventListener('progress', (e) => { const u = find(); if (u && e.lengthComputable) u.progress = Math.round((e.loaded / e.total) * 100); });
      xhr.addEventListener('load', () => {
        const u = find();
        let data = null;
        try { data = JSON.parse(xhr.responseText); } catch (e) { data = null; }
        if (xhr.status >= 200 && xhr.status < 300 && data) {
          const item = data.data && data.data.id ? data.data : data;
          this.md.items.unshift(item);
          this.cacheMedia([item]);
          this.md.uploads = this.md.uploads.filter((x) => x.key !== up.key);
          if (up.preview) URL.revokeObjectURL(up.preview);
          this.md.sel = item.id;
          this.mdSyncAlt();
          this.say(file.name + ' uploaded and selected. Add alt text, then use it.');
        } else if (u) {
          u.error = xhr.status === 422 && data && data.errors ? file.name + ': ' + firstError({ data }) : xhr.status === 413 ? file.name + ' is too large to upload.' : file.name + ' was not uploaded. Try again.';
        }
      });
      xhr.addEventListener('error', () => { const u = find(); if (u) u.error = file.name + ' was not uploaded. Check your connection.'; });
      xhr.send(form);
    },
    mdDismiss(up) { this.md.uploads = this.md.uploads.filter((x) => x.key !== up.key); },
    async mdSaveAlt() {
      const m = this.mdSelected;
      if (!m) return;
      this.md.altBusy = true;
      try {
        const r = await api('PATCH', this.url('media_item', m.id), { alt: this.md.alt.trim() });
        m.alt = (r && typeof r.alt === 'string') ? r.alt : this.md.alt.trim();
        this.cacheMedia([m]);
        this.md.altSaved = true;
      } catch (e) { this.md.error = 'Alt text was not saved. ' + firstError(e); }
      this.md.altBusy = false;
    },
    async mdDelete() {
      const m = this.mdSelected;
      if (!m) return;
      const yes = await this.ask({ title: 'Delete this picture?', text: 'It is removed from your library and from the server. This cannot be undone.', ok: 'Delete picture', danger: true });
      if (yes !== 'ok') return;
      this.md.delBusy = true;
      this.md.usedOn = null;
      try {
        await api('DELETE', this.url('media_item', m.id));
        this.md.items = this.md.items.filter((x) => x.id !== m.id);
        this.md.sel = null;
        this.mdSyncAlt();
        this.say('Picture deleted.');
      } catch (e) {
        if (e.status === 409) this.md.usedOn = Array.isArray(e.data.used_on) ? e.data.used_on : [];
        else this.md.error = 'The picture was not deleted. ' + e.message;
      }
      this.md.delBusy = false;
    },
    mdFacts(m) {
      if (!m) return '';
      return [m.width && m.height ? m.width + ' × ' + m.height + ' px' : '', m.bytes ? formatBytes(m.bytes) : ''].filter(Boolean).join(' · ');
    },

    /* ---------- Dialogs ---------- */
    openDialog(name, focusRef = null) {
      const d = this.$refs['dlg_' + name];
      if (!d) return;
      if (!d.open) { focusStack.push(document.activeElement); d.showModal(); }
      this.$nextTick(() => { const f = focusRef ? this.$refs[focusRef] : null; if (f) f.focus(); });
    },
    closeDialog(name) {
      const d = this.$refs['dlg_' + name];
      if (d && d.open) d.close();
    },
    dialogClosed(name) {
      if (name === 'confirm' && confirmResolve) { const r = confirmResolve; confirmResolve = null; r(this.$refs.dlg_confirm.returnValue || 'cancel'); }
      const target = focusStack.pop();
      if (target && target.isConnected && typeof target.focus === 'function') this.$nextTick(() => target.focus());
    },
    ask({ title, text, ok = 'Confirm', cancel = 'Cancel', alt = '', danger = false }) {
      this.dlg = { title, text, ok, cancel, alt, danger };
      const d = this.$refs.dlg_confirm;
      if (!d || typeof d.showModal !== 'function') return Promise.resolve(window.confirm(title + '\n\n' + text) ? 'ok' : 'cancel');
      return new Promise((resolve) => {
        if (confirmResolve) confirmResolve('cancel');
        confirmResolve = resolve;
        focusStack.push(document.activeElement);
        d.returnValue = '';
        d.showModal();
        this.$nextTick(() => this.$refs.confirmCancel?.focus());
      });
    },
    async leave(e) {
      if (!this.dirty) return;
      e.preventDefault();
      const href = e.currentTarget.href;
      const answer = await this.ask({ title: 'Leave without saving?', text: 'You have changes on ' + (this.dirtyPage ? this.page.title : 'the header, footer or menus') + ' that are not saved.', ok: 'Save and leave', alt: 'Leave without saving', cancel: 'Stay' });
      if (answer === 'ok') { if (await this.save()) { this.dirtyPage = false; this.dirtyTheme = false; window.location.href = href; } }
      else if (answer === 'alt') { this.dirtyPage = false; this.dirtyTheme = false; window.location.href = href; }
    },

    /* ---------- Feedback ---------- */
    say(text) { this.announce = ''; this.$nextTick(() => { this.announce = text; }); },
    notify(kind, text, link = null) {
      this.toast = { kind, text, link, at: Date.now() };
      this.say(text);
      const at = this.toast.at;
      setTimeout(() => { if (this.toast && this.toast.at === at) this.toast = null; }, kind === 'bad' ? 10000 : 6000);
    },

    /* ---------- Keyboard ---------- */
    onKey(e) {
      const mod = e.ctrlKey || e.metaKey;
      const key = e.key.toLowerCase();
      if (mod && key === 's') { e.preventDefault(); this.save(); return; }
      const t = e.target;
      const typing = t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName));
      if (mod && !typing && key === 'z') { e.preventDefault(); if (e.shiftKey) this.redo(); else this.undo(); return; }
      if (mod && !typing && key === 'y') { e.preventDefault(); this.redo(); return; }
      if (e.key === 'Escape' && !document.querySelector('dialog[open]') && !document.querySelector('details.menu[open]')) {
        if (this.linkBar.open) { this.linkBar.open = null; return; }
        if (this.sheet) { this.closeSheet(); return; }
      }
    },

    /* ---------- Preview frame ---------- */
    previewSrc() {
      if (!this.pageId) return 'about:blank';
      const base = this.url('preview_page', this.pageId);
      return base + (base.includes('?') ? '&' : '?') + 'editing=1';
    },
    previewHref() {
      if (!this.pageId) return this.urls.preview;
      return this.url('preview_page', this.pageId);
    },
    loadFrame() {
      const f = this.$refs.frame;
      if (!f) return;
      keepScroll = 0;
      this.frameReady = false;
      this.frameLoading = true;
      this.previewStale = false;
      frameIds = this.sections.map((s) => s.id);
      this.rememberFrame();
      f.src = this.previewSrc();
    },
    reloadFrame() {
      const f = this.$refs.frame;
      if (!f) return;
      try { keepScroll = f.contentWindow ? f.contentWindow.scrollY : 0; } catch (e) { keepScroll = 0; }
      this.frameReady = false;
      this.frameLoading = true;
      this.previewStale = false;
      frameIds = this.sections.map((s) => s.id);
      this.rememberFrame();
      f.src = this.previewSrc() + '&t=' + Date.now();
    },
    frameLoaded() {
      this.frameLoading = false;
      const f = this.$refs.frame;
      try { if (keepScroll && f.contentWindow) f.contentWindow.scrollTo(0, keepScroll); } catch (e) { /* cross-origin page */ }
    },
    postFrame(msg) {
      const f = this.$refs.frame;
      if (!f || !f.contentWindow || !this.frameReady) return;
      try { f.contentWindow.postMessage(plain(msg), window.location.origin); } catch (e) { /* frame navigating */ }
    },
    frameFields() {
      const out = {};
      const add = (sec, key) => {
        const def = this.defs[sec.type];
        if (!def) return;
        const map = {};
        def.fields.forEach((f) => { map[f.key] = { type: f.type, max: f.max ?? null }; });
        sec.blocks.forEach((b, i) => (blockDefs(def)[b.type]?.fields || []).forEach((f) => { map['blocks.' + i + '.' + f.key] = { type: f.type, max: f.max ?? null }; }));
        out[key] = map;
      };
      this.sections.forEach((s) => add(s, s.id));
      GLOBALS.forEach((k) => { if (this.theme?.sections?.[k]) add(this.theme.sections[k], k); });
      return out;
    },
    syncFrame() {
      if (!this.frameReady) return;
      const ids = this.sections.map((s) => s.id);
      if (ids.length !== frameIds.length || ids.some((id) => !frameIds.includes(id))) this.previewStale = true;
      this.postFrame({ type: 'order', ids: ids.filter((id) => frameIds.includes(id)) });
      const push = (sec, key) => {
        this.postFrame({ type: 'hidden', sectionId: key, hidden: !!sec.hidden });
        const def = this.defs[sec.type];
        if (!def) return;
        def.fields.forEach((f) => { if (f.type === 'text' || f.type === 'textarea') this.postFrame({ type: 'set', sectionId: key, field: f.key, value: String(sec.settings[f.key] ?? '') }); });
        sec.blocks.forEach((b, i) => (blockDefs(def)[b.type]?.fields || []).forEach((f) => { if (f.type === 'text' || f.type === 'textarea') this.postFrame({ type: 'set', sectionId: key, field: 'blocks.' + i + '.' + f.key, value: String(b.settings[f.key] ?? '') }); }));
      };
      this.sections.forEach((s) => push(s, s.id));
      GLOBALS.forEach((k) => { if (this.theme?.sections?.[k]) push(this.theme.sections[k], k); });
      this.syncStyles();
    },
    onFrameMessage(e) {
      const f = this.$refs.frame;
      if (!f || e.source !== f.contentWindow || e.origin !== window.location.origin) return;
      const m = e.data;
      if (!isObj(m) || typeof m.type !== 'string') return;
      switch (m.type) {
        case 'ready':
          this.frameReady = true;
          this.frameLoading = false;
          this.postFrame({ type: 'init', fields: this.frameFields() });
          this.syncStyles();
          try { if (keepScroll) f.contentWindow.scrollTo(0, keepScroll); } catch (err) { /* ignore */ }
          if (this.sel) this.postFrame({ type: 'select', sectionId: this.sel.id, scroll: !keepScroll });
          break;
        case 'select': {
          const id = String(m.sectionId || '');
          const global = GLOBALS.includes(id);
          if (!global && !this.sections.some((s) => s.id === id)) break;
          if (!this.sel || this.sel.id !== id || this.panel !== 'section') this.select(global ? 'global' : 'page', id, { fromFrame: true });
          if (typeof m.field === 'string' && !/^blocks\./.test(m.field)) {
            const row = this.rows(this.current).find((r) => r.path === m.field);
            if (row && row.f.type === 'richtext') this.focusField(m.field);
          }
          break;
        }
        case 'edit': this.inlineEdit(String(m.sectionId || ''), String(m.field || ''), m.value); break;
        case 'commit': lastGroup = null; break;
        case 'image': this.openMediaFromFrame(String(m.sectionId || ''), String(m.field || '')); break;
        case 'key':
          if (m.action === 'save') this.save();
          else if (m.action === 'undo') this.undo();
          else if (m.action === 'redo') this.redo();
          break;
      }
    },
    inlineEdit(sectionId, path, value) {
      const global = GLOBALS.includes(sectionId);
      const sec = global ? this.theme?.sections?.[sectionId] : this.sections.find((s) => s.id === sectionId);
      if (!sec || typeof value !== 'string') return;
      const def = this.defs[sec.type];
      if (!def) return;
      let field;
      let obj;
      let errPath;
      const m = /^blocks\.(\d+)\.(.+)$/.exec(path);
      if (m) {
        const b = sec.blocks[Number(m[1])];
        field = b ? blockDefs(def)[b.type]?.fields.find((f) => f.key === m[2]) : null;
        obj = b ? b.settings : null;
        errPath = 'blocks.' + m[1] + '.settings.' + m[2];
      } else {
        field = def.fields.find((f) => f.key === path);
        obj = sec.settings;
        errPath = 'settings.' + path;
      }
      if (!field || !obj || (field.type !== 'text' && field.type !== 'textarea')) return;
      obj[field.key] = field.max ? value.slice(0, field.max) : value;
      this.clearErr(sectionId + ':' + errPath);
      this.touch('inline:' + sectionId + ':' + path);
    },

    /* Device widths: the desktop page keeps its desktop layout and is scaled to fit. */
    setDevice(d) { this.device = d; this.$nextTick(() => this.refit()); this.say('Preview width: ' + d + ', ' + DEVICES[d] + ' pixels.'); },
    refit() {
      const stage = this.$refs.stage;
      if (!stage) return;
      if (window.innerWidth < 990) { this.fit = { s: 1, fw: 0, fh: 0, dw: 0, dh: 0, scaled: false }; this.zoom = 100; return; }
      const cs = getComputedStyle(stage);
      const aw = stage.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight) - 2;
      const ah = stage.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom) - 2;
      let w = DEVICES[this.device];
      if (this.device === 'desktop' && aw >= w) w = Math.floor(aw);
      const s = Math.min(1, aw / w);
      this.fit = { s, fw: w, fh: Math.floor(ah / s), dw: Math.round(w * s) + 2, dh: Math.floor(ah) + 2, scaled: s < 0.999 || this.device !== 'desktop' };
      this.zoom = Math.round(s * 100);
    },
    deviceStyle() {
      if (!this.fit.fw) return '';
      return '--s:' + this.fit.s + ';--fw:' + this.fit.fw + 'px;--fh:' + this.fit.fh + 'px;--dw:' + this.fit.dw + 'px;--dh:' + this.fit.dh + 'px';
    },
  };
});

window.Alpine = Alpine;
Alpine.start();
