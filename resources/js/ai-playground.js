const root = document.querySelector('[data-ai-playground]');
if (root) {
    const form = root.querySelector('[data-chat-form]');
    const status = root.querySelector('[data-chat-status]');
    const send = root.querySelector('[data-send]');
    const estimate = root.querySelector('[data-estimate]');
    const clear = root.querySelector('[data-clear]');
    const results = root.querySelector('[data-chat-results]');
    let quote = null;
    let requestId = null;
    let busy = false;
    const reset = () => { quote = null; requestId = null; send.hidden = true; };
    const fields = () => ({ question: form.elements.question.value.trim(), audience: form.elements.audience.value });
    const lock = (value) => {
        busy = value;
        for (const control of form.elements) control.disabled = value;
        root.setAttribute('aria-busy', String(value));
    };
    async function post(url, body) {
        const response = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
            body: JSON.stringify(body),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            if ([409, 410, 422].includes(response.status)) reset();
            throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || 'The test could not finish. Retry once the connection is available.');
        }
        return data;
    }
    form.addEventListener('input', () => {
        if (busy) return;
        reset();
        status.textContent = 'Question or access changed. Estimate again before sending.';
    });
    form.elements.audience.addEventListener('change', () => {
        results.replaceChildren(); // Do not carry private answers into visitor mode.
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || !form.reportValidity()) return;
        reset(); lock(true); status.textContent = 'Checking published sources and credit rates…';
        try {
            quote = await post(root.dataset.quoteUrl, fields());
            requestId = crypto.randomUUID();
            send.hidden = false;
            status.textContent = `${quote.source_count} matching published sources. Maximum charge: ${quote.maximum_credits} credits. Estimate valid for 5 minutes. Actual usage may be lower.`;
        } catch (error) { status.textContent = error.message; }
        finally { lock(false); }
    });
    send.addEventListener('click', async () => {
        if (busy || !quote || !form.reportValidity()) return;
        const question = fields();
        const body = { ...question, quote: quote.quote, request_id: requestId, consent: 1 };
        lock(true); status.textContent = 'Checking published knowledge and generating an answer…';
        try {
            const data = await post(root.dataset.answerUrl, body);
            root.querySelector('[data-empty]')?.remove();
            const article = document.createElement('article'); article.className = 'ai-chat-answer';
            const heading = document.createElement('h3'); heading.textContent = question.question;
            const answer = document.createElement('p'); answer.className = 'ai-chat-text'; answer.textContent = data.answer;
            const meta = document.createElement('p'); meta.className = 'hint';
            meta.textContent = `${data.audience === 'public' ? 'Visitor test' : 'Private editor test'} · ${data.credits} credits · ${data.model || 'No provider call'} · ${(data.latency_ms / 1000).toFixed(1)}s`;
            article.append(heading, answer, meta);
            for (const citation of data.citations) {
                const details = document.createElement('details');
                const title = document.createElement('summary'); title.textContent = citation.title;
                const text = document.createElement('blockquote'); text.className = 'ai-chat-text'; text.textContent = citation.quote;
                details.append(title, text); article.append(details);
            }
            results.prepend(article);
            while (results.children.length > 20) results.lastElementChild.remove();
            status.textContent = data.answered ? 'Test complete. Review the supporting quotations below.' : 'Insufficient evidence. Add or improve relevant knowledge, review it, and publish again.';
            reset();
        } catch (error) { status.textContent = error.message; }
        finally { lock(false); window.dispatchEvent(new Event('ai-balance-refresh')); }
    });
    clear.addEventListener('click', () => {
        if (busy) return;
        reset(); form.reset(); results.replaceChildren(); status.textContent = 'Session cleared. Enter another independent question.';
    });
}
