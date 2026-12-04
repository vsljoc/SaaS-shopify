/* Storefront behaviour: menu drawer, quantity steppers, sort auto-submit, double-submit guard. */
(function () {
  'use strict';
  document.documentElement.classList.add('js');
  const $$ = (s, c) => Array.from((c || document).querySelectorAll(s));
  let opener = null;

  $$('[data-sf-open]').forEach((btn) => btn.addEventListener('click', () => {
    const d = document.getElementById(btn.dataset.sfOpen);
    if (!d) return;
    opener = btn; d.hidden = false; document.body.classList.add('no-scroll');
    btn.setAttribute('aria-expanded', 'true');
    const f = d.querySelector('a, button'); if (f) f.focus();
  }));
  const close = (d) => {
    d.hidden = true; document.body.classList.remove('no-scroll');
    if (opener) { opener.setAttribute('aria-expanded', 'false'); opener.focus(); }
  };
  $$('[data-sf-close]').forEach((b) => b.addEventListener('click', () => close(b.closest('.sf-drawer'))));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') $$('.sf-drawer:not([hidden])').forEach(close); });

  $$('.sf-qty').forEach((q) => {
    const input = q.querySelector('input');
    if (!input) return;
    q.querySelectorAll('button[data-step]').forEach((b) => b.addEventListener('click', () => {
      const min = Number(input.min || 1), max = Number(input.max || 99);
      input.value = String(Math.min(max, Math.max(min, Number(input.value || min) + Number(b.dataset.step))));
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }));
  });
  $$('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => { const f = el.form; if (f) f.requestSubmit ? f.requestSubmit() : f.submit(); }));

  $$('form').forEach((form) => form.addEventListener('submit', (e) => {
    if (form.dataset.pending === '1') { e.preventDefault(); return; }
    form.dataset.pending = '1';
    const btn = e.submitter || form.querySelector('button[type="submit"]');
    if (btn && btn.classList.contains('sf-btn')) btn.classList.add('is-pending');
    setTimeout(() => { form.dataset.pending = ''; if (btn) btn.classList.remove('is-pending'); }, 8000);
  }));

  // Header dropdowns (disclosure pattern): the toggle opens its list; Escape or a click outside closes it.
  // Without script the list still opens on hover and keyboard focus (CSS :focus-within).
  const subToggles = $$('[data-sf-sub]');
  const closeSub = (btn, focus) => {
    btn.setAttribute('aria-expanded', 'false');
    btn.closest('.sf-menu__item')?.classList.remove('is-open');
    if (focus) btn.focus();
  };
  subToggles.forEach((btn) => btn.addEventListener('click', () => {
    const open = btn.getAttribute('aria-expanded') !== 'true';
    subToggles.forEach((other) => { if (other !== btn) closeSub(other, false); });
    btn.setAttribute('aria-expanded', String(open));
    btn.closest('.sf-menu__item')?.classList.toggle('is-open', open);
  }));
  document.addEventListener('click', (e) => {
    subToggles.forEach((btn) => { if (!btn.closest('.sf-menu__item')?.contains(e.target)) closeSub(btn, false); });
  });
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    subToggles.forEach((btn) => { if (btn.getAttribute('aria-expanded') === 'true') closeSub(btn, btn.closest('.sf-menu__item')?.contains(document.activeElement)); });
  });

  // Video: nothing loads from YouTube or Vimeo until the visitor presses play. The embed address is
  // built on the server from a validated id; without script the cover links to the video's own page.
  $$('[data-sf-video]').forEach((cover) => cover.addEventListener('click', (e) => {
    const src = cover.dataset.sfVideo || '';
    if (!/^https:\/\/(www\.youtube-nocookie\.com\/embed\/|player\.vimeo\.com\/video\/)/.test(src)) return;
    e.preventDefault();
    const frame = document.createElement('iframe');
    frame.src = src;
    frame.title = cover.dataset.sfVideoTitle || 'Video';
    frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
    frame.allowFullscreen = true;
    frame.referrerPolicy = 'strict-origin-when-cross-origin';
    frame.className = 'sf-video__player';
    cover.replaceWith(frame);
    frame.focus();
  }));
})();
