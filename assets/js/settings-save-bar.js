(function () {
  'use strict';

  window.HMDIA_Registration_SettingsSaveBar = function (form) {
    var bar = form.querySelector('[data-sav-settings-save-bar]');
    var save = form.querySelector('[data-sav-save-settings]');
    var cancel = form.querySelector('[data-sav-settings-cancel]');
    if (!bar || !save || !cancel) return null;
    var baseline = null, busy = false, timer = 0, locked = [], editors = [];
    var declaredNames = Object.create(null);

    // Core emits exact, validated registry names. This metadata is UI-only;
    // save permissions, nonces and provider validation stay on the server.
    function collectDeclaredNames() {
      declaredNames = Object.create(null);
      Array.prototype.forEach.call(form.querySelectorAll('[data-sav-settings-dirty-fields]'), function (panel) {
        var raw = panel.getAttribute('data-sav-settings-dirty-fields') || '', names;
        if (raw.length > 4096) return;
        try { names = JSON.parse(raw); } catch (error) { return; }
        if (!Array.isArray(names) || names.length > 11 || !names.every(function (name) {
          return typeof name === 'string' && name.length <= 190 && /^[A-Za-z_][A-Za-z0-9_-]*(?:\[[A-Za-z0-9_-]+\])+$/.test(name);
        })) return;
        names.forEach(function (name) { declaredNames[name] = true; });
      });
    }
    function isTrackedField(field, detached, previousName) {
      if (!field || !/^(INPUT|SELECT|TEXTAREA)$/.test(field.tagName) || (!detached && field.form !== form)) return false;
      var name = typeof previousName === 'string' ? previousName : (field.name || '');
      return name === 'hmdia_form_design_payload' || /^(?:sav|hmdia_contact|hfc_email|hmdia_support_email|hmdia_general_addons)\[/.test(name) || declaredNames[name] === true;
    }
    function fields() {
      return Array.prototype.filter.call(form.elements, function (field) {
        return isTrackedField(field);
      });
    }
    function editorFor(field) {
      return field.id && window.tinymce && window.tinymce.get ? window.tinymce.get(field.id) : null;
    }
    function codeFor(field) {
      var wrapper = field.nextElementSibling;
      return wrapper && wrapper.CodeMirror ? wrapper.CodeMirror : null;
    }
    function value(field) {
      if (field.type === 'checkbox' || field.type === 'radio') return field.checked ? field.value : null;
      if (field.multiple) return Array.prototype.filter.call(field.options, function (option) { return option.selected; }).map(function (option) { return option.value; });
      var code = codeFor(field);
      if (code) return code.getValue();
      var editor = editorFor(field);
      if (editor && editor.initialized && !editor.isHidden()) return editor.getContent();
      return field.value;
    }
    function snapshot() {
      // Revealing a password or license key changes its type, not its value.
      return fields().map(function (field) { return [field.name, value(field)]; });
    }
    function dirty() { return baseline !== null && JSON.stringify(snapshot()) !== JSON.stringify(baseline); }
    function changedNames() {
      if (baseline === null) return [];
      function byName(entries) {
        var grouped = Object.create(null);
        entries.forEach(function (entry) {
          if (!grouped[entry[0]]) grouped[entry[0]] = [];
          grouped[entry[0]].push(entry[1]);
        });
        return grouped;
      }
      var before = byName(baseline), after = byName(snapshot());
      return Object.keys(Object.assign({}, before, after)).filter(function (name) {
        return JSON.stringify(before[name]) !== JSON.stringify(after[name]);
      });
    }
    function refresh() {
      if (baseline === null) return;
      var visible = busy || dirty();
      bar.classList.toggle('is-active', visible);
      bar.setAttribute('aria-hidden', visible ? 'false' : 'true');
      save.disabled = busy || !visible;
      save.setAttribute('aria-disabled', save.disabled ? 'true' : 'false');
      cancel.disabled = busy || !visible;
    }
    function schedule() {
      if (baseline === null || busy) return;
      window.clearTimeout(timer);
      timer = window.setTimeout(refresh, 0);
    }
    function bindEditor(editor) {
      if (!editor || editors.indexOf(editor) !== -1) return;
      var field = (editor.getElement && editor.getElement()) || document.getElementById(editor.id);
      if (!isTrackedField(field)) return;
      editors.push(editor);
      var initialValue = field.value;
      // TinyMCE normalizes stored HTML at initialization; that is not an edit.
      function initialized() {
        if (baseline !== null) {
          var index = fields().indexOf(field);
          if (index >= 0 && baseline[index] && baseline[index][0] === field.name && baseline[index][1] === initialValue && (!editor.isDirty || !editor.isDirty())) baseline[index][1] = value(field);
        }
        schedule();
      }
      if (editor.initialized) initialized(); else editor.on('init', initialized);
      editor.on('input change keyup SetContent Undo Redo', schedule);
    }
    function bindEditors() {
      fields().forEach(function (field) {
        var code = codeFor(field);
        if (code && !code.savSaveBarBound) { code.savSaveBarBound = true; code.on('change', schedule); }
        bindEditor(editorFor(field));
      });
    }
    function setBusy(next) {
      if (busy === !!next) return;
      busy = !!next;
      if (busy) {
        // Call only after the save payload has been collected.
        locked = Array.prototype.map.call(form.elements, function (field) { return { field: field, disabled: field.disabled }; });
        locked.forEach(function (item) { item.field.disabled = true; });
        form.setAttribute('aria-busy', 'true');
        form.setAttribute('inert', '');
      } else {
        locked.forEach(function (item) { item.field.disabled = item.disabled; });
        locked = [];
        form.removeAttribute('aria-busy');
        form.removeAttribute('inert');
      }
      refresh();
    }
    cancel.addEventListener('click', function () {
      if (busy || !dirty()) return;
      // Reload restores saved rows, editors and linked previews together.
      editors.forEach(function (editor) { if (editor.setDirty) editor.setDirty(false); });
      setBusy(true);
      window.location.reload();
    });
    ['input', 'change', 'click', 'drop', 'dragend'].forEach(function (name) { form.addEventListener(name, schedule, true); });
    document.addEventListener('sav:registration-fields-updated', schedule);
    window.addEventListener('pageshow', function (event) {
      if (event.persisted) { setBusy(false); }
      if (!busy) schedule();
    });
    // Run after Core and Pro builders complete their DOM-ready initialization.
    window.setTimeout(function () {
      collectDeclaredNames();
      bindEditors();
      baseline = snapshot();
      form.classList.add('sav-has-settings-save-bar');
      refresh();
      bar.hidden = false;
      bar.style.removeProperty('display');
      if (window.tinymce && window.tinymce.on) window.tinymce.on('AddEditor', function (event) { bindEditor(event.editor); });
      if (window.MutationObserver) new MutationObserver(function (records) {
        if (records.some(function (record) {
          if (bar.contains(record.target)) return false;
          if (record.type === 'attributes') {
            if (record.attributeName === 'data-sav-settings-dirty-fields') return true;
            var field = record.target.tagName === 'OPTION' ? record.target.closest('select') : record.target;
            return isTrackedField(field, true) || (record.attributeName === 'name' && isTrackedField(field, true, record.oldValue));
          }
          return Array.prototype.some.call(record.addedNodes, hasField) || Array.prototype.some.call(record.removedNodes, hasField);
        })) { collectDeclaredNames(); bindEditors(); schedule(); }
      }).observe(form, { subtree: true, childList: true, attributes: true, attributeOldValue: true, attributeFilter: ['name', 'value', 'checked', 'selected', 'form', 'data-sav-settings-dirty-fields'] });
    }, 0);
    function hasField(node) {
      if (node.nodeType !== 1) return false;
      if (node.hasAttribute('data-sav-settings-dirty-fields') || node.querySelector('[data-sav-settings-dirty-fields]') || isTrackedField(node, true)) return true;
      return Array.prototype.some.call(node.querySelectorAll('input,select,textarea'), function (field) { return isTrackedField(field, true); });
    }
    return { refresh: schedule, isDirty: dirty, changedNames: changedNames, isBusy: function () { return busy; }, setBusy: setBusy };
  };
})();
