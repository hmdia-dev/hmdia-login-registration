(function () {
  'use strict';
  var config = window.HMDIA_Registration_Email_2FA;
  if (!config) return;
  function text(key, fallback) { return config.strings && config.strings[key] ? config.strings[key] : fallback; }
  function post(action, values, profile, accountNonce) {
    var body = new URLSearchParams();
    body.append('action', action);
    body.append('nonce', accountNonce || (profile ? config.profileNonce : config.nonce));
    Object.keys(values || {}).forEach(function (key) { body.append(key, values[key]); });
    return HMDIA_Registration_Compat.request(config.ajaxUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: body.toString() }).then(function (response) { return response.json(); });
  }
  function message(element, value, error) {
    if (!element) return;
    element.hidden = !value;
    element.textContent = value || '';
    element.classList.toggle('is-error', !!error);
    element.classList.toggle('is-success', !!value && !error);
    element.setAttribute('role', error ? 'alert' : 'status');
  }
  function result(response) {
    if (!response || !response.success) throw new Error(response && response.data && response.data.message ? response.data.message : text('generic', 'Something went wrong. Please try again.'));
    return response.data || {};
  }
  function node(tag, className, value) {
    var element = document.createElement(tag);
    if (className) element.className = className;
    if (value) element.textContent = value;
    return element;
  }
  var activeDialog = false;
  function dialog(title, description, build) {
    if (activeDialog) return Promise.resolve(false);
    activeDialog = true;
    var previous = document.activeElement;
    var overlay = node('div', 'hmdia-email-2fa-dialog-overlay');
    var paletteSource = previous && previous.closest ? previous.closest('[data-ui-account], .ui-account-shell, [data-hmdia-email-2fa-profile]') : null;
    paletteSource = paletteSource || document.querySelector('[data-ui-account], .ui-account-shell, [data-hmdia-email-2fa-profile]');
    if (paletteSource && window.getComputedStyle) {
      var palette = window.getComputedStyle(paletteSource);
      var primaryColor = palette.getPropertyValue('--ui-account-primary').trim() || palette.getPropertyValue('--ui-primary').trim();
      if (primaryColor) overlay.style.setProperty('--ui-primary', primaryColor);
    }
    var panel = node('div', 'hmdia-email-2fa-dialog');
    var heading = node('h2', '', title);
    var id = 'hmdia-email-2fa-dialog-' + Date.now();
    heading.id = id;
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'true');
    panel.setAttribute('aria-labelledby', id);
    panel.tabIndex = -1;
    panel.appendChild(heading);
    if (description) panel.appendChild(node('p', '', description));
    var actions = node('div', 'hmdia-email-2fa-dialog-actions');
    var confirm = node('button', 'button button-primary', text('confirm', 'Confirm'));
    var cancel = node('button', 'button', text('cancel', 'Cancel'));
    confirm.type = cancel.type = 'button';
    actions.appendChild(confirm);
    actions.appendChild(cancel);
    var status = node('p', 'hmdia-email-2fa-message');
    status.hidden = true;
    panel.appendChild(status);
    panel.appendChild(actions);
    overlay.appendChild(panel);
    document.body.appendChild(overlay);
    panel.focus();
    var overflow = document.body.style.getPropertyValue('overflow');
    var overflowPriority = document.body.style.getPropertyPriority('overflow');
    document.body.style.setProperty('overflow', 'hidden');
    var background = Array.prototype.filter.call(document.body.children, function (element) { return element !== overlay; }).map(function (element) {
      var state = { element: element, inert: element.hasAttribute('inert'), hidden: element.getAttribute('aria-hidden') };
      element.setAttribute('inert', '');
      element.setAttribute('aria-hidden', 'true');
      return state;
    });
    var busy = false;
    var closed = false;
    var done;
    var promise = new Promise(function (resolve) { done = resolve; });
    function close(value) {
      if (closed || busy) return;
      closed = true;
      document.removeEventListener('keydown', onKey);
      background.forEach(function (state) {
        if (!state.inert) state.element.removeAttribute('inert');
        if (state.hidden === null) state.element.removeAttribute('aria-hidden'); else state.element.setAttribute('aria-hidden', state.hidden);
      });
      if (overflow) document.body.style.setProperty('overflow', overflow, overflowPriority); else document.body.style.removeProperty('overflow');
      overlay.remove();
      activeDialog = false;
      if (previous && previous.focus && document.documentElement.contains(previous)) previous.focus();
      done(value);
    }
    function onKey(event) {
      if (event.key === 'Escape') { event.preventDefault(); close(false); }
      if (event.key !== 'Tab') return;
      var items = Array.prototype.filter.call(panel.querySelectorAll('button,input,a[href],[tabindex]'), function (item) { return !item.disabled && item.tabIndex !== -1 && !item.hidden; });
      if (!items.length) { event.preventDefault(); panel.focus(); return; }
      var first = items[0];
      var last = items[items.length - 1];
      if (event.shiftKey && (document.activeElement === first || document.activeElement === panel)) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
    cancel.addEventListener('click', function () { close(false); });
    overlay.addEventListener('click', function (event) { if (event.target === overlay) close(false); });
    document.addEventListener('keydown', onKey);
    build({ panel: panel, actions: actions, confirm: confirm, status: status, close: close, busy: function (value) { busy = value; confirm.disabled = cancel.disabled = value; } });
    var firstInput = panel.querySelector('input');
    (firstInput || confirm).focus();
    return promise;
  }
  function confirmAction(description) {
    return dialog(text('reauthTitle', 'Confirm your identity'), description, function (ui) { ui.confirm.addEventListener('click', function () { ui.close(true); }); });
  }
  function verifyCredential(heading, data, send) {
    return dialog(heading, data.message || '', function (ui) {
      var label = node('label', 'hmdia-email-2fa-dialog-field');
      var title = node('span', '', data.method === 'password' ? text('reauthPassword', 'Current password') : text('reauthCode', 'Email OTP'));
      var input = node('input');
      input.type = data.method === 'password' ? 'password' : 'text';
      input.autocomplete = data.method === 'password' ? 'current-password' : 'one-time-code';
      if (data.method !== 'password') { input.inputMode = 'numeric'; input.maxLength = 8; }
      label.appendChild(title);
      label.appendChild(input);
      ui.panel.insertBefore(label, ui.status);
      function submit() {
        if (ui.confirm.disabled) return;
        if (!input.value) { input.focus(); return; }
        ui.busy(true);
        send(input.value).then(function (data) {
          input.value = '';
          ui.busy(false);
          ui.close(data || true);
        }).catch(function (error) {
          input.value = '';
          message(ui.status, error.message || text('generic', 'Something went wrong. Please try again.'), true);
          ui.busy(false);
          input.focus();
        });
      }
      ui.confirm.addEventListener('click', submit);
      input.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); submit(); } });
    });
  }
  function reauthenticate() {
    return post('hmdia_registration_sensitive_auth_begin', {}, true).then(result).then(function (data) {
      return verifyCredential(text('reauthTitle', 'Confirm your identity'), data, function (value) {
        return post('hmdia_registration_sensitive_auth_confirm', { method: data.method, token: data.token || '', value: value }, true).then(result);
      });
    });
  }
  function bindAuthenticatorCode(ui, input, data, accountNonce) {
    function submit() {
      if (ui.confirm.disabled) return;
      if (!/^\d{6}$/.test(input.value)) {
        message(ui.status, text('totpInvalidFormat', 'Enter a six-digit code.'), true);
        input.focus();
        return;
      }
      ui.busy(true);
      post('sav_totp_confirm', { setup_token: data.token, code: input.value }, true, accountNonce).then(result).then(function (response) {
        ui.busy(false);
        ui.close(response);
      }).catch(function (error) {
        message(ui.status, error.message, true);
        ui.busy(false);
        input.select();
        input.focus();
      });
    }
    ui.confirm.onclick = submit;
    input.onkeydown = function (event) { if (event.key === 'Enter') { event.preventDefault(); submit(); } };
  }
  function inlineAuthenticatorSetup(card, view, data, accountNonce) {
    return new Promise(function (resolve) {
      function close(value) {
        if (view.confirm.disabled) return;
        view.panel.onkeydown = view.input.onkeydown = view.confirm.onclick = view.cancel.onclick = null;
        card.close(view, !value);
        resolve(value);
      }
      view.panel.onkeydown = function (event) {
        if (event.key === 'Escape' && !view.confirm.disabled) {
          event.preventDefault();
          event.stopPropagation();
          close(false);
        }
      };
      bindAuthenticatorCode({
        confirm: view.confirm, status: view.status, close: close,
        busy: function (value) { view.confirm.disabled = view.cancel.disabled = value; }
      }, view.input, data, accountNonce);
      view.cancel.onclick = function () { close(false); };
      card.open(view, data);
    });
  }
  function setupAuthenticator(data, accountNonce, trigger, status) {
    var card = window.HMDIARegistrationAuthenticatorCard;
    var view = card && card.get(trigger.closest('[data-hmdia-authenticator-card]'));
    var description = text('totpSetupDescription', 'Scan the QR code or enter the setup key in your app. Then enter the six-digit code from the app.');
    function build(ui) {
      var content = node('div', 'hmdia-authenticator-setup-content');
      var details = node('div', 'hmdia-authenticator-setup-details');
      var qr = node('div', 'hmdia-authenticator-qr');
      qr.setAttribute('aria-hidden', 'true');
      if (typeof window.QRCode === 'function') {
        try {
          new window.QRCode(qr, { text: data.uri, width: 160, height: 160, correctLevel: window.QRCode.CorrectLevel.M });
          content.appendChild(qr);
        } catch (error) {
          // The setup key below also works when the QR code cannot be rendered.
        }
      }
      var key = node('p', 'hmdia-authenticator-key');
      key.appendChild(document.createTextNode(text('totpSetupKey', 'Setup key') + ' '));
      key.appendChild(node('code', '', data.secret));
      details.appendChild(key);
      var label = node('label', 'hmdia-email-2fa-dialog-field');
      var input = node('input');
      input.type = 'text';
      input.inputMode = 'numeric';
      input.autocomplete = 'one-time-code';
      input.maxLength = 6;
      label.appendChild(node('span', '', text('totpCode', 'Authenticator code')));
      label.appendChild(input);
      details.appendChild(label);
      content.appendChild(details);
      ui.panel.insertBefore(content, ui.status);
      bindAuthenticatorCode(ui, input, data, accountNonce);
      return details;
    }
    if (view) message(status, '', false);
    var setup = view
      ? inlineAuthenticatorSetup(card, view, data, accountNonce)
      : dialog(text('totpSetupTitle', 'Set up Authenticator app'), description, build);
    return setup.then(function (response) {
      if (response) return response;
      return post('sav_totp_cancel', { setup_token: data.token }, true).then(result).then(function () { return null; });
    });
  }
  function protectedPost(action, values, accountNonce) {
    return post(action, values, true, accountNonce).then(function (response) {
      if (response && !response.success && response.data && response.data.code === 'reauth_required') {
        return reauthenticate().then(function (confirmed) {
          if (!confirmed) throw new Error(text('cancel', 'Cancel'));
          return post(action, values, true, accountNonce).then(result);
        });
      }
      return result(response);
    });
  }
  function initProfile(profile) {
    if (profile.getAttribute('data-hmdia-email-2fa-initialized')) return;
    profile.setAttribute('data-hmdia-email-2fa-initialized', '1');
    var status = profile.querySelector('[data-hmdia-email-2fa-status]');
    var accountNonce = profile.getAttribute('data-hmdia-2fa-account-nonce');
    var accountActions = ['sav_2fa_method_preference', 'sav_2fa_preference', 'sav_totp_begin', 'sav_totp_disable'];
    var busy = false;
    function run(control, action, values, update, prepare) {
      if (busy) return;
      busy = true;
      control.disabled = true;
      message(status, text('working', 'Please wait…'), false);
      var nonce = accountActions.indexOf(action) !== -1 ? accountNonce : '';
      protectedPost(action, values, nonce).then(function (data) {
        if (!data.verification_required) return data;
        return verifyCredential(text('verifyEmail', 'Verify your email'), data, function (code) {
          return post(action, { method: 'email', enabled: '1', enrollment_code: code }, true, nonce).then(result);
        }).then(function (verified) {
          if (!verified) throw new Error(text('cancel', 'Cancel'));
          return verified;
        });
      }).then(function (data) {
        return prepare ? prepare(data, nonce, control, status) : data;
      }).then(function (data) {
        if (!data) { message(status, '', false); return; }
        if (update) update(data);
        message(status, data.message || text('enabled', 'Enabled'), false);
        if (data.redirect) window.location.assign(data.redirect);
      }).catch(function (error) {
        if (control.type === 'checkbox') control.checked = !control.checked;
        message(status, error.message || text('generic', 'Something went wrong. Please try again.'), true);
      }).finally(function () {
        control.disabled = false;
        busy = false;
        var focused = document.activeElement;
        if (focused === document.body || focused === document.documentElement ||
            (focused && focused.closest('[data-hmdia-authenticator-setup][hidden]'))) control.focus();
      });
    }
    function showRecoveryCodes(data) {
      var target = profile.querySelector('[data-ui-recovery-codes]');
      if (!target || !Array.isArray(data.recovery_codes) || !data.recovery_codes.length) return;
      target.textContent = '';
      target.appendChild(node('p', '', text('savedCodes', 'Save these recovery codes now. They will not be shown again.')));
      var grid = node('div', 'hmdia-email-2fa-recovery-grid');
      data.recovery_codes.forEach(function (code) { grid.appendChild(node('code', '', String(code))); });
      target.appendChild(grid);
      target.hidden = false;
      var count = profile.querySelector('[data-ui-recovery-count]');
      if (count) count.textContent = text('recoveryRemaining', '%d recovery codes remaining.').replace('%d', data.recovery_codes.length);
      var regenerate = profile.querySelector('[data-ui-recovery-regenerate]');
      if (regenerate) regenerate.textContent = text('regenerateRecovery', 'Regenerate recovery codes');
    }
    function updateAuthenticator(data) {
      var setup = profile.querySelector('[data-ui-totp-begin]');
      var remove = profile.querySelector('[data-ui-totp-disable]');
      setup.hidden = !!data.enabled;
      remove.hidden = !data.enabled;
      var setupStatus = profile.querySelector('[data-hmdia-totp-status]');
      if (setupStatus) {
        setupStatus.hidden = !data.enabled;
        setupStatus.classList.toggle('is-on', !!data.enabled);
        setupStatus.textContent = text('totpSetupStatus', 'Set up');
      }
      var overall = profile.querySelector('[data-ui-2fa-preference]');
      if (overall) overall.checked = !!data.overall;
      var recovery = profile.querySelector('[data-ui-recovery-regenerate]');
      if (recovery) recovery.disabled = !data.recovery_available;
      var enrollmentNotice = profile.querySelector('[data-ui-2fa-enrollment-notice]');
      if (enrollmentNotice && data.enabled) enrollmentNotice.hidden = true;
      showRecoveryCodes(data);
      (data.enabled ? remove : setup).focus();
    }
    profile.addEventListener('change', function (event) {
      var control = event.target;
      if (busy) { if (control.type === 'checkbox') control.checked = !control.checked; return; }
      if (control.matches('[data-ui-method-toggle]')) {
        run(control, 'sav_2fa_method_preference', { method: 'email', enabled: control.checked ? '1' : '0' }, function (data) {
          control.checked = !!data.enabled;
          var overall = profile.querySelector('[data-ui-2fa-preference]');
          if (overall) overall.checked = !!data.overall;
          var enrollmentNotice = profile.querySelector('[data-ui-2fa-enrollment-notice]');
          if (enrollmentNotice && data.enabled && data.overall) enrollmentNotice.hidden = true;
          var recovery = profile.querySelector('[data-ui-recovery-regenerate]');
          if (recovery) recovery.disabled = !(data.recovery_available || data.enabled);
        });
      } else if (control.matches('[data-ui-2fa-preference]')) {
        run(control, 'sav_2fa_preference', { enabled: control.checked ? '1' : '0' }, function (data) { control.checked = !!data.enabled; });
      }
    });
    profile.addEventListener('click', function (event) {
      var emailAction = event.target.closest('[data-hmdia-2fa-method-action][data-ui-method="email"]');
      if (emailAction) {
        if (busy || emailAction.disabled) return;
        event.preventDefault();
        var enable = emailAction.getAttribute('data-hmdia-method-enable') === '1';
        if (enable) {
          run(emailAction, 'sav_2fa_method_preference', { method: 'email', enabled: '1' });
        } else {
          busy = true;
          confirmAction(text('emailDisable', 'Remove Email OTP from this account’s two-factor methods?')).then(function (confirmed) {
            busy = false;
            if (confirmed) run(emailAction, 'sav_2fa_method_preference', { method: 'email', enabled: '0' }, function () { window.location.reload(); });
          });
        }
        return;
      }
      var button = event.target.closest('[data-ui-totp-begin],[data-ui-totp-disable],[data-ui-recovery-regenerate],[data-ui-admin-reset-auth]');
      if (!button || busy) return;
      event.preventDefault();
      if (button.matches('[data-ui-totp-begin]')) {
        run(button, 'sav_totp_begin', {}, updateAuthenticator, setupAuthenticator);
        return;
      }
      var disableAuthenticator = button.matches('[data-ui-totp-disable]');
      var recovery = button.matches('[data-ui-recovery-regenerate]');
      busy = true;
      button.disabled = true;
      var description = text('confirmReset', 'Reset this user’s two-factor methods and recovery codes?');
      if (recovery) description = text('confirmRecovery', 'Generate new recovery codes? Existing unused recovery codes will stop working.');
      if (disableAuthenticator) description = text('totpDisable', 'Remove Authenticator app from this account?');
      confirmAction(description).then(function (confirmed) {
        busy = false;
        button.disabled = false;
        if (!confirmed) {
          if (document.activeElement === document.body || document.activeElement === document.documentElement) button.focus();
          return;
        }
        if (disableAuthenticator) {
          run(button, 'sav_totp_disable', {}, updateAuthenticator);
        } else if (recovery) {
          run(button, 'sav_recovery_regenerate', {}, showRecoveryCodes);
        } else {
          run(button, 'sav_strong_auth_admin_reset', { user_id: profile.getAttribute('data-ui-admin-user-id') || '' });
        }
      });
    });
  }
  function initNative(challenge) {
    if (challenge.getAttribute('data-hmdia-email-2fa-initialized')) return;
    challenge.setAttribute('data-hmdia-email-2fa-initialized', '1');
    var token = challenge.getAttribute('data-flow-token') || '';
    var methodNames = { email: 'Email OTP', totp: 'Authenticator app', recovery: 'Recovery code' };
    var methods = (challenge.getAttribute('data-methods') || '').split(',').filter(function (method) { return Object.prototype.hasOwnProperty.call(methodNames, method); });
    var chooser = challenge.querySelector('[data-ui-native-2fa-methods]');
    var codeWrap = challenge.querySelector('[data-ui-native-2fa-code-wrap]');
    var codeLabel = challenge.querySelector('[data-ui-native-2fa-code-label]');
    var input = challenge.querySelector('[data-ui-native-2fa-code]');
    var verify = challenge.querySelector('[data-ui-native-2fa-verify]');
    var resend = challenge.querySelector('[data-ui-native-2fa-resend]');
    var change = challenge.querySelector('[data-ui-native-2fa-change]');
    var status = challenge.querySelector('[data-ui-native-2fa-status]');
    var selected = '';
    var busy = false;
    function request(action, values, success) {
      if (busy) return;
      busy = true;
      var controls = Array.prototype.slice.call(challenge.querySelectorAll('button'));
      controls.forEach(function (control) { control.disabled = true; });
      message(status, text('working', 'Please wait…'), false);
      post(action, values, false).then(result).then(function (data) {
        message(status, data.message || '', false);
        success(data);
      }).catch(function (error) { message(status, error.message || text('generic', 'Something went wrong. Please try again.'), true); }).finally(function () {
        busy = false;
        controls.forEach(function (control) { control.disabled = false; });
      });
    }
    methods.forEach(function (method) {
      var button = node('button', 'button button-secondary button-large', text(method, methodNames[method]));
      button.type = 'button';
      button.addEventListener('click', function () {
        request('sav_2fa_select_method', { flow_token: token, method: method }, function () {
          selected = method;
          chooser.hidden = true;
          codeWrap.hidden = false;
          codeLabel.textContent = method === 'totp' ? text('totpCode', 'Authenticator code') : text(method, methodNames[method]);
          input.value = '';
          input.inputMode = method === 'recovery' ? 'text' : 'numeric';
          input.required = true;
          resend.hidden = method !== 'email';
          change.hidden = methods.length < 2;
          input.focus();
        });
      });
      chooser.appendChild(button);
    });
    function verifyCode() {
      if (!selected || !input.value.trim()) { input.focus(); return; }
      request('sav_2fa_verify', { flow_token: token, code: input.value.trim() }, function (data) { if (data.redirect) window.location.assign(data.redirect); else window.location.reload(); });
    }
    verify.addEventListener('click', verifyCode);
    input.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); verifyCode(); } });
    resend.addEventListener('click', function () { request('sav_2fa_sms_resend', { flow_token: token }, function () { input.value = ''; input.focus(); }); });
    change.addEventListener('click', function () {
      if (busy) return;
      selected = '';
      chooser.hidden = false;
      codeWrap.hidden = resend.hidden = change.hidden = true;
      input.required = false;
      input.value = '';
      message(status, '', false);
      var first = chooser.querySelector('button');
      if (first) first.focus();
    });
  }
  function init() {
    document.querySelectorAll('[data-hmdia-email-2fa-profile]').forEach(initProfile);
    document.querySelectorAll('.hmdia-email-2fa-native').forEach(initNative);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
}());
