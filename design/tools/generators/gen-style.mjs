// Design pages for the Elementor-style controls (design/notes/STYLE.md):
//   editor--style.html, editor--style-gradient.html, editor--style-phone.html,
//   editor--site-style.html, editor--text-toolbar.html
// Reuses the shell helpers of design/tools/generators/gen-editor.mjs (sliced at run time so the
// top bar, left panel and preview stay identical) and the real style port resources/js/section-style.js.
// Run: node gen-style.mjs   (from anywhere)
import { readFileSync, writeFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const ROOT = 'C:/xampp/htdocs/SaaS-shopify';
const src = readFileSync(ROOT + '/design/tools/generators/gen-editor.mjs', 'utf8');
const shell = src.slice(0, src.indexOf('/* ---------- Pages ---------- */'))
  .replace(/^const OUT = .*$/m, `const OUT = ${JSON.stringify(ROOT + '/design/pages')};`)
  .replace(/^import \{ join, dirname \} from 'node:path';$/m, "import { join } from 'node:path';")
  .replace(/^import \{ fileURLToPath \} from 'node:url';$/m, '')
  .replace('const mock = (cap', 'let mock = (cap')
  .replace('\n</svg>`;', `
  <symbol id="i-type" viewBox="0 0 24 24"><path d="M5 7V5h14v2M12 5v14M9 19h6"/></symbol>
  <symbol id="i-underline" viewBox="0 0 24 24"><path d="M7 4.5V11a5 5 0 0 0 10 0V4.5M5.5 20h13"/></symbol>
  <symbol id="i-strike" viewBox="0 0 24 24"><path d="M16.5 7.5c-.5-1.8-2.2-3-4.5-3-2.7 0-4.5 1.5-4.5 3.4 0 1.3.7 2.3 2.3 3M4.5 12h15M8 16.3c.5 1.9 2.2 3.2 4.3 3.2 2.8 0 4.7-1.5 4.7-3.6 0-.8-.2-1.4-.7-2"/></symbol>
  <symbol id="i-quote" viewBox="0 0 24 24"><path d="M10 7H6.5A1.5 1.5 0 0 0 5 8.5V12h5zM10 12c0 3-1.5 5-4 6M19 7h-3.5A1.5 1.5 0 0 0 14 8.5V12h5zM19 12c0 3-1.5 5-4 6"/></symbol>
  <symbol id="i-align-left" viewBox="0 0 24 24"><path d="M4 6h16M4 10h10M4 14h16M4 18h10"/></symbol>
  <symbol id="i-align-center" viewBox="0 0 24 24"><path d="M4 6h16M7 10h10M4 14h16M7 18h10"/></symbol>
  <symbol id="i-align-right" viewBox="0 0 24 24"><path d="M4 6h16M10 10h10M4 14h16M10 18h10"/></symbol>
  <symbol id="i-letter" viewBox="0 0 24 24"><path d="M6.5 17L12 4l5.5 13M8.6 12.5h6.8"/></symbol>
  <symbol id="i-marker" viewBox="0 0 24 24"><path d="M15 4l5 5-8.5 8.5H6.5v-5z"/><path d="M12.5 6.5l5 5"/></symbol>
  <symbol id="i-size" viewBox="0 0 24 24"><path d="M3.5 7V5.5h10V7M8.5 5.5v13M13.5 12.5v-1h7v1M17 11.5v7"/></symbol>
  <symbol id="i-clear" viewBox="0 0 24 24"><path d="M5 6.5V5h11v1.5M10.5 5L8 17M14 14l6 6M20 14l-6 6"/></symbol>
</svg>\`;`);
const helperFile = join(tmpdir(), '.gen-style-shell.mjs');
const { styleAttributes, siteStyleAttributes, contrast } = await import(pathToFileURL(ROOT + '/resources/js/section-style.js').href);

const mine = String.raw`
/* ---------- Theme of the demo site (Modern Store, accent forest) ---------- */
const THEME = [['canvas', '#f7f9f7', 'Background'], ['surface', '#ffffff', 'Cards'], ['ink', '#182623', 'Text'], ['accent', '#075b50', 'Accent']];
const FONT_GROUPS = ${JSON.stringify([
  ['Sans-serif', ['Inter', 'Instrument Sans', 'IBM Plex Sans', 'Poppins', 'Montserrat', 'DM Sans', 'Work Sans', 'Nunito', 'Raleway', 'Space Grotesk', 'Rubik']],
  ['Serif', ['Fraunces', 'Playfair Display', 'Lora', 'Merriweather', 'Cormorant Garamond', 'Libre Baskerville', 'Source Serif 4', 'Instrument Serif']],
  ['Display', ['DM Serif Display', 'Oswald', 'Bebas Neue', 'Abril Fatface']],
  ['Handwriting', ['Great Vibes', 'Dancing Script']],
  ['Hindi (Devanagari)', ['Mukta (Hindi)', 'Hind (Hindi)', 'Tiro Devanagari Hindi', 'Noto Serif Devanagari']],
])};

const swatches = (selected = '', sel = THEME) => '<span class="ed-sws" role="group" aria-label="Theme colours">' + sel.map(([k, hex, name]) => '<button class="ed-sw" type="button" style="--c:' + hex + '" aria-pressed="' + (hex === selected) + '" title="' + name + ' ' + hex + '"><span class="sr-only">' + name + ' colour of the theme, ' + hex + '</span></button>').join('') + '</span>';

/* A colour: well (system picker), hex field, theme swatches. empty = the template's own (optional ones). */
const colorCtl = ({ id, label, value = '', optional = false, unset = 'Template', hint = '', warn = '', error = '', base = '#182623' }) => '<div class="ed-field"><div class="field">'
  + '<div class="ed-label-row"><label class="label" for="' + id + '">' + label + '</label>' + (optional ? (value ? '<button class="ed-reset" type="button">Reset<span class="sr-only"> ' + label.toLowerCase() + ' to ' + unset.toLowerCase() + '</span></button>' : '<span class="ed-tag">' + unset + '</span>') : '') + '</div>'
  + (error ? '<p class="error" id="' + id + '-err">' + error + '</p>' : '')
  + '<div class="ed-cin"><span class="ed-well' + (value ? '' : ' is-none') + '" style="--c:' + (value || 'transparent') + '"><input type="color" value="' + (value || base) + '" aria-label="' + label + ', colour picker"></span>'
  + '<input class="input ed-hex" id="' + id + '" value="' + value + '" placeholder="' + unset + '" maxlength="7" spellcheck="false" autocomplete="off"' + (error ? ' aria-invalid="true" aria-describedby="' + id + '-err"' : '') + '>'
  + swatches(value) + '</div>'
  + (warn ? '<p class="ed-warn">' + ic('alert') + '<span>' + warn + '</span></p>' : '')
  + (hint ? '<p class="hint">' + hint + '</p>' : '')
  + '</div></div>';

/* A slider that can stay at the template's value. value null = Default. */
const sliderCtl = ({ id, label, value = null, min, max, step = 1, at, fmt = (v) => v, ends = true, reset = true, hint = '' }) => '<div class="ed-field"><div class="field ed-sl' + (value === null ? ' is-default' : '') + '">'
  + '<div class="range-head"><label class="label" for="' + id + '">' + label + '</label><span class="ed-sl__val"><output for="' + id + '">' + (value === null ? 'Default' : fmt(value)) + '</output>' + (value !== null && reset ? '<button class="ed-reset" type="button">Reset<span class="sr-only"> ' + label.toLowerCase() + '</span></button>' : '') + '</span></div>'
  + '<input type="range" id="' + id + '" min="' + min + '" max="' + max + '" step="' + step + '" value="' + (value ?? at) + '" aria-valuetext="' + (value === null ? 'Default' : fmt(value)) + '">'
  + (ends ? '<p class="hint range-ends" aria-hidden="true"><span>' + fmt(min) + '</span><span>' + fmt(max) + '</span></p>' : '')
  + (hint ? '<p class="hint">' + hint + '</p>' : '')
  + '</div></div>';

let uid = 0;
const segCtl = ({ id, label, options, value, sr = false }, UID = ++uid) => '<div class="ed-field"><fieldset class="ed-fieldset"><legend class="label' + (sr ? ' sr-only' : '') + '">' + label + '</legend><div class="seg">'
  + options.map(([v, text, icon]) => '<label><input type="radio" name="' + id + '-' + UID + '" value="' + v + '"' + (v === value ? ' checked' : '') + '><span' + (icon ? ' title="' + text + '"' : '') + '>' + (icon ? ic(icon) + '<span class="sr-only">' + text + '</span>' : text) + '</span></label>').join('')
  + '</div></fieldset></div>';

const fontCtl = ({ id, label, value = '', sample = '', stack = '' }) => '<div class="ed-field"><div class="field"><label class="label" for="' + id + '">' + label + '</label>'
  + '<select class="select" id="' + id + '"><option value=""' + (value ? '' : ' selected') + '>Template font</option>'
  + FONT_GROUPS.map(([cat, names]) => '<optgroup label="' + cat + '">' + names.map((n) => '<option' + (n === value ? ' selected' : '') + '>' + n + '</option>').join('') + '</optgroup>').join('')
  + '</select>' + (value ? '<p class="ed-fontsample" style="font-family:' + stack.replace(/"/g, '&quot;') + '" aria-hidden="true">' + sample + '</p>' : '') + '</div></div>';

const selCtl = ({ id, label, options, value }) => '<div class="ed-field"><div class="field"><label class="label" for="' + id + '">' + label + '</label><select class="select" id="' + id + '">' + options.map(([v, t]) => '<option value="' + v + '"' + (v === value ? ' selected' : '') + '>' + t + '</option>').join('') + '</select></div></div>';

const switchCtl = ({ id, label, on, hint = '', icon = '' }) => '<div class="ed-field"><div class="switch-row"><div><label class="label" for="' + id + '">' + (icon ? ic(icon) : '') + label + '</label>' + (hint ? '<p class="hint">' + hint + '</p>' : '') + '</div><span class="switch"><input type="checkbox" id="' + id + '"' + (on ? ' checked' : '') + '><span></span></span></div></div>';

const group = ({ id, name, sum = '', set = false, bad = false, open = false, body = '' }) => '<section class="ed-sg" aria-labelledby="' + id + '-h">'
  + '<h3 class="ed-sg__h" id="' + id + '-h"><button class="ed-sg__toggle" type="button" aria-expanded="' + open + '" aria-controls="' + id + '"><span class="ed-sg__name">' + name + '</span><span class="ed-sg__sum' + (bad ? ' is-set is-bad' : set ? ' is-set' : '') + '">' + sum + '</span></button></h3>'
  + (open ? '<div class="ed-sg__body" id="' + id + '">' + body + '</div>' : '') + '</section>';

const tabs = (name, active, { dot = false, bad = false } = {}) => '<div class="ed-tabs" role="tablist" aria-label="' + name + ' settings">'
  + '<button class="ed-tab" type="button" role="tab" id="ed-tab-content" aria-selected="' + (active === 'content') + '" aria-controls="ed-tp" tabindex="' + (active === 'content' ? 0 : -1) + '">Content</button>'
  + '<button class="ed-tab" type="button" role="tab" id="ed-tab-style" aria-selected="' + (active === 'style') + '" aria-controls="ed-tp" tabindex="' + (active === 'style' ? 0 : -1) + '">Style' + (dot ? '<span class="ed-tab__dot' + (bad ? ' is-bad' : '') + '" aria-hidden="true"></span><span class="sr-only">' + (bad ? ', needs fixing' : ', changed') + '</span>' : '') + '</button></div>';

/* The settings panel of a section, with Content / Style tabs. */
const tabPanel = ({ title, sub, active, body, foot = '', more = true, dot = false, bad = false }) => panel({ title, sub, more, body: '', foot })
  .replace('<div class="ed-right__body">', tabs(title, active, { dot, bad }) + '\n        <div class="ed-right__body" role="tabpanel" id="ed-tp" aria-labelledby="ed-tab-' + active + '" tabindex="0">')
  .replace(/(<div class="ed-right__body"[^>]*>)\s*\n\s*<\/div>/, '$1\n          ' + body + '\n        </div>');

const resetFoot = (what = 'Reset style', text = 'Back to the template’s look. Undo brings your style back.') => '<div class="ed-style__foot"><button class="btn btn--secondary" type="button">' + ic('undo') + what + '</button><p class="hint">' + text + '</p></div>';

const pct = (v) => v + '%';
const px = (v) => v + ' px';
const deg = (v) => v + '°';
const em2 = (v) => (v / 100).toFixed(2).replace(/0$/, '') + ' em';
const lh = (v) => (v / 100).toFixed(2).replace(/0$/, '').replace(/\.0$/, '');

const bgSeg = (value, header = false) => segCtl({ id: 'st-bg-type', label: 'Background', sr: true, value, options: header ? [['none', 'None'], ['color', 'Colour']] : [['none', 'None'], ['color', 'Colour'], ['gradient', 'Gradient'], ['image', 'Picture']] });

const pictureBody = ({ none = false } = {}) => bgSeg('image')
  + (none ? '<div class="ed-field"><div class="field"><p class="label" id="st-bg-img-l">Picture</p><div class="ed-img" role="group" aria-labelledby="st-bg-img-l" aria-describedby="st-bg-img-h"><span class="ed-img__thumb">' + ic('image') + '</span><div class="ed-img__meta"><p class="ed-img__name">No picture</p><p class="ed-img__alt">Choose one from your library or upload a new one.</p><div class="ed-img__actions"><button class="btn btn--secondary" type="button" aria-haspopup="dialog">Choose picture</button></div></div></div><p class="hint" id="st-bg-img-h">Until you choose one, the section keeps its own background.</p></div></div>'
    : '<div class="ed-field"><div class="field"><p class="label" id="st-bg-img-l">Picture</p><div class="ed-img" role="group" aria-labelledby="st-bg-img-l"><span class="ed-img__thumb"><img src="../../public/images/demo/studio-window.svg" alt=""></span><div class="ed-img__meta"><p class="ed-img__name">studio-window.webp · 2400 × 1600 px</p><p class="ed-img__alt">Alt text: The studio window in the morning</p><div class="ed-img__actions"><button class="btn btn--secondary" type="button" aria-haspopup="dialog">Change<span class="sr-only"> background picture</span></button><button class="btn btn--ghost" type="button">Remove<span class="sr-only"> background picture</span></button></div></div></div></div></div>'
      + segCtl({ id: 'st-bg-size', label: 'Fit', value: 'cover', options: [['cover', 'Fill the section'], ['contain', 'Whole picture']] })
      + selCtl({ id: 'st-bg-pos', label: 'Keep in view', value: 'center', options: [['center', 'Centre'], ['top', 'Top'], ['bottom', 'Bottom'], ['left', 'Left side'], ['right', 'Right side']] })
      + switchCtl({ id: 'st-bg-fixed', label: 'Stays still while the page scrolls', on: false, hint: 'On computers only. Phones scroll the picture with the page.' })
      + colorCtl({ id: 'st-ov-color', label: 'Overlay colour', value: '#0e1a17' })
      + sliderCtl({ id: 'st-ov-op', label: 'Overlay strength', value: 45, min: 0, max: 90, step: 5, fmt: pct, reset: false, hint: 'A darker overlay keeps white text readable on a busy picture.' }));

const gradientBody = ({ kind = 'linear', from = '#075b50', to = '#0e2a26', angle = 135 } = {}) => bgSeg('gradient')
  + '<div class="ed-field"><div class="ed-grad" style="--g:' + (kind === 'radial' ? 'radial-gradient(circle at center, ' + from + ', ' + to + ')' : 'linear-gradient(' + angle + 'deg, ' + from + ', ' + to + ')') + '" role="img" aria-label="Preview: ' + (kind === 'radial' ? 'radial' : 'linear') + ' gradient from ' + from + ' to ' + to + (kind === 'radial' ? '' : ' at ' + angle + ' degrees') + '"></div></div>'
  + segCtl({ id: 'st-gr-kind', label: 'Shape', value: kind, options: [['linear', 'Linear'], ['radial', 'Radial']] })
  + colorCtl({ id: 'st-gr-from', label: 'Start colour', value: from })
  + colorCtl({ id: 'st-gr-to', label: 'End colour', value: to })
  + (kind === 'radial' ? '' : sliderCtl({ id: 'st-gr-angle', label: 'Angle', value: angle, min: 0, max: 360, step: 5, fmt: deg, reset: false, hint: '0° runs bottom to top, 90° left to right.' }));

const textBody = ({ color = '', heading = '', accent = '', align = '', warn = '' } = {}) => colorCtl({ id: 'st-tx-color', label: 'Text colour', value: color, optional: true, unset: 'Auto', hint: color ? '' : 'Auto turns text white on dark backgrounds and keeps the template’s colour on light ones.', warn })
  + colorCtl({ id: 'st-tx-heading', label: 'Heading colour', value: heading, optional: true })
  + colorCtl({ id: 'st-tx-accent', label: 'Buttons and links', value: accent, optional: true, warn: accent && contrast(accent, '#ffffff') < 4.5 ? 'White text is hard to read on this colour (' + contrast(accent, '#ffffff').toFixed(1) + ':1), so buttons use dark text.' : '' })
  + segCtl({ id: 'st-tx-align', label: 'Alignment', value: align, options: [['', 'Template'], ['left', 'Left', 'align-left'], ['center', 'Centre', 'align-center'], ['right', 'Right', 'align-right']] });

const typeBody = () => fontCtl({ id: 'st-ty-hf', label: 'Heading font', value: 'Fraunces', sample: 'Thrown by hand, glazed', stack: '"Fraunces", Georgia, serif' })
  + sliderCtl({ id: 'st-ty-hs', label: 'Heading size', value: 64, min: 16, max: 120, fmt: px, hint: 'Shrinks on smaller screens so long headings still fit.' })
  + selCtl({ id: 'st-ty-hw', label: 'Heading weight', value: '', options: [['', 'Template'], ['300', 'Light'], ['400', 'Regular'], ['500', 'Medium'], ['600', 'Semi-bold'], ['700', 'Bold'], ['800', 'Extra bold'], ['900', 'Black']] })
  + segCtl({ id: 'st-ty-hc', label: 'Heading letters', value: '', options: [['', 'Template'], ['none', 'As typed'], ['upper', 'Capitals']] })
  + sliderCtl({ id: 'st-ty-ht', label: 'Letter spacing', value: -2, min: -5, max: 20, fmt: em2 })
  + fontCtl({ id: 'st-ty-bf', label: 'Text font', value: '' })
  + sliderCtl({ id: 'st-ty-bs', label: 'Text size', value: null, at: 16, min: 12, max: 24, fmt: px })
  + sliderCtl({ id: 'st-ty-lh', label: 'Line height', value: null, at: 150, min: 110, max: 200, step: 5, fmt: lh });

const spacingBody = () => sliderCtl({ id: 'st-sp-top', label: 'Space above', value: 120, min: 0, max: 240, step: 4, fmt: px })
  + sliderCtl({ id: 'st-sp-bottom', label: 'Space below', value: null, at: 72, min: 0, max: 240, step: 4, fmt: px })
  + segCtl({ id: 'st-sp-width', label: 'Content width', value: '', options: [['', 'Template'], ['narrow', 'Narrow'], ['wide', 'Wide'], ['full', 'Full']] })
  + sliderCtl({ id: 'st-sp-radius', label: 'Corner radius', value: null, at: 8, min: 0, max: 32, fmt: px, hint: 'Pictures, cards and buttons in this section.' });

const visBody = ({ phone = true } = {}) => '<p class="hint">Hidden parts stay in the editor, faded, so you can still change them.</p>'
  + switchCtl({ id: 'st-vis-phone', label: 'Phones', on: phone, icon: 'phone', hint: 'Screens narrower than 750 px' })
  + switchCtl({ id: 'st-vis-tablet', label: 'Tablets', on: true, icon: 'tablet', hint: '750 to 989 px' })
  + switchCtl({ id: 'st-vis-desktop', label: 'Computers', on: true, icon: 'desktop', hint: '990 px and wider' });

/* The Hero's Style tab */
const heroStyle = ({ bg = 'image', open = ['bg'], error = false } = {}) => tabPanel({
  title: 'Hero', sub: 'Home · section 1 of 5', active: 'style', dot: true, bad: error,
  body: '<div class="ed-style">'
    + group({ id: 'sg-bg', name: 'Background', sum: error ? 'Needs fixing' : bg === 'image' ? 'Picture · overlay 45%' : bg === 'gradient' ? 'Gradient' : 'Colour', set: true, bad: error, open: open.includes('bg'),
      body: bg === 'image' ? pictureBody() : bg === 'gradient' ? gradientBody() : bgSeg('color') + colorCtl({ id: 'st-bg-color', label: 'Colour', value: error ? '#0e3b3' : '#0e3b35', error: error ? 'Background colour must be a colour like #1a2b3c.' : '' }) })
    + group({ id: 'sg-text', name: 'Text and colours', sum: bg === 'gradient' ? 'Heading, buttons' : 'Auto', set: bg === 'gradient', open: open.includes('text'), body: bg === 'gradient' ? textBody({ heading: '#f5d76e', accent: '#f5d76e' }) : textBody() })
    + group({ id: 'sg-type', name: 'Typography', sum: 'Fraunces · 64 px', set: true, open: open.includes('type'), body: typeBody() })
    + group({ id: 'sg-space', name: 'Spacing and size', sum: '120 px above', set: true, open: open.includes('space'), body: spacingBody() })
    + group({ id: 'sg-vis', name: 'Visibility', sum: 'Every screen', open: open.includes('vis'), body: visBody() })
    + resetFoot() + '</div>',
  foot: sectionFoot('Hero'),
});

/* Header (site-wide): background colour, text and type only */
const headerStyle = () => tabPanel({
  title: 'Header', sub: 'On every page', active: 'style', more: false, dot: true,
  body: '<div class="ed-style">'
    + group({ id: 'sg-hbg', name: 'Background', sum: 'Colour', set: true, open: true, body: bgSeg('color', true) + colorCtl({ id: 'st-h-bg', label: 'Colour', value: '#182623' }) + '<p class="hint">The header stays at the top while visitors scroll, so it takes a colour only.</p>' })
    + group({ id: 'sg-htext', name: 'Text and colours', sum: 'Auto' })
    + group({ id: 'sg-htype', name: 'Typography', sum: 'Template' })
    + resetFoot() + '</div>',
});

/* A section with no style yet: everything closed, Template everywhere */
const plainStyle = () => tabPanel({
  title: 'Product grid', sub: 'Home · section 2 of 5', active: 'style', dot: true,
  body: '<div class="ed-style">'
    + group({ id: 'sg-pbg', name: 'Background', sum: 'Template' })
    + group({ id: 'sg-ptext', name: 'Text and colours', sum: 'Template' })
    + group({ id: 'sg-ptype', name: 'Typography', sum: 'Template' })
    + group({ id: 'sg-pspace', name: 'Spacing and size', sum: 'Template' })
    + group({ id: 'sg-pvis', name: 'Visibility', sum: 'Hidden on phones', set: true, open: true, body: visBody({ phone: false }) })
    + resetFoot() + '</div>',
  foot: sectionFoot('Product grid'),
});

/* ---------- Rich text with the full toolbar ---------- */
const rb = (label, inner, { pressed = null, popup = false, expanded = false, title = label } = {}) => '<button type="button" tabindex="-1"' + (pressed !== null ? ' aria-pressed="' + pressed + '"' : '') + (popup ? ' aria-haspopup="dialog" aria-expanded="' + expanded + '"' : '') + ' title="' + title + '">' + inner + '<span class="sr-only">' + label + '</span></button>';
const toolbar = ({ pop = '', color = '#075b50', hilite = '#fcefd2' } = {}) => '<div class="ed-rte__tools"><div class="ed-rte__bar" role="toolbar" aria-label="Formatting for Text" aria-controls="t-body">'
  + '<span class="ed-rte__grp">' + rb('Bold', '<span aria-hidden="true">B</span>', { pressed: false, title: 'Bold (Ctrl+B)' }).replace('tabindex="-1"', 'tabindex="0"') + rb('Italic', '<i aria-hidden="true">I</i>', { pressed: false, title: 'Italic (Ctrl+I)' }) + rb('Underline', '<u aria-hidden="true">U</u>', { pressed: false, title: 'Underline (Ctrl+U)' }) + rb('Strikethrough', '<s aria-hidden="true">S</s>', { pressed: false }) + rb('Link', ic('link'), { title: 'Link (Ctrl+K)' }) + '</span>'
  + '<span class="ed-rte__grp">' + rb('Heading 2', '<span class="ed-rte__txt" aria-hidden="true">H2</span>', { pressed: false }) + rb('Heading 3', '<span class="ed-rte__txt" aria-hidden="true">H3</span>', { pressed: false }) + rb('Quote', ic('quote'), { pressed: false }) + '</span>'
  + '<span class="ed-rte__grp">' + rb('Bulleted list', ic('ul'), { pressed: false }) + rb('Numbered list', ic('ol'), { pressed: false }) + '</span>'
  + '<span class="ed-rte__grp">' + rb('Align left', ic('align-left'), { pressed: false }) + rb('Align centre', ic('align-center'), { pressed: true }) + rb('Align right', ic('align-right'), { pressed: false }) + '</span>'
  + '<span class="ed-rte__grp">' + rb('Text colour', '<span class="ed-rte__stack" aria-hidden="true">' + ic('letter') + '<span class="ed-rte__swatch" style="--c:' + color + '"></span></span>', { popup: true, expanded: pop === 'color' }) + rb('Highlight', '<span class="ed-rte__stack" aria-hidden="true">' + ic('marker') + '<span class="ed-rte__swatch" style="--c:' + hilite + '"></span></span>', { popup: true, expanded: pop === 'hilite' }) + rb('Text size', ic('size'), { popup: true, expanded: pop === 'size' }) + rb('Clear formatting', ic('clear')) + '</span>'
  + '</div>' + (pop === 'color' ? colorPop('Text colour', '#075b50', 'Default colour') : pop === 'hilite' ? colorPop('Highlight', '#fcefd2', 'No highlight', [['', '#fcefd2', 'Pale yellow'], ['', '#d9ece6', 'Pale green'], ['', '#e4f0fb', 'Pale blue'], ['', '#fde7e4', 'Pale red']]) : pop === 'size' ? sizePop() : '') + '</div>';

const colorPop = (title, sel, none, extra = []) => '<div class="ed-pop" role="dialog" aria-labelledby="pop-h"><p class="ed-pop__h" id="pop-h">' + title + '</p>'
  + '<div class="ed-pop__sws"><button class="ed-sw ed-sw--none" type="button" aria-pressed="false" title="' + none + '"><span class="sr-only">' + none + '</span></button>'
  + [...THEME, ...extra].map(([k, hex, name]) => '<button class="ed-sw" type="button" style="--c:' + hex + '" aria-pressed="' + (hex === sel) + '" title="' + name + ' ' + hex + '"><span class="sr-only">' + name + ', ' + hex + '</span></button>').join('') + '</div>'
  + '<div class="ed-pop__custom"><span class="ed-well" style="--c:' + sel + '"><input type="color" value="' + sel + '" aria-label="Custom colour, picker"></span><label class="sr-only" for="pop-hex">Custom colour</label><input class="input" id="pop-hex" value="' + sel + '" maxlength="7" spellcheck="false"><button class="btn btn--sm" type="button">Apply</button></div></div>';

const sizePop = () => '<div class="ed-pop ed-pop--sizes" role="dialog" aria-label="Text size"><ul class="ed-pop__sizes" role="list">'
  + [['Small', '0.875em', 14 * 0.875], ['Normal', '', 14], ['Large', '1.25em', 14 * 1.25], ['Huge', '1.75em', 14 * 1.75]].map(([n, em, size], i) => '<li><button type="button" aria-pressed="' + (i === 2) + '"><span style="font-size:' + size + 'px">' + n + '</span><small>' + (em ? em.replace('em', '×') : 'Template') + '</small></button></li>').join('')
  + '</ul></div>';

const RT_HTML = '<h3>Made in small batches</h3><p>Kora is a <strong>two-person studio in Pune</strong>. Every piece is thrown on the wheel, <u>trimmed by hand</u> and fired twice in our own kiln.</p><blockquote><p>No two glazes come out quite the same.</p></blockquote><p style="text-align:center"><span style="color:#075b50;font-size:1.25em">Next batch: <span style="background-color:#fcefd2">ready on 18 December</span></span></p><ul><li>Batches of forty to sixty pieces</li><li><s>Ships in two weeks</s> Ships in three days</li></ul>';

const rtField = (pop) => '<div class="ed-field"><div class="field"><p class="label" id="t-body-l">Text</p><div class="ed-rte">' + toolbar({ pop }) + '<div class="ed-rte__area" id="t-body" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="t-body-l">' + RT_HTML + '</div></div><p class="hint">Ctrl+B, Ctrl+I and Ctrl+U work while you type. Pasted text loses its formatting.</p></div></div>';

const textPanel = (pop = 'color') => tabPanel({
  title: 'Text', sub: 'Home · section 3 of 5', active: 'content',
  body: '<div class="ed-fields"><div class="ed-field">' + textField('t-heading', 'Heading', 'About Kora', 140) + '</div>' + rtField(pop) + '<div class="ed-field">' + selectField('t-width', 'Width', ['Reading width', 'Full width'], 'Reading width') + '</div></div>',
  foot: sectionFoot('Text'),
});

/* ---------- Site style (theme.style) ---------- */
const SITE = { canvas: '#f4efe6', surface: '#fffaf2', ink: '#2b2622', accent: '#c4673f' };
const siteWarns = (p) => {
  const out = [];
  const r1 = contrast(p.ink, p.canvas); const r2 = contrast(p.ink, p.surface); const r3 = contrast('#ffffff', p.accent);
  if (r1 < 4.5) out.push('Text on the background has a contrast of ' + r1.toFixed(1) + ':1. Aim for 4.5:1 so everyone can read it.');
  if (r2 < 4.5) out.push('Text on cards has a contrast of ' + r2.toFixed(1) + ':1. Aim for 4.5:1 so everyone can read it.');
  if (r3 < 4.5) out.push('White text on the accent has a contrast of ' + r3.toFixed(1) + ':1, so buttons use dark text. Pick a darker accent to keep white text.');
  return out;
};
const sitePanel = ({ own = true } = {}) => panel({
  title: 'Site style', sub: 'Colours, fonts and shapes · every page', more: false,
  body: '<div class="ed-site">'
    + '<div class="ed-sub"><h3>Colours</h3><div class="ed-site__fields">'
    + switchCtl({ id: 'ss-own', label: 'Use my own colours', on: own, hint: 'They replace the template’s colours and the accent colour on every page.' }) + '</div>'
    + (own ? '<div class="ed-site__fields" style="margin-top:18px">'
      + colorCtl({ id: 'ss-canvas', label: 'Background', value: SITE.canvas })
      + colorCtl({ id: 'ss-surface', label: 'Cards and panels', value: SITE.surface })
      + colorCtl({ id: 'ss-ink', label: 'Text', value: SITE.ink })
      + colorCtl({ id: 'ss-accent', label: 'Accent: buttons and links', value: SITE.accent })
      + '</div><div style="margin-top:14px">' + siteWarns(SITE).map((w) => '<p class="ed-warn">' + ic('alert') + '<span>' + w + '</span></p>').join('') + '</div>'
      : '<p class="hint" style="margin-top:4px">Using Modern Store’s colours with the Forest accent.</p>')
    + '</div>'
    + '<div class="ed-sub"><h3>Fonts</h3>' + fontCtl({ id: 'ss-hf', label: 'Headings', value: own ? 'Fraunces' : '', sample: 'Thrown by hand, glazed', stack: '"Fraunces", Georgia, serif' }) + '<div style="margin-top:18px">' + fontCtl({ id: 'ss-bf', label: 'Text', value: '' }) + '</div></div>'
    + '<div class="ed-sub"><h3>Size and shape</h3>'
    + sliderCtl({ id: 'ss-base', label: 'Text size', value: own ? 17 : null, at: 16, min: 14, max: 20, fmt: px, hint: 'Body text on every page. Headings keep their sizes.' })
    + '<div style="margin-top:18px"></div>' + sliderCtl({ id: 'ss-radius', label: 'Corner radius', value: own ? 12 : null, at: 8, min: 0, max: 24, fmt: px })
    + '<div style="margin-top:18px"></div>' + segCtl({ id: 'ss-btn', label: 'Buttons', value: own ? 'pill' : '', options: [['', 'Template'], ['pill', 'Rounded'], ['square', 'Square']] })
    + '</div>'
    + resetFoot('Reset site style', 'Back to the template’s colours, fonts and shapes. Undo brings yours back.') + '</div>',
});

const themeNote = () => themePanel().replace(/(<legend class="label">Accent colour<\/legend>)/, '$1<p class="ed-warn">' + ic('info') + '<span>Your own colours in Site style replace this accent. <button class="ed-reset" type="button" style="margin:0;color:inherit">Open Site style</button></span></p>');

/* Left panel with the new Site style row */
const leftWith = (opts, cur = '') => leftPanel(opts).replace(/(<li><button class="ed-link-row" type="button"[^>]*>\s*<svg[^>]*><use href="#i-drop"\/><\/svg>Theme<small>Modern Store<\/small><\/button><\/li>)/, '$1\n          <li><button class="ed-link-row" type="button"' + (cur === 'site-style' ? ' aria-current="true"' : '') + '>' + ic('type') + 'Site style<small>' + (cur === 'site-style' ? 'Own colours · Fraunces' : 'Template') + '</small></button></li>');

/* ---------- Preview frame: wrap like the editor renderer, style the hero ---------- */
const frameScript = ({ hero = null, about = false, body = null, select = 'hero' } = {}) => '<script>\n(function () {\n'
  + '  var frame = document.querySelector(".ed-device iframe"); if (!frame) return;\n'
  + '  var device = frame.parentElement, stage = device.parentElement, zoom = document.querySelector("[data-zoom]");\n'
  + '  function fit() { if (window.innerWidth < 990) { device.classList.remove("is-scaled"); device.removeAttribute("style"); return; } var cs = getComputedStyle(stage), w = 1280; var aw = stage.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight); var ah = stage.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom); var s = Math.min(1, (aw - 2) / w); device.classList.toggle("is-scaled", s < 1); device.style.setProperty("--s", s); device.style.setProperty("--fw", w + "px"); device.style.setProperty("--fh", ((ah - 2) / s) + "px"); device.style.setProperty("--dw", Math.round(w * s + 2) + "px"); device.style.setProperty("--dh", ah + "px"); if (zoom) zoom.textContent = Math.round(s * 100) + "%"; }\n'
  + '  fit(); window.addEventListener("resize", fit);\n'
  + '  frame.addEventListener("load", function () {\n'
  + '    var d = frame.contentDocument; if (!d) return; d.body.classList.add("is-editing");\n'
  + (body ? '    d.body.setAttribute("style", ' + JSON.stringify(body.style) + '); ' + JSON.stringify(body.classes) + '.forEach(function (c) { d.body.classList.add(c); });\n' : '')
  + '    var fonts = d.createElement("link"); fonts.rel = "stylesheet"; fonts.href = "https://fonts.googleapis.com/css2?family=Fraunces:wght@300;400;500;600;700;800&display=swap"; d.head.appendChild(fonts);\n'
  + '    function wrap(el, id, type, name, sx) { if (!el) return; var w = d.createElement("div"); w.className = "ed-section"; w.dataset.sectionId = id; w.dataset.sectionType = type; w.dataset.sectionName = name; var x = d.createElement("div"); x.className = (sx && sx.className) || (id === "header" ? "sf-sx sf-sx--contents" : "sf-sx"); if (sx && sx.style) x.setAttribute("style", sx.style); el.parentNode.insertBefore(w, el); w.appendChild(x); x.appendChild(el); }\n'
  + '    function field(sel, path) { var el = d.querySelector(sel); if (el) el.setAttribute("data-field", path); }\n'
  + '    field(".sf-hero h1", "heading"); field(".sf-hero p", "text"); field(".sf-hero__media img", "image"); field("#shop-title", "heading"); field("#about-title", "heading"); field("#contact-title", "heading");\n'
  + (about ? '    var story = d.querySelector("#about .sf-story__text"); if (story) { var rt = d.createElement("div"); rt.className = "sf-rt sf-story__text"; rt.innerHTML = ' + JSON.stringify(RT_HTML.replace('<h3>Made in small batches</h3>', '')) + '; story.replaceWith(rt); }\n' : '')
  + '    wrap(d.querySelector(".sf-announce"), "announcement", "announcement", "Announcement bar");\n'
  + '    wrap(d.querySelector(".sf-header"), "header", "header", "Header");\n'
  + '    wrap(d.querySelector(".sf-hero"), "hero", "hero", "Hero", ' + JSON.stringify(hero) + ');\n'
  + '    wrap(d.querySelector("#shop"), "shop", "product-grid", "Product grid"); wrap(d.querySelector("#about"), "about", "rich-text", "Text"); wrap(d.querySelector("#contact"), "contact", "contact", "Contact"); wrap(d.querySelector(".sf-footer"), "footer", "footer", "Footer");\n'
  + '    var s = d.createElement("script"); s.type = "module"; s.src = "../../resources/js/editor-frame.js";\n'
  + '    s.onload = function () { setTimeout(function () { frame.contentWindow.postMessage({ type: "select", sectionId: ' + JSON.stringify(select) + ', scroll: ' + (select === 'about') + ' }, location.origin); }, 80); };\n'
  + '    d.head.appendChild(s);\n  });\n})();\n</script>';

const PIN = '<style>\n/* Design files only: full-height renders (a window taller than any screen) keep the editor one screen tall so the states below show. */\n@media (min-height: 1300px) { .ed { height: 900px; } }\n@media (min-height: 1300px) and (max-width: 749px) { .ed { height: 844px; } }\n</style>';
const stylePage = (title, body, { states = '', frame = {} } = {}) => page(title, body, { states: PIN + states + frameScript(frame), script: false });
`;

const pages = String.raw`
const STACKS = { fraunces: '"Fraunces", Georgia, serif' };
const ctx = { image: (v) => (v === 41 ? '/public/images/demo/studio-window.svg' : null), stack: (k) => STACKS[k] || null };
const HERO_IMAGE = { background: { type: 'image', image: 41, size: 'cover', position: 'center', fixed: false, overlay: { color: '#0e1a17', opacity: 45 } }, text: {}, type: { heading_font: 'fraunces', heading_size: 64, heading_spacing: -2 }, spacing: { top: 120 } };
const HERO_GRAD = { background: { type: 'gradient', gradient: { from: '#075b50', to: '#0e2a26', angle: 135, kind: 'linear' } }, text: { heading: '#f5d76e', accent: '#f5d76e' }, type: { heading_font: 'fraunces', heading_size: 64, heading_spacing: -2 }, spacing: { top: 120 } };
const sx = (s) => { const a = __style(s, ctx); return { className: a.className, style: a.style }; };
const files = {};
const mock0 = mock;
mock = (cap, inner, cls = '') => mock0(cap, inner, cls).replace(/^<div>/, '<div class="ed" style="height:auto;display:block;background:none;contain:none">');
const capStyle = '<style>\n/* Design files only: a section pinned open in a state mock */\n.ed-mock .ed-right__body { padding-bottom: 20px; }\n</style>';

files['editor--style.html'] = stylePage('Style: Hero', editor({ right: heroStyle(), top: topBar({ state: 'dirty' }) }), {
  frame: { hero: sx(HERO_IMAGE) },
  states: '<div class="ed-states">'
    + divider('State: the other groups of the Hero’s style, open')
    + '<div class="ed-states__row">'
    + mock('Text and colours: text colour on Auto, nothing else changed', heroStyle({ open: ['text'] }))
    + mock('Typography: heading font with a sample, sliders left at Default', heroStyle({ open: ['type'] }))
    + mock('Spacing and size, visibility', heroStyle({ open: ['space', 'vis'] }))
    + '</div>'
    + divider('State: a section without style, the header, a refused save')
    + '<div class="ed-states__row">'
    + mock('Product grid: nothing styled, only hidden on phones', plainStyle())
    + mock('Header (site-wide): background colour, text and type only', headerStyle())
    + mock('Server said no: the error under the colour, a red dot on the tab and the group', heroStyle({ bg: 'color', error: true }))
    + '</div>'
    + divider('State: Content tab of the same section; picture not chosen yet')
    + '<div class="ed-states__row">'
    + mock('Content tab: the settings the section always had', heroPanel().replace('<div class="ed-right__body">', tabs('Hero', 'content', { dot: true }) + '<div class="ed-right__body">'))
    + mock('Background set to Picture before choosing one', tabPanel({ title: 'Hero', sub: 'Home · section 1 of 5', active: 'style', dot: true, body: '<div class="ed-style">' + group({ id: 'sg-bg2', name: 'Background', sum: 'Picture · not chosen', set: true, open: true, body: pictureBody({ none: true }) }) + group({ id: 'sg-t2', name: 'Text and colours', sum: 'Template' }) + '</div>', foot: sectionFoot('Hero') }))
    + '</div></div>' + capStyle,
});

files['editor--style-gradient.html'] = stylePage('Style: gradient background', editor({ right: heroStyle({ bg: 'gradient', open: ['bg', 'text'] }), top: topBar({ state: 'dirty' }) }), {
  frame: { hero: sx(HERO_GRAD) },
  states: '<div class="ed-states">'
    + divider('State: radial gradient, a plain colour')
    + '<div class="ed-states__row">'
    + mock('Radial: no angle, the strip shows the circle', tabPanel({ title: 'Hero', sub: 'Home · section 1 of 5', active: 'style', dot: true, body: '<div class="ed-style">' + group({ id: 'sg-r', name: 'Background', sum: 'Gradient', set: true, open: true, body: gradientBody({ kind: 'radial', from: '#1f5f8b', to: '#0b2233' }) }) + '</div>' }))
    + mock('Colour: one colour, the theme’s four as swatches', tabPanel({ title: 'Banner', sub: 'Home · section 4 of 6', active: 'style', dot: true, body: '<div class="ed-style">' + group({ id: 'sg-c', name: 'Background', sum: 'Colour', set: true, open: true, body: bgSeg('color') + colorCtl({ id: 'st-c', label: 'Colour', value: '#075b50' }) + '<p class="hint ed-style__note">Text turns white by itself on dark colours. Change it under Text and colours.</p>' }) + '</div>' }))
    + '</div></div>' + capStyle,
});

files['editor--style-phone.html'] = stylePage('Style on a phone', editor({ sheet: 'settings', right: heroStyle() }), {
  frame: { hero: sx(HERO_IMAGE) },
  states: '<div class="ed-states">' + divider('State: the Settings sheet at 390 px, Style tab, typography open')
    + '<div class="ed-states__row">' + mock('Settings sheet: tabs stay at the top while the groups scroll', heroStyle({ open: ['type'] }), 'ed-mock--phone') + '</div></div>'
    + '<style>.ed-mock--phone .ed-right__close { display: inline-grid !important; }</style>',
});

const siteBody = __site({ palette: SITE, heading_font: 'fraunces', base_size: 17, radius: 12, button: 'pill' }, ctx);
files['editor--site-style.html'] = stylePage('Site style', editor({ right: sitePanel(), left: leftWith({}, 'site-style'), top: topBar({ state: 'dirty' }) }), {
  frame: { body: { style: '--accent:#075b50;' + siteBody.style, classes: siteBody.classes }, select: null },
  states: '<div class="ed-states">'
    + divider('State: template colours, and the Theme panel while own colours are on')
    + '<div class="ed-states__row">'
    + mock('Site style untouched: the template’s colours and fonts', sitePanel({ own: false }))
    + mock('Theme: the accent choice says Site style replaces it', themeNote())
    + '</div></div>',
});

files['editor--text-toolbar.html'] = stylePage('Text formatting', editor({ right: textPanel('color'), left: leftPanel({ current: 'about' }), top: topBar({ state: 'dirty' }) }), {
  frame: { about: true, select: 'about' },
  states: '<div class="ed-states">'
    + divider('State: size menu, highlight')
    + '<div class="ed-states__row">'
    + mock('Text size: four steps, Normal is the template’s', textPanel('size'))
    + mock('Highlight: theme colours, soft tints and a custom colour', textPanel('hilite'))
    + '</div>'
    + divider('State: the toolbar on a phone (390 px): bigger buttons, groups wrap whole')
    + '<div class="ed-states__row">' + mock('Settings sheet on a phone', textPanel(''), 'ed-mock--phone ed-mock--touch') + '</div>'
    + '</div><style>.ed-mock--touch .ed-rte__bar button { min-width: 40px; height: 40px; } .ed-mock--phone .ed-right__close { display: inline-grid !important; }</style>',
});

for (const [name, html] of Object.entries(files)) { writeFileSync(join(OUT, name), html); console.log('wrote', name); }
`;

writeFileSync(helperFile, shell + mine + pages);
globalThis.__style = styleAttributes;
globalThis.__site = siteStyleAttributes;
globalThis.contrast = contrast;
try {
  await import(pathToFileURL(helperFile).href + '?t=' + Date.now());
} finally {
  const { unlinkSync } = await import('node:fs');
  unlinkSync(helperFile);
}
