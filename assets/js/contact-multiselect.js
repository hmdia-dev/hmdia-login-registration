(function (window, document) {
  'use strict';

  var selector = '.ui-contact [data-ui-contact-multiselect], .ui-choice-scope[data-ui-choice-select]';
  var checkboxSelector = '.ui-contact [data-ui-checkbox-group], .ui-choice-scope[data-ui-checkbox-group]';
  var instances = [];
  var checkboxGroups = [];
  var active = null;
  var serial = 0;

  function nextId() { serial += 1; return 'hmdia-contact-multi-' + serial; }
  function contains(node) { return document.documentElement.contains(node); }
  function make(tag, name) { var node = document.createElement(tag); node.className = name; return node; }
  function textFormat(format, value, type) { return String(format || '').replace(type === 'number' ? /%(?:1\$)?d/g : /%(?:1\$)?s/g, String(value)); }
  function emit(native) {
    ['input', 'change'].forEach(function (name) {
      var event = document.createEvent('Event');
      event.initEvent(name, true, false);
      native.dispatchEvent(event);
    });
  }
  function disabledOption(option) { return option.disabled || (option.parentNode && option.parentNode.tagName === 'OPTGROUP' && option.parentNode.disabled); }
  function wording(native, attribute, key, fallback) {
    var localized = window.HMDIA_Contact_Multiselect_Text || {};
    return native.hasAttribute(attribute) ? native.getAttribute(attribute) : (localized[key] || fallback || '');
  }

  function enhance(root) {
    if (!root || root.getAttribute('data-ui-contact-multi-ready') === '1') return;
    var native = root.querySelector('select[data-ui-contact-multi-native]');
    if (!native) return;
    var multiple = native.multiple;
    var id = nextId();
    var control = make('div', 'ui-contact-multi-control');
    var trigger = make('button', 'ui-contact-multi-trigger');
    var summary = make('span', 'ui-contact-multi-summary');
    var arrow = make('i', 'ui-contact-multi-arrow');
    var menu = make('div', 'ui-contact-multi-menu');
    var chips = make('ul', 'ui-contact-multi-chips');
    var count = make('span', 'ui-contact-multi-count');
    var error = make('div', 'ui-contact-multi-error');
    var oldTabindex = native.getAttribute('tabindex');
    var oldHidden = native.getAttribute('aria-hidden');
    var oldMode = root.getAttribute('data-ui-choice-mode');
    var originalDescribedby = native.getAttribute('aria-describedby') || '';
    var labelIds = native.getAttribute('aria-labelledby') || '';
    var legend = root.querySelector('legend');
    var choices = [];
    var search = null;
    var observer = null;
    var portal = null;
    var portalScale = { x: 1, y: 1, left: 0, top: 0 };
    var listeners = [];

    function listen(target, name, handler) {
      target.addEventListener(name, handler);
      listeners.push([target, name, handler]);
    }

    if (!labelIds && legend) {
      if (!legend.id) legend.id = id + '-label';
      labelIds = legend.id;
    }
    trigger.type = 'button';
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-controls', id + '-menu');
    summary.id = id + '-summary';
    count.id = id + '-count';
    if (multiple) {
      count.setAttribute('role', 'status');
      count.setAttribute('aria-live', 'polite');
    }
    if (labelIds) trigger.setAttribute('aria-labelledby', labelIds + ' ' + summary.id);
    else if (native.getAttribute('aria-label')) trigger.setAttribute('aria-label', native.getAttribute('aria-label'));
    arrow.setAttribute('aria-hidden', 'true');
    menu.id = id + '-menu';
    menu.setAttribute('role', 'listbox');
    menu.setAttribute('aria-multiselectable', multiple ? 'true' : 'false');
    if (labelIds) menu.setAttribute('aria-labelledby', labelIds);
    else if (native.getAttribute('aria-label')) menu.setAttribute('aria-label', native.getAttribute('aria-label'));
    menu.hidden = true;
    chips.hidden = true;
    error.id = id + '-error';
    error.setAttribute('role', 'alert');
    error.hidden = true;
    trigger.appendChild(summary);
    trigger.appendChild(arrow);
    control.appendChild(trigger);
    control.appendChild(menu);
    root.appendChild(control);
    root.appendChild(chips);
    if (multiple) root.appendChild(count);
    root.appendChild(error);
    root.setAttribute('data-ui-choice-mode', multiple ? 'multiple' : 'single');

    function options() { return Array.prototype.slice.call(native.options || []); }
    function isDisabled() { return native.disabled || native.matches(':disabled'); }
    function owns(node) { return !!node && (root.contains(node) || menu.contains(node)); }
    function describe(invalid) {
      var ids = [];
      if (originalDescribedby) ids.push(originalDescribedby);
      if (multiple) ids.push(count.id);
      if (invalid) ids.push(error.id);
      if (ids.length) trigger.setAttribute('aria-describedby', ids.join(' '));
      else trigger.removeAttribute('aria-describedby');
    }
    function portalMenu() {
      if (portal) return;
      var source = root.classList.contains('ui-choice-scope') ? root : root.closest('.ui-contact');
      var computed = window.getComputedStyle(source || root);
      portal = make('div', 'ui-contact ui-choice-scope ui-contact-multi-portal');
      portal.setAttribute('data-hmdia-form-design', '');
      portal.setAttribute('data-ui-choice-mode', multiple ? 'multiple' : 'single');
      portal.dir = computed.direction || 'ltr';
      for (var index = 0; index < computed.length; index += 1) {
        var property = computed[index];
        if (property.indexOf('--ui-') === 0) portal.style.setProperty(property, computed.getPropertyValue(property));
      }
      ['font-family', 'font-size', 'font-weight', 'line-height', 'color'].forEach(function (property) { portal.style.setProperty(property, computed.getPropertyValue(property), 'important'); });
      document.body.appendChild(portal);
      menu.classList.add('is-portaled');
      portal.appendChild(menu);
      var probe = document.createElement('span');
      probe.style.cssText = 'position:fixed!important;left:0!important;top:0!important;right:auto!important;bottom:auto!important;width:100px!important;max-width:none!important;min-width:0!important;height:100px!important;max-height:none!important;min-height:0!important;margin:0!important;padding:0!important;border:0!important;display:block!important;visibility:hidden!important;pointer-events:none!important;transform:none!important;box-sizing:border-box!important;';
      portal.appendChild(probe);
      var rect = probe.getBoundingClientRect();
      portalScale = { x: rect.width / 100 || 1, y: rect.height / 100 || 1, left: rect.left, top: rect.top };
      probe.remove();
    }
    function close(returnFocus) {
      menu.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
      root.classList.remove('is-open');
      if (portal) {
        control.appendChild(menu);
        menu.classList.remove('is-portaled');
        portal.remove();
        portal = null;
      }
      if (active === instance) active = null;
      if (returnFocus && contains(trigger) && !trigger.disabled) trigger.focus();
    }
    function place() {
      if (menu.hidden) return;
      var rect = control.getBoundingClientRect();
      var viewportHeight = window.innerHeight || document.documentElement.clientHeight;
      var viewportWidth = window.innerWidth || document.documentElement.clientWidth;
      var gap = 7;
      var below = Math.max(0, viewportHeight - rect.bottom - gap - 12);
      var above = Math.max(0, rect.top - gap - 12);
      var useAbove = below < 180 && above > below;
      var height = Math.min(300 * portalScale.y, useAbove ? above : below);
      var width = Math.min(rect.width, Math.max(1, viewportWidth - 24));
      var left = Math.min(Math.max(rect.left, 12), Math.max(12, viewportWidth - width - 12));
      menu.style.setProperty('--ui-contact-multi-menu-height', Math.max(1, height / portalScale.y) + 'px');
      menu.style.setProperty('--ui-contact-multi-menu-top', useAbove ? 'auto' : ((rect.bottom + gap - portalScale.top) / portalScale.y) + 'px');
      menu.style.setProperty('--ui-contact-multi-menu-bottom', useAbove ? ((viewportHeight - rect.top + gap + portalScale.top) / portalScale.y) + 'px' : 'auto');
      menu.style.setProperty('--ui-contact-multi-menu-width', (width / portalScale.x) + 'px');
      menu.style.setProperty('--ui-contact-multi-menu-left', ((left - portalScale.left) / portalScale.x) + 'px');
    }
    function enabledChoices() { return choices.filter(function (choice) { return !choice.button.disabled && !choice.button.hidden; }); }
    function filterChoices() {
      var term = search.value.toLocaleLowerCase().trim();
      choices.forEach(function (choice) {
        choice.button.hidden = !!term && choice.button.textContent.toLocaleLowerCase().indexOf(term) < 0;
        if (choice.button.hidden) choice.button.tabIndex = -1;
      });
      menu.scrollTop = 0;
    }
    function focusChoice(choice) {
      if (!choice) return;
      choices.forEach(function (item) { item.button.tabIndex = item === choice ? 0 : -1; });
      choice.button.focus();
      if (choice.button.scrollIntoView) choice.button.scrollIntoView({ block: 'nearest' });
    }
    function open(edge) {
      if (isDisabled()) return;
      if (active && active !== instance) active.close(false);
      active = instance;
      portalMenu();
      menu.hidden = false;
      trigger.setAttribute('aria-expanded', 'true');
      root.classList.add('is-open');
      place();
      if (search) {
        search.value = '';
        filterChoices();
        if (!edge) { search.focus(); return; }
      }
      var enabled = enabledChoices();
      var selected = enabled.filter(function (choice) { return choice.option.selected; })[0];
      focusChoice(edge === 'first' ? enabled[0] : (edge === 'last' ? enabled[enabled.length - 1] : (selected || enabled[0])));
    }
    function showInvalid() {
      if (native.validity.valid) return;
      trigger.setAttribute('aria-invalid', 'true');
      describe(true);
      error.textContent = native.validationMessage;
      error.hidden = false;
      close(false);
      if (contains(trigger) && !trigger.disabled) trigger.focus();
    }
    function update() {
      var selected = options().filter(function (option) { return option.selected && (multiple || option.value !== ''); });
      var disabled = isDisabled();
      trigger.disabled = disabled;
      (search ? menu.lastElementChild : menu).setAttribute('aria-required', native.required ? 'true' : 'false');
      root.classList.toggle('has-value', selected.length > 0);
      summary.textContent = !multiple && selected.length ? (selected[0].textContent || selected[0].value) : wording(native, 'data-placeholder', 'placeholder');
      if (multiple) count.textContent = textFormat(wording(native, 'data-selected-label', 'selectedLabel', '%d'), selected.length, 'number');
      summary.classList.toggle('is-placeholder', selected.length === 0);
      choices.forEach(function (choice) {
        choice.button.disabled = disabled || disabledOption(choice.option);
        choice.button.setAttribute('aria-selected', choice.option.selected ? 'true' : 'false');
        choice.button.classList.toggle('is-selected', choice.option.selected);
      });
      chips.textContent = '';
      (multiple ? selected : []).forEach(function (option) {
        var chip = make('li', 'ui-contact-multi-chip');
        var label = make('span', 'ui-contact-multi-chip-label');
        var remove = make('button', 'ui-contact-multi-remove');
        var mark = document.createElement('span');
        label.textContent = option.textContent || option.value;
        remove.type = 'button';
        remove.disabled = disabled || disabledOption(option);
        remove.setAttribute('aria-label', textFormat(wording(native, 'data-remove-label', 'removeLabel', '%s'), label.textContent, 'string'));
        mark.textContent = '\u00d7';
        mark.setAttribute('aria-hidden', 'true');
        remove.appendChild(mark);
        chip.appendChild(label);
        chip.appendChild(remove);
        chips.appendChild(chip);
        remove.addEventListener('click', function () {
          if (isDisabled() || disabledOption(option)) return;
          option.selected = false;
          emit(native);
          var next = chips.querySelector('button:not(:disabled)');
          (next || trigger).focus();
        });
      });
      chips.hidden = !multiple || selected.length === 0;
      if (native.validity.valid) {
        trigger.removeAttribute('aria-invalid');
        describe(false);
        error.textContent = '';
        error.hidden = true;
      }
      if (disabled) close(false);
      else if (!menu.hidden) place();
    }
    function choose(choice) {
      if (!choice || isDisabled() || disabledOption(choice.option)) return;
      if (multiple) choice.option.selected = !choice.option.selected;
      else choice.option.selected = true;
      emit(native);
      if (!multiple) close(true);
    }
    function build() {
      var focused = document.activeElement;
      var focusedIndex = choices.map(function (choice) { return choice.button; }).indexOf(focused);
      choices = [];
      menu.textContent = '';
      var listbox = menu;
      if (native.hasAttribute('data-hmdia-search')) {
        if (!search) {
          search = make('input', 'ui-rules-search');
          search.type = 'search';
          search.autocomplete = 'off';
          search.placeholder = native.getAttribute('data-hmdia-search');
          search.setAttribute('aria-label', search.placeholder);
          search.setAttribute('aria-controls', id + '-listbox');
          search.addEventListener('input', filterChoices);
          menu.removeAttribute('role');
          menu.removeAttribute('aria-required');
          menu.removeAttribute('aria-multiselectable');
          trigger.setAttribute('aria-controls', id + '-listbox');
        }
        listbox = make('div', 'ui-rules-listbox');
        listbox.id = id + '-listbox';
        listbox.setAttribute('role', 'listbox');
        listbox.setAttribute('aria-multiselectable', multiple ? 'true' : 'false');
        if (labelIds) listbox.setAttribute('aria-labelledby', labelIds);
        else if (native.hasAttribute('aria-label')) listbox.setAttribute('aria-label', native.getAttribute('aria-label'));
        menu.appendChild(search);
        menu.appendChild(listbox);
      }
      options().forEach(function (option, index) {
        if (!multiple && option.value === '') return;
        var button = make('button', 'ui-contact-multi-option');
        var check = make('span', 'ui-contact-multi-check');
        var label = make('span', 'ui-contact-multi-label');
        var choice = { option: option, button: button };
        button.type = 'button';
        button.tabIndex = -1;
        button.id = id + '-option-' + index;
        button.setAttribute('role', 'option');
        check.setAttribute('aria-hidden', 'true');
        label.textContent = option.textContent || option.value;
        if (multiple) button.appendChild(check);
        var imageUrl = option.getAttribute('data-hmdia-choice-image');
        if (imageUrl && /^https?:\/\//i.test(imageUrl)) {
          var image = make('img', 'ui-rules-image');
          image.alt = '';
          image.loading = 'lazy';
          image.referrerPolicy = 'no-referrer';
          image.src = imageUrl;
          button.appendChild(image);
        }
        var caption = option.getAttribute('data-hmdia-choice-caption');
        if (caption) {
          var details = make('small', 'ui-rules-caption');
          details.textContent = caption;
          label.appendChild(details);
        }
        button.appendChild(label);
        listbox.appendChild(button);
        choices.push(choice);
        button.addEventListener('click', function () { choose(choice); });
        button.addEventListener('focus', function () { choices.forEach(function (item) { item.button.tabIndex = item === choice ? 0 : -1; }); });
      });
      if (!choices.length) {
        var empty = make('div', 'ui-contact-multi-empty');
        empty.textContent = wording(native, 'data-empty-label', 'emptyLabel');
        listbox.appendChild(empty);
      }
      update();
      if (!menu.hidden && focusedIndex >= 0) {
        if (choices.length) focusChoice(choices[Math.min(focusedIndex, choices.length - 1)]);
        else trigger.focus();
      }
    }
    var instance = {
      root: root,
      native: native,
      owns: owns,
      close: close,
      place: place,
      update: update,
      destroy: function () {
        close(false);
        if (observer) observer.disconnect();
        listeners.forEach(function (listener) { listener[0].removeEventListener(listener[1], listener[2]); });
        root.removeAttribute('data-ui-contact-multi-ready');
        if (oldMode === null) root.removeAttribute('data-ui-choice-mode'); else root.setAttribute('data-ui-choice-mode', oldMode);
        root.classList.remove('ui-contact-multi-enhanced', 'has-value');
        native.classList.remove('ui-contact-multi-native');
        if (oldTabindex === null) native.removeAttribute('tabindex'); else native.setAttribute('tabindex', oldTabindex);
        if (oldHidden === null) native.removeAttribute('aria-hidden'); else native.setAttribute('aria-hidden', oldHidden);
        control.remove(); chips.remove(); count.remove(); error.remove();
      }
    };
    listen(trigger, 'click', function () { menu.hidden ? open() : close(false); });
    function keydown(event) {
      if (event.target === trigger && ['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(event.key) !== -1) {
        event.preventDefault(); open(event.key === 'Home' ? 'first' : (event.key === 'ArrowUp' || event.key === 'End' ? 'last' : null)); return;
      }
      if (menu.hidden) return;
      if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); close(true); return; }
      if (search && event.target === search) {
        if (event.isComposing || ['Enter', 'ArrowDown', 'ArrowUp'].indexOf(event.key) === -1) return;
        event.preventDefault();
        var matches = enabledChoices();
        if (event.key === 'Enter') choose(matches[0]);
        else focusChoice(event.key === 'ArrowUp' ? matches[matches.length - 1] : matches[0]);
        return;
      }
      var choice = choices.filter(function (item) { return item.button === event.target; })[0];
      if (!choice) return;
      if (event.key === ' ' || event.key === 'Enter') { event.preventDefault(); choose(choice); return; }
      if (['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(event.key) === -1) return;
      event.preventDefault();
      var enabled = enabledChoices();
      var index = enabled.indexOf(choice);
      var next = event.key === 'Home' ? 0 : (event.key === 'End' ? enabled.length - 1 : (index + (event.key === 'ArrowDown' ? 1 : -1) + enabled.length) % enabled.length);
      focusChoice(enabled[next]);
    }
    function focusout(event) { if (!menu.hidden && !owns(event.relatedTarget)) close(false); }
    listen(root, 'keydown', keydown);
    listen(menu, 'keydown', keydown);
    listen(root, 'focusout', focusout);
    listen(menu, 'focusout', focusout);
    listen(native, 'input', update);
    listen(native, 'change', update);
    listen(native, 'invalid', function (event) { event.preventDefault(); showInvalid(); });
    describe(false);
    build();
    native.classList.add('ui-contact-multi-native');
    native.setAttribute('tabindex', '-1');
    native.setAttribute('aria-hidden', 'true');
    root.classList.add('ui-contact-multi-enhanced');
    root.setAttribute('data-ui-contact-multi-ready', '1');
    instances.push(instance);
    if (window.MutationObserver) {
      observer = new window.MutationObserver(build);
      observer.observe(native, { attributes: true, childList: true, characterData: true, subtree: true, attributeFilter: ['disabled', 'required', 'selected', 'value', 'label', 'data-placeholder', 'data-selected-label', 'data-remove-label', 'data-empty-label', 'data-hmdia-search', 'data-hmdia-choice-image', 'data-hmdia-choice-caption'] });
    }
  }
  function enhanceCheckboxGroup(root) {
    if (!root || root.getAttribute('data-ui-checkbox-group-ready') === '1') return;
    var observer = null;
    function controls() { return Array.prototype.slice.call(root.querySelectorAll('input[type="checkbox"]')); }
    function update() {
      var checks = controls();
      var enabled = checks.filter(function (input) { return !input.matches(':disabled'); });
      var validator = enabled[0] || root.querySelector('[data-ui-checkbox-group-validator]') || checks[0];
      var selected = enabled.some(function (input) { return input.checked; });
      var required = root.hasAttribute('data-ui-checkbox-group-required') && !selected;
      checks.forEach(function (input) {
        var mustCheck = input === validator && required;
        if (input.required !== mustCheck) input.required = mustCheck;
        if (mustCheck) input.setAttribute('aria-required', 'true');
        else input.removeAttribute('aria-required');
      });
      if (!required || !enabled.length) root.removeAttribute('aria-invalid');
    }
    function invalid() { root.setAttribute('aria-invalid', 'true'); }
    root.addEventListener('input', update);
    root.addEventListener('change', update);
    root.addEventListener('invalid', invalid, true);
    root.setAttribute('data-ui-checkbox-group-ready', '1');
    update();
    if (window.MutationObserver) {
      observer = new window.MutationObserver(update);
      observer.observe(root, { childList: true, subtree: true, attributes: true, attributeFilter: ['checked', 'disabled', 'data-ui-checkbox-group-required'] });
    }
    checkboxGroups.push({
      root: root,
      update: update,
      form: function () { var input = controls()[0]; return input ? input.form : null; },
      destroy: function () {
        if (observer) observer.disconnect();
        root.removeEventListener('input', update);
        root.removeEventListener('change', update);
        root.removeEventListener('invalid', invalid, true);
        root.removeAttribute('data-ui-checkbox-group-ready');
      }
    });
  }
  function init(scope) {
    scope = scope || document;
    if (scope.matches && scope.matches(selector)) enhance(scope);
    if (scope.querySelectorAll) scope.querySelectorAll(selector).forEach(enhance);
    if (scope.matches && scope.matches(checkboxSelector)) enhanceCheckboxGroup(scope);
    if (scope.querySelectorAll) scope.querySelectorAll(checkboxSelector).forEach(enhanceCheckboxGroup);
  }
  function ready() {
    init(document);
    document.addEventListener('pointerdown', function (event) { if (active && !active.owns(event.target)) active.close(false); });
    document.addEventListener('reset', function (event) {
      var form = event.target;
      window.setTimeout(function () {
        instances.forEach(function (instance) { if (instance.native.form === form) { instance.close(false); instance.update(); } });
        checkboxGroups.forEach(function (group) { if (group.form() === form) group.update(); });
        // Native reset does not emit change; refresh Contact country/file proxies.
        if (form.closest && form.closest('.ui-contact')) {
          form.querySelectorAll('[data-ui-enhanced-native], [data-ui-file-input]').forEach(function (control) {
            control.dispatchEvent(new window.Event('change', { bubbles: true }));
          });
        }
      }, 0);
    }, true);
    window.addEventListener('resize', function () { if (active) active.place(); });
    window.addEventListener('scroll', function () { if (active) active.place(); }, true);
    window.addEventListener('pageshow', function () {
      instances.forEach(function (instance) { instance.update(); });
      checkboxGroups.forEach(function (group) { group.update(); });
    });
    if (window.MutationObserver && document.body) new window.MutationObserver(function (records) {
      instances = instances.filter(function (instance) { if (contains(instance.root)) return true; instance.destroy(); return false; });
      checkboxGroups = checkboxGroups.filter(function (group) { if (contains(group.root)) return true; group.destroy(); return false; });
      records.forEach(function (record) { Array.prototype.forEach.call(record.addedNodes, function (node) { if (node.nodeType === 1) init(node); }); });
    }).observe(document.body, { childList: true, subtree: true });
  }
  window.HMDIA_Contact_Multiselect = { init: init };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
  else ready();
})(window, document);
