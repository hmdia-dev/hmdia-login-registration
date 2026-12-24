(function (window, document) {
  'use strict';

  var marker = '[data-hmdia-rules]';
  var resetters = new WeakMap();
  var messages = new WeakMap();
  var serial = 0;
  var strings = window.HMDIA_Field_Rules_Text || {};

  function text(key, value) {
    return String(strings[key] || '').replace(/%(?:1\$)?[sd]/g, function () { return String(value); });
  }

  function element(tag, className, content) {
    var node = document.createElement(tag);
    node.className = className;
    if (content) node.textContent = content;
    return node;
  }

  function changed(control) {
    control.dispatchEvent(new Event('input', { bubbles: true }));
    control.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function watch(control, sync) {
    control.addEventListener('input', sync);
    control.addEventListener('change', sync);
    var list = resetters.get(control) || [];
    list.push(sync);
    resetters.set(control, list);
    control.setAttribute('data-hmdia-refresh', '');
    sync();
  }

  function message(control, error) {
    if (control.validity.customError && window.HMDIA_Registration_Field_Validation) window.HMDIA_Registration_Field_Validation.prepare(control);
    if (control.validity.customError && control.validationMessage !== messages.get(control)) return;
    if (error || messages.has(control)) {
      control.setCustomValidity(error || '');
      if (error) messages.set(control, error);
      else messages.delete(control);
    }
  }

  function maskValue(raw, mask) {
    var tokens = { '#': /[0-9]/, A: /[a-zA-Z]/, '*': /[a-zA-Z0-9]/ };
    var output = '', literal = '', pos = 0;
    for (var i = 0; i < mask.length; i++) {
      var token = tokens[mask[i]];
      if (!token) {
        literal += mask[i];
        if (raw[pos] === mask[i]) pos++;
        continue;
      }
      while (pos < raw.length && !token.test(raw[pos])) pos++;
      if (pos === raw.length) return output;
      output += literal + raw[pos++];
      literal = '';
    }
    return output ? output + literal : '';
  }

  function formatMask(control, mask) {
    var before = control.value, next = maskValue(before, mask);
    if (before === next) return;
    var position = maskValue(before.slice(0, control.selectionStart), mask).length;
    control.value = next;
    if (document.activeElement === control) control.setSelectionRange(position, position);
  }

  function textField(control, rules) {
    var mask = rules.mask, max = Number(rules.max_length), min = Number(rules.min_length);
    var counter;
    if (mask) {
      control.placeholder = mask;
      if (!/[A*]/.test(mask)) control.inputMode = 'numeric';
      control.addEventListener('compositionend', function () { changed(control); });
    }
    if (rules.counter) {
      counter = element('small', 'ui-rules-counter');
      counter.id = 'hmdia-count-' + (++serial);
      control.after(counter);
      control.setAttribute('aria-describedby', ((control.getAttribute('aria-describedby') || '') + ' ' + counter.id).trim());
    }
    if (rules.auto_height && control.tagName === 'TEXTAREA') {
      var fit = function () {
        if (!control.clientWidth) return;
        control.style.setProperty('height', 'auto', 'important');
        control.style.setProperty('height', (control.scrollHeight + control.offsetHeight - control.clientHeight) + 'px', 'important');
      };
      control.classList.add('ui-rules-grow');
      if (window.ResizeObserver) {
        var width;
        new window.ResizeObserver(function () {
          if (width !== control.clientWidth) { width = control.clientWidth; fit(); }
        }).observe(control);
      }
      watch(control, fit);
    }
    watch(control, function (event) {
      if (event && event.isComposing) return;
      if (mask) formatMask(control, mask);
      var count = Array.from(control.value).length;
      if (counter) counter.textContent = String(count) + (max ? ' / ' + max : '');
      var error = '';
      if (count && mask && control.value.length !== mask.length) error = text('mask', mask);
      else if (count && count < min) error = text('min', min);
      else if (max && count > max) error = text('max', max);
      message(control, error);
    });
  }

  function domainError(domain, rules) {
    if (!domain) return '';
    domain = domain.toLowerCase().replace(/\.+$/, '');
    var allow = rules.domains_allow || [], block = rules.domains_block || [];
    return (allow.length && allow.indexOf(domain) < 0) || block.indexOf(domain) >= 0 ? text('domain') : '';
  }

  function emailField(control, rules, preview) {
    var confirm;
    if (rules.confirm) {
      confirm = element('input', 'ui-rules-confirm');
      confirm.type = 'email';
      confirm.placeholder = text('confirm', rules.label);
      confirm.setAttribute('aria-label', confirm.placeholder);
      confirm.autocomplete = 'off';
      confirm.required = !!rules.required;
      confirm.disabled = control.disabled || preview;
      if (!preview) confirm.name = 'hmdia_confirm[' + rules.key + ']';
      control.after(confirm);
      watch(confirm, compare);
    }
    function compare() {
      if (!confirm) return;
      var submitted = confirm.value.trim().toLowerCase();
      message(confirm, (submitted || control.value) && submitted !== control.value.trim().toLowerCase() ? text('mismatch') : '');
    }
    watch(control, function () {
      message(control, domainError(control.value.trim().split('@')[1], rules));
      compare();
    });
  }

  function numberField(control, rules) {
    if (rules.prefix || rules.suffix) {
      var wrap = element('div', 'ui-rules-number');
      control.before(wrap);
      if (rules.prefix) wrap.appendChild(element('span', 'ui-rules-unit', rules.prefix));
      wrap.appendChild(control);
      if (rules.suffix) wrap.appendChild(element('span', 'ui-rules-unit', rules.suffix));
    }
  }

  // Native number inputs can accept scientific notation, including on paste.
  var numberSelector = 'input[data-hmdia-number],input[data-ui-cf-min],input[data-ui-cf-max],input[data-sav-contact-number-rule]';
  function restrictNumber(event) {
    var control = event.target;
    if (!control.matches || !control.matches(numberSelector)) return;
    var transfer = event.clipboardData || event.dataTransfer;
    var input = transfer ? transfer.getData('text/plain') : event.data;
    if (event.type === 'keydown') {
      if (event.ctrlKey || event.metaKey || event.altKey || !event.key || event.key.length !== 1) return;
      input = event.key;
    }
    if (input && /[^0-9.,-]/.test(input)) event.preventDefault();
  }
  ['beforeinput', 'keydown', 'paste', 'drop'].forEach(function (name) {
    document.addEventListener(name, restrictNumber, true);
  });
  document.addEventListener('input', function (event) {
    var input = event.target;
    if (input.matches && input.matches(numberSelector) && /[^0-9.,-]/.test(input.value)) input.value = '';
  }, true);

  function urlField(control, rules) {
    var prefix = 'https://';
    var scheme = /^(?:https?:\/\/)+/i;
    if (rules.https) {
      control.dir = 'ltr';
      control.placeholder = prefix + control.placeholder.replace(scheme, '');
      // Keep the scheme out of empty values so optional URLs stay empty.
      function protectPrefix() {
        if (control.value && control.selectionStart < prefix.length) {
          control.setSelectionRange(prefix.length, Math.max(prefix.length, control.selectionEnd));
        }
      }
      control.addEventListener('beforeinput', function (event) {
        if (!control.value) return;
        protectPrefix();
        if (event.inputType === 'deleteContentBackward' && control.selectionEnd === prefix.length) event.preventDefault();
      });
      control.addEventListener('paste', function (event) {
        if (!event.clipboardData) return;
        var pasted = event.clipboardData.getData('text/plain').trim();
        if (!scheme.test(pasted)) return;
        event.preventDefault();
        protectPrefix();
        control.setRangeText(pasted.replace(scheme, ''), control.selectionStart, control.selectionEnd, 'end');
        changed(control);
      });
      function protectCaret() {
        if (control.selectionStart === control.selectionEnd) protectPrefix();
      }
      control.addEventListener('click', protectCaret);
      control.addEventListener('keyup', protectCaret);
    }
    watch(control, function () {
      if (rules.https && control.value) {
        var original = control.value;
        var rest = original.trim().replace(scheme, '');
        var next = rest ? prefix + rest : '';
        if (next !== original) {
          var position = control.selectionStart + next.length - original.length;
          control.value = next;
          control.setSelectionRange(Math.max(prefix.length, position), Math.max(prefix.length, position));
        }
      }
      var host;
      try { host = control.value && new URL(control.value).hostname; }
      catch (error) { host = ''; }
      var invalidScheme = rules.https && /^[a-z][a-z\d+.-]*:\/\//i.test(control.value.slice(prefix.length));
      message(control, invalidScheme ? text('secure') : domainError(host, rules));
    });
  }

  function choiceImage(value) {
    if (typeof value !== 'string' || !/^https?:\/\//i.test(value)) return '';
    try {
      var url = new URL(value);
      return url.hostname && !url.username && !url.password ? url.href : '';
    } catch (error) { return ''; }
  }

  function optionLabel(choice, control) {
    var label = control.tagName === 'OPTION' ? control : control.parentElement.querySelector('span, b');
    if (!label || !choice) return;
    var imageUrl = choiceImage(choice.image);
    if (choice.label && label.textContent !== choice.label) label.textContent = choice.label;
    if (control.tagName === 'OPTION') {
      if (choice.description) label.setAttribute('data-hmdia-choice-caption', choice.description);
      if (imageUrl) label.setAttribute('data-hmdia-choice-image', imageUrl);
      return;
    }
    if (choice.description) label.appendChild(element('small', 'ui-rules-caption', choice.description));
    if (imageUrl) {
      var image = element('img', 'ui-rules-image');
      image.alt = '';
      image.loading = 'lazy';
      image.referrerPolicy = 'no-referrer';
      image.src = imageUrl;
      label.before(image);
    }
  }

  function choiceField(field, rules, preview) {
    var select = field.querySelector('select');
    var options = Array.from(select ? select.options : field.querySelectorAll('input[type="checkbox"],input[type="radio"]'));
    var entries = new Map();
    (rules.choices || []).forEach(function (item) { entries.set(String(item.value), item); });
    var defaults = [].concat(rules.default == null ? [] : rules.default).map(String);
    options.forEach(function (control) {
      optionLabel(entries.get(control.value), control);
      if (!defaults.length || !control.value) return;
      var active = defaults.indexOf(control.value) !== -1;
      if (select) control.defaultSelected = active;
      else control.defaultChecked = active;
    });
    var searchable = select && options.filter(function (option) { return option.value !== ''; }).length >= 10;
    if (select && (rules.search === 'on' || (rules.search !== 'off' && searchable))) select.setAttribute('data-hmdia-search', text('search'));
    if (!options.length || (select ? !select.multiple : options[0].type === 'radio')) return;
    var all, maximum = Number(rules.max_choices), minimum = Number(rules.min_choices);
    var validator = select || options[0];
    var key = select ? 'selected' : 'checked';
    function available() {
      return options.filter(function (option) { return option.value !== '' && !option.matches(':disabled'); });
    }
    if (rules.select_all && (!maximum || maximum >= options.length)) {
      all = element('button', 'ui-rules-all', text('all'));
      all.type = 'button';
      all.disabled = preview || validator.disabled;
      field.appendChild(all);
      all.addEventListener('click', function () {
        var enabled = available();
        var check = !enabled.every(function (option) { return option[key]; });
        enabled.forEach(function (option) { option[key] = check; });
        changed(validator);
      });
    }
    watch(field, function () {
      var enabled = available();
      var count = enabled.filter(function (option) { return option[key]; }).length;
      if (all) {
        var caption = text(count && count === enabled.length ? 'clear' : 'all');
        if (all.textContent !== caption) all.textContent = caption;
      }
      var error = '';
      if ((rules.required || count) && minimum && count < minimum) error = text('minChoices', minimum);
      if (maximum && count > maximum) error = text('maxChoices', maximum);
      message(validator, error);
    });
  }

  function countryField(field, rules) {
    if (rules.hide_flags) field.classList.add('ui-rules-hide-flags');
    var phone = field.querySelector('[data-ui-phone-local]');
    var native = field.querySelector(phone ? '[data-ui-phone-country-value]' : '[data-ui-enhanced-native]');
    if (!native) return;
    var selected = native.value;
    var allowed = rules.countries_allow || [], blocked = rules.countries_block || [];
    var preferred = (rules.preferred || []).slice().reverse();
    var buttons = Array.from(field.querySelectorAll(phone ? '[data-country]' : '[data-ui-enhanced-option]'));
    var byCode = new Map();
    function permitted(code) { return !code || ((!allowed.length || allowed.indexOf(code) >= 0) && blocked.indexOf(code) < 0); }
    buttons.forEach(function (button) {
      var code = button.getAttribute(phone ? 'data-country' : 'data-value');
      if (!permitted(code)) button.remove();
      else byCode.set(code, button);
    });
    preferred.forEach(function (code) {
      var button = byCode.get(code);
      if (button) button.parentNode.prepend(button);
    });
    if (native.options) {
      var options = new Map();
      Array.from(native.options).forEach(function (option) {
        if (!permitted(option.value)) option.remove();
        else options.set(option.value, option);
      });
      preferred.forEach(function (code) {
        var option = options.get(code);
        if (option) native.insertBefore(option, native.options[options.has('') ? 1 : 0] || null);
      });
    }
    if (phone) {
      if (rules.format_phone !== undefined && !Number(rules.format_phone)) phone.setAttribute('data-hmdia-plain-phone', '');
      var active = byCode.get(selected) || field.querySelector('[data-country]');
      if (!active) return;
      var country = active.getAttribute('data-country');
      native.value = country;
      if (native.options && native.selectedIndex >= 0) native.options[native.selectedIndex].defaultSelected = true;
      if (country !== selected) {
        var trigger = field.querySelector('[data-ui-phone-country]');
        var dial = active.getAttribute('data-dial') || '';
        var flag = active.querySelector('.ui-phone-option-flag');
        field.querySelector('[data-ui-phone-dial]').textContent = dial;
        if (flag) field.querySelector('[data-ui-phone-flag]').textContent = active.getAttribute('data-flag') || flag.textContent;
        var label = trigger.getAttribute('data-contact-phone-label') || trigger.getAttribute('data-ui-phone-country-label');
        if (label) trigger.setAttribute('aria-label', label.replace('%1$s', active.getAttribute('data-country-name') || country).replace('%2$s', dial));
        active.classList.add('is-selected');
        active.setAttribute('aria-selected', 'true');
        active.tabIndex = 0;
        var plan = ((window.HMDIA_Login_Frontend || {}).phoneLengthLimits || {})[country];
        if (phone.hasAttribute('data-ui-phone-example')) phone.placeholder = (plan || {}).example || '';
      }
    } else {
      var value = rules.type === 'country' && rules.default ? String(rules.default) : selected;
      native.value = permitted(value) ? value : '';
      if (native.selectedIndex >= 0) native.options[native.selectedIndex].defaultSelected = true;
      if (native.value !== selected) {
        if (!rules.preview) native.dispatchEvent(new Event('change', { bubbles: true }));
        else {
          var display = field.querySelector('[data-ui-enhanced-value]');
          if (display) display.textContent = native.value ? native.options[native.selectedIndex].textContent : native.parentElement.getAttribute('data-placeholder') || '';
        }
      }
    }
  }

  function addressField(field, rules) {
    var keys = { 'address-line1': 'line1', 'address-line2': 'line2', 'address-level2': 'city', 'address-level1': 'state', 'postal-code': 'postal' };
    field.querySelectorAll('input[type="text"], [data-ui-enhanced-native]').forEach(function (input) {
      var key = input.tagName === 'SELECT' ? 'country' : (keys[input.autocomplete] || (input.name.match(/\[([a-z0-9]+)\]$/) || [])[1]);
      var part = (rules.parts || {})[key] || {};
      if (part.required !== undefined) {
        input.required = !!Number(part.required);
        input.setAttribute('aria-required', String(input.required));
      }
      if (part.label) {
        input.setAttribute('aria-label', part.label);
        if (key === 'country') {
          var picker = input.closest('[data-ui-enhanced-select]');
          picker.setAttribute('data-placeholder', part.label);
          picker.querySelector('[data-ui-enhanced-trigger]').setAttribute('aria-label', part.label);
          var value = picker.querySelector('[data-ui-enhanced-value]');
          if (!input.value) value.textContent = part.label;
          if (input.options.length && !input.options[0].value) input.options[0].textContent = part.label;
        } else if (!field.classList.contains('ui-label-hidden') || input.placeholder) input.placeholder = part.label;
      }
      if (key === 'postal' && rules.postal_mask) {
        textField(input, { mask: rules.postal_mask });
        if (part.label) input.placeholder = part.label + ' (' + rules.postal_mask + ')';
      }
    });
    countryField(field, rules);
  }

  function dateField(control, rules) {
    var lower = rules.min_date || control.min || '', upper = rules.max_date || control.max || '';
    if (rules.no_past && lower < rules.today) lower = rules.today;
    if (rules.no_future && (!upper || upper > rules.today)) upper = rules.today;
    if (rules.min_age && rules.today) {
      var parts = rules.today.split('-').map(Number);
      var year = parts[0] - Number(rules.min_age);
      var lastDay = new Date(Date.UTC(year, parts[1], 0)).getUTCDate();
      var cutoff = new Date(Date.UTC(year, parts[1] - 1, Math.min(parts[2], lastDay))).toISOString().slice(0, 10);
      if (!upper || cutoff < upper) upper = cutoff;
    }
    if (lower) control.min = lower;
    if (upper) control.max = upper;
    if (rules.date_format) {
      control.setAttribute('data-hmdia-date-format', rules.date_format);
      if (!control.placeholder) control.placeholder = rules.date_format.replace('d', 'DD').replace('m', 'MM').replace('Y', 'YYYY');
    }
    if (rules.weekdays && rules.weekdays.length) {
      var weekdays = rules.weekdays.map(Number);
      control.setAttribute('data-hmdia-weekdays', weekdays.join(','));
      watch(control, function () {
        var date = control.valueAsDate;
        message(control, date && weekdays.indexOf(date.getUTCDay()) >= 0 ? text('date') : '');
      });
    }
  }

  function minutes(value) {
    var time = value.split(':');
    return Number(time[0]) * 60 + Number(time[1]);
  }

  function dateTimeField(control, rules) {
    var values = control.value.split('T');
    var required = control.required || !!rules.required;
    var date = element('input', 'ui-rules-day');
    var customFormat = ['12', '24'].indexOf(String(rules.time_format)) >= 0;
    var time = element(customFormat ? 'select' : 'input', 'ui-rules-time');
    date.type = 'date';
    date.placeholder = control.placeholder;
    date.setAttribute('aria-label', rules.label);
    time.setAttribute('aria-label', rules.label + ' — ' + text('time'));
    date.defaultValue = values[0];
    date.required = time.required = required;
    date.disabled = time.disabled = control.disabled;
    dateField(date, rules);
    var step = Math.max(1, Math.floor(Number(rules.interval) || 1));
    if (!customFormat) {
      time.type = 'time';
      time.min = rules.start_time || '00:00';
      time.max = rules.end_time || '23:59';
      time.step = String(step * 60);
      time.defaultValue = values[1] || '';
    } else {
      var start = Math.max(0, minutes(rules.start_time || '00:00'));
      var end = Math.min(1439, minutes(rules.end_time || '23:59'));
      var options = document.createDocumentFragment();
      options.appendChild(new Option(text('time'), ''));
      for (var minute = start; minute <= end; minute += step) {
        var hour = Math.floor(minute / 60), remainder = ('0' + (minute % 60)).slice(-2);
        var value = ('0' + hour).slice(-2) + ':' + remainder;
        var label = String(rules.time_format) === '12' ? (hour % 12 || 12) + ':' + remainder + (hour < 12 ? ' AM' : ' PM') : value;
        options.appendChild(new Option(label, value, value === values[1], value === values[1]));
      }
      time.appendChild(options);
    }
    control.type = 'hidden';
    control.required = false;
    control.after(date, time);
    function sync() {
      var value = date.value && time.value ? date.value + 'T' + time.value.slice(0, 5) : '';
      message(time, time.value && !date.value ? text('date') : (date.value && !time.value ? text('time') : ''));
      if (control.value !== value) {
        control.value = value;
        changed(control);
      }
    }
    watch(date, sync);
    watch(time, sync);
  }

  function hiddenField(input, rules, preview) {
    if (preview || !input.name || !input.form || !input.form.matches('[data-ui-form="register"],[data-ui-form="contact"]') || document.body.classList.contains('wp-admin')) return;
    var source = rules.source;
    if (['referrer', 'page_url', 'page_title', 'page_id', 'query', 'utm'].indexOf(source) < 0) return;
    var context = element('input', 'ui-rules-context');
    context.type = 'hidden';
    context.name = 'hmdia_context[' + rules.key + ']';
    var page = source === 'referrer' ? document.referrer : window.location.href;
    if (!page) return;
    try {
      var url = new URL(page);
      if (!/^https?:$/.test(url.protocol)) return;
      var publicUrl = new URL(url.origin + url.pathname);
      var keys = source === 'query' || source === 'utm' ? [rules.parameter] :
        (source === 'page_id' || source === 'page_title' ? ['page_id', 'p'] : []);
      keys.forEach(function (key) {
        if (key && url.searchParams.has(key)) publicUrl.searchParams.set(key, url.searchParams.get(key));
      });
      context.value = publicUrl.href;
      input.after(context);
    } catch (error) {
      return;
    }
  }

  function enhance(node) {
    var field = node.nextElementSibling;
    if (!field || field.matches(marker)) return;
    if (!node.closest('form[data-ui-form="register"],form[data-ui-form="contact"],[data-preview-custom-fields],[data-contact-preview-fields]')) return;
    var rules;
    try { rules = JSON.parse(node.getAttribute('data-hmdia-rules')); }
    catch (error) { return; }
    if (!rules || !rules.type) return;
    node.remove();
    var preview = !!rules.preview || !!document.body.hasAttribute('data-hmdia-preview-prefix');
    if (rules.type === 'hidden') {
      var hidden = field.matches('input[type="hidden"]') ? field : field.querySelector('input[type="hidden"]');
      if (hidden) hiddenField(hidden, rules, preview);
      return;
    }
    if (['select', 'multiselect', 'radio', 'checkbox'].indexOf(rules.type) >= 0) return choiceField(field, rules, preview);
    if (['phone', 'tel', 'country'].indexOf(rules.type) >= 0) return countryField(field, rules);
    if (rules.type === 'address') return addressField(field, rules);
    if (['text', 'textarea', 'email', 'url', 'number', 'date', 'datetime'].indexOf(rules.type) < 0) return;
    var control = field.querySelector('input:not([type="hidden"]), textarea');
    if (!control) return;
    if (rules.default !== undefined && !control.value) control.defaultValue = String(rules.default);
    if (rules.type === 'text' || rules.type === 'textarea') textField(control, rules);
    if (rules.type === 'email') emailField(control, rules, preview);
    if (rules.type === 'number') numberField(control, rules);
    if (rules.type === 'date') dateField(control, rules);
    if (rules.type === 'datetime') dateTimeField(control, rules);
    if (rules.type === 'url') urlField(control, rules);
  }

  function init(root) {
    if (root.matches && root.matches(marker)) enhance(root);
    root.querySelectorAll(marker).forEach(enhance);
  }

  function ready() {
    init(document);
    document.addEventListener('reset', function (event) {
      var form = event.target;
      window.setTimeout(function () {
        form.querySelectorAll('[data-hmdia-refresh]').forEach(function (node) {
          (resetters.get(node) || []).forEach(function (sync) { sync(); });
        });
      }, 0);
    });
    if (window.MutationObserver) {
      new window.MutationObserver(function (records) {
        records.forEach(function (record) {
          record.addedNodes.forEach(function (node) {
            if (node.nodeType !== 1 || !node.isConnected) return;
            if (node.previousElementSibling && node.previousElementSibling.matches(marker)) enhance(node.previousElementSibling);
            init(node);
          });
        });
      }).observe(document.body, { subtree: true, childList: true });
    }
  }
  window.HMDIAFieldRulesInit = init;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
  else ready();
})(window, document);
