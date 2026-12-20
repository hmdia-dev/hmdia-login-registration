(function () {
  'use strict';

  function get(card) {
    if (!card || !card.hasAttribute('data-hmdia-authenticator-card')) return null;
    return {
      trigger: card.querySelector('[data-ui-totp-begin]'),
      panel: card.querySelector('[data-ui-totp-setup]'),
      input: card.querySelector('[data-ui-totp-code]'),
      qr: card.querySelector('[data-ui-totp-qr]'),
      secret: card.querySelector('[data-ui-totp-secret]'),
      confirm: card.querySelector('[data-ui-totp-confirm]'),
      cancel: card.querySelector('[data-ui-totp-cancel]'),
      status: card.querySelector('[data-ui-totp-message]')
    };
  }

  function open(view, data) {
    view.secret.textContent = data.secret || '';
    view.panel.hidden = false;
    view.trigger.hidden = true;
    view.trigger.setAttribute('aria-expanded', 'true');
    if (typeof window.QRCode === 'function' && data.uri) {
      try {
        new window.QRCode(view.qr, {
          text: data.uri, width: 160, height: 160, correctLevel: window.QRCode.CorrectLevel.M
        });
        view.qr.hidden = false;
      } catch (error) {
        // The manual setup key remains available.
        view.qr.textContent = '';
      }
    }
    view.input.focus();
  }

  function close(view, restoreTrigger) {
    view.panel.hidden = true;
    view.input.value = '';
    view.qr.textContent = '';
    view.qr.hidden = true;
    view.secret.textContent = '';
    view.status.textContent = '';
    view.status.hidden = true;
    view.trigger.setAttribute('aria-expanded', 'false');
    if (restoreTrigger) {
      view.trigger.hidden = false;
      view.trigger.focus();
    }
  }

  window.HMDIARegistrationAuthenticatorCard = { get: get, open: open, close: close };
})();
