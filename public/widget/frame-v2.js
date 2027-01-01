(() => {
    'use strict';
    const root = document.querySelector('[data-widget]'); if (!root) return;
    const parentOrigin = root.dataset.origin, deployment = location.pathname.split('/').pop();
    const $ = s => document.querySelector(s);
    const form = $('[data-question-form]'), panel = $('[data-consent-panel]'), consent = $('[data-consent]'), start = $('[data-start]');
    const status = $('[data-status]'), messages = $('#messages'), typing = $('[data-typing]'), quick = $('[data-quick]');
    const details = $('[data-details]'), person = $('[data-person]'), forget = $('[data-forget]');
    const teams = $('[data-teams]'), teamList = $('[data-team-list]'), away = $('[data-away]'), book = $('[data-book]');
    const key = 'studio-chat:' + deployment;
    // Storage can be blocked in a third-party frame; the chat then lasts for this page only.
    const store = { get() { try { return localStorage.getItem(key); } catch (_) { return null; } }, set(v) { try { v ? localStorage.setItem(key, v) : localStorage.removeItem(key); } catch (_) { } } };
    // Colours come from the settings. Set from here because this page allows no inline styles.
    for (const [name, value] of [['--accent', root.dataset.accent], ['--on-accent', root.dataset.on], ['--accent-text', root.dataset.accentText], ['--soft', root.dataset.soft]]) {
        if (/^#[0-9a-f]{6}$/.test(value || '')) document.documentElement.style.setProperty(name, value);
    }
    let ready = false, token = store.get(), last = 0, timer = null, visible = true, page = null, sending = null, unread = 0, wrote = false, state = null;

    // Focus must never shift the whole frame, or the header would scroll out of sight.
    const pin = () => { if (document.scrollingElement) document.scrollingElement.scrollTop = 0; };
    window.addEventListener('scroll', pin); document.addEventListener('focusin', () => requestAnimationFrame(pin));
    const tell = data => window.parent.postMessage(Object.assign({ deployment }, data), parentOrigin);
    const close = () => tell({ type: 'studio-chat-close' });
    $('[data-close]').addEventListener('click', close);
    window.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });

    async function post(url, body) {
        const headers = { 'Content-Type': 'application/json', Accept: 'application/json' }; if (token) headers.Authorization = 'Bearer ' + token;
        const sent = token;
        const response = await fetch(url, { method: 'POST', credentials: 'omit', cache: 'no-store', headers, body: JSON.stringify(body || {}) });
        const data = await response.json().catch(() => ({}));
        if (response.status === 401 && sent && sent === token) { reset('This chat has ended. You can start a new one.'); }
        if (!response.ok) throw Object.assign(new Error(data.message || 'Chat is unavailable. Please try again later.'), { status: response.status });
        return data;
    }

    // Messages are always text. Only https links become clickable.
    function linked(text) {
        const out = document.createDocumentFragment();
        for (const part of text.split(/(https:\/\/[^\s<>"']+)/g)) {
            if (!/^https:\/\//.test(part)) { if (part) out.append(part); continue; }
            const url = part.replace(/[.,!?;:)\]]+$/, ''), rest = part.slice(url.length);
            const a = document.createElement('a'); a.href = url; a.textContent = url; a.target = '_blank'; a.rel = 'noopener noreferrer nofollow';
            out.append(a); if (rest) out.append(rest);
        }
        return out;
    }

    function render(m) {
        const group = document.createElement('article'); group.className = 'msg msg--' + m.role;
        if (m.role === 'ai' || m.role === 'agent') { const who = document.createElement('small'); who.textContent = m.author || 'AI assistant'; group.append(who); }
        const p = document.createElement('p'); p.className = 'bubble' + (m.role === 'visitor' ? ' visitor' : '') + (m.role === 'system' ? ' note' : ''); p.append(linked(m.text)); group.append(p);
        if (m.action === 'booking') { const b = document.createElement('button'); b.type = 'button'; b.className = 'action'; b.dataset.booking = '1'; b.textContent = 'Choose a time'; group.append(b); }
        for (const s of m.sources || []) {
            const d = document.createElement('details'), t = document.createElement('summary'), q = document.createElement('blockquote');
            t.textContent = 'Source: ' + s.title; q.textContent = s.quote; d.append(t, q); group.append(d);
        }
        messages.append(group);
    }

    function apply(next) {
        state = next;
        let fresh = false;
        for (const m of next.messages) {
            if (m.id <= last) continue;
            render(m); last = m.id; fresh = true;
            if (m.role === 'visitor') wrote = true; else if (!visible) unread++;
        }
        // The reply while it is being written. Read aloud only once, when it is finished.
        let draft = messages.querySelector('[data-draft]');
        if (next.draft && next.typing && !fresh) {
            const low = messages.scrollHeight - messages.scrollTop - messages.clientHeight < 60;
            if (!draft) { draft = document.createElement('article'); draft.className = 'msg msg--ai'; draft.dataset.draft = ''; draft.setAttribute('aria-hidden', 'true'); const p = document.createElement('p'); p.className = 'bubble'; draft.append(p); messages.append(draft); }
            draft.firstChild.textContent = next.draft;
            if (low) messages.scrollTop = messages.scrollHeight;
        } else if (draft) draft.remove();
        typing.hidden = !next.typing || !!next.draft;
        quick.hidden = wrote;
        person.hidden = next.mode !== 'ai' || next.person === false;
        book.hidden = !next.booking;
        if (next.mode !== 'ai') teams.hidden = true;
        away.hidden = !next.away;
        if (next.away) away.textContent = 'Our team is away. We reply ' + next.away + '.';
        const d = next.details, opened = details.hidden && d.needed;
        details.hidden = !d.needed;
        if (d.needed) {
            for (const label of details.querySelectorAll('[data-field]')) {
                const ask = d.fields[label.dataset.field]; label.hidden = !ask;
                label.querySelector('input, select').required = ask === 'required';
                label.querySelector('[data-optional]').hidden = ask === 'required';
            }
            details.querySelector('[data-skip]').hidden = d.blocking;
        }
        form.querySelectorAll('textarea, button').forEach(e => e.disabled = d.blocking);
        // Last, because the questions above take room from the messages: the newest one stays in view.
        if (fresh || opened) messages.scrollTop = messages.scrollHeight;
        if (next.status === 'closed') status.textContent = 'This chat is closed. Write to open it again.';
        else if (next.mode === 'human' && next.status === 'open') status.textContent = 'A person from the team will reply here.';
        else if (next.typing) status.textContent = 'The assistant is writing…';
        else if (!sending) status.textContent = '';
        tell({ type: 'studio-chat-state', active: true, unread });
    }

    function schedule(ms) {
        clearTimeout(timer);
        if (!token) return;
        timer = setTimeout(poll, ms ?? (visible ? (state?.typing ? 700 : 2500) : 12000));
    }

    async function poll() {
        if (!token) return;
        try { apply(await post(root.dataset.urlPoll, { after: last })); } catch (_) { }
        schedule();
    }

    function showChat() {
        panel.hidden = true; form.hidden = false; forget.hidden = false;
        quick.hidden = wrote; status.textContent = '';
    }

    function reset(text) {
        clearTimeout(timer); token = null; store.set(null); last = 0; wrote = false; state = null; sending = null; unread = 0;
        messages.querySelectorAll('article').forEach(a => a.remove());
        form.hidden = true; details.hidden = true; quick.hidden = true; person.hidden = true; forget.hidden = true; typing.hidden = true; teams.hidden = true; away.hidden = true; book.hidden = true;
        panel.hidden = false; consent.checked = false; start.disabled = true;
        status.textContent = text || '';
        tell({ type: 'studio-chat-state', active: false, unread: 0 });
    }

    window.addEventListener('message', e => {
        if (e.source !== window.parent || e.origin !== parentOrigin || e.data?.deployment !== deployment) return;
        if (e.data.type === 'studio-chat-init') {
            ready = true; page = typeof e.data.page === 'string' ? e.data.page.slice(0, 2000) : null; visible = e.data.visible !== false;
            if (token) { showChat(); poll(); } else { status.textContent = 'Agree above to start chatting.'; start.disabled = !consent.checked; }
        }
        if (e.data.type === 'studio-chat-visibility') {
            visible = !!e.data.open; if (visible) { unread = 0; tell({ type: 'studio-chat-state', active: !!token, unread }); form.elements.question.focus(); }
            schedule(visible ? 0 : undefined);
        }
    });

    consent.addEventListener('change', () => { start.disabled = !ready || !consent.checked; });
    start.addEventListener('click', async () => {
        if (!ready || !consent.checked) return;
        start.disabled = true; status.textContent = 'Starting the chat…';
        try { const data = await post(root.dataset.urlStart, { origin: parentOrigin, consent: true, page }); token = data.token; store.set(token); showChat(); form.elements.question.focus(); poll(); }
        catch (error) { status.textContent = error.message; start.disabled = false; }
    });

    async function send(text) {
        if (!token || !text) return;
        // The same text sent again after a failure reuses its id, so it is saved only once.
        if (!sending || sending.text !== text) sending = { text, client_id: crypto.randomUUID() };
        form.querySelector('[data-send-button]').disabled = true; status.textContent = 'Sending…';
        try { await post(root.dataset.urlSend, sending); sending = null; wrote = true; quick.hidden = true; form.reset(); status.textContent = ''; await poll(); }
        catch (error) { status.textContent = error.status === 422 ? 'Please fill in your details above first.' : error.message; }
        finally { form.querySelector('[data-send-button]').disabled = !!state?.details?.blocking; }
    }

    // The sandbox has no allow-forms, so forms are never submitted: buttons and Enter call the code directly.
    const submitMessage = () => { const text = form.elements.question.value.trim(); if (text) send(text); };
    form.addEventListener('submit', e => e.preventDefault());
    form.querySelector('[data-send-button]').addEventListener('click', submitMessage);
    form.elements.question.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); submitMessage(); } });

    // With teams to choose from, the visitor picks one first (or anyone).
    async function askPerson(team) {
        if (!token) return;
        const list = state?.teams || [];
        if (team === undefined && list.length) {
            teamList.replaceChildren(...list.map(t => { const b = document.createElement('button'); b.type = 'button'; b.dataset.team = t.id; b.textContent = t.name; return b; }));
            teams.hidden = false; teamList.querySelector('button')?.focus(); return;
        }
        teams.hidden = true;
        try { await post(root.dataset.urlPerson, team ? { team } : {}); await poll(); } catch (error) { status.textContent = error.message; }
    }
    teamList.addEventListener('click', e => { const b = e.target.closest('button[data-team]'); if (b) askPerson(b.dataset.team); });
    $('[data-team-any]').addEventListener('click', () => askPerson(null));
    person.addEventListener('click', () => askPerson());

    // The booking page opens in a new tab with the visitor's name and email filled in. The tab is opened
    // during the click, so popup blockers allow it, then sent to the single-use link.
    async function openBooking() {
        if (!token) return;
        const tab = window.open('about:blank', '_blank');
        try {
            const data = await post(root.dataset.urlBooking);
            if (tab) { tab.opener = null; tab.location.href = data.url; } else { location.assign(data.url); }
        } catch (error) { if (tab) tab.close(); status.textContent = error.message; }
    }
    book.addEventListener('click', openBooking);
    messages.addEventListener('click', e => { if (e.target.closest('button[data-booking]')) openBooking(); });
    quick.addEventListener('click', e => {
        const b = e.target.closest('button[data-quick-type]'); if (!b) return;
        if (b.dataset.quickType === 'person') askPerson(); else if (b.dataset.quickType === 'booking') openBooking(); else send(b.dataset.value || b.textContent.trim());
    });

    details.addEventListener('submit', e => e.preventDefault());
    details.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('input')) { e.preventDefault(); saveDetails(); } });
    details.querySelector('[data-save]').addEventListener('click', () => saveDetails());
    async function saveDetails() {
        if (!details.reportValidity()) return;
        const body = {}; for (const label of details.querySelectorAll('[data-field]')) if (!label.hidden) body[label.dataset.field] = label.querySelector('input, select').value.trim();
        try { await post(root.dataset.urlDetails, body); details.hidden = true; await poll(); } catch (error) { status.textContent = error.status === 422 ? 'Please check your details.' : error.message; }
    }
    details.querySelector('[data-skip]').addEventListener('click', async () => {
        try { await post(root.dataset.urlDetails, {}); details.hidden = true; await poll(); } catch (error) { status.textContent = error.message; }
    });

    // Two clicks, because a sandboxed frame cannot show a confirmation dialog.
    let armed = null;
    forget.addEventListener('click', async () => {
        if (!armed) { forget.textContent = 'Click again to delete'; armed = setTimeout(() => { armed = null; forget.textContent = 'Delete chat'; }, 4000); return; }
        clearTimeout(armed); armed = null; forget.textContent = 'Delete chat';
        try { await post(root.dataset.urlForget); reset('Your chat was deleted.'); } catch (error) { status.textContent = error.message; }
    });
})();
