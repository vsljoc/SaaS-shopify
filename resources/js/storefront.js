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

  // Animation on scroll (site style `motion`, design/notes/STYLE.md §4): each section's heading and
  // content, and the cards of a grid one after another, ease in as they reach the screen. Only script
  // hides them, so without script, in the editor or with reduced motion everything simply shows.
  const motion = /\bsf-motion--(fade-up|fade|zoom)\b/.test(document.body.className);
  if (motion && !document.body.classList.contains('is-editing') && 'IntersectionObserver' in window
      && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const groups = '.sf-features__list, .sf-team, .sf-grid, .sf-logos, .sf-quotes, .sf-gallery, .cat-tiles, .cat-row, .sf-faq__list, .sf-iwt__grid';
    const targets = [];
    $$('main .sf-section').forEach((section) => {
      const lists = $$(groups, section).filter((list) => !list.parentElement.closest(groups));
      if (!lists.length) {
        const wrap = section.querySelector(':scope > .wrap') || section;
        Array.from(wrap.children).forEach((el, i) => targets.push([el, i]));
        return;
      }
      $$('.sf-head, .sf-faq__head, .sf-logos__title', section).forEach((el) => targets.push([el, 0]));
      lists.forEach((list) => Array.from(list.children).forEach((el, i) => targets.push([el, i + 1])));
    });
    const io = new IntersectionObserver((entries) => entries.forEach((entry) => {
      if (!entry.isIntersecting) return;
      entry.target.classList.add('is-in');
      io.unobserve(entry.target);
    }), { rootMargin: '0px 0px -8% 0px', threshold: 0.12 });
    targets.forEach(([el, i]) => {
      el.classList.add('sf-reveal');
      el.style.setProperty('--sf-reveal-delay', Math.min(i, 6) * 90 + 'ms');
      io.observe(el);
    });
  }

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
