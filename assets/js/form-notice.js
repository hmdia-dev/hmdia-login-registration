(function (window, document) {
  'use strict';

  // Independent of form handlers so a blocked handler can still be explained.
  function watch(form) {
    var fallback = form.querySelector('.hmdia-form-noscript-notice');
    if (fallback) fallback.hidden = true;
    var notice = form.querySelector('[data-hmdia-form-script-notice]');
    if (!notice || !notice.hidden || notice.getAttribute('data-hmdia-form-notice-watched') === '1') return;
    notice.setAttribute('data-hmdia-form-notice-watched', '1');
    if (form.getAttribute('data-hmdia-form-ready') === '1') return;
    window.setTimeout(function () {
      notice.removeAttribute('data-hmdia-form-notice-watched');
      if (document.documentElement.contains(form) && form.contains(notice) && form.getAttribute('data-hmdia-form-ready') !== '1') notice.hidden = false;
    }, 8000);
  }

  function scan(node) {
    if (!node || (node.nodeType !== 1 && node.nodeType !== 9)) return;
    var parent = node;
    while (parent && parent.nodeType === 1) {
      if (parent.nodeName === 'FORM' && parent.hasAttribute('data-hmdia-form-guard')) {
        watch(parent);
        break;
      }
      parent = parent.parentNode;
    }
    var forms = node.querySelectorAll('form[data-hmdia-form-guard]');
    for (var index = 0; index < forms.length; index += 1) watch(forms[index]);
  }

  scan(document);
  document.addEventListener('DOMContentLoaded', function () { scan(document); });
  if (window.MutationObserver && document.documentElement) {
    var observer = new window.MutationObserver(function (changes) {
      for (var index = 0; index < changes.length; index += 1) {
        for (var added = 0; added < changes[index].addedNodes.length; added += 1) scan(changes[index].addedNodes[added]);
      }
    });
    observer.observe(document.documentElement, {childList: true, subtree: true});
  }
})(window, document);
