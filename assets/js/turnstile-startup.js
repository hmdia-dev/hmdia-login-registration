(function () {
  'use strict';

  if (window.HMDIA_Registration_Turnstile) return;

  var selector = '[data-ui-captcha="turnstile"]';
  var observing = false;
  var scanTimer = null;
  var apiFailed = false;

  function messages() {
    return window.HMDIA_Registration_Turnstile_Settings || (window.HMDIA_Login_Frontend && window.HMDIA_Login_Frontend.strings) || {};
  }

  function status(form, message, type) {
    var el = form && form.querySelector('.ui-status, .ui-native-captcha-status');
    if (!el) return;
    // Avoid a rescan loop when an unavailable widget reports the same error again.
    if (el.textContent !== (message || '')) el.textContent = message || '';
    el.className = 'ui-status' + (type ? ' is-' + type : '');
  }

  function errorMessage(code) {
    var strings = messages();
    code = String(code || '');
    if (code.indexOf('110200') === 0) return strings.turnstileDomain || 'Cloudflare Turnstile is not authorized for this website hostname.';
    if (code.indexOf('110100') === 0 || code.indexOf('110110') === 0 || code.indexOf('400020') === 0 || code.indexOf('400070') === 0) return strings.turnstileKey || 'Cloudflare Turnstile rejected the configured site key.';
    return strings.turnstileError || 'Cloudflare Turnstile could not complete verification. Please refresh and try again.';
  }

  // A finished check only removes messages about the check itself. Sign-in errors
  // and success messages stay, because a submitted form starts a new check.
  function clearCheckMessage(form) {
    var el = form && form.querySelector('.ui-status, .ui-native-captcha-status');
    if (!el || !el.textContent) return;
    var strings = messages();
    if ([
      strings.captchaRequired || 'Please complete the security verification.',
      strings.captchaLoading || 'Security verification is still loading. Please try again.',
      strings.captchaLoadError || 'Security verification could not load. Please refresh and try again.',
      'Cloudflare Turnstile could not load. Please refresh and try again.',
      errorMessage('110200'),
      errorMessage('110100'),
      errorMessage('')
    ].indexOf(el.textContent) !== -1) status(form, '', '');
  }

  function render() {
    if (!window.turnstile || typeof window.turnstile.render !== 'function') {
      if (apiFailed) document.querySelectorAll(selector).forEach(function (el) {
        if (el.hasAttribute('data-ui-widget-id')) return;
        el.dataset.uiCaptchaState = 'error';
        if (el.hmdiaBrowserCallbacks) return el.hmdiaBrowserCallbacks['error-callback']();
        status(el.closest('form'), errorMessage(''), 'error');
      });
      return false;
    }
    apiFailed = false;
    document.querySelectorAll(selector).forEach(function (el) {
      if (el.hasAttribute('data-ui-widget-id') || el.hmdiaTurnstileRendering) return;
      var form = el.closest('form');
      var size = window.HMDIA_Registration_Turnstile_Size(el, render);
      if (!size) return;
      el.hmdiaTurnstileRendering = true;
      try {
        var id = window.turnstile.render(el, Object.assign({
          sitekey: el.getAttribute('data-sitekey') || '',
          action: el.getAttribute('data-action') || 'sav_form',
          theme: 'auto',
          size: size,
          appearance: 'always',
          retry: 'auto',
          'retry-interval': 8000,
          'refresh-expired': 'auto',
          'refresh-timeout': 'auto',
          callback: function () {
            el.dataset.uiCaptchaState = 'ready';
            clearCheckMessage(form);
          },
          'before-interactive-callback': function () {
            el.dataset.uiCaptchaState = 'interactive';
          },
          'expired-callback': function () {
            el.dataset.uiCaptchaState = 'expired';
            status(form, messages().captchaRequired || 'Please complete the security verification.', 'error');
          },
          'timeout-callback': function () {
            try { window.turnstile.reset(id); } catch (e) {}
          },
          'error-callback': function (code) {
            el.dataset.uiCaptchaState = 'error';
            el.dataset.uiCaptchaError = errorMessage(code);
            status(form, errorMessage(code), 'error');
            return false;
          }
        }, el.hmdiaBrowserCallbacks));
        el.setAttribute('data-ui-widget-id', String(id));
      } catch (e) {
        if (el.hmdiaBrowserCallbacks) el.hmdiaBrowserCallbacks['error-callback']();
        else status(form, messages().turnstileError || 'Cloudflare Turnstile could not load. Please refresh and try again.', 'error');
      }
      el.hmdiaTurnstileRendering = false;
    });
    return true;
  }

  function scanSoon() {
    if (scanTimer !== null) return;
    scanTimer = window.setTimeout(function () {
      scanTimer = null;
      render();
    }, 0);
  }

  function start() {
    render();
    if (observing || !window.MutationObserver || !document.documentElement) return;
    observing = true;
    new MutationObserver(function (changes) {
      for (var i = 0; i < changes.length; i++) {
        for (var j = 0; j < changes[i].addedNodes.length; j++) {
          var node = changes[i].addedNodes[j];
          if (document.readyState === 'loading' || (node.nodeType === 1 && ((node.matches && node.matches(selector)) || node.querySelector(selector)))) {
            scanSoon();
            return;
          }
        }
      }
    }).observe(document.documentElement, { childList: true, subtree: true });
  }

  function isApiScript(target) {
    return target && target.tagName === 'SCRIPT' && /^https:\/\/challenges\.cloudflare\.com\/turnstile\/v0\/api\.js(?:\?|$)/.test(target.src || '');
  }

  window.HMDIA_Registration_Turnstile = { render: render };
  window.HMDIA_Registration_Turnstile_Ready = start;
  // Load capture also supports optimizers which preserve the script but alter its callback.
  document.addEventListener('load', function (event) {
    if (isApiScript(event.target)) start();
  }, true);
  document.addEventListener('error', function (event) {
    if (!isApiScript(event.target)) return;
    apiFailed = true;
    render();
  }, true);
  document.addEventListener('readystatechange', start);
  document.addEventListener('DOMContentLoaded', start, { once: true });
  start();
}());
