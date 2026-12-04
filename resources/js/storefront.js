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
})();
