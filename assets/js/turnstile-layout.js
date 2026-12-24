(function () {
  'use strict';

  var layouts = new WeakMap();
  var widgetWidth = 300;
  var widgetHeight = 65;

  function availableWidth(slot) {
    return slot.getClientRects().length ? parseFloat(window.getComputedStyle(slot).width) || 0 : 0;
  }

  function fitWidget(layout, width) {
    var slot = layout.slot;
    layout.width = width;
    if (width < widgetWidth) {
      var scale = width / widgetWidth;
      slot.style.setProperty('--hmdia-turnstile-mount-width', widgetWidth + 'px');
      slot.style.setProperty('--hmdia-turnstile-scale', String(scale));
      slot.style.setProperty('--hmdia-turnstile-height', widgetHeight * scale + 'px');
    }
    slot.classList.toggle('hmdia-turnstile-fitted', width < widgetWidth);
  }

  function updateWidget(layout) {
    var width = availableWidth(layout.slot);
    if (!width || width === layout.width) return;

    // Render a previously hidden form once. Resizing a mounted challenge keeps its token.
    if (!layout.width) layout.render();
    else fitWidget(layout, width);
  }

  if (!window.ResizeObserver) {
    window.addEventListener('resize', function () {
      document.querySelectorAll('.hmdia-turnstile-mount').forEach(function (el) {
        var layout = layouts.get(el);
        if (layout && layout.slot === el.parentElement) updateWidget(layout);
      });
    });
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
            updateWidget(layout);
          });
        });
      }
    }
    layout.render = render;
    if (layout.observer) layout.observer.observe(layout.slot);

    var width = availableWidth(layout.slot);
    if (!width) return null;
    fitWidget(layout, width);
    return 'flexible';
  };
}());
