(function (window, document) {
  'use strict';

  function initialize() {
    var stack = document.querySelector('[data-hmdia-notices]');
    if (!stack || stack.hasAttribute('data-ready')) return;
    var owner = stack.closest('.sav-admin-wrap');
    var navigation = owner ? owner.querySelector('.sav-tabs') : null;
    if (!navigation) return;
    stack.setAttribute('data-ready', '1');

    var panel = owner.querySelector('[data-tools-settings-panel="diagnostics"]');

    function bindNotice(notice) {
      var closeButton = notice.querySelector('button');
      var error = notice.querySelector('[data-hmdia-cache-notice-error]');
      var action = 'hmdia_registration_dismiss_cache_notice';
      if (notice.hasAttribute('data-hmdia-login-notice')) action = 'hmdia_registration_dismiss_login_notice';
      if (notice.hasAttribute('data-hmdia-2fa-notice')) action = 'hmdia_registration_dismiss_2fa_notice';

      async function dismiss() {
        if (closeButton.disabled || notice.hidden) return;
        var hadFocus = notice.contains(document.activeElement);
        closeButton.disabled = true;
        notice.setAttribute('aria-busy', 'true');
        error.hidden = true;
        var body = new FormData();
        body.append('action', action);
        body.append('nonce', notice.getAttribute('data-nonce'));
        var controller = new AbortController();
        var timer = window.setTimeout(function () { controller.abort(); }, 15000);
        try {
          var response = await window.fetch(stack.getAttribute('data-ajax-url'), {
            method: 'POST',
            credentials: 'same-origin',
            signal: controller.signal,
            body: body
          });
          if (!response.ok || !(await response.json()).success) throw new Error('dismiss');
          notice.hidden = true;
        } catch (failure) {
          error.textContent = stack.getAttribute('data-dismiss-error');
          error.hidden = false;
        } finally {
          window.clearTimeout(timer);
          closeButton.disabled = false;
          notice.removeAttribute('aria-busy');
          if (hadFocus && (document.activeElement === document.body || notice.contains(document.activeElement))) {
            var next = stack.querySelector('aside:not([hidden]) button') || navigation.querySelector('[data-tab].active');
            if (next) (notice.hidden ? next : closeButton).focus();
          }
        }
      }

      closeButton.addEventListener('click', dismiss);
      notice.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
          event.preventDefault();
          event.stopPropagation();
          dismiss();
        }
      });
    }
    stack.querySelectorAll('aside:not([data-hmdia-public-copy])').forEach(bindNotice);

    function openGuidance(event) {
      var tools = navigation.querySelector('[data-tab="tools"]');
      var diagnostics = owner.querySelector('[data-tools-settings-tab="diagnostics"]');
      if (!tools || !diagnostics || !panel || tools.disabled || diagnostics.disabled) return;
      tools.click();
      diagnostics.click();
      if (panel.hidden) return;
      event.preventDefault();
      try { window.history.replaceState(null, '', '#tools-diagnostics'); } catch (ignore) {}
      var check = event.currentTarget.hasAttribute('data-hmdia-2fa-notice-guidance') ? 'external_2fa' : 'login_url';
      var heading = panel.querySelector('[data-hmdia-check="' + check + '"]') || panel.querySelector('h2, h3') || diagnostics;
      if (!heading.hasAttribute('tabindex')) heading.setAttribute('tabindex', '-1');
      heading.focus();
      heading.scrollIntoView({ block: 'center' });
    }
    stack.querySelectorAll('[data-hmdia-login-notice-guidance], [data-hmdia-2fa-notice-guidance]').forEach(function (link) { link.addEventListener('click', openGuidance); });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
  else initialize();
})(window, document);
