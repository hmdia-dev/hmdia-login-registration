(function () {
  'use strict';

  // The previous Pro provider remains usable while the add-ons are updated.
  function passkeyRuntime() {
    return window.HMDIA_Login_Pro_Passkeys || window.CredentialAPI;
  }

  function invalidAjaxResponse() {
    var error = new Error((HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.genericError) || 'Something went wrong. Please try again.');
    error.code = 'invalid_ajax_response';
    return error;
  }

  function addGTranslateLocale(action, body) {
    if (action !== 'hmdia_registration_register_start' && action !== 'hmdia_registration_reset_request') return;
    var settings = window.gtranslateSettings;
    if (!settings || typeof settings !== 'object') return;

    var selection;
    try {
      selection = JSON.parse(window.localStorage.getItem('__GT_TRANSLATE_LANGS'));
    } catch (e) {
      return;
    }
    if (!selection || selection.tgtLang !== 'fr') return;

    var widgets = typeof settings.default_language === 'string' ? [settings] : Object.keys(settings).map(function (key) {
      return settings[key];
    });
    if (widgets.some(function (widget) {
      return widget && typeof widget.default_language === 'string' && widget.default_language !== 'fr' &&
        (!widget.url_structure || widget.url_structure === 'none') &&
        (!Array.isArray(widget.languages) || widget.languages.indexOf('fr') !== -1) &&
        (typeof selection.srcLang !== 'string' || selection.srcLang === widget.default_language);
    })) {
      body.set('hmdia_gtranslate_locale', 'fr_FR');
    }
  }

  function request(action, data, endpoint) {
    var body = new URLSearchParams();
    body.append('action', action);
    body.append('nonce', HMDIA_Login_Frontend.nonce);
    body.append('current_url', window.location.href);
    Object.keys(data || {}).forEach(function (key) {
      var value = data[key];
      if (Array.isArray(value)) value.forEach(function (item) { body.append(key, item); });
      else body.append(key, value);
    });
    addGTranslateLocale(action, body);
    return HMDIA_Registration_Compat.request(endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString()
    }).then(function (r) {
      return r.text().then(function (text) {
        var parsed = null;
        if (text) {
          try { parsed = JSON.parse(text); } catch (e) {}
        }
        if (parsed && typeof parsed === 'object' && typeof parsed.success === 'boolean') return parsed;

        throw invalidAjaxResponse();
      });
    });
  }

  function requestVerificationStatus(flowToken) {
    var statusData = { flow_token: flowToken };
    return request('hmdia_registration_verify_status', statusData, HMDIA_Login_Frontend.ajaxUrl).catch(function () {
      if (!HMDIA_Login_Frontend.directUrl || HMDIA_Login_Frontend.directUrl === HMDIA_Login_Frontend.ajaxUrl) throw invalidAjaxResponse();
      return request('hmdia_registration_verify_status', statusData, HMDIA_Login_Frontend.directUrl);
    });
  }

  function verificationRecoveryResult(state) {
    if (!state || !state.data) return null;
    if (state.success && state.data.completed && state.data.response) {
      return { success: true, data: state.data.response };
    }
    if (!state.success && state.data.code === 'email_code_restart_required') return state;
    return null;
  }

  function recoverVerification(data, allowDirectRetry) {
    return requestVerificationStatus(data.flow_token).then(function (state) {
      var result = verificationRecoveryResult(state);
      if (result) return result;
      if (allowDirectRetry && state.success && state.data && state.data.retry && HMDIA_Login_Frontend.directUrl && HMDIA_Login_Frontend.directUrl !== HMDIA_Login_Frontend.ajaxUrl) {
        return request('hmdia_registration_verify_code', data, HMDIA_Login_Frontend.directUrl).catch(function () {
          return requestVerificationStatus(data.flow_token).then(function (retryState) {
            var retryResult = verificationRecoveryResult(retryState);
            if (retryResult) return retryResult;
            throw invalidAjaxResponse();
          });
        });
      }
      throw invalidAjaxResponse();
    });
  }

  function post(action, data) {
    data = data || {};

    // Use the same AJAX transport that successfully starts login and sends the
    // first OTP. If its response is interrupted after verification completed,
    // inspect the server-side completion marker before trying the direct route.
    // This prevents a valid one-time code from being consumed twice.
    if (action === 'hmdia_registration_verify_code' && data.flow_token) {
      return request(action, data, HMDIA_Login_Frontend.ajaxUrl).catch(function () {
        return recoverVerification(data, true);
      });
    }

    if (action === 'hmdia_registration_verify_status') {
      return requestVerificationStatus(data.flow_token || '');
    }

    return request(action, data, HMDIA_Login_Frontend.ajaxUrl);
  }

  function contactDigest(value) {
    return window.crypto.subtle.digest('SHA-256', new TextEncoder().encode(value)).then(function (buffer) {
      return Array.from(new Uint8Array(buffer), function (byte) { return byte.toString(16).padStart(2, '0'); }).join('');
    });
  }

  function contactRequestId(form) {
    if (!window.crypto || typeof window.crypto.getRandomValues !== 'function') return Promise.resolve('');
    var fields = [];
    new FormData(form).forEach(function (value, key) {
      if (!/^contact_(fields|phone_local|phone_country)\[/.test(key) && (!/^hmdia_contact_file_/.test(key) || !value.name)) return;
      fields.push([key, typeof value === 'string' ? value : [value.name, value.size, value.type, value.lastModified]]);
    });
    var signature = JSON.stringify(fields);
    if (form.hmdiaContactRequest && form.hmdiaContactRequest.signature === signature) {
      return Promise.resolve(form.hmdiaContactRequest.id);
    }
    var bytes = window.crypto.getRandomValues(new Uint8Array(16));
    var id = Array.from(bytes, function (value) { return value.toString(16).padStart(2, '0'); }).join('');
    var request = { id: id, signature: signature };
    form.hmdiaContactRequest = request;
    if (!window.crypto.subtle || typeof window.TextEncoder !== 'function') return Promise.resolve(id);

    // Keep only an opaque ID and a digest in this tab. A reload can reuse the
    // ID if the same form values are submitted. Never persist the form values.
    var slot = Array.from(document.querySelectorAll('[data-ui-contact-form]')).indexOf(form);
    var page = window.location.pathname + window.location.search;
    return Promise.all([contactDigest(page + ':' + slot), contactDigest(signature)]).then(function (digests) {
      var key = 'hmdia-registration-contact-retry:' + digests[0];
      var match = digests[1];
      try {
        var saved = JSON.parse(window.sessionStorage.getItem(key) || 'null');
        if (saved && saved.digest === match && saved.expires > Date.now() && /^[0-9a-f]{32}$/.test(saved.id)) {
          request.id = saved.id;
        } else {
          window.sessionStorage.setItem(key, JSON.stringify({ id: id, digest: match, expires: Date.now() + 86400000 }));
        }
        request.storageKey = key;
      } catch (e) {}
      return request.id;
    }).catch(function () { return id; });
  }

  function clearContactRequest(form) {
    var request = form.hmdiaContactRequest;
    if (request && request.storageKey) {
      try { window.sessionStorage.removeItem(request.storageKey); } catch (e) {}
    }
    delete form.hmdiaContactRequest;
  }

  function postMultipart(action, form, contactRequestId) {
    var body = new FormData(form);
    if (contactRequestId) body.set('hmdia_contact_request_id', contactRequestId);
    body.set('action', action);
    body.set('nonce', HMDIA_Login_Frontend.nonce);
    body.set('current_url', window.location.href);
    addGTranslateLocale(action, body);
    var upload = window.HMDIAFieldUploads && window.HMDIAFieldUploads.send(form, HMDIA_Login_Frontend.ajaxUrl, body);
    return (upload || HMDIA_Registration_Compat.request(HMDIA_Login_Frontend.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: body
    })).then(function (r) {
      return r.text().then(function (text) {
        var parsed = null;
        if (text) {
          try { parsed = JSON.parse(text); } catch (e) {}
        }
        if (parsed && typeof parsed === 'object' && typeof parsed.success === 'boolean') return parsed;
        throw invalidAjaxResponse();
      });
    });
  }

  function turnstileErrorMessage(code) {
    code = String(code || '');
    if (code.indexOf('110200') === 0) return (HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.turnstileDomain) || 'Cloudflare Turnstile is not authorized for this website hostname.';
    if (code.indexOf('110100') === 0 || code.indexOf('110110') === 0 || code.indexOf('400020') === 0 || code.indexOf('400070') === 0) {
      return (HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.turnstileKey) || 'Cloudflare Turnstile rejected the configured site key.';
    }
    return (HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.turnstileError) || 'Cloudflare Turnstile could not complete verification. Please refresh and try again.';
  }

  // Keep sign-in errors and success messages when the next check finishes.
  function clearTurnstileMessage(form) {
    var el = form.querySelector('.ui-status, .ui-native-captcha-status');
    if (!el || !el.textContent) return;
    if ([
      frontendString('captchaRequired', 'Please complete the security verification.'),
      frontendString('captchaLoading', 'Security verification is still loading. Please try again.'),
      frontendString('captchaLoadError', 'Security verification could not load. Please refresh and try again.'),
      'Cloudflare Turnstile could not load. Please refresh and try again.',
      turnstileErrorMessage('110200'),
      turnstileErrorMessage('110100'),
      turnstileErrorMessage('')
    ].indexOf(el.textContent) !== -1) status(form, '', '');
  }

  function renderTurnstileWidgets() {
    if (window.HMDIA_Registration_Turnstile) return window.HMDIA_Registration_Turnstile.render();
    if (!window.HMDIA_Login_Frontend || !window.turnstile || typeof window.turnstile.render !== 'function') return false;
    document.querySelectorAll('[data-ui-captcha="turnstile"]').forEach(function (el) {
      if (el.getAttribute('data-ui-widget-id')) return;
      var form = el.closest('form');
      var size = window.HMDIA_Registration_Turnstile_Size(el, renderTurnstileWidgets);
      if (!size) return;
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
            if (form) clearTurnstileMessage(form);
          },
          'before-interactive-callback': function () { el.dataset.uiCaptchaState = 'interactive'; },
          'expired-callback': function () {
            el.dataset.uiCaptchaState = 'expired';
            if (form) status(form, (HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.captchaRequired) || 'Please complete the security verification.', 'error');
          },
          'timeout-callback': function () {
            try { window.turnstile.reset(id); } catch (e) {}
          },
          'error-callback': function (code) {
            el.dataset.uiCaptchaState = 'error';
            el.dataset.uiCaptchaError = turnstileErrorMessage(code);
            if (form) status(form, turnstileErrorMessage(code), 'error');
            return false;
          }
        }, el.hmdiaBrowserCallbacks));
        el.setAttribute('data-ui-widget-id', String(id));
      } catch (e) {
        if (el.hmdiaBrowserCallbacks) el.hmdiaBrowserCallbacks['error-callback']();
        else if (form) status(form, (HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.turnstileError) || 'Cloudflare Turnstile could not load. Please refresh and try again.', 'error');
      }
    });
    return true;
  }

  function scheduleTurnstileRender() {
    if (window.HMDIA_Registration_Turnstile) {
      window.HMDIA_Registration_Turnstile.render();
      return;
    }
    if (!window.HMDIA_Login_Frontend || (HMDIA_Login_Frontend.captchaProvider !== 'turnstile' && !document.querySelector('[data-ui-captcha="turnstile"]'))) return;
    var attempts = 0;
    var timer = setInterval(function () {
      attempts += 1;
      if (renderTurnstileWidgets() || attempts >= 100) clearInterval(timer);
    }, 100);
    renderTurnstileWidgets();
  }

  function installSecurityChallenge(form, challenge, browserCallbacks) {
    if (!form || !challenge || ['turnstile', 'recaptcha_v3'].indexOf(challenge.type) === -1 || typeof challenge.site_key !== 'string' || !challenge.site_key) return;
    if (challenge.type === 'recaptcha_v3') {
      var input = form.querySelector('[data-ui-recaptcha-v3]');
      if (!input) {
        input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'g-recaptcha-response';
        input.setAttribute('data-ui-recaptcha-v3', '');
        form.appendChild(input);
      }
      input.value = '';
      input.setAttribute('data-sitekey', challenge.site_key);
      input.setAttribute('data-action', challenge.action || 'hmdia_registration_login');
      if (!window.grecaptcha && !document.querySelector('script[src^="https://www.google.com/recaptcha/api.js"]')) {
        var googleScript = document.createElement('script');
        googleScript.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(challenge.site_key);
        googleScript.async = true;
        googleScript.onerror = function () { status(form, frontendString('captchaLoadError', 'Security verification could not load. Please refresh and try again.'), 'error'); };
        document.head.appendChild(googleScript);
      }
      return input;
    }
    var widget = form.querySelector('[data-ui-captcha="turnstile"]');
    if (!widget) {
      var wrapper = document.createElement('div');
      wrapper.className = 'ui-captcha ui-captcha-turnstile';
      widget = document.createElement('div');
      widget.setAttribute('data-ui-captcha', 'turnstile');
      widget.setAttribute('data-sitekey', challenge.site_key);
      widget.setAttribute('data-action', challenge.action || 'hmdia_registration_login');
      if (browserCallbacks) widget.hmdiaBrowserCallbacks = browserCallbacks;
      wrapper.appendChild(widget);
      var anchor = form.querySelector('.ui-status, button[type="submit"], input[type="submit"]');
      if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(wrapper, anchor);
      else form.appendChild(wrapper);
    }
    if (!window.turnstile) {
      var script = document.querySelector('script[src^="https://challenges.cloudflare.com/turnstile/v0/api.js"]');
      if (!script) {
        script = document.createElement('script');
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        script.async = true;
      }
      if (!script.hmdiaFrontendTurnstileBound) {
        script.hmdiaFrontendTurnstileBound = true;
        // Another provider may own this tag; keep its callback and also resume
        // our pending widgets even when the API arrives after the polling window.
        script.addEventListener('load', scheduleTurnstileRender);
        script.addEventListener('error', function () {
          document.querySelectorAll('[data-ui-captcha="turnstile"]').forEach(function (pending) {
            if (pending.hmdiaBrowserCallbacks) return pending.hmdiaBrowserCallbacks['error-callback']();
            if (!pending.hasAttribute('data-ui-widget-id')) status(pending.closest('form'), frontendString('captchaLoadError', 'Security verification could not load. Please refresh and try again.'), 'error');
          });
        });
      }
      if (!script.isConnected) document.head.appendChild(script);
    }
    scheduleTurnstileRender();
    return widget;
  }

  // This challenge belongs to one submitted password form. Other login methods
  // and forms with a CAPTCHA of their own use the regular verification flow.
  function verifyNewBrowser(form, challenge) {
    var control;
    var timer;
    var loadTimer;
    var visibility;
    var turnstile = challenge.type === 'turnstile';
    var check = new Promise(function (resolve, reject) {
      function cancel(event) {
        if (event && event.type === 'input' && event.target.type === 'hidden') return;
        reject({ savHandled: true });
      }
      function expired() {
        reject(new Error(frontendString('captchaExpired', 'Security verification expired. Please try again.')));
      }
      function failed(code) {
        reject(new Error(turnstileErrorMessage(code)));
        return true;
      }
      form.hmdiaCancelBrowserCheck = cancel;
      form.addEventListener('input', cancel);
      form.addEventListener('reset', cancel);
      window.addEventListener('pagehide', cancel);
      visibility = new MutationObserver(function () {
        if (!form.getClientRects().length) cancel();
      });
      for (var parent = form.parentElement; parent; parent = parent.parentElement) {
        visibility.observe(parent, { attributes: true, attributeFilter: ['hidden', 'class', 'style'] });
      }
      timer = window.setTimeout(expired, turnstile ? 300000 : 15000);
      if (turnstile) {
        form.setAttribute('data-hmdia-browser-check', '');
        status(form, frontendString('newBrowserCheckbox', 'Please tick the checkbox to proceed.'), 'new-browser');
        control = installSecurityChallenge(form, challenge, {
          callback: resolve,
          'error-callback': failed,
          'expired-callback': expired,
          'timeout-callback': expired
        });
        // A blocked API script can fail before this form starts listening.
        loadTimer = window.setTimeout(function () {
          if (!control || !control.hasAttribute('data-ui-widget-id')) failed();
        }, 15000);
      } else {
        control = installSecurityChallenge(form, challenge);
        prepareCaptcha(form).then(function () { resolve(control.value); }, reject);
      }
    });

    return check.finally(function () {
      window.clearTimeout(timer);
      window.clearTimeout(loadTimer);
      if (visibility) visibility.disconnect();
      form.removeEventListener('input', form.hmdiaCancelBrowserCheck);
      form.removeEventListener('reset', form.hmdiaCancelBrowserCheck);
      window.removeEventListener('pagehide', form.hmdiaCancelBrowserCheck);
      delete form.hmdiaCancelBrowserCheck;
      form.removeAttribute('data-hmdia-browser-check');
      status(form, '', '');
      if (!control) return;
      if (turnstile) {
        var id = control.getAttribute('data-ui-widget-id');
        if (control.hmdiaTurnstileSizeObserver) control.hmdiaTurnstileSizeObserver.disconnect();
        if (id && window.turnstile && window.turnstile.remove) {
          try { window.turnstile.remove(id); } catch (e) {}
        }
        if (control.parentElement) control.parentElement.remove();
      } else {
        control.remove();
      }
    });
  }

  function postPasswordLogin(form, action, submitted) {
    function sameAttempt() {
      if (!form.isConnected || !form.getClientRects().length) return false;
      var current = formData(form);
      return current.auth_method === 'password' && current.login === submitted.login &&
        current.password === submitted.password && current.remember === submitted.remember;
    }

    return post(action, submitted).then(function (response) {
      var challenge = response.data && response.data.challenge;
      if (response.success || !challenge || challenge.continue_login !== true ||
          !challenge.site_key || ['turnstile', 'recaptcha_v3'].indexOf(challenge.type) === -1 ||
          form.querySelector('[data-ui-captcha], [data-ui-recaptcha-v3]')) return response;
      if (!sameAttempt()) throw { savHandled: true };
      return verifyNewBrowser(form, challenge).then(function (token) {
        if (!sameAttempt()) throw { savHandled: true };
        if (!token || typeof token !== 'string') throw new Error(frontendString('captchaIncomplete', 'Security verification could not be completed. Please try again.'));
        submitted[challenge.type === 'turnstile' ? 'cf-turnstile-response' : 'g-recaptcha-response'] = token;
        // Make exactly one follow-up request through the normal server checks.
        return post(action, submitted);
      });
    });
  }

  function prepareAuthForm(form) {
    var popupMarker = form.querySelector('[name="sav_popup_form_nonce"]');
    if (form.getAttribute('data-ui-form') !== 'login' || !popupMarker || !form.closest('[data-ui-woo-popup]')) return prepareCaptcha(form);

    // The public page can outlive both tokens. Refresh them before sending credentials.
    var body = new URLSearchParams();
    body.set('action', 'hmdia_registration_popup_login_nonces');
    body.set('page_url', window.location.href);
    return HMDIA_Registration_Compat.request(HMDIA_Login_Frontend.ajaxUrl, {
      method: 'POST',
      mode: 'same-origin',
      credentials: 'same-origin',
      cache: 'no-store',
      redirect: 'error',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString()
    }).then(function (response) {
      if (!response.ok) throw invalidAjaxResponse();
      return response.json();
    }).then(function (result) {
      if (!result.success || !result.data || typeof result.data.nonce !== 'string' || !result.data.nonce || typeof result.data.popupNonce !== 'string' || !result.data.popupNonce) throw invalidAjaxResponse();
      HMDIA_Login_Frontend.nonce = result.data.nonce;
      popupMarker.value = result.data.popupNonce;
      return prepareCaptcha(form);
    });
  }

  function prepareCaptcha(form) {
    if (!form || !window.HMDIA_Login_Frontend) return Promise.resolve();

    if (form.querySelector('[data-ui-captcha="turnstile"]')) {
      var widget = form.querySelector('[data-ui-captcha="turnstile"]');
      if (!window.turnstile || typeof window.turnstile.render !== 'function') {
        return Promise.reject(new Error((HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.captchaLoading) || 'Security verification is still loading. Please try again.'));
      }
      renderTurnstileWidgets();
      var response = form.querySelector('[name="cf-turnstile-response"]');
      if (!response || !response.value) {
        return Promise.reject(new Error((HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.captchaRequired) || 'Please complete the security verification.'));
      }
    }

    var input = form.querySelector('[data-ui-recaptcha-v3]');
    if (HMDIA_Login_Frontend.captchaProvider !== 'recaptcha_v3' && !(input && input.getAttribute('data-sitekey'))) return Promise.resolve();
    if (!input) return Promise.resolve();
    var action = input.getAttribute('data-action') || 'sav_form';
    var siteKey = input.getAttribute('data-sitekey') || HMDIA_Login_Frontend.recaptchaV3SiteKey;
    return new Promise(function (resolve, reject) {
      var attempts = 0;
      function executeWhenReady() {
        attempts += 1;
        if (!siteKey) {
          reject(new Error(frontendString('captchaUnconfigured', 'Security verification is not configured.')));
          return;
        }
        if (!window.grecaptcha || typeof window.grecaptcha.ready !== 'function' || typeof window.grecaptcha.execute !== 'function') {
          if (attempts < 50) { setTimeout(executeWhenReady, 100); return; }
          reject(new Error((HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.captchaLoading) || 'Security verification is still loading. Please try again.'));
          return;
        }
        window.grecaptcha.ready(function () {
          window.grecaptcha.execute(siteKey, { action: action }).then(function (token) {
            input.value = token || '';
            if (!input.value) reject(new Error(frontendString('captchaIncomplete', 'Security verification could not be completed. Please try again.')));
            else resolve();
          }).catch(reject);
        });
      }
      executeWhenReady();
    });
  }

  function formData(form) {
    var out = {};
    var params = new URLSearchParams();
    if (window.HMDIA_Registration_Compat && typeof HMDIA_Registration_Compat.appendFormToParams === 'function') HMDIA_Registration_Compat.appendFormToParams(form, params);
    var encoded = params.toString();
    if (!encoded) return out;
    encoded.split('&').forEach(function (pair) {
      if (!pair) return;
      var parts = pair.split('=');
      var decode = function (value) { try { return decodeURIComponent(String(value || '').replace(/\+/g, ' ')); } catch (e) { return value || ''; } };
      var key = decode(parts.shift());
      var value = decode(parts.join('='));
      if (!Object.prototype.hasOwnProperty.call(out, key)) out[key] = value;
      else if (Array.isArray(out[key])) out[key].push(value);
      else out[key] = [out[key], value];
    });
    return out;
  }

  function status(form, message, type) {
    var el = form.querySelector('.ui-status, .ui-native-captcha-status');
    if (!el) return;
    el.className = 'ui-status' + (type ? ' is-' + type : '');
    if (message && type === 'success' && form.hasAttribute('data-ui-contact-form')) {
      var icon = document.createElement('span');
      icon.className = 'hmdia-contact-success-icon';
      icon.setAttribute('aria-hidden', 'true');
      var label = document.createElement('span');
      label.textContent = message;
      el.replaceChildren(icon, label);
    } else {
      el.textContent = message || '';
    }
  }

  function passkeyStatus(el, message, type) {
    if (!el) return;
    el.hidden = !message;
    el.textContent = message || '';
    el.className = 'ui-passkey-status' + (type ? ' is-' + type : '');
  }

  function frontendString(name, fallback) {
    return HMDIA_Login_Frontend && HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings[name] ? HMDIA_Login_Frontend.strings[name] : fallback;
  }

  function ensurePasskeySupport() {
    if (!window.PublicKeyCredential || !passkeyRuntime() || typeof passkeyRuntime().get !== 'function') {
      throw new Error(frontendString('passkeyUnavailable', 'Passkeys are not supported by this browser or device.'));
    }
  }

  function requestedRedirect() {
    try {
      return window.HMDIA_Registration_Compat && typeof HMDIA_Registration_Compat.queryParam === 'function' ? HMDIA_Registration_Compat.queryParam('redirect_to', window.location.href) : '';
    } catch (e) {
      return '';
    }
  }

  function loading(form, state) {
    var btn = form.querySelector('.ui-submit');
    if (!btn) return;
    btn.disabled = !!state;
    btn.classList.toggle('is-loading', !!state);
    if (form.hasAttribute('data-ui-contact-form')) {
      form.toggleAttribute('data-hmdia-contact-submitting', !!state);
      if (state) btn.setAttribute('aria-busy', 'true');
      else btn.removeAttribute('aria-busy');
    }
  }

  function switchView(root, name) {
    if (name !== 'verify-link') {
      var linkButton = root.querySelector('[data-ui-resend-link]');
      if (linkButton) clearLinkSession(linkButton);
    }
    root.querySelectorAll('.ui-view').forEach(function (view) {
      view.classList.toggle('active', view.getAttribute('data-view') === name);
    });
    // Popup password-reset screens deliberately use the Login assignment.
    // All other popup authentication screens keep the Popup assignment.
    var popupStyle = root.getAttribute('data-ui-popup-form-style');
    var loginStyle = root.getAttribute('data-ui-login-form-style');
    if (popupStyle && loginStyle) {
      root.setAttribute('style', name === 'reset-request' || name === 'reset-new' ? loginStyle : popupStyle);
      if (typeof window.CustomEvent === 'function') root.dispatchEvent(new CustomEvent('sav:popup-form-resized', { bubbles: true }));
    }
  }

  // Keep the open code step in this tab, so a reload can show it again.
  var verificationStorageKey = 'hmdia_registration_code_step';

  function verificationPlace(root) {
    return window.location.pathname + window.location.search + '|' + Array.prototype.indexOf.call(document.querySelectorAll('[data-ui-root]'), root);
  }

  function savedVerification() {
    try { return JSON.parse(window.sessionStorage.getItem(verificationStorageKey) || 'null'); } catch (e) { return null; }
  }

  function saveVerification(root, data) {
    try {
      window.sessionStorage.setItem(verificationStorageKey, JSON.stringify({
        place: verificationPlace(root),
        sent: Date.now(),
        data: { token: data.token, email: data.email, channel: data.channel, restart_view: data.restart_view }
      }));
    } catch (e) {}
  }

  function forgetVerification() {
    try { window.sessionStorage.removeItem(verificationStorageKey); } catch (e) {}
  }

  function restoreVerification(root) {
    var saved = savedVerification();
    var view = root.querySelector('[data-view="verify"]');
    if (!view || !saved || !saved.data || !saved.data.token || saved.place !== verificationPlace(root)) return;
    beginVerification(root, saved.data, saved.sent);
    var popup = root.closest('[data-ui-woo-popup]');
    var popupView = root.closest('[data-ui-woo-popup-view]');
    if (popup && popupView) popup.setAttribute('data-hmdia-popup-default-tab', popupView.getAttribute('data-ui-woo-popup-view'));
    requestVerificationStatus(saved.data.token).then(function (state) {
      var result = state.data || {};
      if (state.success && result.completed) {
        forgetVerification();
        if (result.response && result.response.approval_pending === true) completePendingRegistration(root, view.querySelector('form'), result.response.message);
        else finish(result.response);
      } else if (result.code === 'invalid_flow' || result.code === 'email_code_restart_required') {
        forgetVerification();
        switchView(root, saved.data.restart_view || 'login');
      }
    }).catch(function () { /* The code box still works once the connection is back. */ });
  }

  function beginVerification(root, data, sentAt) {
    var view = root.querySelector('[data-view="verify"]');
    if (!view) return;
    if (!sentAt) saveVerification(root, data);
    var token = view.querySelector('[name="flow_token"]');
    var email = view.querySelector('[data-ui-email]');
    var title = view.querySelector('[data-ui-verification-title]');
    var copy = view.querySelector('[data-ui-verification-copy]');
    var label = view.querySelector('[data-ui-verification-label]');
    var resend = view.querySelector('[data-ui-resend]');
    var code = view.querySelector('[name="code"]');
    var submit = view.querySelector('.ui-submit');
    var restartWrap = view.querySelector('[data-ui-verification-restart-wrap]');
    var back = view.querySelector('[data-ui-verification-back]');
    var isSms = data.channel === 'sms';
    var restartView = data.restart_view || 'login';
    view.setAttribute('data-ui-restart-view', restartView);
    if (back) {
      var backLabel = back.getAttribute(restartView === 'register' ? 'data-ui-registration-label' : 'data-ui-login-label') || (restartView === 'register' ? '← Back to registration' : '← Back to login');
      back.textContent = backLabel;
    }
    if (submit) submit.disabled = false;
    if (restartWrap) restartWrap.hidden = true;
    if (resend) resend.hidden = false;
    if (token) token.value = data.token || '';
    if (email) email.textContent = data.email || '';
    if (title) title.textContent = isSms ? frontendString('enterSmsOtp', 'Enter SMS OTP') : frontendString('enterEmailOtp', 'Enter Email OTP');
    if (copy) copy.textContent = isSms ? frontendString('smsOtpSentTo', 'Enter the SMS OTP sent to') : frontendString('emailOtpSentTo', 'Enter the Email OTP sent to');
    if (label) label.textContent = isSms ? frontendString('smsOtp', 'SMS OTP') : frontendString('emailOtp', 'Email OTP');
    if (resend) {
      var resendLabel = resend.getAttribute(isSms ? 'data-ui-sms-label' : 'data-ui-email-label') || (isSms ? 'Resend SMS OTP' : 'Resend Email OTP');
      resend.setAttribute('data-ui-resend-base', resendLabel);
      resend.textContent = resendLabel;
    }
    if (code) { code.value = ''; setTimeout(function () { code.focus(); }, 50); }
    switchView(root, 'verify');
    var form = view.querySelector('form');
    if (form) status(form, data.message || '', 'success');
    cooldown(root, sentAt);
  }

  function clearLinkSession(button) {
    clearInterval(button._savTimer);
    var session = button._resendSession;
    if (session && session.channel) session.channel.close();
    button._resendSession = null;
  }

  function linkCountdown(button, seconds) {
    clearInterval(button._savTimer);
    var end = Date.now() + Math.max(0, parseInt(seconds, 10) || 0) * 1000;
    var label = button._resendSession.label;
    function tick() {
      var left = Math.max(0, Math.ceil((end - Date.now()) / 1000));
      button.disabled = left > 0;
      button.textContent = label + (left ? ' (' + left + 's)' : '');
      if (!left || !button.isConnected) clearInterval(button._savTimer);
    }
    tick();
    if (button.disabled) button._savTimer = setInterval(tick, 1000);
  }

  function resendVerificationLink(button) {
    var session = button._resendSession;
    if (!session || button.disabled) return;
    var view = button.closest('[data-view="verify-link"]');
    var notice = view.querySelector('.ui-magic-link-waiting');
    if (notice) notice.hidden = true;
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    status(view, '', '');
    post('hmdia_registration_resend_link', { flow_token: session.token }).then(function (res) {
      if (button._resendSession !== session) return;
      button.removeAttribute('aria-busy');
      var data = res.data || {};
      status(view, data.message || HMDIA_Login_Frontend.strings.genericError, res.success ? 'success' : 'error');
      if (data.code === 'invalid_flow') {
        button.hidden = true;
        clearLinkSession(button);
        return;
      }
      linkCountdown(button, data.resend_after || data.retry_after);
      if (res.success && session.channel) session.channel.postMessage(Date.now() + data.resend_after * 1000);
    }).catch(function () {
      if (button._resendSession !== session) return;
      button.removeAttribute('aria-busy');
      button.disabled = false;
      status(view, HMDIA_Login_Frontend.strings.genericError, 'error');
    });
  }

  function beginLinkVerification(root, data) {
    var view = root.querySelector('[data-view="verify-link"]');
    if (!view) return;
    var email = view.querySelector('[data-ui-link-email]');
    var title = view.querySelector('[data-ui-link-title]');
    var prefix = view.querySelector('[data-ui-link-prefix]');
    var copy = view.querySelector('[data-ui-link-copy]');
    if (email) email.textContent = data.email || '';
    if (title && data.link_title) title.textContent = data.link_title;
    if (prefix && data.link_prefix) prefix.textContent = data.link_prefix;
    if (copy && data.link_copy) copy.textContent = data.link_copy;
    // The same view also presents passwordless sign-in, which has no registration handle.
    var actions = view.querySelector('[data-ui-link-actions]');
    var button = view.querySelector('[data-ui-resend-link]');
    var notice = view.querySelector('.ui-magic-link-waiting');
    if (notice) notice.hidden = false;
    if (actions && button) {
      clearLinkSession(button);
      button.removeAttribute('aria-busy');
      actions.hidden = !data.resend_token;
      button.hidden = actions.hidden;
      status(view, '', '');
      if (data.resend_token) {
        if (!button._resendLabel) button._resendLabel = button.textContent;
        button._resendSession = { token: data.resend_token, label: button._resendLabel };
        linkCountdown(button, data.resend_after);
        // Keep open tabs in sync without storing credentials or broadcasting the handle.
        // The server enforces the same delay even when channels are unavailable.
        if (window.BroadcastChannel && data.resend_group) {
          var session = button._resendSession;
          try {
            session.channel = new BroadcastChannel('hmdia-registration-' + data.resend_group);
            session.channel.onmessage = function (event) {
              var left = Math.ceil((event.data - Date.now()) / 1000);
              if (button._resendSession === session && left > 0 && left <= 300) linkCountdown(button, left);
            };
          } catch (e) { /* The current browser may limit cross-tab communication. */ }
        }
      }
    }
    switchView(root, 'verify-link');
  }

  function beginTwoFactor(root, data) {
    var view = root.querySelector('[data-view="two-factor"]');
    if (!view) return;
    var methods = Array.isArray(data.methods) ? data.methods : String(data.methods || '').split(',').filter(Boolean);
    var token = view.querySelector('[name="flow_token"]');
    var codeWrap = view.querySelector('[data-ui-2fa-code-wrap]');
    var passkeyWrap = view.querySelector('[data-ui-2fa-passkey-wrap]');
    var chooser = view.querySelector('[data-ui-2fa-method-chooser]');
    var changeMethod = view.querySelector('[data-ui-2fa-change-method]');
    var codeInput = view.querySelector('[name="code"]');
    var form = view.querySelector('[data-ui-form="two-factor"]');
    var smsResend = view.querySelector('[data-ui-2fa-sms-resend]');
    if (token) token.value = data.token || '';
    if (codeWrap) codeWrap.hidden = true;
    if (passkeyWrap) passkeyWrap.hidden = true;
    if (smsResend) smsResend.hidden = true;
    if (changeMethod) changeMethod.hidden = true;
    if (codeInput) {
      codeInput.required = false;
      codeInput.value = '';
    }
    if (chooser) {
      chooser.hidden = false;
      chooser.innerHTML = '';
      var labels = {
        totp: frontendString('authenticatorApp', 'Authenticator app'),
        passkey: frontendString('passkey', 'Passkey'),
        sms: frontendString('smsOtp', 'SMS OTP'),
        email: frontendString('emailOtp', 'Email OTP'),
        recovery: frontendString('recoveryCode', 'Recovery code')
      };
      methods.forEach(function (method) {
        if (!labels[method]) return;
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'ui-2fa-method-button' + (method === 'recovery' ? ' is-recovery' : '');
        button.setAttribute('data-ui-2fa-method-choice', method);
        button.textContent = labels[method];
        chooser.appendChild(button);
      });
    }
    switchView(root, 'two-factor');
    if (form) status(form, data.message || '', 'success');
  }

  function selectTwoFactorMethod(root, method) {
    var view = root.querySelector('[data-view="two-factor"]');
    var form = view ? view.querySelector('[data-ui-form="two-factor"]') : null;
    var token = form ? form.querySelector('[name="flow_token"]') : null;
    var chooser = view ? view.querySelector('[data-ui-2fa-method-chooser]') : null;
    var codeWrap = view ? view.querySelector('[data-ui-2fa-code-wrap]') : null;
    var codeLabel = view ? view.querySelector('[data-ui-2fa-code-label]') : null;
    var codeInput = form ? form.querySelector('[name="code"]') : null;
    var passkeyWrap = view ? view.querySelector('[data-ui-2fa-passkey-wrap]') : null;
    var resend = view ? view.querySelector('[data-ui-2fa-sms-resend]') : null;
    var changeMethod = view ? view.querySelector('[data-ui-2fa-change-method]') : null;
    if (!token || !token.value || !method) return;
    if (chooser) chooser.querySelectorAll('button').forEach(function (button) { button.disabled = true; });
    post('sav_2fa_select_method', { flow_token: token.value, method: method }).then(function (res) {
      if (!res.success) throw new Error((res.data && res.data.message) || HMDIA_Login_Frontend.strings.genericError);
      if (chooser) { chooser.hidden = true; chooser.querySelectorAll('button').forEach(function (button) { button.disabled = false; }); }
      if (changeMethod) changeMethod.hidden = false;
      if (form) status(form, (res.data && res.data.message) || '', 'success');
      if (method === 'passkey') {
        if (passkeyWrap) passkeyWrap.hidden = false;
        var passkey = view.querySelector('[data-ui-2fa-passkey]');
        if (passkey) passkey.click();
        return;
      }
      if (passkeyWrap) passkeyWrap.hidden = true;
      if (codeWrap) codeWrap.hidden = false;
      var recoveryLabel = frontendString('recoveryCode', 'Recovery code');
      if (codeLabel) codeLabel.textContent = method === 'totp' ? frontendString('authenticatorCode', 'Authenticator code') : (method === 'sms' ? frontendString('smsOtp', 'SMS OTP') : (method === 'email' ? frontendString('emailOtp', 'Email OTP') : recoveryLabel));
      if (codeInput) {
        codeInput.required = true;
        codeInput.value = '';
        codeInput.setAttribute('inputmode', method === 'recovery' ? 'text' : 'numeric');
        codeInput.placeholder = method === 'recovery' ? recoveryLabel : frontendString('oneTimeCode', 'One-time code');
        window.setTimeout(function () { codeInput.focus(); }, 50);
      }
      if (resend) resend.hidden = method !== 'sms' && method !== 'email';
    }).catch(function (error) {
      if (chooser) chooser.querySelectorAll('button').forEach(function (button) { button.disabled = false; });
      if (form) status(form, (error && error.message) || HMDIA_Login_Frontend.strings.genericError, 'error');
    });
  }

  function cooldown(root, sentAt) {
    var btn = root.querySelector('[data-ui-resend]');
    if (!btn) return;
    var remaining = parseInt(HMDIA_Login_Frontend.resendSeconds, 10) || 60;
    if (sentAt) remaining -= Math.max(0, Math.floor((Date.now() - sentAt) / 1000));
    var baseLabel = btn.getAttribute('data-ui-resend-base') || HMDIA_Login_Frontend.strings.resend;
    if (btn._savTimer) clearInterval(btn._savTimer);
    btn.disabled = remaining > 0;
    btn.textContent = remaining > 0 ? baseLabel + ' (' + remaining + 's)' : baseLabel;
    if (remaining <= 0) return;
    btn._savTimer = setInterval(function () {
      remaining -= 1;
      if (remaining <= 0) {
        clearInterval(btn._savTimer);
        btn.disabled = false;
        btn.textContent = baseLabel;
      } else {
        btn.textContent = baseLabel + ' (' + remaining + 's)';
      }
    }, 1000);
  }

  function expireVerification(root, form, message) {
    forgetVerification();
    var view = root.querySelector('[data-view="verify"]');
    if (!view) return;
    var submit = view.querySelector('.ui-submit');
    var resend = view.querySelector('[data-ui-resend]');
    var restartWrap = view.querySelector('[data-ui-verification-restart-wrap]');
    if (submit) submit.disabled = true;
    if (resend) {
      resend.hidden = true;
      resend.disabled = true;
      if (resend._savTimer) clearInterval(resend._savTimer);
    }
    if (restartWrap) restartWrap.hidden = false;
    if (form) status(form, message || frontendString('verificationExpired', 'This verification session has expired. Please start again.'), 'error');
  }

  function resetCaptcha(form) {
    var widget = form ? form.querySelector('[data-ui-captcha]') : null;
    if (!widget) return;
    var id = widget.getAttribute('data-ui-widget-id');
    var provider = widget.getAttribute('data-ui-captcha');
    if (provider === 'turnstile' && window.turnstile && typeof window.turnstile.reset === 'function' && id) {
      try { window.turnstile.reset(id); } catch (e) {}
    }
  }

  function completePendingRegistration(root, form, message) {
    root.querySelectorAll('[data-ui-form="register"], [data-ui-form="verify"]').forEach(function (registrationForm) {
      registrationForm.reset();
    });
    var token = root.querySelector('[data-ui-form="verify"] [name="flow_token"]');
    if (token) token.value = '';
    var resend = root.querySelector('[data-ui-resend]');
    if (resend) {
      clearInterval(resend._savTimer);
      resend.hidden = true;
    }
    var heading = root.querySelector('[data-view="approval-pending"] h2');
    if (heading) {
      switchView(root, 'approval-pending');
      heading.focus();
    } else {
      var submit = form.querySelector('.ui-submit');
      if (submit) submit.disabled = true;
      status(form, message, 'success');
    }
  }

  function finish(data) {
    if (data && data.popup_authenticated && data.popup_stay) {
      var popup = document.querySelector('[data-ui-woo-popup]');
      if (popup) popup.dispatchEvent(new Event('hmdia:close-popup-after-sign-in'));
      try { window.dispatchEvent(new CustomEvent('hmdia:popup-authenticated', { detail: data })); } catch (e) {}
      return;
    }
    if (data && data.redirect) {
      if (data.popup_authenticated && new URL(data.redirect, window.location.href).href === window.location.href) {
        window.location.reload();
        return;
      }
      window.location.assign(data.redirect);
    } else {
      var cleanUrl = window.HMDIA_Registration_Compat && typeof HMDIA_Registration_Compat.updateQuery === 'function'
        ? HMDIA_Registration_Compat.updateQuery(window.location.href, '', null, ['hmdia_registration_reset', 'sav_reset', 'key', 'login'])
        : window.location.href;
      window.location.assign(cleanUrl);
    }
  }

  var alternateMethodsIdSequence = 0;

  function ensureAlternateMethodsId(el, base) {
    var duplicate = false;
    if (el.id) document.querySelectorAll('[id]').forEach(function (candidate) {
      if (candidate !== el && candidate.id === el.id) duplicate = true;
    });
    if (el.id && !duplicate) return el.id;
    var id = base;
    while (document.getElementById(id)) id = base + '-' + (++alternateMethodsIdSequence);
    el.id = id;
    return id;
  }

  function labelAlternateMethods(switcher) {
    if (switcher.hmdiaAlternateMethodsLabeled) return;
    var menu = switcher.querySelector('[data-ui-auth-method-menu]');
    var heading = switcher.querySelector('[data-ui-auth-method-heading]');
    if (!menu || !heading) return;
    var menuId = ensureAlternateMethodsId(menu, 'hmdia-alternate-methods');
    menu.setAttribute('aria-labelledby', ensureAlternateMethodsId(heading, menuId + '-heading'));
    switcher.hmdiaAlternateMethodsLabeled = true;
  }

  function applyLoginAuthMethod(root, method, initialRender) {
    var form = root.querySelector('[data-ui-form="login"]');
    if (!form || form.hasAttribute('data-ui-primary-passkey-pending')) return;

    var methodInput = form.querySelector('[data-ui-auth-method]');
    var passwordWrap = form.querySelector('[data-ui-password-method-field]');
    var passwordInput = passwordWrap ? passwordWrap.querySelector('[name="password"]') : null;
    var submit = form.querySelector('[data-ui-auth-submit]');
    var note = root.querySelector('[data-ui-auth-method-note]');
    var identityGroups = form.querySelectorAll('[data-ui-login-identity-group]');
    var allowed = ['password', 'email_code', 'magic_link', 'sms_code', 'passkey'];

    if (allowed.indexOf(method) === -1) return;
    if (form.hmdiaCancelBrowserCheck) form.hmdiaCancelBrowserCheck();
    if (methodInput) methodInput.value = method;

    var identityKey = method === 'sms_code' ? 'phone' : ((method === 'email_code' || method === 'magic_link' || method === 'passkey') ? 'email' : 'primary');
    var activeIdentityInput = null;
    identityGroups.forEach(function (group) {
      var active = group.hasAttribute('data-ui-login-identity-' + identityKey);
      group.hidden = !active;
      group.disabled = !active;
      group.querySelectorAll('input, select, textarea').forEach(function (input) {
        input.disabled = !active;
      });
      if (active) activeIdentityInput = group.querySelector('input:not([type="hidden"])');
    });

    if (passwordWrap) passwordWrap.hidden = method !== 'password';
    if (passwordInput) {
      passwordInput.required = method === 'password';
      passwordInput.disabled = method !== 'password';
      if (method !== 'password') passwordInput.value = '';
    }

    if (submit) {
      var key = method === 'email_code' ? 'data-ui-label-email-code' : (method === 'magic_link' ? 'data-ui-label-magic-link' : (method === 'sms_code' ? 'data-ui-label-sms-code' : (method === 'passkey' ? 'data-ui-label-passkey' : 'data-ui-label-password')));
      var label = submit.getAttribute(key) || '';
      var span = submit.querySelector('span');
      if (span && label) span.textContent = label;
    }

    if (note) {
      var noteKey = method === 'email_code' ? 'data-ui-note-email-code' : (method === 'magic_link' ? 'data-ui-note-magic-link' : (method === 'sms_code' ? 'data-ui-note-sms-code' : (method === 'passkey' ? 'data-ui-note-passkey' : '')));
      var noteText = noteKey ? (note.getAttribute(noteKey) || '') : '';
      note.textContent = noteText;
      note.hidden = !noteText;
    }

    root.querySelectorAll('[data-ui-auth-method-value]').forEach(function (button) {
      button.hidden = button.getAttribute('data-ui-auth-method-value') === method;
    });

    status(form, '', '');
    passkeyStatus(root.querySelector('[data-ui-passkey-login-status]'), '', '');
    // Start in the first empty field. On a touch screen, focus on page load would open the keyboard.
    var focusInput = method === 'password' && passwordInput && activeIdentityInput && activeIdentityInput.value ? passwordInput : activeIdentityInput;
    if (!focusInput || (initialRender && window.matchMedia && window.matchMedia('(pointer: coarse)').matches)) return;
    window.setTimeout(function () {
      if (initialRender) {
        // Leave focus where the visitor or browser has already placed it.
        var focused = document.activeElement;
        if (focused && focused !== document.body && focused !== document.documentElement) return;
        if (!methodInput || methodInput.value !== method ||
            !document.documentElement.contains(focusInput) || focusInput.matches(':disabled') ||
            !focusInput.getClientRects().length || window.getComputedStyle(focusInput).visibility !== 'visible') return;
      }
      focusInput.focus();
    }, 30);
  }

  function submitPasskeyLogin(root, loginForm) {
    if (loginForm.hasAttribute('data-ui-primary-passkey-pending')) return;
    var emailGroup = loginForm.querySelector('[data-ui-login-identity-email]');
    var emailInput = emailGroup ? emailGroup.querySelector('[name="login"]') : null;
    var email = emailInput ? String(emailInput.value || '').replace(/^\s+|\s+$/g, '') : '';
    if (!emailInput || emailGroup.disabled || !email || email.length > 254 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      status(loginForm, frontendString('passkeyEmailRequired', 'Enter a valid email address for your account.'), 'error');
      if (emailInput) emailInput.focus();
      return;
    }
    var passkeyLogin = root.querySelector('[data-ui-passkey-login]');
    var loginStatus = root.querySelector('[data-ui-passkey-login-status]');
    status(loginForm, '', '');
    try { ensurePasskeySupport(); } catch (error) { passkeyStatus(loginStatus, error.message, 'error'); return; }
    loginForm.setAttribute('data-ui-primary-passkey-pending', '1');
    if (passkeyLogin) passkeyLogin.disabled = true;
    loading(loginForm, true);
    passkeyStatus(loginStatus, frontendString('passkeyWorking', 'Waiting for your passkey…'), '');
    var remember = loginForm.querySelector('[name="remember"]') && loginForm.querySelector('[name="remember"]').checked;
    var sourceContextInput = loginForm.querySelector('[name="sav_context"]');
    var sourceContext = sourceContextInput ? sourceContextInput.value : '';
    var popupLoginInput = loginForm.querySelector('[name="sav_popup_login"]');
    var popupLogin = popupLoginInput && popupLoginInput.value === '1' ? '1' : '';
    var passkeyReturnUrl = requestedRedirect();
    if (sourceContext && !passkeyReturnUrl) passkeyReturnUrl = window.location.href;
    function passkeyLoginData() {
      var fields = formData(loginForm);
      var data = {};
      ['website', 'sav_hp_company_website', 'cf-turnstile-response', 'g-recaptcha-response', 'sav_context', 'sav_popup_form', 'sav_popup_form_nonce'].forEach(function (name) {
        if (Object.prototype.hasOwnProperty.call(fields, name)) data[name] = fields[name];
      });
      return data;
    }
    function passkeyLoginError(res) {
      if (res.data && res.data.challenge) installSecurityChallenge(loginForm, res.data.challenge);
      return new Error((res.data && res.data.message) || HMDIA_Login_Frontend.strings.genericError);
    }
    prepareAuthForm(loginForm).then(function () {
      var data = passkeyLoginData();
      data.context = 'passwordless';
      data.login = email;
      data.remember = remember ? '1' : '';
      data.return_url = passkeyReturnUrl;
      data.source_context = sourceContext;
      data.sav_popup_login = popupLogin;
      return post('sav_passkey_auth_options', data);
    })
      .then(function (res) {
        if (!res.success) throw passkeyLoginError(res);
        return passkeyRuntime().get(res.data.options).then(function (credential) { return { token: res.data.token, credential: credential }; });
      })
      .then(function (request) {
        return prepareCaptcha(loginForm).then(function () {
          var data = passkeyLoginData();
          data.token = request.token;
          data.credential = JSON.stringify(request.credential);
          return post('sav_passkey_auth_finish', data);
        });
      })
      .then(function (res) {
        resetCaptcha(loginForm);
        if (!res.success) throw passkeyLoginError(res);
        if (res.data && res.data.two_factor) {
          loading(loginForm, false);
          loginForm.removeAttribute('data-ui-primary-passkey-pending');
          if (passkeyLogin) passkeyLogin.disabled = false;
          passkeyStatus(loginStatus, '', '');
          if (root.querySelector('[data-view="two-factor"]')) {
            beginTwoFactor(root, res.data);
            var pendingForm = root.querySelector('[data-ui-form="two-factor"]');
            if (pendingForm) pendingForm.setAttribute('data-ui-primary-passkey-token', res.data.token || '');
          }
          else if (res.data.two_factor_url) window.location.assign(res.data.two_factor_url);
          else throw new Error(HMDIA_Login_Frontend.strings.genericError);
          return;
        }
        passkeyStatus(loginStatus, (res.data && res.data.message) || '', 'success');
        var result = res.data || {};
        if (result.enrollment_redirect) result.redirect = result.enrollment_redirect;
        loading(loginForm, false);
        loginForm.removeAttribute('data-ui-primary-passkey-pending');
        if (passkeyLogin) passkeyLogin.disabled = false;
        finish(result);
      })
      .catch(function (error) {
        loading(loginForm, false);
        resetCaptcha(loginForm);
        passkeyStatus(loginStatus, (error && error.message) || frontendString('passkeyCancelled', 'Passkey verification was cancelled or unavailable.'), 'error');
        loginForm.removeAttribute('data-ui-primary-passkey-pending');
        if (passkeyLogin) passkeyLogin.disabled = false;
      });
  }

  function completePasswordReset(root, form) {
    form.setAttribute('data-ui-reset-complete', '1');
    form.querySelectorAll('input[name="password"], input[name="password_confirm"]').forEach(function (input) {
      input.value = '';
      input.removeAttribute('value');
      input.disabled = true;
      input.required = false;
      var field = input.closest('.ui-field-front');
      if (field) field.hidden = true;
    });
    var submit = form.querySelector('[data-ui-reset-submit]');
    if (submit) { submit.hidden = true; submit.disabled = true; }
    var view = form.closest('[data-view="reset-new"]');
    var title = view && view.querySelector('[data-ui-reset-title]');
    var instructions = view && view.querySelector('[data-ui-reset-instructions]');
    if (title) title.textContent = title.getAttribute('data-success-title') || title.textContent;
    if (instructions) instructions.hidden = true;
    var signIn = form.querySelector('[data-ui-reset-login]');
    if (signIn) { signIn.hidden = false; signIn.focus(); }
    try {
      var cleanUrl = window.HMDIA_Registration_Compat && typeof HMDIA_Registration_Compat.updateQuery === 'function'
        ? HMDIA_Registration_Compat.updateQuery(window.location.href, '', null, ['hmdia_registration_reset', 'sav_reset', 'key', 'login'])
        : window.location.href;
      window.history.replaceState({}, '', cleanUrl);
    } catch (error) {}
  }

  function fitGoogleButtons(root) {
    var targets = root.querySelectorAll('[data-ui-auth-method-menu] [data-hmdia-google-purpose="login"] .hmdia-google-button-target');
    targets.forEach(function (target) {
      function fitButtons() {
        var available = target.clientWidth;
        if (!available) return;

        Array.from(target.children).forEach(function (button) {
          var frames = button.matches('iframe') ? [button] : button.querySelectorAll('iframe');
          if (!frames.length) return;

          frames.forEach(function (frame) {
            var width = frame.style.width;
            // Keep the provider's iframe wide enough for its contents and gutters.
            if (width.endsWith('px') && frame.style.getPropertyPriority('width') !== 'important') {
              frame.style.setProperty('width', width, 'important');
            }
          });

          // Scale the whole embed if its natural width exceeds the slot.
          var width = button.offsetWidth;
          var scale = width > available ? String(available / width) : '';
          if (button.style.scale !== scale) {
            button.style.transformOrigin = scale ? 'center top' : '';
            button.style.scale = scale;
          }
        });
      }

      if (window.MutationObserver) {
        new MutationObserver(fitButtons).observe(target, {
          childList: true, subtree: true, attributes: true, attributeFilter: ['style']
        });
      }
      if (window.ResizeObserver) {
        new ResizeObserver(fitButtons).observe(target);
      }
      fitButtons();
    });
  }


  function initRoot(root) {
    fitGoogleButtons(root);
    if (!window.HMDIA_Login_Frontend || !HMDIA_Login_Frontend.ajaxUrl || !HMDIA_Login_Frontend.nonce || !window.HMDIA_Registration_Compat || typeof HMDIA_Registration_Compat.formReady !== 'function' || typeof HMDIA_Registration_Compat.appendFormToParams !== 'function') return;
    root.addEventListener('click', function (e) {
      var passwordToggle = e.target.closest('[data-ui-password-toggle]');
      if (passwordToggle) {
        e.preventDefault();
        var field = passwordToggle.closest('.ui-password-field');
        var input = field ? field.querySelector('input') : null;
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        passwordToggle.setAttribute('aria-pressed', show ? 'true' : 'false');
        passwordToggle.setAttribute('aria-label', show ? ((HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.hidePassword) || 'Hide password') : ((HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.showPassword) || 'Show password'));
        input.focus();
        return;
      }
      var switcher = e.target.closest('[data-ui-switch]');
      if (switcher) {
        e.preventDefault();
        switchView(root, switcher.getAttribute('data-ui-switch'));
        if (switcher.hasAttribute('data-ui-reset-login')) {
          var loginInput = root.querySelector('[data-view="login"] input:not([type="hidden"]):not(:disabled)');
          if (loginInput) loginInput.focus();
        }
        return;
      }

      var authMethodChoice = e.target.closest('[data-ui-auth-method-choice]');
      if (authMethodChoice) {
        e.preventDefault();
        applyLoginAuthMethod(root, authMethodChoice.getAttribute('data-ui-auth-method-choice') || '');
        return;
      }

      var twoFactorPasskey = e.target.closest('[data-ui-2fa-passkey]');
      if (twoFactorPasskey) {
        e.preventDefault();
        var twoFactorForm = root.querySelector('[data-ui-form="two-factor"]');
        var flowToken = twoFactorForm ? twoFactorForm.querySelector('[name="flow_token"]') : null;
        if (!flowToken || !flowToken.value) return;
        try { ensurePasskeySupport(); } catch (error) { if (twoFactorForm) status(twoFactorForm, error.message, 'error'); return; }
        twoFactorPasskey.disabled = true;
        twoFactorPasskey.classList.add('is-loading');
        if (twoFactorForm) status(twoFactorForm, frontendString('passkeyWorking', 'Waiting for your passkey…'), '');
        post('sav_passkey_auth_options', { context: 'custom_2fa', flow_token: flowToken.value })
          .then(function (res) {
            if (!res.success) throw new Error((res.data && res.data.message) || HMDIA_Login_Frontend.strings.genericError);
            return passkeyRuntime().get(res.data.options).then(function (credential) { return { token: res.data.token, credential: credential }; });
          })
          .then(function (request) {
            return post('sav_passkey_auth_finish', { token: request.token, credential: JSON.stringify(request.credential) });
          })
          .then(function (res) {
            if (!res.success) throw new Error((res.data && res.data.message) || HMDIA_Login_Frontend.strings.genericError);
            if (twoFactorForm) status(twoFactorForm, (res.data && res.data.message) || '', 'success');
            finish(res.data || {});
          })
          .catch(function (error) {
            if (twoFactorForm) status(twoFactorForm, (error && error.message) || frontendString('passkeyCancelled', 'Passkey verification was cancelled or unavailable.'), 'error');
            twoFactorPasskey.disabled = false;
            twoFactorPasskey.classList.remove('is-loading');
          });
        return;
      }

      var methodChoice = e.target.closest('[data-ui-2fa-method-choice]');
      if (methodChoice) {
        e.preventDefault();
        selectTwoFactorMethod(root, methodChoice.getAttribute('data-ui-2fa-method-choice') || '');
        return;
      }
      var changeTwoFactorMethod = e.target.closest('[data-ui-2fa-change-method]');
      if (changeTwoFactorMethod) {
        e.preventDefault();
        var twoFactorView = root.querySelector('[data-view="two-factor"]');
        var chooser = twoFactorView ? twoFactorView.querySelector('[data-ui-2fa-method-chooser]') : null;
        var codeWrap = twoFactorView ? twoFactorView.querySelector('[data-ui-2fa-code-wrap]') : null;
        var passkeyWrap = twoFactorView ? twoFactorView.querySelector('[data-ui-2fa-passkey-wrap]') : null;
        var resendButton = twoFactorView ? twoFactorView.querySelector('[data-ui-2fa-sms-resend]') : null;
        if (chooser) chooser.hidden = false;
        if (codeWrap) codeWrap.hidden = true;
        if (passkeyWrap) passkeyWrap.hidden = true;
        if (resendButton) resendButton.hidden = true;
        changeTwoFactorMethod.hidden = true;
        return;
      }

      var restartVerification = e.target.closest('[data-ui-verification-restart]');
      if (restartVerification) {
        e.preventDefault();
        forgetVerification();
        var verifyView = root.querySelector('[data-view="verify"]');
        var verifyForm = verifyView ? verifyView.querySelector('[data-ui-form="verify"]') : null;
        var tokenInput = verifyForm ? verifyForm.querySelector('[name="flow_token"]') : null;
        var codeInput = verifyForm ? verifyForm.querySelector('[name="code"]') : null;
        var targetView = verifyView ? (verifyView.getAttribute('data-ui-restart-view') || 'login') : 'login';
        if (tokenInput) tokenInput.value = '';
        if (codeInput) codeInput.value = '';
        if (verifyForm) status(verifyForm, '', '');
        switchView(root, targetView);
        return;
      }

      var backVerification = e.target.closest('[data-ui-verification-back]');
      if (backVerification) {
        e.preventDefault();
        forgetVerification();
        var backVerifyView = root.querySelector('[data-view="verify"]');
        var backVerifyForm = backVerifyView ? backVerifyView.querySelector('[data-ui-form="verify"]') : null;
        var backTokenInput = backVerifyForm ? backVerifyForm.querySelector('[name="flow_token"]') : null;
        var backCodeInput = backVerifyForm ? backVerifyForm.querySelector('[name="code"]') : null;
        var backTargetView = backVerifyView ? (backVerifyView.getAttribute('data-ui-restart-view') || 'login') : 'login';
        if (backTokenInput) backTokenInput.value = '';
        if (backCodeInput) backCodeInput.value = '';
        if (backVerifyForm) status(backVerifyForm, '', '');
        switchView(root, backTargetView);
        return;
      }

      var resendLink = e.target.closest('[data-ui-resend-link]');
      if (resendLink) {
        e.preventDefault();
        resendVerificationLink(resendLink);
        return;
      }
      var resend = e.target.closest('[data-ui-resend]');
      if (resend) {
        e.preventDefault();
        if (resend.disabled) return;
        var verify = root.querySelector('[data-ui-form="verify"]');
        var token = verify ? verify.querySelector('[name="flow_token"]') : null;
        if (!token || !token.value) return;
        resend.disabled = true;
        post('hmdia_registration_resend_code', { flow_token: token.value }).then(function (res) {
          if (res.success) {
            status(verify, res.data.message, 'success');
            cooldown(root);
            var step = savedVerification();
            if (step && step.data && step.data.token === token.value) saveVerification(root, step.data);
          } else {
            var resendMessage = (res.data && res.data.message) || HMDIA_Login_Frontend.strings.genericError;
            if (res.data && res.data.code === 'invalid_flow') {
              expireVerification(root, verify, resendMessage);
            } else {
              resend.disabled = false;
              status(verify, resendMessage, 'error');
            }
          }
        }).catch(function () {
          resend.disabled = false;
          status(verify, HMDIA_Login_Frontend.strings.genericError, 'error');
        });
      }
      var resendSms = e.target.closest('[data-ui-2fa-sms-resend]');
      if (resendSms) {
        e.preventDefault();
        if (resendSms.disabled) return;
        var twoFactor = root.querySelector('[data-ui-form="two-factor"]');
        var flowToken = twoFactor ? twoFactor.querySelector('[name="flow_token"]') : null;
        if (!flowToken || !flowToken.value) return;
        resendSms.disabled = true;
        post('sav_2fa_sms_resend', { flow_token: flowToken.value }).then(function (res) {
          if (res.success) status(twoFactor, res.data.message || '', 'success');
          else status(twoFactor, (res.data && res.data.message) || HMDIA_Login_Frontend.strings.genericError, 'error');
          window.setTimeout(function () { resendSms.disabled = false; }, 60000);
        }).catch(function () {
          resendSms.disabled = false;
          status(twoFactor, HMDIA_Login_Frontend.strings.genericError, 'error');
        });
      }
    });

    root.querySelectorAll('[data-ui-form]').forEach(function (form) {
      var termsControl = form.querySelector('[data-ui-terms-required]');
      if (termsControl) {
        termsControl.addEventListener('change', function () {
          if (!termsControl.checked) return;
          termsControl.removeAttribute('aria-invalid');
          status(form, '', '');
        });
      }
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var kind = form.getAttribute('data-ui-form');
        if (kind === 'login' && form.hmdiaCancelBrowserCheck) return;
        if (kind === 'contact' && form.hasAttribute('data-hmdia-contact-submitting')) return;
        if (kind === 'reset-new' && form.hasAttribute('data-ui-reset-complete')) return;
        if (kind === 'login' && form.hasAttribute('data-ui-primary-passkey-pending')) return;
        var fieldValidation = window.HMDIA_Registration_Field_Validation;
        if (fieldValidation && (kind === 'register' || kind === 'contact')) Array.prototype.forEach.call(form.elements, fieldValidation.prepare);
        if (!form.reportValidity()) return;
        if (kind === 'register' && termsControl && !termsControl.checked) {
          var termsMessage = (HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.termsRequired) || 'Please accept the Terms & Conditions to continue.';
          if (!fieldValidation || !fieldValidation.showServerError(form, termsControl.name, termsMessage)) {
            termsControl.setAttribute('aria-invalid', 'true');
            status(form, termsMessage, 'error');
            termsControl.focus();
          }
          return;
        }
        var selectedMethod = kind === 'login' ? form.querySelector('[data-ui-auth-method]') : null;
        if (selectedMethod && selectedMethod.value === 'passkey') {
          submitPasskeyLogin(root, form);
          return;
        }
        var actionMap = {
          register: 'hmdia_registration_register_start',
          login: 'hmdia_registration_login_start',
          verify: 'hmdia_registration_verify_code',
          'two-factor': 'sav_2fa_verify',
          'reset-request': 'hmdia_registration_reset_request',
          'reset-new': 'hmdia_registration_reset_submit',
          contact: 'hmdia_registration_contact_submit'
        };
        var action = actionMap[kind];
        if (!action) return;

        loading(form, true);
        var waiting = kind === 'contact' ? form.querySelector('.hmdia-contact-submit-waiting') : null;
        status(form, waiting ? waiting.textContent : '', waiting ? 'pending' : '');
        prepareAuthForm(form).then(function () {
          var data = formData(form);
          if ((kind === 'register' || kind === 'login' || kind === 'reset-new') && Object.prototype.hasOwnProperty.call(data, 'password_confirm') && data.password !== data.password_confirm) {
            loading(form, false);
            status(form, HMDIA_Login_Frontend.strings.passwordMatch, 'error');
            throw { savHandled: true };
          }
          if (kind === 'contact') {
            return contactRequestId(form).then(function (retryId) {
              if (form.querySelector('input[type="file"]')) return postMultipart(action, form, retryId);
              if (retryId) data.hmdia_contact_request_id = retryId;
              return post(action, data);
            });
          }
          if (kind === 'register' && form.querySelector('input[type="file"]')) return postMultipart(action, form);
          if (kind === 'login' && data.auth_method === 'password') return postPasswordLogin(form, action, data);
          return post(action, data);
        }).then(function (res) {
          loading(form, false);
          resetCaptcha(form);
          if (!res.success) {
            var passkeyFlow = kind === 'two-factor' ? form.querySelector('[name="flow_token"]') : null;
            var passkeyChallenge = passkeyFlow && passkeyFlow.value && form.getAttribute('data-ui-primary-passkey-token') === passkeyFlow.value;
            var challenge = res.data && res.data.challenge;
            if ((kind === 'login' || passkeyChallenge) && challenge && challenge.continue_login !== false) installSecurityChallenge(form, challenge);
            var responseMessage = (res.data && res.data.message) || HMDIA_Login_Frontend.strings.genericError;
            if (kind === 'verify' && res.data && (res.data.code === 'invalid_flow' || res.data.code === 'email_code_restart_required')) {
              expireVerification(root, form, responseMessage);
            } else if (fieldValidation && res.data && fieldValidation.showServerError(form, res.data.field, responseMessage)) {
              status(form, '', '');
            } else {
              status(form, responseMessage, 'error');
            }
            return;
          }

          if (kind === 'verify') forgetVerification();
          if (res.data && res.data.verification) {
            beginVerification(root, res.data);
            return;
          }
          if (res.data && res.data.link_verification) {
            beginLinkVerification(root, res.data);
            return;
          }
          if (res.data && res.data.two_factor) {
            beginTwoFactor(root, res.data);
            return;
          }
          if ((kind === 'register' || kind === 'verify') && res.data && res.data.approval_pending === true) {
            completePendingRegistration(root, form, res.data.message);
            return;
          }

          status(form, (res.data && res.data.message) || '', 'success');
          if (kind === 'contact') {
            clearContactRequest(form);
            form.reset();
          }
          if (kind === 'register' || kind === 'login' || kind === 'verify' || kind === 'two-factor') {
            setTimeout(function () { finish(res.data || {}); }, 400);
          } else if (kind === 'reset-new' && res.data && res.data.reset_done) {
            completePasswordReset(root, form);
          }
        }).catch(function (error) {
          loading(form, false);
          resetCaptcha(form);
          if (error && error.savHandled) return;
          var message = (error && error.code === 'invalid_ajax_response') ? HMDIA_Login_Frontend.strings.genericError : ((error && error.message) || HMDIA_Login_Frontend.strings.genericError);
          if (/JSON|Response|Unexpected end/i.test(String(message || ''))) message = HMDIA_Login_Frontend.strings.genericError;
          status(form, message, 'error');
        });
      });
      HMDIA_Registration_Compat.formReady(form);
    });

    var initialLoginMethod = root.querySelector('[data-ui-form="login"] [data-ui-auth-method]');
    if (initialLoginMethod && initialLoginMethod.value) {
      applyLoginAuthMethod(root, initialLoginMethod.value, true);
    }
    var initialTwoFactorView = root.querySelector('[data-view="two-factor"][data-ui-initial-2fa-token]');
    if (initialTwoFactorView && initialTwoFactorView.getAttribute('data-ui-initial-2fa-token')) {
      beginTwoFactor(root, {
        token: initialTwoFactorView.getAttribute('data-ui-initial-2fa-token'),
        methods: initialTwoFactorView.getAttribute('data-ui-initial-2fa-methods') || '',
        message: ''
      });
    } else {
      restoreVerification(root);
    }

  }

  function buildWooCaptchaFallback(scope) {
    if (!window.HMDIA_Login_Frontend || !HMDIA_Login_Frontend.captchaProvider) return null;

    var provider = HMDIA_Login_Frontend.captchaProvider;
    var wrap = document.createElement('div');
    wrap.className = 'ui-captcha ' + (provider === 'turnstile' ? 'ui-captcha-turnstile' : 'ui-captcha-v3') + ' ui-woo-captcha-fallback';
    wrap.setAttribute('data-ui-native-captcha', scope);

    if (String(scope || '').indexOf('woo_native_') === 0) {
      var scopeInput = document.createElement('input');
      scopeInput.type = 'hidden';
      scopeInput.name = 'sav_woo_captcha_scope';
      scopeInput.value = scope;
      wrap.appendChild(scopeInput);

      var scopeNonces = HMDIA_Login_Frontend.wooCaptchaScopeNonces || {};
      if (scopeNonces[scope]) {
        var scopeNonce = document.createElement('input');
        scopeNonce.type = 'hidden';
        scopeNonce.name = 'sav_woo_captcha_scope_nonce';
        scopeNonce.value = scopeNonces[scope];
        wrap.appendChild(scopeNonce);
      }
    }

    if (provider === 'turnstile') {
      if (!HMDIA_Login_Frontend.turnstileSiteKey) return null;
      var widget = document.createElement('div');
      widget.setAttribute('data-ui-captcha', 'turnstile');
      widget.setAttribute('data-sitekey', HMDIA_Login_Frontend.turnstileSiteKey);
      widget.setAttribute('data-action', 'sav_' + scope);
      wrap.appendChild(widget);
    } else if (provider === 'recaptcha_v3') {
      if (!HMDIA_Login_Frontend.recaptchaV3SiteKey) return null;
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'g-recaptcha-response';
      input.value = '';
      input.setAttribute('data-ui-recaptcha-v3', '');
      input.setAttribute('data-action', 'sav_' + scope);
      wrap.appendChild(input);
    } else {
      return null;
    }

    var statusEl = document.createElement('div');
    statusEl.className = 'ui-native-captcha-status';
    statusEl.setAttribute('aria-live', 'polite');

    var fragment = document.createDocumentFragment();
    fragment.appendChild(wrap);
    fragment.appendChild(statusEl);
    return { fragment: fragment, wrap: wrap, status: statusEl };
  }

  function insertWooLoginCaptchaFallback(form, scope) {
    if (!form || form.closest('[data-ui-root]') || form.querySelector('[data-ui-captcha], [data-ui-recaptcha-v3]')) return;
    if (!form.classList.contains('woocommerce-form-login') && !form.querySelector('[name="woocommerce-login-nonce"]') && !form.querySelector('[name="login"]')) return;
    var built = buildWooCaptchaFallback(scope);
    if (!built) return;

    var password = form.querySelector('input[name="password"]');
    var passwordRow = password && password.closest ? password.closest('.form-row, p') : null;
    var submit = form.querySelector('button[type="submit"], input[type="submit"]');
    var submitRow = submit && submit.closest ? submit.closest('.form-row, p') : null;
    var target = submitRow || (passwordRow ? passwordRow.nextSibling : null);

    if (target && target.parentNode) target.parentNode.insertBefore(built.fragment, target);
    else if (passwordRow && passwordRow.parentNode) passwordRow.parentNode.insertBefore(built.fragment, passwordRow.nextSibling);
    else form.appendChild(built.fragment);
  }

  function insertWooRegistrationCaptchaFallback(form, scope) {
    if (!form || form.closest('[data-ui-root]') || form.querySelector('[data-ui-captcha], [data-ui-recaptcha-v3]')) return;
    if (!form.classList.contains('woocommerce-form-register') && !form.querySelector('[name="woocommerce-register-nonce"]') && !form.querySelector('[name="register"]')) return;
    var built = buildWooCaptchaFallback(scope);
    if (!built) return;
    var submit = form.querySelector('button[type="submit"], input[type="submit"]');
    var submitRow = submit && submit.closest ? submit.closest('.form-row, p') : null;
    if (submitRow && submitRow.parentNode) submitRow.parentNode.insertBefore(built.fragment, submitRow);
    else form.appendChild(built.fragment);
  }

  function insertWooResetCaptchaFallback(form, scope) {
    if (!form || form.closest('[data-ui-root]') || form.querySelector('[data-ui-captcha], [data-ui-recaptcha-v3]')) return;
    if (!form.classList.contains('lost_reset_password') && !form.querySelector('[name="woocommerce-lost-password-nonce"]') && !form.querySelector('[name="wc_reset_password"]')) return;
    var built = buildWooCaptchaFallback(scope);
    if (!built) return;
    var submit = form.querySelector('button[type="submit"], input[type="submit"]');
    var submitRow = submit && submit.closest ? submit.closest('.form-row, p') : null;
    if (submitRow && submitRow.parentNode) submitRow.parentNode.insertBefore(built.fragment, submitRow);
    else form.appendChild(built.fragment);
  }

  function ensureWooNativeCaptchaFallbacks() {
    if (!window.HMDIA_Login_Frontend || !HMDIA_Login_Frontend.captchaProvider) return;
    if (!HMDIA_Login_Frontend.captchaWooRegistration && !HMDIA_Login_Frontend.captchaWooLogin && !HMDIA_Login_Frontend.captchaWooReset) return;
    var body = document.body;
    var onMyAccount = !!(body && body.classList.contains('woocommerce-account')) || !!document.querySelector('.woocommerce-account');
    if (!onMyAccount) return;

    if (HMDIA_Login_Frontend.captchaWooLogin) {
      document.querySelectorAll('form.woocommerce-form-login, form.login').forEach(function (form) {
        if (form.closest('[data-ui-root]')) return;
        insertWooLoginCaptchaFallback(form, 'woo_native_myaccount_login');
      });
    }
    if (HMDIA_Login_Frontend.captchaWooRegistration) {
      document.querySelectorAll('form.woocommerce-form-register, form.register').forEach(function (form) {
        if (form.closest('[data-ui-root]')) return;
        insertWooRegistrationCaptchaFallback(form, 'woo_native_myaccount_registration');
      });
    }
    if (HMDIA_Login_Frontend.captchaWooReset) {
      document.querySelectorAll('form.woocommerce-ResetPassword, form.lost_reset_password, form.woocommerce-form-lost-password').forEach(function (form) {
        if (form.closest('[data-ui-root]')) return;
        insertWooResetCaptchaFallback(form, 'woo_native_myaccount_reset');
      });
    }
  }

  function initWooPopup() {
    var popup = document.querySelector('[data-ui-woo-popup]');
    if (!popup || popup.getAttribute('data-ui-popup-bound') === '1') return;
    var dialog = popup.querySelector('[role="dialog"]');
    if (!dialog) return;
    popup.setAttribute('data-ui-popup-bound', '1');
    var previouslyFocused;

    function tabStops() {
      return Array.from(dialog.querySelectorAll('a[href], button, input:not([type="hidden"]), select, textarea, iframe, summary, [tabindex], [contenteditable="true"]')).filter(function (control) {
        return control.tabIndex >= 0 && !control.matches(':disabled') &&
          !control.closest('[hidden], [aria-hidden="true"], [inert]') &&
          control.getClientRects().length > 0 && window.getComputedStyle(control).visibility === 'visible';
      });
    }

    function focusPopup(preferForm) {
      var controls = tabStops();
      var firstField = preferForm && controls.find(function (control) {
        return control.matches('input:not([type="checkbox"]):not([type="radio"]), select, textarea');
      });
      (firstField || controls[0] || dialog).focus({ preventScroll: true });
    }

    function positionCloseButton() {
      var close = popup.querySelector('.ui-woo-popup-close');
      if (!close) return;
      close.style.removeProperty('left');
      close.style.removeProperty('right');
      if (window.innerWidth <= 700 || popup.hidden) return;
      var activeView = popup.querySelector('[data-ui-woo-popup-view].is-active:not([hidden])');
      var form = activeView && activeView.querySelector('.ui-wrap');
      if (!form) return;
      var rect = form.getBoundingClientRect();
      var buttonWidth = close.offsetWidth || 36;
      var left = Math.min(window.innerWidth - buttonWidth - 12, rect.right + 8);
      close.style.left = Math.max(12, left) + 'px';
      close.style.right = 'auto';
    }

    function showPopupView(name, focusForm) {
      name = name === 'registration' ? 'registration' : 'login';
      if (!popup.querySelector('[data-ui-woo-popup-view="' + name + '"]')) return;
      popup.querySelectorAll('[data-ui-woo-popup-view]').forEach(function (view) {
        var active = view.getAttribute('data-ui-woo-popup-view') === name;
        view.hidden = !active;
        view.classList.toggle('is-active', active);
      });
      popup.dispatchEvent(new CustomEvent('hmdia:popup-view-changed', { detail: { view: name } }));
      setTimeout(function () {
        if (popup.hidden) return;
        positionCloseButton();
        if (focusForm !== false) focusPopup(true);
      }, 40);
    }

    popup.addEventListener('hmdia:popup-tab-request', function (event) {
      showPopupView(event.detail && event.detail.view, false);
    });

    function openPopup() {
      previouslyFocused = document.activeElement;
      showPopupView(popup.getAttribute('data-hmdia-popup-default-tab'), false);
      popup.hidden = false;
      popup.setAttribute('aria-hidden', 'false');
      document.documentElement.classList.add('ui-woo-popup-open');
      positionCloseButton();
      focusPopup(true);
    }

    function closePopup(authenticated) {
      if (popup.hidden || (!authenticated && popup.getAttribute('data-ui-popup-locked') === '1')) return;
      popup.hidden = true;
      popup.setAttribute('aria-hidden', 'true');
      document.documentElement.classList.remove('ui-woo-popup-open');
      if (previouslyFocused && previouslyFocused !== document.body && previouslyFocused.isConnected && previouslyFocused.getClientRects().length) {
        previouslyFocused.focus({ preventScroll: true });
      }
      if (document.activeElement === document.body || popup.contains(document.activeElement)) {
        var fallback = document.querySelector('main, [role="main"]') || document.body;
        var hadTabIndex = fallback.hasAttribute('tabindex');
        if (!hadTabIndex) fallback.setAttribute('tabindex', '-1');
        fallback.focus({ preventScroll: true });
        if (!hadTabIndex) fallback.removeAttribute('tabindex');
      }
      previouslyFocused = null;
    }

    popup.addEventListener('hmdia:close-popup-after-sign-in', function () { closePopup(true); });

    popup.addEventListener('click', function (e) {
      if (e.target && e.target.closest && e.target.closest('[data-ui-woo-popup-close]')) {
        e.preventDefault();
        closePopup();
        return;
      }

      var promptLink = e.target && e.target.closest ? e.target.closest('.ui-account-prompt .ui-link') : null;
      if (!promptLink || !popup.contains(promptLink)) return;
      var popupMode = popup.getAttribute('data-hmdia-popup-form-mode');
      if (popupMode === 'login' || popupMode === 'registration') return;
      if (promptLink.closest('.ui-login')) {
        e.preventDefault();
        showPopupView('registration');
      } else if (promptLink.closest('.ui-registration')) {
        e.preventDefault();
        showPopupView('login');
      }
    });

    document.addEventListener('keydown', function (e) {
      if (popup.hidden || e.defaultPrevented) return;
      if (e.key === 'Escape' && popup.getAttribute('data-ui-popup-locked') !== '1') {
        e.preventDefault();
        closePopup();
        return;
      }
      if (e.key !== 'Tab') return;
      var controls = tabStops();
      var index = controls.indexOf(document.activeElement);
      if (index === -1 || (e.shiftKey ? index === 0 : index === controls.length - 1)) {
        e.preventDefault();
        var edge = e.shiftKey ? controls[controls.length - 1] : controls[0];
        (edge || dialog).focus({ preventScroll: true });
      }
    });

    // This also catches focus leaving a third-party widget iframe, where key
    // events cannot bubble into the parent document.
    document.addEventListener('focusin', function (e) {
      if (!popup.hidden && !dialog.contains(e.target)) focusPopup(false);
    });

    window.addEventListener('resize', positionCloseButton);
    popup.addEventListener('sav:popup-form-resized', function () {
      window.setTimeout(positionCloseButton, 0);
    });

    setTimeout(openPopup, 120);
  }

  function nativeSubmitPreservingButton(form, submitter) {
    if (!form) return;
    if (submitter && submitter.name) {
      var hidden = document.createElement('input');
      hidden.type = 'hidden';
      hidden.name = submitter.name;
      hidden.value = submitter.value || '1';
      hidden.setAttribute('data-ui-submit-preserver', '1');
      form.appendChild(hidden);
    }
    HTMLFormElement.prototype.submit.call(form);
  }

  function initNativeCaptchaForms() {
    document.querySelectorAll('[data-ui-native-captcha]').forEach(function (marker) {
      var form = marker.closest('form');
      if (!form || form.getAttribute('data-ui-native-captcha-bound') === '1') return;
      form.setAttribute('data-ui-native-captcha-bound', '1');

      form.addEventListener('submit', function (e) {
        if (form.getAttribute('data-ui-native-captcha-submitting') === '1') return;
        e.preventDefault();
        status(form, '', '');

        var submit = e.submitter || form.querySelector('[type="submit"]');
        if (submit) submit.disabled = true;

        prepareCaptcha(form).then(function () {
          form.setAttribute('data-ui-native-captcha-submitting', '1');
          nativeSubmitPreservingButton(form, submit);
        }).catch(function (error) {
          if (submit) submit.disabled = false;
          status(form, (error && error.message) || ((HMDIA_Login_Frontend.strings && HMDIA_Login_Frontend.strings.genericError) || 'Something went wrong. Please try again.'), 'error');
          resetCaptcha(form);
        });
      });
    });
  }

  function rescanCaptchaBindings() {
    ensureWooNativeCaptchaFallbacks();
    initNativeCaptchaForms();
    renderTurnstileWidgets();
    document.querySelectorAll('[data-ui-root] .ui-signin-method-switcher').forEach(labelAlternateMethods);
  }

  function initializeFrontend() {
    document.querySelectorAll('[data-ui-root]').forEach(initRoot);
    rescanCaptchaBindings();
    initWooPopup();
    scheduleTurnstileRender();

    // Re-bind when WooCommerce/theme markup changes so My Account CAPTCHA remains available.
    if (window.MutationObserver && document.body) {
      var savCaptchaRescanTimer = null;
      var savCaptchaObserver = new MutationObserver(function () {
        if (savCaptchaRescanTimer) window.clearTimeout(savCaptchaRescanTimer);
        savCaptchaRescanTimer = window.setTimeout(rescanCaptchaBindings, 60);
      });
      savCaptchaObserver.observe(document.body, { childList: true, subtree: true });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeFrontend, { once: true });
  else initializeFrontend();
})();
