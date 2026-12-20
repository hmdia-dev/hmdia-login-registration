// Shared by Registration, Form Builder and the Post Submission editor.
(function () {
  'use strict';

  var labels = window.HMDIA_Field_Key_Copy;
  var fieldSelector = '.hmdia-key-control, label.hfc-editor-field-key';
  var buttonSelector = '[data-hmdia-copy-field-key]';
  var timers = new WeakMap();

  function enhance(control) {
    if (control.matches('label.hfc-editor-field-key')) {
      // Keep the add-on's input and label together. The button is a separate control.
      if (control.closest('.hmdia-key-control')) return;
      var wrapper = document.createElement('div');
      wrapper.className = 'hmdia-key-control hfc-editor-field-key';
      control.before(wrapper);
      wrapper.appendChild(control);
      control = wrapper;
    }
    if (control.querySelector(buttonSelector)) return;

    var button = document.createElement('button');
    button.type = 'button';
    button.setAttribute('data-hmdia-copy-field-key', '');
    button.setAttribute('aria-label', labels.copy);
    button.title = labels.copy;
    var icon = document.createElement('span');
    icon.className = 'dashicons dashicons-clipboard';
    icon.setAttribute('aria-hidden', 'true');
    button.appendChild(icon);
    var feedback = document.createElement('small');
    feedback.className = 'hmdia-key-feedback';
    feedback.setAttribute('role', 'status');
    control.append(button, feedback);
  }

  function addControls(root) {
    if (root.nodeType !== 1) return;
    if (root.matches(fieldSelector)) enhance(root);
    root.querySelectorAll(fieldSelector).forEach(enhance);
  }

  // On non-HTTPS sites the Clipboard API may be unavailable.
  function copySelection(value) {
    var previous = document.activeElement;
    var text = document.createElement('textarea');
    text.className = 'screen-reader-text';
    text.readOnly = true;
    text.value = value;
    document.body.appendChild(text);
    try {
      text.focus({ preventScroll: true });
      text.select();
      return document.execCommand('copy');
    } catch (error) {
      return false;
    } finally {
      text.remove();
      if (previous) previous.focus({ preventScroll: true });
    }
  }

  async function copy(value) {
    try {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        await navigator.clipboard.writeText(value);
        return true;
      }
    } catch (error) {
      // Some browsers deny clipboard access even on a secure origin.
    }
    return copySelection(value);
  }

  document.addEventListener('click', async function (event) {
    var button = event.target.closest(buttonSelector);
    if (!button) return;
    var control = button.closest('.hmdia-key-control');
    var input = control.querySelector('input');
    var prefix = control.querySelector('span[id$="-prefix"]');
    var value = (prefix ? prefix.textContent : '') + input.value;
    var feedback = control.querySelector('.hmdia-key-feedback');
    var icon = button.querySelector('.dashicons');
    var ok = !!input.value && await copy(value);
    clearTimeout(timers.get(button));
    button.classList.toggle('is-copied', ok);
    icon.className = ok ? 'dashicons dashicons-yes-alt' : 'dashicons dashicons-clipboard';
    feedback.textContent = ok ? labels.copied : labels.failed;
    timers.set(button, setTimeout(function () {
      button.classList.remove('is-copied');
      icon.className = 'dashicons dashicons-clipboard';
      feedback.textContent = '';
    }, ok ? 1600 : 3500));
  });

  // Builders insert, clone and move rows after the initial page load.
  var observer = new MutationObserver(function (records) {
    records.forEach(function (record) { record.addedNodes.forEach(addControls); });
  });
  document.querySelectorAll('[data-ui-registration-fields-list], [data-sav-contact-builder-list], [data-hfc-fields-list]').forEach(function (list) {
    addControls(list);
    observer.observe(list, { childList: true, subtree: true });
  });
})();
