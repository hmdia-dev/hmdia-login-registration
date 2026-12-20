(function () {
  'use strict';
  /** Keep the global policy reversible while making its effect explicit. */
  function initializeMasterConfirmation() {
    var config = window.HMDIA_Registration_TwoFactorUsage;
    var master = document.querySelector('input[type="checkbox"][name="sav[two_factor_enabled]"]');
    if (!config || !master || !master.form) return;
    var form = master.form, strings = config.strings || {}, lastState = master.checked;
    var offConfirmed = false, pendingOffCheck = false, bypass = false, modal = null, savedBackground = [], invoker = null;
    var options = form.querySelector('[data-sav-two-factor-options]');
    var mirror = document.createElement('input');
    mirror.type = 'hidden'; mirror.name = master.name; mirror.value = '1'; mirror.disabled = true;
    mirror.setAttribute('data-sav-2fa-master-pending-retain', '');
    var row = master.closest('.sav-toggle-row');
    if (row && row.parentNode) row.parentNode.insertBefore(mirror, row.nextSibling); else form.appendChild(mirror);
    function activeUsers() {
      return !!config.usageUnavailable || Object.keys(config.methods || {}).some(function (key) { return Number(config.methods[key].count) > 0; });
    }
    function syncOptions() { if (options) options.hidden = !master.checked; }
    function announceRestoration() { syncOptions(); form.dispatchEvent(new Event('change', { bubbles: true })); }
    function focus(element) { if (element && element.focus) { try { element.focus({ preventScroll: true }); } catch (error) { element.focus(); } } }
    function make(tag, className, text) {
      var element = document.createElement(tag);
      if (className) element.className = className;
      if (text !== undefined) element.textContent = text;
      return element;
    }
    function buildModal() {
      if (modal) return;
      modal = make('div', 'sav-2fa-master-confirm'); modal.hidden = true; modal.setAttribute('aria-hidden', 'true');
      modal.setAttribute('data-sav-2fa-master-confirm', '');
      var backdrop = make('div', 'sav-2fa-master-confirm-backdrop'); backdrop.setAttribute('data-sav-2fa-master-confirm-cancel', '');
      var dialog = make('section', 'sav-2fa-master-confirm-dialog');
      dialog.setAttribute('role', 'alertdialog'); dialog.setAttribute('aria-modal', 'true');
      dialog.setAttribute('aria-labelledby', 'sav-2fa-master-confirm-title'); dialog.setAttribute('aria-describedby', 'sav-2fa-master-confirm-description');
      var title = make('h2', '', strings.masterConfirmTitle); title.id = 'sav-2fa-master-confirm-title';
      var description = make('p'); description.id = 'sav-2fa-master-confirm-description'; description.setAttribute('data-sav-2fa-master-confirm-description', '');
      var actions = make('div', 'sav-2fa-master-confirm-actions');
      var cancel = make('button', 'sav-2fa-master-confirm-cancel', strings.masterConfirmCancel); cancel.type = 'button'; cancel.setAttribute('data-sav-2fa-master-confirm-cancel', '');
      var approve = make('button', 'sav-2fa-master-confirm-off', strings.masterConfirmOff); approve.type = 'button'; approve.setAttribute('data-sav-2fa-master-confirm-off', '');
      actions.appendChild(cancel); actions.appendChild(approve); dialog.appendChild(title); dialog.appendChild(description); dialog.appendChild(actions);
      modal.appendChild(backdrop); modal.appendChild(dialog); document.body.appendChild(modal);
      modal.querySelectorAll('[data-sav-2fa-master-confirm-cancel]').forEach(function (element) { element.addEventListener('click', function () { closeModal(false); }); });
      approve.addEventListener('click', function () { closeModal(true); });
    }
    function openModal() {
      buildModal();
      if (!modal.hidden) return;
      master.checked = true; lastState = true; pendingOffCheck = false; syncOptions();
      invoker = master;
      modal.querySelector('[data-sav-2fa-master-confirm-description]').textContent = config.usageUnavailable ? strings.masterConfirmUnavailable : strings.masterConfirmMessage;
      modal.hidden = false; modal.setAttribute('aria-hidden', 'false');
      Array.prototype.forEach.call(document.body.children, function (element) {
        if (element === modal || /^(SCRIPT|STYLE|LINK)$/.test(element.tagName)) return;
        savedBackground.push({ element: element, inert: element.hasAttribute('inert') }); element.setAttribute('inert', '');
      });
      document.documentElement.classList.add('sav-2fa-master-confirm-open'); document.body.classList.add('sav-2fa-master-confirm-open');
      focus(modal.querySelector('button[data-sav-2fa-master-confirm-cancel]'));
    }
    function closeModal(confirmed) {
      if (!modal || modal.hidden) return;
      modal.hidden = true; modal.setAttribute('aria-hidden', 'true');
      savedBackground.forEach(function (entry) { if (!entry.inert) entry.element.removeAttribute('inert'); }); savedBackground = [];
      document.documentElement.classList.remove('sav-2fa-master-confirm-open'); document.body.classList.remove('sav-2fa-master-confirm-open');
      master.checked = !confirmed; lastState = master.checked; offConfirmed = !!confirmed; pendingOffCheck = false;
      syncOptions(); focus(invoker); invoker = null;
      if (confirmed) { bypass = true; master.dispatchEvent(new Event('change', { bubbles: true })); bypass = false; }
      if (master.disabled) config.restoreMasterFocus = true;
    }
    master.addEventListener('change', function (event) {
      if (bypass) return;
      if (lastState && !master.checked && activeUsers()) {
        event.stopImmediatePropagation(); master.checked = true; openModal(); return;
      }
      pendingOffCheck = !!(lastState && !master.checked && !offConfirmed && typeof window.fetch === 'function');
      lastState = master.checked;
      if (master.checked) offConfirmed = false;
    }, true);
    form.addEventListener('submit', function (event) {
      if ((modal && !modal.hidden) || (!master.checked && lastState && !offConfirmed && activeUsers())) {
        event.preventDefault(); event.stopImmediatePropagation();
        if (!modal || modal.hidden) { master.checked = true; announceRestoration(); openModal(); }
      }
    }, true);
    document.addEventListener('sav:two-factor-usage-updated', function (event) {
      if (!pendingOffCheck || master.checked || offConfirmed) return;
      pendingOffCheck = false;
      if (activeUsers() || (event.detail && event.detail.error)) { master.checked = true; lastState = true; announceRestoration(); openModal(); }
    });
    document.addEventListener('keydown', function (event) {
      if (!modal || modal.hidden) return;
      if (event.key === 'Escape') { event.preventDefault(); event.stopImmediatePropagation(); closeModal(false); return; }
      if (event.key !== 'Tab') return;
      var buttons = modal.querySelectorAll('button'); var first = buttons[0], last = buttons[buttons.length - 1];
      if (event.shiftKey && (document.activeElement === first || !modal.contains(document.activeElement))) { event.preventDefault(); focus(last); }
      else if (!event.shiftKey && (document.activeElement === last || !modal.contains(document.activeElement))) { event.preventDefault(); focus(first); }
    }, true);
    document.addEventListener('focusin', function (event) { if (modal && !modal.hidden && !modal.contains(event.target)) focus(modal.querySelector('button[data-sav-2fa-master-confirm-cancel]')); });
  }
  function initialize() {
    var config = window.HMDIA_Registration_TwoFactorUsage;
    if (!config || !config.ajaxUrl || !config.nonce || typeof window.fetch !== 'function') return;
    var rows = Array.prototype.slice.call(document.querySelectorAll('[data-sav-2fa-method]'));
    var drawer = document.querySelector('[data-sav-2fa-drawer]');
    if (!rows.length || !drawer) return;
    var form = rows[0].closest('form');
    var master = form && form.querySelector('[name="sav[two_factor_enabled]"]');
    var status = form && form.querySelector('[data-sav-2fa-usage-status]');
    var strings = config.strings || {};
    var methods = config.methods || {};
    var accepted = {}, usageRequest = null, usageGeneration = 0, pending = false;
    var usersRequest = null, usersGeneration = 0, activeMethod = '', page = 1, pages = 1;
    var invoker = null, background = [], closeTimer = 0, focusTimer = 0, searchTimer = 0;
    var dialog = drawer.querySelector('[role="dialog"]');
    var closeButton = drawer.querySelector('button[data-sav-2fa-close]');
    var search = drawer.querySelector('[data-sav-2fa-users-search]');
    var list = drawer.querySelector('[data-sav-2fa-users-list]');
    var message = drawer.querySelector('[data-sav-2fa-users-message]');
    var retry = drawer.querySelector('[data-sav-2fa-retry]');
    var pagination = drawer.querySelector('[data-sav-2fa-pagination]');
    var previous = drawer.querySelector('[data-sav-2fa-previous]');
    var next = drawer.querySelector('[data-sav-2fa-next]');
    document.body.appendChild(drawer);

    function numberText(value, one, many) { return String(value === 1 ? one : many).replace('%d', String(value)); }
    function setStatus(text, error) {
      if (!status) return;
      status.hidden = !text;
      status.textContent = text || '';
      status.classList.toggle('is-error', !!error);
      status.setAttribute('role', error ? 'alert' : 'status');
    }
    function proposedSettings() {
      var values = { two_factor_enabled: master && master.checked ? '1' : '0' };
      rows.forEach(function (row) {
        var input = row.querySelector('[data-sav-2fa-toggle]');
        var entry = methods[row.getAttribute('data-sav-2fa-method')];
        if (input && entry && entry.setting) values[entry.setting] = input.checked ? '1' : '0';
      });
      return values;
    }
    function request(action, values, candidate) {
      var controller = window.AbortController ? new AbortController() : null;
      var timer = controller ? window.setTimeout(function () { controller.abort(); }, 30000) : 0;
      var body = new FormData();
      body.set('action', action);
      body.set('nonce', config.nonce);
      Object.keys(values || {}).forEach(function (key) { body.set(key, String(values[key])); });
      Object.keys(candidate || {}).forEach(function (key) { body.set('settings[' + key + ']', String(candidate[key])); });
      var promise = fetch(config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body, signal: controller ? controller.signal : undefined })
        .then(function (response) {
          return response.json().catch(function () { throw new Error(strings.error); }).then(function (result) {
            if (!response.ok || !result || !result.success || !result.data) throw new Error(result && result.data && result.data.message ? result.data.message : strings.error);
            return result.data;
          });
        });
      promise = promise.then(function (data) { window.clearTimeout(timer); return data; }, function (error) { window.clearTimeout(timer); throw error; });
      return { promise: promise, abort: function () { if (controller) controller.abort(); window.clearTimeout(timer); } };
    }
    function updateRows() {
      if (master) {
        master.disabled = pending;
        var masterMirror = form.querySelector('[data-sav-2fa-master-pending-retain]');
        if (masterMirror) masterMirror.disabled = !(pending && master.checked);
      }
      rows.forEach(function (row) {
        var key = row.getAttribute('data-sav-2fa-method');
        var entry = methods[key] || {};
        var input = row.querySelector('[data-sav-2fa-toggle]');
        var retained = row.querySelector('[data-sav-2fa-retain]');
        var notice = row.querySelector('[data-sav-2fa-lock]');
        var count = Math.max(0, Number(entry.configured_count === undefined ? entry.count : entry.configured_count) || 0);
        var dependencies = Math.max(0, Number(entry.dependent_count) || 0);
        var primaryBlocked = key === 'passkey' && row.getAttribute('data-sav-passkey-primary-blocked') === '1';
        if (primaryBlocked) input.checked = false;
        var locked = !!(master && master.checked && input.checked && entry.locked);
        row.querySelector('[data-sav-2fa-count]').textContent = numberText(count, strings.user, strings.users);
        row.querySelector('[data-sav-2fa-view]').hidden = count < 1;
        input.disabled = primaryBlocked || pending || locked;
        input.setAttribute('aria-disabled', input.disabled ? 'true' : 'false');
        retained.disabled = primaryBlocked || !(input.disabled && input.checked);
        notice.hidden = !locked;
        notice.textContent = numberText(dependencies, strings.lockedOne, strings.lockedMany);
        row.classList.toggle('is-locked', locked);
      });
      if (!pending && config.restoreMasterFocus && master && !master.disabled) {
        config.restoreMasterFocus = false;
        focusWithoutScroll(master);
      }
    }
    function rememberSelections() {
      rows.forEach(function (row) { accepted[row.getAttribute('data-sav-2fa-method')] = row.querySelector('[data-sav-2fa-toggle]').checked; });
    }
    function checkUsage() {
      if (usageRequest) usageRequest.abort();
      var generation = ++usageGeneration;
      pending = true;
      setStatus(strings.checking, false);
      var candidate = proposedSettings();
      updateRows();
      usageRequest = request('hmdia_2fa_method_usage', {}, candidate);
      usageRequest.promise.then(function (data) {
        if (generation !== usageGeneration) return;
        if (!data.methods || rows.some(function (row) { return !data.methods[row.getAttribute('data-sav-2fa-method')]; })) throw new Error(strings.error);
        methods = data.methods;
        config.methods = methods;
        config.usageUnavailable = false;
        document.dispatchEvent(new CustomEvent('sav:two-factor-usage-updated', { detail: { error: false } }));
        // A fresh count may restore the master while the warning is open.
        // Refresh dependencies for that restored policy before unlocking rows.
        if (candidate.two_factor_enabled === '0' && master && master.checked) { checkUsage(); return; }
        var restored = false;
        rows.forEach(function (row) {
          var key = row.getAttribute('data-sav-2fa-method');
          var input = row.querySelector('[data-sav-2fa-toggle]');
          if (row.getAttribute('data-sav-passkey-primary-blocked') !== '1' && master && master.checked && accepted[key] && !input.checked && methods[key].locked) {
            input.checked = true;
            restored = true;
          }
        });
        if (restored) { if (form) form.dispatchEvent(new Event('change', { bubbles: true })); checkUsage(); return; }
        pending = false;
        rememberSelections();
        updateRows();
        setStatus('', false);
        if (!drawer.hidden) loadUsers(page);
      }).catch(function (error) {
        if (generation !== usageGeneration) return;
        pending = false;
        config.usageUnavailable = true;
        document.dispatchEvent(new CustomEvent('sav:two-factor-usage-updated', { detail: { error: true } }));
        rows.forEach(function (row) { row.querySelector('[data-sav-2fa-toggle]').checked = !!accepted[row.getAttribute('data-sav-2fa-method')]; });
        updateRows();
        setStatus(error && error.name !== 'AbortError' && error.message ? error.message : strings.error, true);
        if (form) form.dispatchEvent(new Event('change', { bubbles: true }));
      });
    }
    rememberSelections();
    updateRows();
    rows.forEach(function (row) {
      row.querySelector('[data-sav-2fa-toggle]').addEventListener('change', checkUsage);
      row.querySelector('[data-sav-2fa-view]').addEventListener('click', function (event) { openDrawer(row.getAttribute('data-sav-2fa-method'), event.currentTarget); });
    });
    if (master) master.addEventListener('change', checkUsage);
    document.addEventListener('sav:passkey-primary-policy-updated', checkUsage);
    if (form) form.addEventListener('submit', function (event) {
      if (!pending) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      setStatus(strings.checking, false);
    }, true);

    function focusWithoutScroll(element) {
      if (!element || !element.focus) return;
      try { element.focus({ preventScroll: true }); } catch (error) { element.focus(); }
    }
    function isolateBackground(on) {
      if (!on) {
        background.forEach(function (entry) { if (!entry.inert) entry.element.removeAttribute('inert'); });
        background = [];
        return;
      }
      if (background.length) return;
      Array.prototype.forEach.call(document.body.children, function (element) {
        if (element === drawer || /^(SCRIPT|STYLE|LINK)$/.test(element.tagName)) return;
        background.push({ element: element, inert: element.hasAttribute('inert') });
        element.setAttribute('inert', '');
      });
    }
    function reducedMotion() { return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches; }
    function openDrawer(method, trigger) {
      activeMethod = method;
      invoker = trigger;
      page = 1;
      search.value = '';
      window.clearTimeout(closeTimer);
      window.clearTimeout(focusTimer);
      drawer.hidden = false;
      drawer.setAttribute('aria-hidden', 'false');
      drawer.querySelector('[data-sav-2fa-users-title]').textContent = String(strings.title).replace('%s', methods[method] && methods[method].label ? methods[method].label : method);
      isolateBackground(true);
      document.documentElement.classList.add('sav-2fa-users-open');
      document.body.classList.add('sav-2fa-users-open');
      drawer.classList.remove('is-open');
      void dialog.offsetWidth;
      window.requestAnimationFrame(function () {
        if (drawer.hidden || !activeMethod) return;
        drawer.classList.add('is-open');
        if (reducedMotion()) focusWithoutScroll(closeButton);
        else focusTimer = window.setTimeout(function () { if (!drawer.hidden && activeMethod) focusWithoutScroll(closeButton); }, 420);
      });
      loadUsers(1);
    }
    function closeDrawer() {
      if (drawer.hidden || !activeMethod) return;
      activeMethod = '';
      usersGeneration += 1;
      if (usersRequest) usersRequest.abort();
      window.clearTimeout(searchTimer);
      window.clearTimeout(focusTimer);
      window.clearTimeout(closeTimer);
      drawer.classList.remove('is-open');
      drawer.setAttribute('aria-hidden', 'true');
      var trigger = invoker;
      invoker = null;
      function finish() {
        drawer.hidden = true;
        isolateBackground(false);
        document.documentElement.classList.remove('sav-2fa-users-open');
        document.body.classList.remove('sav-2fa-users-open');
        if (trigger && document.documentElement.contains(trigger)) {
          var target = trigger;
          if (trigger.hidden || !trigger.getClientRects().length) {
            var row = trigger.closest('[data-sav-2fa-method]');
            target = row && row.querySelector('[data-sav-2fa-toggle]');
            if (!target || target.disabled || !target.getClientRects().length) target = master;
          }
          focusWithoutScroll(target);
        }
      }
      if (reducedMotion()) finish(); else closeTimer = window.setTimeout(finish, 400);
    }
    function node(tag, className, text) {
      var element = document.createElement(tag);
      if (className) element.className = className;
      if (text !== undefined) element.textContent = String(text);
      return element;
    }
    function showUsersMessage(text, error) {
      message.hidden = !text;
      message.textContent = text || '';
      message.setAttribute('role', error ? 'alert' : 'status');
      message.classList.toggle('is-error', !!error);
    }
    function loadUsers(requestedPage) {
      if (!activeMethod) return;
      if (usersRequest) usersRequest.abort();
      var generation = ++usersGeneration;
      page = Math.max(1, requestedPage || 1);
      var term = search.value.trim();
      list.textContent = '';
      list.setAttribute('aria-busy', 'true');
      pagination.hidden = true;
      retry.hidden = true;
      showUsersMessage(strings.loading, false);
      usersRequest = request('hmdia_2fa_method_users', { method: activeMethod, page: page, search: term }, proposedSettings());
      usersRequest.promise.then(function (data) {
        if (generation !== usersGeneration || !activeMethod) return;
        if (!Array.isArray(data.rows)) throw new Error(strings.error);
        list.removeAttribute('aria-busy');
        var methodLabel = methods[activeMethod] && methods[activeMethod].label;
        data.rows.forEach(function (user) {
          var card = node('article', 'sav-2fa-user-card');
          var heading = node('div', 'sav-2fa-user-heading');
          heading.appendChild(node('h3', '', user.name || user.username || ''));
          if (user.dependent) heading.appendChild(node('span', 'sav-2fa-dependent-badge', strings.dependent));
          card.appendChild(heading);
          card.appendChild(node('p', 'sav-2fa-user-username', user.username || ''));
          card.appendChild(node('p', 'sav-2fa-user-email', user.email || ''));
          if (Array.isArray(user.passkey_modes) && user.passkey_modes.length) {
            card.appendChild(node('p', 'sav-2fa-user-methods', user.passkey_modes.join(', ')));
          }
          var other = (Array.isArray(user.methods) ? user.methods : []).filter(function (label) { return label !== methodLabel; });
          card.appendChild(node('p', 'sav-2fa-user-methods', strings.otherMethods + ': ' + (other.length ? other.join(', ') : strings.none)));
          list.appendChild(card);
        });
        showUsersMessage(data.rows.length ? '' : (term ? strings.noResults : strings.empty), false);
        page = Math.max(1, Number(data.page) || page);
        pages = Math.max(1, Number(data.pages) || 1);
        drawer.querySelector('[data-sav-2fa-page]').textContent = String(strings.page).replace('%1$d', String(page)).replace('%2$d', String(pages));
        previous.disabled = page <= 1;
        next.disabled = page >= pages;
        pagination.hidden = pages <= 1;
      }).catch(function (error) {
        if (generation !== usersGeneration || !activeMethod) return;
        list.removeAttribute('aria-busy');
        showUsersMessage(error && error.name !== 'AbortError' && error.message ? error.message : strings.error, true);
        retry.hidden = false;
      });
    }
    drawer.querySelectorAll('[data-sav-2fa-close]').forEach(function (element) { element.addEventListener('click', closeDrawer); });
    drawer.querySelector('[data-sav-2fa-search]').addEventListener('click', function () { window.clearTimeout(searchTimer); loadUsers(1); });
    retry.addEventListener('click', function () { loadUsers(page); });
    previous.addEventListener('click', function () { if (page > 1) loadUsers(page - 1); });
    next.addEventListener('click', function () { if (page < pages) loadUsers(page + 1); });
    search.addEventListener('input', function () { window.clearTimeout(searchTimer); searchTimer = window.setTimeout(function () { loadUsers(1); }, 300); });
    search.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); window.clearTimeout(searchTimer); loadUsers(1); } });
    document.addEventListener('keydown', function (event) {
      if (drawer.hidden || !activeMethod) return;
      if (event.key === 'Escape') { event.preventDefault(); closeDrawer(); return; }
      if (event.key !== 'Tab') return;
      var focusable = Array.prototype.filter.call(dialog.querySelectorAll('button,input,[tabindex="0"]'), function (element) { return !element.disabled && !element.hidden && element.getClientRects().length; });
      if (!focusable.length) { event.preventDefault(); focusWithoutScroll(dialog); return; }
      var first = focusable[0], last = focusable[focusable.length - 1];
      if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) { event.preventDefault(); focusWithoutScroll(last); }
      else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) { event.preventDefault(); focusWithoutScroll(first); }
    }, true);
    document.addEventListener('focusin', function (event) { if (!drawer.hidden && activeMethod && !dialog.contains(event.target)) focusWithoutScroll(closeButton); });
  }
  function start() { initializeMasterConfirmation(); initialize(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
