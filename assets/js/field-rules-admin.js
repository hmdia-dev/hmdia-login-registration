(function () {
    'use strict';
    var text = window.HMDIA_Field_Editor_Text;
    if (!text) return;
    var selector = '[data-hmdia-rule-editor]';
    var rows = '[data-ui-custom-field-row],[data-sav-contact-field-row]';
    var optionSelector = '[data-ui-cf-options],[data-sav-contact-options] textarea';
    var types = '[data-ui-cf-type],[data-sav-contact-field-type]';
    var choices = ['select', 'multiselect', 'radio', 'checkbox'];
    var sources = ['fixed', 'page_url', 'page_id', 'page_title', 'referrer', 'query', 'utm', 'date', 'user_id', 'user_email'];

    function add(parent, tag, cls, label) {
        var child = document.createElement(tag);
        if (cls) child.className = cls;
        if (label !== undefined) child.textContent = label;
        parent.appendChild(child);
        return child;
    }
    function help(input, paragraphs) {
        var heading = input.previousElementSibling;
        var title = heading.textContent;
        heading.classList.add('sav-option-label-line');
        var group = add(heading, 'span', 'sav-option-help');
        group.setAttribute('data-sav-info-help', '');
        var button = add(group, 'span', 'sav-info-icon');
        button.setAttribute('role', 'button');
        button.tabIndex = 0;
        button.setAttribute('aria-expanded', 'false');
        button.setAttribute('aria-label', text.moreInfo.replace('%s', title));
        button.setAttribute('data-sav-info-toggle', '');
        add(button, 'span', 'dashicons dashicons-info-outline').setAttribute('aria-hidden', 'true');
        var tip = add(group, 'span', 'sav-info-popover');
        tip.hidden = true;
        tip.setAttribute('data-sav-info-popover', '');
        add(tip, 'strong', 'sav-info-popover-title', title);
        paragraphs.forEach(function (line) { add(tip, 'span', 'sav-info-popover-paragraph', line); });
    }
    function split(value) {
        return value.split(/[\s,;]+/).map(function (item) { return item.trim(); }).filter(Boolean);
    }
    function mount(root) {
        if (root.ruleEditor) return;
        var row = root.closest(rows);
        if (!row || row.matches('[data-sav-contact-group-row]')) return;
        var typeInput = row.querySelector(types);
        var payload = root.querySelector('[data-hmdia-rule-data]');
        if (!typeInput || !payload) return;
        var panel = root.querySelector('.hmdia-rule-grid') || add(root, 'div', 'hmdia-rule-grid');
        var optionBox = row.querySelector('[data-ui-cf-options-wrap],[data-sav-contact-options]');
        var optionPanel = row.querySelector('[data-hmdia-choice-details]');
        if (optionBox && !optionPanel) {
            optionPanel = document.createElement('div');
            optionPanel.className = 'hmdia-rule-editor';
            optionPanel.setAttribute('data-hmdia-choice-details', '');
            optionBox.after(optionPanel);
        }
        var data, state, type, lastType, readers, inputs, optionList, lastOptions;
        var isReg = row.hasAttribute('data-ui-custom-field-row');
        function load() {
            try { data = JSON.parse(payload.value); } catch (err) { data = {}; }
            if (!data || Array.isArray(data) || typeof data !== 'object') data = {};
            state = {};
            lastType = '';
            update();
        }
        function options() {
            if (choices.indexOf(type) < 0) return [];
            var box = row.querySelector(optionSelector);
            return Array.from(new Set((box ? box.value : '').split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean)));
        }
        function visibility() {
            var description = row.querySelector('.hmdia-field-description-setting');
            var fixed = row.querySelector('[data-ui-cf-hidden-settings],[data-sav-contact-default-value]');
            if (description) description.classList.toggle('hmdia-rule-omit', type === 'hidden');
            if (fixed) fixed.classList.toggle('hmdia-rule-omit', type === 'hidden' && !!data.source);
            root.hidden = !panel.childElementCount;
        }
        function update() {
            type = typeInput.value;
            optionList = options();
            var optionSignature = JSON.stringify(optionList);
            if (type !== lastType || lastOptions !== optionSignature) {
                if (lastType && lastType !== type) {
                    state[lastType] = data;
                    data = state[type] || {};
                }
                var changed = !!lastType;
                lastType = type;
                lastOptions = optionSignature;
                draw();
                if (changed) save(false);
            }
            visibility();
        }
        function field(parent, key, label, kind, initial, values) {
            var wrapper = add(parent, 'label', 'sav-field ui-field');
            add(wrapper, 'span', '', label);
            var node = add(wrapper, kind === 'select' || kind === 'textarea' ? kind : 'input');
            if (kind === 'select') {
                values.forEach(function (item) {
                    var opt = add(node, 'option', '', item[1]);
                    opt.value = item[0];
                });
            } else if (kind === 'textarea') {
                node.rows = 3;
                wrapper.classList.add('hmdia-rule-wide');
            } else {
                node.type = kind;
                if (kind === 'number') node.min = 1;
            }
            node.value = initial == null ? '' : initial;
            node.dataset.rule = key;
            return node;
        }
        function input(key, kind, extra, label) {
            var initial = data[key], list = kind === 'list';
            if (Array.isArray(initial)) initial = initial.join(', ');
            var node = field(panel, key, label || text[key], list ? 'text' : (kind || 'text'), initial, extra);
            if (kind === 'number') node.max = extra;
            if (typeof extra === 'number' && kind !== 'number') node.maxLength = extra;
            inputs[key] = node;
            readers.push(function (result) {
                if (!node.value.trim()) return;
                if (list) {
                    result[key] = split(node.value).map(function (value) {
                        return key.startsWith('domains') ? value.toLowerCase().replace(/^@/,'') : value.toUpperCase();
                    });
                } else {
                    result[key] = kind === 'number' ? Number(node.value) : node.value;
                }
            });
            return node;
        }
        function toggle(key, fallback, label) {
            var wrapper = add(panel, 'label', 'hmdia-rule-switch');
            add(wrapper, 'span', '', label || text[key]);
            var box = add(wrapper, 'span', 'sav-switch');
            var node = add(box, 'input');
            node.type = 'checkbox';
            node.checked = data[key] == null ? !!fallback : !!data[key];
            node.dataset.rule = key;
            add(box, 'i').setAttribute('aria-hidden', 'true');
            readers.push(function (result) {
                if (node.checked !== !!fallback) result[key] = Number(node.checked);
            });
        }
        function checkList(key, items, initial) {
            var group = add(panel, 'fieldset', 'hmdia-rule-checks hmdia-rule-wide');
            add(group, 'legend', '', text[key]);
            items.forEach(function (entry) {
                var wrapper = add(group, 'label');
                var node = add(wrapper, 'input');
                node.type = 'checkbox';
                node.checked = initial.indexOf(entry[0]) >= 0;
                node.dataset.rule = key;
                add(wrapper, 'span', '', entry[1]);
                readers.push(function (result) {
                    if (node.checked) (result[key] = result[key] || []).push(entry[0]);
                });
            });
        }
        function details(title) {
            var box = add(panel, 'details', 'hmdia-rule-wide');
            add(box, 'summary', '', title);
            return box;
        }
        function optionControls() {
            var multiple = type === 'multiselect' || type === 'checkbox';
            var items = optionList.map(function (item) { return [item, item]; });
            if (type === 'select' || type === 'multiselect') input('search', 'select', [['',text.auto],['on',text.on],['off',text.off]]);
            if (!items.length) {
                if (type === 'checkbox') {
                    var node = input('default', 'select', [['',text.off],['1',text.on]], text.checked);
                    node.value = data.default || '';
                }
                return;
            }
            if (multiple) {
                input('min_choices','number',items.length);
                input('max_choices','number',items.length);
                toggle('select_all');
                checkList('default', items, [].concat(data.default || []));
            } else {
                input('default','select',[['',text.none]].concat(items));
            }
            var box = details(text.choices);
            if (optionPanel) {
                optionPanel.hidden = false;
                add(optionPanel, 'div', 'hmdia-rule-grid').appendChild(box);
            }
            optionList.forEach(function (item) {
                var current = (data.choices || []).find(function (choice) { return choice.value === item; }) || {};
                var group = add(box,'fieldset','hmdia-rule-grid');
                add(group,'legend','',item);
                var label = field(group,'label',text.label,'text',current.label);
                label.placeholder = item;
                label.maxLength = 80;
                var description = field(group,'description',text.description,'text',current.description);
                description.maxLength = 240;
                var image = field(group,'image',text.image,'url',current.image);
                image.maxLength = 1024;
                image.placeholder = 'https://';
                image.parentNode.classList.add('hmdia-rule-wide');
                readers.push(function (result) {
                    if (label.value || description.value || image.value) {
                        (result.choices = result.choices || []).push({
                            value: item, label: label.value || item, description: description.value, image: image.value
                        });
                    }
                });
            });
        }
        function address() {
            input('postal_mask','text',30).placeholder = text.hint;
            help(inputs.postal_mask, text.postalHelp);
            var box = details(text.parts);
            Object.keys(text.partLabels).forEach(function (key) {
                var part = (data.parts || {})[key] || {};
                var group = add(box,'div','hmdia-rule-grid');
                var label = field(group,'label',text.partLabels[key],'text',part.label);
                label.maxLength = 80;
                var required = field(group,'required',text.required,'select',part.required,[['',text.inherit],['1',text.required],['0',text.optional]]);
                readers.push(function (result) {
                    if (!label.value && required.value === '') return;
                    var setting = {};
                    if (label.value) setting.label = label.value;
                    if (required.value !== '') setting.required = Number(required.value);
                    (result.parts = result.parts || {})[key] = setting;
                });
            });
        }
        function hint(label) {
            add(panel,'small','hmdia-rule-wide',label);
        }
        function draw() {
            panel.replaceChildren();
            if (optionPanel) {
                optionPanel.replaceChildren();
                optionPanel.hidden = true;
            }
            readers = [];
            inputs = {};
            switch (type) {
                case 'text':
                case 'textarea':
                    var max = type === 'text' ? 500 : 5000;
                    input('min_length','number',max);
                    input('max_length','number',max);
                    input('default',type,max);
                    if (type === 'text') {
                        input('mask','text',100).placeholder = text.hint;
                    } else toggle('auto_height');
                    toggle('counter');
                    break;
                case 'email':
                case 'url':
                    input('domains_allow','list').placeholder = 'example.com';
                    input('domains_block','list').placeholder = 'example.org';
                    hint(text.domainsHint);
                    toggle(type === 'email' ? 'confirm' : 'https');
                    break;
                case 'number':
                    input('default','text',50).inputMode = 'decimal';
                    inputs.default.setAttribute('data-hmdia-number', '');
                    inputs.default.parentNode.classList.add('hmdia-rule-wide');
                    input('prefix','text',20);
                    input('suffix','text',20);
                    break;
                case 'tel':
                case 'phone':
                case 'country':
                    input('countries_allow','list');
                    input('countries_block','list');
                    help(input('preferred','list'), text.preferredHelp);
                    hint(text.countryHint);
                    toggle('hide_flags');
                    if (type !== 'country') toggle('format_phone',true);
                    break;
                case 'hidden':
                    input('source','select',sources.map(function (s) { return [s === 'fixed' ? '' : s,text[s]]; }));
                    if (data.source === 'query') input('parameter','text',64);
                    if (data.source === 'utm') {
                        input('parameter','select',['utm_source','utm_medium','utm_campaign','utm_content','utm_term','utm_id'].map(function (v) { return [v,v]; }));
                        if (!inputs.parameter.value) inputs.parameter.value = 'utm_source';
                    }
                    toggle('save',true,isReg ? text.saveUser : text.save);
                    toggle('email',true);
                    break;
                case 'address':
                    address();
                    break;
                case 'date':
                case 'datetime':
                    input('min_date','date');
                    input('max_date','date');
                    input('date_format','select',[['',text.auto],['Y-m-d','YYYY-MM-DD'],['d/m/Y','DD/MM/YYYY'],['m/d/Y','MM/DD/YYYY']]);
                    input('min_age','number',150);
                    toggle('no_past');
                    toggle('no_future');
                    if (type === 'datetime') {
                        input('time_format','select',[['',text.auto],['12',text.hours12],['24',text.hours24]]);
                        input('interval','number',1440);
                        input('start_time','time');
                        input('end_time','time');
                    }
                    checkList('weekdays',text.dayNames.map(function (label, i) { return [i,label]; }),data.weekdays || []);
                    break;
                default:
                    if (choices.indexOf(type) !== -1) optionControls();
            }
        }
        function validate() {
            Object.keys(inputs).forEach(function (key) { inputs[key].setCustomValidity(''); });
            [['min_length','max_length'],['min_choices','max_choices'],['min_date','max_date'],['start_time','end_time']].forEach(function (pair) {
                var min = inputs[pair[0]], max = inputs[pair[1]];
                if (min && max && min.value && max.value && min.valueAsNumber > max.valueAsNumber) max.setCustomValidity(text.invalidRange);
            });
            if (inputs.parameter && data.source === 'query') {
                if (!/^[a-z0-9_-]+$/i.test(inputs.parameter.value) || /nonce|password|secret|token|passkey|(?:^|_)(?:pwd|key|code|otp|auth|signature|login|pass|session|email)(?:_|$)/i.test(inputs.parameter.value)) {
                    inputs.parameter.setCustomValidity(text.invalidKey);
                }
            }
            ['countries_allow','countries_block','preferred','domains_allow','domains_block'].forEach(function (key) {
                if (!inputs[key]) return;
                var domains = key.startsWith('domains');
                var values = split(inputs[key].value).map(function (v) { return v.toUpperCase().replace(/^@/,''); });
                if (domains && values.some(function (v) { return !/^(?:[A-Z0-9](?:[A-Z0-9-]{0,61}[A-Z0-9])?\.)+[A-Z0-9-]{1,63}$/.test(v); })) inputs[key].setCustomValidity(text.invalidDomain);
                if (!domains && values.some(function (v) { return text.countries.indexOf(v) < 0; })) inputs[key].setCustomValidity(text.invalidCountry);
                if (key.endsWith('_block') && split(inputs[key.replace('_block','_allow')].value).some(function (v) { return values.indexOf(v.toUpperCase().replace(/^@/,'')) >= 0; })) inputs[key].setCustomValidity(text.disallowed);
            });
            if (type === 'number' && data.default && !/^-?\d+(?:\.\d+)?$/.test(data.default)) inputs.default.setCustomValidity(text.invalidDefault);
            if (inputs.default && data.default && (data.default.length > data.max_length || data.default.length < data.min_length)) inputs.default.setCustomValidity(text.invalidDefault);
        }
        function save(notify,sourceChange) {
            var result = {};
            readers.forEach(function (read) { read(result); });
            data = result;
            if (sourceChange) {
                delete data.parameter;
                if (data.source === 'utm') data.parameter = 'utm_source';
                draw();
                inputs.source.focus();
            }
            validate();
            visibility();
            var json = JSON.stringify(data);
            if (payload.value === json) return;
            payload.value = json;
            if (notify) payload.dispatchEvent(new Event('input',{bubbles:true}));
        }
        [panel, optionPanel].forEach(function (container) {
            if (!container) return;
            container.addEventListener('input',function (event) {
                if (event.target.tagName !== 'SELECT') save(true);
            });
            container.addEventListener('change',function (event) { save(true,event.target === inputs.source); });
        });
        row.addEventListener('input',function (event) {
            if (event.target.matches(optionSelector)) update();
        });
        row.addEventListener('change',function (event) {
            if (event.target === typeInput || event.target.matches(optionSelector)) {
                update();
                // The builder may initialize choices later in this same change event.
                if (event.target === typeInput) Promise.resolve().then(update);
            }
        });

        root.ruleEditor = {update:update,load:load};
        load();
    }
    function init(container) {
        if (container.matches && container.matches(selector)) mount(container);
        if (container.querySelectorAll) container.querySelectorAll(selector).forEach(mount);
    }
    init(document);
    new MutationObserver(function (records) {
        records.forEach(function (record) {
            record.addedNodes.forEach(function (node) {
                if (node.nodeType === 1 && !node.closest('.hmdia-rule-grid')) init(node);
            });
        });
    }).observe(document.body,{childList:true,subtree:true});
    document.addEventListener('reset',function (event) {
        setTimeout(function () {
            event.target.querySelectorAll(selector).forEach(function (root) {
                if (root.ruleEditor) root.ruleEditor.load();
            });
        },0);
    });
    document.addEventListener('submit',function (event) {
        if (!event.target.querySelector) return;
        var reset = event.target.querySelector('[data-sav-reset-section-input]');
        if (reset && reset.value) return;
        var problem = event.target.querySelector('.hmdia-rule-grid :invalid');
        if (!problem) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        var row = problem.closest(rows);
        var edit = row && row.querySelector('[data-ui-cf-toggle][aria-expanded="false"],[data-sav-contact-row-toggle][aria-expanded="false"]');
        if (edit) edit.click();
        var closed = problem.closest('details');
        if (closed) closed.open = true;
        problem.reportValidity();
    },true);
})();
