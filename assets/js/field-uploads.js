(function () {
    'use strict';

    function setting(panel, name) {
        return panel.querySelector('[data-upload-setting="' + name + '"]');
    }

    function sync(row) {
        var panel = row.querySelector('[data-hmdia-upload-options]');
        var type = row.querySelector('[data-ui-cf-type],[data-sav-contact-field-type]');
        if (!panel || !type) return;
        var active = type.value === 'file';
        var multiple = setting(panel, 'multiple').checked;
        panel.hidden = !active;
        panel.querySelectorAll('input').forEach(function (control) {
            control.disabled = !active || (!multiple && control.dataset.uploadSetting === 'count');
        });
        panel.querySelector('[data-upload-count]').hidden = !multiple;
        setting(panel, 'button').placeholder = multiple ? panel.dataset.multiple : panel.dataset.single;
        var types = Array.from(panel.querySelectorAll('[data-upload-type]:checked'));
        setting(panel, 'types').value = types.map(function (item) { return item.dataset.uploadType; }).join(',');
    }

    function preview(row, container) {
        var panel = row.querySelector('[data-hmdia-upload-options]');
        var control = container.querySelector('.ui-upload-control,.ui-preview-custom-control.is-file');
        if (!panel || !control) return;
        var button = setting(panel, 'button');
        var label = control.querySelector('.ui-upload-button span:last-child, .is-file > span');
        if (label) label.textContent = button.value.trim() || button.placeholder;
        if (setting(panel, 'drop').checked) {
            control.classList.add('hmdia-upload-drop');
            var hint = document.createElement('small');
            hint.className = 'hmdia-upload-hint';
            hint.textContent = panel.dataset.drop;
            control.appendChild(hint);
        }
        if (!setting(panel, 'restrictions').checked) return;
        var types = Array.from(panel.querySelectorAll('[data-upload-type]:checked'), function (box) { return box.nextElementSibling.textContent; });
        var size = Math.min(Math.max(1, parseInt(setting(panel, 'size').value, 10) || 5), 5, Number(panel.dataset.limit) / 1048576);
        var count = Math.min(Math.max(2, parseInt(setting(panel, 'count').value, 10) || 3), 10, Number(panel.dataset.serverCount));
        var help = document.createElement('small');
        help.className = 'ui-custom-file-help';
        help.textContent = types.join(', ') + '. ' + panel.dataset.sizeLabel.replace('%s', String(Math.round(size * 1000) / 1000));
        if (setting(panel, 'multiple').checked && count > 1) help.textContent += ' ' + panel.dataset.countLabel.replace('%s', String(count));
        control.insertAdjacentElement('afterend', help);
    }

    // Update before the builders collect their inputs, including dynamically inserted rows.
    function updateOptions(event) {
        var input = event.target;
        if (!input.matches('[data-upload-type],[data-upload-setting],[data-ui-cf-type],[data-sav-contact-field-type]')) return;
        if (input.matches('[data-upload-type]') && !input.checked && !input.closest('[data-hmdia-upload-options]').querySelector('[data-upload-type]:checked')) {
            input.checked = true;
        }
        var row = input.closest('[data-ui-custom-field-row],[data-sav-contact-field-row]');
        if (row) sync(row);
    }
    document.addEventListener('input', updateOptions, true);
    document.addEventListener('change', updateOptions, true);

    function select(input, files) {
        if (input.disabled) return;
        if (!files.length) {
            input.value = '';
        } else {
            var transfer = new DataTransfer();
            files.forEach(function (file) { transfer.items.add(file); });
            input.files = transfer.files;
        }
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function updateFiles(input) {
        var root = input.closest('[data-ui-file-upload][data-upload-types]');
        if (!root) return;
        var files = Array.from(input.files || []);
        var allowed = root.dataset.uploadTypes.split(',');
        var invalid = files.length > Number(root.dataset.uploadCountLimit) || files.some(function (file) {
            return file.size > Number(root.dataset.uploadSize) || allowed.indexOf(file.name.slice(file.name.lastIndexOf('.')).toLowerCase()) === -1;
        });
        input.setCustomValidity(invalid ? root.dataset.uploadError : '');
        var details = root.parentNode.querySelector('.hmdia-upload-details');
        if (!details) return;
        var previous = root.querySelector('.hmdia-upload-remove');
        if (previous) previous.remove();
        details.textContent = '';
        var inline = files.length === 1 && root.dataset.uploadPreview !== '1';
        details.hidden = !files.length || inline;
        files.forEach(function (file, index) {
            var item = document.createElement('div');
            if (!invalid && root.dataset.uploadPreview === '1' && /^image\/(png|jpeg|webp)$/.test(file.type) && window.URL && URL.createObjectURL) {
                var image = document.createElement('img');
                image.alt = '';
                image.width = image.height = 42;
                image.onload = image.onerror = function () { URL.revokeObjectURL(image.src); };
                image.src = URL.createObjectURL(file);
                item.appendChild(image);
            }
            if (files.length > 1 || root.dataset.uploadPreview === '1') {
                var filename = document.createElement('span');
                filename.textContent = file.name + ' (' + Math.max(1, Math.ceil(file.size / 1024)) + ' KB)';
                item.appendChild(filename);
            }
            if (files.length === 1 || typeof DataTransfer === 'function') {
                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'hmdia-upload-remove';
                remove.textContent = '×';
                remove.setAttribute('aria-label', root.dataset.remove.replace('%s', function () { return file.name; }));
                remove.addEventListener('click', function () {
                    select(input, files.filter(function (_, i) { return i !== index; }));
                    root.querySelector('[data-ui-file-trigger]').focus();
                });
                (inline ? root : item).appendChild(remove);
            }
            if (item.childNodes.length) details.appendChild(item);
        });
        if (invalid) input.reportValidity();
    }

    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-ui-file-input]')) updateFiles(event.target);
    }, true);

    document.addEventListener('reset', function (event) {
        var form = event.target;
        window.setTimeout(function () {
            if (event.defaultPrevented) return;
            form.querySelectorAll('[data-upload-types] [data-ui-file-input]').forEach(function (input) {
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
        }, 0);
    }, true);

    ['dragover', 'dragleave', 'drop'].forEach(function (eventName) {
        document.addEventListener(eventName, function (event) {
            var root = event.target.closest('.hmdia-upload-drop[data-ui-file-upload]');
            if (!root || !event.dataTransfer) return;
            event.preventDefault();
            var input = root.querySelector('[data-ui-file-input]');
            if (!input || input.disabled || typeof DataTransfer !== 'function') return;
            root.classList.toggle('is-dragging', eventName === 'dragover');
            if (eventName !== 'drop' || !event.dataTransfer.files || !event.dataTransfer.files.length) return;
            var files = Array.from(event.dataTransfer.files);
            if (files.length > Number(root.dataset.uploadCountLimit)) {
                var previous = input.validity.customError ? input.validationMessage : '';
                input.setCustomValidity(root.dataset.uploadError);
                input.reportValidity();
                input.setCustomValidity(previous);
                return;
            }
            select(input, files);
        });
    });

    function send(form, url, body) {
        var first = form.querySelector('[data-upload-server-count]');
        if (first) {
            // PHP discards excess files before the request reaches WordPress.
            var count = 0;
            body.forEach(function (file) { if (typeof file !== 'string' && file.name) count++; });
            if (count > Number(first.dataset.uploadServerCount)) {
                var result = { success: false, data: { message: first.dataset.uploadExcess } };
                return Promise.resolve({ text: function () { return Promise.resolve(JSON.stringify(result)); } });
            }
        }
        var bars = [];
        form.querySelectorAll('[data-upload-progress="1"] [data-ui-file-input]').forEach(function (input) {
            if (!input.disabled && input.files.length) {
                var bar = input.closest('[data-ui-file-upload]').parentNode.querySelector('.hmdia-upload-progress');
                if (bar) bars.push(bar);
            }
        });
        if (!bars.length || !window.XMLHttpRequest) return null;
        return new Promise(function (resolve, reject) {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', url);
            bars.forEach(function (bar) { bar.hidden = false; bar.value = 0; });
            xhr.upload.onprogress = function (event) {
                bars.forEach(function (bar) {
                    if (event.lengthComputable && event.total) bar.value = Math.round(100 * event.loaded / event.total);
                    else bar.removeAttribute('value');
                });
            };
            function finish() { bars.forEach(function (bar) { bar.hidden = true; }); }
            xhr.onload = function () {
                finish();
                resolve({ text: function () { return Promise.resolve(xhr.responseText); } });
            };
            xhr.onerror = xhr.onabort = xhr.ontimeout = function () { finish(); reject(new Error((window.HMDIA_Registration_Compat || {}).offline || 'Upload failed')); };
            try { xhr.send(body); } catch (error) { finish(); reject(error); }
        });
    }

    window.HMDIAFieldUploads = { sync: sync, preview: preview, send: send };
}());
