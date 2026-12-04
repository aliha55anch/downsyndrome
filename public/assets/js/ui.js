/*
 * Shared page behaviour for every layout.
 * 1. Keeps the scroll position when a form, filter or pagination link reloads the same page,
 *    so users are not thrown back to the top after saving or filtering.
 * 2. Marks the submit button as busy to prevent accidental double submissions.
 */
(function () {
  var KEY = 'ls-scroll-position';

  // When the page keeps the reader's place, a success or error message printed at the top of the
  // page would be out of sight, so it is repeated briefly in a small toast.
  function showOffscreenFeedback() {
    var feedback = document.querySelector('.site-feedback');
    if (!feedback || feedback.getBoundingClientRect().bottom > 0) return;
    var toast = feedback.cloneNode(true);
    toast.classList.add('site-feedback--toast');
    toast.setAttribute('aria-hidden', 'true');
    toast.removeAttribute('role');
    document.body.appendChild(toast);
    window.setTimeout(function () { toast.classList.add('is-leaving'); }, 4500);
    window.setTimeout(function () { toast.remove(); }, 5000);
    toast.addEventListener('click', function () { toast.remove(); });
  }

  function remember() {
    try {
      sessionStorage.setItem(KEY, JSON.stringify({ path: location.pathname, y: window.scrollY, t: Date.now() }));
    } catch (e) { /* storage unavailable: keep default browser behaviour */ }
  }

  // Restore once, only on the same page and only shortly after leaving it.
  try {
    var saved = JSON.parse(sessionStorage.getItem(KEY) || 'null');
    sessionStorage.removeItem(KEY);
    if (saved && saved.path === location.pathname && Date.now() - saved.t < 20000 && !location.hash) {
      // Take over from the browser for this load only, then restore once layout and images settle.
      if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
      var restore = function () { window.scrollTo({ top: saved.y, left: 0, behavior: 'instant' }); };
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', restore); else restore();
      window.addEventListener('load', function () {
        restore();
        window.requestAnimationFrame(function () {
          restore();
          if ('scrollRestoration' in history) history.scrollRestoration = 'auto';
          showOffscreenFeedback();
        });
      });
    }
  } catch (e) { /* ignore malformed state */ }

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return;
    var action = new URL(form.getAttribute('action') || location.href, location.href);
    // POST forms usually redirect back to this page; GET forms that target this page reload it.
    if (form.method.toLowerCase() !== 'get' || action.pathname === location.pathname) remember();

    var button = event.submitter || form.querySelector('button[type="submit"], button:not([type])');
    if (button && form.method.toLowerCase() !== 'get') {
      window.setTimeout(function () { button.setAttribute('aria-busy', 'true'); button.disabled = true; }, 0);
    }
  });

  document.addEventListener('click', function (event) {
    var link = event.target.closest && event.target.closest('a[href]');
    if (!link || link.target || event.ctrlKey || event.metaKey || event.shiftKey) return;
    var url = new URL(link.href, location.href);
    if (url.origin !== location.origin || url.pathname !== location.pathname || url.hash) return;
    // Pagination and filter links that only change the query string keep the reader's place.
    if (link.closest('nav[role="navigation"], .pagination, [data-preserve-scroll]')) remember();
  });

  // Pages restored from the back/forward cache must not keep buttons disabled.
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('button[aria-busy="true"]').forEach(function (button) {
      button.removeAttribute('aria-busy');
      button.disabled = false;
    });
  });
})();
