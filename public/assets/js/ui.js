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

  // Header pop-ups (notification panel and account menu) share the top bar, so on small screens they
  // would overlap: keep only one open, and close the notification panel on an outside click or Escape
  // the same way the account menu already closes.
  var POPUPS = 'details.notification-bell, details.profile-menu';
  document.addEventListener('toggle', function (event) {
    var opened = event.target;
    if (!(opened instanceof HTMLDetailsElement) || !opened.open || !opened.matches(POPUPS)) return;
    document.querySelectorAll(POPUPS).forEach(function (other) {
      if (other !== opened && other.open) other.removeAttribute('open');
    });
  }, true);
  document.addEventListener('click', function (event) {
    document.querySelectorAll('details.notification-bell[open]').forEach(function (panel) {
      if (!panel.contains(event.target)) panel.removeAttribute('open');
    });
  });
  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('details.notification-bell[open]').forEach(function (panel) {
      panel.removeAttribute('open');
      var summary = panel.querySelector('summary');
      if (summary) summary.focus();
    });
  });

  // Pages restored from the back/forward cache must not keep buttons disabled.
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('button[aria-busy="true"]').forEach(function (button) {
      button.removeAttribute('aria-busy');
      button.disabled = false;
    });
  });
})();

/*
 * Form guidance, shared by every layout.
 * 1. Marks required fields and explains the mark.
 * 2. When something is missing, a pop-up lists every open item and leads to the first one.
 * 3. Explains locked actions ([data-blocked-title] forms, [data-why] wrappers) instead of doing nothing.
 * 4. Keeps typed text: after a failed submission, and as a draft on long forms ([data-autosave]).
 */
(function () {
  var FIELDS = 'input, select, textarea';
  var dialog;

  function clean(text) { return (text || '').replace(/\*/g, '').replace(/\s+/g, ' ').trim(); }

  function labelText(field) {
    if (field.dataset.label) return field.dataset.label;
    if (field.type === 'radio' || field.type === 'checkbox') {
      var legend = field.closest('fieldset') && field.closest('fieldset').querySelector('legend');
      if (legend && field.type === 'radio') return clean(legend.textContent);
    }
    var label = (field.labels && field.labels[0]) || null;
    if (label) {
      var copy = label.cloneNode(true);
      copy.querySelectorAll('.hint, small, ' + FIELDS).forEach(function (node) { node.remove(); });
      if (clean(copy.textContent)) return clean(copy.textContent);
    }
    var group = field.closest('fieldset');
    return clean(field.getAttribute('aria-label') || (group && group.querySelector('legend') ? group.querySelector('legend').textContent : '')
      || field.placeholder || (field.name || 'This field').replace(/[_\[\]]+/g, ' '));
  }

  /* options: title, text, items[], href, action, onClose */
  function explain(options) {
    if (!dialog) {
      dialog = document.createElement('dialog');
      dialog.className = 'guide-dialog';
      dialog.setAttribute('aria-labelledby', 'guide-dialog-title');
      document.body.appendChild(dialog);
      dialog.addEventListener('click', function (event) { if (event.target === dialog) dialog.close(); });
    }
    if (dialog.open) dialog.close();
    dialog.replaceChildren();
    var title = document.createElement('h2'); title.id = 'guide-dialog-title'; title.textContent = options.title; dialog.appendChild(title);
    if (options.text) { var text = document.createElement('p'); text.textContent = options.text; dialog.appendChild(text); }
    if (options.items && options.items.length) {
      var list = document.createElement('ul');
      options.items.forEach(function (item) { var row = document.createElement('li'); row.textContent = item.charAt(0).toUpperCase() + item.slice(1); list.appendChild(row); });
      dialog.appendChild(list);
    }
    var actions = document.createElement('div'); actions.className = 'guide-dialog__actions';
    var close = document.createElement('button'); close.type = 'button'; close.className = options.href ? 'btn btn-outline' : 'btn btn-blue'; close.textContent = options.href ? 'Close' : (options.action || 'OK');
    close.addEventListener('click', function () { dialog.close(); }); actions.appendChild(close);
    if (options.href) {
      var link = document.createElement('a'); link.className = 'btn btn-blue'; link.href = options.href; link.textContent = options.action || 'Continue';
      link.addEventListener('click', function () { dialog.close(); }); actions.appendChild(link);
    }
    dialog.appendChild(actions);
    dialog.onclose = options.onClose || null;
    dialog.showModal();
    actions.lastElementChild.focus();
  }

  function fieldProblem(field) {
    var name = labelText(field);
    if (!field.validity.valueMissing) return name + ': ' + field.validationMessage;
    if (field.type === 'file') return name + ': choose a file';
    return name;
  }

  function focusField(field) {
    for (var parent = field.closest('details'); parent; parent = parent.parentElement && parent.parentElement.closest('details')) parent.open = true;
    field.scrollIntoView({ block: 'center', behavior: 'smooth' });
    field.focus({ preventScroll: true });
  }

  // The browser reports each invalid field separately; collect them into one message.
  var invalid = [];
  document.addEventListener('invalid', function (event) {
    var field = event.target;
    if (!field.form || field.form.method.toLowerCase() === 'get') return;
    event.preventDefault();
    if (!invalid.length) window.setTimeout(report, 0);
    invalid.push(field);
  }, true);

  function report() {
    var fields = invalid; invalid = [];
    var items = [];
    fields.forEach(function (field) {
      field.setAttribute('aria-invalid', 'true');
      var item = fieldProblem(field);
      if (items.indexOf(item) === -1) items.push(item);
    });
    emptyGroups(fields[0].form).forEach(function (group) { items.push(group.dataset.requiredGroup); });
    explain({
      title: items.length === 1 ? 'One more thing is needed' : items.length + ' things are still needed',
      text: 'This cannot be saved or sent until the following is completed. Everything you already entered is kept.',
      items: items, action: 'Show me', onClose: function () { focusField(fields[0]); }
    });
  }
  document.addEventListener('input', function (event) { if (event.target.removeAttribute) event.target.removeAttribute('aria-invalid'); });

  // Checkbox lists where at least one choice is needed: <div data-required-group="Name" data-group-fallback="id of a field that also counts">.
  function emptyGroups(form) {
    return Array.prototype.filter.call(form.querySelectorAll('[data-required-group]'), function (group) {
      var other = group.dataset.groupFallback && document.getElementById(group.dataset.groupFallback);
      return !group.querySelector('input:checked') && !(other && other.value.trim());
    });
  }

  document.addEventListener('click', function (event) {
    if (!event.target.closest) return;
    var button = event.target.closest('button, input[type="submit"]');
    var form = button && button.type === 'submit' ? button.form : null;
    if (form && form.dataset.blockedTitle && !button.hasAttribute('data-skip-block')) {
      event.preventDefault(); event.stopImmediatePropagation();
      explain({ title: form.dataset.blockedTitle, text: form.dataset.blockedText, items: JSON.parse(form.dataset.blockedItems || '[]'), href: form.dataset.blockedHref, action: form.dataset.blockedAction });
      return;
    }
    if (form && !button.formNoValidate && form.checkValidity === HTMLFormElement.prototype.checkValidity) {
      var groups = emptyGroups(form);
      if (groups.length && !form.querySelector(':invalid:not(fieldset)')) {
        event.preventDefault(); event.stopImmediatePropagation();
        explain({ title: 'One more thing is needed', text: 'Select at least one option. Everything you already entered is kept.', items: groups.map(function (group) { return group.dataset.requiredGroup; }), action: 'Show me', onClose: function () { var first = groups[0].querySelector('input'); if (first) focusField(first); } });
        return;
      }
    }
    // Locked buttons let the click through (see interface.css), so the reason can be shown.
    var locked = event.target.closest('[data-why], [data-why-from]');
    if (!locked) return;
    var off = Array.prototype.find.call(locked.querySelectorAll('button:disabled:not([aria-busy])'), function (item) {
      var box = item.getBoundingClientRect();
      return event.clientX >= box.left && event.clientX <= box.right && event.clientY >= box.top && event.clientY <= box.bottom;
    });
    if (!off) return;
    var source = locked.dataset.whyFrom && document.querySelector(locked.dataset.whyFrom);
    explain({ title: 'Not available yet', text: locked.dataset.why || (source ? source.textContent.trim() : 'Complete the steps above first.') });
  }, true);

  // Tell people about files that are too large before they wait for the upload.
  document.addEventListener('change', function (event) {
    var field = event.target;
    if (field.type !== 'file' || !field.dataset.maxMb || !field.files.length) return;
    if (field.files[0].size > Number(field.dataset.maxMb) * 1048576) {
      var name = field.files[0].name; field.value = '';
      explain({ title: 'This file is too large', text: '“' + name + '” is larger than ' + field.dataset.maxMb + ' MB. Choose a smaller file.' });
    }
  });

  // ---- required marks
  function markRequired() {
    document.querySelectorAll('form').forEach(function (form) {
      if (form.method.toLowerCase() === 'get') return;
      var marked = 0;
      var labels = [];
      form.querySelectorAll('input[required], select[required], textarea[required]').forEach(function (field) {
        var label = field.type === 'radio' ? (field.closest('fieldset') && field.closest('fieldset').querySelector('legend')) : (field.labels && field.labels[0]);
        if (label && labels.indexOf(label) === -1) labels.push(label);
      });
      form.querySelectorAll('[data-required-group]').forEach(function (group) {
        var label = group.getAttribute('aria-labelledby') && document.getElementById(group.getAttribute('aria-labelledby'));
        if (label) labels.push(label);
      });
      labels.forEach(function (label) {
        marked += 1;
        if (label.textContent.indexOf('*') !== -1 || label.matches('.sr-only, .visually-hidden') || label.closest('.document-item__file')) return;
        var mark = document.createElement('span'); mark.className = 'required-mark'; mark.setAttribute('aria-hidden', 'true'); mark.textContent = ' *';
        var hint = label.querySelector('.hint, small');
        if (hint) label.insertBefore(mark, hint); else label.appendChild(mark);
      });
      if (marked > 2 && !form.dataset.requiredNote && form.querySelector('.required-mark')) {
        form.dataset.requiredNote = '1';
        var note = document.createElement('p'); note.className = 'required-note'; note.textContent = 'Fields marked * are required.';
        form.insertBefore(note, form.firstElementChild);
      }
    });
  }

  // ---- keep typed text
  var PREFIX = 'ls-form:';
  // Drafts belong to one account, so another person signing in on the same computer never sees them.
  function owner() { var meta = document.querySelector('meta[name="draft-owner"]'); return meta ? meta.content : ''; }
  function storeKey(form) { return PREFIX + owner() + '|' + location.pathname + '|' + (new URL(form.getAttribute('action') || location.href, location.href)).pathname; }
  function keepable(form) {
    return Array.prototype.filter.call(form.elements, function (field) {
      return field.name && field.name !== '_token' && !field.hidden && ['hidden', 'password', 'file', 'submit', 'button'].indexOf(field.type) === -1 ;
    });
  }
  function save(form, submitted) {
    var values = keepable(form).map(function (field) {
      return { n: field.name, v: field.value, c: field.type === 'checkbox' || field.type === 'radio' ? field.checked : null };
    });
    try { sessionStorage.setItem(storeKey(form), JSON.stringify({ t: Date.now(), submitted: submitted, values: values })); } catch (e) { /* storage unavailable */ }
  }
  function forget(match) {
    try { Object.keys(sessionStorage).forEach(function (key) { if (key.indexOf(PREFIX) === 0 && (!match || match(key))) sessionStorage.removeItem(key); }); } catch (e) { /* ignore */ }
  }
  function restore() {
    var failed = !!document.querySelector('.site-feedback--error, .field-error');
    document.querySelectorAll('form').forEach(function (form) {
      if (form.method.toLowerCase() === 'get') return;
      var key = storeKey(form); var draft;
      try { draft = JSON.parse(sessionStorage.getItem(key) || 'null'); } catch (e) { draft = null; }
      if (!draft) return;
      // A submission that came back without an error was accepted, so the saved copy is no longer needed.
      if (draft.submitted && !failed) { sessionStorage.removeItem(key); return; }
      if (!draft.submitted && !form.hasAttribute('data-autosave')) return;
      var fields = keepable(form); var changed = 0; var used = [];
      draft.values.forEach(function (entry) {
        var field = fields.find(function (item) { return used.indexOf(item) === -1 && item.name === entry.n && (entry.c === null || item.value === entry.v); });
        if (!field) return;
        used.push(field);
        if (entry.c !== null ? field.checked === entry.c : field.value === entry.v) return;
        if (entry.c !== null) field.checked = entry.c; else field.value = entry.v;
        if (entry.c === null && field.value !== entry.v) return;
        field.dispatchEvent(new Event('change', { bubbles: true }));
        changed += 1;
      });
      if (!changed || draft.submitted) return;
      var note = document.createElement('p'); note.className = 'draft-note'; note.setAttribute('role', 'status');
      note.appendChild(document.createTextNode('We restored what you typed earlier. '));
      var undo = document.createElement('button'); undo.type = 'button'; undo.textContent = 'Start again';
      undo.addEventListener('click', function () { sessionStorage.removeItem(key); location.reload(); });
      note.appendChild(undo); form.insertBefore(note, form.firstElementChild);
    });
    // Accepted submissions that led to another page.
    if (!failed) forget(function (key) { try { return JSON.parse(sessionStorage.getItem(key)).submitted; } catch (e) { return true; } });
  }
  document.addEventListener('input', function (event) {
    var form = event.target.form;
    if (form && form.hasAttribute('data-autosave')) save(form, false);
  });
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.method.toLowerCase() === 'get') return;
    // Nothing typed may outlive the account that typed it on a shared computer.
    if (/\/logout$/.test(form.action)) { forget(); return; }
    save(form, true);
  });

  function start() { restore(); markRequired(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  // Rows added by a page script (children, qualifications) get their marks too.
  document.addEventListener('focusin', function (event) { if (event.target.form && event.target.required) markRequired(); });
})();
