(function (window, document) {
  'use strict';

  var text = window.HMDIA_Registration_Password_Feedback;

  var newPassword = 'form[data-ui-form="register"] input[name="password"], ' +
    'form[data-ui-form="reset-new"] input[name="password"], ' +
    'form[data-ui-account-password-form] input[name="new_password"]';
  var confirmation = 'form[data-ui-form="register"] input[name="password_confirm"], ' +
    'form[data-ui-form="reset-new"] input[name="password_confirm"], ' +
    'form[data-ui-account-password-form] input[name="confirm_password"]';
  var passwordFields = newPassword + ', ' + confirmation;
  var strengthMarks = {
    weak: 'M8 8l8 8M16 8l-8 8',
    moderate: 'M12 7v6m0 3v.5',
    strong: 'M7.5 12l3.2 3.2 5.8-6'
  };
  var announcement;
  var activeDialog;
  var invalidField;

  function strength(field) {
    var value = field.value;
    if (!value) return '';
    if (value.length < field.minLength) return 'weak';

    // Keep the character variety signals from the existing Account strength indicator.
    var variety = Number(/[A-Z]/.test(value) && /[a-z]/.test(value)) +
      Number(/\d/.test(value)) + Number(/[^A-Za-z0-9]/.test(value));
    if (variety >= 2) return 'strong';
    return variety === 1 ? 'moderate' : 'weak';
  }

  function makeStrengthIcon() {
    var namespace = 'http://www.w3.org/2000/svg';
    var icon = document.createElementNS(namespace, 'svg');
    icon.setAttribute('viewBox', '0 0 24 24');
    icon.setAttribute('class', 'hmdia-password-strength-icon');
    icon.setAttribute('focusable', 'false');

    var shield = document.createElementNS(namespace, 'path');
    shield.setAttribute('d', 'M12 0 22 4v7c0 6-4 10-10 13C6 21 2 17 2 11V4z');
    shield.setAttribute('fill', 'currentColor');
    icon.appendChild(shield);

    var mark = document.createElementNS(namespace, 'path');
    mark.setAttribute('class', 'hmdia-password-strength-mark');
    mark.setAttribute('fill', 'none');
    mark.setAttribute('stroke-width', '2');
    mark.setAttribute('stroke-linejoin', 'round');
    mark.setAttribute('stroke-linecap', 'round');
    icon.appendChild(mark);
    return icon;
  }

  function renderMeter(field, level, visible) {
    var form = field.form;
    var meter = form.querySelector('[data-ui-password-strength]');
    if (!meter && !visible) return;
    if (!meter) {
      meter = makeElement('div', 'hmdia-password-strength');
      meter.setAttribute('data-ui-password-strength', '');
      meter.setAttribute('aria-hidden', 'true');
      var track = makeElement('span', 'hmdia-password-strength-track');
      track.appendChild(makeElement('span', 'hmdia-password-strength-fill'));
      meter.appendChild(track);
      meter.appendChild(makeStrengthIcon());
    }
    var confirm = form.querySelector(confirmation);
    var anchor = confirm && !confirm.disabled && confirm.getClientRects().length ? confirm : field;
    if (anchor.parentNode.nextElementSibling !== meter) anchor.parentNode.after(meter);
    meter.hidden = !visible;
    meter.setAttribute('data-strength', level);
    meter.querySelector('.hmdia-password-strength-mark').setAttribute('d', strengthMarks[level] || '');
    return meter;
  }

  function updateMeter(field, focused) {
    var level = strength(field);
    if (!renderMeter(field, level, focused || Boolean(level))) return;
    var label = text[level] || '';
    if (!announcement) {
      announcement = document.createElement('div');
      announcement.className = 'hmdia-password-strength-status';
      announcement.setAttribute('role', 'status');
      document.body.appendChild(announcement);
    }
    var message = label ? text.status.replace(/%(?:1\$)?s/, function () { return label; }) : '';
    if (announcement.textContent !== message) announcement.textContent = message;
  }

  function makeElement(tag, className, label) {
    var element = document.createElement(tag);
    if (className) element.className = className;
    if (label) element.textContent = label;
    return element;
  }

  function showValidation(field) {
    var overlay = makeElement('dialog', 'ui-reauth-overlay');
    if (typeof overlay.showModal !== 'function') return false;

    overlay.setAttribute('data-hmdia-password-validation', '');
    overlay.setAttribute('data-hmdia-form-design', '');
    overlay.setAttribute('role', 'alertdialog');
    overlay.setAttribute('aria-label', text.title);
    overlay.setAttribute('aria-describedby', 'hmdia-password-validation-message');
    var paletteSource = field.closest('[data-ui-account], [data-ui-root]');
    if (paletteSource) {
      var palette = window.getComputedStyle(paletteSource);
      var primary = palette.getPropertyValue('--ui-account-primary').trim() || palette.getPropertyValue('--ui-primary').trim();
      if (primary) overlay.style.setProperty('--ui-primary', primary);
    }

    var card = makeElement('div', 'ui-reauth-dialog');
    var title = makeElement('h3', '', text.title);
    var description = makeElement('p', 'ui-reauth-copy', field.validationMessage);
    description.id = 'hmdia-password-validation-message';
    var actions = makeElement('div', 'ui-reauth-actions');
    var dismiss = makeElement('button', 'ui-reauth-confirm', text.dismiss);
    dismiss.type = 'button';
    dismiss.autofocus = true;
    actions.appendChild(dismiss);
    card.appendChild(title);
    card.appendChild(description);
    card.appendChild(actions);
    overlay.appendChild(card);
    overlay.addEventListener('click', function (event) {
      if (event.target === overlay || event.target === dismiss) overlay.close();
    });
    overlay.addEventListener('keydown', function (event) {
      if (event.key === 'Tab') {
        event.preventDefault();
        dismiss.focus();
      } else if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        overlay.close();
      }
    });
    overlay.addEventListener('close', function () {
      overlay.remove();
      activeDialog = null;
      invalidField = null;
      if (document.contains(field)) field.focus();
    });
    document.body.appendChild(overlay);
    overlay.showModal();
    activeDialog = overlay;
    invalidField = field;
    return true;
  }

  function updateFromEvent(event) {
    var target = event.target;
    if (!target.form || !target.matches(passwordFields)) return;
    var field = target.form.querySelector(newPassword);
    if (!field) return;
    var focus = event.type === 'focusout' ? event.relatedTarget : target;
    updateMeter(field, focus && focus.form === field.form && focus.matches(passwordFields));
  }

  if (document.body && document.body.hasAttribute('data-hmdia-strength-preview')) {
    document.querySelectorAll('form[data-ui-form="register"] input[name="password"]').forEach(function (field) {
      renderMeter(field, 'strong', true);
    });
    return;
  }

  if (!text) return;
  if (text.meterEnabled) {
    document.addEventListener('focusin', updateFromEvent);
    document.addEventListener('focusout', updateFromEvent);
    document.addEventListener('input', updateFromEvent);
    document.addEventListener('reset', function (event) {
      var field = event.target.querySelector(newPassword);
      if (field) window.requestAnimationFrame(function () { updateMeter(field, false); });
    });
    if (document.activeElement) updateFromEvent({target: document.activeElement});
  }

  document.addEventListener('invalid', function (event) {
    var field = event.target;
    if (!field.form || event.defaultPrevented) return;
    if (activeDialog && invalidField.form === field.form) {
      event.preventDefault();
      return;
    }
    if (activeDialog || !field.matches(passwordFields) || !field.validity.tooShort) return;

    // Keep the browser's first-error order and block the same submission as before.
    var firstInvalid = Array.prototype.find.call(field.form.elements, function (control) {
      return control.willValidate && !control.validity.valid;
    });
    if (field === firstInvalid && showValidation(field)) event.preventDefault();
  }, true);
})(window, document);
