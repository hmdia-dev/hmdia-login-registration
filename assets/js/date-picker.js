(function (window, document) {
  'use strict';

  var selector = '.ui-wrap[data-ui-root] input[type="date"], .ui-contact input[type="date"]';
  var instances = [];
  var active = null;
  var serial = 0;
  var dayLength = 86400000;

  function make(tag, name) { var node = document.createElement(tag); node.className = name; return node; }
  function wording(key, fallback) { var text = window.HMDIA_Date_Picker_Text || {}; return typeof text[key] === 'string' ? text[key] : fallback; }
  function locale() { return wording('locale', '').replace(/_/g, '-') || undefined; }
  function format(date, options) {
    options.timeZone = 'UTC';
    try { return new Intl.DateTimeFormat(locale(), options).format(date); }
    catch (error) { return new Intl.DateTimeFormat(undefined, options).format(date); }
  }
  function utcDate(year, month, day) {
    var date = new Date(0);
    date.setUTCFullYear(year, month, day);
    date.setUTCHours(0, 0, 0, 0);
    return date;
  }
  function parse(value) {
    var match = /^(\d{4,})-(\d{2})-(\d{2})$/.exec(String(value || ''));
    if (!match) return null;
    var date = utcDate(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
    return date.getUTCFullYear() === Number(match[1]) && date.getUTCMonth() === Number(match[2]) - 1 && date.getUTCDate() === Number(match[3]) ? date : null;
  }
  function iso(date) {
    var year = String(date.getUTCFullYear());
    while (year.length < 4) year = '0' + year;
    return year + '-' + ('0' + (date.getUTCMonth() + 1)).slice(-2) + '-' + ('0' + date.getUTCDate()).slice(-2);
  }
  function today() { var date = new Date(); return utcDate(date.getFullYear(), date.getMonth(), date.getDate()); }
  function ordinal(date) { return Math.round(date.getTime() / dayLength); }
  function fromOrdinal(value) { return new Date(value * dayLength); }
  function copyDate(date) { return new Date(date.getTime()); }
  function emit(native) {
    ['input', 'change'].forEach(function (name) { var event = document.createEvent('Event'); event.initEvent(name, true, false); native.dispatchEvent(event); });
  }
  function contains(node) { return document.documentElement.contains(node); }
  function firstDay() { var number = Number((window.HMDIA_Date_Picker_Text || {}).firstDay); return number >= 0 && number <= 6 ? number : 0; }
  function period(native) {
    var value = native.getAttribute('step');
    if (!value || value === 'any' || !isFinite(Number(value)) || Number(value) <= 0) return 1;
    var number = Number(value), places = 0;
    while (places < 10 && Math.abs(number * Math.pow(10, places) - Math.round(number * Math.pow(10, places))) > 0.000001) places += 1;
    var denominator = Math.pow(10, places), numerator = Math.round(number * denominator), a = numerator, b = denominator;
    while (b) { var remainder = a % b; a = b; b = remainder; }
    return numerator / a || 1;
  }
  function icon() {
    var span = make('span', 'ui-date-icon');
    span.setAttribute('aria-hidden', 'true');
    span.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="16" rx="3"></rect><path d="M8 3v4M16 3v4M4 10h16"></path></svg>';
    return span;
  }
  function navMark(direction) {
    var span = document.createElement('span');
    span.setAttribute('aria-hidden', 'true');
    span.textContent = direction < 0 ? '\u2039' : '\u203a';
    return span;
  }

  function enhance(native) {
    if (!native || native.getAttribute('data-ui-date-ready') === '1') return;
    var id = 'hmdia-date-' + (++serial);
    var oldTabindex = native.getAttribute('tabindex');
    var oldHidden = native.getAttribute('aria-hidden');
    var describedby = native.getAttribute('aria-describedby') || '';
    var labelIds = native.getAttribute('aria-labelledby') || '';
    var labelText = '';
    var labels = native.labels;
    if (!labelIds && labels && labels[0]) {
      var label = labels[0], source = null;
      Array.prototype.some.call(label.children, function (child) { if (child.tagName === 'SPAN' || child.tagName === 'LEGEND') { source = child; return true; } return false; });
      if (source) { if (!source.id) source.id = id + '-label'; labelIds = source.id; }
      labelText = String((source || label).textContent || '').trim();
    }
    var control = make('div', 'ui-date-control');
    var trigger = make('button', 'ui-date-trigger');
    var value = make('span', 'ui-date-value');
    var error = make('div', 'ui-date-error');
    var portal = null, popup = null, heading = null, previous = null, next = null;
    var weekdays = null, grid = null, footer = null, clear = null, now = null;
    var chooser = null, yearInput = null, yearPrevious = null, yearNext = null, months = null;
    var scale = { x: 1, y: 1, left: 0, top: 0 };
    var view = today(), cursor = copyDate(view), monthMode = false, observer = null;
    var validator = null, minimum = null, maximum = null, base = 0, increment = 1;
    var listeners = [];
    var suppressFocus = false;

    function listen(target, name, callback, capture) { target.addEventListener(name, callback, !!capture); listeners.push([target, name, callback, !!capture]); }
    trigger.type = 'button';
    trigger.setAttribute('aria-haspopup', 'dialog');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-controls', id + '-dialog');
    value.id = id + '-value';
    if (labelIds) trigger.setAttribute('aria-labelledby', labelIds + ' ' + value.id);
    else trigger.setAttribute('aria-label', native.getAttribute('aria-label') || labelText || wording('openLabel', 'Choose date'));
    trigger.appendChild(value);
    trigger.appendChild(icon());
    control.appendChild(trigger);
    error.id = id + '-error';
    error.setAttribute('role', 'alert');
    error.hidden = true;
    native.parentNode.insertBefore(control, native.nextSibling);
    control.parentNode.insertBefore(error, control.nextSibling);

    function disabled() { return native.disabled || native.readOnly || native.matches(':disabled') || !!(document.body && document.body.hasAttribute('data-hmdia-preview-prefix')); }
    function constraints() {
      validator = native.cloneNode(false);
      validator.disabled = false;
      validator.readOnly = false;
      validator.required = false;
      minimum = parse(native.getAttribute('min'));
      maximum = parse(native.getAttribute('max'));
      base = ordinal(minimum || parse(native.getAttribute('value')) || utcDate(1970, 0, 1));
      increment = period(native);
    }
    function allowed(date) {
      if (!date || date.getUTCFullYear() < 1 || date.getUTCFullYear() > 9999) return false;
      if ((native.getAttribute('data-hmdia-weekdays') || '').indexOf(String(date.getUTCDay())) !== -1) return false;
      var candidate = iso(date);
      validator.value = candidate;
      return validator.value === candidate && !validator.validity.rangeUnderflow && !validator.validity.rangeOverflow && !validator.validity.stepMismatch && !validator.validity.badInput;
    }
    function nearest(date, direction) {
      var day = ordinal(date);
      var lower = minimum ? ordinal(minimum) : ordinal(utcDate(1, 0, 1));
      var upper = maximum ? ordinal(maximum) : ordinal(utcDate(9999, 11, 31));
      day = Math.max(lower, Math.min(upper, day));
      var candidate = base + (direction < 0 ? Math.floor((day - base) / increment) : Math.ceil((day - base) / increment)) * increment;
      if (candidate < lower || candidate > upper || !isFinite(candidate)) return null;
      // At most seven steps cover every weekday reachable from this interval.
      for (var attempt = 0; attempt < 7 && candidate >= lower && candidate <= upper; attempt++) {
        var result = fromOrdinal(candidate);
        if (allowed(result)) return result;
        if (!native.hasAttribute('data-hmdia-weekdays')) break;
        candidate += direction < 0 ? -increment : increment;
      }
      return null;
    }
    function owns(node) { return !!node && (control.contains(node) || native === node || !!(portal && portal.contains(node))); }
    function describe(invalid) {
      var text = describedby + (invalid ? (describedby ? ' ' : '') + error.id : '');
      if (text) trigger.setAttribute('aria-describedby', text); else trigger.removeAttribute('aria-describedby');
    }
    function copyStyles() {
      var source = native.closest('.ui-contact-field,.ui-field-front') || native.parentNode;
      var computed = window.getComputedStyle(source);
      portal.dir = computed.direction || 'ltr';
      for (var index = 0; index < computed.length; index += 1) {
        var property = computed[index];
        if (property.indexOf('--ui-') === 0) portal.style.setProperty(property, computed.getPropertyValue(property));
      }
      ['font-family', 'font-size', 'font-weight', 'line-height', 'color'].forEach(function (property) { portal.style.setProperty(property, computed.getPropertyValue(property), 'important'); });
    }
    function position() {
      if (!portal) return;
      var rect = trigger.getBoundingClientRect();
      var viewport = window.visualViewport;
      var width = viewport ? viewport.width : window.innerWidth || document.documentElement.clientWidth;
      var height = viewport ? viewport.height : window.innerHeight || document.documentElement.clientHeight;
      var x = viewport ? viewport.offsetLeft : 0, y = viewport ? viewport.offsetTop : 0;
      var padding = 12, gap = 7;
      var popupWidth = Math.min(360 * scale.x, Math.max(1, width - padding * 2));
      var left = portal.dir === 'rtl' ? rect.right - popupWidth : rect.left;
      left = Math.max(x + padding, Math.min(left, x + width - popupWidth - padding));
      portal.style.setProperty('--ui-date-width', (popupWidth / scale.x) + 'px');
      portal.style.setProperty('--ui-date-max-height', (Math.max(1, height - padding * 2) / scale.y) + 'px');
      // Let the calendar overlap the field when neither side can fit the full dialog.
      var actualHeight = popup.getBoundingClientRect().height;
      var top = rect.bottom + gap;
      if (top + actualHeight > y + height - padding) {
        top = rect.top - gap - actualHeight;
        if (top < y + padding) top = y + (height - actualHeight) / 2;
      }
      top = Math.max(y + padding, Math.min(top, y + height - actualHeight - padding));
      portal.style.setProperty('--ui-date-left', ((left - scale.left) / scale.x) + 'px');
      portal.style.setProperty('--ui-date-top', ((top - scale.top) / scale.y) + 'px');
    }
    function close(returnFocus) {
      if (!portal) return;
      var oldPortal = portal;
      portal = null;
      suppressFocus = true;
      oldPortal.remove();
      suppressFocus = false;
      trigger.setAttribute('aria-expanded', 'false');
      control.classList.remove('is-open');
      if (active === instance) active = null;
      if (returnFocus && contains(trigger) && !trigger.disabled) trigger.focus();
    }
    function setValue(date) {
      native.value = date ? iso(date) : '';
      emit(native);
      close(true);
    }
    function focusCursor() {
      if (!grid || monthMode) return;
      var candidate = grid.querySelector('[data-date="' + iso(cursor) + '"]:not(:disabled)') || grid.querySelector('.ui-date-day:not(:disabled)');
      if (candidate) { cursor = parse(candidate.getAttribute('data-date')); candidate.tabIndex = 0; candidate.focus(); }
      else heading.focus();
    }
    function monthWithinBounds(year, month) {
      var start = utcDate(year, month, 1), end = utcDate(year, month + 1, 0);
      return start.getUTCFullYear() >= 1 && start.getUTCFullYear() <= 9999 && (!minimum || ordinal(end) >= ordinal(minimum)) && (!maximum || ordinal(start) <= ordinal(maximum));
    }
    function monthAvailable(year, month) {
      var first = nearest(utcDate(year, month, 1), 1);
      return !!first && first.getUTCFullYear() === year && first.getUTCMonth() === month;
    }
    function showMonth(year, month, keepDay, focus) {
      var nextView = utcDate(year, month, 1);
      if (!monthWithinBounds(nextView.getUTCFullYear(), nextView.getUTCMonth())) return;
      view = nextView;
      var day = Math.min(keepDay || cursor.getUTCDate(), utcDate(view.getUTCFullYear(), view.getUTCMonth() + 1, 0).getUTCDate());
      cursor = nearest(utcDate(view.getUTCFullYear(), view.getUTCMonth(), day), 1) || nearest(utcDate(view.getUTCFullYear(), view.getUTCMonth(), day), -1) || copyDate(view);
      if (cursor.getUTCMonth() !== view.getUTCMonth() || cursor.getUTCFullYear() !== view.getUTCFullYear()) cursor = nearest(copyDate(view), 1) || copyDate(view);
      render();
      if (focus) focusCursor();
    }
    function renderMonths() {
      var year = Number(yearInput.value);
      if (!isFinite(year) || year < 1 || year > 9999 || Math.floor(year) !== year) return;
      months.textContent = '';
      for (var month = 0; month < 12; month += 1) {
        (function (number) {
          var button = make('button', 'ui-date-month');
          button.type = 'button';
          button.textContent = format(utcDate(year, number, 1), { month: 'short' });
          button.setAttribute('data-month', String(number));
          button.disabled = !monthAvailable(year, number);
          button.classList.toggle('is-selected', year === view.getUTCFullYear() && number === view.getUTCMonth());
          button.addEventListener('click', function () { monthMode = false; showMonth(year, number, cursor.getUTCDate(), true); });
          months.appendChild(button);
        })(month);
      }
      yearPrevious.disabled = year <= Number(yearInput.min);
      yearNext.disabled = year >= Number(yearInput.max);
      position();
    }
    function toggleMonths() {
      monthMode = !monthMode;
      render();
      if (monthMode) { yearInput.focus(); yearInput.select(); } else focusCursor();
    }
    function renderContents() {
      if (!portal) return;
      constraints();
      heading.textContent = format(view, { month: 'long', year: 'numeric' });
      heading.setAttribute('aria-label', wording('chooseMonthYear', 'Choose month and year') + ': ' + heading.textContent);
      heading.setAttribute('aria-expanded', monthMode ? 'true' : 'false');
      previous.disabled = monthMode || !monthWithinBounds(view.getUTCFullYear(), view.getUTCMonth() - 1);
      next.disabled = monthMode || !monthWithinBounds(view.getUTCFullYear(), view.getUTCMonth() + 1);
      now.disabled = disabled() || !allowed(today());
      clear.disabled = disabled();
      weekdays.hidden = monthMode;
      grid.hidden = monthMode;
      chooser.hidden = !monthMode;
      if (monthMode) {
        yearInput.min = String(minimum ? minimum.getUTCFullYear() : 1);
        yearInput.max = String(maximum ? maximum.getUTCFullYear() : 9999);
        yearInput.value = String(view.getUTCFullYear());
        renderMonths();
        return;
      }
      weekdays.textContent = '';
      for (var weekDay = 0; weekDay < 7; weekDay += 1) {
        var dayLabel = document.createElement('span');
        dayLabel.textContent = format(utcDate(2023, 0, 1 + ((firstDay() + weekDay) % 7)), { weekday: 'short' });
        weekdays.appendChild(dayLabel);
      }
      var first = utcDate(view.getUTCFullYear(), view.getUTCMonth(), 1);
      var start = ordinal(first) - ((first.getUTCDay() - firstDay() + 7) % 7);
      var selected = parse(native.value), selectedDay = selected ? ordinal(selected) : null, todayDay = ordinal(today());
      grid.textContent = '';
      var week = null;
      for (var index = 0; index < 42; index += 1) {
        if (index % 7 === 0) {
          week = make('div', 'ui-date-week');
          week.setAttribute('role', 'row');
          grid.appendChild(week);
        }
        (function (date) {
          var button = make('button', 'ui-date-day');
          button.type = 'button';
          button.textContent = format(date, { day: 'numeric' });
          button.setAttribute('role', 'gridcell');
          button.setAttribute('data-date', iso(date));
          button.setAttribute('aria-label', format(date, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }));
          button.setAttribute('aria-selected', ordinal(date) === selectedDay ? 'true' : 'false');
          button.classList.toggle('is-selected', ordinal(date) === selectedDay);
          button.classList.toggle('is-today', ordinal(date) === todayDay);
          button.classList.toggle('is-outside', date.getUTCMonth() !== view.getUTCMonth());
          button.disabled = !allowed(date);
          if (button.disabled) button.setAttribute('aria-disabled', 'true');
          if (ordinal(date) === todayDay) button.setAttribute('aria-current', 'date');
          button.tabIndex = ordinal(date) === ordinal(cursor) && !button.disabled ? 0 : -1;
          button.addEventListener('click', function () { if (!disabled() && allowed(date)) setValue(date); });
          button.addEventListener('focus', function () { cursor = copyDate(date); Array.prototype.forEach.call(grid.querySelectorAll('.ui-date-day'), function (item) { item.tabIndex = item === button ? 0 : -1; }); });
          week.appendChild(button);
        })(fromOrdinal(start + index));
      }
      position();
    }
    function render() {
      if (!portal) return;
      var focusDay = document.activeElement && document.activeElement.classList.contains('ui-date-day') && popup.contains(document.activeElement);
      suppressFocus = true;
      try { renderContents(); } finally { suppressFocus = false; }
      if (focusDay && portal && !monthMode) focusCursor();
    }
    function update() {
      constraints();
      var selected = parse(native.value);
      var pattern = native.getAttribute('data-hmdia-date-format');
      if (selected && pattern) {
        var parts = iso(selected).split('-');
        value.textContent = pattern === 'd/m/Y' ? parts[2] + '/' + parts[1] + '/' + parts[0] :
          (pattern === 'm/d/Y' ? parts[1] + '/' + parts[2] + '/' + parts[0] : iso(selected));
      } else {
        value.textContent = selected ? format(selected, { year: 'numeric', month: '2-digit', day: '2-digit' }) : (native.hasAttribute('placeholder') ? native.getAttribute('placeholder') : wording('placeholder', 'Select a date'));
      }
      value.classList.toggle('is-placeholder', !selected);
      trigger.disabled = disabled();
      trigger.setAttribute('aria-required', native.required ? 'true' : 'false');
      if (native.validity.valid) { trigger.removeAttribute('aria-invalid'); error.textContent = ''; error.hidden = true; describe(false); }
      if (disabled()) close(false); else if (portal) render();
    }
    function outsideTarget(direction) {
      var controls = Array.prototype.slice.call(document.querySelectorAll('a[href],button,input,select,textarea,[tabindex]')).filter(function (node) {
        return node.tabIndex >= 0 && !node.disabled && !node.matches(':disabled') && (!portal || !portal.contains(node)) && node.getClientRects().length && window.getComputedStyle(node).visibility !== 'hidden';
      });
      var index = controls.indexOf(trigger);
      return controls[index + direction] || trigger;
    }
    function popupKeydown(event) {
      if (!portal) return;
      if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); close(true); return; }
      if (event.key === 'Tab') {
        var focusables = Array.prototype.slice.call(popup.querySelectorAll('button:not(:disabled),input:not(:disabled)')).filter(function (node) { return node.tabIndex >= 0 && node.getClientRects().length; });
        if ((!event.shiftKey && event.target === focusables[focusables.length - 1]) || (event.shiftKey && event.target === focusables[0])) {
          event.preventDefault(); var target = event.shiftKey ? trigger : outsideTarget(1); close(false); target.focus(); return;
        }
      }
      if (!event.target.classList.contains('ui-date-day')) return;
      var delta = 0, direction = 1, targetDate;
      if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') { delta = event.key === 'ArrowLeft' ? -1 : 1; if (portal.dir === 'rtl') delta = -delta; }
      else if (event.key === 'ArrowUp') delta = -7;
      else if (event.key === 'ArrowDown') delta = 7;
      else if (event.key === 'Home') delta = -((cursor.getUTCDay() - firstDay() + 7) % 7);
      else if (event.key === 'End') delta = 6 - ((cursor.getUTCDay() - firstDay() + 7) % 7);
      else if (event.key === 'PageUp' || event.key === 'PageDown') {
        event.preventDefault(); direction = event.key === 'PageUp' ? -1 : 1;
        showMonth(view.getUTCFullYear() + (event.shiftKey ? direction : 0), view.getUTCMonth() + (event.shiftKey ? 0 : direction), cursor.getUTCDate(), true); return;
      } else return;
      event.preventDefault(); direction = delta < 0 ? -1 : 1;
      targetDate = nearest(fromOrdinal(ordinal(cursor) + delta), direction);
      if (!targetDate) return;
      cursor = targetDate; view = utcDate(cursor.getUTCFullYear(), cursor.getUTCMonth(), 1); render(); focusCursor();
    }
    function open() {
      if (disabled()) return;
      if (portal) { close(true); return; }
      if (active && active !== instance) active.close(false);
      active = instance;
      constraints();
      var selected = parse(native.value), initial = selected || nearest(today(), 1) || nearest(today(), -1) || today();
      cursor = copyDate(initial); view = utcDate(initial.getUTCFullYear(), initial.getUTCMonth(), 1); monthMode = false;
      portal = make('div', 'ui-date-portal');
      portal.setAttribute('data-hmdia-form-design', '');
      copyStyles();
      popup = make('div', 'ui-date-dialog ui-date-popup');
      popup.id = id + '-dialog';
      popup.setAttribute('role', 'dialog');
      popup.setAttribute('aria-modal', 'false');
      popup.setAttribute('aria-label', wording('openLabel', 'Choose date') + (labelText ? ': ' + labelText : ''));
      var header = make('div', 'ui-date-header');
      previous = make('button', 'ui-date-nav ui-date-previous'); previous.type = 'button'; previous.setAttribute('aria-label', wording('previousMonth', 'Previous month')); previous.appendChild(navMark(-1));
      heading = make('button', 'ui-date-heading'); heading.type = 'button'; heading.id = id + '-heading'; heading.setAttribute('aria-controls', id + '-month-year');
      next = make('button', 'ui-date-nav ui-date-next'); next.type = 'button'; next.setAttribute('aria-label', wording('nextMonth', 'Next month')); next.appendChild(navMark(1));
      header.appendChild(previous); header.appendChild(heading); header.appendChild(next); popup.appendChild(header);
      weekdays = make('div', 'ui-date-weekdays'); weekdays.setAttribute('aria-hidden', 'true'); popup.appendChild(weekdays);
      grid = make('div', 'ui-date-grid'); grid.setAttribute('role', 'grid'); grid.setAttribute('aria-labelledby', heading.id); popup.appendChild(grid);
      chooser = make('div', 'ui-date-month-year'); chooser.id = id + '-month-year'; chooser.hidden = true;
      var yearRow = make('div', 'ui-date-year-row');
      var yearLabel = make('label', 'ui-date-year-label'); yearLabel.textContent = wording('year', 'Year'); yearLabel.htmlFor = id + '-year';
      yearPrevious = make('button', 'ui-date-nav ui-date-year-prev'); yearPrevious.type = 'button'; yearPrevious.setAttribute('aria-label', wording('previousYear', 'Previous year')); yearPrevious.appendChild(navMark(-1));
      yearInput = make('input', 'ui-date-year-input'); yearInput.type = 'number'; yearInput.id = id + '-year'; yearInput.step = '1'; yearInput.setAttribute('aria-label', wording('year', 'Year'));
      yearNext = make('button', 'ui-date-nav ui-date-year-next'); yearNext.type = 'button'; yearNext.setAttribute('aria-label', wording('nextYear', 'Next year')); yearNext.appendChild(navMark(1));
      yearRow.appendChild(yearLabel); yearRow.appendChild(yearPrevious); yearRow.appendChild(yearInput); yearRow.appendChild(yearNext); chooser.appendChild(yearRow);
      months = make('div', 'ui-date-month-grid'); months.setAttribute('aria-label', wording('month', 'Month')); chooser.appendChild(months); popup.appendChild(chooser);
      footer = make('div', 'ui-date-footer'); clear = make('button', 'ui-date-clear'); clear.type = 'button'; clear.textContent = wording('clear', 'Clear'); now = make('button', 'ui-date-today'); now.type = 'button'; now.textContent = wording('today', 'Today'); footer.appendChild(clear); footer.appendChild(now); popup.appendChild(footer);
      portal.appendChild(popup); document.body.appendChild(portal);
      var probe = document.createElement('span'); probe.style.cssText = 'position:fixed!important;left:0!important;top:0!important;right:auto!important;bottom:auto!important;width:100px!important;height:100px!important;max-width:none!important;max-height:none!important;min-width:0!important;min-height:0!important;margin:0!important;padding:0!important;border:0!important;display:block!important;visibility:hidden!important;pointer-events:none!important;transform:none!important;box-sizing:border-box!important;'; portal.appendChild(probe); var rect = probe.getBoundingClientRect(); scale = { x: rect.width / 100 || 1, y: rect.height / 100 || 1, left: rect.left, top: rect.top }; probe.remove();
      previous.addEventListener('click', function () { showMonth(view.getUTCFullYear(), view.getUTCMonth() - 1, cursor.getUTCDate(), false); });
      next.addEventListener('click', function () { showMonth(view.getUTCFullYear(), view.getUTCMonth() + 1, cursor.getUTCDate(), false); });
      heading.addEventListener('click', toggleMonths);
      yearInput.addEventListener('input', renderMonths);
      yearInput.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); var year = Number(yearInput.value); if (year >= 1 && year <= 9999 && Math.floor(year) === year) { monthMode = false; showMonth(year, view.getUTCMonth(), cursor.getUTCDate(), true); } } });
      yearPrevious.addEventListener('click', function () { yearInput.value = String(Math.max(Number(yearInput.min), Number(yearInput.value) - 1)); renderMonths(); });
      yearNext.addEventListener('click', function () { yearInput.value = String(Math.min(Number(yearInput.max), Number(yearInput.value) + 1)); renderMonths(); });
      clear.addEventListener('click', function () { if (!disabled()) setValue(null); });
      now.addEventListener('click', function () { if (!disabled() && allowed(today())) setValue(today()); });
      // WebKit can blur the current day before dispatching a calendar button click.
      popup.addEventListener('mousedown', function (event) {
        var button = event.target.closest('button');
        if (event.button !== 0 || !button || button.disabled) return;
        event.preventDefault();
        button.focus();
      });
      popup.addEventListener('keydown', popupKeydown);
      popup.addEventListener('focusout', function (event) { if (!suppressFocus && portal && !owns(event.relatedTarget)) close(false); });
      trigger.setAttribute('aria-expanded', 'true'); control.classList.add('is-open'); render(); focusCursor();
    }
    var instance = { native: native, close: close, position: position, update: update, owns: owns, destroy: function () {
      close(false); if (observer) observer.disconnect(); listeners.forEach(function (item) { item[0].removeEventListener(item[1], item[2], item[3]); });
      native.classList.remove('ui-date-native'); native.removeAttribute('data-ui-date-ready');
      if (oldTabindex === null) native.removeAttribute('tabindex'); else native.setAttribute('tabindex', oldTabindex);
      if (oldHidden === null) native.removeAttribute('aria-hidden'); else native.setAttribute('aria-hidden', oldHidden);
      control.remove(); error.remove();
    } };
    listen(trigger, 'click', function (event) { event.preventDefault(); open(); });
    listen(trigger, 'keydown', function (event) { if (event.key === 'ArrowDown' || event.key === 'ArrowUp') { event.preventDefault(); if (!portal) open(); else focusCursor(); } });
    listen(native, 'click', function (event) { event.preventDefault(); if (!portal) open(); });
    listen(native, 'input', update); listen(native, 'change', update);
    listen(native, 'invalid', function (event) {
      event.preventDefault();
      trigger.setAttribute('aria-invalid', 'true'); error.textContent = native.validationMessage; error.hidden = false; describe(true); close(false);
      var firstInvalid = native.form && Array.prototype.filter.call(native.form.elements, function (control) { return control.willValidate && control.validity && !control.validity.valid; })[0];
      if (!trigger.disabled && (!firstInvalid || firstInvalid === native)) trigger.focus();
    });
    update(); native.classList.add('ui-date-native'); native.tabIndex = -1; native.setAttribute('aria-hidden', 'true'); native.setAttribute('data-ui-date-ready', '1'); instances.push(instance);
    if (window.MutationObserver) { observer = new window.MutationObserver(update); observer.observe(native, { attributes: true, attributeFilter: ['disabled', 'readonly', 'required', 'min', 'max', 'step', 'value', 'placeholder', 'data-hmdia-date-format', 'data-hmdia-weekdays'] }); }
  }
  function init(scope) {
    scope = scope || document;
    if (scope.matches && scope.matches(selector)) enhance(scope);
    if (scope.querySelectorAll) scope.querySelectorAll(selector).forEach(enhance);
  }
  function ready() {
    init(document);
    document.addEventListener('pointerdown', function (event) { if (active && !active.owns(event.target)) active.close(false); });
    document.addEventListener('focusin', function (event) { if (active && !active.owns(event.target)) active.close(false); });
    document.addEventListener('reset', function (event) { var form = event.target; window.setTimeout(function () { instances.forEach(function (instance) { if (instance.native.form === form) { instance.close(false); instance.update(); } }); }, 0); }, true);
    function reposition(event) {
      if (!active) return;
      active.position();
      var focused = document.activeElement;
      if (event.type === 'resize' && focused && active.owns(focused) && focused.classList.contains('ui-date-day')) {
        focused.scrollIntoView({ block: 'nearest', inline: 'nearest' });
      }
    }
    window.addEventListener('resize', reposition);
    window.addEventListener('scroll', reposition, true);
    if (window.visualViewport) {
      window.visualViewport.addEventListener('resize', reposition);
      window.visualViewport.addEventListener('scroll', reposition);
    }
    window.addEventListener('pageshow', function () { instances.forEach(function (instance) { instance.update(); }); });
    if (window.MutationObserver && document.body) new window.MutationObserver(function (records) {
      instances = instances.filter(function (instance) { if (contains(instance.native)) return true; instance.destroy(); return false; });
      records.forEach(function (record) { Array.prototype.forEach.call(record.addedNodes, function (node) { if (node.nodeType === 1) init(node); }); });
    }).observe(document.body, { childList: true, subtree: true });
  }
  window.HMDIA_Date_Picker = { init: init };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})(window, document);
