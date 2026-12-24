(() => {
    'use strict';
    const root = document.querySelector('[data-widget]'); if (!root) return;
    const parentOrigin = root.dataset.origin, deployment = location.pathname.split('/').pop();
    const form = document.querySelector('[data-question-form]'), panel = document.querySelector('[data-consent-panel]');
    const consent = document.querySelector('[data-consent]'), start = document.querySelector('[data-start]'), reset = document.querySelector('[data-reset]');
    const status = document.querySelector('[data-status]'), messages = document.querySelector('#messages');
    let ready = false, busy = false, token = null, pending = null;
    const lock = value => { busy = value; form.querySelectorAll('button, textarea').forEach(e => e.disabled = value); start.disabled = value || !ready || !consent.checked; reset.disabled = value; };
    const close = () => window.parent.postMessage({ type: 'studio-chat-close', deployment }, parentOrigin);
    document.querySelector('[data-close]').addEventListener('click', close);
    window.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
    window.addEventListener('message', e => {
        if (e.source !== window.parent || e.origin !== parentOrigin || e.data?.type !== 'studio-chat-init' || e.data.deployment !== deployment) return;
        ready = true; status.textContent = 'Agree above to start chatting.'; lock(false);
    });
    consent.addEventListener('change', () => lock(busy));
    async function post(url, body, bearer) {
        const headers = { 'Content-Type': 'application/json', Accept: 'application/json' }; if (bearer) headers.Authorization = 'Bearer ' + bearer;
        const response = await fetch(url, { method: 'POST', credentials: 'omit', cache: 'no-store', headers, body: JSON.stringify(body) });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            if ([409, 410, 422, 429].includes(response.status)) pending = null;
            if ([401, 403, 404].includes(response.status)) { token = null; form.hidden = true; panel.hidden = false; }
            throw new Error(data.message || 'Chat is unavailable. Please try again later.');
        }
        return data;
    }
    start.addEventListener('click', async () => {
        if (!ready || busy || !consent.checked) return;
        lock(true); status.textContent = 'Starting a visitor session…';
        try { const data = await post(root.dataset.sessionUrl, { origin: parentOrigin, consent: true }); token = data.token; pending = null; panel.hidden = true; form.hidden = false; status.textContent = 'Ask about this business. Each question is independent.'; }
        catch (error) { status.textContent = error.message; }
        finally { lock(false); if (token) form.elements.question.focus(); }
    });
    form.elements.question.addEventListener('input', () => { if (!busy) pending = null; });
    form.addEventListener('submit', async event => {
        event.preventDefault(); if (busy || !token || !form.reportValidity()) return;
        const question = form.elements.question.value.trim(); if (!question) return;
        pending ??= { question, request_id: crypto.randomUUID() }; lock(true); status.textContent = 'Checking published information…';
        try {
            const answer = await post(root.dataset.messageUrl, pending, token);
            const group = document.createElement('article'), q = document.createElement('p'), a = document.createElement('p');
            q.className = 'bubble visitor'; q.textContent = question; a.className = 'bubble'; a.textContent = answer.answer; group.append(q, a);
            for (const citation of answer.citations || []) {
                const details = document.createElement('details'), title = document.createElement('summary'), quote = document.createElement('blockquote');
                title.textContent = citation.title; quote.textContent = citation.quote; details.append(title, quote); group.append(details);
            }
            messages.append(group); while (messages.children.length > 20) messages.firstElementChild.remove();
            messages.scrollTop = messages.scrollHeight; form.reset(); pending = null; status.textContent = 'Answer ready. Check the sources for supporting information.';
        } catch (error) { status.textContent = error.message; }
        finally { lock(false); if (token) form.elements.question.focus(); }
    });
    reset.addEventListener('click', () => {
        if (busy) return;
        token = null; pending = null; messages.replaceChildren(); form.reset(); consent.checked = false; form.hidden = true; panel.hidden = false;
        status.textContent = 'Visible messages cleared. Agree to start a new session.'; lock(false);
    });
})();
