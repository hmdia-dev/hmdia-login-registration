(function () {
    'use strict';
    var wording = window.HMDIA_Field_Removal_Text;
    if (!wording) return;
    var allowed = new WeakSet(), pending = null;
    function button(label, name) {
        var node = document.createElement('button');
        node.type = 'button'; node.className = name; node.textContent = label;
        return node;
    }
    document.addEventListener('click', function (event) {
        var trigger = event.target.closest && event.target.closest('[data-ui-cf-remove],[data-sav-contact-row-remove],[data-hfc-remove-field],[data-hfc-remove-layout]');
        if (!trigger || !trigger.closest('.sav-admin-wrap,.hfc-admin-wrap')) return;
        if (allowed.has(trigger)) { allowed.delete(trigger); return; }
        event.preventDefault(); event.stopImmediatePropagation();
        if (trigger.disabled || pending) return;
        var row = trigger.closest('[data-ui-registration-field-row],[data-sav-contact-field-row],[data-hfc-field-row],[data-hfc-layout-block]');
        if (!row) return;
        var summary = row.querySelector('[data-ui-cf-summary],[data-sav-contact-field-summary],[data-hfc-field-summary],[data-hfc-layout-title]');
        var builder = row.closest('[data-ui-registration-fields-builder],[data-sav-contact-builder],[data-hfc-fields-list]') || row.parentElement;
        var previous = row.previousElementSibling, next = row.nextElementSibling;
        var markerSelector = '.hmdia-builder-insert-gap,[data-hmdia-pro-flow-break]';
        while (previous && previous.matches(markerSelector)) previous = previous.previousElementSibling;
        while (next && next.matches(markerSelector)) next = next.nextElementSibling;
        var neighbour = next || previous;
        var focusAfter = neighbour && neighbour.querySelector('[data-ui-cf-toggle],[data-ui-core-toggle],[data-sav-contact-row-toggle],[data-hfc-field-toggle],[data-hfc-layout-edit]');
        var overlay = document.createElement('div'); overlay.className = 'hmdia-field-remove-confirm';
        overlay.setAttribute('data-hmdia-field-remove-confirm', '');
        var shade = document.createElement('div'); shade.className = 'hmdia-field-remove-confirm__backdrop';
        var dialog = document.createElement('section'); dialog.className = 'hmdia-field-remove-confirm__dialog';
        dialog.setAttribute('role', 'alertdialog'); dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-labelledby', 'hmdia-field-remove-title'); dialog.setAttribute('aria-describedby', 'hmdia-field-remove-copy');
        var title = document.createElement('h2'); title.id = 'hmdia-field-remove-title'; title.textContent = wording.title;
        var copy = document.createElement('p'); copy.id = 'hmdia-field-remove-copy';
        copy.textContent = wording.copy.replace('%s', (summary && summary.textContent.trim() || wording.field).slice(0, 120));
        var actions = document.createElement('div'); actions.className = 'hmdia-field-remove-confirm__actions';
        var cancel = button(wording.cancel, 'hmdia-field-remove-confirm__cancel');
        var remove = button(wording.remove, 'hmdia-field-remove-confirm__remove');
        actions.append(cancel, remove); dialog.append(title, copy, actions); overlay.append(shade, dialog);
        document.body.appendChild(overlay);
        var originalOverflow = document.body.style.overflow;
        var inert = Array.from(document.body.children).filter(function (node) { return node !== overlay; }).map(function (node) {
            var previousInert = node.inert; node.inert = true; return [node, previousInert];
        });
        document.body.style.overflow = 'hidden'; pending = overlay;
        function close(confirmed) {
            if (pending !== overlay) return;
            pending = null; document.removeEventListener('keydown', keyboard, true);
            overlay.remove(); inert.forEach(function (item) { item[0].inert = item[1]; });
            document.body.style.overflow = originalOverflow;
            if (confirmed && trigger.isConnected && !trigger.disabled && row.isConnected) {
                allowed.add(trigger); trigger.click(); allowed.delete(trigger);
                var fallback = builder.querySelector('[data-hmdia-builder-insert="end"],[data-ui-add-custom-field],[data-sav-contact-add-field]');
                var target = focusAfter && focusAfter.isConnected ? focusAfter : fallback;
                if (target && target.isConnected) target.focus({preventScroll:true});
            } else if (trigger.isConnected) trigger.focus({preventScroll:true});
        }
        function keyboard(e) {
            if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); close(false); }
            else if (e.key === 'Tab') {
                if (e.shiftKey && (document.activeElement === cancel || !dialog.contains(document.activeElement))) { e.preventDefault(); remove.focus(); }
                else if (!e.shiftKey && (document.activeElement === remove || !dialog.contains(document.activeElement))) { e.preventDefault(); cancel.focus(); }
            }
        }
        document.addEventListener('keydown', keyboard, true);
        cancel.addEventListener('click', function () { close(false); });
        shade.addEventListener('click', function () { close(false); });
        remove.addEventListener('click', function () { close(true); });
        cancel.focus({preventScroll:true});
    }, true);
}());
