(function () {
  'use strict';

  window.HMDIA_Registration_Builder_Inserter = function (list, menu, options) {
    var gaps = new Map();
    var trigger = null;
    var steps = null;
    var frame = 0;
    var choices = Array.from(menu.querySelectorAll('[data-hmdia-insert-choice]'));
    var stepChoice = menu.querySelector('[data-hmdia-insert-choice="step"]');
    var stepHint = menu.querySelector('[data-hmdia-insert-step-hint]');
    var observer = new ResizeObserver(schedule);
    observer.observe(list);

    list.hmdiaBuilderInserter = { setSteps: function (editor) { steps = editor; schedule(); } };
    list.setAttribute('data-hmdia-builder-inserter', '');
    document.body.appendChild(menu);

    function makeGap(row, container) {
      var gap = document.createElement('div');
      gap.className = 'hmdia-builder-insert-gap' + (row ? '' : ' is-end');
      var control = document.createElement('button');
      control.type = 'button';
      control.className = 'hmdia-builder-insert-button';
      control.setAttribute('data-hmdia-builder-insert', row ? 'between' : 'end');
      control.setAttribute('aria-label', row ? menu.dataset.addBetween : container === list ? menu.dataset.addEnd : menu.dataset.addGroupEnd);
      control.setAttribute('aria-controls', menu.id);
      control.setAttribute('aria-expanded', 'false');
      var icon = document.createElement('span');
      icon.className = 'dashicons dashicons-plus-alt2';
      icon.setAttribute('aria-hidden', 'true');
      control.appendChild(icon);
      gap.appendChild(control);
      control.addEventListener('click', function () {
        if (trigger === control) { close(true); return; }
        close(false);
        trigger = control;
        updateChoices();
        menu.hidden = false;
        control.setAttribute('aria-expanded', 'true');
        positionMenu();
        var first = choices.find(function (choice) { return !choice.disabled; });
        (first || menu).focus({ preventScroll: true });
      });
      return { root: gap, control: control, after: null, before: null, container: container };
    }

    function renderedRows(container) {
      return Array.from(container.children).filter(function (row) {
        return row.matches(options.rows) && window.getComputedStyle(row).display !== 'none';
      });
    }

    function isContainer(node) {
      return node === list || !!(options.containers && node && node.matches(options.containers));
    }

    function render() {
      frame = 0;
      var containers = options.containers ? [list].concat(Array.from(list.querySelectorAll(options.containers))) : [list];
      var retained = new Set();
      containers.forEach(function (container) {
        var rows = renderedRows(container);
        rows.slice(0, -1).concat(null).forEach(function (row, index) {
          var anchor = row || container;
          retained.add(anchor);
          var gap = gaps.get(anchor);
          if (!gap) {
            gap = makeGap(row, container);
            gaps.set(anchor, gap);
            observer.observe(anchor, { box: 'border-box' });
          }
          gap.container = container;
          gap.after = row || rows[rows.length - 1] || null;
          gap.before = row ? rows[index + 1] : null;
          if (row && row.nextElementSibling !== gap.root) row.after(gap.root);
          if (!row && container.lastElementChild !== gap.root) container.appendChild(gap.root);
        });
      });
      gaps.forEach(function (gap, anchor) {
        if (retained.has(anchor)) return;
        if (trigger === gap.control) close(false);
        gap.root.remove();
        observer.unobserve(anchor);
        gaps.delete(anchor);
      });
      gaps.forEach(function (gap, row) {
        if (row === gap.container) return;
        var container = gap.container;
        var next = gap.root.nextElementSibling;
        while (next && (next.matches('.hmdia-builder-insert-gap,.is-add-overlay') || !next.getClientRects().length)) {
          next = next.nextElementSibling;
        }
        var bottom = row.getBoundingClientRect().bottom;
        var center = (bottom + (next ? next.getBoundingClientRect().top : bottom)) / 2;
        gap.root.style.top = (center - container.getBoundingClientRect().top - container.clientTop + container.scrollTop) + 'px';
      });
      if (trigger) {
        updateChoices();
        positionMenu();
      }
    }

    function schedule() {
      if (!frame) frame = window.requestAnimationFrame(render);
    }

    function activeGap() {
      return Array.from(gaps.values()).find(function (gap) { return gap.control === trigger; });
    }

    function updateChoices() {
      var gap = activeGap();
      choices.forEach(function (choice) {
        var type = choice.dataset.hmdiaInsertChoice;
        if (type === 'step') return;
        var reason = choice.dataset.unavailable || (options.choiceUnavailable
          ? options.choiceUnavailable(type, gap && gap.container)
          : type === 'layout' ? options.layoutLimit() : type === 'group' ? options.groupLimit(choice) : options.fieldLimit());
        choice.disabled = !!reason;
        choice.title = reason || '';
      });
      if (!stepChoice || !stepHint) return;
      var stepAvailable = menu.dataset.stepAvailable !== '0';
      var reason = stepAvailable
        ? (steps && gap ? steps.unavailable(gap.after, gap.before, gap.container) : menu.dataset.stepUnavailable)
        : stepChoice.dataset.requiresPro;
      stepChoice.disabled = !!reason;
      stepChoice.title = reason;
      stepHint.textContent = reason;
      stepHint.hidden = !reason || !stepAvailable;
    }

    function owns(target) {
      return !!target && (menu.contains(target) || target === trigger);
    }

    function positionMenu() {
      if (!trigger || !trigger.getClientRects().length || list.closest('[hidden],[inert]')) { close(false); return; }
      var padding = 12;
      var spacing = 6;
      var anchor = trigger.getBoundingClientRect();
      var width = document.documentElement.clientWidth;
      var height = document.documentElement.clientHeight;
      if (anchor.bottom <= 0 || anchor.top >= height) { close(false); return; }
      var popup = menu.getBoundingClientRect();
      var left = Math.min(Math.max(padding, anchor.left), width - popup.width - padding);
      var top = anchor.bottom + spacing;
      if (top + popup.height > height - padding) top = anchor.top - popup.height - spacing;
      menu.style.left = Math.max(padding, left) + 'px';
      menu.style.top = Math.max(padding, top) + 'px';
    }

    function close(returnFocus) {
      if (!trigger) return;
      var previous = trigger;
      trigger = null;
      menu.hidden = true;
      previous.setAttribute('aria-expanded', 'false');
      if (returnFocus && previous.isConnected) previous.focus({ preventScroll: true });
    }

    menu.addEventListener('click', function (event) {
      var choice = event.target.closest('[data-hmdia-insert-choice]');
      var gap = activeGap();
      if (!choice || choice.disabled || !gap) return;
      var type = choice.dataset.hmdiaInsertChoice;
      close(false);
      if (options.insertChoice) {
        options.insertChoice(type, gap.before, gap.control);
      } else if (type === 'step') {
        steps.insert(gap.after, gap.before, gap.container);
      } else if (type === 'layout') {
        options.addLayout(gap.before, gap.container);
      } else {
        var step = steps ? steps.stepFor(gap.after, gap.before, gap.container) : null;
        var row = type !== 'field' && options.addContent ? options.addContent(type, gap.before, gap.container) : options.addField(gap.before, gap.container);
        if (row && type !== 'group' && steps && step) steps.assign(row, step);
      }
    });
    document.addEventListener('pointerdown', function (event) {
      if (trigger && !owns(event.target)) close(false);
    });
    document.addEventListener('focusin', function (event) {
      if (trigger && !owns(event.target)) close(false);
    });
    document.addEventListener('keydown', function (event) {
      if (event.key !== 'Escape' || !trigger || event.defaultPrevented) return;
      event.preventDefault();
      close(true);
    });
    window.addEventListener('resize', schedule);
    window.addEventListener('scroll', positionMenu, true);
    new MutationObserver(function (records) {
      if (records.some(function (record) {
        if (record.type === 'attributes') return isContainer(record.target.parentElement) && record.target.matches(options.rows);
        return isContainer(record.target) && Array.from(record.addedNodes).concat(Array.from(record.removedNodes)).some(function (node) {
          return node.nodeType === 1 && !node.classList.contains('hmdia-builder-insert-gap');
        });
      })) schedule();
    }).observe(list, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'hidden', 'aria-hidden'] });
    render();
  };
})();
