(function () {
  'use strict';
  var own = function (object, key) { return Object.prototype.hasOwnProperty.call(object, key); };
  var controllerTypes = ['text', 'email', 'number', 'url', 'date', 'textarea', 'select', 'multiselect', 'checkbox', 'radio', 'country', 'password'];
  var operatorKeys = ['equals', 'not_equals', 'contains', 'not_contains', 'is_empty', 'not_empty'];
  function all(root, selector) { return Array.prototype.slice.call(root.querySelectorAll(selector)); }
  function record(value) { return value && typeof value === 'object' && !Array.isArray(value); }
  function trim(value) { return String(value).replace(/\r\n?/g, '\n').replace(/^[\x00\x09-\x0d\x20]+|[\x00\x09-\x0d\x20]+$/g, ''); }
  function previewFrames() { return all(document, 'iframe[data-sav-form-preview-frame],iframe[data-sav-popup-preview-frame],iframe[data-sav-auth-inline-preview-frame]'); }
  function schemaFields(fields) {
    return fields.map(function (field) {
      var clean = { key: field.key, name: field.name, label: field.label, type: field.type, conditional: !!field.conditional, controller: !!field.controller, options: Array.isArray(field.options) ? field.options : [], multiple: !!field.multiple };
      if (field.parent_group) clean.parent_group = field.parent_group;
      return clean;
    });
  }
  function initialize(editor) {
    if (editor.hmdiaProFlowEditor) return;
    var surface = editor.getAttribute('data-hmdia-pro-flow-editor'), payload = editor.querySelector('[data-hmdia-pro-flow-payload]'), enabled = editor.querySelector('[data-hmdia-pro-flow-enabled]'), guidance = editor.querySelector('[data-hmdia-pro-flow-break-guidance]'), conditionRoot = editor.querySelector('[data-hmdia-pro-flow-conditions]'), form = editor.closest('form'), schema, flow;
    var styleInput = editor.querySelector('[data-hmdia-pro-flow-style]');
    if (!payload || !form || !window.HMDIA_Pro_StepEditor) return;
    try { schema = JSON.parse(editor.getAttribute('data-hmdia-pro-flow-schema')); flow = JSON.parse(payload.value); } catch (error) { return; }
    if (!Array.isArray(schema) || !flow || !Array.isArray(flow.steps) || !flow.assignments) return;
    schema = schemaFields(schema);
    var strings = window.HMDIA_Pro_FormFlows_Admin || {}, timer = 0, previewTimer = 0, previewStep = 1, conditionSupported = editor.getAttribute('data-hmdia-pro-conditions-supported') !== '0' && !!conditionRoot, allTargets = editor.getAttribute('data-hmdia-pro-all-condition-targets') === '1';
    var originalConditions = record(flow.conditions) ? flow.conditions : Object.create(null), originalAssignments = flow.assignments;
    flow.conditions = Object.create(null); flow.assignments = Object.create(null);
    Object.keys(originalConditions).forEach(function (key) { flow.conditions[key] = originalConditions[key]; });
    Object.keys(originalAssignments).forEach(function (key) { flow.assignments[key] = originalAssignments[key]; });
    function cards() { return all(form, '[data-hmdia-condition-surface="' + surface + '"] [data-hmdia-condition-group]'); }
    var registration = surface === 'registration';
    var builder = form.querySelector(registration ? '[data-ui-registration-fields-builder]' : '[data-sav-contact-builder]');
    var list = builder && builder.querySelector(registration ? '[data-ui-registration-fields-list]' : '[data-sav-contact-builder-list]');
    var rowSelector = registration ? '[data-ui-registration-field-row]' : '[data-sav-contact-field-row]';
    var contactLists = '[data-sav-contact-builder-list],[data-sav-contact-group-list]';

    function keyFor(row) {
      if (registration && row.hasAttribute('data-ui-visual-row')) return row.dataset.uiVisualKey;
      var token = row.querySelector(registration ? '[data-ui-field-order]' : '[data-sav-contact-field-key]');
      var custom = registration && row.querySelector('[data-ui-cf-key]');
      return token && (custom ? 'custom:' + custom.value : token.value);
    }

    function rowFor(key) {
      return list && all(list, rowSelector).find(function (row) { return keyFor(row) === key; });
    }
    function mountFor(key) {
      var row = rowFor(key);
      if (row && row.hasAttribute('data-ui-visual-row')) return null;
      var type = !registration && row && row.querySelector('[data-sav-contact-field-type]');
      if (type && ['separator', 'spacer'].indexOf(type.value) !== -1) return null;
      var body = row && row.querySelector('[data-ui-cf-body],[data-ui-core-body],[data-sav-contact-row-body]'); if (!body) return null;
      var slot = body.querySelector('[data-hmdia-field-condition-slot]');
      if (!slot) { slot = document.createElement('div'); slot.setAttribute('data-hmdia-field-condition-slot', ''); body.appendChild(slot); }
      slot.className = 'hmdia-field-condition-slot hmdia-pro-field-conditions'; slot.setAttribute('data-hmdia-condition-surface', surface); slot.removeAttribute('data-hmdia-free-condition'); return slot;
    }
    function string(key, fallback) { return strings[key] || fallback; }
    function fieldsMap() { var fields = Object.create(null); schema.forEach(function (field) { fields[field.key] = field; }); return fields; }
    function updatePreview() {
      var detail = { surface: surface, formId: editor.getAttribute('data-hmdia-pro-flow-contact-id') || '0', flow: flow, schema: schema, step: previewStep };
      if (styleInput) detail.stepStyle = styleInput.value;
      if (window.HMDIA_Pro_FormFlows && typeof window.HMDIA_Pro_FormFlows.preview === 'function') window.HMDIA_Pro_FormFlows.preview(document, detail);
      previewFrames().forEach(function (frame) { try { if (frame.contentWindow) frame.contentWindow.postMessage({ type: 'hmdiaProFormFlowPreview', detail: detail }, frame.hasAttribute('sandbox') && !frame.sandbox.contains('allow-same-origin') ? '*' : window.location.origin); } catch (error) {} });
    }
    function collectConditions() {
      if (!conditionSupported) return;
      var next = Object.create(null), fields = fieldsMap();
      cards().forEach(function (card) {
        var key = card.getAttribute('data-hmdia-condition-group'), target = fields[key];
        if (!target || !target.conditional) return;
        var group = { match: card.querySelector('[data-hmdia-condition-match]').value, rules: [], type: target.type };
        all(card, '[data-hmdia-condition-rule]').forEach(function (row) {
          var fieldControl = row.querySelector('[data-hmdia-condition-field]'), operatorControl = row.querySelector('[data-hmdia-condition-operator]'), valueControl = row.querySelector('[data-hmdia-condition-value]'), controller = fields[fieldControl.value];
          if (!controller || !controller.controller) return;
          var operator = operatorControl.value, rawValue = valueControl ? valueControl.value : '', value = operator === 'is_empty' || operator === 'not_empty' ? '' : trim(rawValue);
          if (controller.type === 'country') value = value.replace(/[a-z]/g, function (letter) { return String.fromCharCode(letter.charCodeAt(0) - 32); });
          if (valueControl) valueControl.setCustomValidity(Array.from(value).length > 200 || /[\x00-\x08\x0e-\x1f\x7f]/.test(rawValue) ? string('conditionValueLimit', 'Use up to 200 characters without control characters.') : '');
          group.rules.push({ field: controller.key, operator: operator, value: value, type: controller.type });
        });
        if (group.rules.length) next[key] = group;
      });
      flow.conditions = next;
    }
    function outgoingConditions() { return Object.keys(flow.conditions).length ? flow.conditions : []; }
    function schedulePreview(step) {
      if (Number.isInteger(step)) previewStep = step;
      window.clearTimeout(previewTimer);
      previewTimer = window.setTimeout(updatePreview, 120);
    }
    function serialize(step) {
      if (guidance) guidance.hidden = !flow.enabled;
      collectConditions();
      refreshControllerChoices();
      var next = JSON.stringify({ enabled: flow.enabled, steps: flow.steps, assignments: Object.keys(flow.assignments).length ? flow.assignments : [], conditions: outgoingConditions() });
      if (payload.value !== next) {
        payload.value = next;
        payload.dispatchEvent(new Event('change', { bubbles: true }));
      }
      schedulePreview(step);
      updateConditionLimits();
    }
    function node(tag, className, content) { var element = document.createElement(tag); if (className) element.className = className; if (content !== undefined) element.textContent = content; return element; }
    function button(attribute, label, danger) { var control = node('button', 'hmdia-pro-condition-button' + (danger ? ' is-remove' : ''), label); control.type = 'button'; control.setAttribute(attribute, ''); return control; }
    function select(attribute, label, choices, value) {
      var control = node('select'); control.setAttribute(attribute, ''); control.setAttribute('aria-label', label);
      choices.forEach(function (choice) { var option = node('option', '', choice.label); option.value = choice.value; control.appendChild(option); });
      control.value = value === undefined ? choices.length ? choices[0].value : '' : value;
      return control;
    }
    function labeled(label, control) { var wrapper = node('label', 'hmdia-pro-condition-control'); wrapper.appendChild(node('span', '', label)); wrapper.appendChild(control); return wrapper; }
    function reaches(start, destination, visited, fields) {
      if (start === destination) return true;
      if (visited.has(start)) return false;
      visited.add(start);
      var parent = fields[start] && fields[start].parent_group;
      if (parent && reaches(parent, destination, visited, fields)) return true;
      return own(flow.conditions, start) && flow.conditions[start].rules.some(function (rule) { return reaches(rule.field, destination, visited, fields); });
    }
    function controllers(target) {
      var fields = fieldsMap();
      return schema.filter(function (field) { return field.controller && field.key !== target && !reaches(field.key, target, new Set(), fields); });
    }
    function allowsMove(item, container) {
      if (registration || !conditionSupported || !Object.keys(flow.conditions).length) return true;
      var from = item.parentElement.closest(contactLists);
      if (from === container) return true;
      var parent = container.closest('[data-sav-contact-group-row]');
      var fields = fieldsMap();
      var candidates = item.matches(rowSelector) ? [item] : all(item, rowSelector);
      candidates.forEach(function (row) {
        var key = keyFor(row);
        if (fields[key] && row.parentElement.closest(contactLists) === from) {
          fields[key] = Object.assign({}, fields[key], { parent_group: parent ? keyFor(parent) : '' });
        }
      });
      return Object.keys(flow.conditions).every(function (key) {
        return flow.conditions[key].rules.every(function (rule) { return !reaches(rule.field, key, new Set(), fields); });
      });
    }
    function totalRules() { return Object.keys(flow.conditions).reduce(function (total, key) { return total + flow.conditions[key].rules.length; }, 0); }
    function unary(operator) { return operator === 'is_empty' || operator === 'not_empty'; }
    function choiceComparison(field, operator) { return !unary(operator) && (field.multiple || field.type === 'checkbox' || ['select', 'radio', 'country'].indexOf(field.type) !== -1 && ['equals', 'not_equals'].indexOf(operator) !== -1); }
    function operatorsFor(field) { return field && field.type === 'password' ? ['is_empty', 'not_empty'] : operatorKeys; }
    function defaultOperator(field) { return field && field.type === 'password' ? 'not_empty' : 'equals'; }
    function defaultValue(field, operator) { return unary(operator) ? '' : field.type === 'checkbox' && !field.multiple ? '1' : choiceComparison(field, operator) && field.options.length ? field.options[0] : ''; }
    function valueControl(row, rule) {
      var holder = row.querySelector('[data-hmdia-condition-value-wrap]'), fields = fieldsMap(), field = fields[rule.field];
      holder.textContent = ''; holder.hidden = unary(rule.operator);
      var control;
      if (field && choiceComparison(field, rule.operator)) {
        var choices = field.type === 'checkbox' && !field.multiple ? [{ value: '1', label: string('conditionChecked', 'Checked') }] : field.options.map(function (option) { return { value: option, label: option }; });
        control = select('data-hmdia-condition-value', string('conditionValue', 'Value'), choices, rule.value); control.required = true;
        if (field.type === 'country') control.setAttribute('data-sav-country-searchable', '');
        if (!control.value && choices.length) control.value = choices[0].value;
      } else { control = node(field && field.type === 'textarea' ? 'textarea' : 'input'); if (control.tagName === 'INPUT') control.type = 'text'; else control.rows = 2; control.maxLength = 400; control.value = rule.value || ''; control.setAttribute('data-hmdia-condition-value', ''); }
      holder.appendChild(labeled(string('conditionValue', 'Value'), control));
    }
    function renderRule(card, rule, index) {
      var row = node('div', 'hmdia-pro-condition-rule'); row.setAttribute('data-hmdia-condition-rule', String(index));
      var key = card.getAttribute('data-hmdia-condition-group'), controllerChoices = controllers(key).map(function (field) { return { value: field.key, label: field.label }; });
      var field = select('data-hmdia-condition-field', string('conditionField', 'Field'), controllerChoices, rule.field);
      var labels = { equals: string('conditionEquals', 'Is'), not_equals: string('conditionNotEquals', 'Is not'), contains: string('conditionContains', 'Contains'), not_contains: string('conditionNotContains', 'Does not contain'), is_empty: string('conditionIsEmpty', 'Is empty'), not_empty: string('conditionNotEmpty', 'Is not empty') };
      var operator = select('data-hmdia-condition-operator', string('conditionOperator', 'Condition'), operatorsFor(fieldsMap()[rule.field]).map(function (key) { return { value: key, label: labels[key] }; }), rule.operator);
      row.appendChild(labeled(string('conditionField', 'Field'), field)); row.appendChild(labeled(string('conditionOperator', 'Condition'), operator));
      var value = node('div', 'hmdia-pro-condition-value'); value.setAttribute('data-hmdia-condition-value-wrap', ''); row.appendChild(value);
      row.appendChild(button('data-hmdia-condition-remove-rule', string('conditionRemoveRule', 'Remove rule'), true));
      valueControl(row, rule); return row;
    }
    function refreshTargets() {
      if (!conditionSupported) return;
      all(form, '[data-hmdia-condition-surface="' + surface + '"] [data-hmdia-condition-toggle]').forEach(function (toggle) {
        var key = toggle.getAttribute('data-hmdia-condition-toggle'), field = fieldsMap()[key];
        toggle.disabled = !field || !field.conditional || !own(flow.conditions, key) && (!controllers(key).length || Object.keys(flow.conditions).length >= 30 || totalRules() >= 100);
      });
    }
    function refreshControllerChoices() {
      if (!conditionSupported) return;
      var fields = fieldsMap();
      cards().forEach(function (card) {
        var key = card.getAttribute('data-hmdia-condition-group'), choices = controllers(key);
        all(card, '[data-hmdia-condition-field]').forEach(function (control) {
          var current = control.value, available = choices.some(function (field) { return field.key === current; }), values = choices.map(function (field) { return { value: field.key, label: field.label }; });
          if (!available && fields[current]) values.unshift({ value: current, label: fields[current].label });
          if (control.options.length !== values.length || Array.prototype.some.call(control.options, function (option, index) { return option.value !== values[index].value || option.textContent !== values[index].label; })) {
            control.textContent = ''; values.forEach(function (choice) { var option = node('option', '', choice.label); option.value = choice.value; control.appendChild(option); }); control.value = current;
            control.dispatchEvent(new Event('change', { bubbles: false }));
          }
          control.setCustomValidity(available ? '' : string('conditionInvalid', 'Check the conditional field rules.'));
        });
      });
      refreshTargets();
    }
    function updateConditionLimits() {
      if (!conditionSupported) return;
      var total = totalRules();
      cards().forEach(function (card) { var key = card.getAttribute('data-hmdia-condition-group'), add = card.querySelector('[data-hmdia-condition-add-rule]'); add.disabled = !own(flow.conditions, key) || flow.conditions[key].rules.length >= 5 || total >= 100 || !controllers(key).length; });
      refreshTargets();
    }
    function renderConditions(focusKey) {
      if (!conditionSupported) return;
      var fields = fieldsMap();
      all(form, '[data-hmdia-condition-surface="' + surface + '"]').forEach(function (slot) { slot.textContent = ''; });
      schema.forEach(function (field) {
        var key = field.key, slot = mountFor(key); if (!slot) return;
        slot.textContent = '';
        var heading = field.type === 'group' ? string('conditionalGroupHeading', 'Conditional group') : string('conditionalHeading', 'Conditional fields');
        var toggleRow = node('label', 'sav-toggle-row hmdia-pro-condition-toggle'), title = node('span', '', heading);
        toggleRow.appendChild(title); var toggleWrap = node('span', 'sav-switch'), toggle = node('input'); toggle.type = 'checkbox'; toggle.checked = own(flow.conditions, key); toggle.setAttribute('data-hmdia-condition-toggle', key); toggle.setAttribute('aria-label', heading); toggle.disabled = !field.conditional;
        toggleWrap.appendChild(toggle); toggleWrap.appendChild(node('i')); toggleRow.appendChild(toggleWrap); slot.appendChild(toggleRow);
        if (!field.conditional) { slot.appendChild(node('p', 'hmdia-pro-flow-help', string('conditionProtected', 'This field is required for authentication and cannot be conditional.'))); return; }
        if (!own(flow.conditions, key)) { if (!controllers(key).length) slot.appendChild(node('p', 'hmdia-pro-flow-help', string('conditionNoFields', 'Add another text or choice field to create conditions.'))); return; }
        var group = flow.conditions[key], card = node('fieldset', 'hmdia-pro-condition-card'); card.setAttribute('data-hmdia-condition-group', key);
        card.appendChild(node('legend', '', field.type === 'group' ? string('conditionShowGroup', 'Show this group when…') : string('conditionShowField', 'Show this field when…')));
        var header = node('div', 'hmdia-pro-condition-header'), match = select('data-hmdia-condition-match', string('conditionMatch', 'Show when'), [{ value: 'all', label: string('conditionAll', 'All rules match') }, { value: 'any', label: string('conditionAny', 'Any rule matches') }], group.match);
        header.appendChild(labeled(string('conditionMatch', 'Show when'), match)); card.appendChild(header);
        var rules = node('div', 'hmdia-pro-condition-rules'); group.rules.forEach(function (rule, index) { rules.appendChild(renderRule(card, rule, index)); }); card.appendChild(rules);
        card.appendChild(button('data-hmdia-condition-add-rule', string('conditionAddRule', 'Add rule'))); slot.appendChild(card);
      });
      refreshTargets(); updateConditionLimits();
      if (focusKey !== undefined) window.setTimeout(function () { var slot = mountFor(focusKey), target = slot && slot.querySelector('[data-hmdia-condition-toggle]'); if (target) target.focus(); }, 0);
    }
    function pruneConditions() {
      if (!conditionSupported) return;
      var fields = fieldsMap(), next = Object.create(null);
      Object.keys(flow.conditions).forEach(function (key) {
        var group = flow.conditions[key], target = fields[key];
        if (!target || !target.conditional || group.type !== target.type || !Array.isArray(group.rules) || !group.rules.length) return;
        var valid = group.rules.every(function (rule) {
          var controller = fields[rule.field];
          if (!controller || !controller.controller || rule.type !== controller.type || rule.field === key || controller.type === 'password' && (!unary(rule.operator) || rule.value !== '')) return false;
          if (!unary(rule.operator) && choiceComparison(controller, rule.operator)) return controller.type === 'checkbox' && !controller.multiple ? rule.value === '1' : controller.options.indexOf(rule.value) !== -1;
          return true;
        });
        if (valid) next[key] = group;
      });
      flow.conditions = next;
    }
    function initializeConditions() {
      if (!conditionSupported) return;
      conditionRoot.hidden = true;
      form.addEventListener('click', function (event) {
        var slot = event.target.closest('[data-hmdia-condition-surface="' + surface + '"]'); if (!slot) return;
        var card = event.target.closest('[data-hmdia-condition-group]'), key = card ? card.getAttribute('data-hmdia-condition-group') : '';
        if (!card || !own(flow.conditions, key)) return;
        if (event.target.closest('[data-hmdia-condition-add-rule]')) { event.preventDefault(); collectConditions(); var choices = controllers(key); if (!choices.length || flow.conditions[key].rules.length >= 5 || totalRules() >= 100) return; var selected = choices[0]; flow.conditions[key].rules.push({ field: selected.key, operator: defaultOperator(selected), value: defaultValue(selected, defaultOperator(selected)), type: selected.type }); renderConditions(key); serialize(); }
        else if (event.target.closest('[data-hmdia-condition-remove-rule]')) { event.preventDefault(); collectConditions(); var row = event.target.closest('[data-hmdia-condition-rule]'); flow.conditions[key].rules.splice(Number(row.getAttribute('data-hmdia-condition-rule')), 1); if (!flow.conditions[key].rules.length) delete flow.conditions[key]; renderConditions(key); serialize(); }
      });
      form.addEventListener('change', function (event) {
        var slot = event.target.closest('[data-hmdia-condition-surface="' + surface + '"]'); if (!slot) return;
        var toggle = event.target.closest('[data-hmdia-condition-toggle]');
        if (toggle) { collectConditions(); var key = toggle.getAttribute('data-hmdia-condition-toggle'), target = fieldsMap()[key], choices = controllers(key); if (toggle.checked && target && target.conditional && choices.length && Object.keys(flow.conditions).length < 30 && totalRules() < 100) { var controller = choices[0]; flow.conditions[key] = { match: 'all', rules: [{ field: controller.key, operator: defaultOperator(controller), value: defaultValue(controller, defaultOperator(controller)), type: controller.type }], type: target.type }; } else delete flow.conditions[key]; renderConditions(key); serialize(); return; }
        var row = event.target.closest('[data-hmdia-condition-rule]');
        if (row && event.target.matches('[data-hmdia-condition-field],[data-hmdia-condition-operator]')) {
          var fields = fieldsMap(), field = fields[row.querySelector('[data-hmdia-condition-field]').value], operator = row.querySelector('[data-hmdia-condition-operator]').value, value = row.querySelector('[data-hmdia-condition-value]');
          if (!field) return;
          var operatorControl = row.querySelector('[data-hmdia-condition-operator]'), allowedOperators = operatorsFor(field);
          if (event.target.hasAttribute('data-hmdia-condition-field')) {
            operator = allowedOperators.indexOf(operator) !== -1 ? operator : defaultOperator(field);
            var labels = { equals: string('conditionEquals', 'Is'), not_equals: string('conditionNotEquals', 'Is not'), contains: string('conditionContains', 'Contains'), not_contains: string('conditionNotContains', 'Does not contain'), is_empty: string('conditionIsEmpty', 'Is empty'), not_empty: string('conditionNotEmpty', 'Is not empty') };
            operatorControl.textContent = ''; allowedOperators.forEach(function (key) { var option = node('option', '', labels[key]); option.value = key; operatorControl.appendChild(option); }); operatorControl.value = operator; operatorControl.dispatchEvent(new Event('change', { bubbles: false }));
          }
          var previous = value ? value.value : '', next = event.target.hasAttribute('data-hmdia-condition-field') || unary(operator) ? defaultValue(field, operator) : previous;
          if (choiceComparison(field, operator) && (field.type === 'checkbox' && !field.multiple ? next !== '1' : field.options.indexOf(next) === -1)) next = defaultValue(field, operator);
          valueControl(row, { field: field.key, operator: operator, value: next, type: field.type });
        }
        serialize();
      });
      form.addEventListener('input', function (event) { if (event.target.closest('[data-hmdia-condition-surface="' + surface + '"]')) serialize(); });
      pruneConditions(); renderConditions();
    }
    function optionsFor(row, type, registration) {
      if (type === 'country') {
        var country = row.querySelector(registration ? '[data-ui-cf-default-country]' : '[data-sav-contact-field-country]');
        return country ? Array.prototype.map.call(country.options, function (option) { return option.value; }).filter(Boolean) : [];
      }
      var input = row.querySelector(registration ? '[data-ui-cf-options]' : '[data-sav-contact-options] textarea');
      if (['select', 'multiselect', 'checkbox', 'radio'].indexOf(type) === -1 || !input) return [];
      return input.value.split(/\r?\n/).map(trim).filter(function (value, index, values) { return value && values.indexOf(value) === index; }).slice(0, 40);
    }
    function refreshFields() {
      if (!list || stepEditor.isDragging()) return;
      var found = [];
      if (surface === 'registration') {
        all(list, rowSelector).forEach(function (row) {
          if (row.hasAttribute('data-ui-visual-row')) {
            var visualKey = row.dataset.uiVisualKey;
            found.push({ key: visualKey, name: visualKey, label: row.querySelector('[data-ui-cf-summary]').textContent, type: row.dataset.uiVisualRow, conditional: false, controller: false, options: [], multiple: false });
            return;
          }
          var token = row.querySelector('[data-ui-field-order]'), keyInput = row.querySelector('[data-ui-cf-key]'), labelInput = row.querySelector('[data-ui-cf-label]'), typeInput = row.querySelector('[data-ui-cf-type]');
          if (!token || token.value.indexOf('layout2:') === 0) return;
          var key = keyInput ? 'custom:' + keyInput.value : token.value, original = schema.filter(function (field) { return field.key === key; })[0], labelNode = row.querySelector('.ui-registration-core-label'), label = labelInput ? labelInput.value.trim() : labelNode ? labelNode.textContent.trim() : original ? original.label : key, type = typeInput ? typeInput.value : ({ username: 'text', first_name: 'text', last_name: 'text', email: 'email', phone: 'phone', password: 'password', password_confirm: 'password' }[key] || (original ? original.type : 'text'));
          var toggle = row.querySelector('.ui-registration-core-control input[type="checkbox"]'), methodControl = form.querySelector('[name="sav[registration_method]"]'), method = methodControl ? methodControl.value : 'password';
          if ((!keyInput && ['password', 'password_confirm'].indexOf(key) !== -1 && method !== 'password') || (!keyInput && toggle && !toggle.checked && (key !== 'email' || method === 'sms_code'))) return;
          var options = keyInput ? optionsFor(row, type, true) : [];
          found.push({ key: key, name: keyInput ? 'sav_cf_' + keyInput.value : key, label: label || key, type: type, conditional: !!keyInput && (allTargets || ['hidden', 'divider', 'space'].indexOf(type) === -1) || allTargets && (['username', 'first_name', 'last_name'].indexOf(key) !== -1 || key === 'phone' && method !== 'sms_code' && (!form.querySelector('[name="sav[registration_verification_method]"]') || form.querySelector('[name="sav[registration_verification_method]"]').value !== 'sms_otp')), controller: controllerTypes.indexOf(type) !== -1, options: options, multiple: type === 'multiselect' || type === 'checkbox' && options.length > 0 });
        });
      } else {
        all(list, rowSelector).forEach(function (row) {
          var keyInput = row.querySelector('[data-sav-contact-field-key]'), labelInput = row.querySelector('[data-sav-contact-field-label]'), typeInput = row.querySelector('[data-sav-contact-field-type]'), parentInput = row.querySelector('[data-sav-contact-parent-group]');
          if (!keyInput || !typeInput) return;
          var type = typeInput.value, options = optionsFor(row, type, false);
          found.push({ key: keyInput.value, name: 'contact_fields[' + keyInput.value + ']', label: labelInput && (labelInput.value.trim() || labelInput.dataset.defaultLabel) || keyInput.value, type: type, conditional: ['separator', 'spacer'].indexOf(type) === -1 && (allTargets || ['email', 'message'].indexOf(keyInput.value) === -1 && ['hidden', 'divider', 'space'].indexOf(type) === -1), controller: controllerTypes.indexOf(type) !== -1, options: options, multiple: type === 'multiselect' || type === 'checkbox' && options.length > 0, parent_group: parentInput && parentInput.value });
        });
      }
      found = schemaFields(found);
      if (JSON.stringify(found) === JSON.stringify(schema)) {
        stepEditor.sync(schema);
        if (conditionSupported && schema.some(function (field) { var slot = mountFor(field.key); return slot && !slot.children.length; })) renderConditions();
        return;
      }
      schema = found; editor.setAttribute('data-hmdia-pro-flow-schema', JSON.stringify(schema));
      var old = flow.assignments, next = Object.create(null);
      if (flow.steps.length) {
        var stepFields = schema.filter(function (field) { return field.type !== 'group'; });
        stepFields.forEach(function (field, index) {
          next[field.key] = own(old, field.key) ? Math.min(flow.steps.length, Math.max(1, Number(old[field.key]) || 1)) : Math.min(flow.steps.length, 1 + Math.floor(index * flow.steps.length / Math.max(1, stepFields.length)));
        });
      }
      flow.assignments = next;
      pruneConditions();
      if (conditionSupported) renderConditions();
      stepEditor.sync(schema);
      serialize();
    }
    function scheduleFields(event) {
      if (event && event.target.closest && event.target.closest('[data-hmdia-pro-flow-break]')) return;
      if (event && event.target !== document && !list.contains(event.target) &&
          !event.target.matches('[name="sav[registration_method]"],[name="sav[registration_verification_method]"]')) return;
      window.clearTimeout(timer);
      timer = window.setTimeout(function () { timer = 0; refreshFields(); }, 60);
    }

    var stepEditor = window.HMDIA_Pro_StepEditor(list, flow, {
      maxSteps: Number(editor.getAttribute('data-hmdia-pro-flow-max-steps')) || 8,
      strings: strings,
      styleInput: styleInput,
      onStyleChange: schedulePreview,
      id: editor.id || (enabled && enabled.id),
      toggle: enabled,
      guidance: guidance,
      canAdd: editor.getAttribute('data-hmdia-pro-flow-can-add') !== '0',
      dragHandleSelector: registration ? '[data-ui-field-drag-handle],[data-ui-layout-drag-handle]' : '[data-sav-contact-field-drag-handle],[data-sav-contact-layout-drag-handle]',
      containers: registration ? null : contactLists,
      allowsMove: registration ? null : allowsMove,
      rowFor: rowFor,
      rowSelector: rowSelector,
      keyFor: keyFor,
      refresh: refreshFields,
      change: serialize,
      preview: schedulePreview
    });
    editor.hmdiaProFlowEditor = { updatePreview: updatePreview, refreshFields: refreshFields, allowsMove: allowsMove };
    initializeConditions();
    stepEditor.sync(schema);
    if (list && list.hmdiaBuilderInserter) list.hmdiaBuilderInserter.setSteps(stepEditor);
    if (enabled) enabled.addEventListener('change', function () {
      flow.enabled = enabled.checked ? 1 : 0;
      serialize(1);
      stepEditor.updateView();
    });
    if (list) {
      form.addEventListener('input', scheduleFields);
      form.addEventListener('change', scheduleFields);
      if (registration) document.addEventListener('sav:registration-fields-updated', function () { scheduleFields(); });
      new MutationObserver(function (records) {
        if (records.some(function (record) {
          if (record.target.closest('[data-hmdia-field-condition-slot],.sav-admin-select,[data-hmdia-pro-flow-break]')) return false;
          return Array.from(record.addedNodes).concat(Array.from(record.removedNodes)).some(function (node) {
            return node.nodeType !== 1 || (!node.hasAttribute('data-hmdia-pro-flow-break') && !node.classList.contains('hmdia-builder-insert-gap'));
          });
        })) scheduleFields();
      }).observe(list, { childList: true, subtree: true });
    }
    form.addEventListener('submit', function () {
      if (timer) {
        window.clearTimeout(timer);
        timer = 0;
        refreshFields();
      }
    }, true);
    previewFrames().forEach(function (frame) { frame.addEventListener('load', updatePreview); });
    if (surface === 'contact') all(document, '[data-contact-preview-fields]').forEach(function (fields) {
      new MutationObserver(function () { window.clearTimeout(previewTimer); previewTimer = window.setTimeout(updatePreview, 0); }).observe(fields, { childList: true });
    });
  }
  function ready() {
    all(document, '[data-hmdia-pro-flow-editor]').forEach(initialize);
    new MutationObserver(function (records) { records.forEach(function (change) { Array.prototype.forEach.call(change.addedNodes, function (node) { if (node.nodeType !== 1) return; if (node.matches('[data-hmdia-pro-flow-editor]')) initialize(node); all(node, '[data-hmdia-pro-flow-editor]').forEach(initialize); }); }); }).observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();
