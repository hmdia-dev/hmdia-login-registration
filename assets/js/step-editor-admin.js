(function () {
  'use strict';

  window.HMDIA_Pro_StepEditor = function (list, flow, options) {
    var marker = '[data-hmdia-pro-flow-break]';
    var layout = '[data-ui-registration-layout-row],[data-sav-contact-layout-row]';
    var sharedInserter = !!(list && list.hmdiaBuilderInserter);
    var fields = [];
    var displayed = [];
    var placement = [];
    var renderedState = '';
    var countMarkers = 0;
    var addMarkers = [];
    var activeDrag = null;
    var resizeObserver = !sharedInserter && typeof ResizeObserver === 'function' ? new ResizeObserver(positionAddMarkers) : null;

    if (list) list.classList.add('hmdia-pro-flow-break-list');

    function stepLabel(step) {
      return options.strings.stepNumber.replace('%d', step);
    }

    function stepFor(key) {
      return flow.assignments[key] || 1;
    }

    function titleFor(step) {
      return flow.steps[step - 1] || stepLabel(step);
    }

    function node(tag, className, text) {
      var element = document.createElement(tag);
      element.className = className;
      if (text) element.textContent = text;
      return element;
    }

    function button(text, attribute, action, className) {
      var control = node('button', className || 'hmdia-pro-condition-button', text);
      control.type = 'button';
      control.setAttribute('data-hmdia-pro-flow-break-' + attribute, '');
      control.addEventListener('click', action);
      return control;
    }

    function markerNode() {
      var element = node('div', 'hmdia-pro-flow-break');
      element.setAttribute('data-hmdia-pro-flow-break', '');
      return element;
    }

    function layoutFor(row) {
      var container = row && row.closest(layout);
      return container && (!options.containers || container.closest(options.containers) === row.closest(options.containers)) ? container : null;
    }

    function mount(element, row, previous) {
      var container = layoutFor(row);
      var anchor = container && layoutFor(previous) !== container ? container : row;
      if (anchor) anchor.before(element);
      else list.appendChild(element);
    }

    function mountAdd(element, row, previous) {
      var container = previous.closest(layout);
      var insideLayout = container && row.closest(layout) === container;
      var before = insideLayout ? previous : container || previous;
      var after = insideLayout ? row : row.closest(layout) || row;
      if (insideLayout) {
        row.before(element);
      } else {
        // Inactive Registration rows can still be visible in the builder.
        // Keep the button directly after its field in that case as well.
        for (var sibling = before.nextElementSibling; sibling && sibling !== after; sibling = sibling.nextElementSibling) {
          if (sibling.matches(options.rowSelector + ',' + layout) && sibling.getClientRects().length) {
            after = sibling;
            break;
          }
        }
        before.after(element);
      }
      element.classList.add('is-add-overlay');
      addMarkers.push({ element: element, before: before, after: after, insideLayout: insideLayout });
    }

    function positionAddMarkers() {
      // Read all geometry first so repositioning does not force repeated layouts.
      var positions = addMarkers.map(function (marker) {
        var host = marker.element.offsetParent;
        if (!host || !marker.before.getClientRects().length || !marker.after.getClientRects().length) return null;
        var bounds = host.getBoundingClientRect();
        var before = marker.before.getBoundingClientRect();
        var after = marker.after.getBoundingClientRect();
        var left, top;
        if (marker.insideLayout && before.top < after.bottom && after.top < before.bottom) {
          left = before.left < after.left ? (before.right + after.left) / 2 : (after.right + before.left) / 2;
          top = (Math.max(before.top, after.top) + Math.min(before.bottom, after.bottom)) / 2;
        } else {
          left = (Math.max(before.left, after.left) + Math.min(before.right, after.right)) / 2;
          top = (before.bottom + after.top) / 2;
        }
        return { left: left - bounds.left - host.clientLeft + host.scrollLeft, top: top - bounds.top - host.clientTop + host.scrollTop };
      });
      addMarkers.forEach(function (marker, index) {
        var point = positions[index];
        if (point) {
          marker.element.style.left = point.left + 'px';
          marker.element.style.top = point.top + 'px';
        }
        marker.element.classList.toggle('is-positioned', !!point);
      });
    }

    function textForStep(step) {
      var label = stepLabel(step);
      var title = titleFor(step);
      return title === label ? label : label + ' · ' + title;
    }

    function focusAcrossList(control) {
      if (!control) return;
      control.focus({ preventScroll: true });
      control.scrollIntoView({ block: 'nearest' });
    }

    function focusStep(step) {
      var divider = list.querySelector(marker + '[data-step-index="' + step + '"]');
      focusAcrossList(divider && divider.querySelector('[data-hmdia-pro-flow-break-preview]'));
    }

    function rowIndex(before, container) {
      var pastContainer = !before && options.containers && container && container !== list;
      var anchor = pastContainer ? container : before;
      if (!anchor) return displayed.length;
      var index = displayed.findIndex(function (item) {
        if (pastContainer) {
          return !container.contains(item.row) && !!(container.compareDocumentPosition(item.row) & Node.DOCUMENT_POSITION_FOLLOWING);
        }
        var row = layoutFor(item.row) || item.row;
        return before.contains(item.row) || row === before || !!(before.compareDocumentPosition(row) & Node.DOCUMENT_POSITION_FOLLOWING);
      });
      return index === -1 ? displayed.length : index;
    }

    function hasTrailingStep() {
      return flow.steps.length > 1 && !displayed.some(function (item) {
        return stepFor(item.key) === flow.steps.length;
      });
    }

    function existingBreak(index) {
      var previous = displayed[index - 1];
      var next = displayed[index];
      if (next) return stepFor(previous.key) !== stepFor(next.key) ? stepFor(next.key) : 0;
      return hasTrailingStep() ? flow.steps.length : 0;
    }

    function unavailable(after, before, container) {
      if (!options.canAdd) return options.strings.stepRequiresPro;
      if (options.toggle && !flow.enabled) return options.strings.stepEnable;
      var index = rowIndex(before, container);
      if (!after || !displayed[index - 1]) return options.strings.stepNeedsPreviousField;
      var atBreak = existingBreak(index);
      if (atBreak) return flow.enabled ? options.strings.stepAlreadyStarts : '';
      if (flow.steps.length >= options.maxSteps && flow.enabled) return options.strings.stepLimit.replace('%d', options.maxSteps);
      return '';
    }

    function selectStep(step) {
      render();
      options.change(step);
      markPreview(step);
      focusStep(step);
    }

    function insertStep(index) {
      if (!options.canAdd || !displayed[index - 1]) return;
      if (!flow.enabled) {
        if (options.toggle) return;
        flow.enabled = 1;
        // An existing paused layout keeps its saved names and assignments.
        var atBreak = existingBreak(index);
        if (atBreak || flow.steps.length >= options.maxSteps) {
          selectStep(atBreak || stepFor(displayed[index - 1].key));
          return;
        }
      }
      if (flow.steps.length >= options.maxSteps) return;
      var step = stepFor(displayed[index - 1].key);
      if (!flow.steps.length) flow.steps.push(stepLabel(1));
      flow.steps.splice(step, 0, stepLabel(step + 1));
      var suffix = new Set(displayed.slice(index).map(function (item) { return item.key; }));
      fields.forEach(function (field) {
        var current = stepFor(field.key);
        flow.assignments[field.key] = current > step || (current === step && suffix.has(field.key)) ? current + 1 : current;
      });
      selectStep(step + 1);
    }

    function removeStep(step) {
      if (flow.steps.length <= 2) {
        flow.steps.length = 0;
        flow.assignments = Object.create(null);
        if (!options.toggle) flow.enabled = 0;
      } else {
        flow.steps.splice(step - 1, 1);
        fields.forEach(function (field) {
          var current = stepFor(field.key);
          if (current >= step) flow.assignments[field.key] = current - 1;
        });
      }
      render();
      options.change(step - 1);
      if (flow.steps.length) {
        markPreview(step - 1);
        focusStep(step - 1);
      } else {
        focusAcrossList(list.querySelector('[data-hmdia-builder-insert],[data-hmdia-pro-flow-break-add]') || options.toggle);
      }
    }

    function addControl(index) {
      var item = displayed[index];
      var control = button('', 'add', function () { insertStep(index + 1); }, 'hmdia-pro-flow-break-add');
      var label = options.strings.addStepAfter.replace('%s', function () { return item.label; });
      control.title = label;
      control.setAttribute('aria-label', label);
      control.setAttribute('data-step-after', item.key);
      var icon = node('span', 'dashicons dashicons-plus-alt2');
      icon.setAttribute('aria-hidden', 'true');
      control.appendChild(icon);
      var element = markerNode();
      element.appendChild(control);
      return element;
    }

    function markPreview(step) {
      list.querySelectorAll('[data-hmdia-pro-flow-break-preview]').forEach(function (control) {
        var active = control.closest(marker).getAttribute('data-step-index') === String(step);
        if (active) control.setAttribute('aria-current', 'step');
        else control.removeAttribute('aria-current');
      });
    }

    function stepStyleToggle() {
      var picker = node('div', 'hmdia-pro-step-style');
      picker.setAttribute('data-hmdia-step-style', '');
      picker.setAttribute('role', 'group');
      picker.setAttribute('aria-label', options.strings.stepStyle);
      var choices = [
        ['progress', options.strings.progressStyle],
        ['numbered', options.strings.numberedStyle]
      ];
      var controls = choices.map(function (choice) {
        var control = node('button', 'hmdia-pro-step-style-choice', choice[1]);
        control.type = 'button';
        control.setAttribute('data-hmdia-step-style-value', choice[0]);
        control.addEventListener('click', function () {
          if (options.styleInput.value === choice[0]) return;
          options.styleInput.value = choice[0];
          setPressed();
          options.styleInput.dispatchEvent(new Event('change', { bubbles: true }));
          options.onStyleChange();
        });
        picker.appendChild(control);
        return control;
      });
      function setPressed() {
        controls.forEach(function (control) {
          control.setAttribute('aria-pressed', String(control.getAttribute('data-hmdia-step-style-value') === options.styleInput.value));
        });
      }
      setPressed();
      return picker;
    }

    function divider(step) {
      var element = markerNode();
      if (step === 1) element.classList.add('is-primary-step');
      element.setAttribute('data-step-index', String(step));
      var bar = node('div', 'hmdia-pro-flow-break-divider');
      var preview = button(textForStep(step), 'preview', function () { markPreview(step); options.preview(step); }, 'hmdia-pro-flow-break-name');
      preview.title = options.strings.previewStep.replace('%s', function () { return textForStep(step); });
      var edit = button(options.strings.renameStep, 'edit', showEditor);
      edit.setAttribute('aria-label', options.strings.renameNamedStep.replace('%s', function () { return titleFor(step); }));
      edit.setAttribute('aria-expanded', 'false');
      bar.appendChild(preview);
      if (step === 1 && options.styleInput) bar.appendChild(stepStyleToggle());
      bar.appendChild(edit);

      if (step > 1) {
        var remove = button(options.strings.removeStep, 'remove', function () { removeStep(step); }, 'hmdia-pro-condition-button is-remove');
        remove.setAttribute('aria-label', options.strings.removeNamedStep.replace('%s', function () { return titleFor(step); }));
        bar.appendChild(remove);
      }

      var editor = node('div', 'hmdia-pro-flow-break-rename');
      editor.id = options.id + '-rename-' + step;
      editor.hidden = true;
      edit.setAttribute('aria-controls', editor.id);
      var input = node('input', '');
      input.type = 'text';
      input.maxLength = 120;
      input.setAttribute('data-hmdia-pro-flow-break-name-input', '');
      input.setAttribute('aria-label', options.strings.stepName);

      function hideEditor() {
        editor.hidden = true;
        edit.setAttribute('aria-expanded', 'false');
        edit.focus();
      }

      function showEditor() {
        if (!editor.hidden) { hideEditor(); return; }
        input.value = titleFor(step);
        input.setCustomValidity('');
        editor.hidden = false;
        edit.setAttribute('aria-expanded', 'true');
        input.focus();
        input.select();
      }

      function commit() {
        var title = Array.from(input.value.trim()).slice(0, 60).join('');
        if (!title) {
          input.setCustomValidity(options.strings.stepNameRequired);
          input.reportValidity();
          input.setCustomValidity('');
          return;
        }
        if (title !== flow.steps[step - 1]) {
          flow.steps[step - 1] = title;
          render();
          options.change(step);
          markPreview(step);
          focusStep(step);
        } else hideEditor();
      }

      editor.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && event.target === input) {
          event.preventDefault();
          commit();
        } else if (event.key === 'Escape') {
          event.preventDefault();
          hideEditor();
        }
      });
      editor.append(input, button(options.strings.saveStepName, 'save', commit), button(options.strings.cancelStepName, 'cancel', hideEditor));
      element.append(bar, editor);
      return element;
    }

    function continuation(step) {
      var element = markerNode();
      element.setAttribute('data-step-continuation', String(step));
      element.appendChild(node('span', 'hmdia-pro-flow-field-step', options.strings.continuedStep.replace('%s', function () { return textForStep(step); })));
      return element;
    }

    function stepAtPosition(item) {
      var step = 1;
      list.querySelectorAll(marker).forEach(function (divider) {
        if (item.compareDocumentPosition(divider) & Node.DOCUMENT_POSITION_PRECEDING) {
          var index = divider.getAttribute('data-step-index') || divider.getAttribute('data-step-continuation');
          if (index) step = Number(index);
        }
      });
      return step;
    }

    if (list && options.dragHandleSelector) {
      list.addEventListener('dragstart', function (event) {
        if (!flow.enabled || flow.steps.length < 2) return;
        var handle = event.target.closest(options.dragHandleSelector);
        if (!handle) return;
        var item = handle.closest(options.rowSelector + ',' + layout);
        if (item) activeDrag = { item: item, step: stepAtPosition(item) };
      });

      list.addEventListener('dragover', function (event) {
        if (!activeDrag) return;
        var divider = event.target.closest(marker + '[data-step-index]');
        if (!divider || activeDrag.item.contains(divider)) return;
        var container = divider.parentElement;
        if (container !== list && (!options.containers || !container.matches(options.containers))) return;
        if (options.allowsMove && !options.allowsMove(activeDrag.item, container)) return;
        event.preventDefault();
        if (divider.nextElementSibling !== activeDrag.item) divider.after(activeDrag.item);
      });

      function finishStepDrag() {
        if (!activeDrag) return;
        var drag = activeDrag;
        activeDrag = null;
        if (!list.contains(drag.item)) return;

        // The builder has placed the row. Read the dividers before refreshing them
        // from the new assignments, including moves that leave field order intact.
        var step = stepAtPosition(drag.item);
        var moved = displayed.filter(function (field) {
          return drag.item.contains(field.row) && stepFor(field.key) !== step;
        });
        var movedSteps = new Set(displayed.filter(function (field) { return drag.item.contains(field.row); }).map(function (field) { return stepFor(field.key); }));
        var containsGroup = options.containers && (drag.item.matches('[data-sav-contact-group-row]') || drag.item.querySelector('[data-sav-contact-group-row]'));
        if (step !== drag.step && moved.length && (!containsGroup || movedSteps.size === 1)) {
          moved.forEach(function (field) { flow.assignments[field.key] = step; });
          options.refresh();
          options.change(step);
          markPreview(step);
        } else {
          options.refresh();
        }
      }

      // Finish after the form builder has finalized the drop.
      var form = list.closest('form');
      form.addEventListener('drop', finishStepDrag);
      form.addEventListener('dragend', finishStepDrag);
    }

    function render() {
      if (!list) return;
      var byRow = new Map();
      fields.forEach(function (field) {
        var row = options.rowFor(field.key);
        if (row) byRow.set(row, field);
      });
      var rows = Array.from(list.querySelectorAll(options.rowSelector)).filter(function (row) { return byRow.has(row); });
      var ordered = rows.map(function (row) {
        var field = byRow.get(row);
        return { row: row, key: field.key, label: field.label };
      });
      var parents = rows.map(function (row) { return row.parentElement; });
      var state = JSON.stringify([flow.enabled, flow.steps, ordered.map(function (item) { return [item.key, item.label, stepFor(item.key)]; })]);
      var markers = list.querySelectorAll(marker);
      if (state === renderedState && displayed.length === rows.length && displayed.every(function (item, index) {
        return item.row === rows[index] && placement[index] === parents[index];
      }) && markers.length === countMarkers) return;

      displayed = ordered;
      placement = parents;
      renderedState = state;
      markers.forEach(function (existing) { existing.remove(); });
      countMarkers = 0;
      addMarkers = [];
      if (resizeObserver) resizeObserver.disconnect();
      if (!flow.enabled) return;
      if (options.guidance) {
        options.guidance.textContent = flow.steps.length >= options.maxSteps ? options.strings.stepLimit.replace('%d', options.maxSteps) :
          (displayed.length < 2 ? options.strings.stepNeedsFields : options.strings.legacyStepGuidance);
      }

      var seen = new Set();
      displayed.forEach(function (item, index) {
        var step = stepFor(item.key);
        var previous = displayed[index - 1];
        if (flow.steps.length && !seen.has(step)) {
          mount(divider(step), item.row, previous && previous.row);
          seen.add(step);
        } else if (previous && step !== stepFor(previous.key)) {
          mount(continuation(step), item.row, previous.row);
        } else if (!sharedInserter && options.canAdd && previous && flow.steps.length < options.maxSteps) {
          mountAdd(addControl(index - 1), item.row, previous.row);
        }
      });

      flow.steps.forEach(function (title, index) {
        if (!seen.has(index + 1)) mount(divider(index + 1));
      });
      countMarkers = list.querySelectorAll(marker).length;
      positionAddMarkers();
      if (resizeObserver && addMarkers.length) {
        var anchors = new Set([list]);
        addMarkers.forEach(function (marker) { anchors.add(marker.before); anchors.add(marker.after); });
        anchors.forEach(function (anchor) { resizeObserver.observe(anchor, { box: 'border-box' }); });
      }
    }

    return {
      isDragging: function () { return activeDrag !== null; },
      sync: function (schema) { fields = options.containers ? schema.filter(function (field) { return field.type !== 'group'; }) : schema; render(); },
      updateView: render,
      unavailable: function (after, before, container) {
        options.refresh();
        return unavailable(after, before, container);
      },
      insert: function (after, before, container) {
        options.refresh();
        if (!unavailable(after, before, container)) insertStep(rowIndex(before, container));
      },
      stepFor: function (after, before, container) {
        if (!flow.steps.length) return null;
        var index = rowIndex(before, container);
        if (!before && index === displayed.length && hasTrailingStep()) return flow.steps.length;
        var field = displayed[index - 1] || displayed[index];
        return field ? stepFor(field.key) : 1;
      },
      assign: function (row, step) {
        var key = options.keyFor(row);
        if (key) flow.assignments[key] = step;
        options.refresh();
      }
    };
  };
})();
