/* Free times of a booking page on any website:
   <script async src="…/widget/book-v1.js" data-page="my-page"></script>
   data-type="my-meeting"   only this meeting type
   data-button="Book a time" a button in the corner instead of the times in the page; data-position="left" puts it left
   Choosing a time opens the booking page in a new tab. */
(function () {
    'use strict';
    const script = document.currentScript;
    const slug = /^[a-z0-9][a-z0-9-]{0,59}$/;
    const page = script?.dataset.page || '', type = script?.dataset.type || '';
    if (!slug.test(page) || (type && !slug.test(type)) || !/^https?:$/.test(location.protocol)) return;
    const base = new URL(script.src);
    const url = new URL('/book/' + page + (type ? '/' + type : '') + '?embed=1', base.origin).href;
    const words = (script.dataset.button || '').trim().slice(0, 40);
    const frame = document.createElement('iframe');
    frame.title = 'Book a time'; frame.src = url; frame.loading = 'lazy';
    frame.style.cssText = 'display:block;width:100%;height:560px;border:0;';
    window.addEventListener('message', (e) => {
        if (e.source !== frame.contentWindow || e.origin !== base.origin || !e.data || e.data.type !== 'studio-book-height') return;
        const height = Number(e.data.height);
        if (height > 0) frame.style.height = Math.min(6000, Math.ceil(height)) + 'px';
    });
    if (!words) {
        script.after(frame);
        return;
    }

    // A button in the corner that opens the times in a window over the page.
    const host = document.createElement('div');
    const shadow = host.attachShadow({ mode: 'closed' });
    const left = script.dataset.position === 'left';
    const colour = /^#[0-9a-f]{6}$/i.test(script.dataset.color || '') ? script.dataset.color : '#075b50';
    const light = [1, 3, 5].reduce((sum, i, n) => sum + parseInt(colour.slice(i, i + 2), 16) * [0.299, 0.587, 0.114][n], 0) > 150;
    const style = document.createElement('style');
    style.textContent = 'button{font:600 16px system-ui;cursor:pointer;border:0}button:focus-visible{outline:3px solid #2f7ddb;outline-offset:2px}'
        + '.open{position:fixed;bottom:20px;' + (left ? 'left' : 'right') + ':20px;z-index:2147482990;max-width:calc(100vw - 40px);padding:15px 22px;border-radius:999px;background:' + colour + ';color:' + (light ? '#172b36' : '#fff') + ';box-shadow:0 4px 20px #0003}'
        + 'dialog{width:min(960px,calc(100vw - 24px));max-height:calc(100dvh - 24px);padding:0;border:0;border-radius:16px;background:#fff;box-shadow:0 12px 50px #0005}dialog::backdrop{background:#0b1f2a99}'
        + '.top{position:sticky;top:0;display:flex;justify-content:flex-end;padding:8px;background:#fff}.close{min-width:44px;min-height:44px;border-radius:10px;background:#eef3f5;color:#172b36}';
    const button = document.createElement('button'); button.type = 'button'; button.className = 'open'; button.textContent = words;
    const box = document.createElement('dialog'); box.setAttribute('aria-label', words);
    const top = document.createElement('div'); top.className = 'top';
    const close = document.createElement('button'); close.type = 'button'; close.className = 'close'; close.textContent = 'Close';
    top.append(close); box.append(top);
    button.addEventListener('click', () => { if (!frame.parentNode) box.append(frame); box.showModal(); });
    close.addEventListener('click', () => box.close());
    box.addEventListener('click', (e) => { if (e.target === box) box.close(); });
    shadow.append(style, button, box);
    (document.body || document.documentElement).append(host);
})();
