(() => {
    'use strict';
    const reader = document.querySelector('[data-lesson-reader]');
    if (!reader) return;
    const outline = document.getElementById('lesson-outline');
    const toggle = document.querySelector('[data-outline-toggle]');
    const read = (store, key) => { try { return window[store].getItem(key); } catch (_) { return null; } };
    const write = (store, key, value) => { try { window[store].setItem(key, value); } catch (_) {} };
    const setOutline = visible => {
        outline.hidden = !visible;
        reader.classList.toggle('is-outline-hidden', !visible);
        toggle.setAttribute('aria-expanded', String(visible));
        toggle.textContent = visible ? 'Hide outline' : 'Show outline';
    };
    const preference = read('localStorage', 'downstream:lesson-outline');
    setOutline(preference === null ? !window.matchMedia('(max-width: 800px)').matches : preference === 'true');
    toggle.hidden = false;
    toggle.addEventListener('click', () => {
        setOutline(outline.hidden);
        write('localStorage', 'downstream:lesson-outline', String(!outline.hidden));
    });
    // Store only the scroll position of this section, scoped to the reader/child.
    const key = 'downstream:reading:' + reader.dataset.readingKey;
    window.addEventListener('pagehide', () => write('sessionStorage', key, String(window.scrollY)));
    window.addEventListener('pageshow', event => {
        if (event.persisted) return; // The browser restored its own history snapshot.
        const saved = read('sessionStorage', key);
        if (saved !== null && Number.isFinite(Number(saved))) {
            requestAnimationFrame(() => window.scrollTo(0, Math.max(0, Number(saved))));
        }
    });
})();
