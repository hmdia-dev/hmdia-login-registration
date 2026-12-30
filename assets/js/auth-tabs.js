(function () {
  'use strict';
  function init(root) {
    if (!root || root.getAttribute('data-hmdia-auth-ready') === '1') return;
    var nav = root.querySelector('[data-hmdia-auth-tablist]');
    var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-hmdia-auth-tab]'));
    var panels = Array.prototype.slice.call(root.querySelectorAll('[data-hmdia-auth-panel]'));
    if (!nav || tabs.length !== 2 || panels.length !== 2) return;
    var popup = root.closest('[data-ui-woo-popup]');
    function select(name, focusTab) {
      name = name === 'registration' ? 'registration' : 'login';
      var selectedPanel;
      tabs.forEach(function (tab) {
        var selected = tab.getAttribute('data-hmdia-auth-tab') === name;
        tab.setAttribute('aria-selected', selected ? 'true' : 'false');
        tab.tabIndex = selected ? 0 : -1;
        if (selected && focusTab) tab.focus();
      });
      panels.forEach(function (panel) {
        var selected = panel.getAttribute('data-hmdia-auth-panel') === name;
        panel.hidden = !selected;
        panel.classList.toggle('is-active', selected);
        if (selected) selectedPanel = panel;
      });
      var form = selectedPanel && selectedPanel.querySelector('[data-ui-root]');
      if (form && window.getComputedStyle) {
        var style = window.getComputedStyle(form);
        ['--ui-primary', '--ui-button-bg', '--ui-button-text', '--ui-bg', '--ui-text', '--ui-border', '--ui-max'].forEach(function (key) {
          var value = style.getPropertyValue(key);
          if (value) root.style.setProperty(key, value);
        });
      }
      if (window.HMDIA_Registration_Turnstile && typeof window.HMDIA_Registration_Turnstile.render === 'function') window.HMDIA_Registration_Turnstile.render();
      root.dispatchEvent(new CustomEvent('sav:popup-form-resized', { bubbles: true }));
    }
    function request(name, focusTab) {
      if (popup && popup.getAttribute('data-ui-popup-bound') === '1') {
        popup.dispatchEvent(new CustomEvent('hmdia:popup-tab-request', { detail: { view: name } }));
      }
      select(name, focusTab);
    }
    nav.addEventListener('click', function (event) {
      var tab = event.target.closest('[data-hmdia-auth-tab]');
      if (!tab || !nav.contains(tab)) return;
      event.preventDefault();
      request(tab.getAttribute('data-hmdia-auth-tab'), true);
    });
    nav.addEventListener('keydown', function (event) {
      var current = event.target.closest('[data-hmdia-auth-tab]');
      if (!current) return;
      var index = tabs.indexOf(current);
      var rtl = window.getComputedStyle(nav).direction === 'rtl';
      if (event.key === 'Home') index = 0;
      else if (event.key === 'End') index = tabs.length - 1;
      else if (event.key === 'ArrowRight') index = (index + (rtl ? -1 : 1) + tabs.length) % tabs.length;
      else if (event.key === 'ArrowLeft') index = (index + (rtl ? 1 : -1) + tabs.length) % tabs.length;
      else return;
      event.preventDefault();
      request(tabs[index].getAttribute('data-hmdia-auth-tab'), true);
    });
    root.addEventListener('click', function (event) {
      if (popup) return;
      var link = event.target.closest('.ui-account-prompt .ui-link');
      if (!link || !root.contains(link)) return;
      var target = panels.filter(function (panel) {
        var form = panel.querySelector('[data-ui-root]');
        return form && form.id && link.getAttribute('href') === '#' + form.id;
      })[0];
      if (!target) return;
      event.preventDefault();
      select(target.getAttribute('data-hmdia-auth-panel'), false);
      var first = target.querySelector('input:not([type="hidden"]):not(:disabled),button:not(:disabled),a[href]');
      if (first) first.focus();
    });
    if (popup) popup.addEventListener('hmdia:popup-view-changed', function (event) { select(event.detail && event.detail.view, false); });
    var defaultTab = root.getAttribute('data-hmdia-auth-default');
    var login = root.querySelector('.ui-login');
    if (root.getAttribute('data-hmdia-auth-preview') !== '1' && login && !login.querySelector('[data-view="login"].active') && login.querySelector('.ui-view.active')) defaultTab = 'login';
    var openCodeStep = panels.filter(function (panel) { return panel.querySelector('[data-view="verify"].active'); })[0];
    if (openCodeStep) defaultTab = openCodeStep.getAttribute('data-hmdia-auth-panel');
    root.setAttribute('data-hmdia-auth-ready', '1');
    select(defaultTab, false);
    nav.hidden = false;
  }
  function scan(node) {
    if (!node || node.nodeType !== 1) return;
    if (node.matches('[data-hmdia-auth-tabs]')) init(node);
    node.querySelectorAll('[data-hmdia-auth-tabs]').forEach(init);
  }
  function start() {
    scan(document.documentElement);
    if (!window.MutationObserver || !document.body) return;
    new MutationObserver(function (changes) {
      changes.forEach(function (change) { change.addedNodes.forEach(scan); });
    }).observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
}());
