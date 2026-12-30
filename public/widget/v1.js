(function () {
    'use strict';
    const script = document.currentScript;
    const id = script?.dataset.chatbot;
    if (!id || !/^[0-9a-f-]{36}$/i.test(id) || !/^https?:$/.test(location.protocol)) return;
    if (document.querySelector('[data-studio-chat="' + id + '"]')) return;
    const base = new URL(script.src);
    const memory = 'studio-chat-active:' + id;
    const remembered = () => { try { return localStorage.getItem(memory) === '1'; } catch (_) { return false; } };
    const remember = (on) => { try { on ? localStorage.setItem(memory, '1') : localStorage.removeItem(memory); } catch (_) { } };
    const host = document.createElement('div'); host.dataset.studioChat = id;
    const shadow = host.attachShadow({ mode: 'closed' });
    const launcher = document.createElement('button');
    const label = document.createElement('span'); label.textContent = 'Chat with us';
    const badge = document.createElement('span');
    badge.style.cssText = 'margin-left:8px;min-width:22px;padding:1px 7px;border-radius:999px;background:#fff;color:#172b36;font:700 13px/20px system-ui;display:none;';
    const showBadge = (on) => { badge.style.display = on ? 'inline-block' : 'none'; };
    launcher.append(label, badge);
    launcher.type = 'button'; launcher.setAttribute('aria-expanded', 'false');
    // Used until, or instead of, the chatbot's own settings.
    let left = script.dataset.position === 'left', words = 'Chat with us';
    function dress(accent, on) {
        launcher.style.cssText = 'position:fixed;bottom:var(--studio-chat-bottom,20px);' + (left ? 'left' : 'right') + ':20px;z-index:2147483000;border:0;border-radius:999px;background:' + accent + ';color:' + on + ';padding:15px 22px;font:600 16px system-ui;cursor:pointer;box-shadow:0 4px 20px #0003;max-width:calc(100vw - 40px);';
        label.textContent = open ? 'Close chat' : words;
    }
    let frame, open = false, loaded = false;
    const page = () => location.origin + location.pathname;
    const send = (data) => frame && loaded && frame.contentWindow.postMessage(Object.assign({ deployment: id }, data), base.origin);
    function place() {
        const phone = window.matchMedia('(max-width: 480px)').matches;
        frame.style.cssText = phone
            ? 'position:fixed;inset:0;z-index:2147483001;width:100%;height:100%;border:0;background:white;'
            : 'position:fixed;bottom:calc(var(--studio-chat-bottom,20px) + 60px);' + (left ? 'left' : 'right') + ':12px;z-index:2147483001;width:380px;max-width:calc(100vw - 24px);height:640px;max-height:calc(100dvh - 92px);border:1px solid #d7e0e7;border-radius:18px;background:white;box-shadow:0 12px 50px #0003;';
        frame.hidden = !open;
    }
    function load(visible) {
        frame = document.createElement('iframe'); frame.title = 'Website chat'; frame.referrerPolicy = 'no-referrer';
        // Popups only so links in replies can open the business's pages in a new tab.
        frame.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox');
        frame.src = new URL('/widget/' + id + '?origin=' + encodeURIComponent(location.origin), base.origin).href;
        frame.addEventListener('load', () => { loaded = true; send({ type: 'studio-chat-init', page: page(), visible: open }); });
        place(); shadow.append(frame);
    }
    function show(next) {
        open = next;
        if (!frame) load(open);
        place();
        launcher.setAttribute('aria-expanded', String(open));
        label.textContent = open ? 'Close chat' : words;
        launcher.hidden = open && window.matchMedia('(max-width: 480px)').matches;
        send({ type: 'studio-chat-visibility', open });
        if (open) { showBadge(false); frame.focus(); } else launcher.focus();
    }
    launcher.addEventListener('click', () => show(!open));
    window.addEventListener('message', function (event) {
        if (!frame || event.origin !== base.origin || event.source !== frame.contentWindow || !event.data || event.data.deployment !== id) return;
        if (event.data.type === 'studio-chat-close') show(false);
        if (event.data.type === 'studio-chat-state') {
            remember(!!event.data.active);
            const n = Number(event.data.unread) || 0;
            badge.textContent = n > 9 ? '9+' : String(n); showBadge(!open && n > 0);
        }
    });
    window.addEventListener('resize', () => frame && place());
    // The button follows the chatbot's settings, so changing them needs no new script. A paused chatbot shows nothing.
    async function look() {
        try {
            const url = new URL('/widget/' + id + '/launcher', base.origin); url.searchParams.set('origin', location.origin);
            const response = await fetch(url, { credentials: 'omit', signal: AbortSignal.timeout(6000) });
            if (response.status === 404) return false;
            return response.ok ? await response.json() : null;
        } catch (_) { return null; } // Slow, or blocked by this website's security rules: show the plain button.
    }
    (document.body || document.documentElement).append(host); // Marks this chatbot as present, so a second copy of the script stops.
    look().then((found) => {
        if (found === false) return;
        const colour = (v, or) => /^#[0-9a-f]{6}$/.test(v || '') ? v : or;
        if (found) { left = found.position === 'left'; words = String(found.label || words).slice(0, 40); }
        dress(colour(found?.accent, '#075b50'), colour(found?.on, '#ffffff'));
        shadow.append(launcher);
        // A chat in progress loads hidden, so new replies show as a number on the bubble.
        if (remembered()) load(false);
        window.SiteChat = window.SiteChat || { open: () => show(true), close: () => show(false) };
    });
})();
