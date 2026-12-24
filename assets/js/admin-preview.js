/* Standalone, read-only form/account preview behavior. No credentials are sent. */
(function () {
    'use strict';
    function initProfileImageHelp(scope) {
        var entries = [];
        var active = null;
        function closeHelp(restoreFocus) {
            if (!active) return;
            var entry = active;
            active = null;
            entry.popup.hidden = true;
            entry.toggle.setAttribute('aria-expanded', 'false');
            if (restoreFocus && entry.toggle.isConnected) entry.toggle.focus();
        }
        function positionHelp() {
            if (!active) return;
            if (!active.toggle.isConnected || !active.toggle.getClientRects().length) {
                closeHelp(false);
                return;
            }
            var popup = active.popup;
            var anchor = active.toggle.getBoundingClientRect();
            var viewport = window.visualViewport;
            var leftEdge = viewport ? viewport.offsetLeft : 0;
            var topEdge = viewport ? viewport.offsetTop : 0;
            var width = viewport ? viewport.width : document.documentElement.clientWidth;
            var height = viewport ? viewport.height : window.innerHeight;
            var padding = 12;
            popup.style.width = Math.max(1, Math.min(360, width - padding * 2)) + 'px';
            popup.style.maxHeight = Math.max(1, height - padding * 2) + 'px';
            var bounds = popup.getBoundingClientRect();
            var preferredLeft = popup.dir === 'rtl' ? anchor.right - bounds.width : anchor.left;
            var left = Math.min(Math.max(leftEdge + padding, preferredLeft), leftEdge + width - bounds.width - padding);
            var top = anchor.bottom + 8;
            if (top + bounds.height > topEdge + height - padding) top = anchor.top - bounds.height - 8;
            top = Math.min(Math.max(topEdge + padding, top), topEdge + height - bounds.height - padding);
            popup.style.left = Math.round(left) + 'px';
            popup.style.top = Math.round(top) + 'px';
        }
        scope.querySelectorAll('[data-ui-account-image-help]').forEach(function (toggle, index) {
            var wrapper = toggle.closest('.ui-account-avatar-label-row');
            var popup = wrapper && wrapper.querySelector('[data-ui-account-image-help-popover]');
            if (!popup) return;
            var id = 'hmdia-account-image-help-live-' + index;
            while (document.getElementById(id)) id += '-next';
            popup.id = id;
            popup.dir = window.getComputedStyle(toggle).direction === 'rtl' ? 'rtl' : 'ltr';
            var title = popup.querySelector('strong');
            var copy = popup.querySelector('span');
            if (title) {
                title.id = id + '-title';
                popup.setAttribute('aria-labelledby', title.id);
            }
            if (copy) {
                copy.id = id + '-text';
                var controls = wrapper.closest('.ui-account-avatar-controls');
                var input = controls && controls.querySelector('.ui-account-avatar-file');
                if (input) input.setAttribute('aria-describedby', copy.id);
                toggle.setAttribute('aria-describedby', copy.id);
            }
            toggle.setAttribute('aria-controls', popup.id);
            toggle.setAttribute('aria-expanded', 'false');
            popup.hidden = true;
            document.body.appendChild(popup);
            var entry = { toggle: toggle, popup: popup };
            entries.push(entry);
            toggle.addEventListener('click', function (event) {
                event.preventDefault();
                var opening = active !== entry;
                closeHelp(false);
                if (!opening) return;
                active = entry;
                popup.hidden = false;
                toggle.setAttribute('aria-expanded', 'true');
                toggle.focus({ preventScroll: true });
                positionHelp();
            });
        });
        if (!entries.length) return;
        document.addEventListener('pointerdown', function (event) {
            if (active && !active.toggle.contains(event.target) && !active.popup.contains(event.target)) closeHelp(false);
        });
        document.addEventListener('focusin', function (event) {
            if (active && !active.toggle.contains(event.target) && !active.popup.contains(event.target)) closeHelp(false);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && active) {
                event.preventDefault();
                closeHelp(true);
            }
        });
        document.addEventListener('scroll', positionHelp, true);
        window.addEventListener('resize', positionHelp);
        window.addEventListener('pagehide', function () { closeHelp(false); });
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', positionHelp);
            window.visualViewport.addEventListener('scroll', positionHelp);
        }
        if (window.MutationObserver) {
            var observer = new MutationObserver(function () {
                entries = entries.filter(function (entry) {
                    if (entry.toggle.isConnected) return true;
                    if (active === entry) closeHelp(false);
                    entry.popup.remove();
                    return false;
                });
                if (!entries.length) observer.disconnect();
                positionHelp();
            });
            observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden'] });
        }
    }
    var prefix = document.body.getAttribute('data-hmdia-preview-prefix');
    if (['reg', 'login', 'reset', 'contact', 'account', 'popup'].indexOf(prefix) === -1) {
        return;
    }
    var account = prefix === 'account';
    var root = account ? document.querySelector('[data-ui-account-preview]') : null;
    var canvas = document.querySelector('body:not([data-hmdia-shortcode-preview]) > main[data-hmdia-preview-canvas]');
    var lastHeight = 0;
    var lastNativeWidth = 0;
    var framePending = false;

    function preferredWidth() {
        var selector = account ? '[data-ui-account-preview]' : (prefix === 'contact' ? '[data-ui-contact-root]' : 'main .ui-wrap');
        var property = account ? '--ui-account-max-width' : (prefix === 'contact' ? '--ui-contact-width' : '--ui-max');
        var width = 0;
        document.querySelectorAll(selector).forEach(function (element) {
            var value = window.getComputedStyle(element).getPropertyValue(property).trim();
            if (/^\d+(?:\.\d+)?px$/.test(value)) width = Math.max(width, parseFloat(value));
        });
        // Base the fit on the configured width. Reading the already fitted
        // element would make the parent shrink the preview on every resize.
        if (!width) return 0;
        var viewport = prefix === 'popup' ? document.querySelector('main .ui-woo-popup') : document.body;
        if (!viewport) return width;
        var style = window.getComputedStyle(viewport);
        return width + (parseFloat(style.paddingLeft) || 0) + (parseFloat(style.paddingRight) || 0);
    }

    function sendHeight() {
        framePending = false;
        var content = canvas || (account ? (root || document.querySelector('main')) : document.querySelector(prefix === 'popup' ? 'main .ui-woo-popup' : 'main .ui-wrap'));
        var height = 0;
        if (content) {
            var bounds = content.getBoundingClientRect();
            var style = window.getComputedStyle(content);
            height = bounds.height + (parseFloat(style.marginTop) || 0) + (parseFloat(style.marginBottom) || 0);
            if (account) {
                var bodyStyle = window.getComputedStyle(document.body);
                height += (parseFloat(bodyStyle.paddingTop) || 0) + (parseFloat(bodyStyle.paddingBottom) || 0);
            }
        }
        if (!height) {
            height = Math.max(document.documentElement.scrollHeight, document.body.scrollHeight);
        }
        height = Math.min(100000, Math.max(1, Math.ceil(height)));
        var nativeWidth = preferredWidth();
        if (height === lastHeight && nativeWidth === lastNativeWidth) {
            return;
        }
        lastHeight = height;
        lastNativeWidth = nativeWidth;
        var message = { type: account ? 'savAccountPreviewHeight' : 'savFormPreviewHeight', height: height, nativeWidth: nativeWidth };
        if (!account) {
            message.prefix = prefix;
        }
        // srcdoc is sandboxed with an opaque origin. The parent validates source;
        // this message contains layout geometry only, never account/request data.
        window.parent.postMessage(message, '*');
    }

    function queueHeight() {
        if (!framePending) {
            framePending = true;
            window.requestAnimationFrame(sendHeight);
        }
    }

    if (canvas) {
        window.addEventListener('message', function (event) {
            var data = event.data;
            if (event.source !== window.parent || !data || data.type !== 'savPreviewCanvasInset' ||
                !Number.isFinite(data.inset) || data.inset < 0 || data.inset > 100) {
                return;
            }
            canvas.style.setProperty('--hmdia-preview-inset', data.inset + 'px');
            queueHeight();
        });
    }

    if (prefix === 'reg' || prefix === 'popup') {
        window.addEventListener('message', function (event) {
            var data = event.data;
            if (event.source !== window.parent || !data || data.type !== 'savFormPreviewDevice' ||
                (data.device !== 'desktop' && data.device !== 'mobile')) {
                return;
            }
            document.body.setAttribute('data-hmdia-preview-device', data.device);
            queueHeight();
        });
    }

    // Match the public form's initial presentation without loading any sign-in
    // handler into the read-only preview document.
    document.querySelectorAll('[data-ui-alternate-methods-display]').forEach(function (switcher) {
        var loginRoot = switcher.closest('[data-ui-root]');
        var selectedMethod = loginRoot ? loginRoot.querySelector('[data-ui-form="login"] [data-ui-auth-method]') : null;
        if (selectedMethod) {
            switcher.querySelectorAll('[data-ui-auth-method-value]').forEach(function (button) {
                button.hidden = button.getAttribute('data-ui-auth-method-value') === selectedMethod.value;
            });
        }
    });

    if (root) {
        initProfileImageHelp(root);
        function activateAccountTab(key) {
            var tabs = root.querySelectorAll('[data-ui-account-preview-tab]');
            var exists = Array.prototype.some.call(tabs, function (button) {
                return button.getAttribute('data-ui-account-preview-tab') === key;
            });
            if (!exists) return;
            tabs.forEach(function (button) {
                var selected = button.getAttribute('data-ui-account-preview-tab') === key;
                button.classList.toggle('active', selected);
                if (selected) button.setAttribute('aria-current', 'true');
                else button.removeAttribute('aria-current');
            });
            root.querySelectorAll('[data-ui-account-preview-panel]').forEach(function (panel) {
                var selected = panel.getAttribute('data-ui-account-preview-panel') === key;
                panel.classList.toggle('active', selected);
                panel.hidden = !selected;
            });
            queueHeight();
        }
        window.addEventListener('message', function (event) {
            if (event.source === window.parent && event.data && event.data.type === 'savAccountPreviewTab' && typeof event.data.tab === 'string') {
                activateAccountTab(event.data.tab);
            }
        });
        root.addEventListener('click', function (event) {
            var target = event.target instanceof Element ? event.target : null;
            var toggle = target && target.closest('[data-ui-account-password-toggle]');
            if (toggle && root.contains(toggle)) {
                event.preventDefault();
                var input = toggle.parentNode.querySelector('input');
                var visible = toggle.getAttribute('aria-pressed') !== 'true';
                if (input) {
                    input.type = visible ? 'text' : 'password';
                }
                toggle.setAttribute('aria-pressed', visible ? 'true' : 'false');
                var label = toggle.getAttribute(visible ? 'data-ui-hide-label' : 'data-ui-show-label');
                if (label) {
                    toggle.setAttribute('aria-label', label);
                    toggle.setAttribute('title', label);
                }
                return;
            }
            var tab = target && target.closest('[data-ui-account-preview-tab]');
            if (!tab || !root.contains(tab)) {
                return;
            }
            event.preventDefault();
            var key = tab.getAttribute('data-ui-account-preview-tab');
            activateAccountTab(key);
            window.parent.postMessage({ type: 'savAccountPreviewTabSelected', tab: key }, '*');
        });
    }
    window.addEventListener('load', queueHeight);
    window.addEventListener('resize', queueHeight);
    if (window.ResizeObserver) {
        var observed = canvas || root || document.querySelector(prefix === 'popup' ? 'main .ui-woo-popup' : 'main .ui-wrap') || document.querySelector('main') || document.documentElement;
        new ResizeObserver(queueHeight).observe(observed);
    }
    queueHeight();
    window.setTimeout(queueHeight, 60);
    window.setTimeout(queueHeight, 250);
}());

