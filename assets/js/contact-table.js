(function () {
    'use strict';

    var labels = window.HMDIA_Contact_Table_Settings;
    var tableSelector = '[data-ui-contact-table]';
    var cellSelector = '[data-ui-contact-table-cell]';

    function readList(editor, selector) {
        try {
            return JSON.parse(editor.querySelector(selector).value);
        } catch (error) {
            return [];
        }
    }

    function bindRows(editor) {
        var mode = editor.querySelector('[data-sav-contact-table-row-mode]');
        var settings = editor.querySelector('[data-sav-contact-table-rows-editor]');
        var payload = settings.querySelector('[data-sav-contact-table-rows]');
        var list = settings.querySelector('[data-sav-contact-table-row-list]');
        var add = settings.querySelector('[data-sav-contact-table-add-row]');
        var template = settings.querySelector('[data-sav-contact-table-editor-row-template]');

        function appendRow(value) {
            var item = template.content.firstElementChild.cloneNode(true);
            item.querySelector('[data-table-row-label]').value = value;
            return list.appendChild(item);
        }

        function update() {
            var rows = Array.from(list.children);
            add.disabled = rows.length >= labels.maxRows;
            payload.value = JSON.stringify(rows.map(function (item, index) {
                var input = item.querySelector('[data-table-row-label]');
                input.placeholder = labels.row.replace('%s', String(index + 1));
                item.querySelector('[data-table-row-up]').disabled = index === 0;
                item.querySelector('[data-table-row-down]').disabled = index === rows.length - 1;
                item.querySelector('[data-table-row-remove]').disabled = rows.length === 1;
                return input.value.trim();
            }));
        }

        function syncMode() {
            settings.hidden = mode.value !== 'fixed';
            if (!settings.hidden && !list.children.length) appendRow('');
            update();
        }

        readList(editor, '[data-sav-contact-table-rows]').forEach(appendRow);
        syncMode();
        mode.addEventListener('change', syncMode);
        list.addEventListener('input', update);
        settings.addEventListener('click', function (event) {
            var button = event.target.closest('button');
            if (!button || button.disabled) return;
            var item = button.closest('.sav-contact-table-editor-row');
            var focus;
            if (button === add) {
                focus = appendRow('');
            } else if (item && button.hasAttribute('data-table-row-remove')) {
                focus = item.nextElementSibling || item.previousElementSibling;
                item.remove();
            } else if (item && button.hasAttribute('data-table-row-up')) {
                list.insertBefore(item, item.previousElementSibling);
                focus = item;
            } else if (item && button.hasAttribute('data-table-row-down')) {
                list.insertBefore(item.nextElementSibling, item);
                focus = item;
            }
            if (!focus) return;
            update();
            focus.querySelector('[data-table-row-label]').focus();
            payload.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }

    function bindEditor(editor) {
        if (!editor || editor.hasAttribute('data-table-ready')) return;
        editor.setAttribute('data-table-ready', '');
        bindRows(editor);
        var payload = editor.querySelector('[data-sav-contact-table-columns]');
        var list = editor.querySelector('[data-sav-contact-table-column-list]');
        var add = editor.querySelector('[data-sav-contact-table-add]');
        var template = editor.querySelector('[data-sav-contact-table-column-template]');

        function appendColumn(column) {
            var item = template.content.firstElementChild.cloneNode(true);
            item.querySelector('[data-table-column-label]').value = column.label || '';
            item.querySelector('[data-table-column-type]').value = column.type || 'text';
            item.querySelector('[data-table-column-options]').value = (column.options || []).join('\n');
            item.querySelector('[data-table-column-placeholder]').value = column.placeholder || '';
            item.querySelector('[data-table-column-required]').checked = !!column.required;
            return list.appendChild(item);
        }

        function update() {
            var fields = Array.from(list.children);
            add.disabled = fields.length >= labels.maxColumns;
            payload.value = JSON.stringify(fields.map(function (item, index) {
                var label = item.querySelector('[data-table-column-label]');
                var type = item.querySelector('[data-table-column-type]').value;
                var options = item.querySelector('[data-table-column-options]');
                label.placeholder = labels.column.replace('%s', String(index + 1));
                options.parentElement.hidden = type !== 'select';
                item.querySelector('[data-table-column-up]').disabled = index === 0;
                item.querySelector('[data-table-column-down]').disabled = index === fields.length - 1;
                item.querySelector('[data-table-column-remove]').disabled = fields.length === 1;
                return {
                    label: label.value.trim(),
                    type: type,
                    options: type === 'select' ? options.value.split(/\r?\n/).map(function (line) { return line.trim(); }).filter(Boolean).slice(0, 20) : [],
                    placeholder: item.querySelector('[data-table-column-placeholder]').value.trim(),
                    required: item.querySelector('[data-table-column-required]').checked ? 1 : 0
                };
            }));
        }

        var existing = readList(editor, '[data-sav-contact-table-columns]');
        (existing.length ? existing : [{}]).forEach(appendColumn);
        update();
        list.addEventListener('input', update);
        list.addEventListener('change', update);
        editor.addEventListener('click', function (event) {
            var button = event.target.closest('button');
            if (!button || button.disabled) return;
            var item = button.closest('.sav-contact-table-column');
            var focus;
            if (button === add) {
                focus = appendColumn({});
            } else if (item && button.hasAttribute('data-table-column-remove')) {
                focus = item.nextElementSibling || item.previousElementSibling;
                item.remove();
            } else if (item && button.hasAttribute('data-table-column-up')) {
                list.insertBefore(item, item.previousElementSibling);
                focus = item;
            } else if (item && button.hasAttribute('data-table-column-down')) {
                list.insertBefore(item.nextElementSibling, item);
                focus = item;
            }
            if (!focus) return;
            update();
            focus.querySelector('[data-table-column-label]').focus();
            payload.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }

    function preview(editor, key, title, description, required) {
        var fixed = editor.querySelector('[data-sav-contact-table-row-mode]').value === 'fixed';
        var group = document.createElement('div');
        group.className = 'ui-contact-field ui-contact-field-table';
        group.dataset.tableRowMode = fixed ? 'fixed' : 'visitor';
        group.setAttribute('role', 'group');
        group.setAttribute('aria-label', title);
        group.setAttribute('data-contact-preview-field', key);
        var label = group.appendChild(document.createElement('span'));
        label.textContent = title;
        if (required) {
            var marker = label.appendChild(document.createElement('i'));
            marker.setAttribute('aria-hidden', 'true');
            marker.textContent = '*';
        }
        if (description) group.appendChild(document.createElement('small')).textContent = description;
        var scroll = group.appendChild(document.createElement('div'));
        scroll.className = 'ui-contact-table-scroll';
        var table = scroll.appendChild(document.createElement('table'));
        var header = table.createTHead().insertRow();
        if (fixed) previewHeading(header, 'col', labels.rowHeading, true);
        var columns = readList(editor, '[data-sav-contact-table-columns]');
        columns.forEach(function (column, index) {
            var heading = previewHeading(header, 'col', column.label || labels.column.replace('%s', String(index + 1)));
            if (column.required) {
                var marker = heading.appendChild(document.createElement('i'));
                marker.setAttribute('aria-hidden', 'true');
                marker.textContent = '*';
            }
        });
        if (!fixed) previewHeading(header, 'col', labels.rowActions, true);
        var body = table.createTBody();
        var rows = fixed ? readList(editor, '[data-sav-contact-table-rows]') : [''];
        rows.forEach(function (value, index) {
            var row = body.insertRow();
            var rowLabel = fixed ? (value || labels.row.replace('%s', String(index + 1))) : '';
            if (fixed) previewHeading(row, 'row', rowLabel);
            columns.forEach(function (column, columnIndex) {
                var name = column.label || labels.column.replace('%s', String(columnIndex + 1));
                previewCell(row.insertCell(), column, name, rowLabel);
            });
            if (!fixed) previewButton(row.insertCell(), '×', labels.removeRow);
        });
        if (!fixed) previewButton(group, labels.addRow);
        return group;
    }

    function previewHeading(row, scope, label, hidden) {
        var heading = row.appendChild(document.createElement('th'));
        heading.scope = scope;
        if (hidden) {
            var text = heading.appendChild(document.createElement('span'));
            text.className = 'screen-reader-text';
            text.textContent = label;
        } else heading.textContent = label;
        return heading;
    }

    function previewCell(cell, column, name, rowLabel) {
        var input;
        if (column.type === 'select') {
            var choiceScope = cell.appendChild(document.createElement('div'));
            choiceScope.className = 'ui-choice-scope';
            choiceScope.setAttribute('data-ui-choice-select', '');
            input = choiceScope.appendChild(document.createElement('select'));
            input.setAttribute('data-ui-contact-multi-native', '');
            input.setAttribute('data-sav-native-select', '');
            var placeholder = column.placeholder || labels.select;
            input.setAttribute('data-placeholder', placeholder);
            [''].concat(column.options).forEach(function (choice) {
                var option = input.appendChild(document.createElement('option'));
                option.value = choice;
                option.textContent = choice || placeholder;
            });
        } else {
            input = cell.appendChild(document.createElement('input'));
            input.placeholder = column.placeholder || '';
        }
        input.disabled = true;
        var accessibleName = rowLabel ? labels.cellName.replace(/%([12])\$s/g, function (token, index) {
            return index === '1' ? name : rowLabel;
        }) : name;
        input.setAttribute('aria-label', accessibleName);
        if (column.required) input.setAttribute('aria-required', 'true');
    }

    function previewButton(parent, text, accessibleName) {
        var button = parent.appendChild(document.createElement('button'));
        button.type = 'button';
        button.disabled = true;
        button.className = 'ui-contact-table-action';
        button.textContent = text;
        if (accessibleName) button.setAttribute('aria-label', accessibleName);
    }

    function syncTable(table) {
        var rows = Array.from(table.querySelector('tbody').rows);
        var value = table.querySelector('[data-ui-contact-table-value]');
        value.value = JSON.stringify({
            schema: table.dataset.schema,
            rows: rows.map(function (row) {
                return Array.from(row.querySelectorAll(cellSelector), function (cell) { return cell.value; });
            })
        });
        if (table.dataset.tableRowMode !== 'fixed') {
            table.querySelector('[data-ui-contact-table-add]').disabled = rows.length >= Number(table.dataset.maxRows);
            rows.forEach(function (row) {
                row.querySelector('[data-ui-contact-table-remove]').disabled = rows.length === 1;
            });
        }
    }

    function syncCell(event) {
        if (!event.target.matches(cellSelector)) return;
        var table = event.target.closest(tableSelector);
        if (table) syncTable(table);
    }

    document.addEventListener('input', syncCell);
    document.addEventListener('change', syncCell);
    document.addEventListener('submit', function (event) {
        event.target.querySelectorAll(tableSelector).forEach(syncTable);
    }, true);
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-ui-contact-table-add],[data-ui-contact-table-remove]');
        var table = button && button.closest(tableSelector);
        if (!table || button.disabled) return;
        var body = table.querySelector('tbody');
        var focus;
        if (button.hasAttribute('data-ui-contact-table-add')) {
            if (body.rows.length >= Number(table.dataset.maxRows)) return;
            var template = table.querySelector('[data-ui-contact-table-row]');
            focus = body.appendChild(template.content.firstElementChild.cloneNode(true));
            window.HMDIA_Contact_Multiselect.init(focus);
        } else if (body.rows.length > 1) {
            var row = button.closest('tr');
            focus = row.nextElementSibling || row.previousElementSibling;
            row.remove();
        }
        syncTable(table);
        if (focus) {
            var first = focus.cells[0];
            (first.querySelector('.ui-contact-multi-trigger') || first.querySelector(cellSelector)).focus();
        }
    });
    // Contact forms reset after a successful AJAX submission.
    document.addEventListener('reset', function (event) {
        event.target.querySelectorAll(tableSelector).forEach(function (table) {
            var body = table.querySelector('tbody');
            if (table.dataset.tableRowMode !== 'fixed') {
                Array.from(body.rows).slice(1).forEach(function (row) { row.remove(); });
            }
            body.querySelectorAll(cellSelector).forEach(function (cell) { cell.value = ''; });
            syncTable(table);
        });
    });

    window.HMDIA_Contact_Table = { bindEditor: bindEditor, preview: preview };
})();
