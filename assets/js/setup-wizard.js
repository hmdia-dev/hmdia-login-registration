(function () {
  'use strict';

  var root = document.querySelector('[data-sav-setup-wizard]');
  if (!root) return;

  document.body.classList.add('sav-wizard-active');

  var wizardSelectText = window.hmdiaRegistrationWizardSelect || {};
  var form = root.querySelector('[data-wizard-form]');
  var panels = Array.prototype.slice.call(root.querySelectorAll('[data-wizard-panel]'));
  var progress = Array.prototype.slice.call(root.querySelectorAll('[data-wizard-progress]'));
  var back = root.querySelector('[data-wizard-back]');
  var next = root.querySelector('[data-wizard-next]');
  var finish = root.querySelector('[data-wizard-finish]');
  var currentStepInput = root.querySelector('[data-wizard-current-step]');
  var message = root.querySelector('[data-wizard-message]');
  var createPages = root.querySelector('[data-wizard-create-pages]');
  var redirectToggle = root.querySelector('[data-wizard-redirect-toggle]');
  var redirectCard = root.querySelector('[data-wizard-redirect-card]');
  var loginDestinationWarning = root.querySelector('[data-wizard-login-destination-warning]');
  var pagesReadyBox = root.querySelector('[data-wizard-pages-ready]');
  var pagesReadyText = root.querySelector('[data-wizard-pages-ready-text]');
  var current = parseInt(root.getAttribute('data-start-step') || '1', 10);
  var maxStep = panels.length;
  var pagesReady = !!(pagesReadyBox && pagesReadyBox.classList.contains('is-ready'));
  var creatingPages = false;
  var firstRender = true;

  var activeWizardSelect = null;
  var wizardSelectSequence = 0;

  // Keep the native control authoritative while sharing the HMDIA select UI.
  function enhanceWizardRoleSelect(select) {
    if (!select || select.getAttribute('data-wizard-page-search-enhanced') === '1') return;
    var wrap = document.createElement('div');
    wrap.className = 'sav-wizard-page-select';
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(select);
    var trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'sav-wizard-page-select-trigger';
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    var label = document.createElement('span');
    label.setAttribute('data-wizard-page-select-label', '');
    trigger.appendChild(label);
    var arrow = document.createElement('span');
    arrow.className = 'dashicons dashicons-arrow-down-alt2';
    arrow.setAttribute('aria-hidden', 'true');
    trigger.appendChild(arrow);
    wrap.appendChild(trigger);
    var menu = document.createElement('div');
    menu.className = 'sav-wizard-page-select-menu';
    menu.hidden = true;
    var optionsHost = document.createElement('div');
    var listId = 'hmdia-wizard-select-' + (++wizardSelectSequence);
    optionsHost.id = listId;
    optionsHost.setAttribute('role', 'listbox');
    optionsHost.setAttribute('aria-label', select.getAttribute('aria-label') || '');
    optionsHost.setAttribute('data-wizard-page-select-options', '');
    trigger.setAttribute('aria-controls', listId);
    menu.appendChild(optionsHost);
    wrap.appendChild(menu);

    function choices() {
      return Array.prototype.slice.call(optionsHost.querySelectorAll('button:not(:disabled)'));
    }
    function position() {
      if (menu.hidden) return;
      if (!document.documentElement.contains(select)) { close(false); return; }
      var rect = trigger.getBoundingClientRect();
      var vw = document.documentElement.clientWidth;
      var vh = window.innerHeight;
      var width = Math.min(vw - 24, Math.max(rect.width, 180));
      var below = vh - rect.bottom - 17;
      var above = rect.top - 17;
      var up = below < 180 && above > below;
      var height = Math.max(40, Math.min(286, up ? above : below));
      menu.style.width = Math.max(1, width) + 'px';
      menu.style.maxWidth = Math.max(1, vw - 24) + 'px';
      menu.style.maxHeight = height + 'px';
      var rtl = window.getComputedStyle(trigger).direction === 'rtl';
      menu.style.left = Math.max(12, Math.min(rtl ? rect.right - width : rect.left, vw - width - 12)) + 'px';
      menu.style.top = Math.max(12, up ? rect.top - Math.min(menu.scrollHeight, height) - 5 : rect.bottom + 5) + 'px';
      menu.style.right = 'auto';
    }
    function sync() {
      optionsHost.textContent = '';
      Array.prototype.forEach.call(select.options || [], function (option) {
        var button = document.createElement('button');
        button.type = 'button';
        button.tabIndex = -1;
        button.className = 'sav-wizard-page-select-option';
        button.setAttribute('role', 'option');
        button.setAttribute('data-wizard-page-select-option', '');
        button.setAttribute('aria-selected', option.selected ? 'true' : 'false');
        button.classList.toggle('is-selected', option.selected);
        button.disabled = !!option.disabled;
        button.textContent = option.textContent || option.value;
        button.addEventListener('click', function () {
          if (button.disabled) return;
          select.value = option.value;
          select.dispatchEvent(new Event('change', { bubbles: true }));
          close(true);
        });
        optionsHost.appendChild(button);
      });
      var selected = select.options && select.selectedIndex >= 0 ? select.options[select.selectedIndex] : null;
      label.textContent = selected ? String(selected.textContent || '').trim() : (wizardSelectText.choose || '');
      trigger.setAttribute('aria-label', (select.getAttribute('aria-label') || '') + ': ' + label.textContent);
      trigger.disabled = !!select.disabled;
      wrap.classList.toggle('is-disabled', !!select.disabled);
      if (trigger.disabled) close(false);
      else position();
    }
    function focusOption(which) {
      var available = choices();
      var selected = optionsHost.querySelector('[aria-selected="true"]:not(:disabled):not([hidden])');
      var target = which === 'last' ? available[available.length - 1] : (which === 'first' ? available[0] : selected || available[0]);
      if (target) { target.focus(); target.scrollIntoView({ block: 'nearest' }); }
    }
    function open(which) {
      if (trigger.disabled) return;
      if (activeWizardSelect && activeWizardSelect !== close) activeWizardSelect(false);
      sync();
      document.body.appendChild(menu);
      menu.classList.add('is-portalled');
      menu.hidden = false;
      trigger.setAttribute('aria-expanded', 'true');
      activeWizardSelect = close;
      position();
      focusOption(which);
    }
    function close(restoreFocus) {
      menu.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
      menu.classList.remove('is-portalled');
      menu.removeAttribute('style');
      if (menu.parentNode !== wrap) wrap.appendChild(menu);
      if (activeWizardSelect === close) activeWizardSelect = null;
      if (restoreFocus && document.documentElement.contains(trigger)) trigger.focus();
    }
    trigger.addEventListener('click', function () { if (menu.hidden) open(); else close(false); });
    trigger.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp' || event.key === 'Home' || event.key === 'End') {
        event.preventDefault();
        open(event.key === 'Home' ? 'first' : event.key === 'End' ? 'last' : null);
      } else if (event.key === 'Escape') { event.preventDefault(); close(true); }
    });
    menu.addEventListener('keydown', function (event) {
      var available = choices();
      var index = available.indexOf(document.activeElement);
      if (event.key === 'Escape') { event.preventDefault(); close(true); }
      else if (event.key === 'Tab') { close(true); }
      else if (event.key === 'Home' || event.key === 'End') {
        event.preventDefault(); focusOption(event.key === 'Home' ? 'first' : 'last');
      } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        var nextIndex = index < 0 ? (event.key === 'ArrowDown' ? 0 : available.length - 1) : Math.max(0, Math.min(available.length - 1, index + (event.key === 'ArrowDown' ? 1 : -1)));
        if (available[nextIndex]) { available[nextIndex].focus(); available[nextIndex].scrollIntoView({ block: 'nearest' }); }
      }
    });
    document.addEventListener('pointerdown', function (event) { if (!menu.hidden && !wrap.contains(event.target) && !menu.contains(event.target)) close(false); });
    document.addEventListener('focusin', function (event) { if (!menu.hidden && !wrap.contains(event.target) && !menu.contains(event.target)) close(false); });
    document.addEventListener('scroll', function (event) { if (!menu.hidden && !menu.contains(event.target)) position(); }, true);
    window.addEventListener('resize', position);
    select.addEventListener('change', sync);
    if (typeof MutationObserver !== 'undefined') new MutationObserver(sync).observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'selected', 'label', 'value'] });
    sync();
    select.setAttribute('data-wizard-page-search-enhanced', '1');
    select.classList.add('sav-wizard-page-native-select');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
  }

  enhanceWizardRoleSelect(root.querySelector('[data-wizard-role-select]'));

  function setMessage(text, type) {
    if (!message) return;
    if (!text) {
      message.hidden = true;
      message.className = 'sav-wizard-message';
      message.textContent = '';
      return;
    }
    message.hidden = false;
    message.className = 'sav-wizard-message' + (type ? ' is-' + type : '');
    message.innerHTML = '';
    var icon = document.createElement('span');
    icon.className = 'dashicons ' + (type === 'error' ? 'dashicons-warning' : 'dashicons-yes-alt');
    icon.setAttribute('aria-hidden', 'true');
    var copy = document.createElement('span');
    copy.textContent = text;
    message.appendChild(icon);
    message.appendChild(copy);
    try { message.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (e) {}
  }

  function showStep(step) {
    current = Math.max(1, Math.min(maxStep, parseInt(step, 10) || 1));
    panels.forEach(function (panel) {
      var active = parseInt(panel.getAttribute('data-wizard-panel'), 10) === current;
      panel.hidden = !active;
      panel.classList.toggle('is-active', active);
    });
    progress.forEach(function (item) {
      var itemStep = parseInt(item.getAttribute('data-wizard-progress'), 10);
      item.classList.toggle('is-active', itemStep === current);
      item.classList.toggle('is-complete', itemStep < current);
      if (itemStep === current) item.setAttribute('aria-current', 'step');
      else item.removeAttribute('aria-current');
    });
    if (back) back.hidden = current === 1;
    if (next) next.hidden = current === maxStep;
    if (finish) finish.hidden = current !== maxStep;
    if (currentStepInput) currentStepInput.value = String(current);
    if (current === maxStep) updateSummary();
    if (!firstRender) {
      setMessage('', '');
      var panel = panels[current - 1];
      var heading = panel.querySelector('h1');
      heading.tabIndex = -1;
      heading.focus({ preventScroll: true });
      var bounds = heading.getBoundingClientRect();
      if (bounds.top < 60 || bounds.bottom > window.innerHeight) {
        panel.scrollIntoView({ block: 'start' });
      }
    }
    firstRender = false;
  }

  function selectedValue(name, fallback) {
    var checked = form.querySelector('[name="' + name + '"]:checked');
    return checked ? checked.value : fallback;
  }

  function selectedText(name, fallback) {
    var select = form.querySelector('[name="' + name + '"]');
    if (!select || select.selectedIndex < 0) return fallback;
    return select.options[select.selectedIndex].textContent || fallback;
  }

  function setSummaryValue(element, text, isOff) {
    if (!element) return;
    element.textContent = text;
    element.classList.toggle('is-off', !!isOff);
  }

  function updateSummary() {
    var pages = root.querySelector('[data-wizard-summary-pages]');
    var redirect = root.querySelector('[data-wizard-summary-redirect]');
    var role = root.querySelector('[data-wizard-summary-role]');
    var verification = root.querySelector('[data-wizard-summary-verification]');
    var captcha = root.querySelector('[data-wizard-summary-captcha]');
    var list = root.querySelector('[data-wizard-page-list]');
    var total = list.querySelectorAll('[data-wizard-page-row]').length;
    var count = list.querySelectorAll('[data-wizard-page-row].is-ready').length;
    var attention = !!list.querySelector('[data-wizard-page-row].is-missing');
    root.querySelector('[data-wizard-skipped]').hidden = !list.querySelector('[data-wizard-page-row].is-optional');
    root.querySelector('[data-wizard-review-redirect]').hidden = !redirectCard || redirectCard.hidden;
    setSummaryValue(pages, attention ? wizardSelectText.needsAttention : (count ? count + ' / ' + total : wizardSelectText.notConfigured), attention);
    pages.classList.toggle('is-attention', attention);
    pages.classList.toggle('is-optional', !attention && count < total);
    var dashboard = root.querySelector('[data-wizard-summary-dashboard]');
    var allowedRoles = Array.prototype.map.call(root.querySelectorAll('[data-wizard-dashboard-role]:checked'), function (input) { return input.getAttribute('data-label'); });
    if (dashboard) dashboard.textContent = allowedRoles.length ? allowedRoles.join(', ') : wizardSelectText.adminsOnly;
    var destination = root.querySelector('[data-wizard-after-login]:checked');
    var destinationSummary = root.querySelector('[data-wizard-summary-after-login]');
    if (destination && destinationSummary) destinationSummary.textContent = destination.getAttribute('data-label');
    var redirectOn = !!(redirectToggle && redirectToggle.checked);
    setSummaryValue(redirect, redirectOn ? 'On' : 'Off', !redirectOn);
    setSummaryValue(role, selectedText('wizard[registration_role]', wizardSelectText.choose || ''), false);
    if (verification) {
      var v = selectedValue('wizard[registration_verification_method]', 'none');
      setSummaryValue(verification, v === 'email_otp' ? 'Email OTP' : (v === 'magic_link' ? 'Magic link' : 'None'), v === 'none');
    }
    if (captcha) {
      var c = selectedValue('wizard[captcha_provider]', 'none');
      var honeypot = form.querySelector('[data-wizard-honeypot]');
      var honeypotOn = !!(honeypot && honeypot.checked);
      var label = c === 'turnstile' ? 'Cloudflare Turnstile' : (c === 'recaptcha_v3' ? 'Google reCAPTCHA v3' : (honeypotOn ? 'Built-in honeypot' : 'Off'));
      setSummaryValue(captcha, label, c === 'none' && !honeypotOn);
    }
  }

  function validateCaptchaStep() {
    if (current !== 4) return true;
    var provider = selectedValue('wizard[captcha_provider]', 'none');
    if (provider === 'none') return true;
    var prefix = provider === 'turnstile' ? 'turnstile' : 'recaptcha';
    var site = form.querySelector('[name="wizard[' + prefix + '_site_key]"]');
    var secret = form.querySelector('[name="wizard[' + prefix + '_secret_key]"]');
    if (!site || !secret || !site.value.trim() || !secret.value.trim()) {
      setMessage('Enter both the site key and secret key before continuing.', 'error');
      if (site && !site.value.trim()) site.focus();
      else if (secret) secret.focus();
      return false;
    }
    return true;
  }

  function updateChoiceStates() {
    Array.prototype.slice.call(root.querySelectorAll('.sav-wizard-choice')).forEach(function (choice) {
      var input = choice.querySelector('input[type=\"radio\"]');
      choice.classList.toggle('is-selected', !!(input && input.checked));
    });
  }

  function updateCaptchaFields() {
    var provider = selectedValue('wizard[captcha_provider]', 'none');
    Array.prototype.slice.call(root.querySelectorAll('[data-wizard-captcha-settings]')).forEach(function (box) {
      box.hidden = box.getAttribute('data-wizard-captcha-settings') !== provider;
    });
    Array.prototype.slice.call(root.querySelectorAll('[data-wizard-captcha-test-status]')).forEach(function (status) {
      if (status.getAttribute('data-wizard-captcha-test-status') !== provider) {
        status.hidden = true;
        status.className = 'sav-wizard-captcha-test-status';
        status.textContent = '';
      }
    });
    var turnstileWidget = root.querySelector('[data-wizard-captcha-test-widget="turnstile"]');
    if (provider !== 'turnstile' && turnstileWidget) {
      turnstileWidget.hidden = true;
      turnstileWidget.innerHTML = '';
      if (captchaWidgetId !== null && window.turnstile && typeof window.turnstile.remove === 'function') {
        try { window.turnstile.remove(captchaWidgetId); } catch (e) {}
        captchaWidgetId = null;
      }
    }
    updateChoiceStates();
  }

  function updatePageRows(pageData) {
    root.querySelectorAll('[data-wizard-page-row]').forEach(function (row) {
      var item = pageData[row.dataset.wizardPageRow];
      if (!item) return;
      var assigned = !!item.page_id;
      row.classList.toggle('is-ready', item.ready);
      row.classList.toggle('is-missing', assigned && !item.ready);
      row.classList.toggle('is-optional', !assigned);
      var title = row.querySelector('[data-wizard-page-title]');
      title.textContent = item.title;
      title.hidden = !assigned;
      row.querySelector('[data-wizard-page-status]').textContent = item.status;
      var icon = row.querySelector('.sav-wizard-page-icon .dashicons');
      icon.classList.toggle('dashicons-yes-alt', item.ready);
      icon.classList.toggle('dashicons-admin-page', !item.ready);
      var view = row.querySelector('[data-sav-page-view]');
      var edit = row.querySelector('[data-hmdia-edit-page]');
      view.hidden = !item.view_url;
      edit.hidden = !item.edit_url;
      if (item.view_url) view.href = item.view_url;
      else view.removeAttribute('href');
      if (item.edit_url) edit.href = item.edit_url;
      else edit.removeAttribute('href');
      row.querySelector('[data-sav-page-view-text]').textContent = item.view_url;
      row.querySelector('[data-hmdia-copy="url"]').hidden = !item.view_url;
      var actions = row.querySelector('.hmdia-page-actions');
      if (actions) {
        actions.hidden = item.ready;
        actions.querySelector('[data-wizard-create-one]').hidden = assigned;
        actions.querySelector('[data-wizard-choose]').setAttribute('aria-expanded', 'false');
        row.querySelector('[data-wizard-picker]').hidden = true;
      }
    });
  }

  function setPagesReady(ready, redirectReady, loginDestination) {
    pagesReady = !!ready;
    if (pagesReadyBox) pagesReadyBox.classList.toggle('is-ready', pagesReady);
    if (pagesReadyText) pagesReadyText.textContent = pagesReady
      ? (wizardSelectText.pagesReady || 'All HMDIA pages are ready.')
      : (wizardSelectText.pagesNeeded || 'The wizard can reuse published pages or create new public pages.');
    var readyIcon = pagesReadyBox ? pagesReadyBox.querySelector('.dashicons') : null;
    if (readyIcon) {
      readyIcon.classList.toggle('dashicons-yes-alt', pagesReady);
      readyIcon.classList.toggle('dashicons-info-outline', !pagesReady);
    }
    if (createPages) createPages.hidden = pagesReady;
    if (redirectCard) {
      var showRedirect = redirectReady || redirectCard.hasAttribute('data-redirect-saved');
      var loginMissing = redirectCard.querySelector('[data-wizard-login-missing]');
      redirectCard.hidden = !showRedirect;
      redirectCard.disabled = !showRedirect;
      if (loginMissing) loginMissing.hidden = redirectReady || !!(loginDestination && loginDestination.ready);
    }
    if (loginDestinationWarning) {
      loginDestinationWarning.hidden = !loginDestination || !loginDestination.ready || !!loginDestination.has_login_shortcode;
    }
    updateSummary();
  }

  function request(formData) {
    return fetch(root.getAttribute('data-ajax-url'), {
      method: 'POST',
      credentials: 'same-origin',
      body: formData
    }).then(function (response) {
      return response.json();
    });
  }

  var captchaWidgetId = null;

  function captchaField(provider, kind) {
    var prefix = provider === 'turnstile' ? 'turnstile' : 'recaptcha';
    var field = form.querySelector('[name="wizard[' + prefix + '_' + kind + '_key]"]');
    return field ? String(field.value || '').trim() : '';
  }

  function captchaTestStatus(provider, type, text) {
    var status = root.querySelector('[data-wizard-captcha-test-status="' + provider + '"]');
    if (!status) return;
    status.hidden = !text;
    status.className = 'sav-wizard-captcha-test-status' + (type ? ' is-' + type : '');
    status.textContent = text || '';
  }

  function setCaptchaTesting(button, testing) {
    if (!button) return;
    button.disabled = !!testing;
    button.classList.toggle('is-loading', !!testing);
    var label = button.querySelector('[data-wizard-captcha-test-label]');
    if (label) label.textContent = testing ? 'Testing…' : 'Test connection';
  }

  function loadCaptchaScript(id, src, readyTest) {
    return new Promise(function (resolve, reject) {
      if (readyTest && readyTest()) {
        resolve();
        return;
      }
      // The provider bootstrap can load before its asynchronous API is ready.
      // Use the same readiness window on the first and subsequent tests.
      function waitUntilReady() {
        if (!readyTest || readyTest()) {
          resolve();
          return;
        }
        var started = Date.now();
        var timer = window.setInterval(function () {
          if (readyTest && readyTest()) {
            window.clearInterval(timer);
            resolve();
          } else if (Date.now() - started > 12000) {
            window.clearInterval(timer);
            reject(new Error('Provider script could not be loaded.'));
          }
        }, 100);
      }
      var existing = document.getElementById(id);
      if (existing) {
        waitUntilReady();
        return;
      }
      var script = document.createElement('script');
      script.id = id;
      script.src = src;
      script.async = true;
      script.defer = true;
      script.onload = waitUntilReady;
      script.onerror = function () {
        if (script.parentNode) script.parentNode.removeChild(script);
        reject(new Error('Provider script could not be loaded.'));
      };
      document.head.appendChild(script);
    });
  }

  function verifyCaptchaConnection(provider, token) {
    var nonce = root.getAttribute('data-captcha-test-nonce') || '';
    var secret = captchaField(provider, 'secret');
    if (!nonce) return Promise.reject(new Error('The connection-test endpoint is unavailable. Refresh this page and try again.'));

    var data = new FormData();
    data.set('action', 'hmdia_registration_test_captcha');
    data.set('nonce', nonce);
    data.set('provider', provider);
    data.set('site_key', captchaField(provider, 'site'));
    data.set('secret', secret);
    data.set('token', token || '');
    data.set('minimum_score', '0.5');

    return request(data).then(function (result) {
      if (!result || !result.success) {
        var error = new Error(result && result.data && result.data.message ? result.data.message : 'The provider connection test failed.');
        if (result && result.data && result.data.connected) error.connected = true;
        throw error;
      }
      return result.data || {};
    });
  }

  function finishCaptchaTest(provider, button, token) {
    return verifyCaptchaConnection(provider, token).then(function (data) {
      var detail = data && data.message ? data.message : 'Connected and verified.';
      if (provider === 'recaptcha_v3' && data && typeof data.score !== 'undefined') {
        detail += ' Score: ' + Number(data.score).toFixed(2) + '.';
      }
      captchaTestStatus(provider, 'success', detail);
      setCaptchaTesting(button, false);
      return data;
    }).catch(function (error) {
      captchaTestStatus(provider, error && error.connected ? 'warning' : 'error', error && error.message ? error.message : 'The provider connection test failed.');
      setCaptchaTesting(button, false);
      throw error;
    });
  }

  function testRecaptchaConnection(button, siteKey) {
    return loadCaptchaScript(
      'sav-wizard-recaptcha-test-script',
      'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(siteKey),
      function () { return !!(window.grecaptcha && typeof window.grecaptcha.ready === 'function' && typeof window.grecaptcha.execute === 'function'); }
    ).then(function () {
      return new Promise(function (resolve, reject) {
        window.grecaptcha.ready(function () {
          window.grecaptcha.execute(siteKey, { action: 'sav_admin_test' }).then(resolve).catch(reject);
        });
      });
    }).then(function (token) {
      return finishCaptchaTest('recaptcha_v3', button, token);
    });
  }

  function testTurnstileConnection(button, siteKey) {
    var widget = root.querySelector('[data-wizard-captcha-test-widget="turnstile"]');
    if (!widget) return Promise.reject(new Error('Turnstile test container is unavailable.'));
    widget.hidden = false;

    return loadCaptchaScript(
      'sav-wizard-turnstile-test-script',
      'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
      function () { return !!(window.turnstile && typeof window.turnstile.render === 'function'); }
    ).then(function () {
      return new Promise(function (resolve, reject) {
        if (captchaWidgetId !== null && typeof window.turnstile.remove === 'function') {
          try { window.turnstile.remove(captchaWidgetId); } catch (e) {}
          captchaWidgetId = null;
        }
        widget.innerHTML = '';
        var mount = document.createElement('div');
        widget.appendChild(mount);
        function render() {
          if (!mount.isConnected || mount.hasAttribute('data-ui-widget-id')) return;
          var size = window.HMDIA_Registration_Turnstile_Size(mount, render);
          if (!size) return;
          try {
            captchaWidgetId = window.turnstile.render(mount, {
              sitekey: siteKey,
              action: 'sav_admin_test',
              theme: 'auto',
              size: size,
              callback: function (token) { resolve(token); },
              'error-callback': function (code) {
                reject(new Error('Cloudflare Turnstile could not complete the browser test' + (code ? ' (error ' + code + ')' : '') + '. Check the site key and authorized hostname.'));
                return true;
              },
              'expired-callback': function () { reject(new Error('The Turnstile test expired. Click Test connection and try again.')); }
            });
            mount.setAttribute('data-ui-widget-id', String(captchaWidgetId));
          } catch (error) {
            reject(error);
          }
        }
        render();
      });
    }).then(function (token) {
      return finishCaptchaTest('turnstile', button, token);
    });
  }

  Array.prototype.slice.call(root.querySelectorAll('[data-wizard-captcha-test]')).forEach(function (button) {
    button.addEventListener('click', function () {
      var provider = button.getAttribute('data-wizard-captcha-test') || '';
      var siteKey = captchaField(provider, 'site');
      var secretKey = captchaField(provider, 'secret');
      if (!siteKey || !secretKey) {
        captchaTestStatus(provider, 'error', 'Enter both the site key and secret key before testing.');
        return;
      }

      captchaTestStatus(provider, 'progress', provider === 'recaptcha_v3' ? 'Requesting a Google reCAPTCHA test token…' : 'Complete the Turnstile check below to verify the connection.');
      setCaptchaTesting(button, true);
      var test = provider === 'recaptcha_v3' ? testRecaptchaConnection(button, siteKey) : testTurnstileConnection(button, siteKey);
      test.catch(function (error) {
        var status = root.querySelector('[data-wizard-captcha-test-status="' + provider + '"]');
        if (status && status.classList.contains('is-progress')) {
          captchaTestStatus(provider, 'error', error && error.message ? error.message : 'The provider connection test failed.');
        }
        setCaptchaTesting(button, false);
      });
    });
  });

  root.querySelectorAll('[data-wizard-edit]').forEach(function (button) {
    button.addEventListener('click', function () {
      showStep(button.dataset.wizardEdit);
    });
  });
  if (next) {
    next.addEventListener('click', function () {
      if (creatingPages) return;
      if (!validateCaptchaStep()) return;
      showStep(current + 1);
    });
  }

  if (back) {
    back.addEventListener('click', function () {
      showStep(current - 1);
    });
  }

  progress.forEach(function (item) {
    item.addEventListener('click', function () {
      var target = parseInt(item.getAttribute('data-wizard-progress'), 10);
      if (creatingPages) return;
      if (target > current && !validateCaptchaStep()) return;
      showStep(target);
    });
  });

  Array.prototype.slice.call(root.querySelectorAll('.sav-wizard-choice input[type=\"radio\"]')).forEach(function (radio) {
    radio.addEventListener('change', function () {
      updateChoiceStates();
      if (radio.hasAttribute('data-wizard-captcha-provider')) updateCaptchaFields();
    });
  });

  var honeypotToggle = root.querySelector('[data-wizard-honeypot]');
  if (honeypotToggle) {
    honeypotToggle.addEventListener('change', updateSummary);
  }

  if (redirectToggle) redirectToggle.addEventListener('change', updateSummary);

  var roles = root.querySelector('[data-wizard-roles]');
  if (roles) {
    var roleToggle = roles.querySelector('[data-wizard-role-toggle]');
    var roleOptions = roles.querySelector('[data-wizard-role-options]');
    var setRole = function (key, selected) {
      var chip = roles.querySelector('[data-wizard-role="' + key + '"]');
      chip.hidden = !selected;
      chip.querySelector('input').checked = selected;
      roleOptions.querySelector('[data-wizard-role-option="' + key + '"]').hidden = selected;
      var left = roleOptions.querySelectorAll('button:not([hidden])').length;
      roles.querySelector('[data-wizard-role-count]').textContent = '(' + left + ')';
      roleToggle.hidden = !left;
      if (!left) openRoles(false);
      updateSummary();
    };
    var openRoles = function (open) {
      roleOptions.hidden = !open;
      roleToggle.setAttribute('aria-expanded', String(open));
    };
    roleToggle.addEventListener('click', function () { openRoles(roleOptions.hidden); });
    roles.addEventListener('click', function (event) {
      var remove = event.target.closest('[data-wizard-role-remove]');
      var option = event.target.closest('[data-wizard-role-option]');
      if (remove) {
        setRole(remove.closest('[data-wizard-role]').getAttribute('data-wizard-role'), false);
        roleToggle.focus();
      } else if (option) {
        var key = option.getAttribute('data-wizard-role-option');
        setRole(key, true);
        roles.querySelector('[data-wizard-role="' + key + '"] button').focus();
      }
    });
  }

  root.querySelectorAll('[data-wizard-choose]').forEach(function (button) {
    var row = button.closest('[data-wizard-page-row]');
    var picker = row.querySelector('[data-wizard-picker]');
    var select = picker.querySelector('select');
    picker.querySelector('[data-wizard-empty]').hidden = !!select.length;
    picker.querySelector('[data-wizard-assign]').hidden = !select.length;
    select.hidden = !select.length;
    if (select.length) enhanceWizardRoleSelect(select);
    button.addEventListener('click', function () {
      picker.hidden = !picker.hidden;
      button.setAttribute('aria-expanded', String(!picker.hidden));
      if (!picker.hidden && select.length) picker.querySelector('.sav-wizard-page-select-trigger').focus();
    });
  });

  var pageButtons = root.querySelectorAll('[data-wizard-create-one],[data-wizard-create-pages],[data-wizard-assign]');
  pageButtons.forEach(function (button) {
    if (!window.fetch || !window.FormData) return;
    button.type = 'button';
    button.addEventListener('click', function (event) {
      if (creatingPages) return;
      var keyboardActivation = event.detail === 0;
      var row = button.closest('[data-wizard-page-row]');
      var label = button.querySelector('span:last-child') || button;
      var oldLabel = label.textContent;
      var data = new FormData();
      data.append('action', 'hmdia_registration_setup_wizard_create_pages');
      data.append('nonce', root.querySelector('[data-wizard-nonce]').value);
      data.append('sav_wizard_create_pages', row ? row.dataset.wizardPageRow : '1');
      if (button.hasAttribute('data-wizard-assign')) {
        data.append('hmdia_existing_page', row.querySelector('[data-wizard-picker] select').value);
      }
      creatingPages = true;
      pageButtons.forEach(function (item) { item.disabled = true; });
      button.setAttribute('aria-busy', 'true');
      label.textContent = wizardSelectText.preparing;
      setMessage('', '');
      request(data).then(function (result) {
        if (!result || !result.success) {
          throw new Error(result && result.data && result.data.message || wizardSelectText.pageFailed);
        }
        updatePageRows(result.data.pages);
        setPagesReady(result.data.pagesReady, result.data.redirectReady, result.data.loginDestination);
        if (result.data.failed) setMessage(result.data.message, 'error');
        if (keyboardActivation && row && row.classList.contains('is-ready')) row.querySelector('[data-sav-page-view]').focus();
      }).catch(function (error) {
        setMessage(error.message || wizardSelectText.pageFailed, 'error');
      }).then(function () {
        creatingPages = false;
        pageButtons.forEach(function (item) { item.disabled = false; });
        button.removeAttribute('aria-busy');
        label.textContent = oldLabel;
      });
    });
  });

  if (form) {
    form.addEventListener('submit', function (event) {
      if (creatingPages || finish.disabled) {
        event.preventDefault();
        return;
      }
      if (event.submitter && event.submitter.name === 'sav_wizard_create_pages') return;
      if (current !== maxStep) {
        event.preventDefault();
        setMessage('Finish Setup is available only on the final review step.', 'error');
        return;
      }
      if (!window.fetch || !window.FormData) return;
      event.preventDefault();
      if (!validateCaptchaStep()) return;
      if (finish) {
        finish.classList.add('is-loading');
        finish.disabled = true;
        var finishLabel = finish.querySelector('[data-wizard-finish-label]');
        if (finishLabel) finishLabel.textContent = 'Saving…';
      }
      setMessage('', '');
      var data = new FormData(form);
      request(data).then(function (result) {
        if (!result || !result.success) {
          var errorCode = result && result.data && result.data.code;
          if (errorCode === 'captcha_keys') showStep(4);
          if (errorCode === 'login_destination_required') showStep(2);
          throw new Error(result && result.data && result.data.message ? result.data.message : 'The setup could not be saved.');
        }
        var destination = result.data && result.data.redirect;
        if (!destination || new URL(destination, window.location.href).origin !== window.location.origin) {
          destination = 'admin.php?page=hmdia-registration-settings&general_section=setup#general';
        }
        window.location.replace(destination);
      }).catch(function (error) {
        setMessage(error && error.message ? error.message : 'The setup could not be saved. Please try again.', 'error');
        if (finish) {
          finish.classList.remove('is-loading');
          finish.disabled = false;
          var label = finish.querySelector('[data-wizard-finish-label]');
          if (label) label.textContent = 'Finish Setup';
        }
      });
    });
  }

  showStep(current);
  updateCaptchaFields();
  updateChoiceStates();
  updateSummary();
}());
