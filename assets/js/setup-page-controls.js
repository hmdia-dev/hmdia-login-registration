'use strict';

document.querySelectorAll('[data-sav-create-confirm]').forEach(function (form) {
  form.addEventListener('submit', function (event) {
    if (form.hasAttribute('aria-busy') || !window.confirm(form.getAttribute('data-sav-create-confirm'))) {
      event.preventDefault();
      return;
    }
    form.setAttribute('aria-busy', 'true');
  });
});

document.querySelectorAll('[data-hmdia-copy]').forEach(function (button) {
  var timer;
  var label = button.getAttribute('aria-label');
  var icon = button.querySelector('.dashicons');
  function copied() {
    clearTimeout(timer);
    button.classList.add('is-copied');
    var pageText = window.HMDIA_Registration_Admin || window.hmdiaRegistrationWizardSelect || {};
    button.title = pageText.pageCopied || 'Copied';
    button.setAttribute('aria-label', button.title);
    icon.className = 'dashicons dashicons-yes-alt';
    timer = setTimeout(function () {
      button.classList.remove('is-copied');
      button.title = label;
      button.setAttribute('aria-label', label);
      icon.className = 'dashicons dashicons-clipboard';
    }, 2000);
  }
  button.addEventListener('click', function () {
    var target = button.parentNode.querySelector(button.dataset.hmdiaCopy === 'url' ? '[data-sav-page-view-text]' : 'code');
    if (!target || !target.textContent) return;
    function selectText() {
      var range = document.createRange();
      range.selectNodeContents(target);
      var selection = window.getSelection();
      if (!selection) return;
      selection.removeAllRanges();
      selection.addRange(range);
      try {
        if (document.execCommand('copy')) {
          copied();
          selection.removeAllRanges();
        }
      } catch (error) { /* Leave the text selected for manual copying. */ }
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(target.textContent).then(copied, selectText);
    } else selectText();
  });
});

// Reusable option help popovers across settings fields.
(function () {
  var toggles = [];
  var helpIndex = 0;

  function getPopover(toggle) {
    var id = toggle.getAttribute('aria-controls');
    return id ? document.getElementById(id) : null;
  }

  function positionHelp(toggle, popover) {
    if (!toggle || !popover || popover.hidden) return;
    var viewportPadding = 12;
    var gap = 8;
    var width = Math.min(430, Math.max(240, window.innerWidth - (viewportPadding * 2)));
    popover.style.width = width + 'px';
    popover.style.maxHeight = Math.max(80, window.innerHeight - (viewportPadding * 2)) + 'px';
    var toggleRect = toggle.getBoundingClientRect();
    var popoverRect = popover.getBoundingClientRect();
    var left = Math.min(Math.max(viewportPadding, toggleRect.left), window.innerWidth - popoverRect.width - viewportPadding);
    var top = toggleRect.bottom + gap;
    if (top + popoverRect.height > window.innerHeight - viewportPadding) {
      top = toggleRect.top - popoverRect.height - gap;
    }
    if (top < viewportPadding) top = viewportPadding;
    popover.style.left = Math.round(left) + 'px';
    popover.style.top = Math.round(top) + 'px';
  }

  function closeHelp(toggle, restoreFocus) {
    var popover = getPopover(toggle);
    if (!popover) return;
    popover.hidden = true;
    toggle.setAttribute('aria-expanded', 'false');
    if (restoreFocus) toggle.focus();
  }

  function closeOthers(exceptToggle) {
    toggles.forEach(function (item) {
      if (item !== exceptToggle) closeHelp(item, false);
    });
  }

  function bindHelp(toggle) {
    if (toggle.hasAttribute('data-sav-info-bound')) return;
    var wrapper = toggle.closest('[data-sav-info-help]');
    var popover = wrapper ? wrapper.querySelector('[data-sav-info-popover]') : getPopover(toggle);
    if (!popover) return;
    toggle.setAttribute('data-sav-info-bound', '1');
    // Dynamic designers and drawers may clone markup or load another PHP response.
    // Give each live popover a unique ID before moving it out of clipped panels.
    helpIndex++;
    popover.id = 'sav-live-info-' + helpIndex;
    toggle.setAttribute('aria-controls', popover.id);
    toggles.push(toggle);
    // Keep help inside a modal's active surface rather than its inert background.
    var helpModal = toggle.closest('[data-hmdia-user-create]');
    (helpModal || document.body).appendChild(popover);

    toggle.addEventListener('keydown', function (event) {
      if (toggle.tagName === 'BUTTON' || (event.key !== 'Enter' && event.key !== ' ')) return;
      event.preventDefault();
      event.stopPropagation();
      toggle.click();
    });

    toggle.addEventListener('click', function (event) {
      // Help buttons can live inside setting labels; do not toggle the setting itself.
      event.preventDefault();
      event.stopPropagation();
      var willOpen = popover.hidden;
      closeOthers(toggle);
      popover.hidden = !willOpen;
      toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      if (willOpen) positionHelp(toggle, popover);
    });

    popover.addEventListener('click', function (event) {
      event.preventDefault();
      event.stopPropagation();
    });
  }

  document.querySelectorAll('[data-sav-info-toggle]').forEach(bindHelp);
  new MutationObserver(function (mutations) {
    mutations.forEach(function (mutation) {
      mutation.addedNodes.forEach(function (node) {
        if (node.nodeType !== 1) return;
        if (node.matches('[data-sav-info-toggle]')) bindHelp(node);
        node.querySelectorAll('[data-sav-info-toggle]').forEach(bindHelp);
      });
    });
    toggles = toggles.filter(function (toggle) {
      if (toggle.isConnected) return true;
      var popover = getPopover(toggle);
      if (popover) popover.remove();
      return false;
    });
  }).observe(document.body, { childList: true, subtree: true });

  document.addEventListener('click', function (event) {
    toggles.forEach(function (toggle) {
      var popover = getPopover(toggle);
      if (!popover || popover.hidden) return;
      if (popover.contains(event.target) || toggle.contains(event.target)) return;
      closeHelp(toggle, false);
    });
  });

  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    for (var i = 0; i < toggles.length; i++) {
      var popover = getPopover(toggles[i]);
      if (popover && !popover.hidden) {
        event.preventDefault();
        event.stopPropagation();
        closeHelp(toggles[i], true);
        break;
      }
    }
  }, true);

  function repositionOpenHelp() {
    toggles.forEach(function (toggle) {
      var popover = getPopover(toggle);
      if (popover && !popover.hidden) positionHelp(toggle, popover);
    });
  }
  window.addEventListener('resize', repositionOpenHelp);
  window.addEventListener('scroll', repositionOpenHelp, true);
}());

// Confirm only an off-to-on click. Keep the real setting off until approval.
(function () {
  'use strict';
  document.querySelectorAll('[data-sav-redirect-confirm]').forEach(function (panel) {
    var card = panel.previousElementSibling;
    var toggle = card.querySelector('[data-sav-auth-redirect-toggle], [data-wizard-redirect-toggle]');
    if (!toggle) return;
    var wizard = panel.closest('[data-sav-setup-wizard]');
    var next = wizard && wizard.querySelector('[data-wizard-next]');
    var cancel = panel.querySelector('[data-sav-redirect-cancel]');
    var enable = panel.querySelector('[data-sav-redirect-enable]');
    toggle.setAttribute('aria-controls', panel.id);
    toggle.setAttribute('aria-expanded', 'false');

    function closeWarning() {
      if (panel.hidden) return;
      panel.hidden = true;
      toggle.setAttribute('aria-expanded', 'false');
      if (next) next.disabled = false;
    }

    toggle.addEventListener('click', function (event) {
      // A native checkbox already reflects the proposed state during click.
      if (!toggle.checked) return;
      event.preventDefault();
      panel.hidden = false;
      toggle.setAttribute('aria-expanded', 'true');
      if (next) next.disabled = true;
      // Read out the message without marking Cancel as chosen.
      panel.focus();
    });
    cancel.addEventListener('click', function () {
      closeWarning();
      toggle.focus();
    });
    enable.addEventListener('click', function () {
      if (panel.hidden || toggle.matches(':disabled')) return;
      closeWarning();
      toggle.checked = true;
      toggle.dispatchEvent(new Event('input', { bubbles: true }));
      toggle.dispatchEvent(new Event('change', { bubbles: true }));
      toggle.focus();
    });
    panel.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        cancel.click();
      }
    });
    if (wizard) {
      wizard.addEventListener('click', function (event) {
        if (panel.hidden) return;
        var step = event.target.closest('[data-wizard-progress]');
        if (step && Number(step.getAttribute('data-wizard-progress')) > 2) {
          event.preventDefault();
          event.stopPropagation();
          panel.focus();
        } else if (event.target.closest('[data-wizard-back]') || (step && step.getAttribute('data-wizard-progress') === '1')) {
          closeWarning();
        }
      }, true);
      wizard.addEventListener('submit', function (event) {
        if (panel.hidden) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        cancel.focus();
      }, true);
    }
    if (toggle.form) toggle.form.addEventListener('reset', closeWarning);
  });
}());
