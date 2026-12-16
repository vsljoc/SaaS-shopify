/*
 * Section and site style → wrapper classes and CSS variables, for the editor's live preview.
 * A port of App\Site\Sections\SectionStyle::attributes() and ::siteAttributes()
 * (design/notes/STYLE.md §2 and §4): same classes, same variables, same order. Keep the two in step.
 *
 *   styleAttributes(style, ctx)     → {className, style, classes, vars, fonts}
 *   siteStyleAttributes(site, ctx)  → {className, style, classes, vars, fonts}
 *
 * ctx: {
 *   image(value) → url string or null   (media id, "demo:name" or "asset:name", resolved like image fields)
 *   stack(key)   → CSS font stack or null (from the editor state's fonts)
 *   header       → true for the header global (wrapper "sf-sx sf-sx--contents")
 * }
 * `fonts` lists the font keys used; `style` is the inline style string ("--a:1;--b:2").
 */

const AA = 4.5;
const HEX = /^#[0-9a-f]{6}$/;

/* WCAG relative luminance and contrast of #rrggbb (App\Support\Contrast). */
export function luminance(hex) {
  const h = String(hex || '').replace('#', '');
  const ch = [0, 2, 4].map((o) => {
    const c = parseInt(h.slice(o, o + 2), 16) / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
}
export function contrast(a, b) {
  const la = luminance(a);
  const lb = luminance(b);
  return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}
export const isHex = (v) => typeof v === 'string' && HEX.test(v.toLowerCase());

/* PHP: rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.') ?: '0' */
export function num(n) {
  const s = Number(n).toFixed(3).replace(/0+$/, '').replace(/\.$/, '');
  return s === '' || s === '-0' ? '0' : s;
}
function rgba(hex, alpha) {
  const h = hex.replace('#', '');
  return 'rgba(' + parseInt(h.slice(0, 2), 16) + ',' + parseInt(h.slice(2, 4), 16) + ',' + parseInt(h.slice(4, 6), 16) + ',' + num(alpha) + ')';
}
const inline = (vars) => Object.entries(vars).map(([k, v]) => k + ':' + v).join(';');
const obj = (v) => (v !== null && typeof v === 'object' && !Array.isArray(v) ? v : {});

export function styleAttributes(style, ctx = {}) {
  const s = obj(style);
  const classes = [];
  const vars = {};
  const fonts = [];
  let ground = null;

  const bg = obj(s.background);
  if (bg.type === 'color' && isHex(bg.color)) {
    classes.push('sf-sx--bg');
    vars['--sx-bg'] = bg.color;
    vars['--canvas'] = bg.color;
    ground = bg.color;
  } else if (bg.type === 'gradient' && isHex(obj(bg.gradient).from) && isHex(obj(bg.gradient).to)) {
    const g = bg.gradient;
    const angle = Number.isFinite(Number(g.angle)) ? Math.round(Number(g.angle)) : 135;
    classes.push('sf-sx--bg');
    vars['--sx-bg'] = g.kind === 'radial'
      ? 'radial-gradient(circle at center, ' + g.from + ', ' + g.to + ')'
      : 'linear-gradient(' + angle + 'deg, ' + g.from + ', ' + g.to + ')';
    vars['--canvas'] = g.from;
    ground = g.from;
  } else if (bg.type === 'image') {
    const url = typeof ctx.image === 'function' ? ctx.image(bg.image) : null;
    if (typeof url === 'string' && url !== '') {
      classes.push('sf-sx--bg', 'sf-sx--img');
      if (bg.fixed === true) classes.push('sf-sx--fixed');
      const overlay = obj(bg.overlay);
      const opacity = Math.round(Number(overlay.opacity) || 0);
      const color = isHex(overlay.color) ? overlay.color : '#000000';
      vars['--sx-bg'] = 'url("' + url.replace(/["\\\n\r]/g, '') + '")';
      vars['--sx-bg-size'] = bg.size === 'contain' ? 'contain' : 'cover';
      vars['--sx-bg-pos'] = typeof bg.position === 'string' && bg.position ? bg.position : 'center';
      vars['--sx-overlay'] = opacity > 0 ? rgba(color, opacity / 100) : 'rgba(0,0,0,0)';
      if (opacity >= 40) {
        vars['--canvas'] = color;
        ground = color;
      } else {
        ground = '#000000'; // a picture with a light overlay counts as a dark ground
      }
    }
  }

  const text = obj(s.text);
  if (isHex(text.color)) {
    classes.push('sf-sx--ink');
    vars['--ink'] = text.color;
  } else if (ground !== null && luminance(ground) < 0.4) {
    classes.push('sf-sx--ink');
    vars['--ink'] = '#ffffff';
  }
  if (isHex(text.heading)) {
    classes.push('sf-sx--hc');
    vars['--sx-heading'] = text.heading;
  }
  if (isHex(text.accent)) {
    vars['--accent'] = text.accent;
    vars['--accent-ink'] = contrast(text.accent, '#ffffff') >= AA ? '#ffffff' : '#111111';
  }
  if (['left', 'center', 'right'].includes(text.align)) classes.push('sf-sx--align-' + text.align);

  const type = obj(s.type);
  const stack = (key) => (typeof ctx.stack === 'function' && typeof key === 'string' && key ? ctx.stack(key) : null);
  const headingStack = stack(type.heading_font);
  if (headingStack) { vars['--font-display'] = headingStack; fonts.push(type.heading_font); }
  const bodyStack = stack(type.body_font);
  if (bodyStack) { vars['--font-text'] = bodyStack; fonts.push(type.body_font); }
  const has = (v) => v !== null && v !== undefined && v !== '' && Number.isFinite(Number(v));
  if (has(type.heading_size)) { classes.push('sf-sx--hs'); vars['--sx-h'] = Math.round(type.heading_size) + 'px'; }
  if (has(type.heading_weight)) vars['--display-weight'] = String(Math.round(Number(type.heading_weight) / 100) * 100);
  if (type.heading_case === 'upper' || type.heading_case === 'none') vars['--display-case'] = type.heading_case === 'upper' ? 'uppercase' : 'none';
  if (has(type.heading_spacing)) vars['--display-track'] = num(Number(type.heading_spacing) / 100) + 'em';
  if (has(type.body_size)) { classes.push('sf-sx--bs'); vars['--sx-b'] = Math.round(type.body_size) + 'px'; }
  if (has(type.line_height)) { classes.push('sf-sx--lh'); vars['--sx-lh'] = num(Number(type.line_height) / 100); }

  if (!ctx.header) {
    const spacing = obj(s.spacing);
    if (has(spacing.top)) { classes.push('sf-sx--pt'); vars['--sx-pt'] = Math.round(spacing.top) + 'px'; }
    if (has(spacing.bottom)) { classes.push('sf-sx--pb'); vars['--sx-pb'] = Math.round(spacing.bottom) + 'px'; }
    if (['narrow', 'wide', 'full'].includes(spacing.width)) classes.push('sf-sx--w-' + spacing.width);
    if (has(spacing.radius)) vars['--radius'] = Math.round(spacing.radius) + 'px';

    const visibility = obj(s.visibility);
    ['phone', 'tablet', 'desktop'].forEach((device) => { if (visibility[device] === false) classes.push('sf-sx--hide-' + device); });
  }

  const all = ['sf-sx', ...(ctx.header ? ['sf-sx--contents'] : []), ...classes];
  return { className: all.join(' '), style: inline(vars), classes, vars, fonts };
}

/* Site style "Animation on scroll" values (SectionStyle::MOTIONS). */
export const MOTIONS = ['fade-up', 'fade', 'zoom'];
/* Site style "Badge on products on sale" values (SectionStyle::CARD_BADGES). */
export const CARD_BADGES = ['sale', 'off', 'hot'];
/* Site style "Product cards" shapes (SectionStyle::CARD_SHAPES). */
export const CARD_SHAPES = ['rounded', 'arch'];
/* Site style "Section headings" values (SectionStyle::HEADING_LINES). */
export const HEADING_LINES = ['before', 'split', 'sides'];

/* Body classes and variables for the site style (theme.style). */
export function siteStyleAttributes(site, ctx = {}) {
  const s = obj(site);
  const classes = [];
  const vars = {};
  const fonts = [];
  const p = obj(s.palette);
  if (['canvas', 'ink', 'accent', 'surface'].every((role) => isHex(p[role]))) {
    ['canvas', 'ink', 'accent', 'surface'].forEach((role) => { vars['--' + role] = p[role]; });
    vars['--accent-ink'] = contrast(p.accent, '#ffffff') >= AA ? '#ffffff' : '#111111';
  }
  [['heading_font', '--font-display'], ['body_font', '--font-text']].forEach(([key, name]) => {
    const st = typeof ctx.stack === 'function' && typeof s[key] === 'string' && s[key] ? ctx.stack(s[key]) : null;
    if (st) { vars[name] = st; fonts.push(s[key]); }
  });
  const has = (v) => v !== null && v !== undefined && v !== '' && Number.isFinite(Number(v));
  if (has(s.base_size)) { classes.push('sf-base-size'); vars['--sx-base'] = Math.round(s.base_size) + 'px'; }
  if (has(s.radius)) vars['--radius'] = Math.round(s.radius) + 'px';
  if (s.button === 'pill' || s.button === 'square') classes.push('sf-btn-' + s.button);
  if (MOTIONS.includes(s.motion)) classes.push('sf-motion--' + s.motion);
  if (s.quick_add === true) classes.push('sf-quick-add');
  if (CARD_SHAPES.includes(s.card_shape)) classes.push('sf-cards--' + s.card_shape);
  if (HEADING_LINES.includes(s.heading_line)) classes.push('sf-heads--' + s.heading_line);
  return { className: classes.join(' '), style: inline(vars), classes, vars, fonts };
}
