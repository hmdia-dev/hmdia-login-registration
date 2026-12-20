(function () {
  'use strict';

  var layouts = new WeakMap();

  // Keep the standard widget at 70% scale or larger. Narrower slots use compact mode.
  function widgetSize(width) {
    return width < 210 ? 'compact' : 'flexible';
  }

  function availableWidth(slot) {
    return slot.getClientRects().length ? parseFloat(window.getComputedStyle(slot).width) || 0 : 0;
  }

  function fitWidget(slot, width, size) {
    var fitted = size === 'compact' || width < 300;
    if (fitted) {
      var widgetWidth = size === 'compact' ? 150 : 300;
      var widgetHeight = size === 'compact' ? 140 : 65;
      var scale = Math.min(1, width / widgetWidth);
      slot.style.setProperty('--hmdia-turnstile-mount-width', widgetWidth + 'px');
      slot.style.setProperty('--hmdia-turnstile-scale', String(scale));
      slot.style.setProperty('--hmdia-turnstile-height', widgetHeight * scale + 'px');
    }
    slot.classList.toggle('hmdia-turnstile-fitted', fitted);
  }

  function updateWidget(el, layout) {
    var width = availableWidth(layout.slot);
    if (!width || width === layout.width) return;

    var size = widgetSize(width);
    layout.width = width;
    if (size === layout.size) {
      fitWidget(layout.slot, width, size);
      return;
    }

    var id = el.getAttribute('data-ui-widget-id');
    if (id !== null) {
      try {
        window.turnstile.remove(id);
      } catch (error) {
        // Keep the mounted widget and retry the mode switch on a later resize.
        fitWidget(layout.slot, width, layout.size);
        return;
      }
      el.removeAttribute('data-ui-widget-id');
      delete el.dataset.uiCaptchaState;
    }
    layout.render();
  }

  window.HMDIA_Registration_Turnstile_Size = function (el, render) {
    var layout = layouts.get(el);
    if (!layout || layout.slot !== el.parentElement) {
      if (layout && layout.observer) layout.observer.disconnect();
      var slot = document.createElement('div');
      slot.className = 'hmdia-turnstile-slot';
      el.parentElement.insertBefore(slot, el);
      slot.appendChild(el);
      el.classList.add('hmdia-turnstile-mount');
      layout = { slot: slot, framePending: false };
      layouts.set(el, layout);
      if (window.ResizeObserver) {
        layout.observer = new ResizeObserver(function () {
          if (layout.framePending) return;
          layout.framePending = true;
          window.requestAnimationFrame(function () {
            layout.framePending = false;
            if (!el.isConnected || el.parentElement !== layout.slot) {
              layout.observer.disconnect();
              return;
            }
            updateWidget(el, layout);
          });
        });
      }
    }
    layout.render = render;
    if (layout.observer) layout.observer.observe(layout.slot);

    var width = availableWidth(layout.slot);
    if (!width) return null;
    var size = widgetSize(width);
    layout.width = width;
    layout.size = size;
    fitWidget(layout.slot, width, size);
    return size;
  };
}());
