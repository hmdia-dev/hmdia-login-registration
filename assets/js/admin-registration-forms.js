(function () {
  'use strict';

  window.HMDIA_Registration_FormsToolbar = function (form, saveBar) {
    var toolbar = form.querySelector('[data-hmdia-reg-toolbar]');
    if (!toolbar) return;
    var workbench = toolbar.closest('[data-sav-forms-workbench]');
    var picker = toolbar.querySelector('[data-hmdia-reg-picker]');
    var source = toolbar.querySelector('[name="hmdia_reg_edit_id"]').value;
    var revision = toolbar.querySelector('[name="sav[registration_editor][revision]"]');
    var panel = toolbar.querySelector('#hmdia-reg-create');
    var name = panel.querySelector('[data-reg-new-name]');
    var confirm = panel.querySelector('[data-reg-confirm]');
    var cancel = panel.querySelector('[data-reg-cancel]');
    var error = toolbar.querySelector('[data-reg-error]');
    var trigger = null;
    var busy = false;

    // Span both the section navigation and editor, even when the preview is closed.
    if (workbench) workbench.insertBefore(toolbar, workbench.firstChild);

    function canLeave() {
      return !busy && (!saveBar || (!saveBar.isBusy() && (!saveBar.isDirty() || window.confirm(toolbar.dataset.discard))));
    }

    function openForm(id) {
      var url = new URL(window.location.href);
      url.searchParams.delete('updated');
      url.searchParams.delete('hmdia_contact_form');
      url.searchParams.delete('hmdia_contact_email_form');
      url.searchParams.set('hmdia_reg_form', String(id));
      var editor = form.querySelector('.sav-form-designer[data-prefix="reg"]');
      url.hash = 'forms-reg/' + (editor && editor.dataset.activeSettingsSection || 'general');
      window.location.assign(url.toString());
    }

    function restorePicker() {
      picker.value = source;
      if (picker.selectedIndex !== -1) picker.dispatchEvent(new Event('change'));
    }

    picker.addEventListener('change', function () {
      if (picker.value === source) return;
      var next = picker.value;
      restorePicker();
      if (canLeave()) openForm(next);
    });

    function closePanel() {
      panel.hidden = true;
      error.hidden = true;
      if (trigger) {
        trigger.setAttribute('aria-expanded', 'false');
        trigger.focus();
        trigger = null;
      }
    }

    function setBusy(state) {
      busy = state;
      if (state) toolbar.setAttribute('aria-busy', 'true');
      else toolbar.removeAttribute('aria-busy');
      if (saveBar) saveBar.setBusy(state);
      else toolbar.querySelectorAll('button,select,input').forEach(function (field) { field.disabled = state; });
    }

    function manage(op) {
      if (!canLeave() || (op === 'delete' && !window.confirm(toolbar.dataset.delete))) return;
      var payload = new FormData();
      payload.set('action', 'hmdia_registration_manage_form');
      payload.set('nonce', toolbar.dataset.nonce);
      payload.set('op', op);
      payload.set('form_id', source);
      payload.set('revision', revision.value);
      payload.set('form_name', op === 'delete' ? '' : name.value.trim());
      error.hidden = true;
      setBusy(true);
      var request = { method: 'POST', credentials: 'same-origin', body: payload };
      var controller = window.AbortController ? new AbortController() : null;
      var timer = controller ? window.setTimeout(function () { controller.abort(); }, 30000) : 0;
      if (controller) request.signal = controller.signal;
      fetch(window.HMDIA_Registration_Admin.ajaxUrl, request)
        .then(function (response) { return response.json(); })
        .then(function (result) {
          if (result && result.success && result.data && /^(0|[1-9][0-9]{0,8})$/.test(String(result.data.id))) {
            openForm(result.data.id);
            return;
          }
          error.textContent = result && result.data && result.data.message || toolbar.dataset.error;
          error.hidden = false;
        })
        .catch(function () {
          error.textContent = toolbar.dataset.error;
          error.hidden = false;
        })
        .then(function () {
          window.clearTimeout(timer);
          if (error.hidden) return;
          setBusy(false);
          if (op === 'delete') toolbar.querySelector('[data-reg-op="delete"]').focus();
          else name.focus();
        });
    }

    toolbar.querySelectorAll('[data-reg-op]').forEach(function (button) {
      button.addEventListener('click', function () {
        if (busy) return;
        var op = button.dataset.regOp;
        if (op === 'delete') {
          manage(op);
          return;
        }
        var wasOpen = trigger === button;
        closePanel();
        if (wasOpen) return;
        trigger = button;
        trigger.setAttribute('aria-expanded', 'true');
        name.value = op === 'duplicate' ? toolbar.dataset.copy.slice(0, name.maxLength) : '';
        panel.hidden = false;
        name.focus();
        name.select();
      });
    });
    cancel.addEventListener('click', closePanel);
    confirm.addEventListener('click', function () {
      if (trigger) manage(trigger.dataset.regOp);
    });
    panel.addEventListener('keydown', function (event) {
      if (busy || event.isComposing) return;
      if (event.key === 'Enter' && event.target === name) {
        event.preventDefault();
        confirm.click();
      } else if (event.key === 'Escape') {
        event.preventDefault();
        closePanel();
      }
    });

    window.addEventListener('pageshow', function (event) {
      if (event.persisted && busy) setBusy(false);
      if (picker.value !== source) restorePicker();
    });

    return function (data) {
      if (data.registration_revision != null) revision.value = String(data.registration_revision);
      if (!data.registration_name) return;
      picker.value = source;
      if (picker.selectedIndex !== -1) picker.options[picker.selectedIndex].textContent = data.registration_name;
      toolbar.dataset.copy = toolbar.dataset.copyTemplate.replace('%s', function () { return data.registration_name; });
      restorePicker();
    };
  };
})();
