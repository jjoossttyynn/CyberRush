/* Navigation clavier / gamepad léger : éléments .navigable */
(function () {
  'use strict';

  function navigableList() {
    return Array.prototype.slice.call(document.querySelectorAll('.navigable')).filter(function (el) {
      if (el.disabled) return false;
      var st = window.getComputedStyle(el);
      if (st.display === 'none' || st.visibility === 'hidden') return false;
      return true;
    });
  }

  var idx = -1;

  function applyFocus() {
    var list = navigableList();
    if (!list.length) return;
    if (idx < 0) idx = 0;
    if (idx >= list.length) idx = list.length - 1;
    list.forEach(function (n) { n.classList.remove('focused'); });
    var el = list[idx];
    el.classList.add('focused');
    if (typeof el.focus === 'function') {
      try { el.focus({ preventScroll: true }); } catch (e) {
        try { el.focus(); } catch (e2) {}
      }
    }
  }

  document.addEventListener('keydown', function (e) {
    if (e.altKey || e.ctrlKey || e.metaKey) return;
    var list = navigableList();
    if (!list.length) return;
    var key = e.key;
    if (key === 'ArrowRight' || key === 'ArrowDown') {
      e.preventDefault();
      idx = idx < 0 ? 0 : (idx + 1) % list.length;
      applyFocus();
    } else if (key === 'ArrowLeft' || key === 'ArrowUp') {
      e.preventDefault();
      idx = idx < 0 ? list.length - 1 : (idx - 1 + list.length) % list.length;
      applyFocus();
    } else if (key === 'Enter' && idx >= 0 && idx < list.length) {
      var el = list[idx];
      if (el && (el.tagName === 'A' || el.tagName === 'BUTTON' || el.tagName === 'INPUT' || el.tagName === 'SELECT')) {
        e.preventDefault();
        el.click();
      }
    }
  });
})();
