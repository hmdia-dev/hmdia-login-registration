(function () {
    'use strict';
    var modes = ['wrapped', 'scrollable', 'dropdown', 'collapsible'];
    function initialize(root) {
        if (root.hasAttribute('data-ui-account-mobile-ready')) return;
        var nav = root.querySelector('.ui-account-nav');
        var control = root.querySelector('[data-ui-account-mobile-control]');
        var toggle = control && control.querySelector('[data-ui-account-mobile-toggle]');
        var value = control && control.querySelector('[data-ui-account-mobile-value]');
        if (!nav || !toggle || !value) return;
        var media = window.matchMedia('(max-width: 820px)');
        var expanded = false;
        function mode() {
            var saved = root.getAttribute('data-ui-account-mobile-navigation');
            return modes.indexOf(saved) !== -1 ? saved : 'wrapped';
        }
        function isSmall() {
            if (document.body.classList.contains('ui-account-preview-device-desktop')) return false;
            if (document.body.classList.contains('ui-account-preview-device-mobile')) return true;
            return media.matches;
        }
        function isDisclosure() {
            return isSmall() && (mode() === 'dropdown' || mode() === 'collapsible');
        }
        function choices() {
            var items = Array.prototype.filter.call(nav.querySelectorAll('button, a[href]'), function (item) {
                return !item.disabled && !item.hidden && item.getAttribute('aria-disabled') !== 'true';
            });
            if (isSmall() && mode() === 'collapsible') {
                items.sort(function (a, b) { return Number(a.classList.contains('ui-account-logout-action')) - Number(b.classList.contains('ui-account-logout-action')); });
            }
            return items;
        }
        function close(restoreFocus) {
            expanded = false;
            root.classList.remove('ui-account-mobile-navigation-open');
            toggle.setAttribute('aria-expanded', 'false');
            if (restoreFocus && isDisclosure()) toggle.focus();
        }
        function open(focusChoice, last) {
            if (!isDisclosure()) return;
            expanded = true;
            root.classList.add('ui-account-mobile-navigation-open');
            toggle.setAttribute('aria-expanded', 'true');
            positionMenu();
            if (focusChoice) {
                var items = choices();
                var selected = nav.querySelector('[aria-current="page"], [aria-selected="true"]');
                var next = last ? items[items.length - 1] : (selected || items[0]);
                if (next) next.focus();
            }
        }
        function positionMenu() {
            if (!expanded || !isDisclosure()) return;
            var bounds = control.getBoundingClientRect();
            var below = window.innerHeight - bounds.bottom - 20;
            var above = bounds.top - 20;
            var upwards = below < Math.min(nav.scrollHeight, 240) && above > below;
            root.classList.toggle('ui-account-mobile-navigation-upwards', upwards);
            root.style.setProperty('--ui-account-mobile-menu-height', Math.max(44, Math.min(480, upwards ? above : below)) + 'px');
            if (mode() === 'collapsible') {
                var card = root.getBoundingClientRect(), width = Math.min(320, card.width - 24, window.innerWidth - 24);
                var left = Math.max(12, Math.min(bounds.right - width, window.innerWidth - width - 12));
                var top = upwards ? bounds.top - 8 - Math.min(nav.scrollHeight, Math.max(44, above)) : bounds.bottom + 8;
                root.style.setProperty('--ui-account-mobile-menu-left', (left - card.left) + 'px');
                root.style.setProperty('--ui-account-mobile-menu-top', (Math.max(12, top) - card.top) + 'px');
                root.style.setProperty('--ui-account-mobile-menu-width', width + 'px');
            }
        }
        function synchronize() {
            var header = root.querySelector('.ui-account-header');
            if (header && isSmall() && mode() === 'collapsible') {
                var cardBounds = root.getBoundingClientRect(), headerBounds = header.getBoundingClientRect();
                root.style.setProperty('--ui-account-mobile-header-top', (headerBounds.top - cardBounds.top) + 'px');
                root.style.setProperty('--ui-account-mobile-header-edge', window.getComputedStyle(root).paddingInlineEnd || window.getComputedStyle(root).paddingRight);
            }
            var selected = nav.querySelector('[aria-current="page"], [data-ui-account-tab][aria-selected="true"], [data-ui-account-preview-tab][aria-selected="true"]');
            var label = selected ? selected.textContent.trim() : nav.getAttribute('aria-label');
            if (value.textContent !== label) value.textContent = label || '';
            toggle.setAttribute('aria-label', (toggle.getAttribute('data-ui-account-mobile-label') || '') + (label ? ': ' + label : ''));
            if (selected && isSmall() && mode() === 'scrollable') {
                var bounds = nav.getBoundingClientRect();
                var itemBounds = selected.getBoundingClientRect();
                if (itemBounds.left < bounds.left) nav.scrollLeft -= bounds.left - itemBounds.left;
                else if (itemBounds.right > bounds.right) nav.scrollLeft += itemBounds.right - bounds.right;
            }
            var height = control.getBoundingClientRect().height;
            if (height) root.style.setProperty('--ui-account-mobile-toggle-height', height + 'px');
            positionMenu();
        }
        function refresh() {
            root.setAttribute('data-ui-account-mobile-navigation', mode());
            root.classList.toggle('ui-account-mobile-navigation-small', isSmall());
            close(false);
            synchronize();
        }
        toggle.addEventListener('click', function () {
            if (expanded) close(false); else open(false, false);
        });
        toggle.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault(); open(true, event.key === 'ArrowUp');
            } else if (event.key === 'Escape') close(false);
        });
        nav.addEventListener('click', function (event) {
            var item = event.target.closest('button, a[href]');
            if (!item || !nav.contains(item)) return;
            if (isDisclosure()) close(item.hasAttribute('data-ui-account-tab') || item.hasAttribute('data-ui-account-preview-tab'));
            window.setTimeout(synchronize, 0);
        });
        nav.addEventListener('keydown', function (event) {
            if (!isDisclosure() || !expanded) return;
            if (event.key === 'Escape') {
                event.preventDefault(); close(true); return;
            }
            if (['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(event.key) === -1) return;
            var items = choices();
            if (!items.length) return;
            var index = items.indexOf(document.activeElement);
            if (event.key === 'Home') index = 0;
            else if (event.key === 'End') index = items.length - 1;
            else index = (index + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
            event.preventDefault(); items[index].focus();
        });
        document.addEventListener('pointerdown', function (event) {
            if (expanded && !nav.contains(event.target) && !control.contains(event.target)) close(false);
        });
        document.addEventListener('focusin', function (event) {
            if (expanded && !nav.contains(event.target) && !control.contains(event.target)) close(false);
        });
        if (media.addEventListener) media.addEventListener('change', refresh);
        else if (media.addListener) media.addListener(refresh);
        window.addEventListener('resize', synchronize);
        window.addEventListener('scroll', positionMenu, true);
        root.addEventListener('hmdia-account-mobile-navigation-change', refresh);
        if (window.MutationObserver) {
            new MutationObserver(function () { synchronize(); }).observe(nav, {subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['aria-selected', 'aria-current']});
            new MutationObserver(function (changes) {
                if (changes.some(function (change) { return change.oldValue !== root.getAttribute('data-ui-account-mobile-navigation'); })) refresh();
            }).observe(root, {attributes: true, attributeOldValue: true, attributeFilter: ['data-ui-account-mobile-navigation']});
        }
        // Retain one navigation tree so section handlers and custom actions remain authoritative.
        control.hidden = false;
        root.setAttribute('data-ui-account-mobile-ready', '1');
        refresh();
    }
    function initializeAll() {
        document.querySelectorAll('[data-ui-account-mobile-navigation]').forEach(initialize);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeAll);
    else initializeAll();
    document.addEventListener('hmdia-account-preview-ready', initializeAll);
})();
