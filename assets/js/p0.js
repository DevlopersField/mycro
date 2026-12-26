/* Confirm dialog, inline field errors and timezone hints. */
(function () {
  'use strict';
  var data = window.MYCRM_P0 || { errors: {}, tz: '' };
  var dialog, titleEl, textEl, okBtn, pending = null;

  function el(tag, cls, text) {
    var node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text) node.textContent = text;
    return node;
  }

  function buildDialog() {
    dialog = el('dialog', 'stage-dialog confirm-dialog');
    dialog.setAttribute('aria-labelledby', 'confirm-title');
    dialog.setAttribute('aria-describedby', 'confirm-text');
    titleEl = el('h2'); titleEl.id = 'confirm-title';
    textEl = el('p'); textEl.id = 'confirm-text';
    var actions = el('div', 'form-actions');
    var cancel = el('button', 'btn btn-ghost', 'Cancel');
    cancel.type = 'button';
    cancel.autofocus = true;
    okBtn = el('button', 'btn btn-danger');
    okBtn.type = 'button';
    cancel.addEventListener('click', function () { dialog.close(); });
    okBtn.addEventListener('click', function () {
      var job = pending;
      dialog.close();
      if (!job) return;
      job.form.dataset.confirmed = '1';
      if (job.submitter) job.form.requestSubmit(job.submitter); else job.form.requestSubmit();
    });
    dialog.addEventListener('close', function () {
      var job = pending;
      pending = null;
      if (job && job.focus && job.focus.focus) job.focus.focus();
    });
    actions.appendChild(cancel);
    actions.appendChild(okBtn);
    dialog.appendChild(titleEl);
    dialog.appendChild(textEl);
    dialog.appendChild(actions);
    document.body.appendChild(dialog);
  }

  // Lead page and lead form: ask before a lead is newly moved to Rejected or Booked.
  function guardStage(form) {
    var action = form.querySelector('input[name="action"]');
    if (!action || (action.value !== 'mycrms_stage_change' && action.value !== 'mycrms_save_lead')) return;
    var select = form.querySelector('select[name="stage"]');
    if (!select) return;
    var option = select.options[select.selectedIndex];
    // A redisplayed form preselects the rejected input, so compare with the saved stage where the form has it.
    var current = form.getAttribute('data-current');
    if (!option || (current === null ? option.defaultSelected : option.value === current) || (option.value !== 'rejected' && option.value !== 'booked')) {
      form.removeAttribute('data-confirm');
      return;
    }
    form.setAttribute('data-confirm', 'Move this lead to ' + option.text + '? Pending follow-ups will be cancelled.');
    form.setAttribute('data-confirm-title', 'Confirm stage change');
    form.setAttribute('data-confirm-ok', option.text);
  }

  // Capture phase: runs before the loading-spinner handler on the form, so a cancelled action stays clickable.
  document.addEventListener('submit', function (e) {
    var form = e.target;
    guardStage(form);
    // Leads bulk bar: only some of its buttons need a confirmation, so it is taken from the button pressed.
    if (form.id === 'bulk-form') {
      ['data-confirm', 'data-confirm-title', 'data-confirm-ok'].forEach(function (a) {
        if (e.submitter && e.submitter.hasAttribute(a)) form.setAttribute(a, e.submitter.getAttribute(a));
        else form.removeAttribute(a);
      });
      // Nothing ticked: let the page show its own message instead of asking to confirm.
      if (!form.querySelector('.lead-check:checked')) return;
    }
    if (!form.hasAttribute('data-confirm')) return;
    if (form.dataset.confirmed === '1') { delete form.dataset.confirmed; return; }
    e.preventDefault();
    e.stopPropagation();
    if (!dialog) buildDialog();
    titleEl.textContent = form.getAttribute('data-confirm-title') || 'Please confirm';
    textEl.textContent = form.getAttribute('data-confirm');
    okBtn.textContent = form.getAttribute('data-confirm-ok') || 'Confirm';
    pending = { form: form, submitter: e.submitter, focus: document.activeElement };
    dialog.showModal();
  }, true);
  window.mycrmConfirmReady = true;

  var first = null;
  // Lead page forms share field names, so look only inside the form that was submitted.
  var scope = data.form ? 'form[data-form="' + data.form.replace(/["\\]/g, '') + '"]' : 'form.form-grid';
  Object.keys(data.errors || {}).forEach(function (name) {
    var field = document.querySelector(scope + ' [name="' + name.replace(/["\\]/g, '') + '"]');
    if (!field) return;
    var error = data.errors[name];
    var note = el('span', 'field-error', typeof error === 'string' ? error : error.message);
    note.id = 'error-' + name;
    if (error.url) {
      var link = el('a', '', error.link || 'Open');
      link.href = error.url;
      note.appendChild(document.createTextNode(' '));
      note.appendChild(link);
    }
    field.insertAdjacentElement('afterend', note);
    field.setAttribute('aria-invalid', 'true');
    field.setAttribute('aria-describedby', note.id);
    field.addEventListener('input', function clear() {
      field.removeAttribute('aria-invalid');
      field.removeAttribute('aria-describedby');
      note.remove();
      field.removeEventListener('input', clear);
    });
    // Open any collapsed section around the field so the error is visible.
    for (var box = field.closest('details'); box; box = box.parentElement.closest('details')) box.open = true;
    if (!first) first = field;
  });
  if (first) first.focus();

  if (data.tz) {
    document.querySelectorAll('input[type="datetime-local"]').forEach(function (input) {
      input.insertAdjacentElement('afterend', el('span', 'tz-hint', 'Time zone: ' + data.tz));
    });
  }
})();
