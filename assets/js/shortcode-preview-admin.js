(function () {
    'use strict';

    function ready() {
        var strings = window.HMDIA_Shortcode_Preview;
        var form = document.querySelector('.sav-settings-form');
        if (!form || !strings || !strings.ajax || !strings.nonce) return;

        var allowed = ['hmdia_register', 'hmdia_login', 'hmdia_auth', 'hmdia_contact_form', 'hmdia_reset_password',
            'hmdia_account', 'hmdia_account_profile', 'hmdia_account_password', 'hmdia_account_security',
            'hmdia_account_sessions', 'hmdia_logout'];
        var cache = new Map();
        var cacheLifetime = 60000;
        var dialog, frame, status, title, trigger, key, pendingRequest, inertWorkspace;
        var securityButton = form.querySelector('[data-hmdia-security-preview]');
        var device = 'desktop';
        var sequence = 0;
        var warmup = 0;
        var oldOverflow = '';

        function element(tag, className, text) {
            var node = document.createElement(tag);
            if (className) node.className = className;
            if (text) node.textContent = text;
            return node;
        }

        function cancelRequest() {
            if (pendingRequest && pendingRequest.controller) pendingRequest.controller.abort();
            pendingRequest = null;
        }

        function fetchPreview(shortcode, securityDraft) {
            var draft = securityDraft ? JSON.stringify(securityDraft) : '';
            var cacheKey = draft ? shortcode + ':' + draft : shortcode;
            var cached = cache.get(cacheKey);
            if (cached && Date.now() < cached.expires) return Promise.resolve(cached.html);
            if (pendingRequest && pendingRequest.cacheKey === cacheKey) return pendingRequest.promise;

            cancelRequest();
            cache.delete(cacheKey);
            var controller = typeof AbortController === 'function' ? new AbortController() : null;
            var request = { cacheKey: cacheKey, controller: controller };
            pendingRequest = request;
            var body = new URLSearchParams();
            body.append('action', 'hmdia_registration_shortcode_preview');
            body.append('nonce', strings.nonce);
            body.append('shortcode', shortcode);
            body.append('device', 'desktop');
            if (draft) body.append('security_preview', draft);
            var options = {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString()
            };
            if (controller) options.signal = controller.signal;
            var timeout;
            var deadline = new Promise(function (resolve, reject) {
                timeout = window.setTimeout(function () {
                    if (controller) controller.abort();
                    reject(new Error(strings.error));
                }, 20000);
            });
            var html = fetch(strings.ajax, options).then(function (response) {
                return response.json().then(function (result) {
                    if (!response.ok || !result || !result.success || !result.data || typeof result.data.html !== 'string') {
                        throw new Error(result && result.data && result.data.message || strings.error);
                    }
                    return result.data.html;
                });
            });
            request.promise = Promise.race([html, deadline]).then(function (content) {
                if (pendingRequest === request) {
                    if (cache.size >= 6) cache.delete(cache.keys().next().value);
                    cache.set(cacheKey, { html: content, expires: Date.now() + cacheLifetime });
                }
                return content;
            }).finally(function () {
                window.clearTimeout(timeout);
                if (pendingRequest === request) pendingRequest = null;
            });
            return request.promise;
        }

        function clearWarmup() {
            window.clearTimeout(warmup);
        }

        function planWarmup(shortcode, security, delay) {
            if (dialog && !dialog.hidden) return;
            clearWarmup();
            warmup = window.setTimeout(function () {
                if (document.hidden || (dialog && !dialog.hidden)) return;
                if (security && (!twoFactorToggle.checked || !securityButton.getClientRects().length)) return;
                fetchPreview(shortcode, security ? securityDraft() : null).catch(function () {});
            }, delay === undefined ? 90 : delay);
        }

        function close() {
            if (!dialog || dialog.hidden) return;
            sequence++;
            clearWarmup();
            cancelRequest();
            dialog.hidden = true;
            frame.srcdoc = '';
            document.body.style.overflow = oldOverflow;
            if (inertWorkspace) {
                inertWorkspace.inert = false;
                inertWorkspace = null;
            }
            if (trigger && trigger.isConnected) {
                trigger.setAttribute('aria-expanded', 'false');
                trigger.focus();
                clearWarmup();
            }
        }

        function sendDevice() {
            frame.contentWindow.postMessage({ type: 'hmdia-shortcode-preview-device', device: device }, '*');
        }

        function updateDevice(value) {
            device = value;
            dialog.setAttribute('data-device', value);
            dialog.querySelectorAll('[data-hmdia-shortcode-device]').forEach(function (button) {
                button.setAttribute('aria-pressed', String(button.getAttribute('data-hmdia-shortcode-device') === value));
            });
            if (status.hidden) sendDevice();
        }

        function makeDialog() {
            dialog = element('div', 'hmdia-shortcode-preview-overlay');
            dialog.hidden = true;
            var box = element('section', 'hmdia-shortcode-preview-dialog');
            box.setAttribute('role', 'dialog');
            box.setAttribute('aria-modal', 'true');
            box.setAttribute('aria-labelledby', 'hmdia-shortcode-preview-title');
            var toolbar = element('div', 'hmdia-shortcode-preview-toolbar');
            title = element('h2', '', strings.preview);
            title.id = 'hmdia-shortcode-preview-title';
            toolbar.appendChild(title);
            var devices = element('div', 'sav-preview-device-toggle hmdia-shortcode-preview-devices');
            devices.setAttribute('role', 'group');
            devices.setAttribute('aria-label', strings.device);
            [['desktop', 'desktop'], ['mobile', 'smartphone']].forEach(function (option) {
                var value = option[0];
                var label = strings[value] || value;
                var button = element('button', 'hmdia-shortcode-preview-device');
                var icon = element('span', 'dashicons dashicons-' + option[1]);
                icon.setAttribute('aria-hidden', 'true');
                button.appendChild(icon);
                button.type = 'button';
                button.title = label;
                button.setAttribute('aria-label', label);
                button.setAttribute('data-hmdia-shortcode-device', value);
                button.addEventListener('click', function () {
                    if (value !== device) updateDevice(value);
                });
                devices.appendChild(button);
            });
            toolbar.appendChild(devices);
            var exit = element('button', 'hmdia-shortcode-preview-close', '×');
            exit.type = 'button';
            exit.setAttribute('aria-label', strings.close);
            exit.addEventListener('click', close);
            toolbar.appendChild(exit);

            var body = element('div', 'hmdia-shortcode-preview-body');
            status = element('p', 'hmdia-shortcode-preview-status');
            status.setAttribute('role', 'status');
            body.appendChild(status);
            frame = element('iframe', 'hmdia-shortcode-preview-frame');
            frame.setAttribute('sandbox', 'allow-scripts');
            frame.setAttribute('referrerpolicy', 'no-referrer');
            frame.title = strings.preview;
            body.appendChild(frame);
            box.appendChild(toolbar);
            box.appendChild(body);
            dialog.appendChild(box);
            document.body.appendChild(dialog);
            dialog.addEventListener('pointerdown', function (event) {
                if (event.target === dialog) close();
            });
            dialog.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    close();
                } else if (event.key === 'Tab') {
                    var controls = box.querySelectorAll('button:not(:disabled),iframe');
                    var first = controls[0], last = controls[controls.length - 1];
                    if (event.shiftKey && document.activeElement === first) {
                        event.preventDefault();
                        last.focus();
                    } else if (!event.shiftKey && document.activeElement === last) {
                        event.preventDefault();
                        first.focus();
                    }
                }
            });
        }

        function checkbox(name) {
            return form.querySelector('input[type="checkbox"][name="' + name + '"]');
        }

        function securityDraft() {
            var settings = {};
            ['totp', 'email', 'sms', 'passkey'].forEach(function (method) {
                var field = checkbox('sav[two_factor_' + method + '_enabled]');
                settings[method] = Boolean(field && field.checked);
            });
            var signin = checkbox('hmdia_general_addons[passkey_login][enabled]');
            if (signin) settings.signin = signin.checked;
            var policy = form.querySelector('[data-sav-two-factor-policy]');
            settings.required = Boolean(policy && policy.value === 'required' &&
                form.querySelector('[name="sav[two_factor_required_roles][]"]:checked'));
            return settings;
        }

        function load() {
            var opening = ++sequence;
            var security = trigger === securityButton;
            frame.srcdoc = '';
            frame.style.removeProperty('--sav-shortcode-preview-height');
            dialog.style.removeProperty('--sav-shortcode-preview-width');
            dialog.toggleAttribute('data-account-preview', key === 'hmdia_account');
            dialog.toggleAttribute('data-account-security-preview', security);
            status.hidden = false;
            status.textContent = strings.loading;
            updateDevice('desktop');
            fetchPreview(key, security ? securityDraft() : null).then(function (html) {
                if (opening !== sequence || dialog.hidden) return;
                frame.srcdoc = html;
                status.hidden = true;
            }).catch(function (error) {
                if (opening !== sequence || dialog.hidden) return;
                status.textContent = error.name === 'AbortError' ? strings.error : (error.message || strings.error);
            });
        }

        function open(button, shortcode, heading) {
            if (dialog && !dialog.hidden) return;
            clearWarmup();
            if (!dialog) makeDialog();
            trigger = button;
            button.setAttribute('aria-expanded', 'true');
            key = shortcode;
            title.textContent = heading + ' — ' + strings.preview;
            oldOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            dialog.hidden = false;
            dialog.querySelector('[data-hmdia-shortcode-device]').focus();
            var workspace = document.getElementById('wpwrap');
            if (workspace && !workspace.inert) {
                workspace.inert = true;
                inertWorkspace = workspace;
            }
            load();
        }

        var twoFactorToggle = checkbox('sav[two_factor_enabled]');
        if (securityButton && twoFactorToggle) {
            var syncSecurityButton = function () { securityButton.hidden = !twoFactorToggle.checked; };
            syncSecurityButton();
            twoFactorToggle.addEventListener('change', syncSecurityButton);
            document.addEventListener('sav:settings-saved', syncSecurityButton);
            var panel = securityButton.closest('[data-general-settings-panel="authentication"]');
            if (panel) {
                // Prepare one read-only preview when Authentication comes into view.
                if (typeof IntersectionObserver === 'function') {
                    var observer = new IntersectionObserver(function (entries) {
                        if (entries[0].isIntersecting) planWarmup('hmdia_account', true);
                    });
                    observer.observe(panel);
                } else {
                    planWarmup('hmdia_account', true);
                }
                panel.addEventListener('change', function (event) {
                    if (event.target.matches('[name^="sav[two_factor_"],[name="hmdia_general_addons[passkey_login][enabled]"]')) {
                        // Read all related controls once the settings UI has finished updating them.
                        planWarmup('hmdia_account', true, 180);
                    }
                });
            }
            securityButton.addEventListener('pointerenter', function () { planWarmup('hmdia_account', true, 0); });
            securityButton.addEventListener('focus', function () { planWarmup('hmdia_account', true, 0); });
            securityButton.addEventListener('click', function () {
                if (twoFactorToggle.checked) open(securityButton, 'hmdia_account', securityButton.getAttribute('data-hmdia-security-preview'));
            });
        }

        form.querySelectorAll('.sav-shortcode-card .sav-shortcode').forEach(function (wrap) {
            var code = wrap.querySelector('code');
            var match = code && code.textContent.trim().match(/^\[([a-z_]+)\]$/);
            if (!match || allowed.indexOf(match[1]) === -1) return;
            var shortcode = match[1];
            var button = element('button', 'button hmdia-shortcode-preview-button', strings.preview);
            button.type = 'button';
            button.setAttribute('data-hmdia-shortcode-preview', shortcode);
            button.setAttribute('aria-expanded', 'false');
            button.setAttribute('aria-haspopup', 'dialog');
            button.addEventListener('pointerenter', function (event) {
                if (event.pointerType !== 'touch') planWarmup(shortcode);
            });
            button.addEventListener('pointerleave', clearWarmup);
            button.addEventListener('focus', function () { planWarmup(shortcode); });
            button.addEventListener('blur', clearWarmup);
            button.addEventListener('click', function () {
                open(button, shortcode, wrap.closest('article').querySelector('h2 span').textContent);
            });
            wrap.appendChild(button);
        });

        window.addEventListener('message', function (event) {
            if (!dialog || dialog.hidden || event.source !== frame.contentWindow || !event.data) return;
            var data = event.data;
            if (data.type === 'hmdia-shortcode-preview-escape') {
                close();
            } else if (data.type === 'hmdia-shortcode-preview-size' && status.hidden) {
                // A width can change while the first document is still loading.
                if (data.device !== device) {
                    sendDevice();
                    return;
                }
                if (Number.isFinite(data.height) && data.height > 0 && data.height <= 100000) {
                    frame.style.setProperty('--sav-shortcode-preview-height', Math.ceil(data.height) + 'px');
                }
                if (key !== 'hmdia_account' && Number.isFinite(data.width) && data.width > 0 && data.width <= 1600) {
                    dialog.style.setProperty('--sav-shortcode-preview-width', 'calc(' + Math.ceil(data.width) + 'px + 2 * (var(--hmdia-preview-padding) + var(--hmdia-preview-popup-border-width)))');
                }
            } else if (data.type === 'hmdia-shortcode-preview-focus') {
                var buttons = dialog.querySelectorAll('.hmdia-shortcode-preview-toolbar button');
                if (buttons.length) buttons[data.backward === true ? buttons.length - 1 : 0].focus();
            }
        });
        document.addEventListener('focusin', function (event) {
            if (dialog && !dialog.hidden && !dialog.contains(event.target)) dialog.querySelector('[data-hmdia-shortcode-device]').focus();
        });
        document.addEventListener('sav:settings-saved', function () {
            cache.clear();
            clearWarmup();
            cancelRequest();
            if (dialog && !dialog.hidden) load();
        });
        window.addEventListener('pagehide', function () {
            cache.clear();
            clearWarmup();
            close();
            cancelRequest();
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
    else ready();
}());
