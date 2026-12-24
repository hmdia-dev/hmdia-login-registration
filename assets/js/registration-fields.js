(function () {
    'use strict';

    var validationForms = 'form[data-ui-form="register"],form[data-ui-form="contact"]';
    var earlyFormatFields = 'input[type="email"],[data-ui-phone-local]';
    var errors = new WeakMap();
    var customMessages = new WeakMap();
    var proxyValidatedControls = new WeakSet();
    var phoneFields = new WeakMap();
    var rejectedPhoneInput = new WeakMap();
    var errorId = 0;

    function phoneFormatMessage() {
        return ((window.HMDIA_Login_Frontend || {}).strings || {}).fieldPhoneFormat || '';
    }

    function phoneDigits(value) {
        return value.replace(/[^0-9]/g, '');
    }

    function phonePlan(state) {
        return ((window.HMDIA_Login_Frontend || {}).phoneLengthLimits || {})[state.country.value];
    }

    function phoneDigitLimit(control, digits) {
        var state = phoneFields.get(control);
        if (!state) return Infinity;
        var plan = phonePlan(state);
        if (!plan) return 15 - phoneDigits(state.dial.textContent).length;
        if (!plan.prefix) return plan.max;

        // A domestic dialing prefix can add digits beyond the national number.
        var prefix = new RegExp('^(?:' + plan.prefix + ')');
        var match = digits.match(prefix);
        if (!match || !match[0]) return plan.max;
        var replacement = plan.transform && match.length > 1 && match[match.length - 1] ? match[0].replace(prefix, plan.transform) : '';
        return plan.max + Math.max(0, match[0].length - replacement.length);
    }

    function formatPhoneNumber(state, digits) {
        if (!digits) return '';
        if (phoneDigits(state.dial.textContent) === '1' && digits.length <= 10) {
            if (digits.length < 4) return '(' + digits + (digits.length === 3 ? ')' : '');
            return '(' + digits.slice(0, 3) + ') ' + digits.slice(3, 6) + (digits.length > 6 ? '-' + digits.slice(6) : '');
        }
        var plan = phonePlan(state);
        if (!plan) return digits;
        var formats = (window.HMDIA_Phone_Display_Formats || {})[plan.display] || [];
        var trunk = plan.trunk && digits.indexOf(plan.trunk) === 0 ? plan.trunk : '';
        var national = digits.slice(trunk.length);
        if (national.length < 3) return digits;
        var partial;
        var exact = formats.find(function (rule) {
            var leading = rule[2];
            var lead = leading[Math.min(national.length - 3, leading.length - 1)];
            var bounds = rule[0].reduce(function (total, width) {
                return [total[0] + width[0], total[1] + width[1]];
            }, [0, 0]);
            if (national.length > bounds[1] || (lead && !new RegExp('^(?:' + lead + ')').test(national))) return false;
            if (!partial) partial = rule;
            return national.length >= bounds[0];
        });
        var rule = exact || partial;
        if (!rule) return digits;
        var groups = [];
        var tail = rule[0].reduce(function (sum, width) { return sum + width[0]; }, 0);
        var length = national.length;
        rule[0].forEach(function (width) {
            tail -= width[0];
            var size = exact ? Math.min(width[1], length - tail) : width[1];
            groups.push(national.slice(0, size));
            national = national.slice(size);
            length -= size;
        });
        var formatted = trunk + rule[1].replace(/\$(\d+)/g, function (token, index) { return groups[index - 1]; }).replace(/[ .-]+$/, '');
        return phoneDigits(formatted) === digits ? formatted : digits;
    }

    function setPhoneDisplay(control, state, digits, start, end) {
        var formatted = control.hasAttribute('data-hmdia-plain-phone') ? digits : formatPhoneNumber(state, digits);
        state.value = digits;
        if (control.value === formatted) return;
        control.value = formatted;
        function caret(digitIndex) {
            var seen = 0;
            if (!digitIndex) return 0;
            for (var index = 0; index < formatted.length; index++) {
                if (/[0-9]/.test(formatted[index]) && seen++ === digitIndex) return index;
            }
            return formatted.length;
        }
        control.setSelectionRange(caret(start), caret(end));
    }

    function customMessage(control) {
        var value = control.value.trim();
        if (!value) return '';
        var strings = (window.HMDIA_Login_Frontend || {}).strings || {};
        if (control.type === 'email' && !control.validity.typeMismatch) {
            var parts = value.split('@');
            if (value.length > 254 || parts[0].length > 64 || /(?:^\.|\.$|\.\.)/.test(parts[0]) || !parts[1] || parts[1].indexOf('.') === -1) return strings.fieldEmail || '';
        }
        if (phoneFields.has(control) && !/^[0-9(). -]+$/.test(control.value)) return phoneFormatMessage();
        if (control.type === 'url' && !control.validity.typeMismatch) {
            try {
                var address = new URL(value);
                if (!/^https?:\/\//i.test(value) || address.username || address.password ||
                    (address.hostname !== 'localhost' && address.hostname.indexOf('.') === -1 && address.hostname[0] !== '[')) return strings.fieldUrl || '';
            } catch (error) {
                return strings.fieldUrl || '';
            }
        }
        return '';
    }

    function prepareValidation(control) {
        if (!control.willValidate || !control.form || !control.form.matches(validationForms)) return;
        var previous = customMessages.get(control);
        // Other widgets may own their own custom validity.
        if (control.validity.customError && previous !== control.validationMessage) return;
        var message = customMessage(control);
        if (message || previous) {
            control.setCustomValidity(message);
            if (message) customMessages.set(control, message);
            else customMessages.delete(control);
        }
    }

    function clearFieldError(control) {
        var state = errors.get(control);
        if (!state) return;
        state.message.remove();
        var target = state.target;
        var ids = (target.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (id) { return id && id !== state.message.id; });
        if (ids.length) target.setAttribute('aria-describedby', ids.join(' '));
        else target.removeAttribute('aria-describedby');
        if (state.previousInvalid !== null) target.setAttribute('aria-invalid', state.previousInvalid);
        else target.removeAttribute('aria-invalid');
        errors.delete(control);
    }

    function showFieldError(control, text) {
        var field = control.closest('.ui-field-front,.ui-contact-field,.ui-terms-row');
        if (!field) return false;
        var state = errors.get(control);
        if (!state) {
            var target = fieldControlTarget(control);
            var message = document.createElement('small');
            message.id = 'hmdia-field-error-' + (++errorId);
            message.className = 'ui-inline-field-error';
            message.setAttribute('aria-live', 'polite');
            state = { message: message, target: target, previousInvalid: target.getAttribute('aria-invalid') };
            errors.set(control, state);
            field.appendChild(message);
            var describedBy = target.getAttribute('aria-describedby');
            target.setAttribute('aria-describedby', describedBy ? describedBy + ' ' + message.id : message.id);
        }
        state.target.setAttribute('aria-invalid', 'true');
        if (state.message.textContent !== text) state.message.textContent = text;
        return true;
    }

    function fieldControlTarget(control) {
        var field = control.closest('.ui-enhanced-select,.ui-upload-control,.ui-field-front,.ui-contact-field');
        var proxy = field && (control.tabIndex < 0 || control.getAttribute('aria-hidden') === 'true') &&
            field.querySelector('.ui-enhanced-select-trigger,.ui-contact-multi-trigger,.ui-date-trigger,[data-ui-file-trigger]');
        return proxy || control;
    }

    function focusInvalid(control) {
        fieldControlTarget(control).focus();
    }

    function showServerFieldError(form, name, message) {
        if (!form.matches(validationForms) || typeof name !== 'string' || !name) return false;
        var control = Array.prototype.find.call(form.elements, function (element) { return element.name === name && element.willValidate; });
        if (!control) return false;
        if (control.hasAttribute('data-ui-date-ready')) {
            control.setCustomValidity(message);
            customMessages.set(control, message);
            control.reportValidity();
            return true;
        }
        // Let the step editor reveal an invalid field on an earlier step.
        control.dispatchEvent(new Event('invalid', { cancelable: true }));
        if (!showFieldError(control, message)) return false;
        focusInvalid(control);
        return true;
    }

    document.addEventListener('invalid', function (event) {
        var control = event.target;
        if (!control.form || !control.form.matches(validationForms) || !control.validationMessage) return;
        var radioGroup = control.type === 'radio' && control.closest('.ui-contact-radio-options');
        if (radioGroup && control.validity.valueMissing && radioGroup.querySelector('input:required') !== control) {
            // The required radio reports the error once for the whole group.
            event.preventDefault();
            return;
        }
        control.toggleAttribute('data-ui-required-error', control.validity.valueMissing);
        if (control.hasAttribute('data-ui-date-ready') || proxyValidatedControls.has(control) ||
            control.classList.contains('ui-contact-multi-native')) return;
        if (!showFieldError(control, control.validationMessage)) return;
        event.preventDefault();
        var first = Array.prototype.find.call(control.form.elements, function (field) { return field.willValidate && !field.validity.valid; });
        if (first === control) requestAnimationFrame(function () { if (control.isConnected && errors.has(control)) focusInvalid(control); });
    }, true);

    function formatError(control) {
        if (rejectedPhoneInput.has(control)) return rejectedPhoneInput.get(control);
        return control.value.trim() && !control.validity.valid && !control.validity.valueMissing ? control.validationMessage : '';
    }

    function rejectPhoneInput(control, message) {
        if (!message) return;
        rejectedPhoneInput.set(control, message);
        showFieldError(control, message);
    }

    function phoneInsertionFits(control, digits) {
        var value = control.value;
        var candidate = phoneDigits(value.slice(0, control.selectionStart) + digits + value.slice(control.selectionEnd));
        return candidate.length <= phoneDigitLimit(control, candidate);
    }

    function filterPhoneInput(event) {
        var control = event.target;
        var phone = phoneFields.get(control);
        if (!phone) return;
        var value = control.value;
        var digits = phoneDigits(value);
        var limit = phoneDigitLimit(control, digits);
        var start = phoneDigits(value.slice(0, control.selectionStart)).length;
        var end = phoneDigits(value.slice(0, control.selectionEnd)).length;
        if (digits.length > limit) {
            setPhoneDisplay(control, phone, phone.value, start, end);
            return;
        }
        setPhoneDisplay(control, phone, digits, start, end);
        if (/[^0-9(). -]/.test(value)) rejectedPhoneInput.set(control, phoneFormatMessage());
        else if (event.type === 'input') rejectedPhoneInput.delete(control);
    }

    function updateFieldError(control) {
        prepareValidation(control);
        if (control.hasAttribute('data-ui-required-error') && !control.validity.valueMissing) {
            control.removeAttribute('data-ui-required-error');
        }
        if (!errors.has(control)) return;
        var message = control.willValidate ? (rejectedPhoneInput.get(control) || control.validationMessage) : '';
        if (message) showFieldError(control, message);
        else clearFieldError(control);
    }

    function fieldEdited(event) {
        var control = event.target;
        if (!control.form || !control.form.matches(validationForms)) return;
        var group = control.matches('input[type="checkbox"],input[type="radio"]') &&
            control.closest('.ui-field-front,.ui-contact-field');
        if (group) group.querySelectorAll('input').forEach(updateFieldError);
        else updateFieldError(control);
    }
    // Filter before the phone widget copies the visible value into its hidden field.
    document.addEventListener('input', filterPhoneInput, true);
    document.addEventListener('change', filterPhoneInput, true);
    document.addEventListener('input', fieldEdited);
    document.addEventListener('change', fieldEdited);
    document.addEventListener('focusout', function (event) {
        var control = event.target;
        if (!control.willValidate || !control.form || !control.form.matches(validationForms) || !control.matches(earlyFormatFields)) return;
        prepareValidation(control);
        var message = formatError(control);
        if (message) showFieldError(control, message);
    });
    document.addEventListener('reset', function (event) {
        if (!event.target.matches(validationForms)) return;
        Array.prototype.forEach.call(event.target.elements, function (control) {
            clearFieldError(control);
            control.removeAttribute('data-ui-required-error');
            rejectedPhoneInput.delete(control);
            var phone = phoneFields.get(control);
            if (phone) phone.value = phoneDigits(control.defaultValue);
            if (customMessages.has(control)) {
                control.setCustomValidity('');
                customMessages.delete(control);
            }
        });
    });
    window.HMDIA_Registration_Field_Validation = { prepare: prepareValidation, showServerError: showServerFieldError };

    function normalizeDigits(value) {
        var digits = String(value || '').replace(/\D+/g, '');
        return digits ? '+' + digits : '';
    }

    function initPhoneField(root) {
        if (!root || root.dataset.savPhoneReady === '1') return;
        root.dataset.savPhoneReady = '1';

        var trigger = root.querySelector('[data-ui-phone-country]');
        var menu = root.querySelector('[data-ui-phone-menu]');
        var search = root.querySelector('[data-ui-phone-search]');
        var optionsWrap = root.querySelector('[data-ui-phone-options]');
        var local = root.querySelector('[data-ui-phone-local]');
        var full = root.querySelector('[data-ui-phone-full]');
        var countryValue = root.querySelector('[data-ui-phone-country-value]');
        var flag = root.querySelector('[data-ui-phone-flag]');
        var dial = root.querySelector('[data-ui-phone-dial]');
        var contactNative = root.hasAttribute('data-ui-contact-phone') ? root.querySelector('[data-contact-phone-country-native]') : null;
        if (!trigger || !menu || !local || !full || !countryValue || !dial) return;
        var limitDigits = local.form && local.form.matches(validationForms);
        if (limitDigits) {
            local.setAttribute('inputmode', 'numeric');
            phoneFields.set(local, { country: countryValue, dial: dial, value: phoneDigits(local.value) });
            local.addEventListener('beforeinput', function (event) {
                if (!event.cancelable) return;
                if (event.data && /^[0-9]+$/.test(event.data) && !phoneInsertionFits(local, event.data)) {
                    event.preventDefault();
                    return;
                }
                if (local.selectionStart !== local.selectionEnd || !/^deleteContent(?:Backward|Forward)$/.test(event.inputType)) return;
                var backward = event.inputType === 'deleteContentBackward';
                var caret = local.selectionStart;
                var adjacent = local.value.charAt(backward ? caret - 1 : caret);
                if (adjacent && !/[0-9]/.test(adjacent)) {
                    event.preventDefault();
                    var digit = phoneDigits(local.value.slice(0, caret)).length - (backward ? 1 : 0);
                    var digits = phoneDigits(local.value);
                    if (digit < 0 || digit >= digits.length) return;
                    local.value = digits.slice(0, digit) + digits.slice(digit + 1);
                    local.setSelectionRange(digit, digit);
                    local.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
            local.addEventListener('paste', function (event) {
                if (!event.clipboardData) return;
                event.preventDefault();
                var text = event.clipboardData.getData('text/plain').trim();
                var digits = text.replace(/[^0-9]/g, '');
                if (!digits || !/^\+?[0-9(). \u00a0\u202f\t-]+$/.test(text)) {
                    rejectPhoneInput(local, phoneFormatMessage());
                    return;
                }
                if (text.charAt(0) === '+') {
                    var code = currentDial().replace(/\D/g, '');
                    if (digits.indexOf(code) !== 0) {
                        var strings = (window.HMDIA_Login_Frontend || {}).strings || {};
                        rejectPhoneInput(local, strings.fieldPhonePasteCountry);
                        return;
                    }
                    digits = digits.slice(code.length);
                    if (!digits) {
                        rejectPhoneInput(local, phoneFormatMessage());
                        return;
                    }
                }
                if (!phoneInsertionFits(local, digits)) return;
                local.setRangeText(digits, local.selectionStart, local.selectionEnd, 'end');
                local.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }

        function currentDial() {
            return String(dial.textContent || '').trim();
        }

        function syncFull() {
            var raw = String(local.value || '').trim();
            if (!raw) {
                full.value = '';
                return;
            }
            if (raw.charAt(0) === '+') {
                full.value = normalizeDigits(raw);
                return;
            }
            if (contactNative && countryValue.value === 'GB') {
                raw = raw.replace(/^\D*0(?=\D*[1-9])/, '');
            }
            full.value = normalizeDigits(currentDial() + raw);
        }

        function closeMenu(focusTrigger) {
            menu.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
            if (search) {
                search.value = '';
                filterOptions('');
            }
            if (focusTrigger) trigger.focus();
        }

        function openMenu() {
            menu.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
            if (contactNative) positionContactMenu();
            if (search) {
                window.setTimeout(function () { search.focus(); }, 0);
            }
        }

        function normalizeSearch(value) {
            var text = String(value || '').toLowerCase().trim();
            if (text.normalize) text = text.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            return text;
        }

        function filterOptions(term) {
            if (!optionsWrap) return;
            var needle = normalizeSearch(term);
            optionsWrap.querySelectorAll('[data-country]').forEach(function (option) {
                var haystack = normalizeSearch(option.getAttribute('data-search') || option.textContent || '');
                var hidden = !!needle && haystack.indexOf(needle) === -1;
                option.hidden = hidden;
                option.style.display = hidden ? 'none' : '';
            });
        }

        function choose(option, restoreFocus) {
            if (!option) return;
            optionsWrap.querySelectorAll('[data-country]').forEach(function (item) {
                var selected = item === option;
                item.classList.toggle('is-selected', selected);
                item.setAttribute('aria-selected', selected ? 'true' : 'false');
                if (contactNative) item.tabIndex = selected ? 0 : -1;
            });
            countryValue.value = option.getAttribute('data-country') || '';
            dial.textContent = option.getAttribute('data-dial') || '';
            var countryLabel = trigger.getAttribute('data-contact-phone-label') || trigger.getAttribute('data-ui-phone-country-label');
            if (countryLabel) trigger.setAttribute('aria-label', countryLabel.replace('%1$s', option.getAttribute('data-country-name') || countryValue.value).replace('%2$s', dial.textContent));
            var optionFlag = option.querySelector('.ui-phone-option-flag');
            if (flag && optionFlag) {
                // WordPress may replace contact flag text with an emoji image.
                flag.textContent = contactNative ? (option.getAttribute('data-flag') || optionFlag.textContent) : optionFlag.textContent;
            }
            if (limitDigits) {
                var phone = phoneFields.get(local);
                var digits = phoneDigits(local.value);
                if (digits.length > phoneDigitLimit(local, digits)) digits = '';
                setPhoneDisplay(local, phone, digits, digits.length, digits.length);
                if (local.hasAttribute('data-ui-phone-example')) local.placeholder = (phonePlan(phone) || {}).example || '';
                rejectedPhoneInput.delete(local);
                prepareValidation(local);
                var message = formatError(local);
                if (message) showFieldError(local, message);
                else clearFieldError(local);
            }
            syncFull();
            closeMenu(restoreFocus !== false);
        }

        trigger.addEventListener('click', function () {
            menu.hidden ? openMenu() : closeMenu(false);
        });
        local.addEventListener('input', syncFull);
        local.addEventListener('change', syncFull);
        var form = root.closest('form');
        if (form) form.addEventListener('submit', syncFull, true);
        if (search) {
            search.addEventListener('input', function () { filterOptions(search.value); });
            search.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    closeMenu(true);
                    return;
                }
                if (event.key === 'ArrowDown' && optionsWrap) {
                    var first = Array.prototype.find.call(optionsWrap.querySelectorAll('[data-country]'), function (item) { return !item.hidden; });
                    if (first) {
                        event.preventDefault();
                        first.focus();
                    }
                }
            });
        }
        if (optionsWrap) {
            optionsWrap.addEventListener('click', function (event) {
                var option = event.target.closest('[data-country]');
                if (option) choose(option);
            });
            optionsWrap.addEventListener('keydown', function (event) {
                var option = event.target.closest('[data-country]');
                if (!option) return;
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    choose(option);
                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    closeMenu(true);
                }
            });
        }
        document.addEventListener('pointerdown', function (event) {
            if (!menu.hidden && !root.contains(event.target)) closeMenu(false);
        });
        if (contactNative) {
            var positionContactMenu = function () {
                var rect = trigger.getBoundingClientRect();
                var viewport = window.innerHeight || document.documentElement.clientHeight;
                var below = Math.max(0, viewport - rect.bottom - 18);
                var above = Math.max(0, rect.top - 18);
                var useAbove = below < 200 && above > below;
                var available = Math.max(80, Math.min(320, useAbove ? above : below));
                menu.style.top = useAbove ? 'auto' : 'calc(100% + 7px)';
                menu.style.bottom = useAbove ? 'calc(100% + 7px)' : 'auto';
                menu.style.maxHeight = available + 'px';
                optionsWrap.style.maxHeight = Math.max(35, available - 58) + 'px';
            };
            function visiblePhoneOptions() {
                return Array.prototype.filter.call(optionsWrap.querySelectorAll('[data-country]'), function (option) { return !option.hidden; });
            }
            optionsWrap.querySelectorAll('[data-country]').forEach(function (option) { option.tabIndex = option.getAttribute('aria-selected') === 'true' ? 0 : -1; });
            optionsWrap.addEventListener('focusin', function (event) {
                var active = event.target.closest('[data-country]');
                if (active) optionsWrap.querySelectorAll('[data-country]').forEach(function (option) { option.tabIndex = option === active ? 0 : -1; });
            });
            trigger.addEventListener('keydown', function (event) {
                if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
                event.preventDefault();
                openMenu();
                window.setTimeout(function () {
                    var choices = visiblePhoneOptions();
                    var selected = choices.find(function (option) { return option.getAttribute('aria-selected') === 'true'; });
                    if (selected || choices.length) (selected || choices[event.key === 'ArrowUp' ? choices.length - 1 : 0]).focus();
                }, 0);
            });
            root.addEventListener('keydown', function (event) {
                if (menu.hidden || event.defaultPrevented) return;
                if (event.key === 'Escape') { event.preventDefault(); closeMenu(true); return; }
                var option = event.target.closest('[data-country]');
                if (!option || ['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(event.key) === -1) return;
                var choices = visiblePhoneOptions();
                var index = choices.indexOf(option);
                if (!choices.length) return;
                event.preventDefault();
                var next = event.key === 'Home' ? 0 : (event.key === 'End' ? choices.length - 1 : (index + (event.key === 'ArrowDown' ? 1 : -1) + choices.length) % choices.length);
                choices[next].focus();
            });
            root.addEventListener('focusout', function (event) {
                if (!menu.hidden && !root.contains(event.relatedTarget)) closeMenu(false);
            });
            window.addEventListener('resize', function () { if (!menu.hidden) positionContactMenu(); });
            window.addEventListener('scroll', function () { if (!menu.hidden) positionContactMenu(); }, true);
            if (form) form.addEventListener('reset', function () {
                window.setTimeout(function () {
                    var option = Array.prototype.find.call(optionsWrap.querySelectorAll('[data-country]'), function (item) { return item.getAttribute('data-country') === contactNative.value; });
                    choose(option, false);
                }, 0);
            });
            contactNative.hidden = true;
            trigger.hidden = false;
        }
        syncFull();
    }

    // Contact controls keep their native validation source behind an accessible trigger.
    function initContactProxyValidity(native, trigger, root) {
        if (!root.closest('.ui-contact')) return false;
        proxyValidatedControls.add(native);
        native.tabIndex = -1;
        native.setAttribute('aria-hidden', 'true');
        var description = trigger.getAttribute('aria-describedby') || '';
        var error = document.createElement('small');
        error.className = 'ui-contact-control-error';
        error.hidden = true;
        error.id = 'hmdia-contact-control-error-' + Math.random().toString(36).slice(2, 12);
        error.setAttribute('role', 'alert');
        root.parentNode.insertBefore(error, root.nextSibling);
        function syncState() {
            trigger.disabled = native.disabled;
            if (native.required) trigger.setAttribute('aria-required', 'true'); else trigger.removeAttribute('aria-required');
            if (!trigger.hasAttribute('aria-labelledby') && native.getAttribute('aria-labelledby')) trigger.setAttribute('aria-labelledby', native.getAttribute('aria-labelledby'));
            if (native.disabled || native.validity.valid) {
                error.hidden = true; error.textContent = '';
                trigger.removeAttribute('aria-invalid'); root.classList.remove('is-invalid');
                if (description) trigger.setAttribute('aria-describedby', description); else trigger.removeAttribute('aria-describedby');
            }
        }
        native.addEventListener('invalid', function (event) {
            event.preventDefault();
            error.textContent = native.validationMessage;
            error.hidden = false;
            trigger.setAttribute('aria-invalid', 'true'); root.classList.add('is-invalid');
            trigger.setAttribute('aria-describedby', (description + ' ' + error.id).trim());
            var firstInvalid = native.form ? native.form.querySelector('input:invalid,select:invalid,textarea:invalid') : native;
            if (firstInvalid === native) trigger.focus();
        });
        native.addEventListener('change', syncState);
        if ('MutationObserver' in window) new MutationObserver(syncState).observe(native, { attributes: true, attributeFilter: ['required', 'disabled'] });
        syncState();
        return true;
    }

    function initEnhancedSelect(root) {
        if (!root || root.dataset.savEnhancedReady === '1') return;
        root.dataset.savEnhancedReady = '1';
        var native = root.querySelector('[data-ui-enhanced-native]');
        var trigger = root.querySelector('[data-ui-enhanced-trigger]');
        var value = root.querySelector('[data-ui-enhanced-value]');
        var menu = root.querySelector('[data-ui-enhanced-menu]');
        var optionsWrap = root.querySelector('[data-ui-enhanced-options]');
        var search = root.querySelector('[data-ui-enhanced-search]');
        var multiple = root.getAttribute('data-multiple') === '1';
        if (!native || !trigger || !value || !menu || !optionsWrap) return;
        root.classList.add('is-ready');
        var contactProxy = initContactProxyValidity(native, trigger, root);
        if (contactProxy) optionsWrap.querySelectorAll('[data-ui-enhanced-option]').forEach(function (option) { option.tabIndex = -1; });
        var placeholder = contactProxy ? root.getAttribute('data-placeholder') || '' : (value.classList.contains('is-placeholder') ? value.textContent : '');

        function nativeOptions() {
            return Array.prototype.slice.call(native.options || []);
        }
        function selectedLabels() {
            return nativeOptions().filter(function (option) { return option.selected && option.value !== ''; }).map(function (option) { return option.textContent || option.value; });
        }
        function updateValue() {
            var labels = selectedLabels();
            value.classList.toggle('is-placeholder', labels.length === 0);
            if (!labels.length) {
                value.textContent = placeholder;
            } else if (!multiple || labels.length <= 2) {
                value.textContent = labels.join(', ');
            } else {
                value.textContent = labels.slice(0, 2).join(', ') + ' +' + (labels.length - 2);
            }
            root.classList.toggle('has-value', labels.length > 0);
        }
        function syncOptionState() {
            var selected = {};
            nativeOptions().forEach(function (option) { if (option.selected) selected[option.value] = true; });
            optionsWrap.querySelectorAll('[data-ui-enhanced-option]').forEach(function (option) {
                var active = !!selected[option.getAttribute('data-value') || ''];
                option.classList.toggle('is-selected', active);
                option.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            updateValue();
        }
        function normalizeSearch(value) {
            var text = String(value || '').toLowerCase().trim();
            if (text.normalize) text = text.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            return text;
        }
        function filter(term) {
            var needle = normalizeSearch(term);
            optionsWrap.querySelectorAll('[data-ui-enhanced-option]').forEach(function (option) {
                var haystack = normalizeSearch(option.getAttribute('data-search') || option.textContent || '');
                var hidden = !!needle && haystack.indexOf(needle) === -1;
                option.hidden = hidden;
                option.style.display = hidden ? 'none' : '';
            });
        }
        function close(focusTrigger) {
            menu.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
            root.classList.remove('is-open');
            if (search) { search.value = ''; filter(''); }
            if (focusTrigger) trigger.focus();
        }
        function open() {
            if (contactProxy && native.disabled) return;
            menu.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
            root.classList.add('is-open');
            if (search) window.setTimeout(function () { search.focus(); }, 0);
        }
        function choose(option) {
            if (contactProxy && native.disabled) return;
            var optionValue = option ? option.getAttribute('data-value') : null;
            if (optionValue === null) return;
            var nativeOption = nativeOptions().filter(function (item) { return item.value === optionValue; })[0];
            if (!nativeOption) return;
            if (multiple) {
                nativeOption.selected = !nativeOption.selected;
            } else {
                nativeOptions().forEach(function (item) { item.selected = item === nativeOption; });
            }
            syncOptionState();
            native.dispatchEvent(new Event('change', { bubbles: true }));
            if (!multiple) close(true);
        }

        trigger.addEventListener('click', function () { menu.hidden ? open() : close(false); });
        optionsWrap.addEventListener('click', function (event) {
            var option = event.target.closest('[data-ui-enhanced-option]');
            if (option) choose(option);
        });
        optionsWrap.addEventListener('keydown', function (event) {
            var option = event.target.closest('[data-ui-enhanced-option]');
            if (!option) return;
            if (contactProxy && ['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(event.key) !== -1) {
                event.preventDefault();
                var visible = Array.prototype.filter.call(optionsWrap.querySelectorAll('[data-ui-enhanced-option]'), function (item) { return !item.hidden && !item.disabled; });
                var index = visible.indexOf(option);
                var target = event.key === 'Home' ? 0 : (event.key === 'End' ? visible.length - 1 : (index + (event.key === 'ArrowDown' ? 1 : -1) + visible.length) % visible.length);
                if (visible[target]) visible[target].focus();
                return;
            }
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault(); choose(option);
            } else if (event.key === 'Escape') {
                event.preventDefault(); close(true);
            }
        });
        trigger.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                if (menu.hidden) open();
                var first = Array.prototype.find.call(optionsWrap.querySelectorAll('[data-ui-enhanced-option]'), function (item) { return !item.hidden; });
                if (first && !search) first.focus();
            } else if (event.key === 'Escape' && !menu.hidden) {
                event.preventDefault(); close(false);
            }
        });
        if (search) {
            search.addEventListener('input', function () { filter(search.value); });
            search.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.preventDefault(); close(true); }
                if (event.key === 'ArrowDown') {
                    var first = Array.prototype.find.call(optionsWrap.querySelectorAll('[data-ui-enhanced-option]'), function (item) { return !item.hidden; });
                    if (first) { event.preventDefault(); first.focus(); }
                }
            });
        }
        document.addEventListener('pointerdown', function (event) {
            if (!menu.hidden && !root.contains(event.target)) close(false);
        });
        if (contactProxy) root.addEventListener('focusout', function () {
            window.setTimeout(function () { if (!root.contains(document.activeElement)) close(false); }, 0);
        });
        native.addEventListener('change', syncOptionState);
        syncOptionState();
    }

    function initFileUpload(root) {
        if (!root || root.dataset.savFileReady === '1') return;
        root.dataset.savFileReady = '1';
        var input = root.querySelector('[data-ui-file-input]');
        var trigger = root.querySelector('[data-ui-file-trigger]');
        var name = root.querySelector('[data-ui-file-name]');
        if (!input || !trigger || !name) return;
        root.classList.add('is-ready');
        initContactProxyValidity(input, trigger, root);
        var emptyText = name.textContent || 'No file selected';
        function sync() {
            var file = input.files && input.files[0] ? input.files[0] : null;
            name.textContent = file ? Array.from(input.files, function (item) { return item.name; }).join(', ') : emptyText;
            root.classList.toggle('has-file', !!file);
            if (file) name.setAttribute('title', name.textContent); else name.removeAttribute('title');
        }
        trigger.addEventListener('click', function () { input.click(); });
        input.addEventListener('change', sync);
        sync();
    }

    function initAll(context) {
        var scope = context || document;
        scope.querySelectorAll('[data-ui-phone-field]').forEach(initPhoneField);
        scope.querySelectorAll('[data-ui-enhanced-select]').forEach(initEnhancedSelect);
        scope.querySelectorAll('[data-ui-file-upload]').forEach(initFileUpload);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { initAll(document); });
    } else {
        initAll(document);
    }

    // Popup/form views may be inserted or switched after page load.
    if ('MutationObserver' in window) {
        new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                mutation.addedNodes.forEach(function (node) {
                    if (node.nodeType !== 1) return;
                    if (node.matches && node.matches('[data-ui-phone-field]')) initPhoneField(node);
                    if (node.matches && node.matches('[data-ui-enhanced-select]')) initEnhancedSelect(node);
                    if (node.matches && node.matches('[data-ui-file-upload]')) initFileUpload(node);
                    initAll(node);
                });
            });
        }).observe(document.documentElement, { childList: true, subtree: true });
    }
})();
