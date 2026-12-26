/* Messages screen: put shortcodes into a text, copy them, original text. Previews are drawn by preview.js. */
(function () {
  'use strict';
  var form = document.getElementById('msg-form');
  if (!form) { return; }
  var last = null;
  form.addEventListener('focusin', function (e) { if (e.target.matches('.msg-item textarea,.msg-mail input')) { last = e.target; } });
  function set(field, value, at) {
    field.value = value; field.focus();
    if (at !== undefined) { field.setSelectionRange(at, at); }
    field.dispatchEvent(new Event('input', { bubbles: true }));
  }
  document.addEventListener('click', function (e) {
    var chip = e.target.closest('[data-insert]'), copy = e.target.closest('[data-copy-code]'), original = e.target.closest('[data-original]');
    if (chip) {
      var area = chip.closest('.msg-area'), mail = chip.closest('.msg-mail');
      var field = last && (mail || area).contains(last) ? last : area.querySelector('textarea');
      var a = field.selectionStart, b = field.selectionEnd, code = chip.dataset.insert;
      if (field !== last) { a = b = field.value.length; }
      set(field, field.value.slice(0, a) + code + field.value.slice(b), a + code.length);
    }
    if (copy) { window.mycrmCopy(copy.dataset.copyCode).then(function () { window.mycrmToast(copy.dataset.copyCode + ' copied.'); }, function () { window.mycrmToast('Copy failed. Type it by hand.', 'error'); }); }
    if (original) {
      var box = original.closest('.msg-mail') || original.closest('.msg-area');
      box.querySelectorAll('[data-default]').forEach(function (f) { set(f, f.dataset.default); });
    }
  });
  var bad = document.querySelector('.msg-item .field-error');
  if (bad) { bad.scrollIntoView({ block: 'center' }); }
})();
