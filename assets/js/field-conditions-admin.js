(function () {
  'use strict';
  function ready() {
    var form = document.querySelector('.sav-settings-form'), strings = window.HMDIA_Field_Conditions_Admin || {}, timer;
    if (!form) return;
    function all(selector) { return Array.prototype.slice.call(form.querySelectorAll(selector)); }
    function node(tag, cls, text) { var el = document.createElement(tag); el.className = cls || ''; if (text) el.textContent = text; return el; }
    function lockedToggle(label) {
      var row = node('div', 'sav-toggle-row hmdia-field-condition-locked'), title = node('span', 'sav-option-label-line'), crown = node('button', 'sav-pro-badge hmdia-field-pro-icon');
      crown.type = 'button'; crown.setAttribute('data-sav-pro-feature', label); crown.setAttribute('aria-label', (strings.pro || 'Available with HMDIA Pro') + ': ' + label);
      title.appendChild(node('strong', '', label)); crown.title = strings.pro || 'Available with HMDIA Pro'; crown.setAttribute('aria-label', crown.title);
      crown.textContent = 'PRO';
      title.appendChild(crown); row.appendChild(title); var wrap = node('span', 'sav-switch'), input = node('input'); input.type = 'checkbox'; input.disabled = true; input.setAttribute('aria-label', label); wrap.appendChild(input); wrap.appendChild(node('i')); row.appendChild(wrap); return row;
    }
    function sync() {
      ['registration', 'contact'].forEach(function (surface) {
        var editor = form.querySelector('[data-hmdia-pro-flow-editor="' + surface + '"]');
        if (editor && editor.getAttribute('data-hmdia-pro-conditions-supported') !== '0' && editor.querySelector('[data-hmdia-pro-flow-conditions]')) return;
        var rows = all(surface === 'registration' ? '[data-ui-registration-field-row]' : '[data-sav-contact-field-row]');
        rows.forEach(function (row) {
          if (row.hasAttribute('data-ui-visual-row')) return;
          var type = row.querySelector('[data-sav-contact-field-type]');
          if (type && ['separator', 'spacer'].indexOf(type.value) !== -1) return;
          var body = row.querySelector('[data-ui-cf-body],[data-ui-core-body],[data-sav-contact-row-body]'); if (!body) return;
          var slot = body.querySelector('[data-hmdia-field-condition-slot]');
          if (!slot) { slot = node('div', 'hmdia-field-condition-slot'); slot.setAttribute('data-hmdia-field-condition-slot', ''); body.appendChild(slot); }
          if (!slot.children.length) { slot.appendChild(lockedToggle(strings.conditions || 'Conditional fields')); slot.setAttribute('data-hmdia-free-condition', ''); }
        });
      });
    }
    sync();
    new MutationObserver(function (records) { if (records.some(function (r) { return r.addedNodes.length || r.removedNodes.length; })) { clearTimeout(timer); timer = setTimeout(sync, 60); } }).observe(form, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();
