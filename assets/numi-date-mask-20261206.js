/* Independent fallback for DD.MM.YYYY text fields. */
(function () {
  'use strict';
  function isDate(el) {
    return el && el.tagName === 'INPUT' &&
      (el.type === 'text' || el.type === 'tel') &&
      (String(el.getAttribute('placeholder') || '').toUpperCase() === 'ДД.ММ.ГГГГ' ||
       el.getAttribute('autocomplete') === 'bday');
  }
  function digits(s) { return String(s || '').replace(/\D/g, ''); }
  function format(s) {
    var d = digits(s).slice(0, 8);
    return d.slice(0, 2) + (d.length > 2 ? '.' + d.slice(2, 4) : '') +
      (d.length > 4 ? '.' + d.slice(4) : '');
  }
  function caret(s, n) {
    if (!n) return 0;
    for (var i = 0, count = 0; i < s.length; i++) {
      if (/\d/.test(s.charAt(i)) && ++count === n) return i + 1;
    }
    return s.length;
  }
  function apply(el) {
    if (!isDate(el)) return false;
    var old = el.value, next = format(old);
    if (old === next || /^\d{2}\.$|^\d{2}\.\d{2}\.$/.test(old)) return false;
    var a = el.selectionStart, b = el.selectionEnd, direction = el.selectionDirection;
    el.value = next;
    if (typeof a === 'number' && typeof b === 'number' && el === document.activeElement) {
      try {
        el.setSelectionRange(a === old.length ? next.length : caret(next, digits(old.slice(0, a)).length),
          b === old.length ? next.length : caret(next, digits(old.slice(0, b)).length), direction || 'none');
      } catch (ignore) {}
    }
    return true;
  }
  function notify(el) {
    if (!apply(el)) return;
    var e = document.createEvent('Event');
    e.initEvent('input', true, false);
    el.dispatchEvent(e);
  }
  document.addEventListener('input', function (e) {
    if (!e.isComposing) apply(e.target);
  }, true);
  document.addEventListener('compositionend', function (e) { notify(e.target); }, false);
  document.addEventListener('change', function (e) { notify(e.target); }, true);
  document.addEventListener('blur', function (e) { notify(e.target); }, true);
  document.addEventListener('keyup', function (e) {
    if (!e.isComposing && e.keyCode !== 229) notify(e.target);
  }, false);
  document.addEventListener('paste', function (e) {
    var el = e.target;
    if (isDate(el)) setTimeout(function () { notify(el); }, 0);
  }, false);
}());
