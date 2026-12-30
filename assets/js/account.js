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
        document.addEventListener('visibilitychange', function () {
            if (document.hidden && active && active.toggle.closest('[data-ui-account-session]')) closeHelp(false);
        });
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
    function validateAccountOnReturn(roots, config) {
        var sessionSelector = '[data-ui-account-session]:not([data-ui-account-session=""])';
        var panels = Array.from(roots).filter(function (root) {
            return root.matches(sessionSelector) && !root.parentElement.closest(sessionSelector);
        });
        if (!panels.length) return;
        var session = panels[0].getAttribute('data-ui-account-session');
        var status = document.createElement('div');
        status.className = 'ui-account-message hmdia-account-session-status';
        status.hidden = true;
        var notice = document.createElement('span');
        notice.setAttribute('role', 'status');
        var retry = document.createElement('button');
        retry.type = 'button';
        retry.className = 'ui-account-button secondary';
        retry.textContent = config.strings.retry;
        retry.hidden = true;
        status.appendChild(notice);
        status.appendChild(document.createTextNode(' '));
        status.appendChild(retry);
        panels[0].parentNode.insertBefore(status, panels[0]);

        var hiddenAttribute = 'data-ui-account-session-hidden';
        var masked = [];
        var focused = null;
        var pending = null;
        var stopped = false;
        var wasAway = false;
        var needsSessionCheck = false;
        var lastVerifiedAt = Date.now();
        var quickReturnWindow = 60 * 1000;
        var logoutPoll;

        function readLogoutMarker() {
            if (!config.logoutCookieName || navigator.cookieEnabled === false) return null;
            var prefix = config.logoutCookieName + '=';
            try {
                var entry = document.cookie.split(/;\s*/).find(function (cookie) { return cookie.indexOf(prefix) === 0; });
                var marker = entry ? entry.slice(prefix.length) : '';
                return /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(marker) ? marker : '';
            } catch (error) {
                return null;
            }
        }

        function mask(surface) {
            // Restore any inert state set by the Account UI before validation.
            masked.push({ surface: surface, inert: surface.hasAttribute('inert') });
            surface.setAttribute(hiddenAttribute, '');
            surface.setAttribute('inert', '');
        }

        function conceal() {
            if (stopped || masked.length) return;
            var active = document.activeElement;
            var surfaces = panels.concat(Array.from(document.querySelectorAll('[data-ui-account-reauth]')));
            focused = surfaces.some(function (surface) { return surface.contains(active); }) ? active : null;
            surfaces.forEach(mask);
        }

        function reveal() {
            status.hidden = true;
            masked.forEach(function (item) {
                item.surface.removeAttribute(hiddenAttribute);
                if (!item.inert) item.surface.removeAttribute('inert');
            });
            masked = [];
            if (focused && focused.isConnected && document.activeElement === document.body) {
                focused.focus({ preventScroll: true });
            }
            focused = null;
        }

        function pause() {
            wasAway = true;
            conceal();
            status.hidden = true;
            if (pending) {
                if (pending.controller) pending.controller.abort();
                pending = null;
            }
        }

        function replaceAccountPage() {
            if (stopped) return;
            pause();
            stopped = true;
            window.clearInterval(logoutPoll);
            masked.forEach(function (item) { item.surface.remove(); });
            window.location.reload();
        }

        function reloadAfterLogout(marker) {
            if (stopped) return true;
            if (marker === null || marker === config.logoutMarker) return false;
            replaceAccountPage();
            return true;
        }

        function resume() {
            if (stopped || document.hidden) return;
            var marker = readLogoutMarker();
            if (reloadAfterLogout(marker)) return;
            var expired = Date.now() - lastVerifiedAt >= quickReturnWindow;
            var recheck = needsSessionCheck || (wasAway && (marker === null || expired));
            wasAway = false;
            if (recheck) {
                check();
            } else if (masked.length) {
                reveal();
            }
        }

        function check() {
            if (stopped || document.hidden || pending) return;
            if (reloadAfterLogout(readLogoutMarker())) return;
            needsSessionCheck = true;
            conceal();
            status.hidden = false;
            retry.hidden = true;
            notice.textContent = config.strings.sessionChecking;
            var controller = typeof AbortController === 'function' ? new AbortController() : null;
            var request = { controller: controller };
            pending = request;
            var timeout;
            var deadline = new Promise(function (resolve, reject) {
                timeout = window.setTimeout(function () {
                    if (controller) controller.abort();
                    reject(new Error('Session check timed out'));
                }, 6000);
            });
            var body = new URLSearchParams();
            body.append('action', 'hmdia_registration_account_session_status');
            body.append('account_session', session);
            var options = {
                method: 'POST',
                mode: 'same-origin',
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString()
            };
            if (controller) options.signal = controller.signal;
            var responseData = fetch(config.ajaxUrl, options).then(function (response) {
                if (!response.ok) throw new Error('Session check failed');
                return response.json();
            });
            Promise.race([responseData, deadline]).then(function (result) {
                if (pending !== request) return;
                var data = result && result.success && result.data;
                if (!data || typeof data.same_session !== 'boolean') throw new Error('Session check failed');
                if (data.same_session) {
                    if (!reloadAfterLogout(readLogoutMarker())) {
                        lastVerifiedAt = Date.now();
                        needsSessionCheck = false;
                        reveal();
                    }
                    return;
                }
                replaceAccountPage();
            }).catch(function () {
                if (pending !== request) return;
                notice.textContent = config.strings.sessionRetry;
                retry.hidden = false;
            }).finally(function () {
                window.clearTimeout(timeout);
                if (pending === request) pending = null;
            });
        }

        retry.addEventListener('click', check);
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) pause();
            else resume();
        });
        window.addEventListener('blur', function () { wasAway = true; });
        window.addEventListener('focus', resume);
        window.addEventListener('pagehide', function () {
            needsSessionCheck = true;
            pause();
        });
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                needsSessionCheck = true;
                resume();
            }
        });
        window.addEventListener('online', function () { if (needsSessionCheck) check(); });
        // A second window can sign out while this one is still visible.
        if (!reloadAfterLogout(readLogoutMarker()) && config.logoutCookieName) {
            logoutPoll = window.setInterval(function () {
                if (!document.hidden) reloadAfterLogout(readLogoutMarker());
            }, 2000);
        }
        if (document.hidden) pause();
        return function (overlay) {
            if (stopped) return false;
            overlay.setAttribute('data-ui-account-reauth', '');
            if (masked.length) mask(overlay);
            return true;
        };
    }

    document.addEventListener('DOMContentLoaded', function () {
        initProfileImageHelp(document);
        if (!window.HMDIA_Login_Account || !HMDIA_Login_Account.ajaxUrl || !HMDIA_Login_Account.nonce || !window.HMDIA_Registration_Compat || typeof HMDIA_Registration_Compat.formReady !== 'function' || typeof HMDIA_Registration_Compat.appendFormToParams !== 'function') return;
        var roots = document.querySelectorAll('[data-ui-account]');
        if (!roots.length) return;
        var trackReauthOverlay = validateAccountOnReturn(roots, HMDIA_Login_Account);
        function message(el, text, ok) {
            if (!el) return;
            el.textContent = text || '';
            el.hidden = !text;
            el.classList.toggle('is-success', !!ok);
            el.classList.toggle('is-error', !ok && !!text);
        }
        function rawRequest(action, form, extra) {
            var body = new URLSearchParams();
            body.append('action', action);
            body.append('nonce', HMDIA_Login_Account.nonce);
            if (form && window.HMDIA_Registration_Compat && typeof HMDIA_Registration_Compat.appendFormToParams === 'function') HMDIA_Registration_Compat.appendFormToParams(form, body);
            if (extra) Object.keys(extra).forEach(function (key) {
                if (extra[key] !== undefined && extra[key] !== null) body.append(key, String(extra[key]));
            });
            return HMDIA_Registration_Compat.request(HMDIA_Login_Account.ajaxUrl, {
                method: 'POST', credentials: 'same-origin', headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                }, body: body.toString()
            }).then(function (r) {
                return r.json();
            });
        }
        var recentAuthPromise = null;
        function ensureRecentAuth() {
            if (recentAuthPromise) return recentAuthPromise;
            recentAuthPromise = rawRequest('hmdia_registration_sensitive_auth_begin').then(function (begin) {
                if (!begin || !begin.success) throw new Error(begin && begin.data && begin.data.message ? begin.data.message: HMDIA_Login_Account.strings.generic);
                return new Promise(function (resolve, reject) {
                    var data = begin.data || {
                    }, method = data.method || 'password';
                    var overlay = document.createElement('div');
                    overlay.className = 'ui-reauth-overlay';
                    overlay.setAttribute('data-hmdia-form-design', '');
                    var paletteSource = document.activeElement && document.activeElement.closest ? document.activeElement.closest('[data-ui-account]') : null;
                    paletteSource = paletteSource || roots[0];
                    if (paletteSource && window.getComputedStyle) {
                        var palette = window.getComputedStyle(paletteSource);
                        var primaryColor = palette.getPropertyValue('--ui-account-primary').trim() || palette.getPropertyValue('--ui-primary').trim();
                        if (primaryColor) overlay.style.setProperty('--ui-primary', primaryColor);
                    }
                    var dialog = document.createElement('div');
                    dialog.className = 'ui-reauth-dialog';
                    dialog.setAttribute('role', 'dialog');
                    dialog.setAttribute('aria-modal', 'true');
                    dialog.setAttribute('aria-label', HMDIA_Login_Account.strings.reauthTitle || 'Confirm your identity');
                    var title = document.createElement('h3');
                    title.textContent = HMDIA_Login_Account.strings.reauthTitle || 'Confirm your identity';
                    var intro = document.createElement('p');
                    intro.className = 'ui-reauth-copy';
                    intro.textContent = data.message || '';
                    var label = document.createElement('label');
                    label.className = 'ui-reauth-field';
                    var labelText = document.createElement('span');
                    labelText.textContent = method === 'password' ?(HMDIA_Login_Account.strings.reauthPassword || 'Current password'):(HMDIA_Login_Account.strings.reauthCode || 'Verification code');
                    var input = document.createElement('input');
                    input.type = method === 'password' ? 'password': 'text';
                    input.autocomplete = method === 'password' ? 'current-password': 'one-time-code';
                    input.inputMode = method === 'password' ? 'text': 'numeric';
                    label.appendChild(labelText);
                    label.appendChild(input);
                    var error = document.createElement('div');
                    error.className = 'ui-reauth-error';
                    error.hidden = true;
                    var actions = document.createElement('div');
                    actions.className = 'ui-reauth-actions';
                    var cancel = document.createElement('button');
                    cancel.type = 'button';
                    cancel.className = 'ui-reauth-cancel';
                    cancel.textContent = HMDIA_Login_Account.strings.reauthCancel || 'Cancel';
                    var confirm = document.createElement('button');
                    confirm.type = 'button';
                    confirm.className = 'ui-reauth-confirm';
                    confirm.textContent = HMDIA_Login_Account.strings.reauthConfirm || 'Confirm';
                    actions.appendChild(cancel);
                    actions.appendChild(confirm);
                    dialog.appendChild(title);
                    if (intro.textContent) dialog.appendChild(intro);
                    dialog.appendChild(label);
                    dialog.appendChild(error);
                    dialog.appendChild(actions);
                    overlay.appendChild(dialog);
                    if (trackReauthOverlay && !trackReauthOverlay(overlay)) {
                        reject(new Error('cancelled'));
                        return;
                    }
                    document.body.appendChild(overlay);
                    function close() {
                        if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
                    }
                    function fail(text) {
                        error.textContent = text || HMDIA_Login_Account.strings.generic;
                        error.hidden = false;
                        confirm.disabled = false;
                        cancel.disabled = false;
                        input.focus();
                    }
                    cancel.addEventListener('click', function () {
                        close();
                        reject(new Error('cancelled'));
                    });
                    overlay.addEventListener('click', function (e) {
                        if (e.target === overlay) {
                            close();
                            reject(new Error('cancelled'));
                        }
                    });
                    input.addEventListener('keydown', function (e) {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            confirm.click();
                        }
                        if (e.key === 'Escape') {
                            e.preventDefault();
                            cancel.click();
                        }
                    });
                    confirm.addEventListener('click', function () {
                        var value = input.value || '';
                        if (!value) {
                            fail(method === 'password' ?(HMDIA_Login_Account.strings.reauthPassword || 'Current password'):(HMDIA_Login_Account.strings.reauthCode || 'Verification code'));
                            return;
                        }
                        confirm.disabled = true;
                        cancel.disabled = true;
                        error.hidden = true;
                        rawRequest('hmdia_registration_sensitive_auth_confirm', null, {
                            method: method, value: value, token: data.token || ''
                        }).then(function (res) {
                            if (res && res.success) {
                                close();
                                resolve(true);
                                return;
                            }
                            fail(res && res.data && res.data.message ? res.data.message: HMDIA_Login_Account.strings.generic);
                        }).catch(function (error) {
                            fail(HMDIA_Registration_Compat.failureText(error, HMDIA_Login_Account.strings.generic));
                        });
                    });
                    window.setTimeout(function () {
                        input.focus();
                    }, 30);
                });
            }).finally(function () {
                recentAuthPromise = null;
            });
            return recentAuthPromise;
        }
        function request(action, form) {
            return rawRequest(action, form).then(function (res) {
                if (res && res.success === false && res.data && res.data.code === 'reauth_required') {
                    return ensureRecentAuth().then(function () {
                        return rawRequest(action, form);
                    });
                }
                return res;
            });
        }
        function setPasswordVisibility(button, visible) {
            var field = button && button.parentNode ? button.parentNode.querySelector('input'): null;
            if (!field) return;
            field.type = visible ? 'text': 'password';
            button.setAttribute('aria-pressed', visible ? 'true': 'false');
            var label = button.getAttribute(visible ? 'data-ui-hide-label': 'data-ui-show-label') ||(visible ? 'Hide password': 'Show password');
            button.setAttribute('aria-label', label);
            button.setAttribute('title', label);
        }
        function hidePasswordFields(scope) {
            scope.querySelectorAll('[data-ui-account-password-toggle]').forEach(function (button) {
                setPasswordVisibility(button, false);
            });
        }
        function safeImageUrl(value) {
            if (typeof value !== 'string' || !value) return '';
            var link = document.createElement('a');
            link.href = value;
            return link.protocol === 'https:' || link.protocol === 'http:' ? link.href: '';
        }
        function showAvatar(scope, url) {
            scope.querySelectorAll('[data-ui-account-avatar]').forEach(function (image) {
                if (url) image.src = url;
                else image.removeAttribute('src');
                image.hidden = !url;
            });
            scope.querySelectorAll('[data-ui-account-avatar-placeholder]').forEach(function (placeholder) {
                placeholder.hidden = !!url;
            });
        }
        roots.forEach(function (root, rootIndex) {
            root.querySelectorAll('[data-ui-account-avatar]').forEach(function (image) {
                function unavailableImage() {
                    image.hidden = true;
                    var placeholder = image.parentNode && image.parentNode.querySelector('[data-ui-account-avatar-placeholder]');
                    if (placeholder) placeholder.hidden = false;
                }
                image.addEventListener('error', unavailableImage);
                if (image.getAttribute('src') && image.complete && image.naturalWidth === 0) unavailableImage();
            });
            var tabs = root.querySelectorAll('[data-ui-account-tab]');
            var panels = root.querySelectorAll('[data-ui-account-panel]');
            var routedTabs = Array.from(root.querySelectorAll('a[data-ui-account-tab][href]'));
            var externalRouter = root.hasAttribute('data-ui-account-external-router');
            function activate(name) {
                tabs.forEach(function (btn) {
                    var active = btn.getAttribute('data-ui-account-tab') === name;
                    btn.classList.toggle('active', active);
                    if (active) btn.setAttribute('aria-current', btn.hasAttribute('href') ? 'page' : 'true');
                    else btn.removeAttribute('aria-current');
                });
                panels.forEach(function (panel) {
                    var active = panel.getAttribute('data-ui-account-panel') === name;
                    panel.classList.toggle('active', active);
                    panel.hidden = !active;
                });
                if (rootIndex === 0) {
                    try {
                        window.sessionStorage.setItem('savAccountSection', name);
                    } catch (e) {
                    }
                }
            }
            tabs.forEach(function (btn) {
                btn.addEventListener('click', function (event) {
                    var section = btn.getAttribute('data-ui-account-tab');
                    if (!btn.hasAttribute('href')) {
                        activate(section);
                        return;
                    }
                    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                    if (btn.href === window.location.href) {
                        event.preventDefault();
                        activate(section);
                        return;
                    }
                    if (externalRouter) {
                        var handled = !root.dispatchEvent(new CustomEvent('hmdia-account-route-request', {
                            cancelable: true,
                            detail: { link: btn }
                        }));
                        if (handled) event.preventDefault();
                        return;
                    }
                    try {
                        window.history.pushState(window.history.state, '', btn.href);
                    } catch (error) {
                        return;
                    }
                    event.preventDefault();
                    activate(section);
                });
            });
            root.addEventListener('click', function (e) {
                var passwordToggle = e.target.closest('[data-ui-account-password-toggle]');
                if (!passwordToggle || !root.contains(passwordToggle)) return;
                e.preventDefault();
                setPasswordVisibility(passwordToggle, passwordToggle.getAttribute('aria-pressed') !== 'true');
            });
            var query = new URLSearchParams(window.location.search);
            var forcedSecurity = query.get('sav_enroll_2fa') === '1' && root.querySelector('[data-ui-account-tab="security"]');
            if (forcedSecurity) activate('security');
            var requestedSection = query.get('sav_account_section') || '';
            var forcedSection = !forcedSecurity && /^[A-Za-z0-9_-]+$/.test(requestedSection) && root.querySelector('[data-ui-account-tab="' + requestedSection + '"]');
            if (forcedSection) activate(requestedSection);
            if (!forcedSecurity && !forcedSection && !root.hasAttribute('data-ui-account-requested-section') && rootIndex === 0 && tabs.length) {
                try {
                    var saved = window.sessionStorage.getItem('savAccountSection');
                    if (saved && root.querySelector('[data-ui-account-tab="' + saved + '"]')) activate(saved);
                } catch (e) {
                }
            }
            if (routedTabs.length) {
                var initialUrl = window.location.href;
                var initialPanel = root.querySelector('[data-ui-account-panel]:not([hidden])');
                function applyAccountLocation() {
                    var location = new URL(window.location.href);
                    var target = routedTabs.find(function (tab) {
                        var url = new URL(tab.href);
                        return url.pathname.replace(/\/+$/, '') === location.pathname.replace(/\/+$/, '')
                            && (!url.search || url.search === location.search);
                    });
                    if (target) {
                        var legacy = location.searchParams.get('sav_account_section') || '';
                        if (location.searchParams.get('sav_enroll_2fa') === '1' && root.querySelector('[data-ui-account-tab="security"]')) {
                            activate('security');
                        } else if (/^[A-Za-z0-9_-]+$/.test(legacy) && root.querySelector('[data-ui-account-tab="' + legacy + '"]')) {
                            activate(legacy);
                        } else {
                            activate(target.getAttribute('data-ui-account-tab'));
                        }
                    } else if (!externalRouter && initialPanel && initialUrl === location.href) {
                        activate(initialPanel.getAttribute('data-ui-account-panel'));
                    }
                }
                if (externalRouter) root.addEventListener('hmdia-account-route-change', applyAccountLocation);
                else window.addEventListener('popstate', applyAccountLocation);
            }
            root.querySelectorAll('[data-ui-account-avatar-form]').forEach(function (avatarForm) {
                if (typeof window.FormData !== 'function' || typeof window.fetch !== 'function') return;
                var fileInput = avatarForm.querySelector('[data-ui-account-avatar-file]');
                var saveButton = avatarForm.querySelector('[data-ui-account-avatar-save]');
                var removeButton = avatarForm.querySelector('[data-ui-account-avatar-remove]');
                var avatarMessage = avatarForm.querySelector('[data-ui-account-avatar-message]');
                var savedImage = avatarForm.querySelector('[data-ui-account-avatar]');
                var savedUrl = savedImage ? safeImageUrl(savedImage.getAttribute('src')): '';
                var previewUrl = '';
                var busy = false;
                if (!fileInput || !saveButton || !removeButton) return;
                function revokePreview() {
                    if (previewUrl && window.URL && typeof window.URL.revokeObjectURL === 'function') window.URL.revokeObjectURL(previewUrl);
                    previewUrl = '';
                }
                function selectedFile() {
                    return fileInput.files && fileInput.files.length ? fileInput.files[0]: null;
                }
                function fileError(file) {
                    if (!file) return HMDIA_Login_Account.strings.imageChoose;
                    var allowedType = /^(image\/jpeg|image\/png|image\/webp)$/i.test(file.type || '');
                    if (!allowedType && (file.type || !/\.(jpe?g|png|webp)$/i.test(file.name || ''))) return HMDIA_Login_Account.strings.imageType;
                    if (!file.size || file.size > 2 * 1024 * 1024) return HMDIA_Login_Account.strings.imageSize;
                    return '';
                }
                function showImageMessage(text, ok) {
                    message(avatarMessage, text, ok);
                }
                fileInput.addEventListener('change', function () {
                    if (busy) return;
                    revokePreview();
                    showAvatar(avatarForm, savedUrl);
                    var file = selectedFile();
                    if (!file) {
                        message(avatarMessage, '', false);
                        saveButton.disabled = true;
                        return;
                    }
                    var error = fileError(file);
                    if (error) {
                        fileInput.value = '';
                        saveButton.disabled = true;
                        showImageMessage(error, false);
                        return;
                    }
                    message(avatarMessage, '', false);
                    if (window.URL && typeof window.URL.createObjectURL === 'function') {
                        previewUrl = window.URL.createObjectURL(file);
                        showAvatar(avatarForm, previewUrl);
                    }
                    saveButton.disabled = false;
                });
                function submitImage(remove) {
                    if (busy) return;
                    var file = selectedFile();
                    var error = remove ? '': fileError(file);
                    if (error) { showImageMessage(error, false); return; }
                    var body = new FormData();
                    body.append('action', remove ? 'hmdia_registration_account_avatar_remove': 'hmdia_registration_account_avatar_update');
                    body.append('nonce', HMDIA_Login_Account.nonce);
                    if (!remove) body.append('profile_image', file);
                    var button = remove ? removeButton: saveButton;
                    var label = button.textContent;
                    busy = true;
                    fileInput.disabled = true;
                    saveButton.disabled = true;
                    removeButton.disabled = true;
                    avatarForm.setAttribute('aria-busy', 'true');
                    button.textContent = HMDIA_Login_Account.strings.working;
                    message(avatarMessage, '', false);
                    var controller = typeof window.AbortController === 'function' ? new AbortController(): null;
                    var timer = controller ? window.setTimeout(function () { controller.abort(); }, 30000): null;
                    var options = { method: 'POST', credentials: 'same-origin', body: body };
                    if (controller) options.signal = controller.signal;
                    HMDIA_Registration_Compat.request(HMDIA_Login_Account.ajaxUrl, options).then(function (response) { return response.json(); }).then(function (res) {
                        if (res && res.success && res.data) {
                            savedUrl = safeImageUrl(res.data.avatar_url);
                            revokePreview();
                            showAvatar(root, savedUrl);
                            fileInput.value = '';
                            avatarForm.setAttribute('data-ui-has-custom-avatar', res.data.has_custom_avatar ? '1': '0');
                            removeButton.hidden = !res.data.has_custom_avatar;
                        }
                        showImageMessage(res && res.data && res.data.message ? res.data.message: (res && res.success ? (remove ? HMDIA_Login_Account.strings.imageRemoved: HMDIA_Login_Account.strings.imageSaved): HMDIA_Login_Account.strings.generic), !!(res && res.success));
                    }).catch(function (error) {
                        showImageMessage(HMDIA_Registration_Compat.failureText(error, HMDIA_Login_Account.strings.generic), false);
                    }).finally(function () {
                        if (timer !== null) window.clearTimeout(timer);
                        busy = false;
                        fileInput.disabled = false;
                        saveButton.disabled = !selectedFile();
                        removeButton.disabled = false;
                        button.textContent = label;
                        avatarForm.removeAttribute('aria-busy');
                    });
                }
                avatarForm.addEventListener('submit', function (event) { event.preventDefault(); submitImage(false); });
                removeButton.addEventListener('click', function () { submitImage(true); });
                window.addEventListener('pagehide', function () { showAvatar(avatarForm, savedUrl); revokePreview(); });
                HMDIA_Registration_Compat.formReady(avatarForm);
                saveButton.disabled = !selectedFile();
            });
            root.querySelectorAll('[data-hmdia-profile-phone]').forEach(function (block) {
                var submit = block.querySelector('button[type=submit]');
                if (!submit) return;
                var form = submit.form;
                if (!form || !form.hasAttribute('data-hmdia-phone-owner')) return;
                var fields = form.elements;
                var original = submit.textContent;
                var resend = block.querySelector('[data-hmdia-phone-resend]');
                var cancel = block.querySelector('[data-hmdia-phone-cancel]');
                var panel = block.querySelector('[data-hmdia-phone-confirm]');
                var msg = block.querySelector('[data-hmdia-phone-message]');
                var busy = false, wait = 0, timer;
                var resendLabel = resend.textContent;
                function countdown() {
                    var seconds = Math.max(0, Math.ceil((wait - Date.now()) / 1000));
                    resend.disabled = busy || seconds > 0;
                    resend.textContent = resendLabel + (seconds ? ' (' + seconds + 's)' : '');
                    if (!seconds) window.clearInterval(timer);
                }
                function stage(data) {
                    var pending = !!data.challenge;
                    fields.challenge.value = data.challenge || '';
                    fields.step.value = pending ? 'confirm' : 'begin';
                    fields.phone_code.value = '';
                    fields.phone_code.disabled = !pending;
                    fields.phone_code.required = pending;
                    fields.phone.readOnly = pending;
                    fields.phone_country.disabled = pending;
                    panel.hidden = cancel.hidden = resend.hidden = !pending;
                    submit.textContent = data.button || original;
                    window.clearInterval(timer);
                    wait = Date.now() + (data.delay || 0) * 1000;
                    if (pending) {
                        panel.querySelector('[data-hmdia-code-label]').textContent = data.label;
                        timer = window.setInterval(countdown, 1000);
                        fields.phone_code.focus();
                    } else {
                        if (data.phone) {
                            fields.phone.defaultValue = data.phone;
                            Array.from(fields.phone_country.options).forEach(function (opt) {
                                opt.defaultSelected = opt.value === data.country;
                            });
                        }
                        form.reset();
                        fields.phone.focus();
                    }
                }
                function send(step) {
                    if (busy) return;
                    busy = submit.disabled = resend.disabled = cancel.disabled = true;
                    fields.step.value = step;
                    var old = submit.textContent;
                    submit.textContent = HMDIA_Login_Account.strings.working;
                    message(msg, '', false);
                    request('hmdia_registration_profile_phone', form).then(function (res) {
                        var data = res && res.data || {};
                        submit.textContent = old;
                        if (res && res.success) {
                            stage(data);
                            message(msg, data.message, true);
                        } else {
                            if (data.code === 'phone_restart') stage({});
                            message(msg, data.message || HMDIA_Login_Account.strings.generic, false);
                        }
                    }).catch(function (error) {
                        submit.textContent = old;
                        message(msg, error && error.message || HMDIA_Login_Account.strings.generic, false);
                    }).finally(function () {
                        busy = submit.disabled = cancel.disabled = false;
                        countdown();
                    });
                }
                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    send(fields.challenge.value ? 'confirm' : 'begin');
                });
                cancel.addEventListener('click', function () { send('cancel'); });
                resend.addEventListener('click', function () { send('resend'); });
                if (HMDIA_Registration_Compat.formReady(form)) submit.disabled = false;
            });
            var profileForms = root.querySelectorAll('[data-ui-account-profile-form]');
            profileForms.forEach(function (profileForm) {
                profileForm.addEventListener('submit', function (e) {
                    e.preventDefault();
                    var msg = profileForm.parentNode.querySelector('[data-ui-account-profile-message]') || root.querySelector('[data-ui-account-profile-message]');
                    var btn = profileForm.querySelector('[data-ui-account-profile-save]');
                    var old = btn.textContent;
                    btn.disabled = true;
                    btn.textContent = HMDIA_Login_Account.strings.working;
                    message(msg, '', false);
                    request('hmdia_registration_account_profile_update', profileForm).then(function (res) {
                        if (res && res.success) {
                            if (res.data && res.data.current_email) {
                                var email = profileForm.querySelector('[name="user_email"]');
                                if (email) email.value = res.data.current_email;
                            }
                            var currentPassword = profileForm.querySelector('[name="current_password"]');
                            if (currentPassword) currentPassword.value = '';
                            hidePasswordFields(profileForm);
                        }
                        message(msg, res && res.data && res.data.message ? res.data.message:(res.success ? HMDIA_Login_Account.strings.saved: HMDIA_Login_Account.strings.generic), !!res.success);
                    }).catch(function (error) {
                        message(msg, HMDIA_Registration_Compat.failureText(error, HMDIA_Login_Account.strings.generic), false);
                    }).finally(function () {
                        btn.disabled = false;
                        btn.textContent = old;
                    });
                });
                HMDIA_Registration_Compat.formReady(profileForm);
            });
            var passwordForms = root.querySelectorAll('[data-ui-account-password-form]');
            function passwordNoticeKey() {
                return 'hmdiaPasswordChanged:' + window.location.pathname + ':' + rootIndex;
            }
            try {
                if (window.sessionStorage.getItem(passwordNoticeKey())) {
                    window.sessionStorage.removeItem(passwordNoticeKey());
                    if (!forcedSecurity && root.querySelector('[data-ui-account-tab="password"]')) activate('password');
                    message(root.querySelector('[data-ui-account-password-message]'), HMDIA_Login_Account.strings.passwordChanged, true);
                }
            } catch (e) {
            }
            passwordForms.forEach(function (passwordForm) {
                passwordForm.addEventListener('submit', function (e) {
                    e.preventDefault();
                    var msg = passwordForm.parentNode.querySelector('[data-ui-account-password-message]') || root.querySelector('[data-ui-account-password-message]');
                    var n = passwordForm.querySelector('[name=new_password]').value;
                    var c = passwordForm.querySelector('[name=confirm_password]').value;
                    if (n !== c) {
                        message(msg, HMDIA_Login_Account.strings.passwordMismatch, false);
                        return;
                    }
                    var btn = passwordForm.querySelector('button[type=submit]');
                    var old = btn.textContent;
                    btn.disabled = true;
                    btn.textContent = HMDIA_Login_Account.strings.working;
                    request('hmdia_registration_account_password_change', passwordForm).then(function (res) {
                        message(msg, res && res.data && res.data.message ? res.data.message:(res.success ? HMDIA_Login_Account.strings.passwordChanged: HMDIA_Login_Account.strings.generic), !!res.success);
                        if (res.success) {
                            passwordForm.reset();
                            hidePasswordFields(passwordForm);
                            if (res.data && res.data.signed_in) {
                                try {
                            window.sessionStorage.setItem(passwordNoticeKey(), '1');
                                } catch (e) {
                                }
                                // The replacement session needs fresh nonces for every account form.
                                window.location.reload();
                            }
                        }
                    }).catch(function (error) {
                        message(msg, HMDIA_Registration_Compat.failureText(error, HMDIA_Login_Account.strings.generic), false);
                    }).finally(function () {
                        btn.disabled = false;
                        btn.textContent = old;
                    });
                });
                HMDIA_Registration_Compat.formReady(passwordForm);
            });
            var logoutButtons = root.querySelectorAll('[data-ui-account-logout-others]');
            logoutButtons.forEach(function (logoutOthers) {
                logoutOthers.addEventListener('click', function () {
                    if (!window.confirm(HMDIA_Login_Account.strings.logoutOthers)) return;
                    var msg = logoutOthers.parentNode.parentNode.querySelector('[data-ui-account-sessions-message]') || root.querySelector('[data-ui-account-sessions-message]');
                    var old = logoutOthers.textContent;
                    logoutOthers.disabled = true;
                    logoutOthers.textContent = HMDIA_Login_Account.strings.working;
                    request('hmdia_registration_account_logout_others').then(function (res) {
                        message(msg, res && res.data && res.data.message ? res.data.message:(res.success ? HMDIA_Login_Account.strings.logoutDone: HMDIA_Login_Account.strings.generic), !!res.success);
                        if (res.success) window.setTimeout(function () {
                            window.location.reload();
                        }, 650);
                    }).catch(function (error) {
                        message(msg, HMDIA_Registration_Compat.failureText(error, HMDIA_Login_Account.strings.generic), false);
                    }).finally(function () {
                        logoutOthers.disabled = false;
                        logoutOthers.textContent = old;
                    });
                });
            });
            var labels = root.querySelector('.ui-account-security-labels');
            if (labels) {
                try {
                    var labelData = JSON.parse(labels.textContent || '{}');
                    var add = root.querySelector('[data-ui-passkey-add]');
                    if (add && labelData.addPasskey) add.textContent = labelData.addPasskey;
                } catch (e) {
                }
            }
        });
    });
})();
