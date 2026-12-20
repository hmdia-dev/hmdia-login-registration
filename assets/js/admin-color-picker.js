(function () {
  'use strict';

  function savNormalizeHex(value) {
    var hex = (value || '').trim();
    if (hex.charAt(0) !== '#') hex = '#' + hex;
    if (/^#[0-9a-fA-F]{3,4}$/.test(hex)) {
      hex = '#' + hex.slice(1).split('').map(function (c) { return c + c; }).join('');
    }
    if (!/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i.test(hex)) return '';
    if (hex.length === 9 && hex.slice(7).toLowerCase() === 'ff') hex = hex.slice(0, 7);
    return hex.toUpperCase();
  }

  function savHexToHsv(hex) {
    var normalized = savNormalizeHex(hex) || '#000000';
    var r = parseInt(normalized.slice(1, 3), 16) / 255;
    var g = parseInt(normalized.slice(3, 5), 16) / 255;
    var b = parseInt(normalized.slice(5, 7), 16) / 255;
    var max = Math.max(r, g, b);
    var min = Math.min(r, g, b);
    var d = max - min;
    var h = 0;
    if (d) {
      if (max === r) h = 60 * (((g - b) / d) % 6);
      else if (max === g) h = 60 * (((b - r) / d) + 2);
      else h = 60 * (((r - g) / d) + 4);
    }
    if (h < 0) h += 360;
    return {
      h: h,
      s: max === 0 ? 0 : d / max,
      v: max,
      alpha: normalized.length === 9 ? parseInt(normalized.slice(7), 16) : 255
    };
  }

  function savHsvToHex(h, sValue, vValue) {
    var s = Math.max(0, Math.min(1, sValue));
    var v = Math.max(0, Math.min(1, vValue));
    var c = v * s;
    var x = c * (1 - Math.abs(((h / 60) % 2) - 1));
    var m = v - c;
    var rp = 0, gp = 0, bp = 0;
    if (h < 60) { rp = c; gp = x; }
    else if (h < 120) { rp = x; gp = c; }
    else if (h < 180) { gp = c; bp = x; }
    else if (h < 240) { gp = x; bp = c; }
    else if (h < 300) { rp = x; bp = c; }
    else { rp = c; bp = x; }
    function channel(value) {
      return Math.round((value + m) * 255).toString(16).padStart(2, '0');
    }
    return ('#' + channel(rp) + channel(gp) + channel(bp)).toUpperCase();
  }

  var colorPickerLabels = window.HMDIA_Registration_Color_Labels || {};
  var savColorPicker = document.createElement('div');
  savColorPicker.id = 'hmdia-registration-color-picker';
  savColorPicker.className = 'sav-color-popover';
  savColorPicker.hidden = true;
  savColorPicker.setAttribute('role', 'dialog');
  savColorPicker.setAttribute('aria-label', colorPickerLabels.colorPickerChoose || 'Choose color');
  savColorPicker.innerHTML = '' +
    '<div class="sav-color-sv" data-sav-picker-sv><span class="sav-color-sv-handle" data-sav-picker-sv-handle></span></div>' +
    '<div class="sav-color-picker-row">' +
      '<span class="sav-color-picker-preview" data-sav-picker-preview aria-hidden="true"></span>' +
      '<div class="sav-color-picker-sliders">' +
        '<div class="sav-color-hue" data-sav-picker-hue><span class="sav-color-hue-handle" data-sav-picker-hue-handle></span></div>' +
        '<label class="sav-color-opacity">' +
          '<span data-sav-picker-opacity-label></span>' +
          '<input type="range" min="0" max="100" step="1" value="100" data-sav-picker-opacity>' +
          '<span data-sav-picker-opacity-value aria-hidden="true"></span>' +
        '</label>' +
      '</div>' +
    '</div>' +
    '<label class="sav-color-picker-hex"><span>HEX</span><input type="text" maxlength="9" spellcheck="false" autocomplete="off" data-sav-picker-hex></label>' +
    '<button type="button" class="button" data-sav-picker-apply hidden></button>';
  document.body.appendChild(savColorPicker);

  var pickerSv = savColorPicker.querySelector('[data-sav-picker-sv]');
  var pickerSvHandle = savColorPicker.querySelector('[data-sav-picker-sv-handle]');
  var pickerHue = savColorPicker.querySelector('[data-sav-picker-hue]');
  var pickerHueHandle = savColorPicker.querySelector('[data-sav-picker-hue-handle]');
  var pickerOpacity = savColorPicker.querySelector('[data-sav-picker-opacity]');
  var pickerOpacityRow = pickerOpacity.closest('label');
  var pickerOpacityValue = savColorPicker.querySelector('[data-sav-picker-opacity-value]');
  var pickerHex = savColorPicker.querySelector('[data-sav-picker-hex]');
  var pickerApply = savColorPicker.querySelector('[data-sav-picker-apply]');
  savColorPicker.querySelector('[data-sav-picker-opacity-label]').textContent = colorPickerLabels.colorPickerOpacity || 'Opacity';
  pickerHex.setAttribute('aria-label', colorPickerLabels.colorPickerHexValue || 'HEX color value');
  var activeColorControl = null;
  var activeColorInput = null;
  var activeColorSwatch = null;
  var pickerState = { h: 0, s: 0, v: 0, alpha: 255 };
  var pickerIsApplying = false;

  function savUpdatePickerUi(preserveHexEntry) {
    var hex = savHsvToHex(pickerState.h, pickerState.s, pickerState.v);
    var alpha = pickerState.alpha;
    var color = alpha === 255 ? hex : hex + alpha.toString(16).padStart(2, '0').toUpperCase();
    var opacity = Math.round(alpha * 100 / 255);
    // Reserve the endpoints for fully transparent and fully opaque colors.
    if (alpha > 0 && alpha < 255) opacity = Math.max(1, Math.min(99, opacity));
    savColorPicker.style.setProperty('--sav-picker-hue', 'hsl(' + pickerState.h + ',100%,50%)');
    savColorPicker.style.setProperty('--sav-picker-color', color);
    savColorPicker.style.setProperty('--sav-picker-opaque-color', hex);
    savColorPicker.style.setProperty('--sav-picker-alpha', alpha / 255);
    pickerOpacity.value = opacity;
    pickerOpacity.setAttribute('aria-valuetext', opacity + '%');
    pickerOpacityValue.textContent = opacity + '%';
    if (!preserveHexEntry) {
      pickerHex.value = color;
      pickerHex.classList.remove('is-invalid');
    }
    pickerSvHandle.style.left = (pickerState.s * 100) + '%';
    pickerSvHandle.style.top = ((1 - pickerState.v) * 100) + '%';
    pickerHueHandle.style.left = ((pickerState.h / 360) * 100) + '%';
    return color;
  }

  function savApplyPickerColor(hex, dispatchChange) {
    var normalized = savNormalizeHex(hex);
    if (!normalized || !activeColorInput || !activeColorSwatch || !pickerApply.hidden) return;
    activeColorInput.value = normalized;
    activeColorInput.classList.remove('is-invalid');
    activeColorSwatch.style.setProperty('--sav-swatch-color', normalized);
    pickerIsApplying = true;
    activeColorInput.dispatchEvent(new Event('input', { bubbles: true }));
    if (dispatchChange) activeColorInput.dispatchEvent(new Event('change', { bubbles: true }));
    pickerIsApplying = false;
  }

  function savPositionColorPicker(anchor) {
    var rect = anchor.getBoundingClientRect();
    savColorPicker.hidden = false;
    var pickerRect = savColorPicker.getBoundingClientRect();
    var left = getComputedStyle(anchor).direction === 'rtl' ? rect.right - pickerRect.width : rect.left;
    var top = rect.bottom + 8;
    if (left + pickerRect.width > window.innerWidth - 12) left = window.innerWidth - pickerRect.width - 12;
    if (left < 12) left = 12;
    if (top + pickerRect.height > window.innerHeight - 12 && rect.top > pickerRect.height + 12) {
      top = rect.top - pickerRect.height - 8;
    }
    top = Math.max(12, Math.min(top, window.innerHeight - pickerRect.height - 12));
    savColorPicker.style.left = Math.round(left) + 'px';
    savColorPicker.style.top = Math.round(top) + 'px';
  }

  function savColorControlHex(control, input) {
    var normalized = savNormalizeHex(input && input.value);
    if (normalized || !control || control.getAttribute('data-sav-color-optional') !== '1') return normalized;
    if (control.hasAttribute('data-sav-contact-separator-color-control')) {
      var designer = control.closest('[data-sav-contact-designer]');
      var preview = designer && designer.querySelector('[data-sav-contact-preview] [data-ui-contact-root]');
      return savNormalizeHex(preview && getComputedStyle(preview).getPropertyValue('--ui-contact-field-border')) ||
        savNormalizeHex(control.getAttribute('data-sav-color-fallback-value'));
    }
    if (control.matches('[data-hfc-separator-color],[data-sav-registration-separator-color]')) return savNormalizeHex(control.getAttribute('data-sav-color-fallback-value'));
    var key = String(control.getAttribute('data-sav-color-fallback-key') || '');
    var panel = control.closest('[data-sav-design-template-panel]');
    if (!panel || !/^[a-z0-9_]+$/.test(key)) return '';
    var fallback = panel.querySelector('[data-sav-color-value][data-sav-design-value="' + key + '"]') || panel.querySelector('[data-sav-design-value="' + key + '"]');
    return savNormalizeHex(fallback && fallback.value) ||
      savNormalizeHex(panel.savDesignPreservedValues && panel.savDesignPreservedValues[key]) ||
      savNormalizeHex(control.getAttribute('data-sav-color-fallback-value'));
  }

  function savOpenColorPicker(control, swatch, input, keyboard) {
    activeColorControl = control;
    activeColorInput = input;
    activeColorSwatch = swatch;
    var applyLabel = control.getAttribute('data-sav-color-apply-label');
    pickerApply.hidden = !applyLabel;
    pickerApply.textContent = applyLabel || '';
    pickerOpacityRow.hidden = !!applyLabel;
    pickerHex.maxLength = applyLabel ? 7 : 9;
    pickerState = savHexToHsv(savColorControlHex(control, input));
    savUpdatePickerUi();
    savPositionColorPicker(control);
    swatch.setAttribute('aria-expanded', 'true');
    if (keyboard) (applyLabel ? pickerHex : pickerOpacity).focus({ preventScroll: true });
  }

  function savCloseColorPicker(restoreFocus) {
    var swatch = activeColorSwatch;
    if (swatch) swatch.setAttribute('aria-expanded', 'false');
    savColorPicker.hidden = true;
    activeColorControl = null;
    activeColorInput = null;
    activeColorSwatch = null;
    if (restoreFocus && swatch) swatch.focus({ preventScroll: true });
  }

  function savSetSvFromPointer(event) {
    var rect = pickerSv.getBoundingClientRect();
    pickerState.s = Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width));
    pickerState.v = 1 - Math.max(0, Math.min(1, (event.clientY - rect.top) / rect.height));
    savApplyPickerColor(savUpdatePickerUi(), false);
  }

  function savSetHueFromPointer(event) {
    var rect = pickerHue.getBoundingClientRect();
    var ratio = Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width));
    pickerState.h = ratio * 360;
    savApplyPickerColor(savUpdatePickerUi(), false);
  }

  [pickerSv, pickerHue].forEach(function (surface) {
    surface.addEventListener('pointerdown', function (event) {
      event.preventDefault();
      surface.setPointerCapture(event.pointerId);
      if (surface === pickerSv) savSetSvFromPointer(event);
      else savSetHueFromPointer(event);
    });
    surface.addEventListener('pointermove', function (event) {
      if (!surface.hasPointerCapture(event.pointerId)) return;
      if (surface === pickerSv) savSetSvFromPointer(event);
      else savSetHueFromPointer(event);
    });
    surface.addEventListener('pointerup', function (event) {
      if (surface.hasPointerCapture(event.pointerId)) surface.releasePointerCapture(event.pointerId);
      if (activeColorInput && pickerApply.hidden) activeColorInput.dispatchEvent(new Event('change', { bubbles: true }));
    });
    surface.addEventListener('pointercancel', function (event) {
      if (surface.hasPointerCapture(event.pointerId)) surface.releasePointerCapture(event.pointerId);
    });
  });

  pickerOpacity.addEventListener('input', function () {
    pickerState.alpha = Math.round(Number(pickerOpacity.value) * 255 / 100);
    savApplyPickerColor(savUpdatePickerUi(), false);
  });
  pickerOpacity.addEventListener('change', function () {
    if (activeColorInput) activeColorInput.dispatchEvent(new Event('change', { bubbles: true }));
  });

  pickerHex.addEventListener('input', function () {
    var normalized = savNormalizeHex(pickerHex.value);
    if (!pickerApply.hidden && normalized.length !== 7) normalized = '';
    pickerHex.classList.toggle('is-invalid', !normalized);
    if (!normalized) return;
    pickerState = savHexToHsv(normalized);
    savUpdatePickerUi(true);
    savApplyPickerColor(normalized, false);
  });
  pickerHex.addEventListener('change', function () {
    var normalized = savNormalizeHex(pickerHex.value);
    if (!normalized || (!pickerApply.hidden && normalized.length !== 7)) return;
    pickerHex.value = normalized;
    pickerHex.classList.remove('is-invalid');
    savApplyPickerColor(normalized, true);
  });
  pickerApply.addEventListener('click', function () {
    var color = savNormalizeHex(pickerHex.value);
    if (!activeColorInput || !/^#[a-f0-9]{6}$/i.test(color)) {
      pickerHex.focus();
      return;
    }
    activeColorInput.value = color;
    activeColorSwatch.style.setProperty('--sav-swatch-color', color);
    activeColorInput.dispatchEvent(new Event('sav-color-apply'));
  });
  pickerHex.addEventListener('keydown', function (event) {
    if (event.key === 'Enter' && !pickerApply.hidden) {
      event.preventDefault();
      pickerApply.click();
    }
  });

  function savInitializeColorControl(control) {
    if (!control || control.getAttribute('data-sav-color-control-ready') === '1') return;
    var swatch = control.querySelector('[data-sav-color-swatch]');
    var valueInput = control.querySelector('[data-sav-color-value]');
    if (!swatch || !valueInput) return;
    control.setAttribute('data-sav-color-control-ready', '1');
    var optional = control.getAttribute('data-sav-color-optional') === '1';

    function updateSwatch(hex) {
      swatch.style.setProperty('--sav-swatch-color', hex || '#000000');
    }
    swatch.setAttribute('aria-haspopup', 'dialog');
    swatch.setAttribute('aria-controls', savColorPicker.id);
    swatch.setAttribute('aria-expanded', 'false');
    swatch.addEventListener('click', function (event) {
      event.preventDefault();
      if (activeColorControl === control && !savColorPicker.hidden) {
        savCloseColorPicker();
        return;
      }
      savOpenColorPicker(control, swatch, valueInput, event.detail === 0);
    });
    valueInput.addEventListener('input', function () {
      var normalized = savNormalizeHex(valueInput.value);
      var inherited = optional && !String(valueInput.value || '').trim();
      valueInput.classList.toggle('is-invalid', !normalized && !inherited);
      if (normalized || inherited) {
        var effective = normalized || savColorControlHex(control, valueInput);
        updateSwatch(effective);
        if (activeColorInput === valueInput && !pickerIsApplying) {
          pickerState = savHexToHsv(effective);
          savUpdatePickerUi();
        }
      }
    });
    valueInput.addEventListener('blur', function () {
      var normalized = savNormalizeHex(valueInput.value);
      if (normalized) {
        valueInput.value = normalized;
        updateSwatch(normalized);
        valueInput.classList.remove('is-invalid');
      } else if (optional && !String(valueInput.value || '').trim()) {
        valueInput.value = '';
        updateSwatch(savColorControlHex(control, valueInput));
        valueInput.classList.remove('is-invalid');
      }
    });
    if (optional) {
      var fallbackKey = String(control.getAttribute('data-sav-color-fallback-key') || '');
      var designPanel = control.closest('[data-sav-design-template-panel]');
      if (designPanel && /^[a-z0-9_]+$/.test(fallbackKey)) {
        function refreshInheritedSwatch(event) {
          if (event.target.getAttribute('data-sav-design-value') !== fallbackKey || String(valueInput.value || '').trim()) return;
          var effective = savColorControlHex(control, valueInput);
          updateSwatch(effective);
          if (activeColorInput === valueInput) {
            pickerState = savHexToHsv(effective);
            savUpdatePickerUi();
          }
        }
        designPanel.addEventListener('input', refreshInheritedSwatch);
        designPanel.addEventListener('change', refreshInheritedSwatch);
      }
    }
    updateSwatch(savColorControlHex(control, valueInput) || '#000000');
  }

  function savInitializeColorControls(scope) {
    if (!scope) return;
    var selector = '[data-sav-hex-color]';
    if (scope === document) {
      document.querySelectorAll(selector).forEach(savInitializeColorControl);
      return;
    }
    if (scope.matches && scope.matches(selector)) savInitializeColorControl(scope);
    if (scope.querySelectorAll) scope.querySelectorAll(selector).forEach(savInitializeColorControl);
  }

  savInitializeColorControls(document);

  document.addEventListener('pointerdown', function (event) {
    if (savColorPicker.hidden) return;
    if (savColorPicker.contains(event.target)) return;
    if (activeColorControl && activeColorControl.contains(event.target)) return;
    savCloseColorPicker();
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && !savColorPicker.hidden) {
      event.preventDefault();
      savCloseColorPicker(true);
    }
  });
  document.addEventListener('focusin', function (event) {
    if (savColorPicker.hidden || savColorPicker.contains(event.target)) return;
    if (activeColorControl && activeColorControl.contains(event.target)) return;
    savCloseColorPicker();
  });
  window.addEventListener('resize', function () {
    if (!savColorPicker.hidden && activeColorControl) savPositionColorPicker(activeColorControl);
  });
  window.addEventListener('scroll', function () {
    if (!savColorPicker.hidden && activeColorControl) savPositionColorPicker(activeColorControl);
  }, true);

  window.HMDIA_Registration_Color_Picker = { normalize: savNormalizeHex, effective: savColorControlHex, bind: savInitializeColorControls };
})();
