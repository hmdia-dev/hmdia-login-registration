(function () {
    'use strict';

    var config = window.HMDIA_Registration_Deactivation_Feedback;
    var root = document.getElementById('hmdia-registration-deactivation-feedback');
    if (!config || !root || !window.XMLHttpRequest) {
        return;
    }
    document.body.appendChild(root);

    var dialog = root.querySelector('[role="dialog"]');
    var form = root.querySelector('form');
    var submit = root.querySelector('[type="submit"]');
    var detailsBox = root.querySelector('.hmdia-registration-deactivation-feedback__details');
    var details = root.querySelector('textarea');
    var status = root.querySelector('[role="status"]');
    var continueLink = root.querySelector('.hmdia-registration-deactivation-feedback__continue');
    var initialSubmitText = submit.textContent;
    var invoker = null;
    var destination = '';
    var busy = false;
    var navigating = false;
    var request = null;
    var deadline = null;
    var recovery = null;
    var sequence = 0;
    var isolated = [];
    var previousOverflow = '';

    function focusable() {
        return Array.prototype.filter.call(root.querySelectorAll('button, input, textarea, a[href], [tabindex="0"]'), function (element) {
            return !element.disabled && element.getClientRects().length > 0;
        });
    }

    function setBusy(value) {
        busy = value;
        form.setAttribute('aria-busy', value ? 'true' : 'false');
        submit.disabled = value;
        submit.textContent = value ? config.sending : initialSubmitText;
        Array.prototype.forEach.call(root.querySelectorAll('input, textarea'), function (element) {
            element.disabled = value;
        });
    }

    function stopPending() {
        sequence += 1;
        window.clearTimeout(deadline);
        window.clearTimeout(recovery);
        if (request) {
            var previous = request;
            request = null;
            previous.abort();
        }
    }

    function close() {
        stopPending();
        root.hidden = true;
        root.setAttribute('aria-hidden', 'true');
        isolated.forEach(function (entry) {
            if (entry.inert === null) {
                entry.element.removeAttribute('inert');
            } else {
                entry.element.setAttribute('inert', entry.inert);
            }
            if (entry.ariaHidden === null) {
                entry.element.removeAttribute('aria-hidden');
            } else {
                entry.element.setAttribute('aria-hidden', entry.ariaHidden);
            }
        });
        isolated = [];
        document.body.style.overflow = previousOverflow;
        setBusy(false);
        navigating = false;
        if (invoker && document.documentElement.contains(invoker)) {
            invoker.focus();
        }
    }

    function open(link) {
        stopPending();
        invoker = link;
        destination = link.href;
        form.reset();
        setBusy(false);
        navigating = false;
        detailsBox.hidden = true;
        continueLink.hidden = true;
        continueLink.removeAttribute('href');
        status.textContent = '';
        root.hidden = false;
        root.setAttribute('aria-hidden', 'false');
        previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        isolated = Array.prototype.filter.call(document.body.children, function (element) {
            return element !== root && !/^(SCRIPT|STYLE|LINK)$/.test(element.tagName);
        }).map(function (element) {
            var entry = { element: element, inert: element.getAttribute('inert'), ariaHidden: element.getAttribute('aria-hidden') };
            element.setAttribute('inert', '');
            element.setAttribute('aria-hidden', 'true');
            return entry;
        });
        root.querySelector('[data-hmdia-feedback-cancel]').focus();
    }

    function deactivate() {
        if (!destination || navigating) {
            return;
        }
        navigating = true;
        stopPending();
        setBusy(true);
        continueLink.href = destination;
        continueLink.textContent = config.continueText;
        continueLink.hidden = false;
        status.textContent = config.continueHelp;
        // If navigation is prevented, the original WordPress link remains usable.
        recovery = window.setTimeout(function () {
            navigating = false;
            setBusy(false);
        }, 1500);
        try {
            window.location.assign(destination);
        } catch (error) {
            navigating = false;
            setBusy(false);
            continueLink.focus();
        }
    }

    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        var target = event.target;
        var link = target && target.closest ? target.closest('tr[data-plugin] .deactivate a') : null;
        var row = link && link.closest('tr[data-plugin]');
        if (!row || row.getAttribute('data-plugin') !== config.plugin || !root.hidden) {
            return;
        }
        // Only intercept the original same-origin, nonce-protected single action.
        var url;
        try {
            url = new URL(link.href, window.location.href);
        } catch (error) {
            return;
        }
        if (url.origin !== window.location.origin || url.searchParams.get('action') !== 'deactivate' || !url.searchParams.get('_wpnonce') || url.searchParams.get('plugin') !== config.plugin) {
            return;
        }
        event.preventDefault();
        open(link);
    });

    root.addEventListener('click', function (event) {
        var target = event.target;
        if (target === root || target.closest('[data-hmdia-feedback-cancel]')) {
            close();
        } else if (target.closest('[data-hmdia-feedback-skip]')) {
            deactivate();
        }
    });

    form.addEventListener('change', function () {
        var selected = form.querySelector('input[name="hmdia_feedback_reason"]:checked');
        detailsBox.hidden = !selected || ['login_problem', 'missing_feature', 'other'].indexOf(selected.value) === -1;
        status.textContent = '';
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (busy) {
            return;
        }
        var selected = form.querySelector('input[name="hmdia_feedback_reason"]:checked');
        if (!selected) {
            status.textContent = config.chooseReason;
            form.querySelector('input[name="hmdia_feedback_reason"]').focus();
            return;
        }
        var body = 'action=' + encodeURIComponent(config.action) + '&nonce=' + encodeURIComponent(config.nonce) + '&reason=' + encodeURIComponent(selected.value);
        if (!detailsBox.hidden && details.value.trim()) {
            body += '&details=' + encodeURIComponent(details.value);
        }
        setBusy(true);
        status.textContent = config.sending;
        var attempt = ++sequence;
        var finished = false;
        var xhr = new XMLHttpRequest();
        request = xhr;
        function finish() {
            if (finished || attempt !== sequence || root.hidden) {
                return;
            }
            finished = true;
            request = null;
            window.clearTimeout(deadline);
            // Explicit feedback failure must never prevent WordPress deactivation.
            deactivate();
        }
        xhr.onload = finish;
        xhr.onerror = finish;
        xhr.ontimeout = finish;
        xhr.onabort = finish;
        deadline = window.setTimeout(function () {
            finish();
            xhr.abort();
        }, 4500);
        try {
            xhr.open('POST', config.ajaxUrl, true);
            xhr.timeout = 4000;
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
            xhr.send(body);
        } catch (error) {
            finish();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (root.hidden) {
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.key === 'Tab') {
            var controls = focusable();
            if (!controls.length) {
                event.preventDefault();
                dialog.focus();
            } else if (event.shiftKey && (document.activeElement === controls[0] || controls.indexOf(document.activeElement) === -1)) {
                event.preventDefault();
                controls[controls.length - 1].focus();
            } else if (!event.shiftKey && (document.activeElement === controls[controls.length - 1] || controls.indexOf(document.activeElement) === -1)) {
                event.preventDefault();
                controls[0].focus();
            }
        }
    }, true);

    document.addEventListener('focusin', function (event) {
        if (!root.hidden && !root.contains(event.target)) {
            dialog.focus();
        }
    });

    window.addEventListener('pageshow', function () {
        if (!root.hidden) {
            close();
        } else {
            stopPending();
            setBusy(false);
        }
    });
}());
