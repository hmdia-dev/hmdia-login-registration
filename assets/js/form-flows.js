(function () {
  'use strict';
  var serial = 0, own = function (object, key) { return Object.prototype.hasOwnProperty.call(object, key); };
  var operators = ['equals', 'not_equals', 'contains', 'not_contains', 'is_empty', 'not_empty'];
  var controllerTypes = ['text', 'email', 'number', 'url', 'date', 'textarea', 'select', 'multiselect', 'checkbox', 'radio', 'country', 'password'];
  function uppercase(value) { return value.replace(/[a-z]/g, function (letter) { return String.fromCharCode(letter.charCodeAt(0) - 32); }); }
  function list(root, selector) { return Array.prototype.slice.call(root.querySelectorAll(selector)); }
  function record(value) { return value && typeof value === 'object' && !Array.isArray(value); }
  function text(value, bytes, characters) {
    if (typeof value !== 'string') return null;
    for (var i = 0; i < value.length; i++) {
      var code = value.charCodeAt(i);
      if (code >= 0xd800 && code <= 0xdbff) { var next = value.charCodeAt(++i); if (!(next >= 0xdc00 && next <= 0xdfff)) return null; }
      else if (code >= 0xdc00 && code <= 0xdfff) return null;
    }
    if (new TextEncoder().encode(value).length > bytes || /[\x00-\x08\x0e-\x1f\x7f]/.test(value)) return null;
    value = value.replace(/\r\n?/g, '\n').replace(/^[\x00\x09-\x0d\x20]+|[\x00\x09-\x0d\x20]+$/g, '');
    if (Array.from(value).length > characters || /[\x00-\x08\x0e-\x1f\x7f]/.test(value)) return null;
    return value;
  }
  function normalizeValue(field, value) {
    if (field.type === 'password') return typeof value === 'string' && value.length <= 40000 ? (value === '' ? '' : '1') : null;
    var options = Array.isArray(field.options) ? field.options : [], multiple = !!field.multiple;
    if (multiple) {
      if (!Array.isArray(value) || value.length > 40) return null;
      var normalized = [];
      for (var i = 0; i < value.length; i++) {
        var item = text(value[i], 500, 10000);
        if (item === null || options.indexOf(item) === -1) return null;
        if (normalized.indexOf(item) === -1) normalized.push(item);
      }
      return normalized;
    }
    var scalar = text(value, 40000, 10000);
    if (scalar === null) return null;
    if (field.type === 'checkbox') return scalar === '' || scalar === '1' ? scalar : null;
    if (field.type === 'country') scalar = uppercase(scalar);
    if (['select', 'radio', 'country'].indexOf(field.type) !== -1 && scalar !== '' && options.indexOf(scalar) === -1) return null;
    return scalar;
  }
  function schemaMap(schema) {
    if (!Array.isArray(schema) || schema.length > 40) return null;
    var fields = Object.create(null);
    for (var i = 0; i < schema.length; i++) {
      var field = schema[i];
      if (!record(field) || typeof field.key !== 'string' || !/^(?:custom:)?[a-z0-9_-]{1,50}$/.test(field.key) || typeof field.type !== 'string' || own(fields, field.key)) return null;
      var options = own(field, 'options') ? field.options : [];
      if (!Array.isArray(options) || options.length > 300) return null;
      var cleanOptions = [];
      for (var j = 0; j < options.length; j++) { var option = text(options[j], 500, 500); if (option === null) return null; if (cleanOptions.indexOf(option) === -1) cleanOptions.push(option); }
      fields[field.key] = { key: field.key, type: field.type, options: cleanOptions, multiple: field.type === 'multiselect' || field.type === 'checkbox' && cleanOptions.length > 0, controller: !!field.controller && controllerTypes.indexOf(field.type) !== -1, conditional: !!field.conditional && ['password'].indexOf(field.type) === -1, parentGroup: field.parent_group || '' };
    }
    return Object.keys(fields).every(function (key) {
      var parent = fields[key].parentGroup;
      return !parent || typeof parent === 'string' && own(fields, parent) && fields[parent].type === 'group';
    }) ? fields : null;
  }
  function cleanConditions(conditions, fields) {
    var clean = Object.create(null), total = 0;
    if (Array.isArray(conditions) && conditions.length === 0) return clean;
    if (!record(conditions) || Object.keys(conditions).length > 30) return null;
    var targets = Object.keys(conditions);
    for (var i = 0; i < targets.length; i++) {
      var key = targets[i], group = conditions[key], target = fields[key], rules = [];
      if (!target || !target.conditional || !record(group) || Object.keys(group).some(function (key) { return ['match', 'rules', 'type'].indexOf(key) === -1; }) || group.type !== target.type || ['all', 'any'].indexOf(group.match) === -1 || !Array.isArray(group.rules) || group.rules.length < 1 || group.rules.length > 5) continue;
      var valid = true;
      total += group.rules.length;
      if (total > 100) return null;
      for (var j = 0; j < group.rules.length; j++) {
        var rule = group.rules[j], controller = record(rule) && fields[rule.field];
        if (!record(rule) || Object.keys(rule).some(function (key) { return ['field', 'operator', 'value', 'type'].indexOf(key) === -1; }) || typeof rule.field !== 'string' || !controller || !controller.controller || rule.field === key || rule.type !== controller.type || operators.indexOf(rule.operator) === -1) { valid = false; break; }
        if (controller.type === 'password' && (['is_empty', 'not_empty'].indexOf(rule.operator) === -1 || rule.value !== '')) { valid = false; break; }
        var value = text(rule.value, 800, 200);
        if (value === null) { valid = false; break; }
        if (['is_empty', 'not_empty'].indexOf(rule.operator) !== -1) value = '';
        else {
          if (controller.type === 'country') value = uppercase(value);
          if ((controller.multiple || ['select', 'radio', 'country'].indexOf(controller.type) !== -1 && ['equals', 'not_equals'].indexOf(rule.operator) !== -1) && (controller.options || []).indexOf(value) === -1) { valid = false; break; }
          if (controller.multiple && value === '') { valid = false; break; }
          if (controller.type === 'checkbox' && !controller.multiple && value !== '1') { valid = false; break; }
        }
        rules.push({ field: rule.field, operator: rule.operator, value: value, type: rule.type });
      }
      if (valid) clean[key] = { match: group.match, rules: rules, type: group.type };
    }
    var state = Object.create(null);
    function visit(key) {
      if (state[key] === 1) return false;
      if (state[key] === 2) return true;
      state[key] = 1;
      var parent = fields[key].parentGroup;
      if (parent && !visit(parent)) return false;
      var rules = own(clean, key) ? clean[key].rules : [];
      for (var n = 0; n < rules.length; n++) if (!visit(rules[n].field)) return false;
      state[key] = 2; return true;
    }
    return Object.keys(clean).every(visit) ? clean : null;
  }
  /** Pure shared-rule evaluator. Invalid data retains the original visible fields. */
  function activeKeys(conditions, schema, rawValues) {
    if (!Array.isArray(schema)) return [];
    var allKeys = schema.filter(function (field) { return record(field) && typeof field.key === 'string'; }).map(function (field) { return field.key; }), fields = schemaMap(schema);
    if (!fields || !record(rawValues)) return allKeys;
    var clean = cleanConditions(conditions, fields);
    if (clean === null || !Object.keys(clean).length) return allKeys;
    var values = Object.create(null), active = Object.create(null), invalid = false;
    function visible(key) {
      if (own(active, key)) return active[key];
      var parent = fields[key].parentGroup;
      if (parent && !visible(parent)) { active[key] = false; return false; }
      if (!own(clean, key)) { active[key] = true; return true; }
      var group = clean[key], results = group.rules.map(function (rule) {
        if (!visible(rule.field)) return false;
        if (!own(values, rule.field)) {
          var field = fields[rule.field], raw = own(rawValues, rule.field) ? rawValues[rule.field] : field.multiple ? [] : '';
          values[rule.field] = normalizeValue(field, raw);
        }
        var value = values[rule.field];
        if (value === null) { invalid = true; return false; }
        var multiple = Array.isArray(value), empty = multiple ? value.length === 0 : value === '';
        if (rule.operator === 'is_empty') return empty;
        if (rule.operator === 'not_empty') return !empty;
        var match = multiple ? value.indexOf(rule.value) !== -1 : rule.operator === 'contains' || rule.operator === 'not_contains' ? value.indexOf(rule.value) !== -1 : value === rule.value;
        return rule.operator === 'not_equals' || rule.operator === 'not_contains' ? !match : match;
      });
      active[key] = group.match === 'all' ? results.every(Boolean) : results.some(Boolean);
      return active[key];
    }
    var selected = allKeys.filter(visible);
    return invalid && !schema.some(function (field) { return field.type === 'group'; }) ? allKeys : selected;
  }
  function controlsFor(form, field, row) {
    var names = [field.name, field.name + '[]'];
    if (field.type === 'file' && field.name.indexOf('contact_fields[') === 0) names.push('hmdia_contact_file_' + field.key, 'hmdia_contact_file_' + field.key + '[]');
    var controls = list(form, '[name]').filter(function (input) { return names.indexOf(input.name) !== -1 || (field.type === 'address' && input.name.indexOf(field.name + '[') === 0); });
    if (!controls.length && row) controls = list(row, 'input,select,textarea');
    return controls;
  }
  function rowFor(form, field) {
    var explicit = list(form, '[data-hmdia-form-field-key]').filter(function (row) { return row.getAttribute('data-hmdia-form-field-key') === field.key; })[0];
    if (explicit) return explicit;
    var previewRow = list(form, '[data-contact-preview-field]').filter(function (row) { return row.getAttribute('data-contact-preview-field') === field.key; })[0];
    if (previewRow) return previewRow;
    var input = controlsFor(form, field)[0];
    return input ? (input.closest('.ui-field-front,.ui-contact-field') || (field.type === 'hidden' ? input : null)) : null;
  }
  function focusControl(input, row) {
    if (!input) return;
    if (input.getAttribute('aria-hidden') === 'true' || input.tabIndex < 0) {
      var scope = input.closest('.ui-contact-multi-enhanced,[data-ui-enhanced-select],[data-ui-file-upload]') || row;
      var proxy = scope && scope.querySelector('.ui-contact-multi-trigger:not([disabled]),.ui-enhanced-select-trigger:not([disabled]),.ui-date-trigger:not([disabled]),[data-ui-file-trigger]:not([disabled])');
      if (proxy && proxy.getClientRects().length) { proxy.focus(); return; }
    }
    input.focus();
  }
  function setup(marker) {
    if (marker.hmdiaProFlow) return;
    var config;
    try { config = JSON.parse(marker.getAttribute('data-hmdia-pro-flow-config') || ''); } catch (error) { return; }
    if (!config || !Array.isArray(config.steps) || config.steps.length === 1 || config.steps.length > 8 || !Array.isArray(config.fields) || !config.assignments || !config.strings) return;
    var conditions = config.conditionsSupported === false ? Object.create(null) : config.conditions || Object.create(null), hasConditions = Object.keys(conditions).length > 0, stepped = !!config.enabled && config.steps.length >= 2;
    if (!stepped && !hasConditions) return;
    var form = marker.closest('form,[data-ui-contact-preview-form]');
    if (!form) return;
    var postSubmission = config.surface === 'post-submission';
    var rows = [], groups = [], seen = [], id = 'hmdia-pro-form-flow-' + (++serial), current = 1, currentSteps = [], savedControls = new Map(), savedRows = new Map();
    config.fields.forEach(function (field) {
      var row = rowFor(form, field), step = Number(config.assignments[field.key]);
      if (!row || seen.indexOf(row) !== -1) return;
      if (field.type === 'group') {
        groups.push({ key: field.key, row: row });
        return;
      }
      if (!Number.isInteger(step) || step < 1 || step > config.steps.length) step = 1;
      rows.push({ key: field.key, field: field, row: row, step: step, active: true }); seen.push(row);
    });
    if (!rows.length) return;
    var progress = null, caption = null, track = null, fill = null, stepsList = null, renderedSteps = '', navigation = null, back = null, next = null;
    if (stepped) {
      progress = document.createElement('div'); progress.className = 'hmdia-pro-flow-progress';
      progress.setAttribute('role', 'group'); progress.setAttribute('aria-label', config.strings.progress);
      caption = document.createElement('p'); caption.className = 'hmdia-pro-flow-caption'; caption.id = id + '-caption'; caption.setAttribute('role', 'status'); caption.setAttribute('aria-live', 'polite');
      progress.appendChild(caption);
      if (config.stepStyle === 'numbered') {
        progress.classList.add('hmdia-pro-flow-numbered');
        stepsList = document.createElement('ol');
        stepsList.className = 'hmdia-pro-flow-step-list';
        stepsList.setAttribute('role', 'list');
        progress.appendChild(stepsList);
      } else {
        track = document.createElement('div'); track.className = 'hmdia-pro-flow-track'; track.setAttribute('role', 'progressbar'); track.setAttribute('aria-labelledby', caption.id); track.setAttribute('aria-valuemin', '1');
        fill = document.createElement('span'); track.appendChild(fill); progress.appendChild(track);
      }
      form.insertBefore(progress, form.firstChild);
      navigation = document.createElement('div'); navigation.className = 'hmdia-pro-flow-navigation';
      back = document.createElement('button'); back.type = 'button'; back.className = 'hmdia-pro-flow-back'; back.textContent = config.strings.back;
      next = document.createElement('button'); next.type = 'button'; next.className = 'hmdia-pro-flow-next'; next.textContent = config.strings.next;
      navigation.appendChild(back); navigation.appendChild(next); form.appendChild(navigation);
    }
    var extras = stepped ? list(form, '.ui-terms,.ui-terms-row,.ui-terms-control,.ui-captcha,.ui-passwordless-note,.ui-submit-spacing,.ui-submit') : [];
    if (postSubmission && stepped) extras = list(form, '[data-hfc-layout-submit]');
    extras = extras.filter(function (node) { return !extras.some(function (parent) { return parent !== node && parent.contains(node); }); });
    var layouts = list(form, postSubmission ? '[data-hfc-layout-container-view]' : '.ui-registration-field-columns,.ui-contact-layout-two');
    function setHidden(node, hidden) { node.toggleAttribute('data-hmdia-flow-hidden', !!hidden); }
    function conditionalVisibility(item, visible) {
      if (!savedRows.has(item.row)) savedRows.set(item.row, item.row.getAttribute('aria-hidden'));
      item.row.toggleAttribute('data-hmdia-condition-hidden', !visible);
      if (!visible) item.row.setAttribute('aria-hidden', 'true');
      else { var aria = savedRows.get(item.row); if (aria === null) item.row.removeAttribute('aria-hidden'); else item.row.setAttribute('aria-hidden', aria); }
      var rowControls = list(item.row, 'input,select,textarea,button');
      if (item.row.matches('input,select,textarea,button')) rowControls.unshift(item.row);
      rowControls.forEach(function (control) {
        if (!visible) {
          if (!savedControls.has(control)) savedControls.set(control, { disabled: control.disabled, required: control.required, aria: control.getAttribute('aria-required') });
          control.disabled = true;
          if ('required' in control) control.required = false;
          if (control.hasAttribute('aria-required')) control.setAttribute('aria-required', 'false');
        } else if (savedControls.has(control)) {
          var state = savedControls.get(control); control.disabled = state.disabled;
          if ('required' in control) control.required = state.required;
          if (state.aria === null) control.removeAttribute('aria-required'); else control.setAttribute('aria-required', state.aria);
          savedControls.delete(control);
        }
      });
      item.active = visible;
    }
    function values() {
      var result = Object.create(null);
      rows.forEach(function (item) {
        if (!item.field.controller) return;
        var inputs = controlsFor(form, item.field, item.row), first = inputs[0], value = item.field.multiple ? [] : '';
        if (item.field.multiple) {
          inputs.forEach(function (input) {
            if (input.tagName === 'SELECT') list(input, 'option:checked').forEach(function (option) { value.push(option.value); });
            else if ((input.type === 'checkbox' || input.type === 'radio') && input.checked) value.push(input.value);
          });
        } else if (first && first.type === 'radio') { var checked = inputs.filter(function (input) { return input.checked; })[0]; value = checked ? checked.value : ''; }
        else if (first && first.type === 'checkbox') value = first.checked ? first.value : '';
        else if (first) value = item.field.type === 'password' ? (first.value === '' ? '' : '1') : first.value;
        result[item.key] = value;
      });
      return result;
    }
    function availableSteps() {
      var available = [];
      for (var step = 1; step <= config.steps.length; step++) { var assigned = rows.filter(function (item) { return item.step === step; }); if (step === config.steps.length || !assigned.length || assigned.some(function (item) { return item.active; })) available.push(step); }
      return available;
    }
    function focusStep() {
      var active = rows.filter(function (item) { return item.active && (!stepped || item.step === current); });
      var target = active.length ? active[0].row.querySelector('input:not([type="hidden"]):not([disabled]),select:not([disabled]),textarea:not([disabled]),button:not([disabled])') : stepped && !next.hidden ? next : form.querySelector(postSubmission ? '[data-hfc-layout-submit] button,button[data-hfc-layout-submit]' : '.ui-submit');
      focusControl(target, active.length ? active[0].row : form);
    }
    function updateProgress(index) {
      var statusParts = [index + 1, currentSteps.length, config.steps[current - 1]];
      var status = (config.strings.stepStatus || 'Step %1$d of %2$d: %3$s').replace(/%([1-3])\$[ds]/g, function (token, position) {
        return statusParts[Number(position) - 1];
      });
      if (caption.textContent !== status) caption.textContent = status;
      if (!stepsList) {
        track.setAttribute('aria-valuemax', String(currentSteps.length)); track.setAttribute('aria-valuenow', String(index + 1)); track.setAttribute('aria-valuetext', config.steps[current - 1]); fill.style.width = ((index + 1) * 100 / currentSteps.length) + '%';
        return;
      }
      var signature = currentSteps.join(',');
      if (renderedSteps !== signature) {
        stepsList.textContent = '';
        stepsList.classList.toggle('has-multiple-steps', currentSteps.length > 2);
        currentSteps.forEach(function (step, position) {
          var item = document.createElement('li');
          var number = document.createElement('span');
          var label = document.createElement('span');
          number.className = 'hmdia-pro-flow-step-number';
          number.setAttribute('aria-hidden', 'true');
          number.textContent = String(position + 1);
          label.className = 'hmdia-pro-flow-step-title';
          label.textContent = config.steps[step - 1];
          item.append(number, label);
          stepsList.appendChild(item);
        });
        renderedSteps = signature;
      }
      Array.prototype.forEach.call(stepsList.children, function (item, position) {
        if (position === index) item.setAttribute('aria-current', 'step');
        else item.removeAttribute('aria-current');
      });
    }
    function show(step, focus) {
      if (stepped) {
        currentSteps = availableSteps(); current = Math.min(config.steps.length, Math.max(1, Number(step) || 1));
        if (currentSteps.indexOf(current) === -1) current = currentSteps.filter(function (candidate) { return candidate >= current; })[0] || currentSteps[currentSteps.length - 1];
        rows.forEach(function (item) { setHidden(item.row, item.step !== current); });
        extras.forEach(function (node) { setHidden(node, current !== config.steps.length); });
        var index = currentSteps.indexOf(current);
        back.hidden = index <= 0; next.hidden = current === config.steps.length;
        updateProgress(index);
        form.setAttribute('data-hmdia-flow-current-step', String(current));
      }
      layouts.forEach(function (layout) { var owned = rows.filter(function (item) { return layout.contains(item.row); }); setHidden(layout, owned.length > 0 && owned.every(function (item) { return !item.active || stepped && item.step !== current; })); });
      if (focus) focusStep();
      window.dispatchEvent(new Event('resize'));
      form.dispatchEvent(new CustomEvent('hmdia:form-flow-step', { bubbles: true, detail: { surface: config.surface, step: stepped ? current : 1 } }));
    }
    function updateConditions() {
      if (postSubmission) {
        rows.forEach(function (item) { item.active = !item.row.querySelector('[data-hfc-condition-hidden="1"]'); });
        show(current, false);
        return;
      }
      var selected = activeKeys(conditions, config.fields, values()), lostFocus = false;
      groups.forEach(function (group) { setHidden(group.row, selected.indexOf(group.key) === -1); });
      rows.forEach(function (item) { var visible = selected.indexOf(item.key) !== -1; if (!visible && item.row.contains(document.activeElement)) lostFocus = true; conditionalVisibility(item, visible); });
      show(current, lostFocus);
    }
    function validateRows(all) {
      if (postSubmission && config.preview === true) return true;
      if (postSubmission && form.hfcRefreshConditions) form.hfcRefreshConditions();
      for (var i = 0; i < rows.length; i++) {
        var item = rows[i];
        if (!item.active || stepped && !all && item.step !== current) continue;
        if (postSubmission && form.hfcValidateStepField) {
          var invalidControl = form.hfcValidateStepField(item.row);
          if (invalidControl) { show(item.step, false); invalidControl.focus(); return false; }
        }
        var inputs = list(item.row, 'input,select,textarea');
        for (var j = 0; j < inputs.length; j++) {
          if (window.HMDIA_Registration_Field_Validation) window.HMDIA_Registration_Field_Validation.prepare(inputs[j]);
          if (inputs[j].disabled || typeof inputs[j].checkValidity !== 'function' || inputs[j].checkValidity()) continue;
          show(item.step, false); inputs[j].reportValidity(); focusControl(inputs[j], item.row); return false;
        }
      }
      return true;
    }
    if (stepped) {
      var designPreview = config.preview === true && document.body.hasAttribute('data-hmdia-design-step-preview');
      back.addEventListener('click', function () { show(currentSteps[Math.max(0, currentSteps.indexOf(current) - 1)], true); });
      next.addEventListener('click', function () { if (designPreview || validateRows(false)) show(currentSteps[Math.min(currentSteps.length - 1, currentSteps.indexOf(current) + 1)], true); });
    }
    function guardSubmission(event) {
      if (postSubmission && form.hfcRefreshConditions) form.hfcRefreshConditions();
      updateConditions();
      if (stepped && current !== config.steps.length) { event.preventDefault(); event.stopImmediatePropagation(); if (validateRows(false)) show(currentSteps[Math.min(currentSteps.length - 1, currentSteps.indexOf(current) + 1)], true); return; }
      if (!validateRows(true)) { event.preventDefault(); event.stopImmediatePropagation(); }
    }
    var submitting = function (event) { if (event.target === form) guardSubmission(event); };
    var continuing = function (event) {
      if (config.surface !== 'registration') return;
      var target = event.target && event.target.closest && event.target.closest('[data-hmdia-google-registration-continue]');
      if (!target) return;
      var owner = target.closest('form');
      if (!owner) { var slot = target.closest('[data-hmdia-google-button][data-hmdia-google-purpose="registration"]'), root = slot && slot.closest('[data-ui-root]'); owner = root && root.querySelector('[data-ui-form="register"]'); }
      if (owner === form) guardSubmission(event);
    };
    var invalid = function (event) {
      if (!stepped || !event.target || event.target.disabled) return;
      var item = rows.filter(function (row) { return row.active && row.row.contains(event.target); })[0];
      if (item && item.step !== current) show(item.step, false);
      else if (!item && current !== config.steps.length && extras.some(function (node) { return node.contains(event.target); })) show(config.steps.length, false);
    };
    var changed = function (event) { if (!event.target.closest('.hmdia-pro-flow-navigation')) updateConditions(); };
    var resetting = function () { window.setTimeout(function () { current = 1; updateConditions(); }, 0); };
    window.addEventListener('submit', submitting, true); window.addEventListener('click', continuing, true); form.addEventListener('invalid', invalid, true); form.addEventListener('reset', resetting); form.addEventListener('input', changed); form.addEventListener('change', changed);
    if (postSubmission) form.addEventListener('hfc:conditions-updated', updateConditions);
    marker.hmdiaProFlow = { show: show, config: config, updateConditions: updateConditions, destroy: function () {
      rows.forEach(function (item) { setHidden(item.row, false); if (!postSubmission) { conditionalVisibility(item, true); item.row.removeAttribute('data-hmdia-condition-hidden'); } });
      extras.concat(layouts).forEach(function (node) { setHidden(node, false); });
      groups.forEach(function (group) { setHidden(group.row, false); });
      if (progress) progress.remove(); if (navigation) navigation.remove(); form.classList.remove('hmdia-pro-flow-form'); form.removeAttribute('data-hmdia-flow-current-step');
      if (postSubmission) form.removeEventListener('hfc:conditions-updated', updateConditions);
      window.removeEventListener('submit', submitting, true); window.removeEventListener('click', continuing, true); form.removeEventListener('invalid', invalid, true); form.removeEventListener('reset', resetting); form.removeEventListener('input', changed); form.removeEventListener('change', changed); marker.hmdiaProFlow = null;
    } };
    form.classList.add('hmdia-pro-flow-form'); updateConditions();
  }
  function scan(root) { if (root.matches && root.matches('[data-hmdia-pro-form-flow]')) setup(root); list(root, '[data-hmdia-pro-form-flow]').forEach(setup); }
  function preview(root, detail, parentOrigin) {
    if (!detail || ['registration', 'contact'].indexOf(detail.surface) === -1 || !detail.flow || !Array.isArray(detail.schema)) return;
    list(root, '[data-hmdia-pro-form-flow]').forEach(function (marker) {
      var config;
      try { config = JSON.parse(marker.getAttribute('data-hmdia-pro-flow-config') || ''); } catch (error) { return; }
      if (!config.preview || config.surface !== detail.surface || (config.formId || '0') !== (detail.formId || '0') || parentOrigin !== undefined && (!config.parentOrigin || config.parentOrigin !== parentOrigin)) return;
      if (marker.hmdiaProFlow) marker.hmdiaProFlow.destroy();
      config.enabled = detail.flow.enabled; config.steps = detail.flow.steps; config.assignments = detail.flow.assignments; config.fields = detail.schema; config.conditions = detail.flow.conditions || Object.create(null);
      if (detail.stepStyle === 'numbered' || detail.stepStyle === 'progress') config.stepStyle = detail.stepStyle;
      marker.setAttribute('data-hmdia-pro-flow-config', JSON.stringify(config));
      setup(marker);
      if (config.enabled && marker.hmdiaProFlow && Number.isInteger(detail.step) && detail.step > 0 && detail.step <= config.steps.length) {
        marker.hmdiaProFlow.show(detail.step, false);
      }
    });
  }
  function ready() {
    scan(document);
    new MutationObserver(function (records) { records.forEach(function (change) { Array.prototype.forEach.call(change.addedNodes, function (node) { if (node.nodeType === 1) scan(node); }); }); }).observe(document.body, { childList: true, subtree: true });
  }
  window.HMDIA_Pro_FormFlows = { preview: preview, activeKeys: activeKeys, mount: setup };
  window.addEventListener('message', function (event) { if (window.parent === window || event.source !== window.parent || !event.data || event.data.type !== 'hmdiaProFormFlowPreview') return; preview(document, event.data.detail, event.origin); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();
