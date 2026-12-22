(function (window, document) {
  'use strict';

  function initialize() {
    var stack = document.querySelector('[data-hmdia-notices]');
    if (!stack || stack.hasAttribute('data-ready')) return;
    var owner = stack.closest('.sav-admin-wrap');
    var navigation = owner ? owner.querySelector('.sav-tabs') : null;
    if (!navigation) return;
    stack.setAttribute('data-ready', '1');
    document.body.insertBefore(stack, document.body.firstChild);

    var guidance = stack.querySelectorAll('[data-hmdia-login-notice-guidance], [data-hmdia-2fa-notice-guidance]');
    var panel = owner.querySelector('[data-tools-settings-panel="diagnostics"]');
    var viewingGuidance = false;
    var frame = null;

    function visible(element) {
      if (!element || element.hidden || element.getAttribute('aria-hidden') === 'true') return false;
      var style = window.getComputedStyle(element);
      return style.display !== 'none' && style.visibility !== 'hidden' && element.getClientRects().length > 0;
    }

    function blocked() {
      if (owner.hasAttribute('inert') || owner.getAttribute('aria-hidden') === 'true' || owner.classList.contains('sav-wizard-background')) return true;
      var overlays = document.querySelectorAll('[data-sav-setup-wizard], [aria-modal="true"]');
      for (var index = 0; index < overlays.length; index += 1) {
        if (!stack.contains(overlays[index]) && visible(overlays[index])) return true;
      }
      return false;
    }

    function position() {
      var margin = 12;
      var viewport = window.visualViewport;
      var viewportLeft = viewport ? viewport.offsetLeft : 0;
      var viewportTop = viewport ? viewport.offsetTop : 0;
      var viewportWidth = viewport ? viewport.width : document.documentElement.clientWidth;
      var viewportHeight = viewport ? viewport.height : window.innerHeight;
      var nav = navigation.getBoundingClientRect();
      var bar = document.getElementById('wpadminbar');
      var barBottom = visible(bar) ? Math.max(viewportTop, bar.getBoundingClientRect().bottom) : viewportTop;
      var minimumTop = Math.max(viewportTop + margin, barBottom + margin);
      var preferredTop = Math.max(minimumTop, nav.bottom + margin);
      var width = Math.max(0, Math.min(viewportWidth - margin * 2, viewportWidth <= 782 ? 360 : 430));
      var direction = window.getComputedStyle(owner).direction;
      if (stack.getAttribute('dir') !== direction) stack.setAttribute('dir', direction);
      var left = direction === 'rtl' ? nav.left : nav.right - width;
      left = Math.max(viewportLeft + margin, Math.min(left, viewportLeft + viewportWidth - width - margin));
      var top = Math.min(preferredTop, Math.max(minimumTop, viewportTop + viewportHeight - margin - 80));
      stack.style.width = width + 'px';
      stack.style.left = left + 'px';
      stack.style.top = top + 'px';
      stack.style.maxHeight = Math.max(40, viewportTop + viewportHeight - top - margin) + 'px';
    }

    function synchronize() {
      frame = null;
      if (viewingGuidance && !visible(panel)) viewingGuidance = false;
      if (viewingGuidance || !stack.querySelector('aside:not([hidden])') || !document.documentElement.contains(owner) || blocked()) {
        stack.hidden = true;
        return;
      }
      position();
      stack.hidden = false;
    }

    function schedule() {
      if (frame !== null) return;
      frame = window.requestAnimationFrame(synchronize);
    }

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
          schedule();
        } catch (failure) {
          error.textContent = stack.getAttribute('data-dismiss-error');
          error.hidden = false;
        } finally {
          window.clearTimeout(timer);
          closeButton.disabled = false;
          notice.removeAttribute('aria-busy');
          if (hadFocus && !stack.hidden && (document.activeElement === document.body || notice.contains(document.activeElement))) {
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
    stack.querySelectorAll('aside').forEach(bindNotice);

    function openGuidance(event) {
      var tools = navigation.querySelector('[data-tab="tools"]');
      var diagnostics = owner.querySelector('[data-tools-settings-tab="diagnostics"]');
      if (!tools || !diagnostics || !panel || tools.disabled || diagnostics.disabled) return;
      tools.click();
      diagnostics.click();
      if (!visible(panel)) return;
      event.preventDefault();
      viewingGuidance = true;
      stack.hidden = true;
      try { window.history.replaceState(null, '', '#tools-diagnostics'); } catch (ignore) {}
      var check = event.currentTarget.hasAttribute('data-hmdia-2fa-notice-guidance') ? 'external_2fa' : 'login_url';
      var heading = panel.querySelector('[data-hmdia-check="' + check + '"]') || panel.querySelector('h2, h3') || diagnostics;
      if (!heading.hasAttribute('tabindex')) heading.setAttribute('tabindex', '-1');
      heading.focus();
      heading.scrollIntoView({ block: 'center' });
    }
    guidance.forEach(function (link) { link.addEventListener('click', openGuidance); });

    window.addEventListener('resize', schedule);
    window.addEventListener('scroll', schedule, true);
    window.addEventListener('pageshow', schedule);
    if (window.visualViewport) {
      window.visualViewport.addEventListener('resize', schedule);
      window.visualViewport.addEventListener('scroll', schedule);
    }
    if (window.MutationObserver) {
      new window.MutationObserver(function (mutations) {
        for (var index = 0; index < mutations.length; index += 1) {
          if (!stack.contains(mutations[index].target)) {
            schedule();
            return;
          }
        }
      }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden', 'aria-hidden', 'aria-modal', 'class', 'inert', 'open', 'style'] });
    }
    schedule();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
  else initialize();
})(window, document);
