(function () {
    'use strict';
    const script = document.currentScript;
    const id = script?.dataset.chatbot;
    if (!id || !/^[0-9a-f-]{36}$/i.test(id) || !/^https?:$/.test(location.protocol)) return;
    if (document.querySelector('[data-studio-chat="' + id + '"]')) return;
    const base = new URL(script.src);
    const host = document.createElement('div'); host.dataset.studioChat = id;
    const shadow = host.attachShadow({ mode: 'closed' });
    const launcher = document.createElement('button');
    launcher.type = 'button'; launcher.textContent = 'Chat with us'; launcher.setAttribute('aria-expanded', 'false');
    const left = script.dataset.position === 'left';
    launcher.style.cssText = 'position:fixed;bottom:20px;' + (left ? 'left' : 'right') + ':20px;z-index:2147483000;border:0;border-radius:999px;background:#075b50;color:#fff;padding:15px 22px;font:600 16px system-ui;cursor:pointer;box-shadow:0 4px 20px #0003;';
    let frame;
    function close() { if (frame) frame.hidden = true; launcher.hidden = false; launcher.textContent = 'Chat with us'; launcher.setAttribute('aria-expanded', 'false'); launcher.focus(); }
    launcher.addEventListener('click', function () {
        if (frame && !frame.hidden) { close(); return; }
        if (!frame) {
            frame = document.createElement('iframe'); frame.title = 'Website AI chatbot'; frame.referrerPolicy = 'no-referrer';
            frame.setAttribute('sandbox', 'allow-scripts allow-same-origin');
            frame.style.cssText = 'position:fixed;bottom:80px;' + (left ? 'left' : 'right') + ':12px;z-index:2147483001;width:380px;max-width:calc(100vw - 24px);height:640px;max-height:calc(100dvh - 92px);border:1px solid #d7e0e7;border-radius:18px;background:white;box-shadow:0 12px 50px #0003;';
            frame.src = new URL('/widget/' + id + '?origin=' + encodeURIComponent(location.origin), base.origin).href;
            frame.addEventListener('load', () => frame.contentWindow.postMessage({ type: 'studio-chat-init', deployment: id }, base.origin));
            shadow.append(frame);
        }
        frame.hidden = false; launcher.textContent = 'Close chat'; launcher.setAttribute('aria-expanded', 'true'); frame.focus();
    });
    window.addEventListener('message', function (event) {
        if (!frame || event.origin !== base.origin || event.source !== frame.contentWindow || !event.data || event.data.deployment !== id) return;
        if (event.data.type === 'studio-chat-close') close();
    });
    shadow.append(launcher); (document.body || document.documentElement).append(host);
})();
