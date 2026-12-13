(function () {
    'use strict';

    document.querySelectorAll('[data-support-chatbot]').forEach(function (root) {
        var panel = root.querySelector('[data-chat-panel]');
        var launcher = root.querySelector('[data-chat-open]');
        var messages = root.querySelector('[data-chat-messages]');
        var form = root.querySelector('[data-chat-form]');
        var input = root.querySelector('[data-chat-input]');
        var sendButton = root.querySelector('[data-chat-send]');
        var typing = root.querySelector('[data-chat-typing]');
        var limitedUntil = 0;
        if (!panel || !launcher || !messages || !form || !input || !sendButton || !typing) return;

        function setOpen(open, focusInput) {
            panel.hidden = !open;
            launcher.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open && focusInput) input.focus();
            if (!open) launcher.focus();
        }

        function addMessage(text, kind, sources) {
            var bubble = document.createElement('div');
            bubble.className = 'support-chatbot__message support-chatbot__message--' + kind;
            var paragraph = document.createElement('p');
            paragraph.textContent = text;
            bubble.appendChild(paragraph);

            if (Array.isArray(sources) && sources.length) {
                var sourceList = document.createElement('div');
                sourceList.className = 'support-chatbot__sources';
                sources.forEach(function (source) {
                    if (!source || typeof source.title !== 'string' || typeof source.url !== 'string') return;
                    const local = source.url.startsWith('/') && !source.url.startsWith('//') && !source.url.includes('\\');
                    let trusted = false;
                    try {
                        const url = new URL(source.url);
                        trusted = url.protocol === 'https:' && !url.username && !url.password && !url.port && ['www.cdc.gov', 'www.nichd.nih.gov', 'health.nih.gov'].includes(url.hostname);
                    } catch (_) {}
                    if (!local && !trusted) return;
                    var link = document.createElement('a');
                    link.href = source.url;
                    link.textContent = source.title;
                    sourceList.appendChild(link);
                });
                if (sourceList.childElementCount) bubble.appendChild(sourceList);
            }

            messages.appendChild(bubble);
            messages.scrollTop = messages.scrollHeight;
        }

        launcher.addEventListener('click', function () { setOpen(panel.hidden, panel.hidden); });
        root.querySelector('[data-chat-close]').addEventListener('click', function () { setOpen(false, false); });
        root.querySelector('[data-chat-minimize]').addEventListener('click', function () { setOpen(false, false); });

        input.addEventListener('input', function () {
            input.style.height = 'auto';
            input.style.height = Math.min(input.scrollHeight, 110) + 'px';
        });
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                form.requestSubmit();
            }
        });

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            var message = input.value.trim();
            if (!message || sendButton.disabled || Date.now() < limitedUntil) return;

            addMessage(message, 'user');
            input.value = '';
            input.style.height = 'auto';
            input.disabled = true;
            sendButton.disabled = true;
            typing.hidden = false;
            messages.scrollTop = messages.scrollHeight;

            var controller = new AbortController();
            var timeout = window.setTimeout(function () { controller.abort(); }, 35000);
            try {
                var token = document.querySelector('meta[name="csrf-token"]');
                var response = await fetch(root.dataset.endpoint, {
                    method: 'POST',
                    signal: controller.signal,
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': token ? token.content : ''
                    },
                    body: JSON.stringify({ message: message })
                });
                var result = await response.json().catch(function () { return {}; });
                if (response.status === 429) {
                    var retry = Number(result.retry_after || response.headers.get('Retry-After') || 60);
                    limitedUntil = Date.now() + Math.max(1, Number.isFinite(retry) ? retry : 60) * 1000;
                }
                if (!response.ok) throw new Error(typeof result.message === 'string' ? result.message : 'Support Buddy is unavailable right now. Please try again later.');
                addMessage(typeof result.message === 'string' ? result.message : 'I could not prepare a reply just now. Please try again.', 'buddy', result.sources);
            } catch (error) {
                addMessage((error.name === 'AbortError' ? 'The request timed out. Please try again shortly.' : error.message) || 'Support Buddy is unavailable right now. Please try again later.', 'error');
            } finally {
                window.clearTimeout(timeout);
                typing.hidden = true;
                var delay = Math.max(0, limitedUntil - Date.now());
                if (delay > 0) {
                    window.setTimeout(function () { input.disabled = false; sendButton.disabled = false; }, delay);
                } else {
                    input.disabled = false;
                    sendButton.disabled = false;
                    input.focus();
                }
            }
        });
    });
})();
