/* Storefront behaviour: menu drawer, quantity steppers, sort auto-submit, double-submit guard,
   scroll animations, header on scroll, slideshows, carousels, parallax pictures, category strips,
   offer countdowns and the back-to-top button. */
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

  // Free times shown inside a page: the booking page in the frame says how high it is.
  window.addEventListener('message', (e) => {
    if (!e.data || e.data.type !== 'studio-book-height') return;
    const frame = $$('iframe[data-book-frame]').find((f) => f.contentWindow === e.source && new URL(f.src).origin === e.origin);
    const height = Number(e.data.height);
    if (frame && height > 0) frame.style.height = Math.min(6000, Math.ceil(height)) + 'px';
  });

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
    const groups = '.sf-features__list, .sf-team, .sf-grid, .sf-logos, .sf-quotes, .sf-gallery, .cat-tiles, .cat-row, .sf-faq__list, .sf-iwt__grid, .sf-promo, .sf-trust, .sf-linklist, .sf-restaurants, .sf-contact-form__grid, .sf-signup__inner, .sf-bento, .sf-menuboard__parts, .sf-dates, .sf-index';
    const targets = [];
    $$('main .sf-section').forEach((section) => {
      if (section.hasAttribute('data-sf-bleed')) return; // full-screen openers have their own entrance
      const lists = $$(groups, section).filter((list) => !list.parentElement.closest(groups));
      if (!lists.length) {
        const wrap = section.querySelector(':scope > .wrap') || section;
        Array.from(wrap.children).forEach((el, i) => targets.push([el, i]));
        return;
      }
      $$('.sf-head, .sf-faq__head, .sf-logos__title, .sf-linklist__head, .sf-restaurants__tools, .sf-chips', section).forEach((el) => targets.push([el, 0]));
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

  // ── Motion helpers ────────────────────────────────────────────────────────────────────────────
  // In the editor nothing moves by itself (sections stay put while the owner edits them) and a
  // visitor who asked for reduced motion gets no autoplay, zoom or parallax: only plain changes.
  const editing = document.body.classList.contains('is-editing');
  const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const onScroll = (fn) => {
    let queued = false;
    const run = () => { queued = false; fn(); };
    window.addEventListener('scroll', () => { if (!queued) { queued = true; requestAnimationFrame(run); } }, { passive: true });
    window.addEventListener('resize', () => requestAnimationFrame(fn));
    fn();
  };

  // Header on scroll (header settings `transparent` and `hide_on_scroll`). See-through: when the page
  // opens with a full-bleed picture ([data-sf-bleed]) the header sits on it in white, then turns
  // solid once the visitor scrolls. Auto-hide: it slides away going down and returns going up.
  const header = document.querySelector('.sf-header');
  if (header && !editing) {
    const first = document.querySelector('#main .sf-section');
    const over = header.hasAttribute('data-sf-over') && first && first.hasAttribute('data-sf-bleed');
    const autohide = header.hasAttribute('data-sf-autohide');
    if (over) {
      header.classList.add('is-over');
      document.body.classList.add('sf-has-over');
    }
    if (over || autohide) {
      let lastY = window.scrollY;
      onScroll(() => {
        const y = window.scrollY;
        const h = header.offsetHeight;
        document.documentElement.style.setProperty('--sf-header-h', h + 'px');
        header.classList.toggle('is-solid', y > 24);
        if (autohide) {
          const busy = header.contains(document.activeElement) || document.body.classList.contains('no-scroll');
          if (y > lastY + 4 && y > h * 2 && !busy) header.classList.add('is-hidden');
          else if (y < lastY - 4 || y <= h) header.classList.remove('is-hidden');
        }
        lastY = y;
      });
    }
  }

  // Slideshow and showcase panel ([data-sf-slideshow]): one slide at a time, arrows, swipe, dots that fill while the
  // next slide nears, and a pause button when it plays by itself. It pauses while the pointer or
  // keyboard focus is on it and while the tab is hidden.
  $$('[data-sf-slideshow]').forEach((show) => {
    const slides = $$('[data-sf-slide]', show);
    const controls = show.querySelector('.sf-slideshow__controls');
    if (slides.length < 2 || !controls) return;
    const dots = $$('[data-sf-go]', show);
    const pause = show.querySelector('[data-sf-pause]');
    const pauseLabel = pause ? pause.getAttribute('aria-label') || 'Pause' : '';
    const secs = Number(show.dataset.autoplay) || 0;
    const auto = secs > 0 && !editing && !still;
    let current = 0;
    let timer = null;
    let stopped = !auto;
    let hold = false;
    show.classList.add('is-ready');
    controls.hidden = false;
    if (pause && !auto) pause.hidden = true;
    show.style.setProperty('--sf-autoplay', secs + 's');
    const schedule = () => {
      clearTimeout(timer);
      const playing = !stopped && !hold && !document.hidden;
      show.classList.toggle('is-playing', playing);
      if (playing) timer = setTimeout(() => go(current + 1), secs * 1000);
    };
    const go = (n) => {
      current = (n + slides.length) % slides.length;
      slides.forEach((slide, i) => {
        const on = i === current;
        slide.classList.toggle('is-active', on);
        slide.inert = !on;
        slide.setAttribute('aria-hidden', String(!on));
      });
      dots.forEach((dot, i) => (i === current ? dot.setAttribute('aria-current', 'true') : dot.removeAttribute('aria-current')));
      show.classList.remove('is-playing'); void show.offsetWidth; // restart the dot's fill
      schedule();
    };
    $$('[data-sf-step]', controls).forEach((b) => b.addEventListener('click', () => go(current + Number(b.dataset.sfStep))));
    dots.forEach((b) => b.addEventListener('click', () => go(Number(b.dataset.sfGo))));
    if (pause) pause.addEventListener('click', () => {
      stopped = !stopped;
      pause.setAttribute('aria-pressed', String(stopped));
      pause.setAttribute('aria-label', stopped ? pauseLabel.replace(/^Pause/, 'Play') : pauseLabel);
      schedule();
    });
    const holdOn = () => { hold = true; schedule(); };
    const holdOff = () => { hold = false; schedule(); };
    show.addEventListener('pointerenter', (e) => { if (e.pointerType === 'mouse') holdOn(); });
    show.addEventListener('pointerleave', holdOff);
    show.addEventListener('focusin', holdOn);
    show.addEventListener('focusout', (e) => { if (!show.contains(e.relatedTarget)) holdOff(); });
    document.addEventListener('visibilitychange', schedule);
    let startX = null;
    show.addEventListener('pointerdown', (e) => { startX = e.clientX; });
    show.addEventListener('pointerup', (e) => {
      if (startX === null) return;
      const dx = e.clientX - startX; startX = null;
      if (Math.abs(dx) > 48) go(current + (dx < 0 ? 1 : -1));
    });
    go(0);
  });

  // Carousel ([data-sf-carousel]): a strip that scrolls and snaps one item to the middle; the item
  // in the middle is marked .is-active (it grows and shows its caption). Arrows move one item.
  $$('[data-sf-carousel]').forEach((carousel) => {
    const track = carousel.querySelector('.sf-carousel__track');
    const nav = carousel.querySelector('.sf-carousel__nav');
    const items = track ? Array.from(track.children) : [];
    if (items.length < 2) return;
    carousel.classList.add('is-ready');
    if (nav) nav.hidden = false;
    const middle = () => {
      const box = track.getBoundingClientRect();
      const mid = box.left + box.width / 2;
      let best = 0; let gap = Infinity;
      items.forEach((item, i) => {
        const r = item.getBoundingClientRect();
        const d = Math.abs(r.left + r.width / 2 - mid);
        if (d < gap) { gap = d; best = i; }
      });
      return best;
    };
    const mark = () => { const m = middle(); items.forEach((item, i) => item.classList.toggle('is-active', i === m)); };
    const to = (i) => {
      const item = items[Math.max(0, Math.min(items.length - 1, i))];
      track.scrollTo({ left: item.offsetLeft - (track.clientWidth - item.offsetWidth) / 2, behavior: still ? 'auto' : 'smooth' });
    };
    let queued = false;
    track.addEventListener('scroll', () => { if (!queued) { queued = true; requestAnimationFrame(() => { queued = false; mark(); }); } }, { passive: true });
    window.addEventListener('resize', mark);
    $$('[data-sf-step]', carousel).forEach((b) => b.addEventListener('click', () => to(middle() + Number(b.dataset.sfStep))));
    track.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); to(middle() + (e.key === 'ArrowRight' ? 1 : -1)); }
    });
    // A click on a neighbour brings it to the middle instead of following its link.
    items.forEach((item, i) => item.addEventListener('click', (e) => {
      if (item.classList.contains('is-active') || editing) return;
      e.preventDefault(); to(i);
    }));
    mark();
  });

  // Parallax ([data-sf-parallax], picture banner setting): the picture drifts a little slower than
  // the page. The picture is drawn taller than its frame, so its edges never show.
  const drifting = editing || still ? [] : $$('[data-sf-parallax]');
  if (drifting.length) {
    drifting.forEach((el) => el.classList.add('is-parallax'));
    onScroll(() => drifting.forEach((el) => {
      const box = el.getBoundingClientRect();
      if (box.bottom < 0 || box.top > window.innerHeight) return;
      const progress = (box.top + box.height / 2 - window.innerHeight / 2) / (window.innerHeight + box.height);
      el.style.setProperty('--sf-par', (progress * box.height * -0.2).toFixed(1) + 'px');
    }));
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

  // Strip ([data-sf-strip], round category tiles in one row): arrows scroll it a screenful at a time
  // and hide at either end; without script (or on phones) it simply swipes.
  $$('[data-sf-strip]').forEach((strip) => {
    const track = strip.querySelector('.sf-strip__track');
    const nav = strip.querySelector('.sf-carousel__nav');
    if (!track || !nav) return;
    const steps = $$('[data-sf-step]', nav);
    const update = () => {
      const max = track.scrollWidth - track.clientWidth;
      nav.hidden = max < 4;
      steps.forEach((b) => { b.disabled = Number(b.dataset.sfStep) < 0 ? track.scrollLeft < 4 : track.scrollLeft > max - 4; });
    };
    steps.forEach((b) => b.addEventListener('click', () => {
      track.scrollBy({ left: Number(b.dataset.sfStep) * track.clientWidth * 0.8, behavior: still ? 'auto' : 'smooth' });
    }));
    track.addEventListener('scroll', () => requestAnimationFrame(update), { passive: true });
    window.addEventListener('resize', () => requestAnimationFrame(update));
    update();
  });

  // Background video ([data-sf-bgvideo], first slide of a slideshow): loads only when motion is welcome
  // and the visitor is not saving data; the picture under it stays as the poster and the fallback.
  const saveData = navigator.connection && navigator.connection.saveData;
  if (!editing && !still && !saveData) $$('[data-sf-bgvideo]').forEach((video) => {
    const drop = () => { video.hidden = true; video.removeAttribute('src'); };
    video.addEventListener('playing', () => video.classList.add('is-playing'), { once: true });
    video.addEventListener('error', drop, { once: true });
    video.src = video.dataset.sfBgvideo;
    const play = video.play();
    if (play && play.catch) play.catch(drop);
  });

  // Stay search ([data-sf-stay-search]): check-out can't be before check-in (moved a day on when it
  // is), and a bar without a target page (or in the editor) sends nothing.
  $$('[data-sf-stay-search]').forEach((form) => {
    if (form.hasAttribute('data-sf-inert')) form.addEventListener('submit', (e) => e.preventDefault());
    const inField = form.querySelector('[data-sf-check-in]');
    const outField = form.querySelector('[data-sf-check-out]');
    if (!inField || !outField) return;
    const sync = () => {
      if (!inField.value) return;
      const next = new Date(inField.value + 'T00:00:00');
      next.setDate(next.getDate() + 1);
      const min = next.getFullYear() + '-' + String(next.getMonth() + 1).padStart(2, '0') + '-' + String(next.getDate()).padStart(2, '0');
      outField.min = min;
      if (!outField.value || outField.value < min) outField.value = min;
    };
    inField.addEventListener('change', sync);
    sync();
  });

  // Site forms ([data-sf-lead-form]: Contact, Sign-up, Stay enquiry, Custom form; design/notes/LEADS.md). Sent
  // with fetch: errors show under their fields and the form gives way to its thank-you line. Without
  // script it posts and the server sends the visitor back with the same states. In the editor,
  // previews and template demos (data-sf-inert) it sends nothing.
  $$('[data-sf-lead-form]').forEach((form) => {
    if (form.hasAttribute('data-sf-inert')) { form.addEventListener('submit', (e) => e.preventDefault()); return; }
    const box = form.closest('[data-sf-lead]');
    const done = box && box.querySelector('[data-sf-lead-done]');
    const general = form.querySelector('[data-sf-lead-error]');
    const button = form.querySelector('button[type="submit"]');
    const clear = () => {
      form.querySelectorAll('[data-sf-lead-err]').forEach((el) => { el.hidden = true; el.textContent = ''; });
      form.querySelectorAll('[aria-invalid]').forEach((el) => { el.removeAttribute('aria-invalid'); el.removeAttribute('aria-describedby'); });
      if (general) { general.hidden = true; general.textContent = ''; }
    };
    const show = (errors) => {
      let first = null;
      Object.entries(errors || {}).forEach(([key, list]) => {
        const name = key.split('.')[0];
        const text = Array.isArray(list) ? list[0] : String(list);
        const slot = form.querySelector('[data-sf-lead-err="' + name + '"]');
        const field = form.querySelector('[name="' + name + '"], [name="' + name + '[]"]');
        if (slot && field) {
          slot.textContent = text; slot.hidden = false;
          field.setAttribute('aria-invalid', 'true'); field.setAttribute('aria-describedby', slot.id);
          first = first || field;
        } else if (general) { general.textContent = text; general.hidden = false; }
      });
      if (first) first.focus();
    };
    form.addEventListener('submit', (e) => {
      if (!window.fetch || !window.FormData) return;
      e.preventDefault();
      if (button && button.getAttribute('aria-busy') === 'true') return;
      clear();
      if (button) button.setAttribute('aria-busy', 'true');
      fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then((res) => res.json().catch(() => ({})).then((body) => ({ res, body })))
        .then(({ res, body }) => {
          if (res.ok && body.ok) {
            if (done) {
              const line = done.querySelector('span');
              if (line && body.message) line.textContent = body.message;
              form.hidden = true; done.hidden = false; done.setAttribute('tabindex', '-1'); done.focus();
            }
            return;
          }
          if (res.status === 422) { show(body.errors); return; }
          if (res.status === 419) { show({ form: 'This page was open a long time. Please reload it and send again.' }); return; }
          if (res.status === 429) { show({ form: 'Too many messages in a short time. Please wait a minute and try again.' }); return; }
          if (res.status === 413) { show({ [photo ? photo.name : 'photo']: 'The photo is too large. Send a smaller one.' }); return; }
          show({ form: 'Something went wrong. Please try again in a moment.' });
        })
        .catch(() => show({ form: 'We could not reach the site. Check your connection and try again.' }))
        .finally(() => { if (button) button.removeAttribute('aria-busy'); });
    });
    // An attached photo: a small preview, and too large a file is caught before sending.
    const photo = form.querySelector('[data-sf-lead-photo]');
    const preview = form.querySelector('[data-sf-lead-preview]');
    if (photo) photo.addEventListener('change', () => {
      const file = photo.files && photo.files[0];
      const slot = form.querySelector('[data-sf-lead-err="' + photo.name + '"]');
      if (slot) { slot.hidden = true; slot.textContent = ''; }
      photo.removeAttribute('aria-invalid');
      if (preview) { if (preview.src) URL.revokeObjectURL(preview.src); preview.hidden = true; preview.removeAttribute('src'); }
      if (!file) return;
      if (file.size > Number(photo.dataset.maxKb || 8192) * 1024) {
        photo.value = '';
        show({ [photo.name]: 'The photo is too large. Send one up to ' + (photo.dataset.maxLabel || '8 MB') + '.' });
        return;
      }
      if (preview && /^image\//.test(file.type)) { preview.src = URL.createObjectURL(file); preview.hidden = false; }
    });
    // Back from the server with errors (no script path): start at the first field to fix.
    if (form.hasAttribute('data-sf-lead-errors')) { const bad = form.querySelector('[aria-invalid="true"]'); if (bad) bad.focus({ preventScroll: true }); }
  });

  // Gallery categories ([data-sf-gfilter] → the list it names): one category at a time, the rest
  // hidden; pictures coming back ease in. Without script every picture shows and the buttons hide.
  $$('[data-sf-gfilter]').forEach((bar) => {
    if (bar.hasAttribute('data-sf-inert')) return;
    const list = document.getElementById(bar.dataset.sfGfilter);
    if (!list) return;
    const buttons = $$('button[data-cat]', bar);
    buttons.forEach((b) => b.addEventListener('click', () => {
      const cat = b.dataset.cat;
      buttons.forEach((x) => { const on = x === b; x.classList.toggle('is-on', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); });
      let n = 0;
      $$(':scope > li', list).forEach((li) => {
        const show = !cat || li.dataset.cat === cat;
        const was = !li.hidden;
        li.hidden = !show;
        li.classList.remove('is-back');
        if (show && !still) { li.style.setProperty('--n', String(n++)); void li.offsetWidth; li.classList.add('is-back'); }
        if (show && !was) li.classList.add('is-back');
      });
      list.dispatchEvent(new Event('scroll'));
    }));
  });

  // Menu with prices ([data-sf-menu] → the dishes it names): one menu (Lunch, Dinner…) at a time. A
  // dish that names no menu always shows; a part with nothing left hides. Without script all shows.
  $$('[data-sf-menu]').forEach((bar) => {
    const board = document.getElementById(bar.dataset.sfMenu);
    if (!board) return;
    const buttons = $$('button[data-menu]', bar);
    buttons.forEach((b) => b.addEventListener('click', () => {
      const menu = b.dataset.menu;
      buttons.forEach((x) => { const on = x === b; x.classList.toggle('is-on', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); });
      $$('[data-menu-part]', board).forEach((part) => {
        const dishes = $$('.sf-dish', part);
        dishes.forEach((d) => { d.hidden = !!menu && !!d.dataset.menus && !d.dataset.menus.split(' ').includes(menu); });
        part.hidden = dishes.every((d) => d.hidden);
        part.classList.add('is-in');
      });
      if (!still) { board.classList.remove('is-turning'); void board.offsetWidth; board.classList.add('is-turning'); }
    }));
  });

  // Project index ([data-sf-index]): the pointed project's picture floats beside the pointer.
  if (!editing && window.matchMedia('(hover: hover) and (min-width: 990px)').matches) {
    $$('[data-sf-index] .sf-index__item').forEach((item) => {
      const pic = item.querySelector('.sf-index__pic');
      if (!pic) return;
      item.addEventListener('pointermove', (e) => {
        const r = item.getBoundingClientRect();
        const w = pic.offsetWidth;
        item.style.setProperty('--px', Math.max(0, Math.min(r.width - w, e.clientX - r.left + 28)) + 'px');
        item.style.setProperty('--py', (e.clientY - r.top) + 'px');
      });
      item.addEventListener('pointerleave', () => { item.style.removeProperty('--px'); item.style.removeProperty('--py'); });
    });
  }

  // Lightbox ([data-sf-lightbox]: gallery links to their largest picture): full screen, one at a
  // time, with arrows, swipe, ←/→, Esc and the caption; focus stays inside and returns to the
  // picture that opened it. Pictures hidden by a category button are skipped. Not in the editor.
  if (!editing && $$('[data-sf-lightbox]').length) {
    const icon = (d) => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + d + '"/></svg>';
    const box = document.createElement('div');
    box.className = 'sf-lb';
    box.hidden = true;
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    box.setAttribute('aria-label', 'Picture viewer');
    box.innerHTML = '<p class="sf-lb__count" aria-live="polite"></p>'
      + '<button type="button" class="sf-lb__close" aria-label="Close">' + icon('M6 6l12 12M18 6L6 18') + '</button>'
      + '<button type="button" class="sf-lb__prev" aria-label="Previous picture">' + icon('M15 5l-7 7 7 7') + '</button>'
      + '<figure class="sf-lb__fig"><img alt=""><figcaption></figcaption></figure>'
      + '<button type="button" class="sf-lb__next" aria-label="Next picture">' + icon('M9 5l7 7-7 7') + '</button>';
    document.body.appendChild(box);
    const img = box.querySelector('img');
    const cap = box.querySelector('figcaption');
    const count = box.querySelector('.sf-lb__count');
    const prev = box.querySelector('.sf-lb__prev');
    const next = box.querySelector('.sf-lb__next');
    let links = [];
    let at = 0;
    let opener = null;
    const show = (i) => {
      at = (i + links.length) % links.length;
      const a = links[at];
      const inner = a.querySelector('img');
      img.classList.add('is-loading');
      const done = () => img.classList.remove('is-loading');
      img.onload = done;
      img.onerror = done;
      img.src = a.getAttribute('href');
      img.alt = inner ? inner.alt : '';
      cap.textContent = a.dataset.caption || '';
      cap.hidden = !cap.textContent;
      count.textContent = (at + 1) + ' / ' + links.length;
      const solo = links.length < 2;
      prev.hidden = solo;
      next.hidden = solo;
      // The next picture loads while this one is looked at.
      if (!solo) { const pre = new Image(); pre.src = links[(at + 1) % links.length].getAttribute('href'); }
    };
    const close = () => {
      box.classList.remove('is-open');
      document.documentElement.classList.remove('sf-lb-open');
      setTimeout(() => { box.hidden = true; img.removeAttribute('src'); }, still ? 0 : 250);
      if (opener && opener.isConnected) opener.focus();
    };
    const open = (list, a) => {
      links = $$('.sf-gallery__open', list).filter((x) => !x.closest('li[hidden]'));
      opener = a;
      box.hidden = false;
      document.documentElement.classList.add('sf-lb-open');
      show(Math.max(0, links.indexOf(a)));
      requestAnimationFrame(() => box.classList.add('is-open'));
      box.querySelector('.sf-lb__close').focus();
    };
    $$('[data-sf-lightbox]').forEach((list) => list.addEventListener('click', (e) => {
      const a = e.target.closest('.sf-gallery__open');
      if (!a || e.metaKey || e.ctrlKey || e.shiftKey) return;
      // A carousel slide that is not in the middle comes to the middle first.
      const slide = a.closest('.sf-carousel__slide');
      if (slide && !slide.classList.contains('is-active')) return;
      e.preventDefault();
      open(list, a);
    }));
    box.querySelector('.sf-lb__close').addEventListener('click', close);
    prev.addEventListener('click', () => show(at - 1));
    next.addEventListener('click', () => show(at + 1));
    box.addEventListener('click', (e) => { if (e.target === box) close(); });
    box.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') { e.preventDefault(); close(); }
      else if (e.key === 'ArrowLeft' && links.length > 1) show(at - 1);
      else if (e.key === 'ArrowRight' && links.length > 1) show(at + 1);
      else if (e.key === 'Tab') {
        const focusable = $$('button', box).filter((b) => !b.hidden);
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
      }
    });
    let x0 = null;
    const fig = box.querySelector('.sf-lb__fig');
    fig.addEventListener('pointerdown', (e) => { x0 = e.clientX; });
    fig.addEventListener('pointerup', (e) => {
      if (x0 === null || links.length < 2) return;
      const dx = e.clientX - x0;
      x0 = null;
      if (Math.abs(dx) > 50) show(at + (dx < 0 ? 1 : -1));
    });
  }

  // Floating note ([data-sf-note], announcement "float"): slides up a moment after the page opens;
  // its close button hides it and remembers that for this message, so other pages skip it.
  $$('[data-sf-note]').forEach((note) => {
    const key = 'sf-note-' + note.dataset.sfNote;
    let closed = false;
    try { closed = !editing && localStorage.getItem(key) === '1'; } catch (e) { /* private mode */ }
    if (closed) { note.hidden = true; return; }
    if (!editing && !still) { note.classList.add('is-waiting'); setTimeout(() => note.classList.remove('is-waiting'), 900); }
    const btn = note.querySelector('[data-sf-note-close]');
    if (btn) btn.addEventListener('click', () => {
      if (editing) return;
      note.classList.add('is-leaving');
      setTimeout(() => { note.hidden = true; }, still ? 0 : 300);
      try { localStorage.setItem(key, '1'); } catch (e) { /* private mode */ }
    });
  });

  // Typed suggestions ([data-sf-hints] on an empty search box): each hint is typed, held, then erased
  // and the next one follows; it stops for good once the visitor focuses or types in the box.
  if (!editing && !still) $$('[data-sf-hints]').forEach((input) => {
    let hints = [];
    try { hints = JSON.parse(input.dataset.sfHints); } catch (e) { return; }
    if (!Array.isArray(hints) || !hints.length) return;
    const base = input.placeholder;
    let stopped = false;
    let timer;
    const stop = () => { stopped = true; clearTimeout(timer); input.placeholder = base; };
    input.addEventListener('focus', stop, { once: true });
    input.addEventListener('input', stop, { once: true });
    const run = (h, n, back) => {
      if (stopped || input.value) return;
      const text = hints[h];
      input.placeholder = text.slice(0, n) || base;
      if (!back && n < text.length) timer = setTimeout(() => run(h, n + 1, false), 55);
      else if (!back) timer = setTimeout(() => run(h, n, true), 1800);
      else if (n > 0) timer = setTimeout(() => run(h, n - 1, true), 25);
      else timer = setTimeout(() => run((h + 1) % hints.length, 0, false), 350);
    };
    timer = setTimeout(() => run(0, 0, false), 1200);
  });

  // Restaurant list ([data-sf-restaurants]): cuisine buttons, the search box and the order menu filter
  // the cards in place (without script they are links and a GET form; RestaurantFilter reads the same
  // ?cuisine, ?q and ?sort). The address follows along so a filtered list can be shared or reloaded.
  $$('[data-sf-restaurants]').forEach((section) => {
    const list = section.querySelector('.sf-restaurants');
    if (!list) return;
    const cards = $$('.sf-rest', list);
    const form = section.querySelector('[data-sf-rfilter]');
    const box = section.querySelector('[data-sf-rq]');
    const order = section.querySelector('[data-sf-rsort]');
    const chips = $$('[data-sf-cuisine]', section);
    const empty = section.querySelector('[data-sf-rempty]');
    const live = section.querySelector('[data-sf-rlive]');
    const hiddenCuisine = section.querySelector('[data-sf-rcuisine]');
    let cuisine = (chips.find((c) => c.classList.contains('is-on')) || {}).dataset?.sfCuisine || '';
    let timer;

    const sync = () => {
      if (editing || !window.history.replaceState) return;
      const url = new URL(window.location.href);
      const set = (k, v) => (v ? url.searchParams.set(k, v) : url.searchParams.delete(k));
      set('cuisine', cuisine);
      set('q', box ? box.value.trim() : '');
      set('sort', order && order.value !== 'recommended' ? order.value : '');
      window.history.replaceState(window.history.state, '', url);
    };
    const sort = () => {
      if (!order) return;
      const how = order.value;
      const key = (c) => (how === 'rating' ? -parseFloat(c.dataset.rating || '0') : how === 'offers' ? (c.dataset.offer === '1' ? 0 : 1) : 0);
      cards.slice().sort((a, b) => key(a) - key(b) || (+a.dataset.order) - (+b.dataset.order)).forEach((c) => list.appendChild(c));
    };
    const apply = (announce) => {
      const words = (box ? box.value : '').toLowerCase().trim().split(/\s+/).filter(Boolean);
      let shown = 0;
      $$('.sf-rest', list).forEach((card) => {
        const ok = (!cuisine || card.dataset.cuisines.split(' ').includes(cuisine))
          && words.every((w) => card.dataset.find.includes(w));
        if (ok && card.hidden) {
          card.hidden = false;
          card.classList.add('sf-reveal', 'is-in');
          if (!still) {
            card.style.setProperty('--n', Math.min(shown, 8));
            card.classList.remove('is-back');
            void card.offsetWidth;
            card.classList.add('is-back');
          }
        } else if (!ok) {
          card.hidden = true;
        }
        if (ok) shown += 1;
      });
      if (empty) empty.hidden = shown > 0;
      if (live && announce) live.textContent = shown === 1 ? '1 restaurant' : shown + ' restaurants';
      sync();
    };

    chips.forEach((chip) => chip.addEventListener('click', (e) => {
      e.preventDefault();
      cuisine = chip.dataset.sfCuisine;
      if (hiddenCuisine) hiddenCuisine.value = cuisine;
      chips.forEach((c) => {
        const on = c === chip;
        c.classList.toggle('is-on', on);
        if (on) c.setAttribute('aria-current', 'true'); else c.removeAttribute('aria-current');
      });
      apply(true);
    }));
    if (box) box.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => apply(true), 150); });
    if (order) order.addEventListener('change', () => { sort(); apply(true); });
    if (form) form.addEventListener('submit', (e) => { e.preventDefault(); apply(true); });
    cards.forEach((card) => card.addEventListener('animationend', () => card.classList.remove('is-back')));
  });

  // Property list ([data-sf-properties]): the filter bar works on the page (without script it is a GET
  // form; PropertyFilter reads the same fields). The address follows along, so a filtered list can be
  // shared, and Back from the form page returns to it.
  $$('[data-sf-properties]').forEach((section) => {
    const form = section.querySelector('[data-sf-pfilter]');
    const list = section.querySelector('.sf-props');
    if (!form || !list) return;
    const count = section.querySelector('[data-sf-pcount]');
    const empty = section.querySelector('[data-sf-pempty]');
    const budget = form.elements.budget;
    const value = (name) => { const el = form.elements[name]; return el ? (el.value || '').trim() : ''; };
    let timer;
    // Budgets belong to a deal: with one chosen, the other's steps leave the list.
    const groups = budget ? $$('optgroup', budget) : [];
    const steps = () => {
      const deal = value('deal');
      groups.forEach((g) => { if (!deal || g.dataset.deal === deal) budget.append(g); else g.remove(); });
    };
    const apply = () => {
      const [budgetDeal, max] = value('budget').split('-');
      const deal = value('deal') || budgetDeal;
      const beds = Number(value('beds'));
      const words = value('q').toLowerCase().split(/\s+/).filter(Boolean);
      const sort = value('sort');
      const price = (c) => (c.dataset.amount === '' ? Infinity : Number(c.dataset.amount) * (sort === 'high' ? -1 : 1));
      const cards = $$('.sf-prop', list);
      cards.sort((a, b) => ((sort === 'low' || sort === 'high') && price(a) !== price(b) ? price(a) - price(b) : 0) || a.dataset.order - b.dataset.order);
      let shown = 0;
      cards.forEach((card) => {
        const d = card.dataset;
        const ok = (!deal || d.deal === deal)
          && (!beds || (beds === 4 ? Number(d.beds) >= 4 : Number(d.beds) === beds))
          && (!max || d.amount === '' || Number(d.amount) <= Number(max))
          && words.every((w) => d.find.includes(w));
        card.hidden = !ok;
        if (ok) { shown += 1; card.classList.add('is-in'); }
        list.append(card);
      });
      if (empty) empty.hidden = shown > 0;
      if (count) count.textContent = shown === 1 ? '1 property' : shown + ' properties';
      if (editing || !window.history.replaceState) return;
      const url = new URL(window.location.href);
      ['deal', 'beds', 'budget', 'q', 'sort'].forEach((name) => {
        const v = value(name);
        if (v && v !== 'recommended') url.searchParams.set(name, v); else url.searchParams.delete(name);
      });
      window.history.replaceState(window.history.state, '', url);
    };
    form.addEventListener('submit', (e) => { e.preventDefault(); apply(); });
    if (form.hasAttribute('data-sf-inert')) return;
    form.addEventListener('change', (e) => {
      if (e.target.name === 'deal' && budget) {
        if (!value('budget').startsWith(value('deal'))) budget.value = '';
        steps();
      }
      apply();
    });
    form.addEventListener('input', (e) => { if (e.target.name === 'q') { clearTimeout(timer); timer = setTimeout(apply, 150); } });
    const reset = section.querySelector('[data-sf-preset]');
    if (reset) reset.addEventListener('click', (e) => {
      e.preventDefault();
      $$('select', form).forEach((s) => { s.selectedIndex = 0; });
      $$('input[type="radio"]', form).forEach((r) => { r.checked = r.value === ''; });
      if (form.elements.q) form.elements.q.value = '';
      steps(); apply(); form.scrollIntoView({ block: 'center' });
    });
    // The address decides what shows, also when the browser brings the page back with old field values.
    const read = () => {
      const query = new URLSearchParams(window.location.search);
      const deal = query.get('deal') || (query.get('budget') || '').split('-')[0];
      const pick = $$('input[type="radio"]', form).find((r) => r.value === deal) || form.querySelector('input[type="radio"]');
      if (pick) pick.checked = true;
      ['beds', 'budget', 'sort'].forEach((name) => {
        const el = form.elements[name];
        if (!el) return;
        groups.forEach((g) => budget.append(g));
        const at = Array.from(el.options).findIndex((o) => o.value === (query.get(name) || ''));
        el.selectedIndex = Math.max(0, at);
      });
      if (form.elements.q) form.elements.q.value = query.get('q') || '';
      steps(); apply();
    };
    if (editing) steps(); else window.addEventListener('pageshow', read);
  });

  // A form opened from a button about one thing (?about=): go to the form, and let the visitor drop it.
  $$('[data-sf-about-off]').forEach((off) => {
    off.hidden = false;
    off.addEventListener('click', () => {
      const next = off.closest('form').querySelector('input:not([type="hidden"]):not([name="website"]), select');
      off.closest('[data-sf-about]').remove();
      if (next) next.focus();
    });
  });
  const asked = document.querySelector('[data-sf-asked]');
  if (asked && !editing && !window.location.hash && asked.getBoundingClientRect().top > window.innerHeight * 0.5) asked.closest('section').scrollIntoView({ behavior: 'instant' });

  // App banner ([class sf-appbanner]): its picture rises in once the banner is seen, then floats.
  const banners = $$('.sf-appbanner');
  if (banners.length) {
    if (editing || still || !('IntersectionObserver' in window)) banners.forEach((b) => b.classList.add('is-seen'));
    else {
      const seen = new IntersectionObserver((entries) => entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-seen');
        seen.unobserve(entry.target);
      }), { threshold: 0.25 });
      banners.forEach((b) => seen.observe(b));
    }
  }

  // Counting figures ([data-sf-count]): "4,10,000+" counts up from 0 once it is seen, keeping its
  // grouping (Indian or international) and the words around the number. The real figure is in the
  // page; script only animates it.
  if (!editing && !still && 'IntersectionObserver' in window) {
    const counters = $$('[data-sf-count]');
    const format = (n, sample, indian) => {
      if (!sample.includes(',')) return String(n);
      return n.toLocaleString(indian ? 'en-IN' : 'en-US');
    };
    const countIo = new IntersectionObserver((entries) => entries.forEach((entry) => {
      if (!entry.isIntersecting) return;
      countIo.unobserve(entry.target);
      const el = entry.target;
      const full = el.dataset.sfCount;
      const match = full.match(/^(\D*)([\d,]*\d)(.*)$/);
      if (!match) return;
      const [, before, digits, after] = match;
      const target = Number(digits.replace(/,/g, ''));
      if (!Number.isFinite(target) || target < 10) return;
      const indian = /^\d{1,2}(,\d{2})*,\d{3}$/.test(digits) && digits.split(',').length > 2;
      const start = performance.now();
      const span = 1400;
      const tick = (now) => {
        const t = Math.min(1, (now - start) / span);
        const eased = 1 - Math.pow(1 - t, 3);
        el.textContent = before + format(Math.round(target * eased), digits, indian) + after;
        if (t < 1) requestAnimationFrame(tick); else el.textContent = full;
      };
      requestAnimationFrame(tick);
    }), { threshold: 0.6 });
    counters.forEach((el) => countIo.observe(el));
  }

  // Offer countdown ([data-sf-countdown]): ticks every second; a weekly or daily offer starts its next
  // round when one ends (data-repeat), a set date shows the "ended" line. Still in the editor.
  if (!editing) $$('[data-sf-countdown]').forEach((clock) => {
    let end = Number(clock.dataset.end) * 1000;
    const repeat = Number(clock.dataset.repeat) * 1000;
    const nums = $$('[data-unit]', clock);
    if (!end || nums.length !== 4) return;
    let last = [];
    const tick = () => {
      let left = end - Date.now();
      if (left <= 0 && repeat > 0) { while (end <= Date.now()) end += repeat; left = end - Date.now(); }
      if (left <= 0) {
        clearInterval(timer);
        const done = document.createElement('p');
        done.className = 'sf-deal__ended';
        done.textContent = clock.dataset.ended || '';
        clock.replaceWith(done);
        return;
      }
      const s = Math.floor(left / 1000);
      const parts = [Math.floor(s / 86400), Math.floor((s % 86400) / 3600), Math.floor((s % 3600) / 60), s % 60];
      nums.forEach((el, i) => {
        const text = String(parts[i]).padStart(2, '0');
        if (el.textContent === text) return;
        el.textContent = text;
        if (last.length && !still) { el.classList.remove('is-tick'); void el.offsetWidth; el.classList.add('is-tick'); }
      });
      last = parts;
    };
    const timer = setInterval(tick, 1000);
    tick();
  });

  // Store bar header (data-sf-shrink): the top row tightens once the visitor scrolls.
  const shrink = document.querySelector('.sf-header[data-sf-shrink]');
  if (shrink && !editing) onScroll(() => shrink.classList.toggle('is-scrolled', window.scrollY > 40));

  // Back to top ([data-sf-to-top]): shows after a screen of scrolling and glides up.
  const toTop = document.querySelector('[data-sf-to-top]');
  if (toTop) {
    if (!editing) onScroll(() => toTop.classList.toggle('is-shown', window.scrollY > window.innerHeight * 0.8));
    else toTop.classList.add('is-shown');
    toTop.addEventListener('click', (e) => {
      e.preventDefault();
      window.scrollTo({ top: 0, behavior: still ? 'auto' : 'smooth' });
      const main = document.getElementById('main');
      if (main) { main.setAttribute('tabindex', '-1'); main.focus({ preventScroll: true }); }
    });
  }
})();
