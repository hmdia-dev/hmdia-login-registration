/* Isolated shortcode previews contain presentation controls only. */
(function () {
    'use strict';
    var root = document.documentElement;
    document.addEventListener('submit', function (event) { event.preventDefault(); event.stopImmediatePropagation(); }, true);
    document.addEventListener('click', function (event) {
        var anchor = event.target.closest && event.target.closest('a');
        if (anchor) { event.preventDefault(); event.stopImmediatePropagation(); }
    }, true);
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') { window.parent.postMessage({ type: 'hmdia-shortcode-preview-escape' }, '*'); }
        if (event.key === 'Tab') {
            var items = Array.from(document.querySelectorAll('button:not(:disabled),[tabindex]:not([tabindex="-1"])')).filter(function (node) { return !node.disabled && node.tabIndex >= 0 && node.getClientRects().length && node.getAttribute('aria-hidden') !== 'true'; });
            var first = items[0], last = items[items.length - 1];
            if (!items.length || (event.shiftKey && (document.activeElement === first || document.activeElement === document.body)) || (!event.shiftKey && document.activeElement === last)) {
                event.preventDefault();
                window.parent.postMessage({ type: 'hmdia-shortcode-preview-focus', backward: event.shiftKey }, '*');
            }
        }
    });
    function ready() {
        var kind = document.body.getAttribute('data-hmdia-shortcode-preview');
        if (!kind) return;
        document.querySelectorAll('form').forEach(function (form) { form.removeAttribute('action'); form.setAttribute('autocomplete', 'off'); });
        document.querySelectorAll('a').forEach(function (anchor) { anchor.removeAttribute('href'); anchor.removeAttribute('target'); anchor.setAttribute('aria-disabled', 'true'); });
        document.querySelectorAll('button,input,select,textarea').forEach(function (control) {
            var presentation = control.matches('[data-hmdia-auth-tab],[data-ui-account-preview-tab],[data-ui-account-mobile-toggle],[data-ui-account-password-toggle],[data-ui-account-image-help]');
            if (!presentation) { control.disabled = true; control.setAttribute('aria-disabled', 'true'); }
        });
        if (['profile', 'password', 'security', 'sessions'].indexOf(kind) !== -1) {
            document.querySelectorAll('.ui-account-header,.ui-account-nav,[data-ui-account-mobile-control]').forEach(function (el) { el.remove(); });
            document.querySelectorAll('[data-ui-account-preview-panel]').forEach(function (panel) { var active = panel.getAttribute('data-ui-account-preview-panel') === kind; panel.hidden = !active; panel.classList.toggle('active', active); });
        } else if (kind === 'logout') {
            var shell = document.querySelector('.ui-account-shell'), logout = shell && shell.querySelector('.ui-account-logout-action');
            if (shell) { var button = logout ? logout.cloneNode(true) : document.createElement('span'); if (!logout) button.textContent = 'Log out'; button.setAttribute('aria-disabled', 'true'); button.setAttribute('role', 'link'); shell.replaceChildren(button); }
        }
        root.setAttribute('data-hmdia-shortcode-preview-ready', '1');
        var content = document.querySelector('main');
        if (!content) return;
        var body = document.body;
        var device = body.getAttribute('data-hmdia-shortcode-device') || 'desktop';
        var lastSize;

        function reportSize() {
            var card = content.querySelector('.ui-wrap, .ui-contact, .ui-account-shell');
            var limit = card && getComputedStyle(card).maxWidth;
            var width = /^\d+(?:\.\d+)?px$/.test(limit || '') ? parseFloat(limit) : 0;
            var height = content.getBoundingClientRect().height;
            var size = device + ':' + width + ':' + height;
            if (size === lastSize) return;
            lastSize = size;
            window.parent.postMessage({
                type: 'hmdia-shortcode-preview-size',
                device: device,
                height: height,
                width: width,
            }, '*');
        }

        window.addEventListener('message', function (event) {
            var message = event.data;
            if (event.source !== window.parent || !message || message.type !== 'hmdia-shortcode-preview-device' ||
                (message.device !== 'desktop' && message.device !== 'mobile') || message.device === device) return;
            var previousDevice = device;
            device = message.device;
            body.setAttribute('data-hmdia-shortcode-device', device);
            if (kind === 'reg') {
                body.setAttribute('data-hmdia-preview-device', device);
            } else if (kind === 'contact') {
                body.classList.remove('sav-contact-preview-device-' + previousDevice);
                body.classList.add('sav-contact-preview-device-' + device);
            } else if (body.getAttribute('data-hmdia-preview-prefix') === 'account') {
                body.classList.remove('ui-account-preview-device-' + previousDevice);
                body.classList.add('ui-account-preview-device-' + device);
                var account = body.querySelector('[data-ui-account-mobile-navigation]');
                if (account) account.dispatchEvent(new Event('hmdia-account-mobile-navigation-change'));
            }
            reportSize();
        });

        window.addEventListener('load', reportSize);
        window.addEventListener('resize', reportSize);
        if (typeof ResizeObserver === 'function') {
            new ResizeObserver(reportSize).observe(content);
        }
        reportSize();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
}());
