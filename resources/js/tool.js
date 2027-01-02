/*
 * The tool ("Calm", layouts/admin.blade.php): notes, alerts, "Find anything", strict forms, and jobs that slide in
 * from the side. Loaded after platform.js, which asks before something is lost (window.askConfirm).
 *
 * Nobody should meet an error later that could have been said earlier. So every form that saves:
 *   1. checks each answer while the person is at it, from the same limits the HTML names (required, min, max, …);
 *   2. asks the server "would you accept this?" before it sends (App\Http\Middleware\CheckBeforeSaving);
 *   3. does not send twice, and does not lose what was typed without a question.
 *
 * Fields may say more than HTML can:
 *   data-miss="…"        words when it is empty              data-wrong="…"       words when it has the wrong form
 *   data-taken='["a"]'   names that are in use               data-same="name"     has to equal that field
 *   data-after="name"    later or more than that field       data-warn-over="9" data-warn="…"   allowed, but watch out
 *   data-max-kb="500"    largest file                        data-unchecked       leave this field or form alone
 *   data-need-if="type=choice" needed only then ("a=1|b=0": when one of them holds, "a=1&b!=": when both do; "b!=": when b has an answer)
 *   data-link-if="type=link" a web address, but only then    data-from="name"     not less than that field
 *   data-list-min="2"    so many parts, separated by commas  data-row-full        needed once its row ([data-rep-row]) is begun
 *   data-no-twice        not the same as another row         data-warn-if='["2027-01-01"]'  watch out for these answers
 *   data-warn-off="…"    watch out when this tick is taken away        data-not='["<style"]'  words that do not belong here
 *   data-confirm-off="…" (form) asks first when a tick was taken away, and names what goes off
 *   data-taken-say="…"   other words for "taken"             data-among="pages[]" one of the boxes ticked under that name
 *   data-limits='[["kind","closure",500,500,"…"]]'  from … to …, by another answer
 *   data-differs="name"  other than that field               data-need-any="…"    at least one of the fields that say this
 *   data-decides="a b"   when this changes, what the server said about a and b is forgotten (it is asked again)
 *   data-pieces          a number of what its label names: summed up as "3 × Mug"
 *   data-listed="…"      one of its datalist (empty: say its name, but let the server judge); fills [cost] of its row
 *   on a group of ticks:  data-need-one="…"  at least one     data-need-count='[["kind","round_robin",2,50,"…"]]'  so many, by another answer
 *   on a day's hours (data-ranges):  data-empty="…"  not without hours     data-night  may go past midnight
 *
 * A part with data-when="type=choice" shows only for that answer; with data-when-only its answers are not sent otherwise.
 *
 * Jobs (the page stays usable without scripts: a job is then a normal part of the page):
 *   <a href="#new-room">Add a room</a> <section id="new-room" data-job="Add a room" data-job-note="…"><form>…</form></section>
 *   <a href="/products/create" data-job-link>Add a product</a>   …and there: <div data-job-page="Add a product"><form>…
 *   Inside the form: <div data-step="Price">…</div> opens one step after the other, then "Check and confirm";
 *   data-then="First this|Then that" says what happens, data-final that it can't be taken back, and data-job-edit
 *   opens all steps at once because the answers are there already. <x-needs> in a job keeps it locked until fixed,
 *   and data-job-open (after the server refused an answer) opens it when the page loads.
 */
const root = document.documentElement;
const $ = (sel, ctx = document) => ctx.querySelector(sel);
const $$ = (sel, ctx = document) => Array.from(ctx.querySelectorAll(sel));
const many = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;
const inJob = root.classList.contains('in-job');

const PATHS = {
  check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
  alert: '<path d="M12 4l9 16H3z"/><path d="M12 10v4.5M12 17.2v.1"/>',
  info: '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5M12 8v.1"/>',
  lock: '<rect x="5" y="10.5" width="14" height="9.5" rx="2"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/>',
  close: '<path d="M6 6l12 12M18 6L6 18"/>',
  search: '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>',
  next: '<path d="M9 6l6 6-6 6"/>',
};
const icon = (name) => `<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">${PATHS[name]}</svg>`;
/** An element from trusted markup; words of people are set with textContent. */
function make(html) {
  const t = document.createElement('template');
  t.innerHTML = html.trim();
  return t.content.firstElementChild;
}
const keep = {
  put(key, value) { try { sessionStorage.setItem('tool.' + key, JSON.stringify(value)); } catch { /* private mode */ } },
  take(key) { try { const v = sessionStorage.getItem('tool.' + key); sessionStorage.removeItem('tool.' + key); return JSON.parse(v); } catch { return null; } },
  look(key) { try { return JSON.parse(sessionStorage.getItem('tool.' + key)); } catch { return null; } },
};
const ask = (o) => (window.askConfirm ? window.askConfirm(o.text, o.danger, o.title, o.yes, o.no) : Promise.resolve(window.confirm(o.text)));

/* ---------- Notes at the foot of the screen ---------- */
let notes = null;
export function note(text, tone = 'ok') {
  if (!notes) { notes = make('<div class="notes" role="status" popover="manual"></div>'); document.body.append(notes); }
  const el = make(`<div class="note note--${tone}">${icon(tone === 'ok' ? 'check' : tone === 'bad' ? 'alert' : 'info')}<p></p><button class="icon-btn" type="button" aria-label="Dismiss">${icon('close')}</button></div>`);
  $('p', el).textContent = text;
  $('button', el).addEventListener('click', () => el.remove());
  notes.replaceChildren(el);
  // On top of an open job or pop-up too.
  try { notes.hidePopover(); notes.showPopover(); } catch { /* older browsers show it below */ }
  const gone = () => { if (el.matches(':hover, :focus-within')) window.setTimeout(gone, 1500); else el.remove(); };
  window.setTimeout(gone, 6000);
}

/* ---------- Panels: alerts and search ---------- */
document.addEventListener('click', (e) => {
  const opener = e.target.closest('[data-panel]');
  if (opener) {
    const panel = document.getElementById(opener.dataset.panel);
    if (!panel || typeof panel.showModal !== 'function' || e.ctrlKey || e.metaKey) return;
    e.preventDefault();
    if (!panel.open) panel.showModal();
    ($('input', panel) || $('h2', panel))?.focus();
    if (panel.id === 'panel-find') find.show();
    return;
  }
  const panel = e.target.closest('.panel-pop');
  if (panel && (e.target === panel || e.target.closest('[data-panel-close]'))) panel.close();
});

const find = (() => {
  const panel = document.getElementById('panel-find');
  if (!panel) return { show() {} };
  const input = $('input', panel);
  const list = $('[data-find-list]', panel);
  const known = JSON.parse($('[data-find-index]', panel).textContent);
  const cache = new Map();
  let timer = 0;
  const row = (title, about, url) => {
    const li = make('<li><a><span><b></b><small></small></span></a></li>');
    const a = $('a', li);
    a.href = url;
    $('b', li).textContent = title;
    $('small', li).textContent = about;
    return li;
  };
  const inTool = (words) => {
    if (words === '') return known.filter((k) => k.w === '').slice(0, 8);
    const parts = words.split(/\s+/);
    return known.map((k) => {
      const title = k.t.toLowerCase();
      const tokens = `${title} ${k.a} ${k.w}`.toLowerCase().split(/[^\p{L}\p{N}]+/u);
      return [k, parts.every((p) => tokens.some((t) => t.startsWith(p))) ? (title.startsWith(words) ? 2 : 1) : 0];
    }).filter(([, score]) => score).sort((a, b) => b[1] - a[1]).slice(0, 8).map(([k]) => k);
  };
  const draw = (words, records, missed) => {
    const rows = [...inTool(words).map((k) => row(k.t, k.a, k.u)), ...(records || []).map((f) => row(f.title, `${f.kind} · ${f.about}`, f.url))];
    list.replaceChildren(...rows);
    const say = missed ? 'Your own records did not answer in time.' : !records ? 'Looking in your records…' : rows.length ? '' : 'Nothing found. Try a name, an order number or a job like “invite”.';
    if (say) {
      const li = make('<li class="find-list__none"></li>');
      li.textContent = say;
      if (missed) {
        const again = make('<button class="btn btn--ghost btn--sm" type="button">Look again</button>');
        again.addEventListener('click', () => { input.focus(); show(); });
        li.append(' ', again);
      }
      list.append(li);
    }
    $('a', list)?.classList.add('is-on');
  };
  const show = () => {
    const words = input.value.trim().toLowerCase();
    window.clearTimeout(timer);
    draw(words, words.length < 2 ? [] : cache.get(words));
    if (words.length < 2 || cache.has(words)) return;
    timer = window.setTimeout(async () => {
      let found = null;
      try {
        const url = new URL(panel.dataset.find, location.href);
        url.searchParams.set('q', words);
        if (panel.dataset.findSite) url.searchParams.set('site', panel.dataset.findSite);
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(8000) });
        if (response.ok) { found = (await response.json()).found; cache.set(words, found); }
      } catch { /* the tool's own screens are still found */ }
      if (input.value.trim().toLowerCase() === words) draw(words, found || [], !found);
    }, 250);
  };
  input.addEventListener('input', show);
  panel.addEventListener('submit', (e) => { e.preventDefault(); $('a.is-on', list)?.click(); });
  panel.addEventListener('click', (e) => { if (e.target.closest('.find-list a')) panel.close(); });
  panel.addEventListener('keydown', (e) => {
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
    e.preventDefault();
    const links = $$('a', list);
    const at = links.findIndex((a) => a.classList.contains('is-on'));
    const next = links[Math.max(0, Math.min(links.length - 1, at + (e.key === 'ArrowDown' ? 1 : -1)))];
    links[at]?.classList.remove('is-on');
    next?.classList.add('is-on');
    next?.scrollIntoView({ block: 'nearest' });
  });
  document.addEventListener('keydown', (e) => {
    const typing = e.target.closest?.('input, select, textarea, [contenteditable]');
    if (((e.key === 'k' && (e.ctrlKey || e.metaKey)) || (e.key === '/' && !typing)) && !$('dialog[open]') && !inJob) { e.preventDefault(); $('[data-panel="panel-find"]')?.click(); }
  });
  return { show };
})();

/* ---------- Strict fields ---------- */
const saves = (form) => form.method === 'post' && !form.hasAttribute('data-unchecked');
/** The answers a person can give in this part of the page. What is hidden because of another answer does not count. */
function answers(box) {
  return $$('input, select, textarea', box).filter((el) => el.name && !el.disabled && !['hidden', 'submit', 'button', 'image', 'reset'].includes(el.type)
    && !el.closest('[data-unchecked], [hidden]') && (el.offsetParent !== null || el.closest('.step:not(.is-now), details:not([open]), [data-job]:not(.is-in-job)') || shutPage(el)));
}
/** In a small page that is not open now, and not hidden there by another answer. */
function shutPage(el) {
  const page = el.closest('.has-pages [data-page]:not(.is-now)');
  for (let d = el; page && d !== page; d = d.parentElement) if (getComputedStyle(d).display === 'none') return false;
  return page !== null;
}
const near = (el, name) => {
  const row = el.closest('[data-range], [data-row]');
  return (row && $$('input, select', row).find((i) => i.name.endsWith(`[${name}]`))) || el.form.elements[name] || null;
};
const amount = (el) => { const v = el.value.trim().replace(/^(?:₹|rs\.?|inr)\s*/i, ''); return el.type === 'number' || /^-?[\d,.]+$/.test(v) ? Number(v.replace(/,/g, '')) : el.value; };
const day = (v) => (/^\d{4}-\d\d-\d\d$/.test(v) ? new Date(v + 'T00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : v);

/** Does the answer named in data-need-if ask for this one? */
const given = (n) => {
  const list = !n ? [] : n instanceof RadioNodeList ? Array.from(n) : [n];
  const ticks = list.filter((e) => e.type === 'checkbox' || e.type === 'radio');
  return ticks.length ? ticks.find((e) => e.checked)?.value || '' : list.at(-1)?.value || '';
};
const fits = (when, read) => when.split('|').some((all) => all.split('&').every((part) => {
  const [name, values] = part.split('=');
  const not = name.endsWith('!');
  return values.split(',').includes(read(not ? name.slice(0, -1) : name)) !== not;
}));
const webLink = (text) => { try { const u = new URL(text); return u.protocol === 'https:' || (u.protocol === 'http:' && /^(localhost$|127\.)/.test(location.hostname)); } catch { return false; } };
const counts = (el) => !el.dataset.needIf || fits(el.dataset.needIf, (name) => given(near(el, name)));
const valueOf = (form, name) => given(form.elements[name]);
const parts = (form) => $$('[data-when]', form).forEach((el) => {
  el.hidden = !fits(el.dataset.when, (name) => valueOf(form, name));
  if (el.hasAttribute('data-when-only')) $$('input, select, textarea', el).forEach((i) => { i.disabled = el.hidden; });
});

/** The choice of a field with a list that has been typed in, such as the product with this SKU. */
const offered = (el) => Array.from(el.list?.options || []).find((o) => o.value.toLowerCase() === el.value.trim().toLowerCase());
/** Says what the chosen one is called, and fills in what is known about it. */
function tell(el, fill = true) {
  const option = offered(el);
  let name = $('.told', el.parentElement);
  if (!name && !option) return;
  if (!name) { name = make('<span class="msg told"></span>'); el.after(name); }
  name.hidden = !option;
  name.textContent = option ? option.label : '';
  const cost = fill && option?.dataset.cost && $('input[name$="[cost]"]', el.closest('[data-rep-row]') || el.parentElement);
  if (cost && cost.value === '') { cost.value = option.dataset.cost; cost.dispatchEvent(new Event('input', { bubbles: true })); }
}
document.addEventListener('input', (e) => { if (e.target.dataset?.listed !== undefined) tell(e.target); });
$$('[data-listed]').forEach((el) => tell(el, false));

/** What is wrong with an answer, in plain words; '' when nothing is. */
function problem(el) {
  const d = el.dataset;
  const v = el.validity;
  if (el.type === 'radio') {
    const group = $$('input[type="radio"]', el.form).filter((r) => r.name === el.name && !r.disabled);
    return group.some((r) => r.required) && !group.some((r) => r.checked) ? (group.find((r) => r.dataset.miss)?.dataset.miss || 'Choose one to go on') : '';
  }
  if (el.type === 'checkbox') {
    const box = el.closest('[data-need-one], [data-need-count]');
    if (box) {
      const n = $$('input[type="checkbox"]', box).filter((c) => c.checked).length;
      if (n === 0) return box.dataset.needOne || 'Choose at least one';
      const rule = JSON.parse(box.dataset.needCount || '[]').find(([name, value]) => valueOf(el.form, name) === value);
      return rule && (n < rule[2] || n > rule[3]) ? rule[4] : '';
    }
    return !el.checked && (el.required || (d.needIf && counts(el))) ? d.miss || 'Tick this to go on' : '';
  }
  if (el.type === 'file') {
    if (!el.files.length) return el.required || (d.needIf && counts(el)) ? d.miss || 'Choose a file' : '';
    const kinds = el.accept.split(',').map((k) => k.trim().toLowerCase()).filter(Boolean);
    for (const f of el.files) {
      if (kinds.length && !kinds.some((k) => (k.startsWith('.') ? f.name.toLowerCase().endsWith(k) : k.endsWith('/*') ? f.type.startsWith(k.slice(0, -1)) : f.type === k))) return d.wrong || `“${f.name}” is not a file that can be used here`;
      if (d.maxKb && f.size > Number(d.maxKb) * 1024) return `“${f.name}” is too big: ${Number(d.maxKb) >= 1024 ? Math.floor(Number(d.maxKb) / 1024) + ' MB' : d.maxKb + ' KB'} at most`;
    }
    return '';
  }
  const text = el.type === 'password' ? el.value : el.value.trim();
  if (v.badInput) return el.type === 'number' ? 'Write a number' : 'This is not a full date or time';
  if (text === '') {
    const hours = rangeProblem(el);
    const row = d.rowFull !== undefined && el.closest('[data-rep-row]');
    const needed = el.required || (d.needIf && counts(el)) || (row && $$('input, select', row).some((i) => i.value.trim() !== ''));
    if (d.needAny && $$('[data-need-any]', el.form)[0] === el && $$('[data-need-any]', el.form).every((i) => i.value.trim() === '')) return d.needAny;
    return hours || (needed ? d.miss || (el.tagName === 'SELECT' ? 'Choose one to go on' : 'This is still empty') : '');
  }
  if (v.typeMismatch) return d.wrong || (el.type === 'email' ? 'Write a full email address, like name@shop.in' : 'Write the full address, starting with https://');
  if (el.minLength > 0 && text.length < el.minLength) return `At least ${el.minLength} characters: ${el.minLength - text.length} more`;
  if (el.maxLength > 0 && text.length > el.maxLength) return `At most ${el.maxLength} characters: ${text.length - el.maxLength} too many`;
  if (d.not && JSON.parse(d.not).some((w) => text.toLowerCase().includes(w))) return d.wrong;
  if (v.patternMismatch) return d.wrong || el.title || 'This does not have the right form yet';
  if (v.rangeUnderflow) return d.low || (el.type === 'number' ? `${el.min} or more` : `${day(el.min)} or later`);
  if (v.rangeOverflow) return d.high || (el.type === 'number' ? `${el.max} at most` : `${day(el.max)} or earlier`);
  if (v.stepMismatch) return el.type === 'number' ? (Number(el.step || 1) === 1 ? 'Whole numbers only' : `In steps of ${el.step}`) : d.wrong || 'Choose a full step of the clock';
  if (d.listMin && counts(el) && text.split(',').filter((p) => p.trim()).length < Number(d.listMin)) return d.wrong || `At least ${d.listMin}, separated by commas`;
  if (d.noTwice !== undefined && $$('[data-no-twice]', el.form).some((o) => o !== el && (o.compareDocumentPosition(el) & 4) && o.value.trim().toLowerCase() === text.toLowerCase())) return `“${text}” is there twice`;
  if (d.listed && !offered(el)) return d.listed;
  if (d.differs) { const other = near(el, d.differs); if (other && other.value.trim().toLowerCase() === text.toLowerCase()) return d.wrong; }
  if (d.taken && JSON.parse(d.taken).some((t) => String(t).toLowerCase() === text.toLowerCase())) return d.takenSay || `You already have “${text}”. Write another one`;
  if (d.among && !$$('input:checked', el.form).some((c) => c.name === d.among && c.value === el.value)) return d.wrong;
  const limit = JSON.parse(d.limits || '[]').find(([name, value]) => valueOf(el.form, name) === value);
  if (limit && (amount(el) < limit[2] || amount(el) > limit[3])) return limit[4];
  if (d.linkIf && fits(d.linkIf, (name) => given(near(el, name))) && !webLink(text)) return d.wrong || 'Write the full address, starting with https://';
  if (d.from) { const other = near(el, d.from); if (other && other.value !== '' && amount(el) < amount(other)) return d.low || `Not less than ${other.value}`; }
  if (d.same) { const other = near(el, d.same); if (other && other.value !== el.value) return d.wrong || 'The two are not the same'; }
  if (d.after) { const other = near(el, d.after); if (other && other.value !== '' && !(amount(el) > amount(other))) return d.wrong || (el.type === 'time' || el.type === 'date' ? `This has to be after ${day(other.value)}` : `More than ${other.value}`); }
  return rangeProblem(el) || (v.customError ? el.validationMessage : '');
}
/** Hours of a day: both ends, the end after the start, and no two that overlap. */
function rangeProblem(el) {
  const row = el.closest('[data-range]');
  if (!row) return '';
  const day = row.closest('[data-ranges]').dataset;
  const pair = (r) => $$('input', r).map((i) => i.value.trim());
  const [from, to] = pair(row);
  const last = $$('input', row).at(-1) === el;
  if (from === '' && to === '') return day.empty && !last && $$('[data-range]', row.parentElement)[0] === row && $$('[data-range] input', row.parentElement).every((i) => i.value === '') ? day.empty : '';
  if (el.value === '') return last ? 'Until when?' : 'From when?';
  if (!last || from === '') return '';
  if (to === from) return 'The end has to differ from the start';
  if (to < from) return day.night === undefined ? `This has to be after ${from}` : '';
  const clash = $$('[data-range]', row.parentElement).find((r) => { const [f, t] = pair(r); return r !== row && f && t && (r.compareDocumentPosition(row) & 4) && f < to && from < t; });
  return clash ? `This overlaps ${pair(clash).join('–')}` : '';
}
function watch(el) {
  const d = el.dataset;
  if (el.type === 'checkbox') return d.warnOff && el.defaultChecked && !el.checked ? d.warnOff : '';
  if (el.value === '' || !d.warn) return '';
  const n = amount(el);
  return (d.warnIf && JSON.parse(d.warnIf).includes(el.value.toLowerCase())) || (d.warnOver !== undefined && n > Number(d.warnOver)) || (d.warnUnder !== undefined && n < Number(d.warnUnder)) ? d.warn : '';
}

const said = new WeakMap();      // where the words of a field stand
const looked = new WeakSet();    // fields the person has been at
const refused = new WeakMap();   // what the server said, until the answer changes
const about = new WeakMap();     // and which answer it was about: a list has no field of its own, its first row says it
let count = 0;
const lead = (el) => (el.type === 'radio' ? $$('input[type="radio"]', el.form).find((r) => r.name === el.name) : el);
const group = (el) => (['radio', 'checkbox'].includes(el.type) && !el.closest('.switch') ? el.closest('[data-need-one], [data-need-count], fieldset, [role="radiogroup"], .choices') || el.closest('label') : null);

function say(el, text, tone = 'bad') {
  el = lead(el);
  let msg = said.get(el);
  const box = group(el);
  const fields = el.type === 'radio' ? $$('input[type="radio"]', el.form).filter((r) => r.name === el.name) : [el];
  if (!text && !msg) return;
  if (!msg) {
    msg = make('<span class="msg" aria-live="polite"></span>');
    msg.id = 'say-' + ++count;
    if (box?.matches('fieldset, [data-need-one], [data-need-count], [role="radiogroup"], .choices')) box.append(msg);
    else (box || el.closest('.input-affix, .upload, .switch') || el).after(msg);
    said.set(el, msg);
    fields.forEach((f) => f.setAttribute('aria-describedby', `${f.getAttribute('aria-describedby') || ''} ${msg.id}`.trim()));
  }
  msg.hidden = !text;
  msg.className = `msg is-${tone}`;
  msg.innerHTML = text ? icon('alert') : '';
  if (text) { const words = document.createElement('span'); words.textContent = text; msg.append(words); }
  const wrong = Boolean(text) && tone === 'bad';
  fields.forEach((f) => (wrong ? f.setAttribute('aria-invalid', 'true') : f.removeAttribute('aria-invalid')));
  box?.classList.toggle('has-miss', wrong);
}
/** Looks at one answer and says what there is to say. True when it is fine. */
function look(el) {
  const wrong = refused.get(lead(el)) || problem(el);
  say(el, wrong || watch(el), wrong ? 'bad' : 'warn');
  return !wrong;
}
const wrongIn = (box) => {
  const seen = new Set();
  return answers(box).filter((el) => { if (el.type === 'radio') { if (seen.has(el.name)) return false; seen.add(el.name); } return refused.get(lead(el)) || problem(el); });
};
/** Shows everything that is wrong and leads the person to the first of it. */
function point(bad) {
  bad.forEach((el) => { looked.add(el); look(el); });
  const first = bad[0];
  pages.lead(first);
  pages.mark(bad);
  for (let d = first.closest('details:not([open])'); d; d = d.parentElement?.closest('details:not([open])')) d.open = true;
  const part = first.closest('.field, fieldset, label') || first;
  part.classList.remove('nudge');
  void part.offsetWidth;
  part.classList.add('nudge');
  first.focus({ preventScroll: true });
  part.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
}

/** Forgets what the server said where it may no longer hold. It is asked again before anything is saved. */
function forget(form, over) {
  answers(form).forEach((o) => {
    const key = about.get(lead(o));
    if (key === undefined || !refused.has(lead(o)) || !over(key, dotted(o.name))) return;
    refused.delete(lead(o));
    if (looked.has(o)) look(o); else say(o, '');
  });
}

const strict = (el) => el?.form && el.name && saves(el.form) && !el.closest('[data-unchecked]');
const waits = new WeakMap();
function typed(e) {
  const el = e.target;
  // A row was added or taken away.
  if (el.matches?.('form') && saves(el)) { forget(el, (key, own) => key !== own); jobOf(el)?.count(); return; }
  if (el.form && e.type === 'change') parts(el.form);
  if (!strict(el)) return;
  refused.delete(lead(el));
  const decides = (el.dataset.decides || '').split(' ').filter(Boolean);
  forget(el.form, (key, own) => (key !== own && (dotted(el.name) + '.').startsWith(key + '.')) || decides.some((d) => (key + '.').startsWith(d + '.')));
  // What the last page said about this answer no longer holds.
  $$('.error', el.closest('.field') || el.parentElement).forEach((p) => { p.hidden = true; });
  if (!said.has(lead(el))) el.removeAttribute('aria-invalid');
  window.clearTimeout(waits.get(el));
  const now = () => {
    looked.add(el);
    look(el);
    // Answers that depend on this one.
    $$('[data-after], [data-from], [data-link-if], [data-same], [data-need-if], [data-row-full], [data-among], [data-limits], [data-need-count] input, [data-range] input', el.closest('[data-ranges]') || el.form).forEach((o) => { if (o !== el && looked.has(o)) look(o); });
    jobOf(el)?.count();
  };
  if (e.type === 'change' || looked.has(el)) now(); else waits.set(el, window.setTimeout(now, 700));
  jobOf(el)?.count();
}
document.addEventListener('input', typed);
document.addEventListener('change', typed);
document.addEventListener('focusout', (e) => {
  const el = e.target;
  if (!strict(el) || ['radio', 'checkbox', 'file'].includes(el.type)) return;
  // Spaces around an answer are never meant.
  if (['text', 'email', 'url', 'tel'].includes(el.type) && el.value !== el.value.trim()) el.value = el.value.trim();
  if (el.value !== '' || looked.has(el)) { window.clearTimeout(waits.get(el)); looked.add(el); look(el); }
});
// A mouse wheel over a number would change it without anybody noticing.
document.addEventListener('wheel', (e) => { if (e.target.type === 'number' && e.target === document.activeElement) e.target.blur(); }, { passive: true });

/* ---------- Asking the server before saving ---------- */
const dotted = (name) => name.replace(/\]/g, '').replace(/\[/g, '.').replace(/\.$/, '');
const asked = new WeakMap();
const state = (form) => JSON.stringify(Array.from(new FormData(form)).filter(([k]) => k !== '_token').map(([k, v]) => [k, v instanceof File ? v.name + v.size : v]));

/** Would the server accept these answers? Nothing is saved by asking. Says what is wrong under each field. */
async function accepted(form, box = form, again = true) {
  const now = state(form);
  if (box === form && asked.get(form) === now) return true;
  const fields = answers(box);
  if (fields.length === 0) return true;
  const data = new FormData(form);
  Array.from(data).forEach(([k, v]) => { if (v instanceof File) data.delete(k); });
  // Limits are written for "each row", so rows are named with a star; that also keeps the list short.
  const names = new Set();
  const hidden = box === form ? $$('input[type="hidden"][name]', form).filter((i) => !['_token', '_method', '_form'].includes(i.name)) : [];
  [...fields, ...hidden].filter((el) => el.type !== 'file').forEach((el) => {
    const parts = dotted(el.name).split('.').map((p) => (/^\d+$/.test(p) ? '*' : p));
    parts.forEach((_, i) => names.add(parts.slice(0, i + 1).join('.')));
  });
  let response;
  try {
    response = await fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', signal: AbortSignal.timeout(15000), redirect: 'manual',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', Precognition: 'true', 'Precognition-Validate-Only': [...names].join(',') } });
  } catch {
    if (!navigator.onLine) { note('You are offline. What you typed stays here; save it when you are back.', 'bad'); return false; }
    return true; // too slow to ask: the save itself checks everything again
  }
  if (response.status === 419 || response.status === 401) {
    if (again && await freshToken()) return accepted(form, box, false);
    note('You were signed out. Sign in again in a new tab, then press the button here once more. What you typed stays.', 'bad');
    return false;
  }
  if ([403, 404, 409, 410, 423].includes(response.status)) {
    note(response.status === 403 ? 'You are not allowed to change this.' : 'This changed in the meantime. Reload the page to see how it is now.', 'bad');
    return false;
  }
  if (response.status !== 422) { if (box === form) asked.set(form, now); return true; }
  const errors = Object.entries((await response.json().catch(() => ({}))).errors || {});
  const all = Array.from(form.elements).filter((el) => el.name && !el.disabled);
  const lost = [];
  const bad = [];
  errors.forEach(([key, words]) => {
    const el = all.find((f) => dotted(f.name) === key && f.type !== 'hidden') || all.find((f) => f.type !== 'hidden' && (dotted(f.name) + '.').startsWith(key + '.'));
    if (!el) { if (box === form) lost.push(words[0]); return; }
    if (box !== form && !box.contains(el)) return;
    refused.set(lead(el), words[0]);
    about.set(lead(el), key);
    bad.push(el);
  });
  $('.form-say', form)?.remove();
  if (lost.length) { const p = make(`<p class="form-say" role="alert">${icon('alert')}<span></span></p>`); $('span', p).textContent = lost.join(' '); form.prepend(p); p.scrollIntoView({ block: 'center' }); }
  if (bad.length) { const job = jobOf(form); if (job) job.refuse(bad); else point(bad); }
  return bad.length + lost.length === 0;
}
/** After signing in again in another tab, the forms of this page need the new key. */
async function freshToken() {
  try {
    const response = await fetch(location.href, { credentials: 'same-origin', signal: AbortSignal.timeout(10000) });
    if (!response.ok || response.redirected) return false;
    const token = $('meta[name="csrf-token"]', new DOMParser().parseFromString(await response.text(), 'text/html'))?.content;
    if (!token) return false;
    $$('input[name="_token"]').forEach((i) => { i.value = token; });
    const meta = $('meta[name="csrf-token"]');
    if (meta) meta.content = token;
    return true;
  } catch { return false; }
}

/* ---------- What was typed is not lost by accident ---------- */
const start = new WeakMap();
let leaving = false;
const changed = (form) => start.has(form) && start.get(form) !== state(form);
const unsaved = (but) => $$('form').filter((f) => f !== but && saves(f) && changed(f));
const title = (form) => jobOf(form)?.title || $('h1, h2, h3, legend', form)?.textContent.trim() || $('h1')?.textContent.trim() || document.title;
function let_go() {
  leaving = true;
  $$('form[data-dirty-guard]').forEach((f) => { f.dataset.dirty = ''; });
  window.setTimeout(() => { leaving = false; }, 4000);
}
const leave = (form) => ask({ title: 'Leave without saving?', text: `“${title(form)}” is not saved yet. What you entered would be lost.`, yes: 'Leave', no: 'Keep going', danger: true });
const measure = () => $$('form').filter((f) => saves(f) && answers(f).length).forEach((f) => {
  // After a refused save the page holds words that were never saved.
  const kept = $('script[data-old-input]') && f.elements._form && $('[data-form-errors], .error', f.closest('[data-job], section') || f);
  if (!start.has(f)) start.set(f, kept ? '' : state(f));
});
document.addEventListener('click', async (e) => {
  const a = e.target.closest('a[href]');
  if (!a || e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey || a.target || a.hasAttribute('download') || !/^https?:$/.test(a.protocol)) return;
  if (a.href.split('#')[0] === location.href.split('#')[0] && a.hash) return;
  const form = unsaved()[0];
  if (!form) return;
  e.preventDefault();
  if (await leave(form)) { let_go(); location.assign(a.href); }
});
window.addEventListener('beforeunload', (e) => { if (!leaving && unsaved().length) { e.preventDefault(); e.returnValue = ''; } });
window.addEventListener('pageshow', () => { leaving = false; });

/* ---------- Saving ---------- */
document.addEventListener('submit', async (e) => {
  const form = e.target;
  if (!(form instanceof HTMLFormElement) || form.method !== 'post' || !document.body.classList.contains('tool')) return;
  const by = e.submitter;
  const stop = () => { e.preventDefault(); e.stopImmediatePropagation(); };
  const job = jobOf(form);
  if (job?.busy) return stop();
  if (saves(form)) {
    if (job && !job.last()) { stop(); job.next(); return; }     // Enter in a step goes to the next step
    const bad = wrongIn(form);
    if (bad.length) { stop(); if (job) job.refuse(bad); else { point(bad); note(`Not saved yet: ${many(bad.length, 'answer')} ${bad.length === 1 ? 'needs' : 'need'} a look`, 'bad'); } return; }
    if (!navigator.onLine) { stop(); note('You are offline. What you typed stays here; save it when you are back.', 'bad'); return; }
    if (answers(form).length && asked.get(form) !== state(form)) {
      stop();
      by?.classList.add('is-pending');
      job?.wait(true);
      const fine = await accepted(form);
      by?.classList.remove('is-pending');
      job?.wait(false);
      if (fine) { asked.set(form, state(form)); form.requestSubmit(by || undefined); }
      return;
    }
    const other = unsaved(form)[0];
    if (other && !form.dataset.alone) {
      stop();
      if (await leave(other)) { form.dataset.alone = '1'; form.requestSubmit(by || undefined); }
      return;
    }
  }
  if (form.dataset.confirmOff && !form.dataset.confirmed) {
    const off = $$('input[type="checkbox"]', form).filter((c) => c.defaultChecked && !c.checked).map((c) => $(`label[for="${c.id}"]`, form)?.textContent.trim()).filter(Boolean);
    if (off.length) form.dataset.confirm = `${off.join(', ')}. ${form.dataset.confirmOff}`; else delete form.dataset.confirm;
  }
  // Nothing is removed without a question, also where a page forgot to ask.
  if (form.elements._method?.value === 'DELETE' && !form.dataset.confirm && !form.dataset.confirmed) Object.assign(form.dataset, { confirm: 'It is removed at once and can’t be brought back.', confirmTitle: 'Remove this?', confirmOkLabel: 'Remove', confirmDanger: '' });
  if (form.dataset.confirm && !form.dataset.confirmed) return;   // platform.js asks, then sends again
  if (e.defaultPrevented) return;
  start.set(form, state(form));     // on its way: also when it only fetches a file and the page stays
  let_go();
  job?.wait(true, true);
  keep.put('rows', { path: location.pathname, at: Date.now(), keys: rows().map(key), touched: job?.row ? key(job.row) : key(form.closest(ROW)) });
}, true);

/* ---------- The row that is new or changed is ringed after a save ---------- */
const ROW = 'main tr, main li, main article, main [data-row]';
const rows = () => $$(ROW);
const key = (row) => (row ? row.id || $('a[href]:not([href^="#"])', row)?.pathname || $('form[action]', row)?.action || '' : '');
function ring() {
  const was = keep.take('rows');
  if (!was || Date.now() - was.at > 30000 || was.path !== location.pathname || !$('[data-toast]') && !was.note) return;
  const all = rows();
  let hit = all.filter((r) => key(r) && !was.keys.includes(key(r)));
  if (hit.length === 0 || hit.length > 3) hit = all.filter((r) => was.touched && key(r) === was.touched).slice(0, 1);
  hit.forEach((r) => {
    r.classList.add('is-new');
    // Rows without room at their sides get the ring around them, not through their text.
    if (parseFloat(getComputedStyle(r.matches('tr') ? r.cells[0] : r).paddingLeft) < 8) r.classList.add('is-flush');
  });
  hit[0]?.scrollIntoView({ block: 'center' });
}

/* ---------- Small pages inside a screen (components/pages.blade.php) ---------- */
const pages = (() => {
  const nav = inJob ? null : $('[data-pages]');
  // A page that has nothing on this screen has no tab; a single page needs none at all.
  const links = nav ? $$('a', nav).filter((a) => $(`[data-page="${a.hash.slice(1)}"]`) || a.remove()) : [];
  if (nav && links.length < 2) nav.hidden = true;
  const names = links.map((a) => a.hash.slice(1));
  const show = (name) => {
    if (!names.includes(name)) return false;
    $$('[data-page]').forEach((p) => p.classList.toggle('is-now', p.dataset.page === name));
    links.forEach((a) => (a.hash.slice(1) === name ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current')));
    const here = $('[aria-current]', nav);
    if (nav.scrollWidth > nav.clientWidth) nav.scrollLeft += here.getBoundingClientRect().left - nav.getBoundingClientRect().left - 24;
    return true;
  };
  const now = () => $('[aria-current]', nav)?.hash.slice(1);
  const lead = (el) => { const page = el?.closest('[data-page]'); return nav && page ? show(page.dataset.page) : false; };
  /** The page an address leads to: its own name, or the one around that part. */
  const at = (hash) => { const name = decodeURIComponent(hash.slice(1)); return names.includes(name) ? show(name) : Boolean(name) && lead(document.getElementById(name)); };
  const mark = (bad) => links.forEach((a) => a.classList.toggle('is-bad', bad.some((el) => el.closest('[data-page]')?.dataset.page === a.hash.slice(1))));
  if (nav) {
    root.classList.add('has-pages');
    const wrong = $('[data-page] [aria-invalid="true"], [data-page] .error:not([hidden])');
    const was = keep.take('page');
    show(names[0]);
    if (!(wrong && lead(wrong)) && !at(location.hash) && was?.path === location.pathname) show(was.name);
    document.addEventListener('click', (e) => {
      const a = e.target.closest('a[href]');
      if (!a || e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey || !a.hash || a.href.split('#')[0] !== location.href.split('#')[0] || jobAt(a.hash) || !at(a.hash)) return;
      if (!names.includes(a.hash.slice(1))) return;       // a part further down its page: the browser goes there
      e.preventDefault();
      if (location.hash !== a.hash) history.pushState(null, '', a.hash);
      if (nav.getBoundingClientRect().top < 0) nav.scrollIntoView({ block: 'start' });
    });
    window.addEventListener('popstate', () => { if (!at(location.hash)) show(names[0]); });
    document.addEventListener('input', () => { if ($('.is-bad', nav)) mark(wrongIn(document)); });
    // After saving, the same small page is open again.
    const stay = () => keep.put('page', { path: location.pathname, name: now() });
    document.addEventListener('submit', stay);
    // So do the numbered pages of a list that stands on one.
    document.addEventListener('click', (e) => { if (e.target.closest('.pager a')) stay(); });
  }
  return { lead, mark };
})();

/* ---------- Lists ---------- */
document.addEventListener('change', (e) => { const form = e.target.closest?.('form[data-filters]'); if (form && e.target.tagName === 'SELECT') form.requestSubmit(); });
// A record opens in a tab of its own. When something was saved there, the list is read again as soon as it is looked at.
const opened = Date.now();
const savedAt = (at) => { try { if (at) localStorage.setItem('tool.saved', String(at)); return Number(localStorage.getItem('tool.saved')); } catch { return 0; } };
if ($('[data-toast]')) savedAt(opened);
if ($('a[data-opens]')) document.addEventListener('visibilitychange', () => {
  if (!document.hidden && savedAt() > opened && !unsaved().length && !$('dialog[open]')) location.reload();
});

// A list that comes whole (<table data-short="Find a code">) shows ten rows, with a search and numbered pages once it is longer.
const ROWS = 10;
const shortLists = $$('[data-short]').map((list) => {
  const all = Array.from((list.tBodies?.[0] || list).children);
  if (all.length <= ROWS) return null;
  const tools = make(`<div class="filters"><div class="filters__search">${icon('search')}<input class="input" type="search" autocomplete="off"></div></div>`);
  const foot = make('<div class="pagination"><p role="status"></p><nav class="pager" aria-label="Pages"></nav></div>');
  const find = $('input', tools);
  find.placeholder = list.dataset.short;
  find.setAttribute('aria-label', list.dataset.short);
  const box = list.closest('.table-wrap, .catalog-wrap, .panel') || list;
  box.before(tools);
  box.after(foot);
  let page = 1;
  const draw = () => {
    const q = find.value.trim().toLowerCase();
    const rows = all.filter((row) => !q || row.textContent.toLowerCase().includes(q));
    const last = Math.max(1, Math.ceil(rows.length / ROWS));
    page = Math.min(page, last);
    const from = (page - 1) * ROWS;
    all.forEach((row) => row.classList.add('is-off'));
    rows.slice(from, from + ROWS).forEach((row) => row.classList.remove('is-off'));
    $('p', foot).textContent = rows.length ? `${from + 1} to ${Math.min(from + ROWS, rows.length)} of ${rows.length}` : 'Nothing found. Try other words.';
    const near = Array.from({ length: last }, (_, i) => i + 1).filter((n) => n === 1 || n === last || Math.abs(n - page) <= 1);
    const button = (words, to, off) => `<button class="btn btn--secondary btn--sm" type="button" data-to="${to}" ${off ? 'disabled' : ''}>${words}</button>`;
    $('.pager', foot).innerHTML = last === 1 ? '' : button('Previous', page - 1, page === 1)
      + near.map((n, i) => `${i && n - near[i - 1] > 1 ? '<span class="pager__gap" aria-hidden="true">…</span>' : ''}<button class="pager__num" type="button" data-to="${n}" ${n === page ? 'aria-current="page"' : ''}>${n}</button>`).join('')
      + button('Next', page + 1, page === last);
  };
  find.addEventListener('input', () => { page = 1; draw(); });
  find.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
  foot.addEventListener('click', (e) => {
    const b = e.target.closest('[data-to]');
    if (!b) return;
    page = Number(b.dataset.to);
    draw();
    ($(`[data-to="${page}"][aria-current]`, foot) || foot).focus?.();
    if (tools.getBoundingClientRect().top < 0) tools.scrollIntoView({ block: 'start' });
  });
  draw();
  /** Opens the page a row is on. */
  return (el) => { const i = all.findIndex((row) => row.contains(el)); if (i < 0) return; find.value = ''; page = Math.floor(i / ROWS) + 1; draw(); el.scrollIntoView({ block: 'center' }); };
}).filter(Boolean);
const toRow = () => { const el = location.hash.length > 1 && document.getElementById(decodeURIComponent(location.hash.slice(1))); if (el) shortLists.forEach((go) => go(el)); };
toRow();
window.addEventListener('hashchange', toRow);

/* ---------- Jobs that slide in ---------- */
const jobs = new Map();
const jobOf = (el) => { const box = el?.closest?.('.is-in-job'); return box ? jobs.get(box) : null; };
/** The words of a label without the hint below them. */
const plain = (label) => { const copy = label?.cloneNode(true); if (copy) $$('.hint', copy).forEach((h) => h.remove()); return copy?.textContent.trim(); };
const words = (step) => {
  const out = [];
  const seen = new Set();
  // Rows of "product, how many" read as one thing each.
  $$('[data-rep-row]', step).forEach((row) => {
    const what = $('[data-listed]', row);
    if (!what) return;
    answers(row).forEach((el) => seen.add(el.name));
    const many = $('input[name$="[pieces]"]', row)?.value;
    if (what.value.trim() !== '') out.push(`${many ? `${many} × ` : ''}${offered(what)?.label || what.value.trim()}`);
  });
  answers(step).forEach((el) => {
    if (el.closest('[data-hush]') || seen.has(el.name)) return;
    if (el.type === 'radio' || el.type === 'checkbox') {
      if (!el.checked) return;
      const box = el.closest('label');
      out.push(el.dataset.say || $('.choice__title, b, strong', box || el.parentElement)?.textContent.trim() || plain(box || $(`label[for="${el.id}"]`)));
    } else if (el.value.trim() === '') return;
    else if (el.type === 'password') out.push('••••');
    else if (el.type === 'file') out.push(Array.from(el.files).map((f) => f.name).join(', '));
    else if (el.dataset.pieces !== undefined) out.push(`${el.value} × ${$(`label[for="${el.id}"]`)?.firstChild?.textContent.trim() || ''}`);
    else if (el.type === 'number' && !el.closest('.input-affix')) out.push(`${((el.id && $(`label[for="${el.id}"]`)) || el.closest('label'))?.firstChild?.textContent.trim() || ''} ${el.value}`.trim());
    else if (el.tagName === 'SELECT') out.push(el.selectedOptions[0]?.textContent.trim());
    else { const affix = el.closest('.input-affix'); const v = ['date'].includes(el.type) ? day(el.value) : el.value.trim(); out.push(affix ? affix.textContent.trim() === '₹' ? '₹' + v : `${v} ${affix.textContent.trim()}` : v.length > 70 ? v.slice(0, 68) + '…' : v); }
    if (el.type !== 'checkbox') seen.add(el.name);
  });
  const all = out.filter(Boolean);
  return all.slice(0, 8).join(', ') + (all.length > 8 ? ` and ${all.length - 8} more` : '');
};

class Job {
  constructor(box, name) {
    this.box = box;
    this.title = name;
    this.form = box.matches('form') ? box : $$('form', box).find((f) => f.method === 'post');
    this.free = box.hasAttribute('data-job-edit');
    this.at = 0;
    this.busy = false;
    this.locked = $('.needs:not(.needs--ok)', box) !== null;
    this.el = make(`<dialog class="job"><header class="job__head"><h2 tabindex="-1"></h2><button class="icon-btn" type="button" data-job-close aria-label="Close">${icon('close')}</button></header><div class="job__body"></div><footer class="job__foot"><p class="job__left" role="status"></p><div></div></footer></dialog>`);
    $('h2', this.el).textContent = name;
    if (box.dataset.jobNote) { const p = document.createElement('p'); p.textContent = box.dataset.jobNote; $('h2', this.el).after(p); }
    if (box.dataset.jobSize === 'wide') this.el.classList.add('job--wide');
    this.el.setAttribute('aria-label', name);
    this.el.addEventListener('cancel', (e) => { if (e.target === this.el) { e.preventDefault(); this.close(); } });
    this.el.addEventListener('click', (e) => { if (e.target === this.el || e.target.closest('[data-job-close]')) this.close(); });
    this.el.addEventListener('close', (e) => { if (e.target === this.el) this.back(); });
    this.sends = this.form ? $$('button[type="submit"], button:not([type]), input[type="submit"]', this.form).filter((b) => !b.closest('[data-job-keep]')) : [];
    this.sends.forEach((b) => b.classList.add('job-send'));     // they stand at the foot of the job instead
    this.steps = this.locked || !this.form ? [] : $$('[data-step]', this.form);
    if (this.steps.length) this.build();
    else if (this.form && !this.locked) this.after(this.form);
  }

  /** What happens after the last button. */
  after(box) {
    const then = (this.box.dataset.then || '').split('|').filter(Boolean);
    if (then.length) {
      const list = make('<div class="then"><b>When you confirm</b><ul></ul></div>');
      then.forEach((t) => { const li = make(`<li>${icon('next')}<span></span></li>`); $('span', li).textContent = t; $('ul', list).append(li); });
      box.append(list);
    }
    if (this.box.hasAttribute('data-final')) box.append(make(`<p class="final">${icon('alert')}This can’t be taken back, so check it once more.</p>`));
    return then.length > 0;
  }

  build() {
    this.steps.forEach((step) => {
      const body = make('<div class="step__body"></div>');
      body.append(...step.childNodes);
      step.classList.add('step');
      step.append(make('<h3 class="step__head" tabindex="-1"></h3>'), make('<p class="step__sum" hidden></p>'), body);
    });
    if (!this.free && (this.steps.length > 1 || this.box.dataset.then || this.box.hasAttribute('data-final'))) {
      this.end = make('<div class="step" data-step="Check and confirm"><h3 class="step__head" tabindex="-1"></h3><p class="step__sum" hidden></p><div class="step__body"></div></div>');
      const body = $('.step__body', this.end);
      if (!this.after(body) && !this.box.hasAttribute('data-final')) body.append(make('<p class="hint">Look over your answers above. “Change” opens a step again.</p>'));
      this.steps.at(-1).after(this.end);
      this.steps.push(this.end);
    }
    $('.job__head', this.el).append(make(`<div class="job__bar" role="img">${'<i></i>'.repeat(this.steps.length)}</div>`));
  }

  open(from) {
    if (this.el.open) return;
    this.from = from;
    this.row = from?.closest(ROW);
    this.row?.classList.add('open-row');
    this.mark = document.createComment('job');
    this.box.before(this.mark);
    $('.job__body', this.el).append(this.box);
    this.box.classList.add('is-in-job');
    this.box.hidden = false;
    jobs.set(this.box, this);
    document.body.append(this.el);
    this.el.showModal();
    this.draw();
    if (this.form && !start.has(this.form)) start.set(this.form, state(this.form));
    // What the server already refused: open the step it is in.
    const wrong = $('[aria-invalid="true"], .error', this.form || this.box);
    if (wrong) { const i = this.steps.findIndex((s) => s.contains(wrong)); if (i > 0) { this.at = i; this.draw(); } wrong.scrollIntoView({ block: 'center' }); }
    ($('.step.is-now input:not([type="hidden"]), .step.is-now select, .step.is-now textarea', this.box) || (this.locked ? $('h2', this.el) : answers(this.box)[0]) || $('h2', this.el)).focus({ preventScroll: Boolean(wrong) });
  }

  async close() {
    if (this.busy) return;
    if (this.form && changed(this.form) && !(await ask({ title: 'Leave without finishing?', text: `“${this.title}” is not saved yet. What you entered would be lost.`, yes: 'Leave', no: 'Keep going', danger: true }))) return;
    if (this.form) { this.form.reset(); start.set(this.form, state(this.form)); answers(this.form).forEach((el) => { refused.delete(lead(el)); looked.delete(el); say(el, ''); }); }
    if (inJob) { let_go(); window.frameElement.dispatchEvent(new CustomEvent('job:close')); return; }
    this.el.close();
  }

  back() {
    this.row?.classList.remove('open-row');
    this.box.classList.remove('is-in-job');
    this.mark?.replaceWith(this.box);
    this.el.remove();
    this.at = 0;
    if (location.hash === '#' + this.box.id) history.replaceState(null, '', location.pathname + location.search);
    this.from?.focus({ preventScroll: true });
  }

  now() { return this.steps[this.at] || this.form || this.box; }
  last() { return this.steps.length === 0 || this.free || this.at === this.steps.length - 1; }

  draw() {
    this.steps.forEach((step, i) => {
      const now = i === this.at;
      const was = !now && (i < this.at || this.free);
      step.className = `step ${now ? 'is-now' : was ? 'is-was' : 'is-shut'}`;
      step.toggleAttribute('aria-current', false);
      if (now) step.setAttribute('aria-current', 'step');
      const head = $('.step__head', step);
      head.innerHTML = `${was ? icon('check') : now ? '<i class="step__dot"></i>' : icon('lock')}<span></span>${was && step !== this.end ? '<button class="btn btn--ghost btn--sm" type="button">Change</button>' : was ? '' : now ? '' : '<small>Opens later</small>'}`;
      $('span', head).textContent = step.dataset.step;
      $('button', head)?.addEventListener('click', () => this.go(i));
      const sum = $('.step__sum', step);
      sum.hidden = !was || step === this.end;
      sum.textContent = was && step !== this.end ? words(step) || 'Left as it is' : '';
    });
    $$('.job__bar i', this.el).forEach((b, i) => { b.className = i < this.at ? 'is-was' : i === this.at ? 'is-now' : ''; });
    $('.job__bar', this.el)?.setAttribute('aria-label', `Step ${this.at + 1} of ${this.steps.length}`);
    this.foot();
  }

  foot() {
    const box = $('.job__foot > div', this.el);
    box.replaceChildren();
    const button = (label, kind, run) => { const b = make(`<button class="btn ${kind}" type="button"></button>`); b.textContent = label; b.addEventListener('click', run); box.append(b); return b; };
    if (this.at > 0 && !this.free) button('Back', 'btn--secondary', () => this.go(this.at - 1)); else button(this.form ? 'Cancel' : 'Close', 'btn--secondary', () => this.close());
    if (this.locked) { const b = button('Locked', 'is-wait', () => {}); b.setAttribute('aria-disabled', 'true'); b.prepend(make(icon('lock'))); } else if (!this.last()) this.main = button('Next', '', () => this.next());
    else {
      this.sends.forEach((send) => {
        const second = this.sends.length > 1 && send.matches('.btn--secondary, .btn--ghost');
        const b = button((send.value && send.tagName === 'INPUT' ? send.value : send.dataset.jobLabel || send.textContent).trim(), `${second ? 'btn--secondary' : ''} ${send.matches('.btn--danger, .btn--sure') ? 'btn--sure' : ''}`, () => { if (!this.busy) this.form.requestSubmit(send); });
        if (!second) this.main = b;
      });
    }
    this.count();
  }

  /** How much is left, said next to the button. */
  count() {
    const left = $('.job__left', this.el);
    left.classList.remove('is-bad');
    if (this.locked) { left.textContent = 'The job opens when this is fixed'; return; }
    if (!this.form || this.busy) return;
    const n = wrongIn(this.now()).length;
    this.main?.classList.toggle('is-wait', n > 0);
    if (this.now() === this.end) left.textContent = 'Nothing is saved until you confirm';
    else left.textContent = n ? `${many(n, 'thing')} left${this.steps.length ? ' in this step' : ''}` : answers(this.now()).length ? this.last() ? 'All good' : 'All good. You can go on' : '';
  }

  go(i) {
    this.at = i;
    this.draw();
    const step = this.steps[i];
    step.scrollIntoView({ block: 'start' });
    ($('input:not([type="hidden"]), select, textarea', $('.step__body', step)) || $('.step__head', step)).focus({ preventScroll: true });
  }

  async next() {
    if (this.busy || this.locked) return;
    const bad = wrongIn(this.now());
    if (bad.length) return this.refuse(bad);
    this.wait(true);
    const fine = this.now() === this.end || await accepted(this.form, this.now());
    this.wait(false);
    if (fine) this.go(this.at + 1);
  }

  refuse(bad) {
    this.wait(false);
    const i = this.steps.findIndex((s) => s.contains(bad[0]));
    if (i >= 0 && i !== this.at) { this.at = i; this.draw(); bad = bad.filter((el) => this.steps[i].contains(el)); }
    point(bad);
    const left = $('.job__left', this.el);
    left.textContent = bad.length === 1 ? 'Not yet: one answer needs a look' : `Not yet: ${bad.length} answers need a look`;
    left.classList.add('is-bad');
  }

  wait(on, saving) {
    this.busy = on;
    this.main?.classList.toggle('is-pending', on);
    if (on) $('.job__left', this.el).textContent = saving ? 'Saving…' : 'Checking…'; else this.count();
    if (saving) window.setTimeout(() => this.wait(false), 12000);
  }
}

/** The form of another page (add a product, …) slides in over this one, so the list behind stays where it was. */
function openPage(link) {
  const el = make('<dialog class="job job--wide"><iframe data-job-frame></iframe><p class="job__wait" role="status">Opening…</p></dialog>');
  const frame = $('iframe', el);
  const wait = $('.job__wait', el);
  const row = link.closest(ROW);
  if (link.dataset.jobSize === 'small') el.classList.remove('job--wide');
  frame.title = link.dataset.jobLink || link.textContent.trim();
  const shut = () => { el.close(); el.remove(); row?.classList.remove('open-row'); link.focus({ preventScroll: true }); };
  frame.addEventListener('job:close', shut);
  el.addEventListener('cancel', (e) => { e.preventDefault(); if (wait.hidden) frame.contentWindow?.toolJob?.close(); else shut(); });
  el.addEventListener('click', (e) => { if (e.target === el) frame.contentWindow?.toolJob?.close(); });
  frame.addEventListener('load', () => {
    let doc = null;
    try { doc = frame.contentDocument; } catch { /* another site, such as a payment page */ }
    const place = doc?.location;
    if (!place || place.href === 'about:blank') return;
    const done = $('[data-toast] span', doc)?.textContent.trim();
    if ($('[data-job-page]', doc) && !done) {
      wait.hidden = true;
      frame.focus();
      frame.contentWindow.addEventListener('pagehide', () => { wait.hidden = false; wait.textContent = 'One moment…'; });
      return;
    }
    // Saved (or gone somewhere else): this page shows how things are now.
    const stay = place.pathname === location.pathname || $('[data-job-page]', doc) !== null;
    keep.put('rows', { path: stay ? location.pathname : place.pathname, at: Date.now(), keys: rows().map(key), touched: key(row), note: done });
    if (done) keep.put('note', done);
    let_go();
    if (stay) location.reload(); else location.assign(place.href);
  });
  row?.classList.add('open-row');
  document.body.append(el);
  el.showModal();
  frame.src = link.href;
}

const jobAt = (hash) => { const box = hash.length > 1 && document.getElementById(decodeURIComponent(hash.slice(1))); return box && box.matches('[data-job]') ? box : null; };
const openJob = (box, from) => { if (!jobs.has(box)) jobs.set(box, new Job(box, box.dataset.job)); jobs.get(box).open(from); };
document.addEventListener('click', (e) => {
  const a = e.target.closest('a[href]');
  if (!a || e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey) return;
  const box = a.href.split('#')[0] === location.href.split('#')[0] && jobAt(a.hash);
  if (box) { e.preventDefault(); a.closest('.panel-pop')?.close(); a.closest('details.menu')?.removeAttribute('open'); openJob(box, a); return; }
  if (a.hasAttribute('data-job-link') && !inJob) { if (unsaved().length) return; e.preventDefault(); openPage(a); }
});
window.addEventListener('hashchange', () => { const box = jobAt(location.hash); if (box) openJob(box); });

/* ---------- Start ---------- */
$$('form').filter(saves).forEach((form) => { form.noValidate = true; parts(form); });
document.addEventListener('reset', (e) => window.setTimeout(() => parts(e.target)));
$$('.todo[data-more]').forEach((list) => {
  const rest = Array.from(list.children).slice(Number(list.dataset.more));
  if (rest.length < 2) return;
  rest.forEach((li) => { li.hidden = true; });
  const more = make(`<div class="todo__more"><button class="btn btn--ghost btn--sm" type="button">Show all ${list.children.length}</button></div>`);
  $('button', more).addEventListener('click', () => { rest.forEach((li) => { li.hidden = false; }); more.remove(); $('a', rest[0])?.focus(); });
  list.after(more);
});
{
  // The menu stays where it was from page to page, with the current screen in view. Only the menu moves: scrollIntoView would move the page as well.
  const side = $('.app-side');
  if (side) {
    side.scrollTop = keep.look('menu') || 0;
    const here = $('[aria-current]', side);
    if (here && (here.offsetTop < side.scrollTop || here.offsetTop + here.offsetHeight > side.scrollTop + side.clientHeight)) side.scrollTop = here.offsetTop - (side.clientHeight - here.offsetHeight) / 2;
    window.addEventListener('pagehide', () => keep.put('menu', side.scrollTop));
  }
  // A row of tabs wider than the screen starts at the open one.
  $$('.tabs').forEach((row) => {
    const here = $('[aria-current]', row);
    if (here && row.scrollWidth > row.clientWidth) row.scrollLeft += here.getBoundingClientRect().left - row.getBoundingClientRect().left - (row.clientWidth - here.offsetWidth) / 2;
  });
}
const own = $('[data-job-page]');
if (inJob && own) {
  const job = new Job(own, own.dataset.jobPage);
  jobs.set(own, job);
  job.open(null);
  window.toolJob = job;
} else if (!inJob) {
  const refusedJob = $$('[data-job]').find((box) => box.hasAttribute('data-job-open') || $('.errors-summary, [data-form-errors], [aria-invalid="true"], .error', box));
  const box = refusedJob || jobAt(location.hash);
  if (box) openJob(box);
  const waiting = keep.take('note') || $('[data-toast] span')?.textContent.trim();
  if (waiting) note(waiting);
  ring();
}
if (document.readyState === 'complete') measure(); else window.addEventListener('load', () => window.setTimeout(measure));
