(function () {
  'use strict';

  var root = document.documentElement;
  root.classList.add('sav-settings-restoring');

  function reveal() {
    root.classList.remove('sav-settings-restoring');
  }

  function ready() {
    // Core and Pro restore their tabs in DOMContentLoaded handlers. Wait for
    // those handlers and the preview layout callbacks before revealing them.
    if (window.requestAnimationFrame) {
      window.requestAnimationFrame(function () {
        window.requestAnimationFrame(reveal);
      });
    } else {
      window.setTimeout(reveal, 0);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', ready);
  } else {
    ready();
  }
  // A cached page already has its selected panels and must remain accessible.
  window.addEventListener('pageshow', function (event) {
    if (event.persisted) reveal();
  });
})();
