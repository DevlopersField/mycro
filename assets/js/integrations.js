/* Integrations: panels that open below their row, questions in place, refresh of Pages, progress of past-lead imports. */
(function () {
  'use strict';
  var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* Delete, disconnect and replace ask below the button. Nothing is sent before the second press. */
  window.addEventListener('submit', function (e) {
    var form = e.target, text = form.dataset && form.dataset.ask;
    if (!text || form.dataset.sure) { return; }
    e.preventDefault(); e.stopImmediatePropagation();
    var old = document.querySelector('.int-ask');
    if (old) { old.remove(); }
    var row = form.closest('.btn-row') || form, box = document.createElement('div');
    box.className = 'int-ask'; box.setAttribute('role', 'group'); box.setAttribute('aria-label', 'Please confirm');
    var p = document.createElement('p'), yes = document.createElement('button'), no = document.createElement('button');
    p.textContent = text;
    yes.type = no.type = 'button'; yes.className = 'btn btn-small btn-danger'; no.className = 'btn btn-ghost btn-small';
    yes.textContent = form.dataset.askOk; no.textContent = 'Cancel';
    yes.onclick = function () { form.dataset.sure = '1'; yes.disabled = true; if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); } };
    no.onclick = function () { box.remove(); var b = form.querySelector('button'); if (b) { b.focus(); } };
    box.append(p, yes, no); row.after(box); yes.focus({ preventScroll: true }); box.scrollIntoView({ block: 'nearest', behavior: calm ? 'auto' : 'smooth' });
  }, true);
  window.mycrmAskReady = true;

  var hub = document.querySelector('.int-hub');
  if (!hub) { return; }
  var openKey = '', openView = 'do', opener = null;
  function panel(key) { return document.getElementById('int-panel-' + key); }
  function address(key, view) { return location.pathname + (key ? '?panel=' + encodeURIComponent(key) + (view === 'info' ? '&view=info' : '') : ''); }
  function mark(key, on) { hub.querySelectorAll('[data-panel="' + key + '"]').forEach(function (a) { a.setAttribute('aria-expanded', on && a.dataset.view === openView ? 'true' : 'false'); }); }
  function hide() {
    if (!openKey) { return; }
    panel(openKey).hidden = true; mark(openKey, false); openKey = '';
    if (opener) { opener.focus({ preventScroll: true }); opener = null; }
  }
  function toRow(key, quick) {
    var row = panel(key).previousElementSibling;
    row.scrollIntoView({ block: 'start', behavior: quick || calm ? 'auto' : 'smooth' });
  }
  /* view: "do" = Connect or Manage, "info" = the steps */
  function show(key, view, quick) {
    var row = panel(key).previousElementSibling, top = row.getBoundingClientRect().top;
    if (openKey && openKey !== key) { panel(openKey).hidden = true; mark(openKey, false); }
    openKey = key; openView = view === 'info' ? 'info' : 'do';
    panel(key).querySelectorAll('[data-side]').forEach(function (s) { s.hidden = s.dataset.side !== openView; });
    panel(key).hidden = false; mark(key, true);
    window.scrollBy(0, row.getBoundingClientRect().top - top); // a panel that closed above must not move the row
    toRow(key, quick);
    if (key === 'meta' && openView === 'do') { work(); }
  }
  function close() {
    // Our own history entry goes away, and popstate closes the panel.
    if (history.state && history.state.intPanel) { history.back(); } else { hide(); history.replaceState(history.state, '', address('')); }
  }

  if ('scrollRestoration' in history) { history.scrollRestoration = 'manual'; }
  hub.addEventListener('click', function (e) {
    if (e.ctrlKey || e.metaKey || e.shiftKey) { return; }
    var a = e.target.closest('[data-panel],[data-panel-close]');
    if (!a) { return; }
    e.preventDefault();
    if (a.hasAttribute('data-panel-close') || (a.dataset.panel === openKey && a.dataset.view === openView)) { close(); return; }
    var key = a.dataset.panel, view = a.dataset.view, state = { intPanel: key, view: view };
    if (openKey && history.state && history.state.intPanel) { history.replaceState(state, '', address(key, view)); } else { history.pushState(state, '', address(key, view)); }
    show(key, view); opener = a.closest('.int-row') ? a : panel(key).previousElementSibling.querySelector('.btn'); panel(key).focus({ preventScroll: true });
  });
  hub.addEventListener('keydown', function (e) { // the links act as buttons
    if (e.key === ' ' && e.target.matches('[data-panel],[data-panel-close]')) { e.preventDefault(); e.target.click(); }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape' || !openKey || e.defaultPrevented || document.querySelector('dialog[open]')) { return; }
    var ask = document.querySelector('.int-ask');
    if (ask) { ask.remove(); return; }
    close();
  });
  window.addEventListener('popstate', function (e) {
    var key = e.state && e.state.intPanel;
    if (key && panel(key)) { show(key, e.state.view); } else { hide(); }
  });

  function post(box, data) {
    var body = new URLSearchParams(data);
    body.set('_wpnonce', box.dataset.nonce);
    return fetch(box.dataset.url, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .then(function (r) { if (!r.success) { throw new Error('refused'); } return r.data; });
  }

  /* Runs once, when the Facebook panel is open for the first time. */
  var working = false;
  function work() {
    if (working) { return; }
    working = true;
    /* Pages not read for ten minutes are read again. */
    var pages = document.getElementById('meta-pages');
    if (pages && pages.dataset.refresh) {
      var busy = pages.querySelector('.int-busy'); busy.hidden = false;
      pages.dataset.refresh.split(',').reduce(function (chain, id) {
        return chain.then(function () { return post(pages, { action: 'mycrms_meta_refresh', page_id: id }); });
      }, Promise.resolve()).then(function () { return fetch(address('meta'), { credentials: 'same-origin' }); }).then(function (r) { return r.text(); }).then(function (html) {
        var fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('meta-pages');
        fresh.querySelectorAll('details[id]').forEach(function (d) {
          var mine = document.getElementById(d.id);
          if (!mine) { return; }
          if (mine.contains(document.activeElement) || mine.querySelector('.int-ask')) { mine.querySelector('.int-line').textContent = d.querySelector('.int-line').textContent; return; }
          d.open = mine.open; mine.replaceWith(document.importNode(d, true));
        });
        pages.querySelector('.int-line').textContent = fresh.querySelector('.int-line').textContent;
        busy.remove();
      }).catch(function () { busy.textContent = 'Could not update the Pages now. Reload to try again.'; });
    }

    var box = document.querySelector('.int-progress');
    if (!box) { return; }
    var bar = box.querySelector('progress'), text = box.querySelector('[role="status"]'), misses = 0;
    var step = function () {
      post(box, { action: 'mycrms_meta_import', job: box.dataset.job }).then(function (d) {
        misses = 0;
        if (d.wait) { setTimeout(step, 4000); return; }
        bar.value = d.percent;
        text.textContent = d.found + ' found · ' + d.imported + ' imported · ' + d.duplicates + ' duplicates · ' + d.failed + ' failed' + (d.error ? '. ' + d.error : '');
        if (d.status === 'running') { setTimeout(step, d.error ? 4000 : 250); } else { location.replace(address('meta') + '&open=import'); }
      }).catch(function () {
        misses++;
        if (misses < 4) { setTimeout(step, 5000); } else { text.textContent = 'The connection was lost. The import goes on in the background. Reload to see it.'; }
      });
    };
    step();
  }

  /* Opened by the address: show the message inside the panel, and let Back close the panel first. */
  var asked = new URLSearchParams(location.search), first = asked.get('panel') || '', side = asked.get('view') || 'do';
  if (first && panel(first)) {
    var toast = document.querySelector('.toast');
    if (toast) { toast.classList.add('int-toast'); panel(first).querySelector('.int-panel-head').after(toast); }
    if (!(history.state && history.state.intPanel)) {
      var here = location.href;
      history.replaceState(history.state, '', address(''));
      history.pushState({ intPanel: first, view: side }, '', here);
    }
    show(first, side, true);
    var part = document.getElementById('meta-' + asked.get('open'));
    if (part) { part.scrollIntoView({ block: 'start' }); }
  }
})();
