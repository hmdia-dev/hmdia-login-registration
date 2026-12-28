(function () {
  'use strict';

  var publicKeySelector = '[data-hmdia-field-public-key]';
  var bound = new WeakSet();
  var validKey = /^[a-z][a-z0-9_]{0,49}$/;

  window.HMDIAFieldRulesPreview = function (row) {
    var input = row.querySelector('[data-hmdia-rule-data]');
    if (!input || input.closest('[data-sav-contact-field-row],[data-ui-custom-field-row]') !== row) return null;
    var data;
    try { data = JSON.parse(input.value); }
    catch (error) { return null; }
    if (!data || typeof data !== 'object' || Array.isArray(data) || !Object.keys(data).length) return null;
    var type = row.querySelector('[data-ui-cf-type],[data-sav-contact-field-type]');
    var key = row.querySelector('[data-ui-cf-key],[data-sav-contact-field-key]');
    var label = row.querySelector('[data-ui-cf-label],[data-sav-contact-field-label]');
    var required = row.querySelector('[data-ui-cf-required],[data-sav-contact-field-required]');
    if (!type || ['hidden', 'file', 'table', 'group'].indexOf(type.value) >= 0) return null;
    data.type = type.value;
    data.key = key ? key.value : '';
    data.label = label ? label.value : '';
    data.required = required && required.checked ? 1 : 0;
    data.preview = 1;
    var now = new Date();
    data.today = new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
    ['countries_allow', 'countries_block', 'preferred'].forEach(function (name) {
      if (typeof data[name] === 'string') data[name] = data[name].toUpperCase().split(/[\s,;]+/).filter(Boolean);
    });
    return data;
  };

  function readKeyList(control, name) {
    try {
      var values = JSON.parse(control.getAttribute('data-hmdia-field-key-' + name) || '[]');
      return Array.isArray(values) ? values : [];
    } catch (error) {
      return [];
    }
  }

  function normalizeKey(value) {
    return value.trim().toLowerCase()
      .replace(/ß/g, 'ss').replace(/æ/g, 'ae').replace(/œ/g, 'oe')
      .replace(/ø/g, 'o').replace(/[đð]/g, 'd').replace(/ł/g, 'l').replace(/þ/g, 'th')
      .normalize('NFKD').replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 50).replace(/_+$/g, '');
  }

  function bindFieldKey(row, options) {
    var key = row.querySelector(publicKeySelector);
    var label = row.querySelector(options.label);
    if (!key || !label || bound.has(key)) return;
    bound.add(key);
    var prefixed = key.hasAttribute('data-hmdia-field-key-prefixes');
    var prefixes = readKeyList(key, 'prefixes');
    var wrapper = key.parentElement;
    var status = wrapper.parentElement.querySelector('[data-hmdia-field-key-status]');
    var isNew = row.hasAttribute('data-hmdia-field-key-new');
    var autoSuggest = isNew;
    var applied = isNew ? '' : key.value;
    var reserved = readKeyList(key, 'reserved');

    function showStatus(message) {
      if (!status) return;
      if (message) key.setAttribute('aria-invalid', 'true');
      else key.removeAttribute('aria-invalid');
      if (prefixed) wrapper.classList.toggle('is-invalid', !!message);
      status.textContent = message;
      status.hidden = !message;
    }

    function suffix(value) {
      return prefixed ? value.replace(/^(?:hmdia_)+/, '') : value;
    }

    function restricted(value) {
      return reserved.indexOf(value) !== -1 || (prefixed && (
        /(?:^|_)(?:capabilities|user_level)$/.test(value) ||
        prefixes.some(function (prefix) { return value.indexOf(prefix) === 0; })
      ));
    }

    function validate(value) {
      var issue = '';
      if (value !== key.getAttribute('data-hmdia-field-key-original') || isNew) {
        if (value.indexOf('-') !== -1) issue = 'hyphen';
        else if (!validKey.test(value)) issue = 'format';
        else if (restricted(value)) issue = 'restricted';
        else if (unavailable(value)) issue = 'duplicate';
      }
      showStatus(issue ? key.getAttribute('data-hmdia-field-key-' + issue) : '');
      return !issue;
    }

    function unavailable(candidate) {
      return options.rows().some(function (other) {
        if (other === row) return false;
        var identity = other.querySelector(options.identity);
        if (identity && identity.value === candidate) return true;
        var otherKey = other.querySelector(publicKeySelector);
        if (!otherKey) return false;
        return otherKey.value === candidate ||
          otherKey.getAttribute('data-hmdia-field-key-original') === candidate ||
          readKeyList(otherKey, 'aliases').indexOf(candidate) !== -1;
      });
    }

    function apply(value) {
      applied = value;
      key.value = value;
    }

    function suggest() {
      if (!autoSuggest) return;
      var base = suffix(normalizeKey(label.value));
      if (!base) base = 'field';
      else if (/^[0-9]/.test(base)) base = ('field_' + base).slice(0, 50);
      if (prefixed && restricted(base)) base = ('field_' + base).slice(0, 50);
      var candidate = base;
      var index = 2;
      while (restricted(candidate) || unavailable(candidate)) {
        var ending = '_' + index++;
        candidate = base.slice(0, 50 - ending.length).replace(/_+$/g, '') + ending;
      }
      apply(candidate);
      showStatus('');
    }

    function commit() {
      var entered = key.value;
      if (entered === applied) return;
      var candidate = suffix(validKey.test(entered) ? entered : normalizeKey(entered));
      if (entered.length > 50 || !validate(candidate)) {
        validate(entered);
        return;
      }
      if (entered !== candidate || !isNew) {
        var prompt = key.getAttribute('data-hmdia-field-key-normalize') || '%s';
        if (!window.confirm(prompt.replace('%s', candidate))) {
          key.value = applied;
          showStatus('');
          return;
        }
      }
      autoSuggest = false;
      apply(candidate);
      showStatus('');
    }

    key.addEventListener('input', function () {
      var value = suffix(key.value);
      if (value !== key.value) key.value = value;
      validate(value);
    });
    key.addEventListener('change', commit);
    key.addEventListener('blur', commit);
    key.addEventListener('keydown', function (event) {
      if (event.key !== 'Enter') return;
      event.preventDefault();
      commit();
    });
    label.addEventListener('input', suggest);
    suggest();
  }

  function registrationRows() {
    return Array.prototype.slice.call(document.querySelectorAll('[data-ui-custom-field-row]'));
  }

  function bindRegistrationKeys() {
    registrationRows().forEach(function (row) {
      bindFieldKey(row, {
        label: '[data-ui-cf-label]',
        identity: '[data-ui-cf-key]',
        rows: registrationRows
      });
    });
  }

  window.HMDIA_Registration_Field_Keys = { bind: bindFieldKey };
  document.addEventListener('DOMContentLoaded', bindRegistrationKeys);
  document.addEventListener('sav:registration-fields-updated', bindRegistrationKeys);
})();

(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    // Keep navigation continuity local to this administrator and installation.
    // An absent or unavailable scope/storage safely uses the first panels.
    var savViewConfig = (window.HMDIA_Registration_Admin || {}).viewState || {};
    var savViewPrefix = /^[a-f0-9]{64}$/.test(savViewConfig.scope || '') ? 'hmdiaRegistrationView:' + savViewConfig.scope + ':' : '';
    var savViewMigrateLegacy = false;
    try { savViewMigrateLegacy = !!savViewPrefix && !!savViewConfig.migrateLegacy && !window.sessionStorage.getItem(savViewPrefix + 'initialized'); } catch (error) {}
    function savReadViewState(key) {
      if (!savViewPrefix) return null;
      try {
        var value = window.sessionStorage.getItem(savViewPrefix + key);
        if (value === null && savViewMigrateLegacy) value = window.sessionStorage.getItem(key);
        return typeof value === 'string' && /^[a-zA-Z0-9_-]{1,128}$/.test(value) ? value : null;
      } catch (error) { return null; }
    }
    function savWriteViewState(key, value) {
      if (!savViewPrefix) return;
      try { window.sessionStorage.setItem(savViewPrefix + key, value); } catch (error) {}
    }
    var settingsForm = document.querySelector('.sav-settings-form');
    var tabs = document.querySelectorAll('.sav-tabs button[data-tab]');
    var panels = document.querySelectorAll('.sav-tab[data-panel]');
    var sidebarTabs = new Map();
    document.querySelectorAll('#toplevel_page_hmdia-registration-settings > .wp-submenu a').forEach(function (link) {
      var destination = new URL(link.href);
      if (destination.origin !== window.location.origin || destination.pathname !== window.location.pathname ||
          destination.search !== '?page=hmdia-registration-settings') return;
      var name = destination.hash ? destination.hash.slice(1) : 'general';
      if (['general', 'forms', 'emails', 'users', 'tools'].indexOf(name) !== -1) sidebarTabs.set(link, name);
    });
    var activeInput = settingsForm ? settingsForm.querySelector('[data-sav-active-tab]') : null;
    var headerActions = document.querySelector('[data-sav-header-actions]');
    var activeToolsSection = 'shortcodes';

    document.querySelectorAll('[data-sav-proxy-settings]').forEach(function (section) {
      var mode = section.querySelector('[data-sav-proxy-mode]');
      var ranges = section.querySelector('[data-sav-proxy-ranges]');
      if (!mode || !ranges) return;
      function updateProxyFields() {
        // Keep the stored addresses in the form when hidden so switching modes
        // never discards an administrator's custom proxy configuration.
        ranges.hidden = mode.value !== 'custom';
      }
      mode.addEventListener('change', updateProxyFields);
      window.addEventListener('pageshow', updateProxyFields);
      updateProxyFields();
    });
    var initialFormDesignerSource = '';
    // The template module assigns this bridge later in the same DOM-ready
    // scope. Existing form previews can then consume template CSS without
    // publishing private settings helpers on window.
    var savRegistrationPreviewDesign = null;
    var savDesignInjectPreviewHtml = function (html) { return html; };
    // Contact Form assigns this bridge after its builder is initialized. The
    // main save path calls it immediately before serializing hidden field keys.
    var savPrepareContactFieldsForSave = function () {};
    function savSetPreviewNativeWidth(element, width) {
      var workspace = element && element.closest('[data-sav-preview-workspace]');
      if (!workspace || !Number.isFinite(width) || width < 0 || width > 1600) return;
      if (width > 0) workspace.style.setProperty('--hmdia-preview-native-width', Math.ceil(width) + 'px');
      else workspace.style.removeProperty('--hmdia-preview-native-width');
    }

    function savSetPreviewFrameSize(frame, height, width) {
      frame.style.height = height + 'px';
      savSetPreviewNativeWidth(frame, width);
    }

    function savSendFormPreviewDevice(frame, stage) {
      if (!frame || !stage || !frame.contentWindow) return;
      var device = stage.classList.contains('is-mobile') ? 'mobile' : 'desktop';
      frame.contentWindow.postMessage({ type: 'savFormPreviewDevice', device: device }, '*');
    }

    var savExpandedPreview = {
      modal: null,
      frame: null,
      title: null,
      sourceFrame: null,
      trigger: null,
      observer: null
    };
    var savPreviewFrameSelector = '[data-sav-form-preview-frame], [data-sav-popup-preview-frame], [data-sav-email-preview-frame], [data-sav-account-preview-frame], [data-sav-design-live-preview-frame]';
    var savFormPreviewStageSelector = '[data-sav-real-preview-stage], [data-sav-popup-preview-stage]';


    var savPreviewDrawer = null;
    var savPreviewWorkspaceSelector = '[data-sav-preview-workspace]';
    var savPreviewToggleSelector = '[data-sav-preview-compact]';
    var savPreviewPanes = Array.from(document.querySelectorAll('.hmdia-preview-drawer'));
    var savDismissedPreviews = new WeakSet();
    var savPreviewDrawerResize = new ResizeObserver(savSyncPreviewDrawer);
    var savPreviewSectionObserver = new MutationObserver(savSyncPreviewDrawer);

    function savSyncPreviewDrawerButtons(pane) {
      pane.closest(savPreviewWorkspaceSelector).querySelectorAll(savPreviewToggleSelector).forEach(function (button) {
        button.setAttribute('aria-controls', pane.id);
        button.setAttribute('aria-expanded', String(pane.open));
      });
    }

    function savSyncPreviewCanvas(frame) {
      if (!frame || !frame.contentWindow) return;
      var style = getComputedStyle(frame);
      var inset = parseFloat(style.getPropertyValue('--hmdia-preview-padding')) / Number(style.zoom);
      if (!Number.isFinite(inset)) return;
      if (frame.getAttribute('sandbox') === 'allow-same-origin') {
        var doc = frame.contentDocument;
        if (doc && doc.body) doc.body.style.setProperty('--hmdia-preview-inset', inset + 'px');
        return;
      }
      frame.contentWindow.postMessage({ type: 'savPreviewCanvasInset', inset: inset }, '*');
    }

    function savPreviewTrigger(workspace) {
      return Array.from(workspace.querySelectorAll(savPreviewToggleSelector)).find(function (button) {
        return button.getClientRects().length > 0;
      });
    }

    function savPreviewUsesPopup(workspace) {
      return getComputedStyle(workspace).getPropertyValue('--hmdia-preview-layout').trim() === 'modal';
    }

    function savOpenPreviewDrawer(pane, trigger) {
      var workspace = pane.closest(savPreviewWorkspaceSelector);
      savPreviewDrawer = { pane: pane, workspace: workspace, trigger: trigger };
      if (savPreviewUsesPopup(workspace)) pane.showModal();
      else pane.setAttribute('open', '');
      savSyncPreviewDrawerButtons(pane);
      savSyncPreviewCanvas(pane.querySelector(savPreviewFrameSelector));
      if (pane.matches('[data-sav-email-live-preview]')) {
        savSyncEmailPreviewWidth(pane);
        savScheduleEmailPreview(pane.closest('[data-email-section-panel]'), 0);
      }
    }

    function savSyncPreviewDrawer() {
      if (savExpandedPreview.modal && savExpandedPreview.modal.open) return;
      var drawer = savPreviewDrawer;
      if (drawer) {
        var trigger = savPreviewTrigger(drawer.workspace);
        if (trigger && drawer.pane.matches(':modal') === savPreviewUsesPopup(drawer.workspace)) return;
        savClosePreviewDrawer(Boolean(trigger && drawer.pane.contains(document.activeElement)));
      }
      var pane = savPreviewPanes.find(function (candidate) {
        if (savDismissedPreviews.has(candidate)) return false;
        var workspace = candidate.closest(savPreviewWorkspaceSelector);
        return workspace.getClientRects().length && !savPreviewUsesPopup(workspace) && savPreviewTrigger(workspace);
      });
      if (pane) savOpenPreviewDrawer(pane, savPreviewTrigger(pane.closest(savPreviewWorkspaceSelector)));
    }

    function savDismissPreviewDrawer() {
      if (!savPreviewDrawer) return;
      if (!savPreviewDrawer.pane.matches(':modal')) savDismissedPreviews.add(savPreviewDrawer.pane);
      savClosePreviewDrawer(true);
    }

    function savClosePreviewDrawer(restoreFocus) {
      var drawer = savPreviewDrawer;
      if (!drawer) return;
      savPreviewDrawer = null;
      drawer.pane.close();
      savSyncPreviewDrawerButtons(drawer.pane);
      if (!restoreFocus) return;
      var trigger = drawer.trigger.getClientRects().length ? drawer.trigger : savPreviewTrigger(drawer.workspace);
      if (trigger) trigger.focus({ preventScroll: true });
    }

    function savAddPreviewDrawerFocusGuards(pane) {
      [true, false].forEach(function (atStart) {
        var guard = document.createElement('span');
        guard.className = 'screen-reader-text hmdia-preview-focus-guard';
        guard.tabIndex = 0;
        guard.addEventListener('focus', function () {
          var controls = Array.from(pane.querySelectorAll('button, a[href], input, select, textarea, iframe, [tabindex]')).filter(function (control) {
            return !control.matches(':disabled, .hmdia-preview-focus-guard') && control.tabIndex >= 0 && control.getClientRects().length;
          });
          var target = atStart ? controls[controls.length - 1] : controls[0];
          if (target) target.focus({ preventScroll: true });
        });
        if (atStart) pane.prepend(guard);
        else pane.append(guard);
      });
    }

    savPreviewPanes.forEach(function (pane, index) {
      var workspace = pane.closest(savPreviewWorkspaceSelector);
      // The WordPress admin menu can change the workspace width on its own.
      savPreviewDrawerResize.observe(workspace.closest('.sav-tab'));
      savPreviewDrawerResize.observe(workspace);
      savPreviewSectionObserver.observe(workspace, { attributes: true, attributeFilter: ['data-active-settings-section'] });
      pane.id = 'hmdia-preview-drawer-' + (index + 1);
      savSyncPreviewDrawerButtons(pane);
      savAddPreviewDrawerFocusGuards(pane);
      pane.addEventListener('load', function (event) {
        if (event.target.matches(savPreviewFrameSelector)) savSyncPreviewCanvas(event.target);
      }, true);
      pane.querySelector('[data-hmdia-preview-close]').addEventListener('click', function () {
        savDismissPreviewDrawer();
      });
      pane.addEventListener('cancel', function (event) {
        event.preventDefault();
        savDismissPreviewDrawer();
      });
      pane.addEventListener('click', function (event) {
        if (event.target !== pane || !pane.matches(':modal')) return;
        var bounds = pane.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right ||
            event.clientY < bounds.top || event.clientY > bounds.bottom) {
          savDismissPreviewDrawer();
        }
      });
    });

    document.addEventListener('click', function (event) {
      var toggle = event.target instanceof Element && event.target.closest(savPreviewToggleSelector);
      if (!toggle) return;
      var pane = document.getElementById(toggle.getAttribute('aria-controls'));
      if (!pane) return;
      if (pane.open) {
        savDismissPreviewDrawer();
        return;
      }
      savClosePreviewDrawer(false);
      if (!savPreviewUsesPopup(pane.closest(savPreviewWorkspaceSelector))) savDismissedPreviews.delete(pane);
      savOpenPreviewDrawer(pane, toggle);
    });

    function savEnsureExpandedPreviewModal() {
      if (savExpandedPreview.modal && savExpandedPreview.modal.isConnected) return savExpandedPreview.modal;
      var modal = document.createElement('dialog');
      var labels = (window.HMDIA_Registration_Admin || {}).previewDialogText || {};
      modal.className = 'sav-preview-modal';
      modal.setAttribute('data-sav-preview-modal', '');
      modal.setAttribute('aria-hidden', 'true');
      modal.setAttribute('aria-modal', 'true');
      modal.setAttribute('aria-labelledby', 'sav-expanded-preview-title');
      modal.hidden = true;
      modal.innerHTML = '<button type="button" class="sav-preview-modal-backdrop" data-sav-preview-modal-close tabindex="-1"></button>' +
        '<section class="sav-preview-modal-dialog">' +
          '<span class="screen-reader-text" data-sav-preview-focus-start tabindex="0"></span>' +
          '<header class="sav-preview-modal-header"><strong id="sav-expanded-preview-title" data-sav-preview-modal-title></strong>' +
          '<button type="button" class="sav-preview-modal-close" data-sav-preview-modal-close autofocus>' +
          '<span aria-hidden="true">&times;</span></button></header>' +
          '<p class="sav-preview-modal-subject" hidden></p>' +
          '<div class="sav-preview-modal-body"><p class="sav-preview-modal-status" role="status" hidden></p><iframe class="sav-preview-modal-frame" data-sav-preview-modal-frame></iframe></div>' +
          '<span class="screen-reader-text" data-sav-preview-focus-end tabindex="0"></span>' +
        '</section>';
      document.body.appendChild(modal);
      savExpandedPreview.modal = modal;
      savExpandedPreview.frame = modal.querySelector('[data-sav-preview-modal-frame]');
      savExpandedPreview.title = modal.querySelector('[data-sav-preview-modal-title]');
      modal.querySelectorAll('[data-sav-preview-modal-close]').forEach(function (button) {
        button.setAttribute('aria-label', labels.close || 'Close preview');
        button.addEventListener('click', savCloseExpandedPreview);
      });
      modal.addEventListener('cancel', function (event) {
        event.preventDefault();
        savCloseExpandedPreview();
      });
      var close = modal.querySelector('.sav-preview-modal-close');
      modal.querySelector('[data-sav-preview-focus-start]').addEventListener('focus', function () {
        savExpandedPreview.frame.focus();
      });
      modal.querySelector('[data-sav-preview-focus-end]').addEventListener('focus', function () {
        close.focus();
      });
      return modal;
    }

    function savSyncExpandedPreviewDevice(pane, frame) {
      savSendFormPreviewDevice(frame, pane.querySelector(savFormPreviewStageSelector));
    }

    var savStaticPreviewObservers = new WeakMap();

    function savSetStaticPreviewDocument(frame, sourceDoc) {
      // Measure the scriptless document from the parent. Scripts, forms, and
      // nested frames remain blocked, including in edited email markup.
      var policy = '<meta http-equiv="Content-Security-Policy" content="script-src \'none\'; object-src \'none\'; base-uri \'none\'; form-action \'none\'; frame-src \'none\'">';
      frame.setAttribute('sandbox', 'allow-same-origin');
      frame.removeAttribute('src');
      frame.srcdoc = sourceDoc.replace(/<head>/i, '<head>' + policy);
    }

    function savSetMeasuredPreviewHeight(frame, height) {
      if (Number.isFinite(height) && height > 0 && height <= 100000) {
        frame.style.setProperty('--sav-preview-content-height', Math.ceil(height) + 'px');
      }
    }

    function savStopObservingStaticPreview(frame) {
      var observer = savStaticPreviewObservers.get(frame);
      if (!observer) return;
      observer.disconnect();
      savStaticPreviewObservers.delete(frame);
    }

    function savObserveStaticPreview(frame) {
      savStopObservingStaticPreview(frame);
      if (frame.getAttribute('sandbox') !== 'allow-same-origin' || !frame.contentDocument) return;
      var doc = frame.contentDocument;
      var content = doc.querySelector('main[data-hmdia-preview-canvas]');
      var email = doc.querySelector('.sav-email');
      if (email) {
        content = doc.body;
        var color = email.style.backgroundColor;
        if (color) {
          frame.style.setProperty('--hmdia-email-preview-background', color);
        } else {
          frame.style.removeProperty('--hmdia-email-preview-background');
        }
      }
      if (!content) return;
      function measure() {
        savSetMeasuredPreviewHeight(frame, content.getBoundingClientRect().height);
      }
      measure();
      if (typeof ResizeObserver === 'function') {
        var observer = new ResizeObserver(measure);
        observer.observe(content);
        savStaticPreviewObservers.set(frame, observer);
      }
    }

    window.addEventListener('message', function (event) {
      var frame = savExpandedPreview.frame;
      if (!savExpandedPreview.modal || !savExpandedPreview.modal.open || event.source !== frame.contentWindow || !event.data) return;
      if (event.data.type === 'savFormPreviewHeight' || event.data.type === 'savAccountPreviewHeight') {
        savSetMeasuredPreviewHeight(frame, event.data.height);
      }
    });

    function savCopyPreviewDocument(source, target) {
      if (!source || !target) return;
      var sandbox = source.getAttribute('sandbox');
      if (sandbox === null) target.removeAttribute('sandbox');
      else if (target.getAttribute('sandbox') !== sandbox) target.setAttribute('sandbox', sandbox);
      var sourceDoc = '';
      try { sourceDoc = source.srcdoc || source.getAttribute('srcdoc') || ''; } catch (e) { sourceDoc = source.getAttribute('srcdoc') || ''; }
      if (sourceDoc) {
        target.removeAttribute('src');
        if ('srcdoc' in target) target.srcdoc = sourceDoc;
        else target.src = 'data:text/html;charset=utf-8,' + encodeURIComponent(sourceDoc);
        return;
      }
      var sourceUrl = source.getAttribute('src') || '';
      if (sourceUrl) {
        target.removeAttribute('srcdoc');
        target.src = sourceUrl;
      }
    }

    function savCopyContactPreview(pane, frame) {
      var preview = pane.querySelector('[data-sav-contact-preview]');
      var template = pane.querySelector('[data-sav-contact-preview-document]');
      var source = template.content.querySelector('iframe');
      var snapshot = new DOMParser().parseFromString(source.srcdoc, 'text/html');
      var main = snapshot.querySelector('main');
      // Copy the live preview so unsaved edits and the selected Pro form carry over.
      var contents = preview.querySelector('[data-sav-contact-preview-scale-content]') || preview;
      Array.from(contents.children).forEach(function (child) { main.appendChild(child.cloneNode(true)); });
      snapshot.body.dataset.hmdiaPreviewDevice = preview.classList.contains('is-mobile') ? 'mobile' : 'desktop';
      if (preview.classList.contains('is-mobile')) {
        snapshot.body.classList.remove('sav-contact-preview-device-desktop');
      }
      savSetStaticPreviewDocument(frame, '<!doctype html>' + snapshot.documentElement.outerHTML);
    }

    function savSizeExpandedPreview() {
      var modal = savExpandedPreview.modal;
      var pane = savExpandedPreview.trigger && savExpandedPreview.trigger.closest('.hmdia-preview-drawer');
      if (!modal || !pane) return;
      var fitWidth = getComputedStyle(pane).getPropertyValue('--hmdia-preview-popup-width');
      var workspaceWidth = pane.closest('.sav-tab').clientWidth;
      modal.style.setProperty('--sav-preview-modal-width', fitWidth);
      modal.style.setProperty('--sav-preview-workspace-width', workspaceWidth + 'px');
    }

    function savOpenExpandedPreview(button) {
      var pane = button.closest('.hmdia-preview-drawer');
      if (!pane || pane.matches(':modal')) return;
      var contactPane = pane.hasAttribute('data-sav-contact-preview-pane');
      var source = pane.querySelector(savPreviewFrameSelector);
      if (!source && !contactPane) return;
      var modal = savEnsureExpandedPreviewModal();
      if (modal.open) return;
      var labels = (window.HMDIA_Registration_Admin || {}).previewDialogText || {};
      savExpandedPreview.sourceFrame = source;
      savExpandedPreview.trigger = button;
      modal.toggleAttribute('data-sav-preview-email', pane.hasAttribute('data-sav-email-live-preview'));
      modal.toggleAttribute('data-sav-preview-account', pane.hasAttribute('data-sav-account-preview-pane'));
      var modalSubject = modal.querySelector('.sav-preview-modal-subject');
      modalSubject.hidden = true;
      savExpandedPreview.title.textContent = button.getAttribute('data-sav-preview-title') || labels.title || 'Preview';
      savSizeExpandedPreview();
      // Set the document and sandbox before mounting a fresh preview frame.
      var previousFrame = savExpandedPreview.frame;
      var frame = previousFrame.cloneNode(false);
      frame.title = savExpandedPreview.title.textContent;
      frame.removeAttribute('srcdoc');
      frame.removeAttribute('src');
      frame.style.removeProperty('--sav-preview-content-height');
      frame.style.removeProperty('--hmdia-email-preview-background');
      frame.addEventListener('load', function () {
        if (!modal.open || savExpandedPreview.frame !== frame) return;
        savSyncExpandedPreviewDevice(pane, frame);
        savSyncPreviewCanvas(frame);
        savObserveStaticPreview(frame);
      });
      if (contactPane) {
        savCopyContactPreview(pane, frame);
      } else {
        savCopyPreviewDocument(source, frame);
      }
      savExpandedPreview.frame = frame;
      previousFrame.replaceWith(frame);
      savSyncExpandedPreviewDevice(pane, frame);
      if (source) {
        var previewStatus = pane.querySelector('[data-sav-email-preview-state], [data-sav-design-live-preview-loading]');
        var previewSubject = pane.querySelector('[data-sav-email-preview-subject]');
        var status = modal.querySelector('.sav-preview-modal-status');
        function updateDetails() {
          modalSubject.textContent = previewSubject ? previewSubject.textContent : '';
          modalSubject.hidden = !modalSubject.textContent;
          status.textContent = previewStatus ? previewStatus.textContent : '';
          status.hidden = !previewStatus || previewStatus.hidden || !status.textContent;
        }
        savExpandedPreview.observer = new MutationObserver(function (records) {
          if (records.some(function (record) { return record.target === source; })) savCopyPreviewDocument(source, frame);
          updateDetails();
        });
        savExpandedPreview.observer.observe(source, { attributes: true, attributeFilter: ['src', 'srcdoc'] });
        if (previewStatus) {
          savExpandedPreview.observer.observe(previewStatus, { attributes: true, attributeFilter: ['hidden'], childList: true, characterData: true, subtree: true });
        }
        if (previewSubject) {
          savExpandedPreview.observer.observe(previewSubject, { childList: true, characterData: true, subtree: true });
        }
        updateDetails();
      }
      modal.hidden = false;
      modal.setAttribute('aria-hidden', 'false');
      document.documentElement.classList.add('sav-preview-modal-open');
      document.body.classList.add('sav-preview-modal-open');
      modal.showModal();
    }

    function savCloseExpandedPreview() {
      var modal = savExpandedPreview.modal;
      if (!modal || !modal.open) return;
      modal.close();
      modal.hidden = true;
      modal.setAttribute('aria-hidden', 'true');
      document.documentElement.classList.remove('sav-preview-modal-open');
      document.body.classList.remove('sav-preview-modal-open');
      var trigger = savExpandedPreview.trigger;
      if (savExpandedPreview.observer) savExpandedPreview.observer.disconnect();
      savExpandedPreview.observer = null;
      savStopObservingStaticPreview(savExpandedPreview.frame);
      modal.querySelector('.sav-preview-modal-status').hidden = true;
      savExpandedPreview.frame.removeAttribute('srcdoc');
      savExpandedPreview.frame.removeAttribute('src');
      savExpandedPreview.sourceFrame = null;
      savExpandedPreview.trigger = null;
      savSyncPreviewDrawer();
      if (trigger && trigger.getClientRects().length) trigger.focus({ preventScroll: true });
    }

    // One delegated handler keeps the expand action reliable even when preview
    // panels are rebuilt dynamically. The modal itself lives under <body>, so
    // fixed positioning cannot be clipped by transformed/overflow containers.
    document.addEventListener('click', function (event) {
      var button = event.target && event.target.closest ? event.target.closest('[data-sav-preview-expand]') : null;
      if (!button) return;
      event.preventDefault();
      event.stopPropagation();
      savOpenExpandedPreview(button);
    }, true);
    document.addEventListener('keydown', function (event) {
      var drawer = savPreviewDrawer;
      if (event.key !== 'Escape' || event.defaultPrevented || !drawer || drawer.pane.matches(':modal')) return;
      if (savExpandedPreview.modal && savExpandedPreview.modal.open) return;
      if (drawer.pane.contains(event.target) || (event.target instanceof Element && event.target.matches(savPreviewToggleSelector))) {
        event.preventDefault();
        savDismissPreviewDrawer();
      }
    });
    window.addEventListener('resize', function () {
      if (savExpandedPreview.modal && !savExpandedPreview.modal.hidden) savSizeExpandedPreview();
    });

    function updateHeaderActions(name) {
      if (!headerActions) return;
      var toolsReadOnly = name === 'tools' && ['shortcodes', 'import-export'].indexOf(activeToolsSection) !== -1;
      headerActions.hidden = name === 'users' || name === 'addons' || toolsReadOnly;
    }

    function activate(name, updateHash) {
      if (!Array.prototype.some.call(tabs, function (tab) { return tab.dataset.tab === name; })) name = 'general';
      tabs.forEach(function (b) {
        var selected = b.dataset.tab === name;
        b.classList.toggle('active', selected);
        b.id = 'hmdia-registration-tab-' + b.dataset.tab;
        b.setAttribute('role', 'tab');
        b.setAttribute('aria-controls', 'hmdia-registration-panel-' + b.dataset.tab);
        b.setAttribute('aria-selected', selected ? 'true' : 'false');
        b.tabIndex = selected ? 0 : -1;
      });
      sidebarTabs.forEach(function (section, link) {
        var selected = section === name;
        link.classList.toggle('current', selected);
        link.parentElement.classList.toggle('current', selected);
        if (selected) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
      });
      panels.forEach(function (p) {
        var selected = p.dataset.panel === name;
        p.classList.toggle('active', selected);
        p.id = 'hmdia-registration-panel-' + p.dataset.panel;
        p.setAttribute('role', 'tabpanel');
        p.setAttribute('aria-labelledby', 'hmdia-registration-tab-' + p.dataset.panel);
        p.hidden = !selected;
      });
      if (activeInput) activeInput.value = name;
      updateHeaderActions(name);
      if (name === 'tools') loadPrivateDocumentTools();
      if (name === 'users' && loadUserDirectory) loadUserDirectory();
      else if (cancelUserDirectoryRequest) cancelUserDirectoryRequest();
      if (name === 'emails') {
        setTimeout(function () { savRenderActiveEmailPreview(); }, 60);
      }
      if (updateHash !== false && history.replaceState) history.replaceState(null, '', '#' + name);
    }

    if (tabs.length) {
      tabs[0].parentElement.setAttribute('role', 'tablist');
      tabs[0].parentElement.setAttribute('aria-orientation', 'horizontal');
    }
    sidebarTabs.forEach(function (name, link) {
      link.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        activate(name, true);
      });
    });
    tabs.forEach(function (b, index) {
      b.addEventListener('click', function () { activate(b.dataset.tab, true); });
      b.addEventListener('keydown', function (event) {
        var next, rtl = getComputedStyle(b.parentElement).direction === 'rtl';
        if (event.key === 'ArrowRight') next = (index + (rtl ? -1 : 1) + tabs.length) % tabs.length;
        else if (event.key === 'ArrowLeft') next = (index + (rtl ? 1 : -1) + tabs.length) % tabs.length;
        else if (event.key === 'Home') next = 0;
        else if (event.key === 'End') next = tabs.length - 1;
        else return;
        event.preventDefault();
        tabs[next].focus();
        activate(tabs[next].dataset.tab, true);
      });
    });

    // Global Pro feature indicator and explanation popover. Every Pro marker in
    // the plugin uses the same green crown and one compact upgrade explanation.
    var savProPopover = null;
    var savProAnchor = null;

    function savNormalizeProFeature(value) {
      return String(value || '')
        .replace(/\bPRO\b/gi, '')
        .replace(/[—–-]\s*$/g, '')
        .replace(/^\s*[—–-]\s*/g, '')
        .replace(/\s+/g, ' ')
        .trim();
    }

    function savProFeatureName(anchor, fallback) {
      if (fallback) return savNormalizeProFeature(fallback);
      if (!anchor) return 'This feature';
      var explicit = anchor.getAttribute && anchor.getAttribute('data-sav-pro-feature');
      if (explicit) return savNormalizeProFeature(explicit);
      var owner = anchor.closest && anchor.closest('.sav-option-label-line, .sav-pro-title-row, h2, h3, button, .sav-shortcode-card');
      if (owner) {
        var copy = owner.cloneNode(true);
        copy.querySelectorAll('.sav-pro-badge,.sav-option-help,.sav-info-popover,.sav-pro-popover').forEach(function (node) { node.remove(); });
        var text = savNormalizeProFeature(copy.textContent || '');
        if (text) return text;
      }
      return 'This feature';
    }

    function savEnsureProPopover() {
      if (savProPopover) return savProPopover;
      var popover = document.createElement('div');
      popover.className = 'sav-pro-popover';
      popover.setAttribute('role', 'dialog');
      popover.setAttribute('aria-live', 'polite');
      popover.hidden = true;
      popover.innerHTML = '<div class="sav-pro-popover-message" data-sav-pro-message></div>' +
        '<button type="button" class="sav-pro-upgrade-button" data-sav-pro-upgrade>' +
        '<span class="sav-pro-upgrade-crown" aria-hidden="true"></span><span>Upgrade to Pro</span></button>';
      document.body.appendChild(popover);
      savProPopover = popover;
      return popover;
    }

    function savPositionProPopover(anchor) {
      var popover = savEnsureProPopover();
      if (!anchor || popover.hidden) return;
      var viewportPadding = 12;
      var gap = 9;
      var width = Math.min(360, Math.max(270, window.innerWidth - (viewportPadding * 2)));
      popover.style.width = width + 'px';
      var anchorRect = anchor.getBoundingClientRect();
      var popRect = popover.getBoundingClientRect();
      var left = anchorRect.left;
      if (left + popRect.width > window.innerWidth - viewportPadding) left = window.innerWidth - popRect.width - viewportPadding;
      if (left < viewportPadding) left = viewportPadding;
      var top = anchorRect.bottom + gap;
      if (top + popRect.height > window.innerHeight - viewportPadding) top = anchorRect.top - popRect.height - gap;
      if (top < viewportPadding) top = viewportPadding;
      popover.style.left = Math.round(left) + 'px';
      popover.style.top = Math.round(top) + 'px';
    }

    function savOpenProPopover(anchor, feature) {
      var popover = savEnsureProPopover();
      var label = savProFeatureName(anchor, feature);
      var message = popover.querySelector('[data-sav-pro-message]');
      if (message) message.textContent = label + ' included with Pro.';
      savProAnchor = anchor || null;
      popover.hidden = false;
      savPositionProPopover(anchor);
    }

    function savCloseProPopover() {
      if (savProPopover) savProPopover.hidden = true;
      savProAnchor = null;
    }

    document.querySelectorAll('.sav-pro-badge').forEach(function (badge) {
      if (badge.closest('button')) {
        badge.setAttribute('aria-hidden', 'true');
      } else {
        badge.setAttribute('role', 'button');
        badge.setAttribute('tabindex', '0');
        badge.setAttribute('aria-label', 'Pro feature: ' + savProFeatureName(badge));
      }
      badge.setAttribute('title', 'Pro feature');
    });

    // Capture clicks on the crown before a surrounding tab, label or setting
    // receives the click. This keeps the Pro explanation independent everywhere.
    document.addEventListener('click', function (event) {
      var badge = event.target && event.target.closest ? event.target.closest('.sav-pro-badge') : null;
      if (!badge) return;
      event.preventDefault();
      event.stopPropagation();
      savOpenProPopover(badge);
    }, true);

    document.addEventListener('keydown', function (event) {
      var badge = event.target && event.target.closest ? event.target.closest('.sav-pro-badge') : null;
      if (!badge || (event.key !== 'Enter' && event.key !== ' ')) return;
      event.preventDefault();
      event.stopPropagation();
      savOpenProPopover(badge);
    }, true);

    document.addEventListener('click', function (event) {
      var upgrade = event.target && event.target.closest ? event.target.closest('[data-sav-pro-upgrade]') : null;
      if (!upgrade) return;
      event.preventDefault();
      event.stopPropagation();
      savCloseProPopover();
      if (window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.upgradeUrl) {
        window.open(HMDIA_Registration_Admin.upgradeUrl, '_blank', 'noopener,noreferrer');
        return;
      }
      activate('addons', true);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    document.addEventListener('pointerdown', function (event) {
      if (!savProPopover || savProPopover.hidden) return;
      if (savProPopover.contains(event.target)) return;
      if (savProAnchor && savProAnchor.contains && savProAnchor.contains(event.target)) return;
      savCloseProPopover();
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && savProPopover && !savProPopover.hidden) savCloseProPopover();
    });

    window.addEventListener('resize', function () {
      if (savProPopover && !savProPopover.hidden && savProAnchor) savPositionProPopover(savProAnchor);
    });
    window.addEventListener('scroll', function () {
      if (savProPopover && !savProPopover.hidden && savProAnchor) savPositionProPopover(savProAnchor);
    }, true);

    // Compact vertical navigation inside General. Keep this independent from
    // the main URL hash so the top-level tabs remain simple and predictable.
    var generalSectionTabs = document.querySelectorAll('[data-general-settings-tab]');
    var generalSectionPanels = document.querySelectorAll('[data-general-settings-panel]');
    var generalSectionNav = document.querySelector('.sav-general-settings-nav');
    if (generalSectionNav) { generalSectionNav.setAttribute('role', 'tablist'); generalSectionNav.setAttribute('aria-orientation', 'vertical'); }
    generalSectionTabs.forEach(function (button) {
      var name = button.getAttribute('data-general-settings-tab');
      button.id = 'hmdia-general-tab-' + name;
      button.setAttribute('role', 'tab');
      button.setAttribute('aria-controls', 'hmdia-general-panel-' + name);
    });
    generalSectionPanels.forEach(function (panel) {
      var name = panel.getAttribute('data-general-settings-panel');
      panel.id = 'hmdia-general-panel-' + name;
      panel.setAttribute('role', 'tabpanel');
      panel.setAttribute('aria-labelledby', 'hmdia-general-tab-' + name);
    });
    function activateGeneralSection(name) {
      if (!Array.prototype.some.call(generalSectionPanels, function (panel) { return panel.getAttribute('data-general-settings-panel') === name; })) name = 'setup';
      generalSectionTabs.forEach(function (button) {
        var active = button.getAttribute('data-general-settings-tab') === name;
        button.classList.toggle('active', active);
        button.setAttribute('aria-selected', active ? 'true' : 'false');
        button.tabIndex = active ? 0 : -1;
      });
      generalSectionPanels.forEach(function (panel) {
        var active = panel.getAttribute('data-general-settings-panel') === name;
        panel.classList.toggle('active', active);
        panel.hidden = !active;
      });
      try { savWriteViewState('sav_general_section', name); } catch (e) {}
    }
    generalSectionTabs.forEach(function (button) {
      button.addEventListener('click', function () { activateGeneralSection(button.getAttribute('data-general-settings-tab')); });
      button.addEventListener('keydown', function (event) {
        if (['ArrowUp', 'ArrowDown', 'Home', 'End'].indexOf(event.key) === -1) return;
        event.preventDefault();
        var index = Array.prototype.indexOf.call(generalSectionTabs, button);
        var next = event.key === 'Home' ? 0 : (event.key === 'End' ? generalSectionTabs.length - 1 : (index + (event.key === 'ArrowDown' ? 1 : -1) + generalSectionTabs.length) % generalSectionTabs.length);
        activateGeneralSection(generalSectionTabs[next].getAttribute('data-general-settings-tab'));
        generalSectionTabs[next].focus();
      });
    });
    var savedGeneralSection = 'setup';
    try { savedGeneralSection = savReadViewState('sav_general_section') || 'setup'; } catch (e) {}
    try {
      var generalQuery = new URLSearchParams(window.location.search);
      var requestedGeneralSection = generalQuery.get('general_section');
      if (requestedGeneralSection && Array.prototype.some.call(generalSectionPanels, function (panel) { return panel.getAttribute('data-general-settings-panel') === requestedGeneralSection; })) {
        savedGeneralSection = requestedGeneralSection;
        // Apply a bookmark once; subsequent saves restore the section chosen now.
        generalQuery.delete('general_section');
        if (window.history && window.history.replaceState) window.history.replaceState(null, '', window.location.pathname + (generalQuery.toString() ? '?' + generalQuery.toString() : '') + window.location.hash);
      }
      var validationError = generalQuery.get('validation_error') || '';
      if (validationError.indexOf('two_factor_') === 0) savedGeneralSection = 'authentication';
      if (validationError.indexOf('protected_page_') === 0) savedGeneralSection = 'access';
    } catch (e) {}
    activateGeneralSection(savedGeneralSection);

    var contactCaptchaSetup = document.querySelector('[data-sav-contact-captcha-setup]');
    if (contactCaptchaSetup) {
      contactCaptchaSetup.addEventListener('click', function (event) {
        var captchaTab = document.querySelector('[data-general-settings-tab="spam"]');
        if (!captchaTab || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        activate('general', true);
        activateGeneralSection('spam');
        captchaTab.focus();
      });
    }

    var registrationModeSelect = document.querySelector('select[name="sav[registration_access_mode]"]');
    var registrationApprovalSelect = document.querySelector('[data-reg-option="approval"]');
    var registrationInviteSettings = document.querySelector('[data-sav-registration-invite-settings]');
    var registrationApprovalNote = document.querySelector('[data-sav-registration-approval-note]');
    function refreshRegistrationAccessMode() {
      var mode = registrationModeSelect ? registrationModeSelect.value : 'open';
      if (registrationInviteSettings) registrationInviteSettings.hidden = mode !== 'invite_only';
      if (registrationApprovalNote) registrationApprovalNote.hidden = mode !== 'admin_approval';
      // savUpdateEmailStatusBadge is declared later in this DOM-ready callback.
      // Function declarations are hoisted, but its email-status maps are not initialized
      // until the Emails section setup runs. Guard the early Setup/Authentication refresh
      // so it cannot abort the rest of admin.js (including all tab navigation).
      if (typeof savUpdateEmailStatusBadge === 'function' && savVerificationEmailReverseMap && typeof savVerificationEmailReverseMap === 'object') {
        savUpdateEmailStatusBadge('registration_access_mode');
      }
    }
    if (registrationModeSelect) registrationModeSelect.addEventListener('change', refreshRegistrationAccessMode);
    if (registrationApprovalSelect) registrationApprovalSelect.addEventListener('change', refreshRegistrationAccessMode);
    refreshRegistrationAccessMode();

    var registrationAdvancedToggle = document.querySelector('[data-sav-registration-advanced-toggle]');
    var registrationAdvancedControls = document.querySelector('[data-sav-registration-advanced-controls]');
    function refreshRegistrationAdvancedControls() {
      if (!registrationAdvancedControls) return;
      registrationAdvancedControls.hidden = !(registrationAdvancedToggle && registrationAdvancedToggle.checked);
    }
    if (registrationAdvancedToggle) registrationAdvancedToggle.addEventListener('change', refreshRegistrationAdvancedControls);
    refreshRegistrationAdvancedControls();

    // Tools uses the same compact sidebar pattern as General while keeping the
    // top navigation focused on the plugin's main configuration areas.
    var toolsSectionTabs = document.querySelectorAll('[data-tools-settings-tab]');
    var toolsSectionPanels = document.querySelectorAll('[data-tools-settings-panel]');
    var privateDocumentTools = document.querySelector('[data-hmdia-private-document-tools]');

    function loadPrivateDocumentTools() {
      if (!privateDocumentTools || privateDocumentTools.dataset.state ||
          !privateDocumentTools.closest('[data-panel="tools"].active') ||
          !privateDocumentTools.closest('[data-tools-settings-panel="diagnostics"].active')) return;

      var status = privateDocumentTools.querySelector('[role="status"]');
      var body = new URLSearchParams();
      body.set('action', 'hmdia_registration_private_document_tools');
      body.set('nonce', privateDocumentTools.dataset.nonce);
      privateDocumentTools.dataset.state = 'loading';
      status.textContent = status.dataset.loading;

      fetch(HMDIA_Registration_Admin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
        .then(function (response) { return response.json(); })
        .then(function (result) {
          if (!result.success || !result.data || typeof result.data.html !== 'string') throw new Error();
          privateDocumentTools.innerHTML = result.data.html;
          privateDocumentTools.dataset.state = 'loaded';
        })
        .catch(function () {
          delete privateDocumentTools.dataset.state;
          status.textContent = status.dataset.error;
        });
    }

    function activateToolsSection(name) {
      if (!document.querySelector('[data-tools-settings-panel="' + name + '"]')) name = 'shortcodes';
      activeToolsSection = name;
      toolsSectionTabs.forEach(function (button) {
        var active = button.getAttribute('data-tools-settings-tab') === name;
        button.classList.toggle('active', active);
        button.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      toolsSectionPanels.forEach(function (panel) {
        var active = panel.getAttribute('data-tools-settings-panel') === name;
        panel.classList.toggle('active', active);
        panel.hidden = !active;
      });
      if (document.querySelector('[data-panel="tools"].active')) {
        updateHeaderActions('tools');
        if (name === 'diagnostics') loadPrivateDocumentTools();
      }
      try { savWriteViewState('sav_tools_section', name); } catch (e) {}
    }
    toolsSectionTabs.forEach(function (button) {
      button.addEventListener('click', function () { activateToolsSection(button.getAttribute('data-tools-settings-tab')); });
    });
    var savedToolsSection = 'shortcodes';
    try { savedToolsSection = savReadViewState('sav_tools_section') || 'shortcodes'; } catch (e) {}
    var transferParams = new URLSearchParams(window.location.search);
    if (transferParams.has('imported') || transferParams.has('import_error')) savedToolsSection = 'import-export';
    if (transferParams.has('emergency_reset')) savedToolsSection = 'diagnostics';
    activateToolsSection(savedToolsSection);

    // Preserve old bookmarks after Shortcodes/CSS moved into Tools and License
    // moved into the dedicated License & Addons tab.
    var requested = window.location.hash.replace('#', '');
    if (!requested && transferParams.has('hmdia_reg_form')) requested = 'forms-reg';
    var requestedRegistrationSection = /^forms-reg\/([a-z0-9][a-z0-9_-]{0,63})$/.exec(requested);
    if (requestedRegistrationSection) requested = 'forms-reg';
    var requestedDesign = /^forms-design(?:\/([a-z0-9][a-z0-9_-]{0,63}))?$/.exec(requested);
    var requestedAccount = /^account(?:\/([a-z0-9][a-z0-9_-]{0,63}))?$/.exec(requested);
    var requestedContactWebhooks = requested === 'forms-contact-webhooks';
    var requestedDesigner = /^forms-(reg|login|popup|contact)$/.exec(requested);
    var legacyToolsSections = { shortcodes: 'shortcodes', css: 'shortcodes', 'tools-diagnostics': 'diagnostics' };
    if (requestedDesign) {
      initialFormDesignerSource = 'design-templates';
      requested = 'forms';
    } else if (requested === 'license') {
      requested = 'addons';
    } else if (requestedAccount) {
      initialFormDesignerSource = 'account';
      requested = 'forms';
    } else if (requestedDesigner) {
      initialFormDesignerSource = requestedDesigner[1];
      requested = 'forms';
    } else if (requestedContactWebhooks || (requested === 'forms' && transferParams.has('hmdia_contact_form'))) {
      initialFormDesignerSource = 'contact';
      requested = 'forms';
    } else if (legacyToolsSections[requested]) {
      activateToolsSection(legacyToolsSections[requested]);
      requested = 'tools';
    }
    activate(requested || 'general', !!requested && !requestedDesign && !requestedAccount && !requestedContactWebhooks && !requestedRegistrationSection);

    var importSettingsForm = document.getElementById('sav-import-settings-form');
    if (importSettingsForm) {
      var importSettingsFile = document.querySelector('[data-sav-settings-import-file]');
      var importSettingsFileName = document.querySelector('[data-sav-settings-file-name]');
      function refreshImportSettingsFile() {
        if (!importSettingsFile || !importSettingsFileName) return;
        var file = importSettingsFile.files && importSettingsFile.files.length ? importSettingsFile.files[0] : null;
        importSettingsFileName.textContent = file ? file.name : 'No file selected';
        var picker = importSettingsFile.closest('.sav-tools-file-picker');
        if (picker) picker.classList.toggle('has-file', !!file);
      }
      if (importSettingsFile) importSettingsFile.addEventListener('change', refreshImportSettingsFile);
      refreshImportSettingsFile();
      importSettingsForm.addEventListener('submit', function (event) {
        var fileInput = document.getElementById('sav-settings-import-file');
        if (!fileInput || !fileInput.files || !fileInput.files.length) return;
        var message = (window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.importConfirm) || 'Import these settings now?';
        if (!window.confirm(message)) event.preventDefault();
      });
    }

    function savFormEndpoint(form) {
      var endpoint = form && form.getAttribute ? form.getAttribute('action') : '';
      if (!endpoint && window.HMDIA_Registration_Admin && typeof HMDIA_Registration_Admin.adminPostUrl === 'string') endpoint = HMDIA_Registration_Admin.adminPostUrl;
      if (!endpoint) endpoint = window.location.href;
      return typeof endpoint === 'string' ? endpoint : String(endpoint || '');
    }

    function savNativeSubmit(form) {
      if (!form) return false;
      try {
        if (window.HTMLFormElement && HTMLFormElement.prototype && typeof HTMLFormElement.prototype.submit === 'function') {
          HTMLFormElement.prototype.submit.call(form);
          return true;
        }
      } catch (e) {}
      try {
        var submitButton = document.createElement('button');
        submitButton.type = 'submit';
        submitButton.hidden = true;
        form.appendChild(submitButton);
        submitButton.click();
        return true;
      } catch (e2) {}
      return false;
    }

    function savAppendUtilityField(form, name, value) {
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = value;
      form.appendChild(input);
      return input;
    }

    function savCreateUtilityForm(sourceForm) {
      var form = document.createElement('form');
      form.method = 'post';
      form.setAttribute('action', savFormEndpoint(sourceForm));
      form.hidden = true;
      document.body.appendChild(form);
      return form;
    }

    function savSettingsNonce() {
      var nonce = settingsForm ? settingsForm.querySelector('input[name="_wpnonce"]') : null;
      return nonce && nonce.value ? nonce.value : '';
    }

    document.querySelectorAll('[data-sav-reset]').forEach(function (btn) {
      btn.addEventListener('click', function (event) {
        event.preventDefault();
        var isAll = btn.getAttribute('data-sav-reset') === 'all';
        var message = isAll
          ? ((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.resetAll) || 'Reset all settings to defaults?')
          : ((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.resetConfirm) || 'Reset all settings in this tab to defaults?');
        if (!window.confirm(message) || !settingsForm) return;

        var section = btn.getAttribute('data-sav-reset-section') || '';
        var nonce = savSettingsNonce();
        if (!section || !nonce) {
          window.alert('The reset request could not be verified. Reload this screen and try again.');
          return;
        }

        var activeTabInput = settingsForm.querySelector('[data-sav-active-tab]');
        var utilityForm = savCreateUtilityForm(settingsForm);
        savAppendUtilityField(utilityForm, 'action', 'hmdia_registration_save_settings');
        savAppendUtilityField(utilityForm, '_wpnonce', nonce);
        savAppendUtilityField(utilityForm, 'sav_active_tab', activeTabInput && activeTabInput.value ? activeTabInput.value : 'general');
        savAppendUtilityField(utilityForm, 'sav_reset_section', section);

        btn.disabled = true;
        btn.setAttribute('aria-busy', 'true');
        if (!savNativeSubmit(utilityForm)) {
          btn.disabled = false;
          btn.removeAttribute('aria-busy');
          utilityForm.remove();
          window.alert('The reset request could not be submitted. Reload this screen and try again.');
        }
      });
    });

    function refreshRedirectDestination(root) {
      if (!root) return;
      var typeSelect = root.querySelector('[data-sav-redirect-destination-type]');
      var internal = root.querySelector('[data-sav-redirect-internal]');
      var external = root.querySelector('[data-sav-redirect-external]');
      var type = typeSelect ? typeSelect.value : 'none';
      if (internal) internal.hidden = type !== 'internal';
      if (external) external.hidden = type !== 'external';
    }
    function initializeRedirectDestinations(scope) {
      (scope || document).querySelectorAll('[data-sav-redirect-destination]').forEach(function (root) {
        if (root.getAttribute('data-sav-redirect-ready') === '1') return;
        root.setAttribute('data-sav-redirect-ready', '1');
        var typeSelect = root.querySelector('[data-sav-redirect-destination-type]');
        if (typeSelect) typeSelect.addEventListener('change', function () { refreshRedirectDestination(root); });
        refreshRedirectDestination(root);
      });
    }
    initializeRedirectDestinations(document);


    var applyDefaultRedirectsButton = document.querySelector('[data-sav-apply-default-redirects]');
    var applyDefaultRedirectsActions = document.querySelector('[data-sav-default-redirect-actions]');
    if (applyDefaultRedirectsButton && settingsForm) {
      var defaultRedirectNotice = document.querySelector('[data-sav-default-redirect-notice]');
      function showDefaultRedirectNotice(message, isError) {
        if (!defaultRedirectNotice) {
          window.alert(message);
          return;
        }
        defaultRedirectNotice.hidden = false;
        defaultRedirectNotice.classList.toggle('is-error', !!isError);
        defaultRedirectNotice.classList.toggle('is-success', !isError);
        defaultRedirectNotice.textContent = message;
      }
      function getSelectedDefaultPages() {
        var accountSelect = settingsForm.querySelector('select[name="sav[account_page_id]"]');
        var loginSelect = settingsForm.querySelector('select[name="sav[login_page_id]"]');
        var accountOption = accountSelect && accountSelect.options ? accountSelect.options[accountSelect.selectedIndex] : null;
        var loginOption = loginSelect && loginSelect.options ? loginSelect.options[loginSelect.selectedIndex] : null;
        return { accountSelect: accountSelect, loginSelect: loginSelect, accountOption: accountOption, loginOption: loginOption };
      }
      function redirectsMatchHmdiaDefaults() {
        var pages = getSelectedDefaultPages();
        if (!pages.accountOption || !pages.loginOption || pages.accountOption.value === '0' || pages.loginOption.value === '0') return false;
        var expectations = [
          { key: 'redirect_after_registration', pageId: pages.accountOption.value },
          { key: 'redirect_after_login', pageId: pages.accountOption.value },
          { key: 'redirect_after_logout', pageId: pages.loginOption.value }
        ];
        return expectations.every(function (item) {
          var type = settingsForm.querySelector('select[name="sav[' + item.key + '_type]"]');
          var page = settingsForm.querySelector('select[name="sav[' + item.key + '_page_id]"]');
          return !!type && !!page && type.value === 'internal' && String(page.value) === String(item.pageId);
        });
      }
      function refreshDefaultRedirectActionVisibility() {
        if (applyDefaultRedirectsActions) applyDefaultRedirectsActions.hidden = redirectsMatchHmdiaDefaults();
      }
      settingsForm.addEventListener('change', function (event) {
        var target = event.target;
        if (!target || !target.name) return;
        if (/^sav\[(account_page_id|login_page_id|redirect_after_(registration|login|logout)_(type|page_id))\]$/.test(target.name)) {
          if (defaultRedirectNotice) defaultRedirectNotice.hidden = true;
          refreshDefaultRedirectActionVisibility();
        }
      });
      refreshDefaultRedirectActionVisibility();

      applyDefaultRedirectsButton.addEventListener('click', function () {
        var pages = getSelectedDefaultPages();
        var accountReady = pages.accountOption && pages.accountOption.value !== '0' && pages.accountOption.getAttribute('data-sav-page-ready') === '1';
        var loginReady = pages.loginOption && pages.loginOption.value !== '0' && pages.loginOption.getAttribute('data-sav-page-ready') === '1';
        if (!accountReady || !loginReady) {
          showDefaultRedirectNotice('Create or select published HMDIA Login and Account pages with the matching shortcodes first.', true);
          return;
        }

        var defaults = [
          { key: 'redirect_after_registration', pageId: pages.accountOption.value },
          { key: 'redirect_after_login', pageId: pages.accountOption.value },
          { key: 'redirect_after_logout', pageId: pages.loginOption.value }
        ];
        defaults.forEach(function (item) {
          var type = settingsForm.querySelector('select[name="sav[' + item.key + '_type]"]');
          var page = settingsForm.querySelector('select[name="sav[' + item.key + '_page_id]"]');
          var url = settingsForm.querySelector('input[name="sav[' + item.key + ']"]');
          if (type) {
            type.value = 'internal';
            type.dispatchEvent(new Event('change', { bubbles: true }));
          }
          if (page) {
            page.value = item.pageId;
            page.dispatchEvent(new Event('change', { bubbles: true }));
          }
          if (url) url.value = '';
        });
        refreshDefaultRedirectActionVisibility();
        showDefaultRedirectNotice('HMDIA defaults applied: registration and sign-in → Account; logout → Login. Save settings to keep these changes.', false);
      });
    }

    var createMissingPagesButton = document.querySelector('[data-sav-create-missing-pages]');
    var createMissingPagesForm = document.getElementById('sav-create-missing-pages-form');
    var checkPageStatusButton = document.querySelector('[data-sav-check-page-status]');
    var checkPageStatusLabel = checkPageStatusButton ? checkPageStatusButton.querySelector('[data-sav-check-page-status-label]') : null;
    var pageStatusPasswordProtected = (window.HMDIA_Registration_Admin && window.HMDIA_Registration_Admin.pageStatusPasswordProtected) || 'Password protected';
    var pageText = window.HMDIA_Registration_Admin || {};
    var unconfigured = pageText.pageNotConfigured || 'Not configured';
    function savMissingPageSelects() {
      return Array.prototype.slice.call(document.querySelectorAll('[data-sav-page-setup-row] [data-sav-auth-page-select]')).filter(function (select) {
        var option = select.selectedIndex >= 0 ? select.options[select.selectedIndex] : null;
        return !option || option.value === '0' || option.getAttribute('data-sav-page-ready') !== '1';
      });
    }
    // Page recovery is a native admin-post form first, not an AJAX action.
    // JavaScript only adds confirmation/loading feedback; if this script fails,
    // the button still submits the independent recovery form normally.
    if (createMissingPagesForm && createMissingPagesButton) {
      createMissingPagesForm.addEventListener('submit', function (event) {
        var button = event.submitter || createMissingPagesButton;
        if (createMissingPagesForm.hasAttribute('aria-busy')) {
          event.preventDefault();
          return;
        }
        var count = button.hasAttribute('data-hmdia-create-one') ? 1 : savMissingPageSelects().length;
        if (count > 0 && !window.confirm('Prepare ' + count + ' HMDIA page' + (count === 1 ? '' : 's') + '? Newly created pages will be public.')) {
          event.preventDefault();
          return;
        }
        createMissingPagesForm.setAttribute('aria-busy', 'true');
        button.setAttribute('aria-busy', 'true');
        button.textContent = pageText.pageCreating || 'Creating…';
      });
    }

    if (checkPageStatusButton) {
      checkPageStatusButton.addEventListener('click', function () {
        if (!window.fetch || !window.URLSearchParams || !window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || !HMDIA_Registration_Admin.pageStatusNonce) {
          window.alert((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.pageStatusError) || 'Page status could not be checked. Please try again.');
          return;
        }
        var body = new URLSearchParams();
        body.set('action', 'hmdia_registration_check_page_status');
        body.set('nonce', HMDIA_Registration_Admin.pageStatusNonce);
        var requestedPages = {};
        document.querySelectorAll('[data-sav-auth-page-select]').forEach(function (select) {
          var type = select.getAttribute('data-sav-auth-page-select');
          requestedPages[type] = select.value || '0';
          body.set('pages[' + type + ']', requestedPages[type]);
        });
        checkPageStatusButton.disabled = true;
        checkPageStatusButton.setAttribute('aria-busy', 'true');
        if (checkPageStatusLabel) checkPageStatusLabel.textContent = HMDIA_Registration_Admin.pageStatusChecking || 'Checking…';

        fetch(HMDIA_Registration_Admin.ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: body.toString()
        }).then(function (response) {
          return response.json();
        }).then(function (result) {
          if (!result || !result.success || !result.data || !result.data.pages) {
            throw new Error(result && result.data && result.data.message ? result.data.message : (HMDIA_Registration_Admin.pageStatusError || 'Page status could not be checked. Please try again.'));
          }
          Object.keys(result.data.pages).forEach(function (type) {
            var item = result.data.pages[type] || {};
            var select = document.querySelector('[data-sav-auth-page-select="' + type + '"]');
            var option = select ? Array.prototype.find.call(select.options, function (choice) {
              return choice.value === requestedPages[type];
            }) : null;
            var row = document.querySelector('[data-sav-auth-page-requirement="' + type + '"]');
            if (!option) return;
            option.setAttribute('data-sav-page-status', item.status || '');
            option.setAttribute('data-sav-page-shortcode', item.has_shortcode ? '1' : '0');
            option.setAttribute('data-sav-page-password-protected', item.password_protected ? '1' : '0');
            option.setAttribute('data-sav-page-ready', item.published && !item.password_protected && item.has_shortcode ? '1' : '0');
            option.setAttribute('data-sav-page-url', item.view_url || '');
            option.setAttribute('data-sav-page-edit', item.edit_url || '');
            option.setAttribute('data-sav-page-title', item.title || '');
            if (option.value !== '0') {
              var label = item.title || option.textContent.split(' — ')[0].trim();
              var requiredShortcode = row ? (row.getAttribute('data-sav-required-shortcode') || '') : '';
              if (item.status !== 'publish') label += ' — ' + (item.status ? item.status.charAt(0).toUpperCase() + item.status.slice(1) : 'Unavailable');
              else if (item.password_protected) label += ' — ' + pageStatusPasswordProtected;
              else if (!item.has_shortcode) label += ' — Missing ' + requiredShortcode;
              option.textContent = label;
            }
          });
          refreshAuthPageStatus();
        }).catch(function (error) {
          window.alert(error && error.message ? error.message : (HMDIA_Registration_Admin.pageStatusError || 'Page status could not be checked. Please try again.'));
        }).then(function () {
          checkPageStatusButton.disabled = false;
          checkPageStatusButton.removeAttribute('aria-busy');
          if (checkPageStatusLabel) checkPageStatusLabel.textContent = HMDIA_Registration_Admin.pageStatusCheck || 'Check page status';
        });
      });
    }


    document.querySelectorAll('[data-sav-page-change]').forEach(function (button) {
      button.addEventListener('click', function () {
        var row = button.closest('[data-sav-page-setup-row]');
        var picker = row ? row.querySelector('[data-sav-page-picker]') : null;
        if (!picker) return;
        var open = picker.hidden;
        picker.hidden = !open;
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
          var select = picker.querySelector('select');
          if (select) window.setTimeout(function () { select.focus(); }, 0);
        }
      });
    });

    function savShowPagesCreatedPopup(created, existing, failed, selected, status) {
      var backdrop = document.createElement('div');
      backdrop.className = 'sav-pages-created-backdrop';
      backdrop.setAttribute('data-sav-pages-created-backdrop', '');

      var modal = document.createElement('div');
      modal.className = 'sav-pages-created-modal';
      modal.setAttribute('role', 'dialog');
      modal.setAttribute('aria-modal', 'true');
      modal.setAttribute('aria-labelledby', 'sav-pages-created-title');

      var title = document.createElement('h2');
      title.id = 'sav-pages-created-title';
      title.textContent = failed > 0 ? 'Some pages need attention' : (created > 0 ? 'Pages created' : 'Pages already exist');

      var text = document.createElement('p');
      if (failed > 0) {
        text.textContent = failed + ' selected HMDIA page' + (failed === 1 ? ' needs' : 's need') + ' attention. Check that each page exists and its assignment was saved. ' + (created + existing) + ' page' + ((created + existing) === 1 ? ' is' : 's are') + ' ready.';
      } else if (created > 0) {
        var action = status === 'publish' ? 'created and published' : (created === 1 ? 'saved as a draft' : 'saved as drafts');
        text.textContent = created + ' selected HMDIA page' + (created === 1 ? ' was ' : 's were ') + action + '.';
        if (existing > 0) {
          text.textContent += ' ' + existing + ' existing HMDIA page' + (existing === 1 ? ' was' : 's were') + ' reused.';
        }
      } else if (existing > 0) {
        text.textContent = 'The selected HMDIA page' + (existing === 1 ? ' was' : 's were') + ' reused.';
      } else if (selected > 0) {
        text.textContent = 'No new pages were created.';
      } else {
        text.textContent = 'No pages were selected.';
      }

      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'button button-primary';
      button.textContent = 'OK';

      modal.appendChild(title);
      modal.appendChild(text);
      modal.appendChild(button);
      document.body.appendChild(backdrop);
      document.body.appendChild(modal);

      function close() {
        backdrop.remove();
        modal.remove();
      }
      button.addEventListener('click', close);
      backdrop.addEventListener('click', close);
      document.addEventListener('keydown', function onKey(event) {
        if (event.key === 'Escape') {
          document.removeEventListener('keydown', onKey);
          close();
        }
      });
      window.setTimeout(function () { button.focus(); }, 0);
    }

    var pageCreatorParams = new URLSearchParams(window.location.search);
    if (pageCreatorParams.has('pages_created')) {
      var pagesCreated = parseInt(pageCreatorParams.get('pages_created') || '0', 10) || 0;
      var pagesExisting = parseInt(pageCreatorParams.get('pages_existing') || '0', 10) || 0;
      var pagesFailed = parseInt(pageCreatorParams.get('pages_failed') || '0', 10) || 0;
      var pagesSelected = parseInt(pageCreatorParams.get('pages_selected') || '0', 10) || 0;
      var pagesStatus = pageCreatorParams.get('pages_status') === 'publish' ? 'publish' : 'draft';
      savShowPagesCreatedPopup(pagesCreated, pagesExisting, pagesFailed, pagesSelected, pagesStatus);

      if (history.replaceState) {
        pageCreatorParams.delete('pages_created');
        pageCreatorParams.delete('pages_existing');
        pageCreatorParams.delete('pages_failed');
        pageCreatorParams.delete('pages_selected');
        pageCreatorParams.delete('pages_status');
        var cleanQuery = pageCreatorParams.toString();
        var cleanUrl = window.location.pathname + (cleanQuery ? '?' + cleanQuery : '') + window.location.hash;
        history.replaceState(null, '', cleanUrl);
      }
    }

    var authRedirectCard = document.querySelector('[data-sav-wordpress-auth-redirect]');
    var authRedirectMessage = document.querySelector('[data-sav-auth-redirect-message]');
    var authRedirectPrimaryAuthentication = document.querySelector('[data-sav-primary-authentication]');
    var authRedirectPasswordMethod = document.querySelector('[name="sav[signin_password_enabled]"]');
    function updatePageSetupLink(link, url) {
      if (url) link.setAttribute('href', url);
      else link.removeAttribute('href');
      link.querySelector('[data-sav-page-view-text]').textContent = url || '';
      link.hidden = !url;
    }

    function savAuthPageReady(type) {
      var row = document.querySelector('[data-sav-auth-page-requirement="' + type + '"]');
      var select = document.querySelector('[data-sav-auth-page-select="' + type + '"]');
      var option = select && select.selectedIndex >= 0 ? select.options[select.selectedIndex] : null;
      var message = row ? row.querySelector('[data-sav-auth-page-message]') : null;
      var icon = row ? row.querySelector('.sav-page-setup-status .dashicons') : null;
      var assigned = !!(option && option.value !== '0');
      var ready = assigned && option.getAttribute('data-sav-page-ready') === '1';

      if (row) {
        row.classList.toggle('is-ready', ready);
        row.classList.toggle('is-missing', assigned && !ready);
        row.classList.toggle('is-optional', !assigned);
      }
      if (icon) {
        icon.className = 'dashicons ' + (!assigned ? 'dashicons-minus' : (ready ? 'dashicons-yes-alt' : 'dashicons-warning'));
      }
      if (message) {
        if (!assigned) message.textContent = unconfigured;
        else if (option.getAttribute('data-sav-page-status') !== 'publish') message.textContent = pageText.pageUnpublished || 'Not published';
        else if (option.getAttribute('data-sav-page-password-protected') === '1') message.textContent = pageStatusPasswordProtected;
        else if (option.getAttribute('data-sav-page-shortcode') !== '1') message.textContent = pageText.pageNoShortcode || 'Missing shortcode';
        else message.textContent = pageText.pageReady || 'Ready';
      }
      if (row) {
        var currentName = row.querySelector('[data-sav-page-current-name]');
        var pageLink = row.querySelector('[data-sav-page-view]');
        var changeButton = row.querySelector('[data-sav-page-change]');
        if (currentName) {
          var optionName = assigned ? (option.getAttribute('data-sav-page-title') || option.textContent.split(' — ')[0].trim()) : unconfigured;
          currentName.textContent = optionName;
        }
        var url = assigned ? option.getAttribute('data-sav-page-url') : '';
        if (pageLink) updatePageSetupLink(pageLink, url);
        var copy = row.querySelector('[data-hmdia-copy="url"]');
        if (copy) copy.hidden = !url;
        var edit = row.querySelector('[data-hmdia-edit-page]');
        var editUrl = assigned ? option.getAttribute('data-sav-page-edit') : '';
        if (edit) {
          edit.hidden = !editUrl;
          if (editUrl) edit.href = editUrl;
          else edit.removeAttribute('href');
        }
        var create = row.querySelector('[data-hmdia-create-one]');
        if (create) create.hidden = assigned;
        if (changeButton) changeButton.textContent = assigned ? (pageText.pageChange || 'Change') : (pageText.pageChoose || 'Choose page');
      }
      return ready;
    }

    function refreshAuthPageStatus() {
      var loginReady = savAuthPageReady('login');
      ['registration', 'password_reset', 'account'].forEach(savAuthPageReady);
      var hasMissingPages = savMissingPageSelects().length > 0;
      var hasIssue = !!document.querySelector('[data-sav-page-setup-row].is-missing');

      if (authRedirectMessage) {
        authRedirectMessage.classList.toggle('is-ready', !hasMissingPages);
        authRedirectMessage.classList.toggle('is-blocked', hasIssue);
        authRedirectMessage.classList.toggle('is-optional', hasMissingPages && !hasIssue);
        authRedirectMessage.textContent = hasIssue ? (pageText.pagesWarning || 'Some HMDIA pages still need attention.')
          : (hasMissingPages ? (pageText.pagesOptional || 'You can add more pages later.') : (pageText.pagesReady || 'All HMDIA pages are ready.'));
      }
      if (authRedirectCard) {
        var showLoginSwitch = loginReady;
        var recovery = document.querySelector('[data-hmdia-redirect-recovery]');
        if (recovery) {
          recovery.hidden = loginReady;
          recovery.querySelector('input').disabled = loginReady;
        }
        authRedirectCard.hidden = !showLoginSwitch;
        authRedirectCard.querySelectorAll('input').forEach(function (input) {
          input.disabled = !showLoginSwitch;
        });
      }
      if (createMissingPagesButton) createMissingPagesButton.hidden = !hasMissingPages;
    }

    document.querySelectorAll('[data-sav-auth-page-select]').forEach(function (select) {
      select.addEventListener('change', refreshAuthPageStatus);
    });
    if (authRedirectPrimaryAuthentication) authRedirectPrimaryAuthentication.addEventListener('change', refreshAuthPageStatus);
    if (authRedirectPasswordMethod) authRedirectPasswordMethod.addEventListener('change', refreshAuthPageStatus);
    refreshAuthPageStatus();

    document.querySelectorAll('[data-hmdia-copy]').forEach(function (button) {
      var timer;
      var label = button.getAttribute('aria-label');
      var icon = button.querySelector('.dashicons');
      function copied() {
        clearTimeout(timer);
        button.classList.add('is-copied');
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

    function savBindCopyButton(btn) {
      btn.addEventListener('click', function () {
        var code = btn.parentNode.querySelector('code');
        if (!code) return;
        function selectShortcode() {
          var range = document.createRange();
          range.selectNodeContents(code);
          var selection = window.getSelection();
          if (!selection) return;
          selection.removeAllRanges();
          selection.addRange(range);
        }
        if (!navigator.clipboard || !navigator.clipboard.writeText) {
          selectShortcode();
          return;
        }
        navigator.clipboard.writeText(code.textContent).then(function () {
          var isIcon = btn.hasAttribute('data-sav-copy-icon');
          if (isIcon) {
            var oldTitle = btn.getAttribute('title') || 'Copy shortcode';
            var oldLabel = btn.getAttribute('aria-label') || 'Copy shortcode';
            var icon = btn.querySelector('.dashicons');
            var oldIconClass = icon ? icon.className : '';
            btn.classList.add('is-copied');
            btn.setAttribute('title', 'Copied');
            btn.setAttribute('aria-label', 'Copied');
            if (icon) icon.className = 'dashicons dashicons-yes-alt';
            setTimeout(function () {
              btn.classList.remove('is-copied');
              btn.setAttribute('title', oldTitle);
              btn.setAttribute('aria-label', oldLabel);
              if (icon) icon.className = oldIconClass;
            }, 1200);
          } else {
            var old = btn.textContent;
            btn.textContent = 'Copied';
            setTimeout(function () { btn.textContent = old; }, 1200);
          }
        }).catch(selectShortcode);
      });
    }
    document.querySelectorAll('.sav-copy').forEach(savBindCopyButton);

    var registrationVariableMap = {
      first_name: 'reg_show_first_name',
      last_name: 'reg_show_last_name',
      phone: 'reg_show_phone'
    };
    function refreshRegistrationEmailVariables() {
      Object.keys(registrationVariableMap).forEach(function (variable) {
        var toggle = document.querySelector('[name="sav[' + registrationVariableMap[variable] + ']"]');
        document.querySelectorAll('[data-sav-registration-variable="' + variable + '"]').forEach(function (item) {
          item.hidden = !(toggle && toggle.checked);
        });
      });
    }
    Object.keys(registrationVariableMap).forEach(function (variable) {
      var toggle = document.querySelector('[name="sav[' + registrationVariableMap[variable] + ']"]');
      if (toggle) toggle.addEventListener('change', refreshRegistrationEmailVariables);
    });
    refreshRegistrationEmailVariables();

    document.querySelectorAll('[data-sav-role-redirect-group]').forEach(function (group) {
      var roleRedirectToggle = group.querySelector('input[type="checkbox"]');
      var roleRedirectPanel = group.querySelector('[data-sav-role-redirect-dependent]');
      function refreshRoleRedirects() {
        if (!roleRedirectPanel) return;
        roleRedirectPanel.hidden = !(roleRedirectToggle && roleRedirectToggle.checked);
      }
      if (roleRedirectToggle) roleRedirectToggle.addEventListener('change', refreshRoleRedirects);
      refreshRoleRedirects();
    });

    document.querySelectorAll('.sav-email-editor').forEach(function (editor) {
      var codeTab = editor.querySelector('.wp-switch-editor.switch-html');
      if (codeTab) codeTab.textContent = 'Code';
    });

    var savNormalizeHex = window.HMDIA_Registration_Color_Picker.normalize;
    var savColorControlHex = window.HMDIA_Registration_Color_Picker.effective;
    var savInitializeColorControls = window.HMDIA_Registration_Color_Picker.bind;

    // Keep duplicate controls for shared Login navigation-link styling synchronized.
    // This lets the same saved Link font settings appear directly beneath both
    // "Don't have an account?" and "Lost your password?" without diverging.
    var savDuplicateFieldSync = false;
    function savSyncDuplicateSettingInput(source) {
      if (savDuplicateFieldSync || !source || !source.name || source.type === 'checkbox' || source.type === 'radio') return;
      var peers = document.getElementsByName(source.name);
      if (!peers || peers.length < 2) return;
      savDuplicateFieldSync = true;
      Array.prototype.forEach.call(peers, function (peer) {
        if (peer === source) return;
        peer.value = source.value;
        peer.dispatchEvent(new Event('input', { bubbles: false }));
      });
      savDuplicateFieldSync = false;
    }
    document.addEventListener('input', function (event) {
      savSyncDuplicateSettingInput(event.target);
    });
    document.addEventListener('change', function (event) {
      savSyncDuplicateSettingInput(event.target);
    });

    // Add-ons may expose one shared setting (for example, notification
    // recipients) beside several email templates. Before serialization, copy
    // the currently visible editor value to every same-name field so a hidden
    // panel can never overwrite the administrator's edit in FormData/PHP.
    function savSyncSharedEmailFieldsBeforeSave() {
      var fields = document.querySelectorAll('[data-sav-shared-email-field][name]');
      var names = {};
      Array.prototype.forEach.call(fields, function (field) {
        names[field.name] = names[field.name] || [];
        names[field.name].push(field);
      });
      Object.keys(names).forEach(function (name) {
        var peers = names[name];
        if (peers.length < 2) return;
        var source = peers.filter(function (peer) {
          var panel = peer.closest('[data-email-section-panel]');
          return panel && !panel.hidden;
        })[0] || peers[0];
        savSyncDuplicateSettingInput(source);
      });
    }

    function savRefreshContactSeparatorSwatches(root) {
      var designer = root.closest('[data-sav-contact-designer]');
      if (!designer) return;
      var borderColor = savNormalizeHex(root.style.getPropertyValue('--ui-contact-field-border'));
      designer.querySelectorAll('[data-sav-contact-separator-color-control]').forEach(function (control) {
        var input = control.querySelector('[data-sav-contact-separator-color]');
        if (input.value.trim()) return;
        var swatch = control.querySelector('[data-sav-color-swatch]');
        swatch.style.setProperty('--sav-swatch-color', borderColor || savNormalizeHex(control.getAttribute('data-sav-color-fallback-value')));
      });
    }

    var emailSectionTabs = document.querySelectorAll('[data-email-section-tab]');
    var emailSectionPanels = document.querySelectorAll('[data-email-section-panel]');
    var emailSourceTabs = document.querySelectorAll('[data-email-source-tab]');
    var emailSourceNavGroups = document.querySelectorAll('[data-email-source-nav]');
    var contactEmailSelector = document.querySelector('[data-sav-contact-email-selector]');
    var addonEmailSelectors = document.querySelectorAll('[data-sav-addon-email-selector]');
    var activeEmailSource = 'design';
    var registrationEmails = document.querySelector('[data-hmdia-registration-emails]');
    var emailTemplateToggleMap = {};
    var emailDesignToggleMap = {};
    var emailDesignOptionToggleMap = {
      logo: 'email_logo_enabled',
      footer: 'email_footer_enabled'
    };

    function savSyncEmailDesignOptions(sectionName) {
      var settingName = emailDesignOptionToggleMap[sectionName];
      if (!settingName) return;
      var toggle = document.querySelector('[name="sav[' + settingName + ']"]');
      var options = document.querySelector('[data-email-design-options="' + sectionName + '"]');
      var enabled = !!(toggle && toggle.checked);
      if (options) {
        options.hidden = !enabled;
        options.setAttribute('aria-hidden', enabled ? 'false' : 'true');
      }
    }

    Object.keys(emailDesignOptionToggleMap).forEach(function (sectionName) {
      var settingName = emailDesignOptionToggleMap[sectionName];
      var toggle = document.querySelector('[name="sav[' + settingName + ']"]');
      savSyncEmailDesignOptions(sectionName);
      if (toggle) {
        toggle.addEventListener('change', function () {
          savSyncEmailDesignOptions(sectionName);
          savScheduleEmailPreview(document.querySelector('[data-email-section-panel="' + sectionName + '"]'), 40);
        });
      }
    });

    var savVerificationEmailMap = {
      registration_verification: 'email_registration_otp_active',
      registration_verification_link: 'email_registration_link_active',
      login_verification: 'email_otp_active',
      login_verification_link: 'email_login_link_active'
    };
    var savVerificationEmailReverseMap = {};
    Object.keys(savVerificationEmailMap).forEach(function (featureSetting) {
      savVerificationEmailReverseMap[savVerificationEmailMap[featureSetting]] = featureSetting;
    });

    function savEmailSettingIsActive(settingName) {
      if (settingName === 'email_otp_active') {
        var emailSignin = document.querySelector('[name="sav[login_verification]"]');
        var twoFactorMaster = document.querySelector('[name="sav[two_factor_enabled]"]');
        var twoFactorEmail = document.querySelector('[name="sav[two_factor_email_enabled]"]');
        return !!((emailSignin && emailSignin.checked && !savToggleIsProLocked(emailSignin)) || (twoFactorMaster && twoFactorMaster.checked && twoFactorEmail && twoFactorEmail.checked && !savToggleIsProLocked(twoFactorEmail)));
      }
      if (settingName === 'registration_access_mode') {
        return !!((registrationModeSelect && registrationModeSelect.value === 'admin_approval') ||
          (registrationApprovalSelect && registrationApprovalSelect.value === 'admin_approval') ||
          document.querySelector('[data-hmdia-reg-toolbar][data-other-approval="1"]'));
      }
      var verificationSetting = savVerificationEmailReverseMap[settingName];
      if (verificationSetting) {
        var verificationToggle = document.querySelector('[name="sav[' + verificationSetting + ']"]');
        return !!(verificationToggle && verificationToggle.checked && !savToggleIsProLocked(verificationToggle));
      }
      var toggle = document.querySelector('[name="sav[' + settingName + ']"]');
      return !!(toggle && toggle.checked && !toggle.disabled);
    }

    function savSyncManagedEmailVisibility(settingName, active) {
      if (!settingName) return;
      document.querySelectorAll('[data-sav-managed-email-setting="' + settingName + '"]').forEach(function (row) {
        row.hidden = !active;
        row.setAttribute('aria-hidden', active ? 'false' : 'true');
        var tab = row.querySelector('[data-email-section-tab]');
        if (tab) tab.tabIndex = active ? 0 : -1;
        if (!active && tab && tab.classList.contains('active')) activateEmailSection('canvas');
      });
    }

    function savUpdateEmailStatusBadge(settingName) {
      if (!settingName) return;
      var active = savEmailSettingIsActive(settingName);
      document.querySelectorAll('[data-email-status-for="' + settingName + '"]').forEach(function (badge) {
        badge.textContent = active ? 'Active' : 'Inactive';
        badge.classList.toggle('is-active', active);
        badge.classList.toggle('is-inactive', !active);
      });
      document.querySelectorAll('[data-email-managed-status-for="' + settingName + '"]').forEach(function (badge) {
        badge.textContent = active ? 'Active' : 'Inactive';
        badge.classList.toggle('is-active', active);
        badge.classList.toggle('is-inactive', !active);
      });
      var verificationSetting = savVerificationEmailReverseMap[settingName];
      if (verificationSetting) {
        document.querySelectorAll('[data-email-managed-status-for="' + verificationSetting + '"]').forEach(function (badge) {
          badge.textContent = active ? 'Active' : 'Inactive';
          badge.classList.toggle('is-active', active);
          badge.classList.toggle('is-inactive', !active);
        });
      }
      savSyncManagedEmailVisibility(settingName, active);
    }

    function savSyncVerificationEmail(settingName) {
      var emailSetting = savVerificationEmailMap[settingName];
      if (!emailSetting) return;
      // Verification email delivery is derived from the matching General setting.
      // There is intentionally no editable Active email checkbox for these templates.
      savUpdateEmailStatusBadge(emailSetting);
    }

    function savSyncAllVerificationEmails() {
      Object.keys(savVerificationEmailMap).forEach(function (settingName) {
        savSyncVerificationEmail(settingName);
      });
    }

    var savManagedEmailSettings = {};
    document.querySelectorAll('[data-sav-managed-email-setting]').forEach(function (row) {
      var settingName = row.getAttribute('data-sav-managed-email-setting') || '';
      if (settingName) savManagedEmailSettings[settingName] = true;
    });
    Object.keys(savManagedEmailSettings).forEach(function (settingName) {
      savUpdateEmailStatusBadge(settingName);
      var controlName = savVerificationEmailReverseMap[settingName] || settingName;
      var control = document.querySelector('[name="sav[' + controlName + ']"]');
      if (control) control.addEventListener('change', function () { savUpdateEmailStatusBadge(settingName); });
    });
    ['two_factor_enabled', 'two_factor_email_enabled'].forEach(function (settingName) {
      var control = document.querySelector('[name="sav[' + settingName + ']"]');
      if (control) control.addEventListener('change', function () { savUpdateEmailStatusBadge('email_otp_active'); });
    });

    Object.keys(savVerificationEmailMap).forEach(function (settingName) {
      var featureToggle = document.querySelector('[name="sav[' + settingName + ']"]');
      if (featureToggle) {
        featureToggle.addEventListener('change', function () {
          savSyncVerificationEmail(settingName);
        });
      }
    });

    document.querySelectorAll('.sav-email-active-toggle input[type="checkbox"]').forEach(function (toggle) {
      var match = toggle.name && toggle.name.match(/^sav\[([^\]]+)\]$/);
      if (!match) return;
      var settingName = match[1];
      savUpdateEmailStatusBadge(settingName);
      toggle.addEventListener('change', function () {
        savUpdateEmailStatusBadge(settingName);
      });
    });

    document.querySelectorAll('[data-addon-email-active]').forEach(function (toggle) {
      var templateId = toggle.getAttribute('data-addon-email-active') || '';
      var panel = toggle.closest('[data-email-section-panel]');
      var override = panel ? panel.querySelector('[data-sav-email-template-override]') : null;
      function syncAddonStatus() {
        var active = override && !override.checked ? toggle.getAttribute('data-sav-email-template-default-active') === '1' : toggle.checked;
        document.querySelectorAll('[data-addon-email-status="' + templateId + '"]').forEach(function (badge) {
          badge.textContent = active ? 'Active' : 'Inactive';
          badge.classList.toggle('is-active', active);
          badge.classList.toggle('is-inactive', !active);
        });
      }
      syncAddonStatus();
      toggle.addEventListener('change', syncAddonStatus);
      if (override) {
        override.addEventListener('change', function () {
          panel.querySelectorAll('[data-sav-email-template-edit-only]').forEach(function (part) {
            part.hidden = !override.checked;
            if (part.tagName === 'FIELDSET') part.disabled = !override.checked;
          });
          syncAddonStatus();
        });
      }
    });

    document.querySelectorAll('[data-hmdia-contact-copy-recipients]').forEach(function (group) {
      group.querySelectorAll('[data-hmdia-contact-copy-toggle]').forEach(function (toggle) {
        var field = document.getElementById(toggle.getAttribute('aria-controls'));
        var input = field && field.querySelector('input');
        if (!input || !group.contains(field)) return;
        toggle.addEventListener('click', function () {
          field.hidden = !field.hidden;
          toggle.setAttribute('aria-expanded', String(!field.hidden));
          if (!field.hidden) input.focus();
        });
      });
    });

    function savEmailSectionEnabled(name) {
      var settingName = emailTemplateToggleMap[name] || emailDesignToggleMap[name];
      if (!settingName) return true;
      var toggle = document.querySelector('[name="sav[' + settingName + ']"]');
      return !!(toggle && toggle.checked);
    }

    function savSyncEmailTemplateVisibility() {
      Object.keys(emailTemplateToggleMap).concat(Object.keys(emailDesignToggleMap)).forEach(function (name) {
        var enabled = savEmailSectionEnabled(name);
        var nav = document.querySelector('[data-email-section-tab="' + name + '"]');
        var panel = document.querySelector('[data-email-section-panel="' + name + '"]');
        if (nav) {
          nav.hidden = !enabled;
          nav.setAttribute('aria-hidden', enabled ? 'false' : 'true');
        }
        if (panel && !enabled) {
          panel.hidden = true;
          panel.classList.remove('active');
        }
      });

      var activeTemplate = document.querySelector('.sav-email-nav-card button.active[data-email-section-tab]');
      if (activeTemplate && !savEmailSectionEnabled(activeTemplate.getAttribute('data-email-section-tab'))) {
        activateEmailSection('canvas');
      }
    }

    function savEmailPanelSource(panel) {
      return panel ? (panel.getAttribute('data-email-source-panel') || 'core') : '';
    }

    function savEmailTabSource(button) {
      if (!button) return '';
      var owner = button.closest('[data-email-source-nav]');
      if (owner) return owner.getAttribute('data-email-source-nav') || '';
      var panel = document.querySelector('[data-email-section-panel="' + button.getAttribute('data-email-section-tab') + '"]');
      return savEmailPanelSource(panel);
    }

    function savFirstEmailSection(sourceName) {
      var first = '';
      emailSectionTabs.forEach(function (button) {
        if (first || button.hidden || button.closest('[hidden]') || savEmailTabSource(button) !== sourceName) return;
        var name = button.getAttribute('data-email-section-tab') || '';
        if (name && savEmailSectionEnabled(name)) first = name;
      });
      return first;
    }

    function savEmailSectionTabAvailable(name, sourceName) {
      var available = false;
      emailSectionTabs.forEach(function (button) {
        if (available || button.getAttribute('data-email-section-tab') !== name || savEmailTabSource(button) !== sourceName || button.hidden) return;
        var row = button.closest('.sav-email-template-nav-row');
        if (row && row.hidden) return;
        var managedRow = button.closest('[data-sav-managed-email-setting]');
        if (managedRow && managedRow.hidden) return;
        available = true;
      });
      return available;
    }

    function activateEmailSource(sourceName, preferredSection) {
      var sourceTab = document.querySelector('[data-email-source-tab="' + sourceName + '"]');
      if (!sourceTab) {
        sourceName = 'design';
        sourceTab = document.querySelector('[data-email-source-tab="design"]');
      }
      activeEmailSource = sourceName;
      emailSourceTabs.forEach(function (button) {
        var active = button.getAttribute('data-email-source-tab') === sourceName;
        button.classList.toggle('active', active);
        button.removeAttribute('aria-selected');
        if (active) button.setAttribute('aria-current', 'page');
        else button.removeAttribute('aria-current');
      });
      emailSourceNavGroups.forEach(function (group) {
        var active = group.getAttribute('data-email-source-nav') === sourceName;
        group.hidden = !active;
        group.setAttribute('aria-hidden', active ? 'false' : 'true');
      });
      var preferredPanel = preferredSection ? document.querySelector('[data-email-section-panel="' + preferredSection + '"]') : null;
      var sectionName = preferredPanel && savEmailPanelSource(preferredPanel) === sourceName && savEmailSectionEnabled(preferredSection) && savEmailSectionTabAvailable(preferredSection, sourceName)
        ? preferredSection
        : savFirstEmailSection(sourceName);
      if (!sectionName) {
        sourceName = 'design';
        activeEmailSource = sourceName;
        emailSourceTabs.forEach(function (button) {
          var active = button.getAttribute('data-email-source-tab') === sourceName;
          button.classList.toggle('active', active);
          button.removeAttribute('aria-selected');
          if (active) button.setAttribute('aria-current', 'page');
          else button.removeAttribute('aria-current');
        });
        emailSourceNavGroups.forEach(function (group) {
          var active = group.getAttribute('data-email-source-nav') === sourceName;
          group.hidden = !active;
          group.setAttribute('aria-hidden', active ? 'false' : 'true');
        });
        sectionName = 'canvas';
      }
      if (registrationEmails) registrationEmails.hidden = sourceName !== 'core' && sourceName !== 'design';
      if (contactEmailSelector) contactEmailSelector.hidden = sourceName !== 'contact_form';
      addonEmailSelectors.forEach(function (selector) {
        selector.hidden = selector.getAttribute('data-sav-addon-email-selector') !== sourceName;
      });
      try { savWriteViewState('savEmailDesignerSource', sourceName); } catch (e) {}
      activateEmailSection(sectionName, true);
    }

    function activateEmailSection(name, sourceAlreadyActive) {
      var requestedPanel = document.querySelector('[data-email-section-panel="' + name + '"]');
      var requestedSource = savEmailPanelSource(requestedPanel);
      if (!requestedPanel || !savEmailSectionEnabled(name) || !savEmailSectionTabAvailable(name, requestedSource)) {
        name = savFirstEmailSection(activeEmailSource) || 'canvas';
        requestedPanel = document.querySelector('[data-email-section-panel="' + name + '"]');
        requestedSource = savEmailPanelSource(requestedPanel);
      }
      if (!sourceAlreadyActive && requestedSource && requestedSource !== activeEmailSource) {
        activateEmailSource(requestedSource, name);
        return;
      }
      emailSectionTabs.forEach(function (button) {
        var tabName = button.getAttribute('data-email-section-tab');
        var available = savEmailSectionEnabled(tabName);
        var active = available && savEmailTabSource(button) === activeEmailSource && tabName === name;
        button.classList.toggle('active', active);
        button.removeAttribute('aria-selected');
        if (active) button.setAttribute('aria-current', 'page');
        else button.removeAttribute('aria-current');
      });
      emailSectionPanels.forEach(function (panel) {
        var panelName = panel.getAttribute('data-email-section-panel');
        var active = savEmailPanelSource(panel) === activeEmailSource && savEmailSectionEnabled(panelName) && panelName === name;
        panel.classList.toggle('active', active);
        panel.hidden = !active;
      });
      try { savWriteViewState('savEmailDesignerSection', name); } catch (e) {}
      savScheduleEmailPreview(document.querySelector('[data-email-section-panel="' + name + '"]'), 40);
      setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 40);
    }
    emailSectionTabs.forEach(function (button) {
      button.addEventListener('click', function () { activateEmailSection(button.getAttribute('data-email-section-tab')); });
    });
    emailSourceTabs.forEach(function (button) {
      button.addEventListener('click', function () { activateEmailSource(button.getAttribute('data-email-source-tab')); });
    });
    savSyncEmailTemplateVisibility();
    var initialEmailSource = 'design';
    var initialEmailSection = 'canvas';
    try {
      initialEmailSource = savReadViewState('savEmailDesignerSource') || initialEmailSource;
      initialEmailSection = savReadViewState('savEmailDesignerSection') || initialEmailSection;
    } catch (e) {}
    var linkedEmailSource = transferParams.get('hmdia_email_source');
    if (requested === 'emails' && Array.from(emailSourceTabs).some(function (button) {
      return button.getAttribute('data-email-source-tab') === linkedEmailSource;
    })) initialEmailSource = linkedEmailSource;
    if (registrationEmails) {
      var mailPicker = registrationEmails.querySelector('[data-hmdia-email-picker]');
      var mailSelected = mailPicker.value;
      var inheritMail = registrationEmails.querySelector('[name="sav[form_mail_default]"]');
      function openMailForm(next) {
        if (settingsSaveBar && (settingsSaveBar.isBusy() || (settingsSaveBar.isDirty() && !window.confirm(mailPicker.dataset.discard)))) return;
        var url = new URL(window.location.href);
        ['updated', 'reset', 'validation_error', 'hmdia_contact_email_form'].forEach(function (name) { url.searchParams.delete(name); });
        if (next === 'shared') url.searchParams.delete('hmdia_registration_email_form');
        else url.searchParams.set('hmdia_registration_email_form', next);
        url.searchParams.set('hmdia_email_source', activeEmailSource);
        url.hash = 'emails';
        window.location.assign(url.href);
      }
      mailPicker.addEventListener('change', function () {
        var next = mailPicker.value;
        if (next === mailSelected) return;
        mailPicker.value = mailSelected;
        mailPicker.dispatchEvent(new Event('change'));
        openMailForm(next === '0' ? 'shared' : next);
      });
      var legacyMail = registrationEmails.querySelector('[data-hmdia-mail-legacy]');
      if (legacyMail) legacyMail.addEventListener('click', function () { openMailForm(legacyMail.dataset.hmdiaMailLegacy); });
      if (inheritMail) {
        document.querySelectorAll('[data-hmdia-mail-editor]').forEach(function (panel) {
          var alternate = JSON.parse(panel.dataset.hmdiaMailEditor);
          var subject = panel.querySelector('.sav-template-subject input');
          var body = panel.querySelector('.wp-editor-area');
          var help = panel.querySelector('[data-hmdia-mail-shared]');
          if (!body || !subject) return;
          function syncMailEditor() {
            var locked = inheritMail.checked;
            var editor = window.tinymce && window.tinymce.get(body.id);
            var ready = editor && editor.initialized;
            if (locked !== (panel.dataset.inherited === '1')) {
              // Keep both drafts separate, including edits made in Code mode.
              var visual = ready && !editor.isHidden();
              var current = { subject: subject.value, body: visual ? editor.getContent() : body.value };
              subject.value = alternate.subject;
              body.value = alternate.body;
              if (ready) {
                editor.setContent(alternate.body);
                editor.undoManager.clear();
                editor.undoManager.add();
              }
              alternate = current;
              panel.dataset.inherited = locked ? '1' : '0';
            }
            help.hidden = !locked;
            subject.readOnly = body.readOnly = locked;
            panel.querySelectorAll('.wp-editor-tools, .mce-toolbar-grp, .quicktags-toolbar, [data-hmdia-mail-variables]').forEach(function (bar) {
              bar.toggleAttribute('inert', locked);
            });
            if (ready) {
              if (editor.mode && editor.mode.set) editor.mode.set(locked ? 'readonly' : 'design');
              else if (editor.setMode) editor.setMode(locked ? 'readonly' : 'design');
              else editor.getBody().contentEditable = locked ? 'false' : 'true';
            }
          }
          panel.syncMailEditor = syncMailEditor;
          syncMailEditor();
          inheritMail.addEventListener('change', syncMailEditor);
        });
        inheritMail.addEventListener('change', function () {
          savScheduleEmailPreview(savActiveEmailPanel(), 30);
          window.dispatchEvent(new Event('resize'));
        });
      }
    }
    var contactEmailForm = contactEmailSelector ? contactEmailSelector.querySelector('[data-sav-contact-email-form-select]') : null;
    if (contactEmailForm) {
      var selectedContactEmailForm = contactEmailForm.value;
      if (requested === 'emails' && !linkedEmailSource && transferParams.has('hmdia_contact_email_form')) initialEmailSource = 'contact_form';
      contactEmailForm.addEventListener('change', function () {
        if (contactEmailForm.value === selectedContactEmailForm) return;
        if (settingsSaveBar && settingsSaveBar.isDirty() && !window.confirm(contactEmailForm.getAttribute('data-discard-message'))) {
          contactEmailForm.value = selectedContactEmailForm;
          contactEmailForm.dispatchEvent(new Event('change', { bubbles: true }));
          return;
        }
        var url = new URL(window.location.href);
        url.searchParams.delete('hmdia_email_source');
        url.searchParams.set('hmdia_contact_email_form', contactEmailForm.value);
        ['updated', 'reset', 'validation_error'].forEach(function (name) { url.searchParams.delete(name); });
        url.hash = 'emails';
        window.location.assign(url.href);
      });
    }
    addonEmailSelectors.forEach(function (selector) {
      var select = selector.querySelector('[data-sav-addon-email-form-select]');
      if (!select) return;
      var selected = select.value;
      var param = select.getAttribute('data-sav-addon-email-form-select');
      select.addEventListener('change', function () {
        if (select.value === selected) return;
        if (settingsSaveBar && settingsSaveBar.isDirty() && !window.confirm(select.getAttribute('data-discard-message'))) {
          select.value = selected;
          select.dispatchEvent(new Event('change'));
          return;
        }
        var url = new URL(window.location.href);
        url.searchParams.set('hmdia_email_source', selector.getAttribute('data-sav-addon-email-selector'));
        url.searchParams.set(param, select.value);
        url.searchParams.delete('hmdia_contact_email_form');
        ['updated', 'reset', 'validation_error'].forEach(function (name) { url.searchParams.delete(name); });
        url.hash = 'emails';
        window.location.assign(url.href);
      });
    });
    activateEmailSource(initialEmailSource, initialEmailSection);
    Object.keys(emailTemplateToggleMap).concat(Object.keys(emailDesignToggleMap)).forEach(function (name) {
      var settingName = emailTemplateToggleMap[name] || emailDesignToggleMap[name];
      var toggle = document.querySelector('[name="sav[' + settingName + ']"]');
      if (toggle) toggle.addEventListener('change', savSyncEmailTemplateVisibility);
    });

    // Mirror the simple primary-authentication choices into the established
    // compatibility flags used by previews, email delivery, and front-end forms.
    var codeVerification = document.querySelector('[name="sav[login_verification]"]');
    var linkVerification = document.querySelector('[name="sav[login_verification_link]"]');
    var regCodeVerification = document.querySelector('[name="sav[registration_verification]"]');
    var regLinkVerification = document.querySelector('[name="sav[registration_verification_link]"]');
    var regSmsVerification = document.querySelector('[name="sav[registration_verification_sms]"]');
    var passwordlessToggle = document.querySelector('[name="sav[passwordless_enabled]"]');
    var passwordlessMethod = document.querySelector('[data-sav-passwordless-method]');
    var passwordlessOptions = document.querySelector('[data-sav-passwordless-options]');
    var primaryAuthentication = document.querySelector('[data-sav-primary-authentication]');
    var signinPasswordEnabled = document.querySelector('[name="sav[signin_password_enabled]"]');
    var signinEmailCodeEnabled = document.querySelector('[name="sav[signin_email_code_enabled]"]');
    var signinMagicLinkEnabled = document.querySelector('[name="sav[signin_magic_link_enabled]"]');
    var signinSmsEnabled = document.querySelector('[name="sav[signin_sms_enabled]"]');
    var signinPasskeyName = 'hmdia_general_addons[passkey_login][enabled]';
    var signinPasskeyEnabled = document.querySelector('[name="' + signinPasskeyName + '"]');
    var registrationMethod = document.querySelector('[data-sav-registration-method]');
    var registrationVerificationMethod = document.querySelector('[data-sav-registration-verification-method]');
    var registrationVerificationWrap = document.querySelector('[data-sav-registration-verification-wrap]');
    var codeDeliverySettings = document.querySelector('[data-sav-code-delivery-settings]');
    var emailOtpSettings = document.querySelector('[data-sav-email-otp-settings]');
    // Keep collapsed controls in the form so unsaved values and limits are still submitted.
    document.querySelectorAll('.sav-auth-fold-trigger').forEach(function (button) {
      var body = document.getElementById(button.getAttribute('aria-controls'));
      var summary = button.parentNode.querySelector('.sav-auth-fold-summary');
      if (!body || !summary) return;
      var preset = body.querySelector('select[name="sav[password_policy_preset]"]');
      var fields = body.querySelectorAll('input[type="number"]');
      var format = summary.getAttribute('data-format') || '';
      var roleRegistration = body.querySelector('[name="sav[registration_role_redirects_enabled]"]');
      var roleLogin = body.querySelector('[name="sav[login_role_redirects_enabled]"]');
      var background = summary.hasAttribute('data-sav-color-summary') && body.querySelector('[data-sav-color-value]');

      function updateSummary() {
        if (roleRegistration && roleLogin) {
          var status = roleRegistration.checked
            ? (roleLogin.checked ? 'both-on' : 'registration-only')
            : (roleLogin.checked ? 'login-only' : 'both-off');
          summary.textContent = summary.getAttribute('data-' + status);
          return;
        }
        if (background) {
          var color = savNormalizeHex(background.value);
          summary.textContent = color || '—';
          summary.style.setProperty('--sav-component-color', color || 'transparent');
          return;
        }
        if (preset) {
          var selected = preset.options[preset.selectedIndex];
          summary.textContent = selected ? selected.textContent.trim() : '';
          return;
        }
        summary.textContent = format.replace(/%(\d+)\$s/g, function (token, index) {
          var field = fields[Number(index) - 1];
          return field && field.value !== '' ? field.value : '—';
        });
      }

      function expand(open) {
        if (!open) updateSummary();
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        summary.hidden = open;
        body.hidden = !open;
      }

      button.addEventListener('click', function () { expand(body.hidden); });
      body.addEventListener('invalid', function () { expand(true); }, true);
      body.addEventListener('input', updateSummary);
      body.addEventListener('change', updateSummary);
      if (button.form) button.form.addEventListener('reset', function () { setTimeout(updateSummary, 0); });
      expand(false);
    });

    var restoreLimits = document.querySelector('[data-sav-restore-verification-limits]');
    if (restoreLimits) {
      restoreLimits.addEventListener('click', function () {
        var defaults = JSON.parse(restoreLimits.getAttribute('data-sav-restore-verification-limits'));
        var fields = restoreLimits.closest('[data-sav-verification-limits]').querySelectorAll('input[type="number"]');
        fields.forEach(function (field, index) {
          field.value = defaults[index];
          field.dispatchEvent(new Event('input', { bubbles: true }));
          field.dispatchEvent(new Event('change', { bubbles: true }));
        });
      });
    }
    var registrationSmsMessage = document.querySelector('[data-sav-registration-sms-message]');
    var registrationPasswordPolicy = document.querySelector('[data-sav-registration-password-policy]');
    var passwordCodeSettings = document.querySelector('[data-sav-password-code-settings]');
    var registrationVerificationLastValid = 'email_otp';
    var registrationMethodLastValue = registrationMethod ? (registrationMethod.value || 'password') : 'password';
    if (registrationVerificationMethod) {
      var initialRegistrationOption = registrationVerificationMethod.options[registrationVerificationMethod.selectedIndex];
      registrationVerificationLastValid = initialRegistrationOption && initialRegistrationOption.hasAttribute('data-sav-sms-needs-configuration')
        ? 'email_otp'
        : (registrationVerificationMethod.value === 'magic_link' ? 'magic_link' : 'email_otp');
    }
    var authSelectRefreshers = [];

    var authInlinePreviews = Array.prototype.slice.call(document.querySelectorAll('[data-sav-auth-inline-preview]'));
    var authInlinePreviewTimers = new Map();
    var authInlinePreviewControllers = new Map();
    var authPreviewSettingsForm = document.querySelector('form.sav-settings-form') || document.querySelector('form[action*="hmdia_registration_save_settings"]');

    function savAuthPreviewSettingAllowed(name, prefix) {
      if (name === signinPasskeyName) return true;
      if (!name || name.indexOf('sav[') !== 0) return false;
      if (name.indexOf('sav[' + prefix + '_') === 0) return true;
      return [
        'sav[default_signin_method]', 'sav[signin_password_enabled]', 'sav[signin_email_code_enabled]', 'sav[signin_magic_link_enabled]', 'sav[signin_sms_enabled]',
        'sav[login_alternate_methods_label]', 'sav[login_alternate_methods_per_row]',
        'sav[primary_authentication]', 'sav[registration_method]', 'sav[registration_verification_method]',
        'sav[passwordless_enabled]', 'sav[passwordless_method]',
        'sav[registration_verification]', 'sav[registration_verification_link]', 'sav[registration_verification_sms]',
        'sav[login_verification]', 'sav[login_verification_link]',
        'sav[two_factor_enabled]', 'sav[captcha_provider]', 'sav[captcha_registration]', 'sav[captcha_login]',
        'sav[recaptcha_site_key]', 'sav[turnstile_site_key]'
      ].indexOf(name) !== -1;
    }

    function savCollectAuthPreviewSettings(prefix) {
      var params = new URLSearchParams();
      if (!authPreviewSettingsForm) return params.toString();
      authPreviewSettingsForm.querySelectorAll('[name]').forEach(function (control) {
        var name = control.getAttribute('name') || '';
        if (!savAuthPreviewSettingAllowed(name, prefix) || control.disabled) return;
        if (name === signinPasskeyName) {
          params.append('hmdia_preview[passkey_login_enabled]', control.checked ? '1' : '0');
          return;
        }
        var tag = String(control.tagName || '').toLowerCase();
        var type = String(control.getAttribute('type') || '').toLowerCase();
        if (type === 'checkbox') {
          params.append(name, control.checked ? (control.value || '1') : '0');
          return;
        }
        if (type === 'radio') {
          if (control.checked) params.append(name, control.value || '');
          return;
        }
        if (tag === 'select' && control.multiple) {
          Array.prototype.forEach.call(control.options || [], function (option) {
            if (option.selected) params.append(name, option.value);
          });
          return;
        }
        params.append(name, control.value == null ? '' : control.value);
      });
      return params.toString();
    }

    var registrationEditorId = settingsForm && settingsForm.querySelector('[name="hmdia_reg_edit_id"]');
    var registrationEditorDesign = settingsForm && settingsForm.querySelector('[data-reg-option="design"]');
    function savRegistrationPreviewOptions(body, prefix) {
      if (prefix !== 'reg' || !registrationEditorId) return;
      body.set('hmdia_reg_edit_id', registrationEditorId.value);
      if (registrationEditorDesign && savRegistrationPreviewDesign) {
        body.set('design', JSON.stringify(savRegistrationPreviewDesign()));
      }
    }

    function savLoadAuthInlinePreview(box) {
      if (!box || !window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || !HMDIA_Registration_Admin.formPreviewNonce) return;
      var prefix = box.getAttribute('data-preview-prefix') === 'login' ? 'login' : 'reg';
      var frame = box.querySelector('[data-sav-auth-inline-preview-frame]');
      var loading = box.querySelector('[data-sav-auth-inline-preview-loading]');
      if (!frame) return;

      var oldController = authInlinePreviewControllers.get(box);
      if (oldController && typeof oldController.abort === 'function') oldController.abort();
      var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
      authInlinePreviewControllers.set(box, controller);
      if (loading) {
        loading.textContent = 'Updating…';
        loading.hidden = false;
      }

      var body = new URLSearchParams();
      body.set('action', 'hmdia_registration_form_preview');
      body.set('nonce', HMDIA_Registration_Admin.formPreviewNonce);
      body.set('prefix', prefix);
      body.set('settings', savCollectAuthPreviewSettings(prefix));
      savRegistrationPreviewOptions(body, prefix);
      fetch(HMDIA_Registration_Admin.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
        body: body.toString(),
        signal: controller ? controller.signal : undefined
      }).then(function (response) { return response.json(); }).then(function (payload) {
        if (!payload || !payload.success || !payload.data || !payload.data.html) throw new Error('Preview unavailable');
        frame.srcdoc = savDesignInjectPreviewHtml(payload.data.html, prefix === 'reg' ? 'registration' : 'login', prefix);
      }).catch(function (error) {
        if (error && error.name === 'AbortError') return;
        if (loading) {
          loading.hidden = false;
          loading.textContent = 'Preview unavailable';
        }
      });
    }

    function savScheduleAuthInlinePreview(box, delay) {
      if (!box) return;
      var oldTimer = authInlinePreviewTimers.get(box);
      if (oldTimer) window.clearTimeout(oldTimer);
      authInlinePreviewTimers.set(box, window.setTimeout(function () {
        authInlinePreviewTimers.delete(box);
        savLoadAuthInlinePreview(box);
      }, typeof delay === 'number' ? delay : 160));
    }

    if (authInlinePreviews.length) {
      // The editor column can be narrower than a desktop form preview.
      var authPreviewMobile = window.matchMedia('(max-width: 782px)');
      authInlinePreviews.forEach(function (box) {
        var frame = box.querySelector('[data-sav-auth-inline-preview-frame]');
        var loading = box.querySelector('[data-sav-auth-inline-preview-loading]');
        if (!frame) return;
        function syncDevice() {
          if (!frame.contentWindow) return;
          frame.contentWindow.postMessage({
            type: 'savFormPreviewDevice',
            device: authPreviewMobile.matches ? 'mobile' : 'desktop'
          }, '*');
        }
        frame.addEventListener('load', function () {
          syncDevice();
          if (loading) loading.hidden = true;
        });
        authPreviewMobile.addEventListener('change', syncDevice);
        syncDevice();
      });
    }

    window.addEventListener('message', function (event) {
      if (!event.data || event.data.type !== 'savFormPreviewHeight') return;
      authInlinePreviews.forEach(function (box) {
        var frame = box.querySelector('[data-sav-auth-inline-preview-frame]');
        var prefix = box.getAttribute('data-preview-prefix') === 'login' ? 'login' : 'reg';
        if (!frame || !frame.contentWindow || event.source !== frame.contentWindow || event.data.prefix !== prefix) return;
        savSetMeasuredPreviewHeight(frame, event.data.height);
        var width = event.data.nativeWidth;
        if (Number.isFinite(width) && width > 0 && width <= 1600) {
          box.style.setProperty('--sav-auth-preview-native-width', Math.ceil(width) + 'px');
        } else {
          box.style.removeProperty('--sav-auth-preview-native-width');
        }
        var loading = box.querySelector('[data-sav-auth-inline-preview-loading]');
        if (loading) loading.hidden = true;
      });
    });

    if (authPreviewSettingsForm && authInlinePreviews.length) {
      ['input', 'change'].forEach(function (eventName) {
        authPreviewSettingsForm.addEventListener(eventName, function (event) {
          var target = event.target;
          var name = target && target.getAttribute ? target.getAttribute('name') || '' : '';
          if (!name) return;
          authInlinePreviews.forEach(function (box) {
            var prefix = box.getAttribute('data-preview-prefix') === 'login' ? 'login' : 'reg';
            if (savAuthPreviewSettingAllowed(name, prefix) || (prefix === 'reg' && target === registrationEditorDesign)) savScheduleAuthInlinePreview(box, 180);
          });
        });
      });
    }


    function savHideAuthenticationNativeSelect(select) {
      select.hidden = true;
      select.tabIndex = -1;
      select.setAttribute('aria-hidden', 'true');
      select.style.setProperty('display', 'none', 'important');
    }

    function savRemoveGenericAuthenticationSelect(select) {
      var genericRoot = select ? select.closest('[data-sav-admin-select]') : null;
      if (!genericRoot || !genericRoot.parentNode) return;

      var parent = genericRoot.parentNode;
      var genericTrigger = genericRoot.querySelector('[data-sav-admin-select-trigger]');
      var genericMenuId = genericTrigger ? genericTrigger.getAttribute('aria-controls') : '';
      var genericMenu = genericMenuId ? document.getElementById(genericMenuId) : null;
      var existingAuthRoot = genericRoot.querySelector('.sav-auth-choice-select');

      parent.insertBefore(select, genericRoot);
      if (existingAuthRoot) parent.insertBefore(existingAuthRoot, genericRoot);
      if (genericMenu && genericMenu.parentNode && !genericRoot.contains(genericMenu)) {
        genericMenu.parentNode.removeChild(genericMenu);
      }
      parent.removeChild(genericRoot);

      select.removeAttribute('data-sav-select-enhanced');
      select.classList.remove('sav-admin-native-select');
      select.removeAttribute('aria-hidden');
      select.removeAttribute('tabindex');
      select.hidden = false;
      select.style.removeProperty('display');
    }

    function savEnhanceAuthenticationSelect(select) {
      if (!select) return;
      savRemoveGenericAuthenticationSelect(select);

      var existingRoot = select.nextElementSibling && select.nextElementSibling.classList.contains('sav-auth-choice-select')
        ? select.nextElementSibling
        : null;
      if (select.getAttribute('data-sav-auth-select-enhanced') === '1' && existingRoot) {
        savHideAuthenticationNativeSelect(select);
        return;
      }
      select.removeAttribute('data-sav-auth-select-enhanced');
      select.setAttribute('data-sav-auth-select-enhanced', '1');
      select.classList.add('sav-auth-native-select');
      var owner = select.closest('.sav-field');
      if (owner) owner.classList.add('sav-auth-enhanced-field');
      var root = document.createElement('div');
      root.className = 'sav-auth-choice-select';
      var trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'sav-auth-choice-trigger';
      trigger.setAttribute('aria-haspopup', 'listbox');
      trigger.setAttribute('aria-expanded', 'false');
      trigger.innerHTML = '<span data-sav-auth-choice-label></span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>';
      var popover = document.createElement('div');
      popover.className = 'sav-auth-choice-popover';
      popover.setAttribute('role', 'listbox');
      popover.hidden = true;
      root.appendChild(trigger);
      root.appendChild(popover);
      select.insertAdjacentElement('afterend', root);
      savHideAuthenticationNativeSelect(select);

      function close() {
        popover.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
      }
      function refresh() {
        popover.innerHTML = '';
        Array.prototype.forEach.call(select.options || [], function (option) {
          if (option.hidden) return;
          var button = document.createElement('button');
          var proFeature = option.getAttribute('data-sav-pro-feature') || '';
          var proLocked = !!proFeature && !!option.disabled;
          var smsNeedsConfiguration = option.hasAttribute('data-sav-sms-needs-configuration');
          button.type = 'button';
          button.setAttribute('role', 'option');
          button.setAttribute('data-value', option.value);
          if (proLocked) {
            button.classList.add('is-pro-locked');
            button.setAttribute('aria-disabled', 'true');
            var crown = document.createElement('span');
            crown.className = 'sav-pro-badge sav-auth-option-pro-badge';
            crown.setAttribute('data-sav-pro-feature', proFeature);
            crown.setAttribute('aria-hidden', 'true');
            crown.textContent = 'PRO';
            var optionLabel = document.createElement('span');
            optionLabel.className = 'sav-auth-option-label';
            optionLabel.textContent = option.textContent || option.value;
            button.appendChild(crown);
            button.appendChild(optionLabel);
          } else {
            button.textContent = option.textContent || option.value;
            button.disabled = !!option.disabled;
          }
          if (smsNeedsConfiguration) button.setAttribute('data-sav-sms-needs-configuration', '');
          var active = option.value === select.value;
          button.classList.toggle('is-selected', active);
          button.setAttribute('aria-selected', active ? 'true' : 'false');
          button.addEventListener('click', function () {
            if (proLocked) {
              savOpenProPopover(button, proFeature);
              return;
            }
            if (smsNeedsConfiguration) {
              close();
              trigger.focus();
              savShowSmsConfigurationMessage(select === registrationMethod ? 'registration_method' : 'registration_verification');
              return;
            }
            if (button.disabled) return;
            select.value = option.value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            close();
            trigger.focus();
          });
          popover.appendChild(button);
        });
        var selectedOption = select.options && select.selectedIndex >= 0 ? select.options[select.selectedIndex] : null;
        var label = trigger.querySelector('[data-sav-auth-choice-label]');
        if (label) {
          label.innerHTML = '';
          var selectedProFeature = selectedOption ? (selectedOption.getAttribute('data-sav-pro-feature') || '') : '';
          if (selectedProFeature && selectedOption.disabled) {
            var selectedCrown = document.createElement('span');
            selectedCrown.className = 'sav-pro-badge sav-auth-option-pro-badge';
            selectedCrown.setAttribute('data-sav-pro-feature', selectedProFeature);
            selectedCrown.setAttribute('aria-hidden', 'true');
            selectedCrown.textContent = 'PRO';
            label.appendChild(selectedCrown);
          }
          var selectedLabel = document.createElement('span');
          selectedLabel.textContent = selectedOption ? selectedOption.textContent : '';
          label.appendChild(selectedLabel);
        }
        trigger.disabled = !!select.disabled;
      }
      trigger.addEventListener('click', function () {
        if (trigger.disabled) return;
        var opening = popover.hidden;
        document.querySelectorAll('.sav-auth-choice-popover').forEach(function (other) { if (other !== popover) other.hidden = true; });
        popover.hidden = !opening;
        trigger.setAttribute('aria-expanded', opening ? 'true' : 'false');
      });
      document.addEventListener('pointerdown', function (event) { if (!root.contains(event.target)) close(); });
      root.addEventListener('keydown', function (event) { if (event.key === 'Escape') { close(); trigger.focus(); } });
      select.addEventListener('change', refresh);
      if (typeof MutationObserver !== 'undefined') {
        new MutationObserver(refresh).observe(select, { attributes: true, subtree: true, attributeFilter: ['disabled'] });
      }
      authSelectRefreshers.push(refresh);
      refresh();
    }

    function savRefreshAuthenticationSelects() {
      authSelectRefreshers.forEach(function (refresh) { refresh(); });
    }
    savEnhanceAuthenticationSelect(primaryAuthentication);
    savEnhanceAuthenticationSelect(registrationMethod);
    savEnhanceAuthenticationSelect(registrationVerificationMethod);

    function savSetToggleDisabled(toggle, disabled) {
      if (!toggle) return;
      toggle.disabled = !!disabled;
      var row = toggle.closest('.sav-toggle-row');
      if (row) row.classList.toggle('is-disabled', !!disabled);
    }

    function savToggleIsProLocked(toggle) {
      var row = toggle ? toggle.closest('.sav-toggle-row') : null;
      return !!(row && row.classList.contains('sav-pro-option'));
    }

    function savHasVerification(prefix) {
      var isLogin = prefix === 'login';
      var code = isLogin ? codeVerification : regCodeVerification;
      var link = isLogin ? linkVerification : regLinkVerification;
      return !!((code && code.checked) || (link && link.checked));
    }

    var savRuleToastTimer = null;
    function savHidePasswordRuleMessage() {
      var toast = document.querySelector('[data-sav-password-rule-toast]');
      var backdrop = document.querySelector('[data-sav-password-rule-backdrop]');
      if (toast) toast.classList.remove('is-visible');
      if (backdrop) backdrop.classList.remove('is-visible');
    }

    function savShowPasswordRuleMessage(prefix, customMessage) {
      var backdrop = document.querySelector('[data-sav-password-rule-backdrop]');
      if (!backdrop) {
        backdrop = document.createElement('div');
        backdrop.className = 'sav-admin-rule-backdrop';
        backdrop.setAttribute('data-sav-password-rule-backdrop', '');
        backdrop.setAttribute('aria-hidden', 'true');
        document.body.appendChild(backdrop);
        backdrop.addEventListener('click', savHidePasswordRuleMessage);
      }

      var toast = document.querySelector('[data-sav-password-rule-toast]');
      if (!toast) {
        toast = document.createElement('div');
        toast.className = 'sav-admin-rule-toast';
        toast.setAttribute('data-sav-password-rule-toast', '');
        toast.setAttribute('role', 'alert');
        toast.setAttribute('aria-live', 'assertive');
        document.body.appendChild(toast);
      }

      if (customMessage) {
        toast.textContent = customMessage;
      } else if (prefix === 'login') {
        toast.textContent = 'To hide the password field, first enable “Email OTP” or “Magic Link” in General → Authentication.';
      } else {
        toast.textContent = 'To hide the password field, first enable “Email OTP” or “Magic Link” in General → Authentication.';
      }

      backdrop.classList.add('is-visible');
      toast.classList.add('is-visible');
      if (savRuleToastTimer) window.clearTimeout(savRuleToastTimer);
      savRuleToastTimer = window.setTimeout(savHidePasswordRuleMessage, 5200);
    }

    function savPasswordlessActive() {
      return !!(signinPasswordEnabled && !signinPasswordEnabled.checked);
    }

    function savRegistrationPasswordlessActive() {
      return !!(registrationMethod && registrationMethod.value && registrationMethod.value !== 'password');
    }

    function savLockControl(control, locked, reason) {
      if (!control) return;
      control.disabled = !!locked;
      var owner = control.closest('.sav-toggle-row, .sav-built-in-field, .sav-field, .sav-custom-fields, .ui-field, .ui-registration-core-row, .ui-custom-fields-builder');
      if (owner) {
        owner.classList.toggle('is-auth-locked', !!locked);
        if (locked && reason) owner.setAttribute('data-sav-auth-lock-reason', reason);
        else owner.removeAttribute('data-sav-auth-lock-reason');
      }
    }

    function savSyncAuthenticationLocks() {
      var method = registrationMethod ? (registrationMethod.value || 'password') : 'password';
      var phoneRegistration = method === 'sms_code';
      var emailRegistration = !phoneRegistration;
      var identityReason = phoneRegistration
        ? 'Phone number registration uses the phone number as the login identity.'
        : 'Email registration uses the email address as the login identity.';
      var smsReason = 'Phone number is required while Phone number registration is active.';

      var phone = document.querySelector('[name="sav[reg_show_phone]"]');
      var phoneRequired = document.querySelector('[name="sav[reg_required_icon_phone]"]');
      var emailToggle = document.querySelector('[name="sav[reg_show_email]"]');
      var emailRequiredPill = document.querySelector('[data-sav-registration-email-required]');
      var emailToggleWrap = document.querySelector('[data-sav-registration-email-toggle]');
      var emailLockedToggle = document.querySelector('[data-sav-registration-email-locked]');

      if (emailRequiredPill) emailRequiredPill.hidden = phoneRegistration;
      if (emailToggleWrap) emailToggleWrap.hidden = !phoneRegistration;
      if (emailLockedToggle) emailLockedToggle.hidden = phoneRegistration;
      if (emailToggle && emailRegistration) emailToggle.checked = true;

      if (phoneRegistration) {
        if (phone) phone.checked = true;
        if (phoneRequired) phoneRequired.checked = true;
      }
      savLockControl(phone, phoneRegistration, smsReason);
      savLockControl(phoneRequired, phoneRegistration, smsReason);

      var loginIdentity = document.querySelector('[name="sav[login_identity]"]');
      if (loginIdentity) loginIdentity.value = phoneRegistration ? 'phone' : 'email';
      savLockControl(loginIdentity, true, identityReason);

      if (registrationVerificationWrap) {
        registrationVerificationWrap.hidden = false;
        registrationVerificationWrap.classList.toggle('is-auth-locked', phoneRegistration);
        if (phoneRegistration) registrationVerificationWrap.setAttribute('data-sav-auth-lock-reason', 'Phone number registration is verified with SMS OTP.');
        else registrationVerificationWrap.removeAttribute('data-sav-auth-lock-reason');
      }
      if (registrationVerificationMethod) {
        Array.prototype.forEach.call(registrationVerificationMethod.options || [], function (option) {
          var noneOption = option.value === 'none';
          var phoneOption = option.value === 'sms_otp';
          var emailOption = option.value === 'email_otp' || option.value === 'magic_link';
          var visible = phoneRegistration ? phoneOption : (method === 'password' ? (noneOption || emailOption) : emailOption);
          option.hidden = !visible;
          option.disabled = !visible;
        });
        if (phoneRegistration) {
          registrationVerificationMethod.value = 'sms_otp';
        } else if (method === 'passwordless') {
          if (registrationVerificationMethod.value !== 'email_otp' && registrationVerificationMethod.value !== 'magic_link') {
            registrationVerificationMethod.value = registrationVerificationLastValid === 'magic_link' ? 'magic_link' : 'email_otp';
          }
        } else if (registrationVerificationMethod.value !== 'none' && registrationVerificationMethod.value !== 'email_otp' && registrationVerificationMethod.value !== 'magic_link') {
          registrationVerificationMethod.value = 'none';
        }
        registrationVerificationMethod.disabled = phoneRegistration;
      }
      savRefreshAuthenticationSelects();
    }
    document.addEventListener('pointerdown', function (event) {
      var locked = event.target.closest('[data-sav-auth-lock-reason]');
      if (!locked) return;
      event.preventDefault();
      savShowPasswordRuleMessage('', locked.getAttribute('data-sav-auth-lock-reason'));
    }, true);

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        savHidePasswordRuleMessage();
      }
    });

    function savSyncPasswordRules(prefix) {
      var password = document.querySelector('[name="sav[' + prefix + '_show_password]"]');
      if (!password) return;

      var isLogin = prefix === 'login';
      var hasVerification = savHasVerification(prefix);
      var confirm = document.querySelector('[name="sav[' + prefix + '_show_password_confirm]"]');
      var lost = isLogin ? document.querySelector('[name="sav[login_show_lost_password]"]') : null;
      var passwordlessActive = prefix === 'reg'
        ? savRegistrationPasswordlessActive()
        : !!(passwordlessToggle && passwordlessToggle.checked && passwordlessMethod && (passwordlessMethod.value === 'code' || passwordlessMethod.value === 'link' || passwordlessMethod.value === 'sms'));
      var changed = false;

      if (passwordlessActive) {
        if (password.checked) {
          password.checked = false;
          changed = true;
        }
        if (confirm && confirm.checked) {
          confirm.checked = false;
          changed = true;
        }
        // Keep the saved Lost password preference intact; it is simply hidden
        // while Passwordless is active and returns when normal password login does.
        savSetToggleDisabled(password, true);
        savSetToggleDisabled(confirm, true);
        savSetToggleDisabled(lost, true);
      } else {
        if (!hasVerification && !password.checked) {
          password.checked = true;
          changed = true;
        }

        // Keep Show Password interactive so an attempted invalid change can explain
        // what the administrator needs to enable first instead of silently disabling it.
        savSetToggleDisabled(password, false);

        if (!password.checked) {
          if (confirm && confirm.checked) {
            confirm.checked = false;
            changed = true;
          }
          if (lost && lost.checked) {
            lost.checked = false;
            changed = true;
          }
        }
        savSetToggleDisabled(confirm, !password.checked);
        savSetToggleDisabled(lost, !password.checked);
      }

      if (changed) {
        document.dispatchEvent(new CustomEvent('sav:password-rules-updated', { detail: { prefix: prefix } }));
      }
    }

    function savForcePasswordFieldsOn(prefix) {
      var prefixes = prefix ? [prefix] : ['reg', 'login'];
      prefixes.forEach(function (currentPrefix) {
        var password = document.querySelector('[name="sav[' + currentPrefix + '_show_password]"]');
        var confirm = currentPrefix === 'reg' ? document.querySelector('[name="sav[reg_show_password_confirm]"]') : null;
        var changed = false;
        if (password && !password.checked) {
          password.checked = true;
          changed = true;
        }

        if (changed) {
          document.dispatchEvent(new CustomEvent('sav:password-rules-updated', { detail: { prefix: currentPrefix } }));
        }
      });
    }

    function savSyncWooPopupOptions() {
      var toggle = document.querySelector('[name="sav[woo_popup_enabled]"]');
      var enabled = !!(toggle && toggle.checked);
      document.querySelectorAll('[data-sav-woo-popup-options], [data-sav-popup-design-navigation]').forEach(function (options) {
        options.hidden = !enabled;
      });
      document.querySelectorAll('[data-sav-popup-settings-tab]').forEach(function (button) {
        var general = button.getAttribute('data-sav-popup-settings-tab') === 'general';
        button.disabled = !enabled && !general;
        button.hidden = !enabled && !general;
      });
      if (!enabled) {
        document.querySelectorAll('.sav-popup-settings-content [data-sav-page-select-popover]').forEach(function (popover) { popover.hidden = true; });
        document.querySelectorAll('.sav-popup-settings-content [data-sav-page-select-trigger]').forEach(function (trigger) { trigger.setAttribute('aria-expanded', 'false'); });
        var generalTab = document.querySelector('[data-sav-popup-settings-tab="general"]');
        if (generalTab && !generalTab.classList.contains('active')) generalTab.click();
      }
    }
    function savSyncPopupButtonOptions() {
      var toggle = document.querySelector('[name="sav[woo_popup_button_enabled]"]');
      var options = document.querySelector('[data-sav-popup-button-options]');
      if (options) options.hidden = !(toggle && toggle.checked);
    }
    var savWooPopupToggle = document.querySelector('[name="sav[woo_popup_enabled]"]');
    var savPopupButtonToggle = document.querySelector('[name="sav[woo_popup_button_enabled]"]');
    if (savWooPopupToggle) savWooPopupToggle.addEventListener('change', savSyncWooPopupOptions);
    if (savPopupButtonToggle) savPopupButtonToggle.addEventListener('change', savSyncPopupButtonOptions);
    savSyncWooPopupOptions();
    savSyncPopupButtonOptions();

    document.querySelectorAll('[data-sav-popup-transparent-color]').forEach(function (control) {
      var opacityInput = control.querySelector('[data-sav-popup-opacity]');
      var opacityOutput = control.querySelector('[data-sav-popup-opacity-output]');
      function updateTransparencyOutput() {
        if (!opacityInput || !opacityOutput) return;
        opacityOutput.textContent = (100 - Math.max(0, Math.min(100, parseInt(opacityInput.value, 10) || 0))) + '%';
      }
      if (opacityInput) {
        opacityInput.addEventListener('input', updateTransparencyOutput);
        opacityInput.addEventListener('change', updateTransparencyOutput);
      }
      updateTransparencyOutput();
    });

    document.querySelectorAll('[data-sav-page-multiselect]').forEach(function (root) {
      var trigger = root.querySelector('[data-sav-page-select-trigger]');
      var popover = root.querySelector('[data-sav-page-select-popover]');
      var summary = root.querySelector('[data-sav-page-select-summary]');
      var search = root.querySelector('[data-sav-page-search]');
      var selectAll = root.querySelector('[data-sav-page-select-all]');
      var options = Array.prototype.slice.call(root.querySelectorAll('[data-sav-page-option]'));
      var selectedHost = root.querySelector('[data-sav-page-selected]');
      if (!trigger || !popover) return;

      function checks() { return options.map(function (option) { return option.querySelector('input[type="checkbox"]'); }).filter(Boolean); }
      function update() {
        var all = checks();
        var selected = all.filter(function (input) { return input.checked; });
        if (selectedHost) {
          selectedHost.textContent = '';
          selected.forEach(function (input) {
            var label = input.closest('[data-sav-page-option]').querySelector('strong');
            var title = label ? label.textContent : input.value;
            var chip = document.createElement('span');
            chip.className = 'sav-role-chip'; chip.setAttribute('data-sav-page-chip', input.value);
            var text = document.createElement('span'); text.textContent = title;
            var remove = document.createElement('button'); remove.type = 'button';
            remove.setAttribute('data-sav-page-remove', input.value);
            remove.setAttribute('aria-label', (root.getAttribute('data-sav-page-chips-label') || 'Remove page') + ': ' + title);
            remove.innerHTML = '<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>';
            chip.appendChild(text); chip.appendChild(remove); selectedHost.appendChild(chip);
          });
        }
        if (summary) summary.textContent = selected.length ? (selected.length + (selected.length === 1 ? ' page selected' : ' pages selected')) : 'Select pages';
        if (selectAll) {
          selectAll.checked = all.length > 0 && selected.length === all.length;
          selectAll.indeterminate = selected.length > 0 && selected.length < all.length;
        }
      }
      function close() { popover.hidden = true; trigger.setAttribute('aria-expanded','false'); }
      function open() { popover.hidden = false; trigger.setAttribute('aria-expanded','true'); if (search) window.setTimeout(function(){search.focus();},0); }
      trigger.addEventListener('click', function () { popover.hidden ? open() : close(); });
      if (search) search.addEventListener('input', function () {
        var needle = String(search.value || '').toLowerCase().trim();
        options.forEach(function (option) { option.hidden = !!needle && String(option.getAttribute('data-search') || '').indexOf(needle) === -1; });
      });
      if (selectAll) selectAll.addEventListener('change', function () { checks().forEach(function (input) { input.checked = selectAll.checked; }); update(); });
      root.addEventListener('change', function (event) { if (event.target.matches('input[type="checkbox"]')) update(); });
      if (selectedHost) selectedHost.addEventListener('click', function (event) {
        var remove = event.target.closest('[data-sav-page-remove]');
        if (!remove) return;
        var input = checks().find(function (item) { return item.value === remove.getAttribute('data-sav-page-remove'); });
        if (!input) return;
        input.checked = false;
        input.dispatchEvent(new Event('change', { bubbles: true }));
        var nextRemove = selectedHost.querySelector('[data-sav-page-remove]');
        (nextRemove || trigger).focus();
      });
      document.addEventListener('pointerdown', function (event) { if (!popover.hidden && !root.contains(event.target)) close(); });
      document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !popover.hidden) close(); });
      update();
    });

    function savMethodEnabled(toggle) {
      return !!(toggle && toggle.checked && !toggle.disabled && !savToggleIsProLocked(toggle));
    }

    function savPrimaryPasskeyAvailable() {
      var option = primaryAuthentication && primaryAuthentication.querySelector('option[value="passkey"]');
      return !!(option && option.getAttribute('data-sav-passkey-default-available') === '1' && savMethodEnabled(signinPasskeyEnabled));
    }

    function savSyncPasskeyTwoFactor() {
      var row = document.querySelector('[data-sav-2fa-method="passkey"]');
      if (!row) return;
      var toggle = row.querySelector('[data-sav-2fa-toggle]');
      var retained = row.querySelector('[data-sav-2fa-retain]');
      var notice = row.querySelector('[data-sav-passkey-primary-notice]');
      var blocked = savMethodEnabled(signinPasskeyEnabled);
      var wasBlocked = row.getAttribute('data-sav-passkey-primary-blocked') === '1';
      row.setAttribute('data-sav-passkey-primary-blocked', blocked ? '1' : '0');
      if (notice) notice.hidden = !blocked;
      if (blocked && toggle) {
        toggle.checked = false;
        toggle.disabled = true;
        toggle.setAttribute('aria-disabled', 'true');
        if (retained) retained.disabled = true;
        var dependentNotice = row.querySelector('[data-sav-2fa-lock]');
        if (dependentNotice) dependentNotice.hidden = true;
        row.classList.remove('is-locked');
      } else if (wasBlocked && toggle) {
        toggle.disabled = savToggleIsProLocked(toggle);
        toggle.setAttribute('aria-disabled', toggle.disabled ? 'true' : 'false');
        if (retained) retained.disabled = true;
      }
      if (blocked !== wasBlocked) document.dispatchEvent(new CustomEvent('sav:passkey-primary-policy-updated'));
    }

    function savNormalizeDefaultSigninMethod() {
      if (!primaryAuthentication) return 'password';

      var enabled = {
        password: !!(signinPasswordEnabled && signinPasswordEnabled.checked),
        email_code: savMethodEnabled(signinEmailCodeEnabled),
        magic_link: savMethodEnabled(signinMagicLinkEnabled),
        sms_code: savMethodEnabled(signinSmsEnabled)
      };

      if (!enabled.password && !enabled.email_code && !enabled.magic_link && !enabled.sms_code) {
        if (signinPasswordEnabled) {
          signinPasswordEnabled.checked = true;
          enabled.password = true;
        }
      }
      enabled.passkey = savPrimaryPasskeyAvailable();

      Array.prototype.forEach.call(primaryAuthentication.options || [], function (option) {
        option.hidden = false;
        option.disabled = !enabled[option.value];
      });

      var current = primaryAuthentication.value || '';
      if (!enabled[current]) {
        current = ['password', 'email_code', 'magic_link', 'sms_code'].filter(function (method) { return enabled[method]; })[0] || 'password';
      }
      primaryAuthentication.value = current;
      primaryAuthentication.disabled = false;
      return current;
    }
    function savApplyPasswordlessState() {
      if (!passwordlessToggle || !passwordlessMethod) return;
      var passwordless = savPasswordlessActive();
      var defaultMethod = primaryAuthentication ? (primaryAuthentication.value || 'password') : 'password';

      passwordlessToggle.checked = passwordless;
      passwordlessMethod.value = passwordless
        ? (defaultMethod === 'sms_code' ? 'sms' : (defaultMethod === 'magic_link' ? 'link' : 'code'))
        : '';

      if (passwordlessOptions) passwordlessOptions.hidden = !passwordless;
      passwordlessMethod.required = passwordless;
      document.querySelectorAll('[data-sav-passwordless-button-setting]').forEach(function (setting) {
        setting.hidden = !passwordless;
      });

      document.querySelectorAll('[data-sav-password-option]').forEach(function (item) {
        item.classList.toggle('sav-password-option-disabled', passwordless);
        if (passwordless) item.setAttribute('aria-hidden', 'true');
        else item.removeAttribute('aria-hidden');
      });

      if (passwordless) {
        var activePasswordOption = document.querySelector('[data-sav-password-option].active,[data-sav-password-option][aria-selected="true"]');
        if (activePasswordOption) {
          var fallback = document.querySelector('[data-email-section-tab="canvas"], [data-preview-nav="profile"]');
          if (fallback) fallback.click();
        }
      }
    }

    function savApplyRegistrationFieldDefaults(method) {
      var values = {
        reg_show_email: method !== 'sms_code',
        reg_show_password: method === 'password',
        reg_show_username: false,
        reg_show_first_name: false,
        reg_show_last_name: false,
        reg_show_phone: method === 'sms_code',
        reg_show_password_confirm: false,
        reg_required_icon_first_name: false,
        reg_required_icon_last_name: false,
        reg_required_icon_phone: method === 'sms_code'
      };
      Object.keys(values).forEach(function (key) {
        var control = document.querySelector('[name="sav[' + key + ']"]');
        if (control) control.checked = !!values[key];
      });

    }

    function savSyncSimpleAuthentication() {
      if (!primaryAuthentication) return;
      savSyncPasskeyTwoFactor();

      var selectedRegistrationMethod = registrationMethod ? (registrationMethod.value || 'password') : 'password';
      var passwordRegistration = selectedRegistrationMethod === 'password';
      var passwordlessRegistration = selectedRegistrationMethod === 'passwordless';
      var phoneRegistration = selectedRegistrationMethod === 'sms_code';

      if (registrationVerificationMethod) {
        if (phoneRegistration) {
          registrationVerificationMethod.value = 'sms_otp';
        } else if (passwordlessRegistration) {
          if (registrationVerificationMethod.value !== 'email_otp' && registrationVerificationMethod.value !== 'magic_link') {
            registrationVerificationMethod.value = registrationVerificationLastValid === 'magic_link' ? 'magic_link' : 'email_otp';
          }
        } else if (registrationVerificationMethod.value !== 'none' && registrationVerificationMethod.value !== 'email_otp' && registrationVerificationMethod.value !== 'magic_link') {
          registrationVerificationMethod.value = 'none';
        }
      }
      var registrationVerification = registrationVerificationMethod ? (registrationVerificationMethod.value || (passwordRegistration ? 'none' : 'email_otp')) : (passwordRegistration ? 'none' : 'email_otp');
      var defaultMethod = savNormalizeDefaultSigninMethod();
      var passwordEnabled = !!(signinPasswordEnabled && signinPasswordEnabled.checked);
      var emailCodeEnabled = savMethodEnabled(signinEmailCodeEnabled);
      var magicLinkEnabled = savMethodEnabled(signinMagicLinkEnabled);
      var passwordless = !passwordEnabled;

      var smsMessageNeeded = phoneRegistration || !!(twoFactorSmsToggle && twoFactorSmsToggle.checked);
      if (emailOtpSettings) emailOtpSettings.hidden = false;
      if (registrationSmsMessage) registrationSmsMessage.hidden = !smsMessageNeeded;
      if (codeDeliverySettings) codeDeliverySettings.hidden = false;
      if (registrationPasswordPolicy) registrationPasswordPolicy.hidden = !passwordRegistration;
      if (passwordCodeSettings) passwordCodeSettings.hidden = false;

      document.querySelectorAll('[data-sav-registration-password-option]').forEach(function (item) {
        item.classList.toggle('sav-password-option-disabled', !passwordRegistration);
        if (!passwordRegistration) item.setAttribute('aria-hidden', 'true');
        else item.removeAttribute('aria-hidden');
      });
      document.querySelectorAll('[data-sav-registration-passwordless-button-setting]').forEach(function (setting) {
        setting.hidden = passwordRegistration;
      });

      if (passwordlessToggle) passwordlessToggle.checked = passwordless;
      if (passwordlessMethod) {
        passwordlessMethod.value = passwordless
          ? (defaultMethod === 'sms_code' ? 'sms' : (defaultMethod === 'magic_link' ? 'link' : 'code'))
          : '';
      }

      var legacyPrimary = document.querySelector('input[type="hidden"][name="sav[primary_authentication]"]');
      if (legacyPrimary) {
        legacyPrimary.value = defaultMethod === 'sms_code' ? 'sms_otp' : (defaultMethod === 'email_code' ? 'email_otp' : defaultMethod);
      }

      if (codeVerification) codeVerification.checked = emailCodeEnabled;
      if (linkVerification) linkVerification.checked = magicLinkEnabled;
      if (regCodeVerification) regCodeVerification.checked = !phoneRegistration && registrationVerification === 'email_otp';
      if (regLinkVerification) regLinkVerification.checked = !phoneRegistration && registrationVerification === 'magic_link';
      if (regSmsVerification) regSmsVerification.checked = phoneRegistration;

      savApplyPasswordlessState();
      savSyncAllVerificationEmails();
      savSyncPasswordRules('reg');
      savSyncPasswordRules('login');
      savSyncAuthenticationLocks();
      savRefreshAuthenticationSelects();
      refreshAuthPageStatus();

      document.dispatchEvent(new CustomEvent('sav:password-rules-updated', { detail: { prefix: 'reg' } }));
      document.dispatchEvent(new CustomEvent('sav:password-rules-updated', { detail: { prefix: 'login' } }));
    }
    [signinPasswordEnabled, signinEmailCodeEnabled, signinMagicLinkEnabled, signinSmsEnabled, signinPasskeyEnabled].forEach(function (toggle) {
      if (!toggle) return;
      toggle.addEventListener('change', function () {
        if (toggle === signinPasswordEnabled && signinPasswordEnabled.checked) {
          savForcePasswordFieldsOn('login');
        }
        savSyncSimpleAuthentication();
      });
    });

    if (signinSmsEnabled) signinSmsEnabled.addEventListener('change', function () {
      var row = signinSmsEnabled.closest('.sav-toggle-row');
      if (!signinSmsEnabled.checked || !row || !row.classList.contains('sav-sms-needs-configuration')) return;
      signinSmsEnabled.checked = false;
      savSyncSimpleAuthentication();
      savShowSmsConfigurationMessage('signin_sms');
    });

    if (primaryAuthentication) primaryAuthentication.addEventListener('change', savSyncSimpleAuthentication);
    if (registrationMethod) registrationMethod.addEventListener('change', function () {
      var nextMethod = registrationMethod.value || 'password';

      if (registrationVerificationMethod) {
        if (nextMethod === 'sms_code') {
          registrationVerificationMethod.value = 'sms_otp';
        } else if (nextMethod === 'password') {
          registrationVerificationMethod.value = 'none';
        } else {
          var preferredVerification = registrationVerificationLastValid === 'magic_link' ? 'magic_link' : 'email_otp';
          registrationVerificationMethod.value = preferredVerification;
        }
      }
      if (primaryAuthentication) {
        if (nextMethod === 'password') primaryAuthentication.value = 'password';
        else if (nextMethod === 'sms_code') primaryAuthentication.value = 'sms_code';
      }

      savApplyRegistrationFieldDefaults(nextMethod);
      registrationMethodLastValue = nextMethod;
      savSyncSimpleAuthentication();
    });
    if (registrationVerificationMethod) registrationVerificationMethod.addEventListener('change', function () {
      var selectedOption = registrationVerificationMethod.options[registrationVerificationMethod.selectedIndex];
      if (registrationVerificationMethod.value === 'sms_otp' && selectedOption && selectedOption.hasAttribute('data-sav-sms-needs-configuration')) {
        registrationVerificationMethod.value = registrationVerificationLastValid;
        savSyncSimpleAuthentication();
        savShowSmsConfigurationMessage('registration_verification');
        return;
      }
      if (registrationVerificationMethod.value === 'email_otp' || registrationVerificationMethod.value === 'magic_link') {
        registrationVerificationLastValid = registrationVerificationMethod.value;
      }
      savSyncSimpleAuthentication();
    });

    // Strong-authentication controls stay compact until the main 2FA switch is on.
    var twoFactorToggle = document.querySelector('[name="sav[two_factor_enabled]"], [data-sav-pro-preview-setting="two_factor_enabled"]');
    var twoFactorPreviewOnly = !!(twoFactorToggle && (twoFactorToggle.hasAttribute('data-sav-pro-preview-setting') || twoFactorToggle.closest('.sav-free-two-factor-toggle')));
    var twoFactorOptions = document.querySelector('[data-sav-two-factor-options]');
    var twoFactorPolicy = document.querySelector('[data-sav-two-factor-policy]');
    var twoFactorRequirements = document.querySelector('[data-sav-two-factor-requirements]');
    var twoFactorOptionalHelp = document.querySelector('[data-sav-two-factor-optional-help]');
    function savRequiresTwoFactorRoles() {
      return !twoFactorPolicy || twoFactorPolicy.value === 'required';
    }
    function savSyncTwoFactorOptions() {
      if (!twoFactorOptions) return;
      twoFactorOptions.hidden = !(twoFactorToggle && twoFactorToggle.checked);
      var required = savRequiresTwoFactorRoles();
      if (twoFactorRequirements) twoFactorRequirements.hidden = !required;
      if (twoFactorOptionalHelp) twoFactorOptionalHelp.hidden = required;
    }
    var twoFactorMethodToggles = Array.prototype.slice.call(document.querySelectorAll('[name="sav[two_factor_totp_enabled]"], [name="sav[two_factor_passkey_enabled]"], [name="sav[two_factor_sms_enabled]"], [name="sav[two_factor_email_enabled]"]'));
    var twoFactorRoleToggles = Array.prototype.slice.call(document.querySelectorAll('[name="sav[two_factor_required_roles][]"]'));
    var twoFactorRoleGrid = document.querySelector('[data-sav-two-factor-role-grid]');
    var twoFactorSmsToggle = document.querySelector('[name="sav[two_factor_sms_enabled]"]');
    var twoFactorEmailToggle = document.querySelector('[name="sav[two_factor_email_enabled]"]');
    function savHasTwoFactorMethod() {
      return twoFactorMethodToggles.some(function (toggle) { return toggle.checked; });
    }
    function savClearTwoFactorValidation() {
      if (twoFactorOptions) twoFactorOptions.classList.remove('has-method-error');
      if (twoFactorRoleGrid) {
        twoFactorRoleGrid.classList.remove('has-error');
        twoFactorRoleGrid.removeAttribute('aria-invalid');
      }
    }
    function savHasTwoFactorRole() {
      return twoFactorRoleToggles.some(function (toggle) { return toggle.checked; });
    }
    function savSyncTwoFactorRequirementState() {
      if (!twoFactorRoleGrid) return;
      // Validation appears when Save is attempted, not simply because the
      // administrator has just switched 2FA on and is still choosing a role.
      if (!twoFactorToggle || !twoFactorToggle.checked || !savRequiresTwoFactorRoles() || savHasTwoFactorRole()) {
        twoFactorRoleGrid.classList.remove('has-error');
        twoFactorRoleGrid.removeAttribute('aria-invalid');
      }
    }
    function savValidateTwoFactorPolicy(showMessage) {
      savClearTwoFactorValidation();
      if (twoFactorPreviewOnly) return true;
      if (!twoFactorToggle || !twoFactorToggle.checked) return true;
      var hasMethod = savHasTwoFactorMethod();
      var roleMissing = savRequiresTwoFactorRoles() && !savHasTwoFactorRole();
      if (!hasMethod && twoFactorOptions) twoFactorOptions.classList.add('has-method-error');
      if (roleMissing && twoFactorRoleGrid) {
        twoFactorRoleGrid.classList.add('has-error');
        twoFactorRoleGrid.setAttribute('aria-invalid', 'true');
      }
      if (!hasMethod || roleMissing) {
        if (showMessage) {
          activateGeneralSection('authentication');
          activate('general', true);
          var messages = window.HMDIA_Registration_Admin || {};
          var message = !hasMethod
            ? messages.twoFactorMethodRequired || 'Enable at least one 2FA method before saving.'
            : messages.twoFactorRoleRequired || 'Select at least one role or choose “Optional for everyone”.';
          savShowPasswordRuleMessage('', message);
          window.setTimeout(function () {
            var target = !hasMethod ? twoFactorOptions : twoFactorRoleGrid;
            if (target) target.scrollIntoView({ behavior: 'smooth', block: 'center' });
          }, 80);
        }
        return false;
      }
      return true;
    }
    if (twoFactorToggle) twoFactorToggle.addEventListener('change', function () {
      savClearTwoFactorValidation();
      // Turning the master switch off must always be saveable and should not
      // destroy the administrator's selected methods, roles, or grace period.
      savSyncTwoFactorOptions();
      savSyncTwoFactorRequirementState();
      savSyncSimpleAuthentication();
    });
    if (twoFactorPolicy) twoFactorPolicy.addEventListener('change', function () {
      savClearTwoFactorValidation();
      savSyncTwoFactorOptions();
    });
    twoFactorMethodToggles.forEach(function (toggle) {
      toggle.addEventListener('change', function () {
        savClearTwoFactorValidation();
        savSyncTwoFactorRequirementState();
        if (toggle === twoFactorSmsToggle) savSyncSimpleAuthentication();
      });
    });
    twoFactorRoleToggles.forEach(function (toggle) {
      toggle.addEventListener('change', function () {
        savClearTwoFactorValidation();
        savSyncTwoFactorRequirementState();
      });
    });
    if (twoFactorSmsToggle) twoFactorSmsToggle.addEventListener('change', function () {
      var row = twoFactorSmsToggle.closest('.sav-toggle-row');
      if (!twoFactorSmsToggle.checked || !row || !row.classList.contains('sav-sms-needs-configuration')) return;
      twoFactorSmsToggle.checked = false;
      savSyncSimpleAuthentication();
      savShowSmsConfigurationMessage();
    });
    savSyncTwoFactorOptions();
    savSyncTwoFactorRequirementState();

    function savOpenSmsSettings() {
      activateGeneralSection('sms');
      activate('general', true);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    function savShowSmsConfigurationMessage(context) {
      var message = context === 'registration_method'
        ? 'Configure and save SMS settings in General → SMS before selecting SMS OTP as the Registration method.'
        : (context === 'registration_verification'
          ? 'Configure and save SMS settings in General → SMS before selecting SMS OTP for Registration verification.'
          : (context === 'signin_sms'
            ? 'Connect Twilio in General → SMS before enabling SMS OTP as a sign-in method.'
            : 'Connect Twilio in General → SMS before enabling SMS as a two-factor method.'));
      savShowPasswordRuleMessage('', message);
      var toast = document.querySelector('[data-sav-password-rule-toast]');
      if (!toast || toast.querySelector('[data-sav-open-sms-settings]')) return;
      var spacer = document.createTextNode(' ');
      var link = document.createElement('button');
      link.type = 'button';
      link.className = 'sav-admin-rule-link';
      link.setAttribute('data-sav-open-sms-settings', '');
      link.textContent = 'Open SMS settings';
      link.addEventListener('click', function () {
        savHidePasswordRuleMessage();
        savOpenSmsSettings();
      });
      toast.appendChild(spacer);
      toast.appendChild(link);
    }
    ['reg', 'login'].forEach(function (prefix) {
      var password = document.querySelector('[name="sav[' + prefix + '_show_password]"]');
      if (!password) return;
      password.addEventListener('change', function () {
        if (!password.checked && !savHasVerification(prefix)) {
          password.checked = true;
          savShowPasswordRuleMessage(prefix);
          savSyncPasswordRules(prefix);
          document.dispatchEvent(new CustomEvent('sav:password-rules-updated', { detail: { prefix: prefix } }));
          return;
        }
        savSyncPasswordRules(prefix);
      });
    });

    function savSyncAllPasswordRules() {
      savSyncPasswordRules('reg');
      savSyncPasswordRules('login');
    }

    function savHandleVerificationPairChange(primaryToggle, primarySetting, otherToggle, otherSetting, prefix) {
      if (primaryToggle && primaryToggle.checked && otherToggle && otherToggle.checked) {
        // Switching methods must fully turn the previous method OFF. Setting
        // checkbox.checked programmatically does not fire a change event, so we
        // explicitly resync both dependent email-delivery states below.
        otherToggle.checked = false;
      }
      savSyncVerificationEmail(primarySetting);
      savSyncVerificationEmail(otherSetting);
      savSyncPasswordRules(prefix);
    }

    if (codeVerification && linkVerification) {
      codeVerification.addEventListener('change', function () {
        savHandleVerificationPairChange(
          codeVerification,
          'login_verification',
          linkVerification,
          'login_verification_link',
          'login'
        );
      });
      linkVerification.addEventListener('change', function () {
        savHandleVerificationPairChange(
          linkVerification,
          'login_verification_link',
          codeVerification,
          'login_verification',
          'login'
        );
      });
    }

    if (regCodeVerification && regLinkVerification) {
      regCodeVerification.addEventListener('change', function () {
        savHandleVerificationPairChange(
          regCodeVerification,
          'registration_verification',
          regLinkVerification,
          'registration_verification_link',
          'reg'
        );
      });
      regLinkVerification.addEventListener('change', function () {
        savHandleVerificationPairChange(
          regLinkVerification,
          'registration_verification_link',
          regCodeVerification,
          'registration_verification',
          'reg'
        );
      });
    }

    var captchaProvider = document.querySelector('[name="sav[captcha_provider]"]');
    function refreshCaptchaSettings() {
      if (!captchaProvider) return;
      document.querySelectorAll('[data-sav-captcha-settings]').forEach(function (panel) {
        var providers = (panel.getAttribute('data-sav-captcha-settings') || '').split(',');
        panel.hidden = providers.indexOf(captchaProvider.value) === -1;
      });
      var providerVisual = document.querySelector('[data-sav-provider-select]');
      if (providerVisual) providerVisual.setAttribute('data-provider', captchaProvider.value || 'none');
    }
    if (captchaProvider) captchaProvider.addEventListener('change', refreshCaptchaSettings);
    refreshCaptchaSettings();

    var captchaTestPanel = document.querySelector('[data-sav-captcha-test-panel]');
    var captchaTestButton = document.querySelector('[data-sav-captcha-test]');
    var captchaTestStatus = document.querySelector('[data-sav-captcha-test-status]');
    var captchaTestWidget = document.querySelector('[data-sav-captcha-test-widget]');
    var captchaTestWidgetId = null;

    function savCaptchaField(name) {
      var field = document.querySelector('[name="sav[' + name + ']"]');
      return field ? String(field.value || '').trim() : '';
    }

    function savSetCaptchaTestStatus(type, message) {
      if (!captchaTestStatus) return;
      captchaTestStatus.className = 'sav-captcha-test-status' + (type ? ' is-' + type : '');
      captchaTestStatus.textContent = message || '';
      captchaTestStatus.hidden = !message;
    }

    function savSetCaptchaTesting(testing) {
      if (!captchaTestButton) return;
      captchaTestButton.disabled = !!testing;
      captchaTestButton.classList.toggle('is-loading', !!testing);
      var label = captchaTestButton.querySelector('[data-sav-captcha-test-label]');
      if (label) {
        label.textContent = testing
          ? ((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.captchaTestingLabel) || 'Testing…')
          : ((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.captchaTestLabel) || 'Test connection');
      }
    }

    function savLoadCaptchaScript(id, src, readyTest) {
      return new Promise(function (resolve, reject) {
        if (readyTest && readyTest()) {
          resolve();
          return;
        }
        // The provider bootstrap can load before its asynchronous API is ready.
        // Use the same readiness window on the first and subsequent tests.
        function waitUntilReady() {
          if (!readyTest || readyTest()) {
            resolve();
            return;
          }
          var started = Date.now();
          var timer = window.setInterval(function () {
            if (readyTest && readyTest()) {
              window.clearInterval(timer);
              resolve();
            } else if (Date.now() - started > 12000) {
              window.clearInterval(timer);
              reject(new Error((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.captchaLoadError) || 'Provider script could not be loaded.'));
            }
          }, 100);
        }
        var existing = document.getElementById(id);
        if (existing) {
          waitUntilReady();
          return;
        }
        var script = document.createElement('script');
        script.id = id;
        script.src = src;
        script.async = true;
        script.defer = true;
        script.onload = waitUntilReady;
        script.onerror = function () {
          if (script.parentNode) script.parentNode.removeChild(script);
          reject(new Error((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.captchaLoadError) || 'Provider script could not be loaded.'));
        };
        document.head.appendChild(script);
      });
    }

    function savVerifyCaptchaTest(provider, token) {
      if (!window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || !HMDIA_Registration_Admin.captchaTestNonce) {
        return Promise.reject(new Error('The connection-test endpoint is unavailable. Refresh this page and try again.'));
      }
      var secretName = provider === 'recaptcha_v3' ? 'recaptcha_secret_key' : 'turnstile_secret_key';
      var data = new FormData();
      data.set('action', 'hmdia_registration_test_captcha');
      data.set('nonce', HMDIA_Registration_Admin.captchaTestNonce);
      data.set('provider', provider);
      data.set('site_key', savCaptchaField(provider === 'recaptcha_v3' ? 'recaptcha_site_key' : 'turnstile_site_key'));
      data.set('secret', savCaptchaField(secretName));
      data.set('token', token || '');
      data.set('minimum_score', savCaptchaField('recaptcha_v3_score') || '0.5');

      return fetch(HMDIA_Registration_Admin.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: data
      }).then(function (response) {
        return response.json().catch(function () { return null; });
      }).then(function (result) {
        if (!result || !result.success) {
          var error = new Error(result && result.data && result.data.message ? result.data.message : 'The provider connection test failed.');
          if (result && result.data && result.data.connected) error.connected = true;
          throw error;
        }
        return result.data || {};
      });
    }

    function savFinishCaptchaTest(provider, token) {
      return savVerifyCaptchaTest(provider, token).then(function (data) {
        var detail = data && data.message ? data.message : ((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.captchaConnectedLabel) || 'Connected and verified.');
        if (provider === 'recaptcha_v3' && data && typeof data.score !== 'undefined') {
          detail += ' Score: ' + Number(data.score).toFixed(2) + '.';
        }
        savSetCaptchaTestStatus('success', detail);
        savSetCaptchaTesting(false);
        return data;
      }).catch(function (error) {
        savSetCaptchaTestStatus(error && error.connected ? 'warning' : 'error', error && error.message ? error.message : 'The provider connection test failed.');
        savSetCaptchaTesting(false);
        throw error;
      });
    }

    function savTestRecaptcha(siteKey) {
      if (captchaTestWidget) captchaTestWidget.hidden = true;
      var src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(siteKey);
      return savLoadCaptchaScript('sav-admin-recaptcha-test-script', src, function () {
        return !!(window.grecaptcha && typeof window.grecaptcha.ready === 'function' && typeof window.grecaptcha.execute === 'function');
      }).then(function () {
        return new Promise(function (resolve, reject) {
          window.grecaptcha.ready(function () {
            window.grecaptcha.execute(siteKey, { action: 'sav_admin_test' }).then(resolve).catch(reject);
          });
        });
      }).then(function (token) {
        return savFinishCaptchaTest('recaptcha_v3', token);
      });
    }

    function savTestTurnstile(siteKey) {
      if (!captchaTestWidget) return Promise.reject(new Error('Turnstile test container is unavailable.'));
      captchaTestWidget.hidden = false;
      return savLoadCaptchaScript('sav-admin-turnstile-test-script', 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit', function () {
        return !!(window.turnstile && typeof window.turnstile.render === 'function');
      }).then(function () {
        return new Promise(function (resolve, reject) {
          if (captchaTestWidgetId !== null && typeof window.turnstile.remove === 'function') {
            try { window.turnstile.remove(captchaTestWidgetId); } catch (e) {}
            captchaTestWidgetId = null;
          }
          captchaTestWidget.innerHTML = '';
          var mount = document.createElement('div');
          captchaTestWidget.appendChild(mount);
          function render() {
            if (!mount.isConnected || mount.hasAttribute('data-ui-widget-id')) return;
            var size = window.HMDIA_Registration_Turnstile_Size(mount, render);
            if (!size) return;
            try {
              captchaTestWidgetId = window.turnstile.render(mount, {
                sitekey: siteKey,
                action: 'sav_admin_test',
                theme: 'auto',
                size: size,
                callback: function (token) { resolve(token); },
                'error-callback': function (code) {
                  reject(new Error('Cloudflare Turnstile could not complete the browser test' + (code ? ' (error ' + code + ')' : '') + '. Check the site key and authorized hostname.'));
                  return true;
                },
                'expired-callback': function () {
                  reject(new Error('The Turnstile test expired. Click Test connection and try again.'));
                }
              });
              mount.setAttribute('data-ui-widget-id', String(captchaTestWidgetId));
            } catch (error) {
              reject(error);
            }
          }
          render();
        });
      }).then(function (token) {
        return savFinishCaptchaTest('turnstile', token);
      });
    }

    function savRefreshCaptchaTestPanel() {
      if (!captchaTestPanel || !captchaProvider) return;
      var active = captchaProvider.value === 'recaptcha_v3' || captchaProvider.value === 'turnstile';
      captchaTestPanel.hidden = !active;
      if (!active) {
        savSetCaptchaTestStatus('', '');
        if (captchaTestWidget) captchaTestWidget.hidden = true;
      }
    }

    if (captchaProvider) {
      captchaProvider.addEventListener('change', function () {
        savRefreshCaptchaTestPanel();
        savSetCaptchaTestStatus('', '');
        if (captchaTestWidget) {
          captchaTestWidget.hidden = true;
          captchaTestWidget.innerHTML = '';
        }
      });
    }
    savRefreshCaptchaTestPanel();

    if (captchaTestButton) {
      captchaTestButton.addEventListener('click', function () {
        var provider = captchaProvider ? captchaProvider.value : 'none';
        var siteKey = provider === 'recaptcha_v3' ? savCaptchaField('recaptcha_site_key') : savCaptchaField('turnstile_site_key');
        var secretKey = provider === 'recaptcha_v3' ? savCaptchaField('recaptcha_secret_key') : savCaptchaField('turnstile_secret_key');
        if (!siteKey || !secretKey) {
          savSetCaptchaTestStatus('error', (window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.captchaMissingKeys) || 'Enter both the site key and secret key before testing.');
          return;
        }
        savSetCaptchaTestStatus('progress', provider === 'recaptcha_v3' ? 'Requesting a Google reCAPTCHA test token…' : 'Complete the Turnstile check below to verify the connection.');
        savSetCaptchaTesting(true);

        var test = provider === 'recaptcha_v3' ? savTestRecaptcha(siteKey) : savTestTurnstile(siteKey);
        test.catch(function (error) {
          if (captchaTestStatus && captchaTestStatus.classList.contains('is-progress')) {
            savSetCaptchaTestStatus('error', error && error.message ? error.message : 'The provider connection test failed.');
          }
          savSetCaptchaTesting(false);
        });
      });
    }

    var smsTestButton = document.querySelector('[data-sav-sms-test]');
    var smsTestStatus = document.querySelector('[data-sav-sms-test-status]');
    function savSetSmsTestStatus(type, message) {
      if (!smsTestStatus) return;
      smsTestStatus.hidden = !message;
      smsTestStatus.className = 'sav-captcha-test-status sav-sms-test-status' + (type ? ' is-' + type : '');
      smsTestStatus.textContent = message || '';
    }
    function savSetSmsTesting(testing) {
      if (!smsTestButton) return;
      smsTestButton.disabled = !!testing;
      smsTestButton.classList.toggle('is-loading', !!testing);
      var label = smsTestButton.querySelector('[data-sav-sms-test-label]');
      if (label) label.textContent = testing
        ? ((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.smsTestingLabel) || 'Testing…')
        : ((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.smsTestLabel) || 'Test connection');
    }
    if (smsTestButton) {
      smsTestButton.addEventListener('click', function () {
        var sidInput = document.querySelector('[name="sav[twilio_account_sid]"]');
        var tokenInput = document.querySelector('[name="sav[twilio_auth_token]"]');
        var fromInput = document.querySelector('[name="sav[twilio_from_number]"]');
        var sid = sidInput ? String(sidInput.value || '').trim() : '';
        var token = tokenInput ? String(tokenInput.value || '').trim() : '';
        var hasSavedToken = !!(tokenInput && tokenInput.getAttribute('placeholder'));
        var from = fromInput ? String(fromInput.value || '').trim() : '';
        if (!sid || (!token && !hasSavedToken) || !from) {
          savSetSmsTestStatus('error', (window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.smsMissingFields) || 'Enter the Account SID, Auth Token, and From sender before testing.');
          return;
        }
        if (!window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || !HMDIA_Registration_Admin.smsTestNonce) {
          savSetSmsTestStatus('error', 'The SMS connection test is unavailable. Reload the page and try again.');
          return;
        }
        savSetSmsTesting(true);
        savSetSmsTestStatus('progress', 'Connecting to Twilio…');
        var body = new FormData();
        body.set('action', 'hmdia_registration_test_sms');
        body.set('nonce', HMDIA_Registration_Admin.smsTestNonce);
        body.set('account_sid', sid);
        body.set('auth_token', token);
        body.set('from', from);
        fetch(HMDIA_Registration_Admin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || !payload.success) throw new Error(payload && payload.data && payload.data.message ? payload.data.message : 'Twilio connection test failed.');
            savSetSmsTestStatus('success', payload.data && payload.data.message ? payload.data.message : ((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.smsConnectedLabel) || 'Twilio connection verified.'));
          })
          .catch(function (error) { savSetSmsTestStatus('error', error && error.message ? error.message : 'Twilio connection test failed.'); })
          .then(function () { savSetSmsTesting(false); });
      });
    }

    var formDesignerTabs = document.querySelectorAll('[data-form-designer-tab]');
    var formDesignerPanels = document.querySelectorAll('[data-form-designer-panel]');
    var formAccordionGroups = document.querySelectorAll('[data-sav-form-accordion-group]');
    function activateFormDesigner(name) {
      if (!document.querySelector('[data-form-designer-panel="' + name + '"]')) name = 'reg';
      var formsWorkbench = document.querySelector('[data-sav-forms-workbench]');
      if (formsWorkbench) formsWorkbench.setAttribute('data-active-form', name);
      var activatedPanel = null;
      formDesignerTabs.forEach(function (btn) {
        var active = btn.getAttribute('data-form-designer-tab') === name;
        btn.classList.toggle('active', active);
        btn.removeAttribute('aria-selected');
        if (active) btn.setAttribute('aria-current', 'page');
        else btn.removeAttribute('aria-current');
      });
      formAccordionGroups.forEach(function (group) {
        var activeGroup = group.getAttribute('data-sav-form-accordion-group') === name;
        group.hidden = !activeGroup;
      });
      formDesignerPanels.forEach(function (panel) {
        var active = panel.getAttribute('data-form-designer-panel') === name;
        panel.classList.toggle('active', active);
        panel.hidden = !active;
        if (active) activatedPanel = panel;
      });
      if (activatedPanel) {
        window.requestAnimationFrame(function () {
          activatedPanel.dispatchEvent(new Event('savFormDesignerActivated'));
        });
      }
      try { savWriteViewState('savFormDesignerForm', name); } catch (e) {}
      if (name !== 'design-templates' && /^#forms-design(?:\/|$)/.test(window.location.hash) && window.history.replaceState) {
        window.history.replaceState(null, '', '#forms');
      }
      var sourceHash = /^#forms-(reg|login|popup|contact)(?:-webhooks|\/[a-z0-9_-]+)?$/.exec(window.location.hash);
      if (sourceHash && sourceHash[1] !== name && window.history.replaceState) {
        window.history.replaceState(null, '', '#forms');
      }
      if (name !== 'account' && /^#account(?:\/|$)/.test(window.location.hash) && window.history.replaceState) {
        window.history.replaceState(null, '', '#forms');
      }
    }
    formDesignerTabs.forEach(function (btn) {
      btn.addEventListener('click', function () {
        activateFormDesigner(btn.getAttribute('data-form-designer-tab'));
      });
    });
    var initialDesigner = initialFormDesignerSource || 'reg';
    if (!initialFormDesignerSource) {
      try { initialDesigner = savReadViewState('savFormDesignerForm') || 'reg'; } catch (e) {}
    }
    activateFormDesigner(initialDesigner);

    var savCurrentFormPreviewSettings = {};
    document.querySelectorAll('.sav-form-designer').forEach(function (box) {
      var prefix = box.dataset.prefix;
      function input(name) { return box.querySelector('[name="sav[' + prefix + '_' + name + ']"]'); }
      var passwordToggle = input('show_password');
      var confirmToggle = input('show_password_confirm');
      var widthInput = input('max_width');
      var unitSelect = input('max_width_unit');
      var preview = box.querySelector('[data-sav-form-preview]');
      var previewFrame = box.querySelector('[data-sav-form-preview-frame]');
      var previewLoading = box.querySelector('[data-sav-form-preview-loading]');
      var previewStage = box.querySelector('.sav-form-preview-stage');
      var previewDeviceButtons = box.querySelectorAll('[data-sav-preview-device]');
      var settingsContent = box.querySelector('.sav-form-settings-content');
      var settingsPaneTitle = box.querySelector('[data-sav-form-settings-title]');
      var previewRequestTimer = null;
      var previewRequestController = null;
      var previewRequestVersion = 0;

      function savPreviewSettingNameAllowed(name) {
        if (name === signinPasskeyName) return true;
        if (!name || name.indexOf('sav[') !== 0) return false;
        if (name.indexOf('sav[' + prefix + '_') === 0) return true;
        return [
          'sav[default_signin_method]', 'sav[signin_password_enabled]', 'sav[signin_email_code_enabled]', 'sav[signin_magic_link_enabled]', 'sav[signin_sms_enabled]',
          'sav[login_alternate_methods_label]', 'sav[login_alternate_methods_per_row]',
          'sav[primary_authentication]', 'sav[registration_method]', 'sav[registration_verification_method]',
          'sav[passwordless_enabled]', 'sav[passwordless_method]',
          'sav[registration_verification]', 'sav[registration_verification_link]',
          'sav[login_verification]', 'sav[login_verification_link]',
          'sav[two_factor_enabled]', 'sav[two_factor_sms_enabled]',
          'sav[captcha_provider]', 'sav[captcha_registration]', 'sav[captcha_login]',
          'sav[recaptcha_site_key]', 'sav[turnstile_site_key]', 'sav[reg_required_icon_color]'
        ].indexOf(name) !== -1;
      }

      function savCollectFormPreviewSettings() {
        var settingsForm = box.closest('form') || document.querySelector('form[action*="hmdia_registration_save_settings"]');
        var params = new URLSearchParams();
        if (!settingsForm) return params.toString();
        settingsForm.querySelectorAll('[name]').forEach(function (control) {
          var name = control.getAttribute('name') || '';
          if (!savPreviewSettingNameAllowed(name) || control.disabled) return;
          if (name === signinPasskeyName) {
            params.append('hmdia_preview[passkey_login_enabled]', control.checked ? '1' : '0');
            return;
          }
          var tag = (control.tagName || '').toLowerCase();
          var type = (control.getAttribute('type') || '').toLowerCase();
          if (type === 'checkbox') {
            params.append(name, control.checked ? (control.value || '1') : '0');
            return;
          }
          if (type === 'radio') {
            if (control.checked) params.append(name, control.value || '');
            return;
          }
          if (tag === 'select' && control.multiple) {
            Array.prototype.forEach.call(control.options || [], function (option) {
              if (option.selected) params.append(name, option.value);
            });
            return;
          }
          params.append(name, control.value == null ? '' : control.value);
        });
        return params.toString();
      }

      savCurrentFormPreviewSettings[prefix] = savCollectFormPreviewSettings;

      function savLoadRealFormPreview(requestVersion) {
        if (!previewFrame || !window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || !HMDIA_Registration_Admin.formPreviewNonce) return;
        if (typeof requestVersion !== 'number') requestVersion = ++previewRequestVersion;
        if (previewRequestController && typeof previewRequestController.abort === 'function') previewRequestController.abort();
        previewRequestController = typeof AbortController !== 'undefined' ? new AbortController() : null;
        if (previewLoading) { previewLoading.hidden = false; previewLoading.textContent = 'Loading preview…'; }
        var body = new URLSearchParams();
        body.set('action', 'hmdia_registration_form_preview');
        body.set('nonce', HMDIA_Registration_Admin.formPreviewNonce);
        body.set('prefix', prefix);
        body.set('settings', savCollectFormPreviewSettings());
        savRegistrationPreviewOptions(body, prefix);
        fetch(HMDIA_Registration_Admin.ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: body.toString(),
          signal: previewRequestController ? previewRequestController.signal : undefined
        }).then(function (response) { return response.json(); }).then(function (payload) {
          if (requestVersion !== previewRequestVersion) return;
          if (!payload || !payload.success || !payload.data || !payload.data.html) throw new Error('Preview unavailable');
          previewFrame.srcdoc = savDesignInjectPreviewHtml(payload.data.html, prefix === 'reg' ? 'registration' : 'login', prefix);
        }).catch(function (error) {
          if (requestVersion !== previewRequestVersion) return;
          if (error && error.name === 'AbortError') return;
          if (previewLoading) { previewLoading.hidden = false; previewLoading.textContent = 'Preview could not be loaded.'; }
        });
      }

      function savScheduleRealFormPreview(delay) {
        if (!previewFrame) return;
        var requestVersion = ++previewRequestVersion;
        if (previewRequestTimer) window.clearTimeout(previewRequestTimer);
        if (previewRequestController && typeof previewRequestController.abort === 'function') {
          previewRequestController.abort();
          previewRequestController = null;
        }
        previewRequestTimer = window.setTimeout(function () {
          previewRequestTimer = null;
          savLoadRealFormPreview(requestVersion);
        }, typeof delay === 'number' ? delay : 120);
      }

      if (previewFrame) {
        previewFrame.addEventListener('load', function () {
          if (previewLoading) previewLoading.hidden = true;
          savSendFormPreviewDevice(previewFrame, previewStage);
        });
        window.addEventListener('message', function (event) {
          if (!previewFrame.contentWindow || event.source !== previewFrame.contentWindow || !event.data || event.data.type !== 'savFormPreviewHeight' || event.data.prefix !== prefix) return;
          var height = Math.max(1, Math.min(100000, parseInt(event.data.height, 10) || 640));
          savSetPreviewFrameSize(previewFrame, height, event.data.nativeWidth);
          if (previewLoading) previewLoading.hidden = true;
        });
      }
      var formSettingsTabs = box.querySelectorAll('[data-form-settings-tab]');
      var formSettingsPanels = box.querySelectorAll('[data-form-settings-panel]');

      if (previewFrame) {
        document.addEventListener('input', function (event) {
          var target = event.target;
          if (!target || !savPreviewSettingNameAllowed(target.getAttribute ? target.getAttribute('name') : '')) return;
          savScheduleRealFormPreview();
        });
        document.addEventListener('change', function (event) {
          var target = event.target;
          if (!target || !savPreviewSettingNameAllowed(target.getAttribute ? target.getAttribute('name') : '')) return;
          savScheduleRealFormPreview();
        });
      }

      function activatePreviewDevice(name) {
        if (name !== 'mobile') name = 'desktop';
        previewDeviceButtons.forEach(function (btn) {
          var active = btn.getAttribute('data-sav-preview-device') === name;
          btn.classList.toggle('active', active);
          btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        if (previewStage) previewStage.classList.toggle('is-mobile', name === 'mobile');
        savSendFormPreviewDevice(previewFrame, previewStage);
        try { savWriteViewState('savFormPreviewDevice_' + prefix, name); } catch (e) {}
      }

      previewDeviceButtons.forEach(function (btn) {
        btn.addEventListener('click', function () { activatePreviewDevice(btn.getAttribute('data-sav-preview-device')); });
      });
      var storedPreviewDevice = '';
      try { storedPreviewDevice = savReadViewState('savFormPreviewDevice_' + prefix) || ''; } catch (e) {}
      if (!storedPreviewDevice) storedPreviewDevice = window.matchMedia && window.matchMedia('(max-width: 600px)').matches ? 'mobile' : 'desktop';
      activatePreviewDevice(storedPreviewDevice);

      var formAccordionSettingTabs = document.querySelectorAll('[data-sav-form-accordion-nav="' + prefix + '"] [data-sav-form-accordion-setting]');
      function activateFormSettings(name) {
        if (!box.querySelector('[data-form-settings-panel="' + name + '"]')) name = 'general';
        box.setAttribute('data-active-settings-section', name);
        var activeTab = null;
        formSettingsTabs.forEach(function (btn) {
          var active = btn.getAttribute('data-form-settings-tab') === name;
          btn.classList.toggle('active', active);
          btn.setAttribute('aria-selected', active ? 'true' : 'false');
          if (active) activeTab = btn;
        });
        formAccordionSettingTabs.forEach(function (btn) {
          var active = btn.getAttribute('data-sav-form-accordion-setting') === name;
          btn.classList.toggle('active', active);
          btn.removeAttribute('aria-selected');
          if (active) btn.setAttribute('aria-current', 'page');
          else btn.removeAttribute('aria-current');
        });
        formSettingsPanels.forEach(function (panel) {
          var active = panel.getAttribute('data-form-settings-panel') === name;
          panel.classList.toggle('active', active);
          panel.hidden = !active;
        });
        if (settingsPaneTitle && activeTab) {
          var label = activeTab.querySelector('span:last-child');
          settingsPaneTitle.textContent = label ? label.textContent : 'General';
        }
        if (settingsContent) settingsContent.scrollTop = 0;
        if (prefix === 'reg' && /^#forms-reg\//.test(window.location.hash) && window.history.replaceState) {
          window.history.replaceState(null, '', '#forms-reg/' + name);
        }
        try { savWriteViewState('savFormDesignerSection_' + prefix, name); } catch (e) {}
      }

      formSettingsTabs.forEach(function (btn) {
        btn.addEventListener('click', function () { activateFormSettings(btn.getAttribute('data-form-settings-tab')); });
      });
      formAccordionSettingTabs.forEach(function (btn) {
        btn.addEventListener('click', function () {
          activateFormDesigner(prefix);
          activateFormSettings(btn.getAttribute('data-sav-form-accordion-setting'));
        });
      });
      var storedFormSettings = 'general';
      try { storedFormSettings = savReadViewState('savFormDesignerSection_' + prefix) || 'general'; } catch (e) {}
      if (prefix === 'reg' && requestedRegistrationSection) storedFormSettings = requestedRegistrationSection[1];
      activateFormSettings(storedFormSettings);

      function value(name, fallback) {
        var el = input(name);
        return el ? el.value : fallback;
      }
      function checked(name) {
        var el = input(name);
        return !!(el && el.checked);
      }
      function setPreviewText(selector, text) {
        if (!preview) return;
        var el = preview.querySelector(selector);
        if (el) el.textContent = text || '';
      }
      function setPreviewVisible(selector, visible) {
        if (!preview) return;
        var el = preview.querySelector(selector);
        if (el) el.hidden = !visible;
      }
      function refreshPreview() {
        if (!preview) return;
        setPreviewText('[data-preview-title]', value('title', ''));
        setPreviewText('[data-preview-subtitle]', value('subtitle', ''));
        var passwordlessActive = !!(passwordlessToggle && passwordlessToggle.checked && passwordlessMethod && (passwordlessMethod.value === 'code' || passwordlessMethod.value === 'link'));
        var previewButtonText = value('button', '');
        var passwordlessNote = '';
        if (passwordlessActive) {
          var customPasswordlessButton = String(value('passwordless_button', '') || '').trim();
          if (passwordlessMethod.value === 'link') {
            previewButtonText = customPasswordlessButton || 'Send Magic Link';
            passwordlessNote = prefix === 'reg'
              ? 'No password needed. We’ll send a Magic Link to verify your email and create your account.'
              : 'No password needed. We’ll email you a magic link to sign in.';
          } else {
            previewButtonText = customPasswordlessButton || 'Send Email OTP';
            passwordlessNote = prefix === 'reg'
              ? 'No password needed. We’ll send an Email OTP to verify your email and create your account.'
              : 'No password needed. We’ll send you an Email OTP to sign in.';
          }
        }
        setPreviewText('[data-preview-button]', previewButtonText);
        setPreviewText('[data-preview-passwordless-note]', passwordlessNote);
        setPreviewVisible('[data-preview-passwordless-note]', passwordlessActive);
        preview.style.setProperty('--sav-preview-primary', value('primary', '#4f46e5'));
        preview.style.setProperty('--sav-preview-bg', value('background', '#ffffff'));
        preview.style.setProperty('--sav-preview-text', value('text', '#111827'));
        preview.style.setProperty('--sav-preview-muted', value('muted', '#6b7280'));
        preview.style.setProperty('--sav-preview-border', value('border', '#dbe4ff'));
        preview.style.setProperty('--sav-preview-label-size', (parseInt(value('label_font_size', '13'), 10) || 13) + 'px');
        preview.style.setProperty('--sav-preview-label-weight', parseInt(value('label_font_weight', '650'), 10) || 650);
        preview.style.setProperty('--sav-preview-label-color', value('label_color', '#111827'));
        preview.style.setProperty('--sav-preview-label-margin-top', (parseInt(value('label_margin_top', '0'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-label-margin-right', (parseInt(value('label_margin_right', '0'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-label-margin-bottom', (parseInt(value('label_margin_bottom', '0'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-label-margin-left', (parseInt(value('label_margin_left', '0'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-bg', value('field_background', '#ffffff'));
        preview.style.setProperty('--sav-preview-field-text', value('field_text', '#111827'));
        preview.style.setProperty('--sav-preview-field-size', (parseInt(value('field_font_size', '15'), 10) || 15) + 'px');
        preview.style.setProperty('--sav-preview-field-border', value('field_border_color', '#dbe4ff'));
        preview.style.setProperty('--sav-preview-field-border-top', (parseInt(value('field_border_width_top', '1'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-border-right', (parseInt(value('field_border_width_right', '1'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-border-bottom', (parseInt(value('field_border_width_bottom', '1'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-border-left', (parseInt(value('field_border_width_left', '1'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-padding-top', (parseInt(value('field_padding_top', '11'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-padding-right', (parseInt(value('field_padding_right', '13'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-padding-bottom', (parseInt(value('field_padding_bottom', '11'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-padding-left', (parseInt(value('field_padding_left', '13'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-margin-top', (parseInt(value('field_margin_top', '0'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-margin-right', (parseInt(value('field_margin_right', '0'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-margin-bottom', (parseInt(value('field_margin_bottom', '0'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-margin-left', (parseInt(value('field_margin_left', '0'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-radius-tl', (parseInt(value('field_radius_top_left', '10'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-radius-tr', (parseInt(value('field_radius_top_right', '10'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-radius-br', (parseInt(value('field_radius_bottom_right', '10'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-field-radius-bl', (parseInt(value('field_radius_bottom_left', '10'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-button-bg', value('button_background', '#4f46e5'));
        preview.style.setProperty('--sav-preview-button-hover-bg', value('button_hover_background', '#4338ca'));
        preview.style.setProperty('--sav-preview-button-text', value('button_text_color', '#ffffff'));
        preview.style.setProperty('--sav-preview-button-hover-text', value('button_hover_text_color', '#ffffff'));
        preview.style.setProperty('--sav-preview-button-size', (parseInt(value('button_font_size', '15'), 10) || 15) + 'px');
        preview.style.setProperty('--sav-preview-button-weight', parseInt(value('button_font_weight', '700'), 10) || 700);
        preview.style.setProperty('--sav-preview-button-margin-top', (parseInt(value('button_margin_top', '0'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-button-margin-bottom', (parseInt(value('button_margin_bottom', '0'), 10) || 0) + 'px');
        var requiredColorInput = box.querySelector('[name="sav[' + prefix + '_required_icon_color]"]');
        if (!requiredColorInput && prefix === 'login') {
          requiredColorInput = document.querySelector('[name="sav[login_required_icon_color]"]');
        }
        preview.style.setProperty('--sav-preview-required-color', requiredColorInput && requiredColorInput.value ? requiredColorInput.value : '#ff0000');
        preview.style.setProperty('--sav-preview-link-text-size', (parseInt(value('link_text_font_size', '13'), 10) || 13) + 'px');
        preview.style.setProperty('--sav-preview-link-text-weight', parseInt(value('link_text_font_weight', '400'), 10) || 400);
        preview.style.setProperty('--sav-preview-link-text-color', value('link_text_color', '#6b7280'));
        preview.style.setProperty('--sav-preview-link-anchor-size', (parseInt(value('link_anchor_font_size', '13'), 10) || 13) + 'px');
        preview.style.setProperty('--sav-preview-link-anchor-weight', parseInt(value('link_anchor_font_weight', '650'), 10) || 650);
        preview.style.setProperty('--sav-preview-link-anchor-color', value('link_anchor_color', '#4f46e5'));
        if (prefix === 'reg') {
          preview.style.setProperty('--sav-preview-terms-text-size', (parseInt(value('terms_text_font_size', '13'), 10) || 13) + 'px');
          preview.style.setProperty('--sav-preview-terms-text-color', value('terms_text_color', '#6b7280'));
          preview.style.setProperty('--sav-preview-terms-link-color', value('terms_link_color', '#4f46e5'));
          preview.style.setProperty('--sav-preview-terms-box-size', (parseInt(value('terms_checkbox_size', '18'), 10) || 18) + 'px');
          preview.style.setProperty('--sav-preview-terms-box-bg', value('terms_checkbox_background', '#ffffff'));
          preview.style.setProperty('--sav-preview-terms-box-border', value('terms_checkbox_border_color', '#cbd5e1'));
          preview.style.setProperty('--sav-preview-terms-box-border-width', (parseInt(value('terms_checkbox_border_width', '1'), 10) || 0) + 'px');
          preview.style.setProperty('--sav-preview-terms-box-radius', (parseInt(value('terms_checkbox_radius', '4'), 10) || 0) + 'px');
          preview.style.setProperty('--sav-preview-terms-box-checked', value('terms_checkbox_checked_background', '#4f46e5'));
          preview.style.setProperty('--sav-preview-terms-check', value('terms_checkbox_check_color', '#ffffff'));
          preview.style.setProperty('--sav-preview-terms-margin-top', (parseInt(value('terms_margin_top', '8'), 10) || 0) + 'px');
          preview.style.setProperty('--sav-preview-terms-margin-bottom', (parseInt(value('terms_margin_bottom', '10'), 10) || 0) + 'px');
        } else {
          preview.style.setProperty('--sav-preview-remember-text-size', (parseInt(value('remember_font_size', '13'), 10) || 13) + 'px');
          preview.style.setProperty('--sav-preview-remember-text-color', value('remember_text_color', '#6b7280'));
          preview.style.setProperty('--sav-preview-remember-box-size', (parseInt(value('remember_checkbox_size', '16'), 10) || 16) + 'px');
          preview.style.setProperty('--sav-preview-remember-box-bg', value('remember_checkbox_background', '#ffffff'));
          preview.style.setProperty('--sav-preview-remember-box-border', value('remember_checkbox_border_color', '#cbd5e1'));
          preview.style.setProperty('--sav-preview-remember-box-border-width', (parseInt(value('remember_checkbox_border_width', '1'), 10) || 0) + 'px');
          preview.style.setProperty('--sav-preview-remember-box-radius', (parseInt(value('remember_checkbox_radius', '4'), 10) || 0) + 'px');
          preview.style.setProperty('--sav-preview-remember-box-checked', value('remember_checkbox_checked_background', '#4f46e5'));
          preview.style.setProperty('--sav-preview-remember-check', value('remember_checkbox_check_color', '#ffffff'));
          preview.style.setProperty('--sav-preview-remember-margin-top', (parseInt(value('remember_margin_top', '10'), 10) || 0) + 'px');
          preview.style.setProperty('--sav-preview-remember-margin-bottom', (parseInt(value('remember_margin_bottom', '10'), 10) || 0) + 'px');
        }
        preview.style.setProperty('--sav-preview-radius-tl', (parseInt(value('radius_top_left', '18'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-radius-tr', (parseInt(value('radius_top_right', '18'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-radius-br', (parseInt(value('radius_bottom_right', '18'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-radius-bl', (parseInt(value('radius_bottom_left', '18'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-button-radius-tl', (parseInt(value('button_radius_top_left', '10'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-button-radius-tr', (parseInt(value('button_radius_top_right', '10'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-button-radius-br', (parseInt(value('button_radius_bottom_right', '10'), 10) || 0) + 'px');
        preview.style.setProperty('--sav-preview-button-radius-bl', (parseInt(value('button_radius_bottom_left', '10'), 10) || 0) + 'px');
        var previewWidth = parseInt(value('max_width', prefix === 'reg' ? '520' : '460'), 10) || (prefix === 'reg' ? 520 : 460);
        var previewUnit = value('max_width_unit', 'px');
        preview.style.width = previewUnit === '%' ? Math.max(20, Math.min(100, previewWidth)) + '%' : 'min(100%, ' + Math.max(240, Math.min(1200, previewWidth)) + 'px)';
        preview.classList.toggle('has-shadow', checked('shadow'));
        var fields = preview.querySelector('[data-preview-fields]');
        if (fields) fields.classList.toggle('hide-labels', !checked('show_labels'));
        setPreviewVisible('[data-preview-field="password"]', checked('show_password'));
        setPreviewVisible('[data-preview-field="confirm"]', checked('show_password') && checked('show_password_confirm'));
        if (prefix === 'reg') {
          setPreviewVisible('[data-preview-field="username"]', checked('show_username'));
          setPreviewVisible('[data-preview-field="first_name"]', checked('show_first_name'));
          setPreviewVisible('[data-preview-field="last_name"]', checked('show_last_name'));
          setPreviewVisible('[data-preview-field="phone"]', checked('show_phone'));
          ['username','email','password','password_confirm'].forEach(function (fieldName) {
            setPreviewVisible('[data-preview-required="' + fieldName + '"]', true);
          });
          ['first_name','last_name','phone'].forEach(function (fieldName) {
            setPreviewVisible('[data-preview-required="' + fieldName + '"]', checked('required_icon_' + fieldName));
          });
          setPreviewVisible('[data-preview-crosslink]', checked('show_login_prompt'));
          setPreviewText('[data-preview-prompt-text]', value('login_prompt_text', ''));
          setPreviewText('[data-preview-prompt-link]', value('login_prompt_link_text', ''));
          setPreviewVisible('[data-preview-terms]', checked('terms_enabled'));
          setPreviewText('[data-preview-terms-text]', value('terms_text', 'I agree to the'));
          setPreviewText('[data-preview-terms-link]', value('terms_link_text', 'Terms & Conditions'));
        } else {
          var identityMode = value('identity', 'username_email');
          if (identityMode === 'username') {
            setPreviewText('[data-preview-identity-label]', 'Username');
            setPreviewText('[data-preview-identity-placeholder]', 'Username');
          } else if (identityMode === 'email') {
            setPreviewText('[data-preview-identity-label]', 'Email address');
            setPreviewText('[data-preview-identity-placeholder]', 'name@example.com');
          } else {
            setPreviewText('[data-preview-identity-label]', 'Username or email');
            setPreviewText('[data-preview-identity-placeholder]', 'Username or email');
          }
          setPreviewVisible('[data-preview-required="identity"]', true);
          setPreviewVisible('[data-preview-required="password"]', true);
          setPreviewVisible('[data-preview-required="password_confirm"]', true);
          setPreviewVisible('[data-preview-crosslink]', checked('show_register_prompt'));
          setPreviewText('[data-preview-prompt-text]', value('register_prompt_text', ''));
          setPreviewText('[data-preview-prompt-link]', value('register_prompt_link_text', ''));
          setPreviewVisible('[data-preview-lost]', checked('show_password') && checked('show_lost_password'));
          setPreviewText('[data-preview-lost]', value('lost_password_text', 'Lost your password?'));
          setPreviewVisible('[data-preview-remember]', checked('show_remember_me'));
        }
      }

      function refreshVisibility() {
        savSyncPasswordRules(prefix);
      }

      function refreshLinkDependencies() {
        box.querySelectorAll('[data-sav-link-dependent]').forEach(function (panel) {
          var setting = panel.getAttribute('data-sav-link-dependent');
          var toggle = setting ? box.querySelector('[name="sav[' + setting + ']"]') : null;
          panel.hidden = !(toggle && toggle.checked);
        });
        box.querySelectorAll('[data-sav-link-any]').forEach(function (panel) {
          var settings = (panel.getAttribute('data-sav-link-any') || '').split(',').map(function (name) { return name.trim(); }).filter(Boolean);
          var visible = settings.some(function (setting) {
            var toggle = box.querySelector('[name="sav[' + setting + ']"]');
            return !!(toggle && toggle.checked);
          });
          panel.hidden = !visible;
        });
        box.querySelectorAll('[data-sav-terms-dependent]').forEach(function (panel) {
          var setting = panel.getAttribute('data-sav-terms-dependent');
          var toggle = setting ? box.querySelector('[name="sav[' + setting + ']"]') : null;
          panel.hidden = !(toggle && toggle.checked);
        });
      }

      function refreshWidthUnit() {
        if (!widthInput || !unitSelect) return;
        if (unitSelect.value === '%') {
          widthInput.min = '20';
          widthInput.max = '100';
          if (parseInt(widthInput.value, 10) > 100) widthInput.value = '100';
        } else {
          widthInput.min = '240';
          widthInput.max = '1200';
          if (parseInt(widthInput.value, 10) < 240) widthInput.value = prefix === 'reg' ? '520' : '460';
        }
      }

      if (passwordToggle) passwordToggle.addEventListener('change', refreshVisibility);
      document.addEventListener('sav:password-rules-updated', function (event) {
        if (!event.detail || event.detail.prefix !== prefix) return;
        refreshPreview();
        savScheduleRealFormPreview();
        refreshLinkDependencies();
      });
      document.addEventListener('sav:registration-fields-updated', function () {
        if (prefix === 'reg') savScheduleRealFormPreview(30);
      });
      if (prefix === 'reg' && typeof MutationObserver !== 'undefined') {
        var registrationFieldList = document.querySelector('[data-ui-registration-fields-list]');
        if (registrationFieldList) {
          var registrationPreviewObserver = new MutationObserver(function (mutations) {
            var structuralChange = mutations.some(function (mutation) { return mutation.type === 'childList'; });
            if (structuralChange) savScheduleRealFormPreview(35);
          });
          registrationPreviewObserver.observe(registrationFieldList, { childList: true, subtree: true });
        }
      }
      if (unitSelect) unitSelect.addEventListener('change', refreshWidthUnit);
      var registrationRequiredColor = prefix === 'reg' ? box.querySelector('[name="sav[reg_required_icon_color]"]') : null;
      if (registrationRequiredColor) {
        registrationRequiredColor.addEventListener('input', function () {
          document.dispatchEvent(new CustomEvent('sav:registration-required-color-updated'));
        });
        registrationRequiredColor.addEventListener('change', function () {
          document.dispatchEvent(new CustomEvent('sav:registration-required-color-updated'));
        });
      }
      box.querySelectorAll('input,select,textarea').forEach(function (control) {
        control.addEventListener('input', function () {
          refreshPreview();
          savScheduleRealFormPreview();
        });
        control.addEventListener('change', function () {
          refreshPreview();
          savScheduleRealFormPreview();
          refreshLinkDependencies();
        });
      });
      refreshVisibility();
      refreshLinkDependencies();
      refreshWidthUnit();
      refreshPreview();
      savScheduleRealFormPreview();
    });

    // Form links become mandatory only while their matching front-end option
    // is enabled. Keep this validation explicit instead of using the native
    // required attribute because these controls can live inside hidden designer
    // panels when the administrator clicks Save settings.
    var savConditionalFormUrlRules = [
      { toggle: 'reg_terms_enabled', field: 'reg_terms_url', prefix: 'reg', section: 'terms' },
      { toggle: 'reg_show_login_prompt', field: 'reg_login_url', prefix: 'reg', section: 'links', page: 'login' },
      { toggle: 'login_show_register_prompt', field: 'login_register_url', prefix: 'login', section: 'links', page: 'registration' }
    ];

    function savConditionalFormUrlControls(rule) {
      var pageSelect = rule.page ? document.querySelector('[data-sav-auth-page-select="' + rule.page + '"]') : null;
      return {
        toggle: document.querySelector('[name="sav[' + rule.toggle + ']"]'),
        input: document.querySelector('[name="sav[' + rule.field + ']"]'),
        pageSelect: pageSelect,
        pageOption: pageSelect && pageSelect.selectedIndex >= 0 ? pageSelect.options[pageSelect.selectedIndex] : null
      };
    }

    function savConditionalFormUrlIsValid(controls) {
      if (!controls.input) return false;
      var selected = controls.input.options[controls.input.selectedIndex];
      if (selected && selected.defaultSelected && controls.toggle && controls.toggle.defaultChecked) return true;
      var value = String(controls.input.value || '').trim();
      if (!value && controls.pageOption) value = String(controls.pageOption.getAttribute('data-sav-page-url') || '').trim();
      if (!value) return false;
      try {
        var parsed = new window.URL(value);
        return (parsed.protocol === 'http:' || parsed.protocol === 'https:') && !!parsed.hostname;
      } catch (e) {
        return false;
      }
    }

    function savSetConditionalFormUrlError(input, message) {
      var field = input && input.closest ? input.closest('.sav-field') : null;
      if (!field) return;
      var trigger = field.querySelector('[data-sav-admin-select-trigger]');
      field.classList.toggle('has-conditional-error', !!message);
      [input, trigger].forEach(function (control) {
        if (!control) return;
        if (message) control.setAttribute('aria-invalid', 'true');
        else control.removeAttribute('aria-invalid');
      });
      var error = field.querySelector('[data-sav-conditional-url-error]');
      if (!error && message) {
        error = document.createElement('small');
        error.className = 'sav-conditional-url-error';
        error.setAttribute('data-sav-conditional-url-error', '');
        error.setAttribute('role', 'alert');
        field.appendChild(error);
      }
      if (!error) return;
      error.textContent = message || '';
      error.hidden = !message;
    }

    function savSyncConditionalFormUrlRule(rule) {
      var controls = savConditionalFormUrlControls(rule);
      if (!controls.input) return;
      var enabled = !!(controls.toggle && controls.toggle.checked);
      var field = controls.input.closest('.sav-field');
      controls.input.setAttribute('aria-required', enabled ? 'true' : 'false');
      if (field) field.classList.toggle('is-conditionally-required', enabled);
      if (!enabled || savConditionalFormUrlIsValid(controls)) savSetConditionalFormUrlError(controls.input, '');
    }

    function savRevealConditionalFormUrl(rule, input) {
      activate('forms', true);
      activateFormDesigner(rule.prefix);
      var sectionButton = document.querySelector('[data-sav-form-accordion-nav="' + rule.prefix + '"] [data-sav-form-accordion-setting="' + rule.section + '"]');
      if (sectionButton) sectionButton.click();
      window.requestAnimationFrame(function () {
        var selectRoot = input.closest('[data-sav-admin-select]');
        var target = selectRoot ? selectRoot.querySelector('[data-sav-admin-select-trigger]') : input;
        if (!target) return;
        if (typeof target.scrollIntoView === 'function') target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        target.focus();
      });
    }

    function savValidateConditionalFormUrls(focusInvalid) {
      var invalid = null;
      savConditionalFormUrlRules.forEach(function (rule) {
        var controls = savConditionalFormUrlControls(rule);
        var enabled = !!(controls.toggle && controls.toggle.checked);
        if (!enabled || savConditionalFormUrlIsValid(controls)) {
          if (controls.input) savSetConditionalFormUrlError(controls.input, '');
          return;
        }
        if (!controls.input) return;
        var message = controls.input.getAttribute('data-sav-required-message');
        savSetConditionalFormUrlError(controls.input, message);
        if (!invalid) invalid = { rule: rule, input: controls.input, message: message };
      });
      if (invalid && focusInvalid) savRevealConditionalFormUrl(invalid.rule, invalid.input);
      return invalid;
    }

    savConditionalFormUrlRules.forEach(function (rule) {
      var controls = savConditionalFormUrlControls(rule);
      if (controls.toggle) controls.toggle.addEventListener('change', function () { savSyncConditionalFormUrlRule(rule); });
      if (controls.input) {
        controls.input.addEventListener('input', function () { savSyncConditionalFormUrlRule(rule); });
        controls.input.addEventListener('change', function () { savSyncConditionalFormUrlRule(rule); });
      }
      if (controls.pageSelect) controls.pageSelect.addEventListener('change', function () { savSyncConditionalFormUrlRule(rule); });
      savSyncConditionalFormUrlRule(rule);
    });

    // Reveal invalid design-template fields inside collapsed panels.
    if (settingsForm) {
      settingsForm.addEventListener('invalid', function (event) {
        var invalidControl = event.target && event.target.closest ? event.target : null;
        var accordion = invalidControl ? invalidControl.closest('details.sav-design-template-accordion') : null;
        var templatePanel = invalidControl ? invalidControl.closest('[data-sav-design-template-panel]') : null;
        if (!accordion || !templatePanel || templatePanel.classList.contains('is-blueprint')) return;
        activate('forms', true);
        activateFormDesigner('design-templates');
        var templateId = templatePanel.getAttribute('data-sav-design-template-panel');
        Array.prototype.some.call(document.querySelectorAll('[data-sav-design-template-tab]'), function (button) {
          if (button.getAttribute('data-sav-design-template-tab') !== templateId) return false;
          button.click();
          return true;
        });
        accordion.open = true;
        window.requestAnimationFrame(function () {
          if (typeof invalidControl.scrollIntoView === 'function') invalidControl.scrollIntoView({ behavior: 'smooth', block: 'center' });
          invalidControl.focus();
        });
      }, true);
    }

    var popupPreview = document.querySelector('[data-sav-popup-preview]');
    if (popupPreview) {
      var popupPreviewFrame = popupPreview.querySelector('[data-sav-popup-preview-frame]');
      var popupPreviewLoading = popupPreview.querySelector('[data-sav-popup-preview-loading]');
      var popupPreviewOverlay = popupPreview.querySelector('[data-sav-popup-preview-overlay]');
      var popupPreviewStage = popupPreview.querySelector('[data-sav-popup-preview-stage]');
      var popupPreviewClose = popupPreview.querySelector('[data-sav-popup-preview-close]');
      var popupPreviewButton = popupPreview.querySelector('[data-sav-popup-preview-button]');
      var popupTypeButtons = Array.prototype.slice.call(popupPreview.querySelectorAll('[data-sav-popup-preview-type]'));
      var popupDeviceButtons = Array.prototype.slice.call(popupPreview.querySelectorAll('[data-sav-popup-preview-device]'));
      var popupPreviewType = 'login';
      var popupPreviewTimer = null;
      var popupPreviewController = null;

      function savPopupControl(name) {
        return document.querySelector('[name="sav[' + name + ']"]');
      }
      function savPopupValue(name, fallback) {
        var control = savPopupControl(name);
        return control ? control.value : fallback;
      }
      function savPopupChecked(name) {
        var control = savPopupControl(name);
        return !!(control && control.checked);
      }
      function savPopupPreviewSettingAllowed(name, prefix) {
        if (name === signinPasskeyName) return true;
        if (!name || name.indexOf('sav[') !== 0) return false;
        if (registrationEditorId && registrationEditorId.value !== '0' && name.indexOf('sav[reg_') === 0) return false;
        if (name.indexOf('sav[' + prefix + '_') === 0 || name.indexOf('sav[auth_') === 0) return true;
        if (savPopupValue('woo_popup_form_mode', 'legacy') === 'tabs' && (name.indexOf('sav[reg_') === 0 || name.indexOf('sav[login_') === 0)) return true;
        return [
          'sav[woo_popup_form_mode]', 'sav[woo_popup_default_tab]', 'sav[woo_popup_force_open]',
          'sav[woo_popup_background]', 'sav[woo_popup_background_opacity]', 'sav[woo_popup_blur]',
          'sav[woo_popup_button_enabled]', 'sav[woo_popup_button_label]', 'sav[woo_popup_button_background]',
          'sav[woo_popup_button_color]', 'sav[woo_popup_button_border_color]', 'sav[woo_popup_button_font_size]',
          'sav[woo_popup_button_font_weight]', 'sav[woo_popup_button_border_width]', 'sav[woo_popup_button_radius]',
          'sav[woo_popup_button_padding]', 'sav[woo_popup_button_margin_top]', 'sav[woo_popup_button_margin_right]',
          'sav[woo_popup_button_margin_bottom]', 'sav[woo_popup_button_margin_left]',
          'sav[default_signin_method]', 'sav[signin_password_enabled]', 'sav[signin_email_code_enabled]', 'sav[signin_magic_link_enabled]', 'sav[signin_sms_enabled]',
          'sav[login_alternate_methods_label]', 'sav[login_alternate_methods_per_row]',
          'sav[primary_authentication]', 'sav[registration_method]', 'sav[registration_verification_method]',
          'sav[passwordless_enabled]', 'sav[passwordless_method]',
          'sav[registration_verification]', 'sav[registration_verification_link]',
          'sav[registration_verification_sms]', 'sav[login_verification]',
          'sav[login_verification_link]',
          'sav[two_factor_enabled]', 'sav[captcha_provider]',
          'sav[captcha_registration]', 'sav[captcha_login]',
          'sav[recaptcha_site_key]', 'sav[turnstile_site_key]'
        ].indexOf(name) !== -1;
      }
      function savCollectPopupPreviewSettings(prefix) {
        var settingsForm = popupPreview.closest('form') || document.querySelector('form[action*="hmdia_registration_save_settings"]');
        var params = new URLSearchParams();
        if (!settingsForm) return params.toString();
        settingsForm.querySelectorAll('[name]').forEach(function (control) {
          var name = control.getAttribute('name') || '';
          if (!savPopupPreviewSettingAllowed(name, prefix) || control.disabled) return;
          if (name === signinPasskeyName) {
            params.append('hmdia_preview[passkey_login_enabled]', control.checked ? '1' : '0');
            return;
          }
          var type = String(control.getAttribute('type') || '').toLowerCase();
          if (type === 'checkbox') params.append(name, control.checked ? (control.value || '1') : '0');
          else if (type !== 'radio' || control.checked) params.append(name, control.value == null ? '' : control.value);
        });
        return params.toString();
      }
      savCurrentFormPreviewSettings.popup = savCollectPopupPreviewSettings;

      function savLoadPopupPreview() {
        if (!popupPreviewFrame || !window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || !HMDIA_Registration_Admin.formPreviewNonce) return;
        var popupMode = savPopupValue('woo_popup_form_mode', 'legacy');
        popupTypeButtons.forEach(function (button) { button.hidden = popupMode !== 'legacy'; });
        if (popupMode !== 'legacy') {
          popupPreviewType = popupMode === 'registration' || (popupMode === 'tabs' && savPopupValue('woo_popup_default_tab', 'login') === 'registration') ? 'reg' : 'login';
        }
        var prefix = popupPreviewType === 'reg' ? 'reg' : 'login';
        if (popupPreviewController && typeof popupPreviewController.abort === 'function') popupPreviewController.abort();
        popupPreviewController = typeof AbortController !== 'undefined' ? new AbortController() : null;
        if (popupPreviewLoading) { popupPreviewLoading.hidden = false; popupPreviewLoading.textContent = 'Loading preview…'; }
        var body = new URLSearchParams();
        body.set('action', 'hmdia_registration_form_preview');
        body.set('nonce', HMDIA_Registration_Admin.formPreviewNonce);
        body.set('prefix', 'popup');
        body.set('variant', prefix === 'reg' ? 'registration' : 'login');
        body.set('settings', savCollectPopupPreviewSettings(prefix));
        fetch(HMDIA_Registration_Admin.ajaxUrl, {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: body.toString(), signal: popupPreviewController ? popupPreviewController.signal : undefined
        }).then(function (response) { return response.json(); }).then(function (payload) {
          if (!payload || !payload.success || !payload.data || !payload.data.html) throw new Error('Preview unavailable');
          popupPreviewFrame.srcdoc = savDesignInjectPreviewHtml(payload.data.html, 'popup', prefix);
        }).catch(function (error) {
          if (error && error.name === 'AbortError') return;
          if (popupPreviewLoading) { popupPreviewLoading.hidden = false; popupPreviewLoading.textContent = 'Preview could not be loaded.'; }
        });
      }
      function savSchedulePopupPreview() {
        if (popupPreviewTimer) window.clearTimeout(popupPreviewTimer);
        popupPreviewTimer = window.setTimeout(savLoadPopupPreview, 180);
      }
      function savRefreshPopupAppearance() {
        if (!popupPreviewOverlay) return;
        popupPreviewOverlay.style.background = 'transparent';
        popupPreviewOverlay.style.backdropFilter = 'none';
        var defaultPopupTab = popupPreview.closest('[data-form-designer-panel="popup"]').querySelector('[name="sav[woo_popup_default_tab]"]');
        if (defaultPopupTab) {
          var defaultPopupField = defaultPopupTab.closest('[data-sav-popup-default-tab]');
          if (defaultPopupField) defaultPopupField.hidden = savPopupValue('woo_popup_form_mode', 'legacy') !== 'tabs';
        }
        popupPreviewOverlay.classList.toggle('is-disabled', !savPopupChecked('woo_popup_enabled'));
        if (popupPreviewClose) popupPreviewClose.hidden = savPopupChecked('woo_popup_force_open');
        if (popupPreviewButton) {
          popupPreviewButton.hidden = !savPopupChecked('woo_popup_button_enabled');
          popupPreviewButton.textContent = savPopupValue('woo_popup_button_label', 'Home page') || 'Home page';
          popupPreviewButton.style.background = savPopupValue('woo_popup_button_background', '#4F46E5');
          popupPreviewButton.style.color = savPopupValue('woo_popup_button_color', '#FFFFFF');
          popupPreviewButton.style.fontSize = (parseInt(savPopupValue('woo_popup_button_font_size', '14'), 10) || 14) + 'px';
          popupPreviewButton.style.fontWeight = parseInt(savPopupValue('woo_popup_button_font_weight', '600'), 10) || 600;
          popupPreviewButton.style.borderWidth = (parseInt(savPopupValue('woo_popup_button_border_width', '0'), 10) || 0) + 'px';
          popupPreviewButton.style.borderColor = savPopupValue('woo_popup_button_border_color', '#D1D5DB');
          popupPreviewButton.style.borderRadius = (parseInt(savPopupValue('woo_popup_button_radius', '10'), 10) || 0) + 'px';
          popupPreviewButton.style.padding = (parseInt(savPopupValue('woo_popup_button_padding', '12'), 10) || 0) + 'px 22px';
          popupPreviewButton.style.marginTop = (parseInt(savPopupValue('woo_popup_button_margin_top', '0'), 10) || 0) + 'px';
          popupPreviewButton.style.marginRight = (parseInt(savPopupValue('woo_popup_button_margin_right', '0'), 10) || 0) + 'px';
          popupPreviewButton.style.marginBottom = (parseInt(savPopupValue('woo_popup_button_margin_bottom', '0'), 10) || 0) + 'px';
          popupPreviewButton.style.marginLeft = (parseInt(savPopupValue('woo_popup_button_margin_left', '0'), 10) || 0) + 'px';
        }
      }
      popupTypeButtons.forEach(function (button) {
        button.addEventListener('click', function () {
          popupPreviewType = button.getAttribute('data-sav-popup-preview-type') === 'reg' ? 'reg' : 'login';
          popupTypeButtons.forEach(function (candidate) {
            var active = candidate === button;
            candidate.classList.toggle('active', active);
            candidate.setAttribute('aria-pressed', active ? 'true' : 'false');
          });
          savLoadPopupPreview();
        });
      });
      popupDeviceButtons.forEach(function (button) {
        button.addEventListener('click', function () {
          var mobile = button.getAttribute('data-sav-popup-preview-device') === 'mobile';
          popupDeviceButtons.forEach(function (candidate) {
            var active = candidate === button;
            candidate.classList.toggle('active', active);
            candidate.setAttribute('aria-pressed', active ? 'true' : 'false');
          });
          if (popupPreviewStage) popupPreviewStage.classList.toggle('is-mobile', mobile);
          savSendFormPreviewDevice(popupPreviewFrame, popupPreviewStage);
        });
      });
      if (popupPreviewButton) popupPreviewButton.addEventListener('click', function (event) { event.preventDefault(); });
      if (popupPreviewFrame) popupPreviewFrame.addEventListener('load', function () {
        if (popupPreviewLoading) popupPreviewLoading.hidden = true;
        savSendFormPreviewDevice(popupPreviewFrame, popupPreviewStage);
      });
      window.addEventListener('message', function (event) {
        if (!popupPreviewFrame || !popupPreviewFrame.contentWindow || event.source !== popupPreviewFrame.contentWindow || !event.data || event.data.type !== 'savFormPreviewHeight') return;
        var height = Math.max(1, Math.min(100000, parseInt(event.data.height, 10) || 640));
        savSetPreviewFrameSize(popupPreviewFrame, height, event.data.nativeWidth);
        if (popupPreviewLoading) popupPreviewLoading.hidden = true;
      });
      document.addEventListener('input', function (event) {
        var target = event.target;
        var name = target && target.getAttribute ? target.getAttribute('name') || '' : '';
        if (name.indexOf('sav[woo_popup_') === 0) {
          savRefreshPopupAppearance();
          savSchedulePopupPreview();
        }
        if (savPopupPreviewSettingAllowed(name, popupPreviewType === 'reg' ? 'reg' : 'login')) savSchedulePopupPreview();
      });
      document.addEventListener('change', function (event) {
        var target = event.target;
        var name = target && target.getAttribute ? target.getAttribute('name') || '' : '';
        if (name.indexOf('sav[woo_popup_') === 0) {
          savRefreshPopupAppearance();
          savSchedulePopupPreview();
        }
        if (savPopupPreviewSettingAllowed(name, popupPreviewType === 'reg' ? 'reg' : 'login')) savSchedulePopupPreview();
      });
      savRefreshPopupAppearance();
      savSchedulePopupPreview();
    }
    savSyncSimpleAuthentication();
    savSyncAllPasswordRules();

    function savRenderTablePagination(container, currentPage, totalPages, totalItems, perPage, onPageChange) {
      if (!container) return;
      container.innerHTML = '';
      if (!totalItems || totalPages <= 1) {
        container.hidden = true;
        return;
      }
      container.hidden = false;
      var previousLabel = (window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.paginationPrevious) || 'Previous';
      var nextLabel = (window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.paginationNext) || 'Next';
      var pageLabel = (window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.paginationPage) || 'Page';
      var list = document.createElement('ul');
      list.className = 'page-numbers';

      function addControl(label, page, className, current) {
        var item = document.createElement('li');
        var control = document.createElement(current ? 'span' : 'button');
        control.className = 'page-numbers' + (className ? ' ' + className : '') + (current ? ' current' : '');
        control.textContent = label;
        if (current) {
          control.setAttribute('aria-current', 'page');
        } else {
          control.type = 'button';
          control.setAttribute('aria-label', className === 'prev' ? previousLabel : (className === 'next' ? nextLabel : pageLabel + ' ' + page));
          control.addEventListener('click', function () { onPageChange(page); });
        }
        item.appendChild(control);
        list.appendChild(item);
      }

      function addDots() {
        var item = document.createElement('li');
        var dots = document.createElement('span');
        dots.className = 'page-numbers dots';
        dots.textContent = '…';
        dots.setAttribute('aria-hidden', 'true');
        item.appendChild(dots);
        list.appendChild(item);
      }

      if (currentPage > 1) addControl('« ' + previousLabel, currentPage - 1, 'prev', false);
      var pages = [];
      for (var page = 1; page <= totalPages; page += 1) {
        if (totalPages <= 7 || page === 1 || page === totalPages || Math.abs(page - currentPage) <= 2) pages.push(page);
      }
      var lastPage = 0;
      pages.forEach(function (page) {
        if (lastPage && page - lastPage > 1) addDots();
        addControl(String(page), page, '', page === currentPage);
        lastPage = page;
      });
      if (currentPage < totalPages) addControl(nextLabel + ' »', currentPage + 1, 'next', false);
      container.appendChild(list);
    }

    var userDirectory = document.querySelector('[data-sav-user-directory]');
    var userSearch = userDirectory && userDirectory.querySelector('[data-sav-user-search]');
    var loadUserDirectory;
    var refreshUserDirectory = function () {};
    var cancelUserDirectoryRequest = function () {};

    function savUserDirectoryTrigger(trigger) {
      if (!trigger || !userDirectory) return userSearch;
      if (trigger.matches('[data-hmdia-admin-resend]')) {
        return userDirectory.querySelector('[data-hmdia-admin-resend][value="' + trigger.value + '"]:not(:disabled)') || userSearch;
      }
      var sourceRow = trigger.closest('[data-sav-user-row]');
      var id = sourceRow && sourceRow.getAttribute('data-sav-user-id');
      if (!id || !/^\d+$/.test(id)) return userSearch;
      var row = userDirectory.querySelector('[data-sav-user-id="' + id + '"]');
      if (!row) return userSearch;
      var selector = trigger.matches('[data-sav-force-logout]') ? '[data-sav-force-logout]:not([disabled])' :
        (trigger.matches('.sav-edit-user') ? '.sav-edit-user' : '[data-sav-user-open]');
      return row.querySelector(selector) || row.querySelector('[data-sav-user-open]') || userSearch;
    }

    if (userSearch) {
      var usersTableBody = userDirectory.querySelector('[data-sav-user-directory-rows]');
      var userSortButtons = Array.prototype.slice.call(userDirectory.querySelectorAll('[data-sav-user-sort]'));
      var userPagination = userDirectory.querySelector('[data-sav-user-pagination]');
      var userStatus = userDirectory.querySelector('[data-sav-user-directory-status]');
      var userRetry = userDirectory.querySelector('[data-sav-user-directory-retry]');
      var userFilter = userDirectory.querySelector('[data-sav-user-filter]');
      var visibleCount = userDirectory.querySelector('[data-sav-users-visible]');
      var userSortState = { key: 'default', direction: 'desc' };
      var userCurrentPage = 1;
      var loadedUserQuery = '';
      var activeUserQuery = '';
      var userRequestNumber = 0;
      var userRequestController = null;
      var userSearchTimer = 0;
      var verificationTimer = 0;
      var verificationSends = new Set();
      var expiredNotice = '';

      function userDirectoryIsOpen() {
        return !userDirectory.hidden && !!userDirectory.closest('[data-panel="users"].active:not([hidden])');
      }

      cancelUserDirectoryRequest = function () {
        window.clearTimeout(userSearchTimer);
        window.clearTimeout(verificationTimer);
        if (!userDirectoryIsOpen()) loadedUserQuery = '';
        userRequestNumber += 1;
        if (userRequestController) userRequestController.abort();
        userRequestController = null;
        activeUserQuery = '';
        userDirectory.removeAttribute('aria-busy');
      };

      // Relative deadlines keep the countdown independent of the admin's system clock.
      function setVerificationTimes(button, remaining, expires, serverTime) {
        var now = Date.now();
        button.dataset.readyAt = String(now + Number(remaining || 0) * 1000);
        if (expires && serverTime) button.dataset.expiresAt = String(now + (expires - serverTime) * 1000);
      }

      function updateVerificationButtons() {
        window.clearTimeout(verificationTimer);
        if (!userDirectoryIsOpen() || document.hidden || activeUserQuery || !loadedUserQuery) return;
        var now = Date.now();
        var delay = Infinity;
        usersTableBody.querySelectorAll('[data-hmdia-admin-resend]').forEach(function (button) {
          if (verificationSends.has(button.value)) {
            button.disabled = true;
            return;
          }
          var lifetime = Number(button.dataset.expiresAt) - now;
          if (button.hasAttribute('data-method-disabled')) {
            button.disabled = true;
            delay = Math.min(delay, lifetime);
            return;
          }
          var left = Math.max(0, Math.ceil((Number(button.dataset.readyAt) - now) / 1000));
          button.disabled = left > 0 || lifetime <= 0;
          button.querySelector('[data-hmdia-countdown]').textContent = left ? usersTableBody.dataset.countdown.replace('%s', left) : '';
          delay = Math.min(delay, lifetime, left ? 1000 : Infinity);
        });
        if (delay <= 0) refreshUserDirectory();
        else if (isFinite(delay)) verificationTimer = window.setTimeout(updateVerificationButtons, delay);
      }

      usersTableBody.addEventListener('click', function (event) {
        var button = event.target.closest('[data-hmdia-admin-resend]');
        if (!button || button.disabled || verificationSends.has(button.value) || activeUserQuery) return;
        var status = button.closest('tr').querySelector('[data-hmdia-resend-status]');
        var body = new URLSearchParams();
        body.set('action', 'hmdia_registration_admin_resend');
        body.set('nonce', userDirectory.dataset.nonce);
        body.set('id', button.value);
        verificationSends.add(button.value);
        button.disabled = true;
        status.setAttribute('role', 'status');
        status.textContent = usersTableBody.dataset.sending;
        fetch(HMDIA_Registration_Admin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
          .then(function (response) { return response.json(); })
          .catch(function () { return { success: false }; })
          .then(function (result) {
            verificationSends.delete(button.value);
            var data = result && result.data || {};
            if (!usersTableBody.contains(button) || activeUserQuery) {
              refreshUserDirectory();
              return;
            }
            if (data.disabled) {
              refreshUserDirectory();
              return;
            }
            if (data.expired) {
              expiredNotice = data.message || usersTableBody.dataset.resendError;
              refreshUserDirectory();
              return;
            }
            status.setAttribute('role', result && result.success ? 'status' : 'alert');
            status.textContent = data.message || usersTableBody.dataset.resendError;
            setVerificationTimes(button, data.remaining, data.expires, data.server_time);
            updateVerificationButtons();
          });
      });

      document.addEventListener('visibilitychange', function () {
        if (!document.hidden && userDirectoryIsOpen() && (userFilter.value === 'verification' || userFilter.value === 'all')) refreshUserDirectory();
      });

      function savRefreshUserSortButtons() {
        userSortButtons.forEach(function (button) {
          var active = button.getAttribute('data-sav-user-sort') === userSortState.key;
          var icon = button.querySelector('i');
          button.classList.toggle('active', active);
          if (icon) icon.textContent = active ? (userSortState.direction === 'asc' ? '↑' : '↓') : '↕';
          var th = button.closest('th');
          if (th && active) th.setAttribute('aria-sort', userSortState.direction === 'asc' ? 'ascending' : 'descending');
          else if (th) th.removeAttribute('aria-sort');
        });
      }

      loadUserDirectory = function (scrollToTable) {
        if (!userDirectoryIsOpen() || !window.HMDIA_Registration_Admin) return;
        var body = new URLSearchParams();
        body.set('page_number', String(userCurrentPage));
        body.set('search', (userSearch.value || '').trim());
        body.set('filter', userFilter.value || 'all');
        body.set('sort', userSortState.key);
        body.set('direction', userSortState.direction);
        var query = body.toString();
        if (query === activeUserQuery) return;
        if (query === loadedUserQuery) {
          cancelUserDirectoryRequest();
          updateVerificationButtons();
          userStatus.hidden = !!usersTableBody.querySelector('[data-sav-user-row]');
          userStatus.textContent = userStatus.hidden ? '' : userStatus.dataset.empty;
          userRetry.hidden = true;
          return;
        }

        cancelUserDirectoryRequest();
        var requestNumber = userRequestNumber;
        activeUserQuery = query;
        body.set('action', 'hmdia_registration_user_directory');
        body.set('nonce', userDirectory.dataset.nonce);
        userDirectory.setAttribute('aria-busy', 'true');
        userStatus.hidden = false;
        userStatus.textContent = userStatus.dataset.loading;
        userRetry.hidden = true;
        userRequestController = typeof AbortController === 'function' ? new AbortController() : null;
        fetch(HMDIA_Registration_Admin.ajaxUrl, {
          method: 'POST', credentials: 'same-origin', body: body,
          signal: userRequestController ? userRequestController.signal : undefined
        }).then(function (response) {
          return response.json();
        }).then(function (result) {
          if (requestNumber !== userRequestNumber) return;
          if (!result.success || !result.data || typeof result.data.html !== 'string') {
            throw new Error(result.data && result.data.message || userStatus.dataset.error);
          }
          var data = result.data;
          var oldFocus = document.activeElement;
          var restoreRow = usersTableBody.contains(oldFocus);
          var restorePagination = userPagination.contains(oldFocus);
          usersTableBody.innerHTML = data.html;
          usersTableBody.querySelectorAll('[data-hmdia-admin-resend]').forEach(function (button) {
            setVerificationTimes(button, button.dataset.remaining, button.closest('tr').dataset.expires, data.server_time);
          });
          userCurrentPage = Number(data.page);
          body.set('page_number', String(userCurrentPage));
          body.delete('action');
          body.delete('nonce');
          loadedUserQuery = body.toString();
          activeUserQuery = '';
          userRequestController = null;
          userDirectory.removeAttribute('aria-busy');
          if (visibleCount) visibleCount.textContent = String(usersTableBody.querySelectorAll('[data-sav-user-row]').length);
          userStatus.hidden = !!data.total && !expiredNotice;
          userStatus.textContent = expiredNotice || (data.total ? '' : userStatus.dataset.empty);
          expiredNotice = '';
          updateVerificationButtons();
          var totalPages = Math.max(1, Math.ceil(data.total / data.per_page));
          savRenderTablePagination(userPagination, userCurrentPage, totalPages, data.total, data.per_page, function (page) {
            userCurrentPage = page;
            loadUserDirectory(true);
          });
          if (restoreRow) savFocusWithoutScroll(savUserDirectoryTrigger(oldFocus));
          if (restorePagination) {
            var current = userPagination.querySelector('[aria-current="page"]');
            if (current) current.tabIndex = -1;
            savFocusWithoutScroll(current || userSearch);
          }
          var table = usersTableBody.closest('.sav-users-table-wrap');
          if (scrollToTable && table) table.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }).catch(function (error) {
          if (requestNumber !== userRequestNumber) return;
          activeUserQuery = '';
          userRequestController = null;
          userDirectory.removeAttribute('aria-busy');
          userStatus.hidden = false;
          userStatus.textContent = error.message || userStatus.dataset.error;
          userRetry.hidden = false;
        });
      };

      refreshUserDirectory = function () {
        loadedUserQuery = '';
        cancelUserDirectoryRequest();
        loadUserDirectory();
      };
      userSortButtons.forEach(function (button) {
        button.addEventListener('click', function () {
          var key = button.getAttribute('data-sav-user-sort');
          var direction = key === 'role' ? 'asc' : 'desc';
          if (key === userSortState.key) direction = userSortState.direction === 'asc' ? 'desc' : 'asc';
          userSortState = { key: key, direction: direction };
          userCurrentPage = 1;
          savRefreshUserSortButtons();
          loadUserDirectory();
        });
      });
      userSearch.addEventListener('input', function () {
        userCurrentPage = 1;
        cancelUserDirectoryRequest();
        userSearchTimer = window.setTimeout(loadUserDirectory, 200);
      });
      userFilter.addEventListener('change', function () {
        userCurrentPage = 1;
        loadUserDirectory();
      });
      userRetry.addEventListener('click', refreshUserDirectory);
      savRefreshUserSortButtons();
    }

    var usersViewButtons = Array.prototype.slice.call(document.querySelectorAll('[data-sav-users-view]'));
    var usersViewPanels = Array.prototype.slice.call(document.querySelectorAll('[data-sav-users-view-panel]'));
    function activateUsersView(name) {
      if (!document.querySelector('[data-sav-users-view-panel="' + name + '"]')) name = 'directory';
      usersViewButtons.forEach(function (button) {
        var active = button.getAttribute('data-sav-users-view') === name;
        button.classList.toggle('active', active);
        button.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      usersViewPanels.forEach(function (panel) {
        var active = panel.getAttribute('data-sav-users-view-panel') === name;
        panel.classList.toggle('active', active);
        panel.hidden = !active;
      });
      try { savWriteViewState('sav_users_view', name); } catch (e) {}
      if (name === 'directory' && loadUserDirectory) loadUserDirectory();
      else cancelUserDirectoryRequest();
    }
    usersViewButtons.forEach(function (button) {
      button.addEventListener('click', function () { activateUsersView(button.getAttribute('data-sav-users-view') || 'directory'); });
    });
    var savedUsersView = 'directory';
    try { savedUsersView = savReadViewState('sav_users_view') || 'directory'; } catch (e) {}
    activateUsersView(savedUsersView);

    document.querySelectorAll('[data-sav-open-user-directory]').forEach(function (link) {
      link.addEventListener('click', function (event) {
        event.preventDefault();
        activate('users', true);
        activateUsersView('directory');
        var usersTabs = document.querySelector('.sav-users-view-tabs');
        if (usersTabs && usersTabs.scrollIntoView) usersTabs.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    });

    var activitySearch = document.querySelector('[data-sav-activity-search]');
    var activityStatus = document.querySelector('[data-sav-activity-status]');
    var activityRows = Array.prototype.slice.call(document.querySelectorAll('[data-sav-activity-row]'));
    var activityVisible = document.querySelector('[data-sav-activity-visible]');
    var activityNoResults = document.querySelector('.sav-activity-no-results');
    var activityPagination = document.querySelector('[data-sav-activity-pagination]');
    var activityCurrentPage = 1;
    var activityPerPage = 20;
    function filterAuthenticationActivity() {
      var query = activitySearch ? String(activitySearch.value || '').toLowerCase().trim() : '';
      var status = activityStatus ? activityStatus.value : '';
      var matches = activityRows.filter(function (row) {
        var matchesQuery = !query || String(row.getAttribute('data-sav-activity-search-text') || '').indexOf(query) !== -1;
        var matchesStatus = !status || row.getAttribute('data-sav-activity-status-value') === status;
        return matchesQuery && matchesStatus;
      });
      var totalPages = Math.max(1, Math.ceil(matches.length / activityPerPage));
      if (activityCurrentPage > totalPages) activityCurrentPage = totalPages;
      var offset = (activityCurrentPage - 1) * activityPerPage;
      var pageRows = matches.slice(offset, offset + activityPerPage);
      activityRows.forEach(function (row) { row.hidden = true; });
      pageRows.forEach(function (row) { row.hidden = false; });
      if (activityVisible) activityVisible.textContent = String(pageRows.length);
      if (activityNoResults) activityNoResults.hidden = matches.length !== 0 || activityRows.length === 0;
      savRenderTablePagination(activityPagination, activityCurrentPage, totalPages, matches.length, activityPerPage, function (page) {
        activityCurrentPage = page;
        filterAuthenticationActivity();
        var table = document.querySelector('.sav-activity-card .sav-users-table-wrap');
        if (table && table.scrollIntoView) table.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    }
    if (activitySearch) activitySearch.addEventListener('input', function () { activityCurrentPage = 1; filterAuthenticationActivity(); });
    if (activityStatus) activityStatus.addEventListener('change', function () { activityCurrentPage = 1; filterAuthenticationActivity(); });
    if (activityRows.length || activityPagination) filterAuthenticationActivity();

    if (userDirectory) userDirectory.addEventListener('click', function (event) {
      if (!event.target.closest('[data-sav-reject-registration]')) return;
      if (!window.confirm('Reject this registration? The account will remain stored but will not be able to sign in.')) event.preventDefault();
    });

    var emergencyResetButton = document.querySelector('[data-sav-emergency-reset]');
    if (emergencyResetButton) {
      emergencyResetButton.addEventListener('click', function (event) {
        event.preventDefault();
        if (!window.confirm('Disable HMDIA authentication, registration, and API restrictions now? Users, pages, activity, design, and credentials will be preserved.')) return;
        var emergencyForm = document.getElementById('sav-emergency-reset-form');
        if (!emergencyForm || !savNativeSubmit(emergencyForm)) {
          window.alert('The recovery request could not be submitted. Reload this screen and try again.');
        }
      });
    }
    var recoveryCopyButton = document.querySelector('[data-sav-copy-recovery]');
    if (recoveryCopyButton) {
      recoveryCopyButton.addEventListener('click', function () {
        var code = document.querySelector('[data-sav-recovery-code]');
        var value = code ? code.textContent : '';
        if (!value) return;
        var done = function () {
          var label = recoveryCopyButton.querySelector('span:last-child');
          if (label) label.textContent = 'Copied';
          window.setTimeout(function () { if (label) label.textContent = 'Copy'; }, 1400);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(value).then(done);
        else {
          var area = document.createElement('textarea');
          area.value = value;
          area.style.position = 'fixed';
          area.style.opacity = '0';
          document.body.appendChild(area);
          area.select();
          document.execCommand('copy');
          area.remove();
          done();
        }
      });
    }

    if (userDirectory) userDirectory.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-sav-force-logout]');
        if (!btn || btn.disabled || btn.getAttribute('aria-disabled') === 'true') return;
        if (!window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || !HMDIA_Registration_Admin.forceLogoutNonce) return;
        var userName = btn.getAttribute('data-user-name') || 'this user';
        var message = (HMDIA_Registration_Admin.forceLogoutConfirm || 'Force logout this user from all devices?').replace('this user', userName);
        if (!window.confirm(message)) return;

        var label = btn.querySelector('span:last-child');
        var oldLabel = label ? label.textContent : btn.textContent;
        btn.disabled = true;
        btn.classList.add('is-loading');
        if (label) label.textContent = 'Logging out…';

        var data = new FormData();
        data.set('action', 'sav_force_logout');
        data.set('nonce', HMDIA_Registration_Admin.forceLogoutNonce);
        data.set('user_id', btn.getAttribute('data-user-id') || '0');

        fetch(HMDIA_Registration_Admin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data })
          .then(function (response) { return response.json(); })
          .then(function (result) {
            if (!result || !result.success) {
              throw new Error(result && result.data && result.data.message ? result.data.message : (HMDIA_Registration_Admin.forceLogoutError || 'Could not log out the user.'));
            }
            var row = btn.closest('[data-sav-user-row]');
            var status = row ? row.querySelector('[data-sav-user-status]') : null;
            var wasOnline = status && status.classList.contains('is-online');
            if (status) {
              status.classList.remove('is-online');
              status.classList.add('is-offline');
              status.innerHTML = '<i aria-hidden="true"></i>Offline';
            }
            if (row) {
              row.setAttribute('data-sav-sort-status', '0');
              row.setAttribute('data-sav-user-online', '0');
            }
            if (wasOnline) {
              var onlineCount = document.querySelector('[data-sav-users-online]');
              if (onlineCount) onlineCount.textContent = String(Math.max(0, parseInt(onlineCount.textContent, 10) - 1));
            }
            if (label) label.textContent = 'Logged out';
            btn.classList.remove('is-loading');
            btn.classList.add('is-done', 'is-disabled');
            btn.setAttribute('aria-disabled', 'true');
            btn.setAttribute('title', 'Force logout is available only while the user is Online.');
            refreshUserDirectory();
          })
          .catch(function (error) {
            btn.disabled = false;
            btn.classList.remove('is-loading');
            if (label) label.textContent = oldLabel;
            window.alert(error.message || (HMDIA_Registration_Admin.forceLogoutError || 'Could not log out the user.'));
          });
    });

    // Modal controls reuse the dropdown helpers initialized later in this scope.
    var savUserRoleSelects = { close: function () {}, initialize: function () {} };

    // The create form is rendered in the admin footer, outside settings.
    var hmdiaCreateTemplate = document.querySelector('[data-hmdia-user-create-template]');
    var hmdiaCreateModal = null;
    if (hmdiaCreateTemplate && hmdiaCreateTemplate.content) {
      hmdiaCreateModal = hmdiaCreateTemplate.content.firstElementChild.cloneNode(true);
      document.body.appendChild(hmdiaCreateModal);
    }
    if (hmdiaCreateModal) {
      var hmdiaCreateForm = hmdiaCreateModal.querySelector('[data-hmdia-user-create-form]');
      var hmdiaCreateMessage = hmdiaCreateModal.querySelector('[data-hmdia-user-create-message]');
      var hmdiaCreatePassword = hmdiaCreateForm.querySelector('[name="user_pass"]');
      var hmdiaCreateReveal = hmdiaCreateForm.querySelector('[data-hmdia-user-create-reveal]');
      var hmdiaCreateGenerate = hmdiaCreateForm.querySelector('[data-hmdia-user-create-generate]');
      var hmdiaCreateTrigger = null;
      var hmdiaCreateBackground = [];
      var hmdiaCreateBusy = false;
      var hmdiaCreateComplete = false;
      var hmdiaCreateDisabled = [];
      var hmdiaCreateText = window.HMDIA_Registration_Admin || {};
      function hmdiaCreateNotice(message, error) {
        hmdiaCreateMessage.textContent = message || '';
        hmdiaCreateMessage.hidden = !message;
        hmdiaCreateMessage.classList.toggle('is-error', !!error);
        hmdiaCreateMessage.setAttribute('role', error ? 'alert' : 'status');
      }
      function hmdiaCreateHideHelp() {
        hmdiaCreateModal.querySelectorAll('[data-sav-info-toggle]').forEach(function (toggle) { toggle.setAttribute('aria-expanded', 'false'); });
        hmdiaCreateModal.querySelectorAll('[data-sav-info-popover]').forEach(function (popover) { popover.hidden = true; });
      }
      function hmdiaCreateSetBusy(busy) {
        hmdiaCreateBusy = busy;
        hmdiaCreateForm.setAttribute('aria-busy', busy ? 'true' : 'false');
        if (busy) {
          hmdiaCreateHideHelp();
          savUserRoleSelects.close(hmdiaCreateModal);
          hmdiaCreateDisabled = [];
          hmdiaCreateModal.querySelectorAll('input,select,button').forEach(function (control) {
            hmdiaCreateDisabled.push({ control: control, disabled: control.disabled });
            control.disabled = true;
          });
        } else {
          hmdiaCreateDisabled.forEach(function (state) { state.control.disabled = state.disabled; });
          hmdiaCreateDisabled = [];
        }
      }
      function hmdiaCreateClose() {
        if (hmdiaCreateBusy) return;
        if (hmdiaCreateComplete) { window.location.reload(); return; }
        hmdiaCreateHideHelp();
        savUserRoleSelects.close(hmdiaCreateModal);
        hmdiaCreateModal.hidden = true;
        hmdiaCreateModal.setAttribute('aria-hidden', 'true');
        document.documentElement.classList.remove('hmdia-user-create-open');
        hmdiaCreatePassword.value = '';
        hmdiaCreatePassword.type = 'password';
        hmdiaCreateReveal.setAttribute('aria-pressed', 'false');
        hmdiaCreateReveal.setAttribute('aria-label', hmdiaCreateText.userCreateShowPassword || 'Show password');
        hmdiaCreateBackground.forEach(function (state) { if (!state.inert) state.control.removeAttribute('inert'); });
        hmdiaCreateBackground = [];
        if (hmdiaCreateTrigger && hmdiaCreateTrigger.isConnected) hmdiaCreateTrigger.focus();
      }
      document.querySelectorAll('[data-hmdia-user-create-open]').forEach(function (trigger) {
        trigger.addEventListener('click', function () {
          if (!hmdiaCreateModal.hidden) return;
          hmdiaCreateTrigger = trigger;
          hmdiaCreateNotice('', false);
          hmdiaCreateForm.querySelectorAll('[aria-invalid]').forEach(function (input) { input.removeAttribute('aria-invalid'); });
          hmdiaCreateModal.hidden = false;
          hmdiaCreateModal.setAttribute('aria-hidden', 'false');
          document.documentElement.classList.add('hmdia-user-create-open');
          hmdiaCreateBackground = [];
          Array.prototype.forEach.call(document.body.children, function (element) {
            if (element === hmdiaCreateModal || /^(SCRIPT|STYLE|LINK|TEMPLATE)$/.test(element.tagName)) return;
            hmdiaCreateBackground.push({ control: element, inert: element.hasAttribute('inert') });
            element.setAttribute('inert', '');
          });
          hmdiaCreateForm.querySelector('[name="user_login"]').focus();
        });
      });
      hmdiaCreateModal.querySelectorAll('[data-hmdia-user-create-close]').forEach(function (button) { button.addEventListener('click', hmdiaCreateClose); });
      document.addEventListener('keydown', function (event) {
        if (hmdiaCreateModal.hidden || event.defaultPrevented) return;
        if (event.key === 'Escape') { event.preventDefault(); hmdiaCreateClose(); return; }
        if (event.key !== 'Tab') return;
        var controls = Array.prototype.filter.call(hmdiaCreateModal.querySelectorAll('button,input,select,a[href],[tabindex]'), function (control) {
          return !control.disabled && control.tabIndex >= 0 && !control.hidden && control.getClientRects().length;
        });
        if (!controls.length) { event.preventDefault(); hmdiaCreateModal.querySelector('[role="dialog"]').focus(); return; }
        var first = controls[0], last = controls[controls.length - 1];
        if (event.shiftKey && (document.activeElement === first || !hmdiaCreateModal.contains(document.activeElement))) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && (document.activeElement === last || !hmdiaCreateModal.contains(document.activeElement))) { event.preventDefault(); first.focus(); }
      });
      hmdiaCreateReveal.addEventListener('click', function () {
        var shown = hmdiaCreatePassword.type === 'password';
        hmdiaCreatePassword.type = shown ? 'text' : 'password';
        hmdiaCreateReveal.setAttribute('aria-pressed', shown ? 'true' : 'false');
        hmdiaCreateReveal.setAttribute('aria-label', shown ? (hmdiaCreateText.userCreateHidePassword || 'Hide password') : (hmdiaCreateText.userCreateShowPassword || 'Show password'));
        hmdiaCreatePassword.focus();
      });
      if (!window.crypto || typeof window.crypto.getRandomValues !== 'function') hmdiaCreateGenerate.hidden = true;
      hmdiaCreateGenerate.addEventListener('click', function () {
        if (!window.crypto || typeof window.crypto.getRandomValues !== 'function') return;
        function pick(pool) {
          var value = new Uint32Array(1), limit = Math.floor(4294967296 / pool.length) * pool.length;
          do { window.crypto.getRandomValues(value); } while (value[0] >= limit);
          return pool.charAt(value[0] % pool.length);
        }
        var lower = 'abcdefghijklmnopqrstuvwxyz', upper = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', digits = '0123456789', special = '!@#$%^&*()-_=+[]{}:,.?';
        var alphabet = lower + upper + digits + special;
        var password = pick(lower) + pick(upper) + pick(digits) + pick(special);
        var length = Math.max(24, Number(hmdiaCreatePassword.minLength) || 8);
        while (password.length < length) {
          var next = pick(alphabet);
          if (password.slice(-2) !== next + next) password += next;
        }
        hmdiaCreatePassword.value = password;
        hmdiaCreatePassword.dispatchEvent(new Event('input', { bubbles: true }));
        hmdiaCreatePassword.focus();
      });
      hmdiaCreateForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (hmdiaCreateBusy || hmdiaCreateComplete || !hmdiaCreateForm.reportValidity()) return;
        if (!hmdiaCreateText.ajaxUrl || !hmdiaCreateText.userCreateNonce || typeof window.fetch !== 'function') {
          hmdiaCreateNotice(hmdiaCreateText.userCreateError || 'The user could not be created.', true); return;
        }
        hmdiaCreateForm.querySelectorAll('[aria-invalid]').forEach(function (input) { input.removeAttribute('aria-invalid'); });
        var body = new FormData(hmdiaCreateForm);
        body.set('action', 'hmdia_registration_user_create');
        body.set('nonce', hmdiaCreateText.userCreateNonce);
        hmdiaCreateSetBusy(true);
        hmdiaCreateNotice(hmdiaCreateText.userCreateWorking || 'Creating user…', false);
        hmdiaCreateMessage.focus();
        var abort = typeof AbortController === 'function' ? new AbortController() : null;
        var timer = abort ? window.setTimeout(function () { abort.abort(); }, 30000) : 0;
        fetch(hmdiaCreateText.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin', signal: abort ? abort.signal : undefined })
          .then(function (response) {
            return response.json().then(function (result) {
              if (!response.ok && result && result.success) throw new Error('Unexpected user creation response');
              return result;
            });
          })
          .then(function (result) {
            if (!result || !result.success) {
              hmdiaCreateSetBusy(false);
              var data = result && result.data ? result.data : {};
              hmdiaCreateNotice(data.message || hmdiaCreateText.userCreateError || 'The user could not be created.', true);
              if (data.created) {
                hmdiaCreateComplete = true;
                hmdiaCreatePassword.value = '';
                hmdiaCreatePassword.type = 'password';
                hmdiaCreateForm.querySelectorAll('input,select,[data-hmdia-user-create-generate],[data-hmdia-user-create-reveal],[data-hmdia-user-create-submit]').forEach(function (control) { control.disabled = true; });
                hmdiaCreateMessage.focus();
                return;
              }
              var field = typeof data.field === 'string' ? hmdiaCreateForm.elements.namedItem(data.field) : null;
              if (field && field.focus) {
                field.setAttribute('aria-invalid', 'true');
                if (field._savAdminSelectTrigger) { field._savAdminSelectTrigger.setAttribute('aria-invalid', 'true'); field._savAdminSelectTrigger.focus(); }
                else field.focus();
              } else hmdiaCreateMessage.focus();
              return;
            }
            hmdiaCreateComplete = true;
            hmdiaCreatePassword.value = '';
            hmdiaCreatePassword.type = 'password';
            hmdiaCreateNotice(result.data && result.data.message ? result.data.message : '', false);
            try { savWriteViewState('sav_users_view', 'directory'); } catch (error) {}
            if (userSearch) userSearch.value = '';
            if (userFilter) userFilter.value = 'all';
            window.setTimeout(function () { window.location.reload(); }, 600);
          })
          .catch(function () {
            hmdiaCreateSetBusy(false);
            hmdiaCreateNotice(hmdiaCreateText.userCreateError || 'The user could not be created.', true);
            hmdiaCreateMessage.focus();
          })
          .then(function () { if (timer) window.clearTimeout(timer); });
      });
      window.addEventListener('pageshow', function () {
        if (hmdiaCreateComplete) { window.location.reload(); return; }
        if (hmdiaCreateBusy) {
          hmdiaCreateSetBusy(false);
          hmdiaCreateClose();
        }
      });
    }

    // HMDIA User Details right-side drawer. Keep core profile/account editing inside User
    // Directory while leaving the full WordPress profile available as an
    // advanced fallback for third-party fields.
    var savUserModal = document.querySelector('[data-sav-user-modal]');
    var savUserModalBody = savUserModal ? savUserModal.querySelector('[data-sav-user-modal-body]') : null;
    var savUserModalLastTrigger = null;
    var savUserModalCloseTimer = 0;
    var savUserModalFocusTimer = 0;
    var savUserModalGeneration = 0;
    var savUserModalSubmitReady = false;
    var savUserModalBackground = [];
    var savUserRemoveConfirmation = null;
    var savUserRemoveBusy = false;

    // A profile form cannot be inserted inside the page's settings form.
    if (savUserModal) document.body.appendChild(savUserModal);

    function savUserModalIsolateBackground(isolate) {
      if (!isolate) {
        savUserModalBackground.forEach(function (entry) {
          if (!entry.wasInert) entry.element.removeAttribute('inert');
        });
        savUserModalBackground = [];
        return;
      }
      if (savUserModalBackground.length) return;
      Array.prototype.forEach.call(document.body.children, function (element) {
        if (element === savUserModal || /^(SCRIPT|STYLE|LINK)$/.test(element.tagName)) return;
        savUserModalBackground.push({ element: element, wasInert: element.hasAttribute('inert') });
        element.setAttribute('inert', '');
      });
    }

    function savFocusWithoutScroll(element) {
      if (!element || !element.focus) return;
      var x = window.pageXOffset || document.documentElement.scrollLeft || 0;
      var y = window.pageYOffset || document.documentElement.scrollTop || 0;
      try {
        element.focus({ preventScroll: true });
      } catch (error) {
        element.focus();
        window.scrollTo(x, y);
      }
    }

    function savUserModalMessage(message, type) {
      if (!savUserModalBody) return;
      var notice = savUserModalBody.querySelector('[data-sav-user-modal-message]');
      if (!notice) return;
      notice.hidden = !message;
      notice.className = 'sav-user-modal-message' + (type ? ' is-' + type : '');
      notice.setAttribute('role', type === 'error' ? 'alert' : 'status');
      notice.textContent = message || '';
    }

    function savCloseUserModal() {
      if (!savUserModal || savUserModal.hidden) return;
      if (savUserRemoveConfirmation) savUserRemoveConfirmation.close(false);
      savUserRoleSelects.close(savUserModal);
      savUserModalGeneration += 1;
      window.clearTimeout(savUserModalCloseTimer);
      window.clearTimeout(savUserModalFocusTimer);
      savUserModal.classList.remove('is-open');
      savUserModal.setAttribute('aria-hidden', 'true');
      document.documentElement.classList.remove('sav-user-modal-open');
      document.body.classList.remove('sav-user-modal-open');

      var lastTrigger = savUserModalLastTrigger;
      savUserModalLastTrigger = null;
      var finishClose = function () {
        savUserModal.hidden = true;
        savUserModalIsolateBackground(false);
        var triggerVisible = lastTrigger && lastTrigger.isConnected && lastTrigger.getClientRects().length;
        savFocusWithoutScroll(triggerVisible ? lastTrigger : savUserDirectoryTrigger(lastTrigger));
      };

      if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        finishClose();
      } else {
        savUserModalCloseTimer = window.setTimeout(finishClose, 400);
      }
    }

    function savConfirmUserRemoval(button, confirmed) {
      if (savUserRemoveBusy || savUserRemoveConfirmation || !button || button.disabled) return;
      var generation = savUserModalGeneration;
      var drawer = savUserModal.querySelector('.sav-user-modal-dialog');
      if (!drawer) return;
      var wasInert = drawer.hasAttribute('inert');
      var root = document.createElement('div');
      root.className = 'hmdia-user-remove-confirm';
      root.setAttribute('data-hmdia-user-remove-confirm', '');
      root.innerHTML = '<div class="hmdia-user-remove-backdrop" data-hmdia-user-remove-cancel></div><section class="hmdia-user-remove-dialog" data-hmdia-user-remove-dialog role="alertdialog" aria-modal="true" aria-labelledby="hmdia-user-remove-title" aria-describedby="hmdia-user-remove-description" tabindex="-1"><header><h2 id="hmdia-user-remove-title">Remove user?</h2></header><div class="hmdia-user-remove-content"><p class="hmdia-user-remove-target"><strong data-hmdia-user-remove-name></strong><span data-hmdia-user-remove-email></span></p><p id="hmdia-user-remove-description">This will permanently remove this user. Their WordPress content will be reassigned to your account. This cannot be undone.</p></div><footer><button type="button" class="button" data-hmdia-user-remove-cancel>Cancel</button><button type="button" class="button sav-danger-action" data-hmdia-user-remove-submit><span class="dashicons dashicons-trash" aria-hidden="true"></span><span>Remove user</span></button></footer></section>';
      root.querySelector('[data-hmdia-user-remove-name]').textContent = button.getAttribute('data-user-name') || 'User';
      var email = root.querySelector('[data-hmdia-user-remove-email]');
      email.textContent = button.getAttribute('data-user-email') || '';
      email.hidden = !email.textContent;
      function close(restoreFocus) {
        if (!root.isConnected) return;
        root.remove();
        if (!wasInert) drawer.removeAttribute('inert');
        savUserRemoveConfirmation = null;
        if (restoreFocus && button.isConnected && generation === savUserModalGeneration) savFocusWithoutScroll(button);
      }
      savUserRemoveConfirmation = { root: root, close: close };
      drawer.setAttribute('inert', '');
      savUserModal.appendChild(root);
      root.addEventListener('click', function (event) {
        event.stopPropagation();
        if (event.target.closest('[data-hmdia-user-remove-cancel]')) {
          event.preventDefault();
          close(true);
        } else if (event.target.closest('[data-hmdia-user-remove-submit]')) {
          event.preventDefault();
          if (generation !== savUserModalGeneration || !button.isConnected || savUserModal.hidden) { close(false); return; }
          close(false);
          confirmed();
        }
      });
      savFocusWithoutScroll(root.querySelector('button[data-hmdia-user-remove-cancel]'));
    }

    function savUpdateUserDirectoryRow(user) {
      if (!user || !user.id) return;
      var row = document.querySelector('[data-sav-user-row][data-sav-user-id="' + String(user.id) + '"]');
      if (!row) { refreshUserDirectory(); return; }
      var name = row.querySelector('[data-sav-user-row-name]');
      var email = row.querySelector('[data-sav-user-row-email]');
      var role = row.querySelector('.sav-role-badge');
      var avatar = row.querySelector('.sav-user-avatar');
      if (name) name.textContent = user.display_name || user.username || '';
      if (email) email.textContent = user.email || '';
      if (role) role.textContent = user.role || '';
      if (avatar && user.avatar_url) avatar.src = user.avatar_url;
      row.setAttribute('data-sav-sort-role', user.role_sort || String(user.role || '').toLowerCase());
      row.setAttribute('data-sav-user-search-text', user.search_text || '');
      refreshUserDirectory();
    }

    function savRefreshUserModalSummary(user) {
      if (!savUserModalBody || !user) return;
      var name = savUserModalBody.querySelector('[data-sav-user-modal-name]');
      var email = savUserModalBody.querySelector('[data-sav-user-modal-email]');
      var role = savUserModalBody.querySelector('[data-sav-user-modal-role]');
      var avatar = savUserModalBody.querySelector('.sav-user-modal-avatar');
      if (name) name.textContent = user.display_name || user.username || '';
      if (email) email.textContent = user.email || '';
      if (role) role.textContent = user.role || '';
      if (avatar && user.avatar_url) avatar.src = user.avatar_url;
      var remove = savUserModalBody.querySelector('[data-sav-user-delete]');
      if (remove) {
        remove.setAttribute('data-user-name', user.display_name || user.username || '');
        remove.setAttribute('data-user-email', user.email || '');
      }
    }

    function savActivateUserModalTab(name) {
      if (!savUserModalBody) return;
      savUserRoleSelects.close(savUserModal);
      var tabs = Array.prototype.slice.call(savUserModalBody.querySelectorAll('[data-sav-user-modal-tab]'));
      var panels = Array.prototype.slice.call(savUserModalBody.querySelectorAll('[data-sav-user-modal-panel]'));
      if (!savUserModalBody.querySelector('[data-sav-user-modal-panel="' + name + '"]')) name = 'profile';
      tabs.forEach(function (tab) {
        var active = tab.getAttribute('data-sav-user-modal-tab') === name;
        tab.classList.toggle('active', active);
        tab.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      panels.forEach(function (panel) {
        var active = panel.getAttribute('data-sav-user-modal-panel') === name;
        panel.classList.toggle('active', active);
        panel.hidden = !active;
      });
      savUserModalBody.querySelectorAll('[data-sav-user-profile-only]').forEach(function (control) {
        control.hidden = name !== 'profile';
      });
    }

    function savUserManagerRequest(action, values) {
      if (!window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || !HMDIA_Registration_Admin.userManagerNonce) {
        return Promise.reject(new Error((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.userManagerError) || 'User management is unavailable.'));
      }
      var body = new FormData();
      body.set('action', action);
      body.set('nonce', HMDIA_Registration_Admin.userManagerNonce);
      Object.keys(values || {}).forEach(function (key) { body.set(key, values[key]); });
      return fetch(HMDIA_Registration_Admin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
        .then(function (response) {
          return response.json().catch(function () { throw new Error((HMDIA_Registration_Admin.userManagerError || 'The request could not be completed.')); });
        })
        .then(function (result) {
          if (!result || !result.success) {
            throw new Error(result && result.data && result.data.message ? result.data.message : (HMDIA_Registration_Admin.userManagerError || 'The request could not be completed.'));
          }
          return result.data || {};
        });
    }

    function savStartUserSecurityReset(button) {
      if (button.disabled || !window.HMDIA_Registration_Admin) return;
      var panel = button.closest('[data-sav-user-modal-panel="security"]');
      var userId = button.getAttribute('data-user-id') || '';
      var nonce = button.getAttribute('data-nonce') || '';
      if (!panel || !userId || !nonce || !window.confirm(button.getAttribute('data-confirm') || '')) return;
      var generation = savUserModalGeneration;
      var auth = panel.querySelector('[data-sav-user-security-auth]');
      var input = auth ? auth.querySelector('[data-sav-user-security-auth-value]') : null;
      var confirm = auth ? auth.querySelector('[data-sav-user-security-auth-confirm]') : null;
      var cancel = auth ? auth.querySelector('[data-sav-user-security-auth-cancel]') : null;
      var errorBox = auth ? auth.querySelector('[data-sav-user-security-auth-error]') : null;
      var label = button.querySelector('span:last-child');
      var originalLabel = label ? label.textContent : '';
      var confirmLabel = confirm ? confirm.textContent : '';
      var cancelled = false;
      var resetDone = false;
      var working = HMDIA_Registration_Admin.userSecurityWorking || 'Please wait…';
      var generic = HMDIA_Registration_Admin.userSecurityResetError || 'Security methods could not be reset. Please try again.';

      function current() {
        return !cancelled && generation === savUserModalGeneration && !savUserModal.hidden && savUserModal.getAttribute('aria-hidden') !== 'true' && savUserModalBody.contains(panel);
      }
      function request(action, values) {
        if (!current()) return Promise.reject(new Error(generic));
        var body = new FormData();
        body.set('action', action);
        body.set('nonce', nonce);
        Object.keys(values || {}).forEach(function (key) { body.set(key, values[key]); });
        return fetch(HMDIA_Registration_Admin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
          .then(function (response) { return response.json(); });
      }
      function restoreButton() {
        button.disabled = resetDone;
        button.classList.remove('is-loading');
        button.removeAttribute('aria-busy');
        if (label) label.textContent = originalLabel;
      }
      function failure(error) {
        if (!current()) return;
        restoreButton();
        if (auth) auth.hidden = true;
        if (input) input.value = '';
        savUserModalMessage(error.message || generic, 'error');
        savFocusWithoutScroll(button);
      }
      function finish(result) {
        if (!current()) return;
        if (!result || !result.success) throw new Error(result && result.data && result.data.message ? result.data.message : generic);
        resetDone = true;
        if (auth) auth.hidden = true;
        if (input) input.value = '';
        return savUserManagerRequest('hmdia_registration_user_details', { user_id: userId }).then(function (details) {
          if (!current()) return;
          var refreshed = document.createElement('div');
          refreshed.innerHTML = details.html || '';
          var security = refreshed.querySelector('[data-sav-user-modal-panel="security"]');
          if (!security) throw new Error(generic);
          // Refresh only this panel; retain unsaved Profile and Account edits.
          panel.innerHTML = security.innerHTML;
          savUserModalMessage(result.data && result.data.message ? result.data.message : HMDIA_Registration_Admin.userSecurityResetDone, 'success');
          var tab = savUserModalBody.querySelector('[data-sav-user-modal-tab="security"]');
          savFocusWithoutScroll(tab);
        }).catch(function () {
          if (!current()) return;
          restoreButton();
          savUserModalMessage(HMDIA_Registration_Admin.userSecurityRefreshError, 'error');
        });
      }
      function showIdentity(info) {
        if (!current()) return;
        if (!auth || !input || !confirm || !cancel || !info || (info.method !== 'password' && info.method !== 'email')) throw new Error(generic);
        var fieldLabel = auth.querySelector('[data-sav-user-security-auth-label]');
        var copy = auth.querySelector('[data-sav-user-security-auth-copy]');
        var password = info.method === 'password';
        input.type = password ? 'password' : 'text';
        input.inputMode = password ? 'text' : 'numeric';
        input.autocomplete = password ? 'current-password' : 'one-time-code';
        input.value = '';
        fieldLabel.textContent = fieldLabel.getAttribute(password ? 'data-password-label' : 'data-code-label');
        if (copy) copy.textContent = info.message || '';
        if (errorBox) errorBox.hidden = true;
        auth.hidden = false;
        button.classList.remove('is-loading');
        button.removeAttribute('aria-busy');
        if (label) label.textContent = originalLabel;
        cancel.onclick = function () {
          cancelled = true;
          auth.hidden = true;
          input.value = '';
          restoreButton();
          savFocusWithoutScroll(button);
        };
        confirm.onclick = function () {
          if (!current() || confirm.disabled) return;
          var value = password ? input.value : input.value.trim();
          if (!value) { input.focus(); return; }
          confirm.disabled = true;
          confirm.textContent = working;
          if (errorBox) errorBox.hidden = true;
          request('hmdia_registration_sensitive_auth_confirm', { method: info.method, token: info.token || '', value: value }).then(function (res) {
            if (!current()) return;
            if (!res || !res.success) throw new Error(res && res.data && res.data.message ? res.data.message : generic);
            input.value = '';
            return request('sav_strong_auth_admin_reset', { user_id: userId }).then(finish);
          }).catch(function (error) {
            if (!current()) return;
            if (errorBox) { errorBox.textContent = error.message || generic; errorBox.hidden = false; }
            input.value = '';
            savFocusWithoutScroll(input);
          }).then(function () {
            confirm.disabled = false;
            confirm.textContent = confirmLabel;
          });
        };
        input.onkeydown = function (event) {
          if (event.key === 'Enter') { event.preventDefault(); event.stopPropagation(); confirm.click(); }
        };
        savFocusWithoutScroll(input);
      }
      button.disabled = true;
      button.classList.add('is-loading');
      button.setAttribute('aria-busy', 'true');
      if (label) label.textContent = working;
      savUserModalMessage('', '');
      request('sav_strong_auth_admin_reset', { user_id: userId }).then(function (result) {
        if (!current()) return;
        if (result && !result.success && result.data && result.data.code === 'reauth_required') {
          return request('hmdia_registration_sensitive_auth_begin', {}).then(function (res) {
            if (!current()) return;
            if (!res || !res.success) throw new Error(res && res.data && res.data.message ? res.data.message : generic);
            showIdentity(res.data);
          });
        }
        return finish(result);
      }).catch(failure);
    }

    function savOpenUserModal(userId, trigger) {
      if (!savUserModal || !savUserModalBody || !userId) return;
      if (savUserRemoveConfirmation) savUserRemoveConfirmation.close(false);
      savUserRoleSelects.close(savUserModal);
      var generation = ++savUserModalGeneration;
      savUserModalLastTrigger = trigger || document.activeElement;
      window.clearTimeout(savUserModalCloseTimer);
      window.clearTimeout(savUserModalFocusTimer);
      savUserModal.classList.remove('is-open');
      savUserModal.hidden = false;
      savUserModal.setAttribute('aria-hidden', 'false');
      savUserModalIsolateBackground(true);
      document.documentElement.classList.add('sav-user-modal-open');
      document.body.classList.add('sav-user-modal-open');
      savUserModalBody.innerHTML = '<div class="sav-user-modal-loading"><span class="spinner is-active" aria-hidden="true"></span><span>Loading user details…</span></div>';

      // Commit the fully off-canvas start position before enabling the transition.
      // Do not focus anything inside the drawer until it has arrived: focusing an
      // offscreen transformed element can make Chromium/Brave horizontally scroll
      // the WordPress admin page, which looks like the drawer shoots left then back.
      var dialog = savUserModal.querySelector('.sav-user-modal-dialog');
      if (dialog) void dialog.offsetWidth;
      window.requestAnimationFrame(function () {
        if (savUserModal.hidden) return;
        savUserModal.classList.add('is-open');
        var close = savUserModal.querySelector('.sav-user-modal-close');
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
          savFocusWithoutScroll(close);
          return;
        }
        savUserModalFocusTimer = window.setTimeout(function () {
          if (!savUserModal.hidden && savUserModal.classList.contains('is-open')) savFocusWithoutScroll(close);
        }, 420);
      });

      savUserManagerRequest('hmdia_registration_user_details', { user_id: String(userId) })
        .then(function (data) {
          if (generation !== savUserModalGeneration) return;
          savUserModalBody.innerHTML = data.html || '';
          savUserRoleSelects.initialize(savUserModalBody);
          savActivateUserModalTab('profile');
          if (savUserModalSubmitReady && window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.ajaxUrl && HMDIA_Registration_Admin.userManagerNonce && window.HMDIA_Registration_Compat && typeof HMDIA_Registration_Compat.formReady === 'function') {
            HMDIA_Registration_Compat.formReady(savUserModalBody.querySelector('[data-sav-user-modal-form]'));
          }
        })
        .catch(function (error) {
          if (generation !== savUserModalGeneration) return;
          savUserModalBody.innerHTML = '<div class="sav-user-modal-load-error"><span class="dashicons dashicons-warning" aria-hidden="true"></span><strong>Could not load user details</strong><p></p><button type="button" class="button" data-sav-user-modal-close>Close</button></div>';
          var paragraph = savUserModalBody.querySelector('p');
          if (paragraph) paragraph.textContent = error.message || (HMDIA_Registration_Admin.userManagerError || 'Please try again.');
        });
    }

    if (userDirectory) userDirectory.addEventListener('click', function (event) {
      var button = event.target.closest('[data-sav-user-open]');
      if (button) savOpenUserModal(button.getAttribute('data-user-id') || '0', button);
    });

    if (savUserModal) {
      savUserModal.addEventListener('click', function (event) {
        var securityReset = event.target.closest('[data-sav-user-security-reset]');
        if (securityReset && savUserModalBody && savUserModalBody.contains(securityReset)) {
          event.preventDefault();
          savStartUserSecurityReset(securityReset);
          return;
        }
        var close = event.target.closest('[data-sav-user-modal-close]');
        if (close) {
          event.preventDefault();
          savCloseUserModal();
          return;
        }

        var tab = event.target.closest('[data-sav-user-modal-tab]');
        if (tab && savUserModalBody && savUserModalBody.contains(tab)) {
          event.preventDefault();
          savActivateUserModalTab(tab.getAttribute('data-sav-user-modal-tab') || 'profile');
          return;
        }

        var passwordReset = event.target.closest('[data-sav-user-password-reset]');
        if (passwordReset && savUserModalBody && savUserModalBody.contains(passwordReset)) {
          event.preventDefault();
          var form = savUserModalBody.querySelector('[data-sav-user-modal-form]');
          var userIdField = form ? form.querySelector('[name="user_id"]') : null;
          var userId = userIdField ? (userIdField.value || '0') : '0';
          if (!window.confirm('Send a WordPress password reset email to this user?')) return;
          var oldText = passwordReset.textContent;
          passwordReset.disabled = true;
          passwordReset.classList.add('is-loading');
          var label = passwordReset.querySelector('span:last-child');
          if (label) label.textContent = 'Sending…';
          savUserManagerRequest('hmdia_registration_user_password_reset', { user_id: String(userId) })
            .then(function (data) {
              savUserModalMessage(data.message || HMDIA_Registration_Admin.userPasswordResetSent || 'Password reset email sent.', 'success');
              if (label) label.textContent = 'Email sent';
              window.setTimeout(function () {
                passwordReset.disabled = false;
                passwordReset.classList.remove('is-loading');
                if (label) label.textContent = 'Send password reset email';
              }, 1200);
            })
            .catch(function (error) {
              passwordReset.disabled = false;
              passwordReset.classList.remove('is-loading');
              if (label) label.textContent = oldText.trim() || 'Send password reset email';
              savUserModalMessage(error.message || 'The password reset email could not be sent.', 'error');
            });
          return;
        }

        var deleteUser = event.target.closest('[data-sav-user-delete]');
        if (deleteUser && savUserModalBody && savUserModalBody.contains(deleteUser)) {
          event.preventDefault();
          var deleteForm = deleteUser.closest('[data-sav-user-modal-form]');
          if (savUserRemoveBusy || (deleteForm && deleteForm.getAttribute('aria-busy') === 'true')) return;
          var deleteUserId = deleteUser.getAttribute('data-user-id') || '0';
          savConfirmUserRemoval(deleteUser, function () {
            var deleteGeneration = savUserModalGeneration;
            var disabledControls = [];
            savUserRemoveBusy = true;
            if (deleteForm) {
              deleteForm.setAttribute('aria-busy', 'true');
              deleteForm.querySelectorAll('button,input,select,textarea').forEach(function (control) {
                disabledControls.push({ control: control, disabled: control.disabled });
                control.disabled = true;
              });
            }
            deleteUser.classList.add('is-loading');
            var deleteLabel = deleteUser.querySelector('span:last-child');
            if (deleteLabel) deleteLabel.textContent = 'Removing…';
            savUserModalMessage('', '');
            var directoryRow = document.querySelector('[data-sav-user-row][data-sav-user-id="' + String(deleteUserId) + '"]');
            var wasPending = directoryRow && directoryRow.getAttribute('data-sav-user-approval') === 'pending';
            var wasOnline = directoryRow && Number(directoryRow.getAttribute('data-sav-sort-status') || 0) === 1;
            savUserManagerRequest('hmdia_registration_user_delete', { user_id: String(deleteUserId) })
              .then(function (data) {
                if (directoryRow) directoryRow.remove();
                var totalUsers = document.querySelector('[data-sav-users-total]');
                if (totalUsers) totalUsers.textContent = String(Math.max(0, parseInt(totalUsers.textContent, 10) - 1));
                if (wasPending) {
                  var pendingUsers = document.querySelector('[data-sav-users-pending]');
                  if (pendingUsers) pendingUsers.textContent = String(Math.max(0, parseInt(pendingUsers.textContent, 10) - 1));
                }
                if (wasOnline) {
                  var onlineUsers = document.querySelector('[data-sav-users-online]');
                  if (onlineUsers) onlineUsers.textContent = String(Math.max(0, parseInt(onlineUsers.textContent, 10) - 1));
                }
                if (deleteLabel) deleteLabel.textContent = 'Removed';
                deleteUser.classList.remove('is-loading');
                refreshUserDirectory();
                if (deleteGeneration !== savUserModalGeneration || savUserModal.hidden) return;
                savUserModalMessage(data.message || 'User removed.', 'success');
                window.setTimeout(function () {
                  if (deleteGeneration !== savUserModalGeneration) return;
                  savUserModalLastTrigger = userSearch || null;
                  savCloseUserModal();
                }, 650);
              })
              .catch(function (error) {
                disabledControls.forEach(function (state) { state.control.disabled = state.disabled; });
                if (deleteForm) deleteForm.removeAttribute('aria-busy');
                deleteUser.classList.remove('is-loading');
                if (deleteLabel) deleteLabel.textContent = 'Remove user';
                if (deleteGeneration !== savUserModalGeneration || savUserModal.hidden) return;
                savUserModalMessage(error.message || (HMDIA_Registration_Admin.userDeleteError || 'The user could not be deleted.'), 'error');
              })
              .then(function () {
                savUserRemoveBusy = false;
              });
          });
          return;
        }

        var approval = event.target.closest('[data-sav-user-approval]');
        if (approval && savUserModalBody && savUserModalBody.contains(approval)) {
          event.preventDefault();
          var decision = approval.getAttribute('data-sav-user-approval') || '';
          var modalForm = savUserModalBody.querySelector('[data-sav-user-modal-form]');
          var approvalUserIdField = modalForm ? modalForm.querySelector('[name="user_id"]') : null;
          var approvalUserId = approvalUserIdField ? (approvalUserIdField.value || '0') : '0';
          if (decision === 'reject' && !window.confirm('Reject this registration? The account will remain stored but will not be able to sign in.')) return;
          approval.disabled = true;
          savUserManagerRequest('hmdia_registration_user_registration_decision', { user_id: String(approvalUserId), decision: decision })
            .then(function (data) {
              var status = savUserModalBody.querySelector('[data-sav-user-approval-status]');
              var access = savUserModalBody.querySelector('[data-sav-user-access-status]');
              var actions = savUserModalBody.querySelector('[data-sav-user-approval-actions]');
              if (status) {
                status.textContent = data.label || (decision === 'approve' ? 'Approved' : 'Rejected');
                status.className = 'sav-user-account-status is-' + (data.status || (decision === 'approve' ? 'approved' : 'rejected'));
              }
              if (access) {
                var allowed = (data.status || '') === 'approved';
                access.textContent = allowed ? 'Allowed' : 'Blocked';
                access.className = 'sav-user-account-status ' + (allowed ? 'is-approved' : 'is-rejected');
              }
              if (actions) {
                actions.innerHTML = (data.status === 'rejected') ? '<button type="button" class="button button-primary" data-sav-user-approval="approve"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span>Approve registration</span></button>' : '';
              }
              var row = document.querySelector('[data-sav-user-row][data-sav-user-id="' + String(approvalUserId) + '"]');
              if (row) {
                row.setAttribute('data-sav-user-approval', data.status || '');
                row.setAttribute('data-sav-user-pending', data.status === 'pending' ? '1' : '0');
                row.querySelectorAll('.sav-approve-user,.sav-reject-user').forEach(function (item) { item.remove(); });
                var rowApproval = row.querySelector('.sav-approval-status');
                if (rowApproval) {
                  rowApproval.textContent = 'Registration: ' + (data.label || '');
                  rowApproval.className = 'sav-approval-status is-' + (data.status || '');
                }
              }
              refreshUserDirectory();
              savUserModalMessage(data.message || 'Registration updated.', 'success');
            })
            .catch(function (error) {
              approval.disabled = false;
              savUserModalMessage(error.message || 'The registration could not be updated.', 'error');
            });
          return;
        }

        var modalForceLogout = event.target.closest('[data-sav-user-modal-force-logout]');
        if (modalForceLogout && savUserModalBody && savUserModalBody.contains(modalForceLogout)) {
          event.preventDefault();
          if (modalForceLogout.disabled || !window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.forceLogoutNonce) return;
          var forceUserName = modalForceLogout.getAttribute('data-user-name') || 'this user';
          var forceMessage = (HMDIA_Registration_Admin.forceLogoutConfirm || 'Force logout this user from all devices?').replace('this user', forceUserName);
          if (!window.confirm(forceMessage)) return;
          modalForceLogout.disabled = true;
          var forceLabel = modalForceLogout.querySelector('span:last-child');
          if (forceLabel) forceLabel.textContent = 'Logging out…';
          var forceBody = new FormData();
          forceBody.set('action', 'sav_force_logout');
          forceBody.set('nonce', HMDIA_Registration_Admin.forceLogoutNonce);
          forceBody.set('user_id', modalForceLogout.getAttribute('data-user-id') || '0');
          fetch(HMDIA_Registration_Admin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: forceBody })
            .then(function (response) { return response.json(); })
            .then(function (result) {
              if (!result || !result.success) throw new Error(result && result.data && result.data.message ? result.data.message : (HMDIA_Registration_Admin.forceLogoutError || 'Could not log out the user.'));
              var sessionsPanel = savUserModalBody.querySelector('[data-sav-user-modal-panel="sessions"]');
              var list = sessionsPanel ? sessionsPanel.querySelector('.sav-user-session-list') : null;
              var summary = sessionsPanel ? sessionsPanel.querySelector('.sav-user-session-summary strong') : null;
              var presence = sessionsPanel ? sessionsPanel.querySelector('.sav-presence') : null;
              if (list) list.innerHTML = '<div class="sav-user-session-empty"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span>No active WordPress sessions were found.</span></div>';
              if (summary) summary.textContent = '0 active sessions';
              if (presence) { presence.className = 'sav-presence is-offline'; presence.innerHTML = '<i aria-hidden="true"></i>Offline'; }
              if (forceLabel) forceLabel.textContent = 'Logged out';
              savUserModalMessage(result.data.message || 'User logged out.', 'success');
              var row = document.querySelector('[data-sav-user-row][data-sav-user-id="' + String(modalForceLogout.getAttribute('data-user-id') || '0') + '"]');
              if (row) {
                row.setAttribute('data-sav-sort-status', '0');
                row.setAttribute('data-sav-user-online', '0');
                var status = row.querySelector('[data-sav-user-status]');
                if (status) { status.className = 'sav-presence is-offline'; status.innerHTML = '<i aria-hidden="true"></i>Offline'; }
                var tableLogout = row.querySelector('[data-sav-force-logout]');
                if (tableLogout) { tableLogout.disabled = true; tableLogout.classList.add('is-disabled'); tableLogout.setAttribute('aria-disabled', 'true'); }
              }
              refreshUserDirectory();
            })
            .catch(function (error) {
              modalForceLogout.disabled = false;
              if (forceLabel) forceLabel.textContent = 'Force logout all sessions';
              savUserModalMessage(error.message || (HMDIA_Registration_Admin.forceLogoutError || 'Could not log out the user.'), 'error');
            });
        }
      });

      savUserModal.addEventListener('submit', function (event) {
        var form = event.target.closest('[data-sav-user-modal-form]');
        if (!form || !savUserModalBody || !savUserModalBody.contains(form)) return;
        event.preventDefault();
        if (form.getAttribute('aria-busy') === 'true') return;
        var save = form.querySelector('[data-sav-user-modal-save]');
        var label = save ? save.querySelector('span:last-child') : null;
        var data = new FormData(form);
        form.setAttribute('aria-busy', 'true');
        if (save) save.disabled = true;
        if (label) label.textContent = 'Saving…';
        var values = {};
        data.forEach(function (value, key) { values[key] = value; });
        savUserManagerRequest('hmdia_registration_user_update', values)
          .then(function (result) {
            form.removeAttribute('aria-busy');
            if (save) save.disabled = false;
            if (label) label.textContent = 'Save changes';
            savUpdateUserDirectoryRow(result.user || {});
            if (!savUserModalBody.contains(form)) return;
            savRefreshUserModalSummary(result.user || {});
            savUserModalMessage(result.message || HMDIA_Registration_Admin.userManagerSaved || 'User changes saved.', 'success');
          })
          .catch(function (error) {
            form.removeAttribute('aria-busy');
            if (save) save.disabled = false;
            if (label) label.textContent = 'Save changes';
            if (!savUserModalBody.contains(form)) return;
            savUserModalMessage(error.message || HMDIA_Registration_Admin.userManagerError || 'The user could not be updated.', 'error');
          });
      });
      savUserModalSubmitReady = true;
    }

    document.addEventListener('keydown', function (event) {
      if (!savUserModal || savUserModal.hidden || event.defaultPrevented) return;
      if (savUserRemoveConfirmation) {
        if (event.key === 'Escape') {
          event.preventDefault();
          savUserRemoveConfirmation.close(true);
        } else if (event.key === 'Tab') {
          var confirmation = savUserRemoveConfirmation.root;
          var buttons = confirmation.querySelectorAll('button');
          var firstButton = buttons[0], lastButton = buttons[buttons.length - 1];
          if (event.shiftKey && (document.activeElement === firstButton || !confirmation.contains(document.activeElement))) {
            event.preventDefault(); savFocusWithoutScroll(lastButton);
          } else if (!event.shiftKey && (document.activeElement === lastButton || !confirmation.contains(document.activeElement))) {
            event.preventDefault(); savFocusWithoutScroll(firstButton);
          }
        }
        return;
      }
      if (event.key === 'Escape') {
        event.preventDefault();
        savCloseUserModal();
      } else if (event.key === 'Tab') {
        var controls = Array.prototype.filter.call(savUserModal.querySelectorAll('button, input, select, textarea, a[href], [tabindex]'), function (element) {
          return !element.disabled && element.tabIndex >= 0 && element.getClientRects().length;
        });
        var first = controls[0], last = controls[controls.length - 1];
        if (event.shiftKey && (document.activeElement === first || !savUserModal.contains(document.activeElement))) {
          event.preventDefault(); savFocusWithoutScroll(last);
        } else if (!event.shiftKey && (document.activeElement === last || !savUserModal.contains(document.activeElement))) {
          event.preventDefault(); savFocusWithoutScroll(first);
        }
      }
    });

    // Secret-key visibility toggles for CAPTCHA providers.
    document.querySelectorAll('[data-sav-secret-key-toggle]').forEach(function (toggle) {
      var control = toggle.closest('.sav-secret-key-control');
      var input = control ? control.querySelector('[data-sav-secret-key-input]') : null;
      if (!input) return;
      toggle.addEventListener('click', function () {
        var willShow = input.type === 'password';
        input.type = willShow ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', willShow ? 'true' : 'false');
        toggle.setAttribute('aria-label', willShow ? 'Hide secret key' : 'Show secret key');
        toggle.setAttribute('title', willShow ? 'Hide secret key' : 'Show secret key');
        var icon = toggle.querySelector('.dashicons');
        if (icon) {
          icon.classList.toggle('dashicons-visibility', !willShow);
          icon.classList.toggle('dashicons-hidden', willShow);
        }
      });
    });

    // License activation / validation. RLP- is enforced here for immediate
    // feedback and again by WPLV before either license source is queried.
    var licenseStatusMessage = document.querySelector('[data-sav-license-status-message]');
    var licenseKeyInput = document.querySelector('[data-sav-license-key-input]');
    var licenseKeyToggle = document.querySelector('[data-sav-license-key-toggle]');
    var licenseActivateButton = document.querySelector('[data-sav-license-action="activate"]');
    if (licenseKeyInput && licenseActivateButton && licenseActivateButton.hidden) {
      var savedLicenseKey = licenseKeyInput.defaultValue.trim();
      var updateLicenseActivateButton = function () {
        var enteredKey = licenseKeyInput.value.trim();
        licenseActivateButton.hidden = !enteredKey || enteredKey === savedLicenseKey;
      };
      licenseKeyInput.addEventListener('input', updateLicenseActivateButton);
      updateLicenseActivateButton();
    }
    if (licenseKeyInput && licenseKeyToggle) {
      licenseKeyToggle.addEventListener('click', function () {
        var willShow = licenseKeyInput.type === 'password';
        licenseKeyInput.type = willShow ? 'text' : 'password';
        licenseKeyToggle.setAttribute('aria-pressed', willShow ? 'true' : 'false');
        licenseKeyToggle.setAttribute('aria-label', willShow ? 'Hide license key' : 'Show license key');
        licenseKeyToggle.setAttribute('title', willShow ? 'Hide license key' : 'Show license key');
        var icon = licenseKeyToggle.querySelector('.dashicons');
        if (icon) {
          icon.classList.toggle('dashicons-visibility', !willShow);
          icon.classList.toggle('dashicons-hidden', willShow);
        }
      });
    }
    document.querySelectorAll('[data-sav-license-action]').forEach(function (button) {
      button.addEventListener('click', function () {
        if (!window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || !HMDIA_Registration_Admin.licenseNonce) return;
        var mode = button.getAttribute('data-sav-license-action') || '';
        if (!mode) return;
        if (mode === 'deactivate' && !window.confirm(HMDIA_Registration_Admin.licenseDeactivateConfirm || 'Deactivate this license on the current website?')) return;

        var key = licenseKeyInput ? String(licenseKeyInput.value || '').trim() : '';
        if (mode === 'activate' && !key) {
          if (licenseStatusMessage) {
            licenseStatusMessage.className = 'sav-license-ajax-status is-error';
            licenseStatusMessage.textContent = 'Enter a license key.';
          }
          return;
        }
        if (mode === 'activate' && key.toUpperCase().indexOf('RLP-') !== 0) {
          if (licenseStatusMessage) {
            licenseStatusMessage.className = 'sav-license-ajax-status is-error';
            licenseStatusMessage.textContent = 'HMDIA Login & Registration license keys must start with RLP-.';
          }
          if (licenseKeyInput) licenseKeyInput.focus();
          return;
        }

        var oldHtml = button.innerHTML;
        var loadingText = mode === 'activate' ? (HMDIA_Registration_Admin.licenseActivating || 'Activating…') : (mode === 'check' ? (HMDIA_Registration_Admin.licenseChecking || 'Checking…') : (HMDIA_Registration_Admin.licenseDeactivating || 'Deactivating…'));
        button.disabled = true;
        button.classList.add('is-loading');
        button.textContent = loadingText;
        if (licenseStatusMessage) {
          licenseStatusMessage.className = 'sav-license-ajax-status';
          licenseStatusMessage.textContent = loadingText;
        }

        var data = new FormData();
        data.set('action', 'sav_license_' + mode);
        data.set('nonce', HMDIA_Registration_Admin.licenseNonce);
        if (mode === 'activate') data.set('license_key', key);

        fetch(HMDIA_Registration_Admin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data })
          .then(function (response) { return response.json(); })
          .then(function (result) {
            if (!result || !result.success) {
              throw new Error(result && result.data && result.data.message ? result.data.message : (HMDIA_Registration_Admin.licenseError || 'The license request could not be completed.'));
            }
            if (licenseStatusMessage) {
              licenseStatusMessage.className = 'sav-license-ajax-status is-success';
              licenseStatusMessage.textContent = result.data && result.data.message ? result.data.message : 'License updated.';
            }
            window.setTimeout(function () { window.location.reload(); }, 650);
          })
          .catch(function (error) {
            button.disabled = false;
            button.classList.remove('is-loading');
            button.innerHTML = oldHtml;
            if (licenseStatusMessage) {
              licenseStatusMessage.className = 'sav-license-ajax-status is-error';
              licenseStatusMessage.textContent = error.message || (HMDIA_Registration_Admin.licenseError || 'The license request could not be completed.');
            }
          });
      });
    });

    if (settingsForm) {
      var mainSaveButton = settingsForm.querySelector('[data-sav-save-settings]');
      var mainSaveLabelNode = mainSaveButton ? mainSaveButton.querySelector('[data-sav-save-label]') : null;
      var mainSaveIcon = mainSaveButton ? mainSaveButton.querySelector('.dashicons') : null;
      var mainSaveLabel = mainSaveLabelNode ? mainSaveLabelNode.textContent : 'Save Changes';
      var mainSaveBar = mainSaveButton && mainSaveButton.closest('[data-sav-settings-save-bar]');
      var mainSaveFeedback = null;
      var mainSaveFeedbackTimer = 0;
      var mainSaveFeedbackKey = savViewPrefix ? savViewPrefix + 'settingsSaveFeedbackExpires' : '';
      var settingsSaveBar = window.HMDIA_Registration_SettingsSaveBar ? window.HMDIA_Registration_SettingsSaveBar(settingsForm) : null;
      var syncRegistrationForm = window.HMDIA_Registration_FormsToolbar && window.HMDIA_Registration_FormsToolbar(settingsForm, settingsSaveBar);
      settingsForm.addEventListener('click', function (event) {
        var link = event.target.closest('[data-sav-settings-leave]');
        if (!link || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        if (settingsSaveBar && settingsSaveBar.isDirty() && !window.confirm(link.getAttribute('data-sav-settings-leave'))) event.preventDefault();
      });
      var mainSaveLastSubmitter = null;

      if (mainSaveBar) {
        mainSaveFeedback = document.createElement('div');
        mainSaveFeedback.className = 'sav-settings-save-feedback';
        mainSaveFeedback.setAttribute('data-sav-settings-save-feedback', '');
        mainSaveFeedback.setAttribute('role', 'status');
        mainSaveBar.insertAdjacentElement('afterend', mainSaveFeedback);
        if (mainSaveFeedbackKey) {
          try {
            var expires = Number(window.sessionStorage.getItem(mainSaveFeedbackKey));
            window.sessionStorage.removeItem(mainSaveFeedbackKey);
            if (expires > Date.now()) {
              window.setTimeout(function () { showMainSaveFeedback(mainSaveSuccessLabel(), false); }, 0);
            }
          } catch (error) {}
        }
      }

      var contactFormsToolbar = settingsForm.querySelector('[data-hmdia-contact-forms-toolbar]');
      if (contactFormsToolbar) {
        var contactFormsSelect = contactFormsToolbar.querySelector('[data-hmdia-contact-forms-select]');
        var contactCreatePanel = contactFormsToolbar.querySelector('[data-hmdia-contact-forms-create]');
        var contactCreateName = contactCreatePanel.querySelector('[data-hmdia-contact-forms-name]');
        var contactCreateError = contactCreatePanel.querySelector('[data-hmdia-contact-forms-error]');
        var contactCreateConfirm = contactCreatePanel.querySelector('[data-hmdia-contact-forms-confirm]');
        var contactCreateCancel = contactCreatePanel.querySelector('[data-hmdia-contact-forms-cancel]');
        var contactCreateTriggers = contactFormsToolbar.querySelectorAll('[data-hmdia-contact-form-action]');
        var contactSource = contactFormsToolbar.dataset.formId;
        var contactCreateTrigger = null;
        var contactCreateBusy = false;
        function canLeaveContactForm() {
          return !settingsSaveBar || !settingsSaveBar.isDirty() || window.confirm(contactFormsToolbar.dataset.unsaved);
        }
        contactFormsSelect.addEventListener('change', function () {
          if (contactFormsSelect.value === contactSource) return;
          if (contactCreateBusy || !canLeaveContactForm()) {
            contactFormsSelect.value = contactSource;
            contactFormsSelect.dispatchEvent(new Event('change', { bubbles: true }));
            return;
          }
          var url = new URL(window.location.href);
          url.searchParams.delete('updated');
          url.searchParams.delete('hmdia_contact_email_form');
          url.searchParams.set('hmdia_contact_form', contactFormsSelect.value);
          url.hash = contactFormsToolbar.closest('[data-form-designer-panel]').querySelector('[data-sav-contact-settings-tab="webhooks"][aria-selected="true"]')
            ? 'forms-contact-webhooks' : 'forms';
          window.location.assign(url.toString());
        });
        contactCreateTriggers.forEach(function (button) {
          button.addEventListener('click', function () {
            if (contactCreateBusy) return;
            if (contactCreateTrigger) contactCreateTrigger.setAttribute('aria-expanded', 'false');
            contactCreateTrigger = button;
            button.setAttribute('aria-expanded', 'true');
            contactCreateName.value = button.dataset.hmdiaContactFormAction === 'duplicate' ? contactFormsToolbar.dataset.copyName : '';
            contactCreateError.hidden = true;
            contactCreatePanel.hidden = false;
            contactCreateName.focus();
            contactCreateName.select();
          });
        });
        contactCreateCancel.addEventListener('click', function () {
          contactCreatePanel.hidden = true;
          contactCreateTrigger.setAttribute('aria-expanded', 'false');
          contactCreateTrigger.focus();
        });
        contactCreateName.addEventListener('keydown', function (event) {
          if (event.key === 'Enter') {
            event.preventDefault();
            contactCreateConfirm.click();
          } else if (event.key === 'Escape') {
            contactCreateCancel.click();
          }
        });
        contactCreateConfirm.addEventListener('click', function () {
          if (contactCreateBusy || !canLeaveContactForm()) return;
          var payload = new FormData();
          payload.set('action', 'hmdia_registration_create_contact_form');
          payload.set('nonce', contactFormsToolbar.dataset.nonce);
          payload.set('operation', contactCreateTrigger.dataset.hmdiaContactFormAction);
          payload.set('source', contactSource);
          payload.set('form_name', contactCreateName.value);
          contactCreateBusy = true;
          contactCreateConfirm.disabled = true;
          contactCreateCancel.disabled = true;
          contactCreateName.disabled = true;
          contactCreatePanel.setAttribute('aria-busy', 'true');
          contactCreateError.hidden = true;
          fetch(HMDIA_Registration_Admin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: payload })
            .then(function (response) { return response.json(); })
            .then(function (response) {
              if (response && response.success && response.data.url) {
                window.location.assign(response.data.url);
                return;
              }
              throw new Error(response && response.data && response.data.message || contactFormsToolbar.dataset.error);
            })
            .catch(function (error) {
              contactCreateError.textContent = error.message || contactFormsToolbar.dataset.error;
              contactCreateError.hidden = false;
              contactCreateBusy = false;
              contactCreateConfirm.disabled = false;
              contactCreateCancel.disabled = false;
              contactCreateName.disabled = false;
              contactCreatePanel.removeAttribute('aria-busy');
              contactCreateName.focus();
            });
        });
      }

      // SubmitEvent.submitter is missing in older Safari/WebViews. Remember the
      // clicked submit control so utility/reset buttons are never mistaken for
      // the main AJAX Save settings button.
      settingsForm.addEventListener('click', function (event) {
        var target = event.target && event.target.closest ? event.target.closest('button[type="submit"],input[type="submit"]') : null;
        if (target && (target.form === settingsForm || settingsForm.contains(target))) mainSaveLastSubmitter = target;
      }, true);

      function setMainSaveLabel(label) {
        if (mainSaveLabelNode) mainSaveLabelNode.textContent = label;
      }

      function setMainSaveDirty() {
        if (settingsSaveBar) settingsSaveBar.refresh();
      }

      function isContactDesignerField(name) {
        return name.indexOf('hmdia_pro_form_flows[contact]') === 0 ||
          (name.indexOf('hmdia_contact[') === 0 && !/^hmdia_contact\[(?:recipient_email|email_(?:admin|user)_)/.test(name));
      }

      function settingsRequestBody(payload) {
        var entries = Array.from(payload.entries());
        var limit = Number(HMDIA_Registration_Admin.settingsInputLimit) || 1000;
        if (entries.length <= limit) return payload;

        // PHP truncates multipart requests with too many inputs. Preserve the
        // order and repeated names without counting each setting as a POST field.
        var body = new FormData();
        var settings = new URLSearchParams();
        entries.forEach(function (entry) {
          var name = entry[0], value = entry[1];
          if (typeof value !== 'string' || ['action', '_wpnonce', '_ajax_nonce', 'nonce'].indexOf(name) !== -1) {
            body.append(name, value);
          } else {
            settings.append(name, value.replace(/\r\n|\r|\n/g, '\r\n'));
          }
        });
        body.set('hmdia_settings_payload', settings.toString());
        return body;
      }

      function resetMainSaveLoading() {
        if (!mainSaveButton) return;
        mainSaveButton.classList.remove('is-loading', 'is-saved');
        mainSaveButton.removeAttribute('aria-busy');
        if (mainSaveIcon) mainSaveIcon.className = 'dashicons dashicons-yes-alt';
        setMainSaveLabel(mainSaveLabel);
        setMainSaveDirty();
      }

      var uninstallCleanupToggle = settingsForm.querySelector('input[name="sav[uninstall_cleanup]"]');
      var uninstallPagesToggle = settingsForm.querySelector('input[name="sav[uninstall_pages]"]');
      var uninstallPagesOption = settingsForm.querySelector('[data-sav-uninstall-pages]');
      function syncUninstallPagesVisibility() {
        if (uninstallPagesOption) uninstallPagesOption.hidden = !uninstallCleanupToggle.checked;
        if (uninstallPagesToggle && !uninstallCleanupToggle.checked) uninstallPagesToggle.checked = false;
      }
      function setUninstallControlsBusy(busy) {
        if (uninstallCleanupToggle) uninstallCleanupToggle.disabled = busy;
        if (uninstallPagesToggle) uninstallPagesToggle.disabled = busy;
      }
      if (uninstallCleanupToggle) {
        syncUninstallPagesVisibility();
        uninstallCleanupToggle.addEventListener('change', syncUninstallPagesVisibility);
      }

      settingsForm.addEventListener('input', function (event) {
        if (event.target && event.target.closest && event.target.closest('[data-sav-header-actions], [data-hmdia-independent-settings]')) return;
        setMainSaveDirty(true);
      }, true);
      settingsForm.addEventListener('change', function (event) {
        if (event.target && event.target.closest && event.target.closest('[data-sav-header-actions], [data-hmdia-independent-settings]')) return;
        setMainSaveDirty(true);
      }, true);

      setMainSaveDirty(false);

      function mainSaveSuccessLabel() {
        return (window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.settingsSaved) || 'Saved';
      }

      function showMainSaveFeedback(message, isError) {
        if (!mainSaveFeedback) return;
        window.clearTimeout(mainSaveFeedbackTimer);
        mainSaveFeedback.classList.toggle('is-error', isError);
        // The existing notice above the form announces errors to assistive technology.
        if (isError) mainSaveFeedback.setAttribute('aria-hidden', 'true');
        else mainSaveFeedback.removeAttribute('aria-hidden');
        mainSaveFeedback.textContent = message;
        if (message && !isError) {
          mainSaveFeedbackTimer = window.setTimeout(function () { mainSaveFeedback.textContent = ''; }, 6000);
        }
      }

      function clearMainSaveNotice() {
        var notice = settingsForm.querySelector('[data-sav-ajax-save-notice]');
        if (notice) notice.remove();
        showMainSaveFeedback('', false);
      }

      function showMainSaveError(message) {
        clearMainSaveNotice();
        var notice = document.createElement('div');
        notice.className = 'notice notice-error sav-ajax-save-notice';
        notice.setAttribute('data-sav-ajax-save-notice', '');
        notice.setAttribute('role', 'alert');
        var paragraph = document.createElement('p');
        paragraph.textContent = message || 'The settings could not be saved. Please try again.';
        showMainSaveFeedback(paragraph.textContent, true);
        notice.appendChild(paragraph);
        var tabsNav = settingsForm.querySelector('.sav-tabs');
        if (tabsNav && tabsNav.parentNode) tabsNav.parentNode.insertBefore(notice, tabsNav.nextSibling);
        else settingsForm.insertBefore(notice, settingsForm.firstChild);
      }

      settingsForm.addEventListener('submit', function (event) {
        if (settingsSaveBar && settingsSaveBar.isBusy()) { event.preventDefault(); return; }
        if (window.tinyMCE && typeof window.tinyMCE.triggerSave === 'function') window.tinyMCE.triggerSave();
        savPrepareContactFieldsForSave();
        savSyncSharedEmailFieldsBeforeSave();
        var designReturn = settingsForm.querySelector('[data-hmdia-design-return]');
        if (designReturn) {
          var designTab = activeInput && activeInput.value === 'forms' && settingsForm.querySelector('[data-sav-forms-workbench][data-active-form="design-templates"] [data-sav-design-template-tab][aria-current="page"]');
          designReturn.value = designTab ? designTab.getAttribute('data-sav-design-template-tab') : '';
        }
        var accountReturn = settingsForm.querySelector('[data-hmdia-account-return]');
        var accountTab = activeInput && activeInput.value === 'forms' && settingsForm.querySelector('[data-sav-forms-workbench][data-active-form="account"] [data-account-settings-tab][aria-selected="true"]');
        var accountSection = accountTab ? accountTab.getAttribute('data-account-settings-tab') : '';
        if (accountReturn) accountReturn.value = accountSection;

        if (!mainSaveButton) return;
        var resetInput = settingsForm.querySelector('[data-sav-reset-section-input]');
        var isResetSubmit = !!(resetInput && resetInput.value);
        var submitter = event.submitter || mainSaveLastSubmitter || document.activeElement;
        mainSaveLastSubmitter = null;
        var isOtherSubmitButton = !!(submitter && submitter !== mainSaveButton && submitter.matches && submitter.matches('button[type="submit"],input[type="submit"]'));

        if (!isResetSubmit && !isOtherSubmitButton) {
          var conditionalFormUrlError = savValidateConditionalFormUrls(true);
          if (conditionalFormUrlError) {
            event.preventDefault();
            resetMainSaveLoading();
            showMainSaveError(conditionalFormUrlError.message);
            return;
          }
        }

        if (!isResetSubmit && !isOtherSubmitButton && !savValidateTwoFactorPolicy(true)) {
          event.preventDefault();
          resetMainSaveLoading();
          return;
        }

        // Reset and utility submits intentionally retain their normal request
        // behavior. The shared save action refreshes after a successful response.
        if (isResetSubmit || isOtherSubmitButton) return;
        if (settingsSaveBar && !settingsSaveBar.isDirty()) { event.preventDefault(); return; }
        if (!window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || typeof window.fetch !== 'function') return;

        event.preventDefault();
        clearMainSaveNotice();
        mainSaveButton.disabled = true;
        mainSaveButton.classList.remove('is-pristine', 'is-saved');
        mainSaveButton.classList.add('is-loading');
        mainSaveButton.setAttribute('aria-busy', 'true');
        mainSaveButton.setAttribute('aria-disabled', 'true');
        setMainSaveLabel((window.HMDIA_Registration_Admin && HMDIA_Registration_Admin.savingSettings) || 'Saving…');

        var payload = new FormData(settingsForm);
        payload.set('action', 'hmdia_registration_save_settings');
        if (settingsSaveBar && settingsSaveBar.changedNames) {
          var changedNames = settingsSaveBar.changedNames();
          settingsForm.querySelectorAll('[data-hmdia-contact-copy-recipients] input').forEach(function (field) {
            if (field.name.indexOf('hmdia_contact[') === 0 && changedNames.indexOf(field.name) === -1) {
              payload.delete(field.name);
            }
          });
          if (payload.has('hmdia_contact_form_revision') && !changedNames.some(isContactDesignerField)) {
            Array.from(payload.keys()).filter(isContactDesignerField).forEach(function (name) { payload.delete(name); });
            payload.delete('hmdia_contact_form_revision');
          }
          var editedEmailFields = new Set();
          var emailSavePanels = Array.from(settingsForm.querySelectorAll('[data-sav-email-template-save]')).map(function (panel) {
            var names = JSON.parse(panel.getAttribute('data-sav-settings-dirty-fields'));
            var revision = panel.getAttribute('data-sav-email-template-save');
            var edited = names.some(function (name) { return changedNames.indexOf(name) !== -1; });
            if (revision) names.push(revision);
            if (edited) names.forEach(function (name) { editedEmailFields.add(name); });
            return { names: names, edited: edited };
          });
          emailSavePanels.forEach(function (panel) {
            if (panel.edited) return;
            panel.names.forEach(function (name) {
              if (!editedEmailFields.has(name)) payload.delete(name);
            });
          });
        }
        // Collect every pending setting before disabling the form controls.
        if (settingsSaveBar) settingsSaveBar.setBusy(true);
        else setUninstallControlsBusy(true);
        var reloading = false;
        var controller = window.AbortController ? new AbortController() : null;
        var saveTimeout = controller ? window.setTimeout(function () { controller.abort(); }, 30000) : 0;
        var request = {
          method: 'POST',
          credentials: 'same-origin',
          body: settingsRequestBody(payload)
        };
        if (controller) request.signal = controller.signal;
        fetch(HMDIA_Registration_Admin.ajaxUrl, request)
          .then(function (response) {
            return response.text().then(function (body) {
              var result = null;
              try { result = JSON.parse(body); } catch (e) {}
              if (!result) throw new Error('The settings request returned an invalid response.');
              if (!response.ok) throw new Error(result.data && result.data.message ? result.data.message : 'The settings could not be saved. Please try again.');
              return result;
            });
          })
          .then(function (result) {
            if (!result || !result.success) {
              var message = result && result.data && result.data.message
                ? result.data.message
                : 'The settings could not be saved. Please try again.';
              throw new Error(message);
            }
            clearMainSaveNotice();
            setMainSaveLabel(mainSaveSuccessLabel());
            showMainSaveFeedback(mainSaveSuccessLabel(), false);
            if (window.tinymce && window.tinymce.editors) window.tinymce.editors.forEach(function (editor) {
              var field = editor.getElement && editor.getElement();
              if (field && field.form === settingsForm && editor.setDirty) editor.setDirty(false);
            });
            if (syncRegistrationForm && result.data) syncRegistrationForm(result.data);
            document.dispatchEvent(new CustomEvent('sav:settings-saved', { detail: { design_state: result.data && result.data.design_state } }));
            if (designReturn && designReturn.value && window.history.replaceState) {
              window.history.replaceState(null, '', '#forms-design/' + encodeURIComponent(designReturn.value));
            } else if (accountSection && window.history.replaceState) {
              window.history.replaceState(null, '', '#account/' + encodeURIComponent(accountSection));
            }
            if (mainSaveFeedbackKey) {
              try { window.sessionStorage.setItem(mainSaveFeedbackKey, String(Date.now() + 30000)); } catch (error) {}
            }
            window.location.reload();
            reloading = true;
          })
          .catch(function (error) {
            if (settingsSaveBar) settingsSaveBar.setBusy(false);
            resetMainSaveLoading();
            setMainSaveDirty(true);
            showMainSaveError(error && error.name !== 'AbortError' && error.message ? error.message : 'The settings could not be saved. Please try again.');
          })
          .then(function () {
            window.clearTimeout(saveTimeout);
            if (!reloading) {
              if (settingsSaveBar) settingsSaveBar.setBusy(false);
              else setUninstallControlsBusy(false);
            }
          });
      });

      window.addEventListener('pageshow', function () {
        if (!settingsSaveBar || !settingsSaveBar.isBusy()) resetMainSaveLoading();
      });
    }

    var emailPreviewTimer = null;
    var emailPreviewRequest = 0;
    var emailVariableTarget = null;

    function savActiveEmailPanel() {
      return document.querySelector('[data-panel="emails"] [data-email-section-panel].active:not([hidden])');
    }

    function savScheduleEmailPreview(panel, delay) {
      if (!settingsForm || !window.HMDIA_Registration_Admin) return;
      panel = panel || savActiveEmailPanel();
      if (!panel || panel.hidden || !panel.classList.contains('active')) return;
      var preview = panel.querySelector('[data-sav-email-live-preview]');
      if (!preview || !preview.open) return;
      var emailsTab = panel.closest('[data-panel="emails"]');
      if (!emailsTab || !emailsTab.classList.contains('active')) return;
      window.clearTimeout(emailPreviewTimer);
      emailPreviewTimer = window.setTimeout(function () {
        savRenderEmailPreview(panel);
      }, typeof delay === 'number' ? delay : 420);
    }

    function savRenderActiveEmailPreview() {
      savScheduleEmailPreview(savActiveEmailPanel(), 20);
    }

    function savEmailRequestData() {
      var names = new Set(['sav[otp_expiry]']);
      settingsForm.querySelectorAll('[data-panel="emails"] [name]').forEach(function (field) {
        names.add(field.name);
      });
      var data = new FormData();
      new FormData(settingsForm).forEach(function (value, name) {
        if (names.has(name)) data.append(name, value);
      });
      return data;
    }

    var emailLogoMedia = document.querySelector('[data-sav-email-logo-media]');
    var emailLogoUrl = emailLogoMedia && emailLogoMedia.parentElement.querySelector('[name="sav[email_logo]"]');
    var mediaPickerConfig = document.querySelector('[data-hmdia-media-picker-config]');
    var emailLogoFrame;
    var mediaPickerState = 'idle';

    function savMediaPickerReady() {
      var media = window.wp && window.wp.media;
      return typeof media === 'function' && media.editor && typeof media.editor.open === 'function' &&
        media.view && document.getElementById('tmpl-media-modal');
    }

    async function savLoadMediaPicker() {
      var data = new URLSearchParams({
        action: 'hmdia_registration_load_media_picker',
        _ajax_nonce: mediaPickerConfig.dataset.nonce,
        scripts: mediaPickerConfig.dataset.scripts,
        styles: mediaPickerConfig.dataset.styles
      });
      var response = await fetch(window.HMDIA_Registration_Admin.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: data
      });
      var result = await response.json();
      if (!response.ok || !result.success || !result.data || typeof result.data.markup !== 'string') {
        throw new Error('Media picker assets unavailable');
      }

      // Use the registered WordPress tags in order and reuse assets from a partial load.
      var bundle = document.createElement('template');
      bundle.innerHTML = result.data.markup;
      for (var source of bundle.content.children) {
        if (source.id && document.getElementById(source.id)) continue;
        if (source.tagName !== 'SCRIPT' && source.tagName !== 'STYLE' && source.tagName !== 'LINK') continue;

        var asset = document.createElement(source.tagName);
        for (var attribute of source.attributes) asset.setAttribute(attribute.name, attribute.value);
        asset.textContent = source.textContent;
        if ((asset.tagName === 'SCRIPT' && asset.src) || (asset.tagName === 'LINK' && asset.rel === 'stylesheet')) {
          await new Promise(function (resolve, reject) {
            asset.addEventListener('load', resolve, { once: true });
            asset.addEventListener('error', function () {
              asset.remove();
              reject(new Error('Media picker asset failed to load'));
            }, { once: true });
            document.head.appendChild(asset);
          });
        } else {
          document.head.appendChild(asset);
        }
      }
      if (!savMediaPickerReady()) throw new Error('Media picker failed to initialize');
    }

    function savOpenEmailLogoPicker(button) {
      if (!emailLogoFrame) {
        emailLogoFrame = window.wp.media({
          title: button.getAttribute('data-media-title'),
          button: { text: button.getAttribute('data-media-button') },
          library: { type: 'image' },
          multiple: false
        });
        emailLogoFrame.on('select', function () {
          var attachment = emailLogoFrame.state().get('selection').first();
          if (!attachment || attachment.get('type') !== 'image' || !attachment.get('url')) return;
          emailLogoUrl.value = attachment.get('url');
          emailLogoUrl.dispatchEvent(new Event('input', { bubbles: true }));
          emailLogoUrl.dispatchEvent(new Event('change', { bubbles: true }));
        });
        emailLogoFrame.on('close', function () { button.focus(); });
      }
      emailLogoFrame.open();
    }

    if (mediaPickerConfig) {
      if (emailLogoUrl) emailLogoMedia.hidden = false;
      document.addEventListener('click', async function (event) {
        var button = event.target.closest('[data-sav-email-logo-choose], [data-hmdia-media-picker]');
        if (!button) return;
        if (mediaPickerState === 'loading') {
          event.preventDefault();
          event.stopPropagation();
          return;
        }

        var isLogo = button.hasAttribute('data-sav-email-logo-choose');
        var status = button.nextElementSibling;
        if (mediaPickerState === 'loaded' || (mediaPickerState === 'idle' && savMediaPickerReady())) {
          status.textContent = '';
          if (isLogo) savOpenEmailLogoPicker(button);
          return;
        }

        event.preventDefault();
        event.stopPropagation();
        mediaPickerState = 'loading';
        status.textContent = mediaPickerConfig.dataset.loading;
        button.setAttribute('aria-busy', 'true');
        try {
          await savLoadMediaPicker();
          mediaPickerState = 'loaded';
          if (isLogo) {
            savOpenEmailLogoPicker(button);
          } else {
            // Match the native Add Media click, including insertion into this editor.
            window.wp.media.editor.open(button.dataset.editor, {
              frame: 'post',
              state: 'insert',
              title: window.wp.media.view.l10n.addMedia,
              multiple: true
            });
          }
          status.textContent = '';
        } catch (error) {
          if (mediaPickerState === 'loading') mediaPickerState = 'retry';
          status.textContent = mediaPickerConfig.dataset.error;
        } finally {
          button.removeAttribute('aria-busy');
        }
      }, true);
    }

    function savSyncEmailPreviewWidth(preview) {
      var control = settingsForm && settingsForm.querySelector('[name="sav[email_card_width]"]');
      var width = Math.min(900, Math.max(320, parseInt(control && control.value, 10) || 620));
      savSetPreviewNativeWidth(preview, width);
    }

    document.querySelectorAll('[data-sav-email-live-preview]').forEach(function (preview) {
      var deviceButtons = preview.querySelectorAll('[data-sav-email-preview-device]');
      var frame = preview.querySelector('[data-sav-email-preview-frame]');
      if (frame) frame.addEventListener('load', function () { savObserveStaticPreview(frame); });

      function activateEmailPreviewDevice(name) {
        if (name !== 'mobile') name = 'desktop';
        deviceButtons.forEach(function (button) {
          var active = button.getAttribute('data-sav-email-preview-device') === name;
          button.classList.toggle('active', active);
          button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        preview.classList.toggle('is-mobile-preview', name === 'mobile');
        try { savWriteViewState('savEmailPreviewDevice', name); } catch (e) {}
      }

      deviceButtons.forEach(function (button) {
        button.addEventListener('click', function () { activateEmailPreviewDevice(button.getAttribute('data-sav-email-preview-device')); });
      });
      var storedEmailPreviewDevice = 'desktop';
      try {
        storedEmailPreviewDevice = savReadViewState('savEmailPreviewDevice') || 'desktop';
      } catch (e) {}
      activateEmailPreviewDevice(storedEmailPreviewDevice);
      savSyncEmailPreviewWidth(preview);
    });

    var emailShadowToggle = settingsForm && settingsForm.querySelector('[name="sav[email_preview_shadow]"]');
    var emailShadowOptions = settingsForm && settingsForm.querySelector('[data-sav-email-preview-shadow-options]');
    if (emailShadowToggle && emailShadowOptions) {
      emailShadowToggle.addEventListener('change', function () {
        emailShadowOptions.hidden = !emailShadowToggle.checked;
      });
    }

    // Only the design panel's preview iframe gets the selection outline.
    function savEmailPreviewSelection(panel) {
      if (panel.getAttribute('data-email-source-panel') !== 'design') return '';
      var section = panel.getAttribute('data-email-section-panel');
      if (['logo', 'content', 'footer'].indexOf(section) < 0) return '';
      return '.sav-email .sav-email-card.sav-' + section + '-card{' +
        'outline:2px solid #5846ed!important;outline-offset:-2px;}';
    }

    function savRenderEmailPreview(panel) {
      if (!settingsForm || !window.HMDIA_Registration_Admin || !panel || panel.hidden) return;
      var preview = panel.querySelector('[data-sav-email-live-preview]');
      if (!preview || !preview.open) return;
      savSyncEmailPreviewWidth(preview);
      var frame = preview.querySelector('[data-sav-email-preview-frame]');
      var subject = preview.querySelector('[data-sav-email-preview-subject]');
      var state = preview.querySelector('[data-sav-email-preview-state]');
      var emailType = (frame && frame.getAttribute('data-email-type')) || panel.getAttribute('data-email-preview-type') || 'registration_otp';
      if (!frame || !emailType) return;

      if (window.tinyMCE && typeof window.tinyMCE.triggerSave === 'function') window.tinyMCE.triggerSave();
      var data = savEmailRequestData();
      data.set('action', 'hmdia_registration_email_preview');
      data.set('nonce', HMDIA_Registration_Admin.nonce);
      data.set('email_type', emailType);

      var requestId = ++emailPreviewRequest;
      preview.classList.add('is-updating');
      if (!frame.srcdoc && state) {
        state.textContent = 'Loading preview…';
        state.hidden = false;
      }

      fetch(HMDIA_Registration_Admin.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: data
      })
        .then(function (response) { return response.json(); })
        .then(function (result) {
          if (requestId !== emailPreviewRequest) return;
          if (!result || !result.success || !result.data) {
            throw new Error(result && result.data && result.data.message ? result.data.message : 'Could not render the preview.');
          }
          if (subject) subject.textContent = result.data.subject ? 'Subject: ' + result.data.subject : '';
          var canvasStyle = '<style>' +
            'body{display:flow-root;box-sizing:border-box;padding:var(--hmdia-preview-inset,25px)!important;background:transparent!important}' +
            '.sav-email{padding:0!important;background:transparent!important;overflow-wrap:anywhere}' +
            savEmailPreviewSelection(panel) +
            '</style>';
          var previewDocument = (result.data.html || '').replace(/<\/head>/i, canvasStyle + '</head>');
          if (previewDocument) savSetStaticPreviewDocument(frame, previewDocument);
          if (state) state.hidden = true;
          preview.classList.remove('is-updating');
        })
        .catch(function (error) {
          if (requestId !== emailPreviewRequest) return;
          if (state) {
            state.textContent = error.message || 'Could not render the preview.';
            state.hidden = false;
          }
          preview.classList.remove('is-updating');
        });
    }

    var savTestEmailButton = document.querySelector('[data-sav-send-test-email]');
    if (savTestEmailButton && settingsForm && window.HMDIA_Registration_Admin) {
      savTestEmailButton.addEventListener('click', function () {
        var panel = savTestEmailButton.closest('[data-email-section-panel="test_email"]');
        var status = panel ? panel.querySelector('[data-sav-test-email-status]') : null;
        var to = panel ? panel.querySelector('[name="sav_test_email_to"]') : null;
        if (window.tinyMCE && typeof window.tinyMCE.triggerSave === 'function') window.tinyMCE.triggerSave();

        if (!to || !to.value.trim()) {
          if (status) {
            status.className = 'sav-test-email-status is-error';
            status.textContent = 'Enter a recipient email address.';
          }
          if (to) to.focus();
          return;
        }

        var oldText = savTestEmailButton.textContent;
        savTestEmailButton.disabled = true;
        savTestEmailButton.classList.add('is-loading');
        savTestEmailButton.textContent = HMDIA_Registration_Admin.testEmailSending || 'Sending…';
        if (status) {
          status.className = 'sav-test-email-status';
          status.textContent = '';
        }

        var data = savEmailRequestData();
        data.set('action', 'hmdia_registration_send_test_email');
        data.set('nonce', HMDIA_Registration_Admin.testEmailNonce || '');

        fetch(HMDIA_Registration_Admin.ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          body: data
        })
          .then(function (response) { return response.json(); })
          .then(function (result) {
            if (!result || !result.success) {
              throw new Error(result && result.data && result.data.message ? result.data.message : (HMDIA_Registration_Admin.testEmailError || 'The test email could not be sent.'));
            }
            if (status) {
              status.className = 'sav-test-email-status is-success';
              status.textContent = result.data && result.data.message ? result.data.message : (HMDIA_Registration_Admin.testEmailSent || 'Test email sent.');
            }
          })
          .catch(function (error) {
            if (status) {
              status.className = 'sav-test-email-status is-error';
              status.textContent = error.message || (HMDIA_Registration_Admin.testEmailError || 'The test email could not be sent.');
            }
          })
          .finally(function () {
            savTestEmailButton.disabled = false;
            savTestEmailButton.classList.remove('is-loading');
            savTestEmailButton.textContent = oldText;
          });
      });
    }

    function savInsertAtCursor(input, text) {
      if (!input) return false;
      var start = typeof input.selectionStart === 'number' ? input.selectionStart : input.value.length;
      var end = typeof input.selectionEnd === 'number' ? input.selectionEnd : start;
      input.value = input.value.slice(0, start) + text + input.value.slice(end);
      var next = start + text.length;
      if (typeof input.setSelectionRange === 'function') input.setSelectionRange(next, next);
      input.focus();
      input.dispatchEvent(new Event('input', { bubbles: true }));
      return true;
    }

    document.addEventListener('focusin', function (event) {
      var target = event.target;
      if (!target || !target.closest) return;
      var panel = target.closest('[data-panel="emails"] [data-email-section-panel]');
      if (!panel) return;
      if (target.matches('.sav-template-subject input, .sav-email-editor textarea.wp-editor-area')) {
        emailVariableTarget = { type: 'input', element: target, panel: panel };
      }
    });

    document.addEventListener('click', function (event) {
      var variableButton = event.target.closest('[data-sav-email-variable]');
      if (variableButton) {
        event.preventDefault();
        var panel = variableButton.closest('[data-email-section-panel]');
        var token = variableButton.getAttribute('data-sav-email-variable') || '';
        if (!panel || !token || variableButton.closest('[data-hmdia-mail-editor][data-inherited="1"]')) return;

        var inserted = false;
        if (emailVariableTarget && emailVariableTarget.panel === panel) {
          if (emailVariableTarget.type === 'input' && emailVariableTarget.element) {
            inserted = savInsertAtCursor(emailVariableTarget.element, token);
          } else if (emailVariableTarget.type === 'editor' && emailVariableTarget.editorId && window.tinyMCE) {
            var targetEditor = window.tinyMCE.get(emailVariableTarget.editorId);
            if (targetEditor && !targetEditor.isHidden()) {
              targetEditor.execCommand('mceInsertContent', false, token);
              targetEditor.focus();
              inserted = true;
            }
          }
        }

        if (!inserted) {
          var activeEditor = window.tinyMCE && window.tinyMCE.activeEditor ? window.tinyMCE.activeEditor : null;
          if (activeEditor && activeEditor.getElement && panel.contains(activeEditor.getElement()) && !activeEditor.isHidden()) {
            activeEditor.execCommand('mceInsertContent', false, token);
            activeEditor.focus();
            inserted = true;
          }
        }

        if (!inserted) {
          var editorWrap = panel.querySelector('.sav-email-editor[data-sav-editor-id]');
          var editorId = editorWrap ? editorWrap.getAttribute('data-sav-editor-id') : '';
          var editor = editorId && window.tinyMCE ? window.tinyMCE.get(editorId) : null;
          if (editor && !editor.isHidden()) {
            editor.execCommand('mceInsertContent', false, token);
            editor.focus();
            inserted = true;
          } else if (editorWrap) {
            inserted = savInsertAtCursor(editorWrap.querySelector('textarea.wp-editor-area'), token);
          }
        }

        savScheduleEmailPreview(panel, 120);
        return;
      }

      var controlLink = event.target.closest('[data-sav-email-control-link]');
      if (controlLink) {
        event.preventDefault();
        activate('general', true);
        activateGeneralSection(controlLink.getAttribute('data-sav-email-control-link') || 'authentication');
        var settingName = controlLink.getAttribute('data-sav-focus-setting');
        if (settingName) {
          window.setTimeout(function () {
            var setting = document.querySelector('[name="sav[' + settingName + ']"]');
            var row = setting ? setting.closest('.sav-toggle-row') : null;
            if (row) row.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (setting) setting.focus({ preventScroll: true });
          }, 80);
        }
      }
    });

    var pendingEmailEditorSwitches = new WeakMap();
    document.addEventListener('click', function (event) {
      var toggle = event.target.closest('[data-panel="emails"] .sav-email-editor .wp-switch-editor');
      if (!toggle || !window.tinyMCE) return;
      var editor = window.tinyMCE.get(toggle.getAttribute('data-wp-editor-id'));
      if (!editor) return;
      if (editor.initialized) {
        pendingEmailEditorSwitches.delete(editor);
        return;
      }

      // WordPress reads the editor iframe's selection when switching to Code.
      // Replay the latest request once TinyMCE has initialized the iframe.
      event.preventDefault();
      event.stopPropagation();
      if (!pendingEmailEditorSwitches.has(editor)) {
        editor.once('init', function () {
          window.setTimeout(function () {
            var pendingToggle = pendingEmailEditorSwitches.get(editor);
            pendingEmailEditorSwitches.delete(editor);
            if (pendingToggle && pendingToggle.isConnected && pendingToggle.getClientRects().length) {
              pendingToggle.click();
            }
          }, 0);
        });
      }
      pendingEmailEditorSwitches.set(editor, toggle);
    }, true);

    function savBindEmailEditorResize() {
      var selector = '[data-panel="emails"] .sav-email-template-panel[data-email-source-panel="core"] .sav-email-editor .wp-editor-wrap';
      document.querySelectorAll(selector).forEach(function (wrap) {
        var handle = document.createElement('button');
        var activePointer = null;
        var startY = 0;
        var startHeight = 0;
        var i18n = window.tinyMCE && window.tinyMCE.util.I18n;
        var label = i18n ? i18n.translate('Resize') : 'Resize';

        handle.type = 'button';
        handle.title = label;
        handle.setAttribute('aria-label', label);
        handle.setAttribute('aria-controls', wrap.id);
        handle.setAttribute('aria-keyshortcuts', 'ArrowUp ArrowDown');
        handle.setAttribute('data-sav-email-editor-resize', '');
        wrap.setAttribute('data-sav-email-editor-resizable', '');
        wrap.appendChild(handle);

        function setHeight(height) {
          var minimum = parseFloat(window.getComputedStyle(wrap).minHeight);
          wrap.style.height = Math.max(minimum, Math.round(height)) + 'px';
          wrap.setAttribute('data-sav-email-editor-resized', '');
        }

        handle.addEventListener('pointerdown', function (event) {
          if (event.button !== 0 || activePointer !== null) return;
          startY = event.clientY;
          startHeight = wrap.getBoundingClientRect().height;
          handle.setPointerCapture(event.pointerId);
          activePointer = event.pointerId;
          event.preventDefault();
        });
        handle.addEventListener('pointermove', function (event) {
          if (event.pointerId === activePointer) setHeight(startHeight + event.clientY - startY);
        });
        handle.addEventListener('lostpointercapture', function (event) {
          if (event.pointerId === activePointer) activePointer = null;
        });
        handle.addEventListener('keydown', function (event) {
          if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
          event.preventDefault();
          setHeight(wrap.getBoundingClientRect().height + (event.key === 'ArrowUp' ? -24 : 24));
        });
      });
    }

    function savBindEmailPreviewEditors() {
      if (!window.tinyMCE) return 0;
      var bound = 0;
      document.querySelectorAll('[data-panel="emails"] .sav-email-editor[data-sav-editor-id]').forEach(function (wrap) {
        var editorId = wrap.getAttribute('data-sav-editor-id');
        var editor = editorId ? window.tinyMCE.get(editorId) : null;
        if (!editor || editor.__savEmailLivePreviewBound) return;
        editor.__savEmailLivePreviewBound = true;
        var scoped = wrap.closest('[data-hmdia-mail-editor]');
        if (scoped && scoped.syncMailEditor) {
          if (editor.initialized) scoped.syncMailEditor();
          else editor.on('init', scoped.syncMailEditor);
        }
        editor.on('focus', function () {
          emailVariableTarget = { type: 'editor', editorId: editorId, panel: wrap.closest('[data-email-section-panel]') };
        });
        editor.on('keyup change input SetContent Undo Redo', function () {
          savScheduleEmailPreview(wrap.closest('[data-email-section-panel]'));
        });
        bound++;
      });
      return bound;
    }

    if (settingsForm) {
      settingsForm.addEventListener('input', function (event) {
        if (event.target && event.target.closest && event.target.closest('[data-panel="emails"]') && !event.target.closest('[data-hmdia-contact-copy-recipients]')) {
          savScheduleEmailPreview(savActiveEmailPanel());
        }
      });
      settingsForm.addEventListener('change', function (event) {
        if (event.target && event.target.closest && event.target.closest('[data-panel="emails"]') && !event.target.closest('[data-hmdia-contact-copy-recipients]')) {
          savScheduleEmailPreview(savActiveEmailPanel(), 140);
        }
      });
    }

    savBindEmailEditorResize();
    savBindEmailPreviewEditors();
    var emailEditorBindTries = 0;
    var emailEditorBindTimer = window.setInterval(function () {
      emailEditorBindTries++;
      savBindEmailPreviewEditors();
      if (emailEditorBindTries >= 20) window.clearInterval(emailEditorBindTimer);
    }, 400);

    if (document.querySelector('[data-panel="emails"].active')) savRenderActiveEmailPreview();

  // Reusable option help popovers across settings fields.
  (function () {
    var toggles = [];
    var helpIndex = 0;
    // Other settings modules below must initialize even when no help buttons render.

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

    // Account designer navigation and the real, isolated Account preview.
    // The reusable-template manager calls this request scheduler after a
    // template or Account assignment changes.
    var savScheduleAccountPreview = function () {};
    var accountDesigner = document.querySelector('[data-sav-account-designer]');
    if (accountDesigner) {
      var accountTabs = accountDesigner.querySelectorAll('[data-account-settings-tab]');
      var accountPanels = accountDesigner.querySelectorAll('[data-account-settings-panel]');
      var previewStage = accountDesigner.querySelector('[data-sav-account-preview-stage]');
      var previewFrame = accountDesigner.querySelector('[data-sav-account-preview-frame]');
      var previewLoading = accountDesigner.querySelector('[data-sav-account-preview-loading]');
      var previewDeviceButtons = accountDesigner.querySelectorAll('[data-sav-account-preview-device]');
      var previewExpandButton = accountDesigner.querySelector('[data-sav-account-preview-expand]');
      var previewModal = accountDesigner.querySelector('[data-sav-account-preview-modal]');
      var previewModalDialog = accountDesigner.querySelector('[data-sav-account-preview-modal-dialog]');
      var previewModalFrame = accountDesigner.querySelector('[data-sav-account-preview-modal-frame]');
      var previewModalCloseButtons = accountDesigner.querySelectorAll('[data-sav-account-preview-modal-close]');
      var previewModalOpen = false;
      var previewDeviceMode = 'desktop';
      var previewRequestTimer = null;
      var previewRequestController = null;

      var navigationBuilder = accountDesigner.querySelector('[data-sav-account-navigation-builder]');
      var previewActiveTab = '';

      function restoreAccountPreviewTab(frame) {
        if (previewActiveTab && frame && frame.contentWindow) {
          frame.contentWindow.postMessage({ type: 'savAccountPreviewTab', tab: previewActiveTab }, '*');
        }
      }

      window.addEventListener('message', function (event) {
        if (!event.data || event.data.type !== 'savAccountPreviewTabSelected' || typeof event.data.tab !== 'string') return;
        var accountFrames = [previewFrame, previewModalFrame];
        if (savExpandedPreview.sourceFrame === previewFrame) accountFrames.push(savExpandedPreview.frame);
        if (accountFrames.some(function (frame) { return frame && frame.contentWindow === event.source; })) {
          previewActiveTab = event.data.tab;
        }
      });

      var navigationRows = navigationBuilder ? navigationBuilder.querySelector('[data-sav-account-navigation-rows]') : null;
      var customIndex = navigationRows ? navigationRows.querySelectorAll('[data-sav-account-custom-nav-row]').length : 0;
      var customButtonIndex = navigationRows ? navigationRows.querySelectorAll('[data-sav-account-custom-button-row]').length : 0;

      function activateAccountDesignerSection(name) {
        if (!accountDesigner.querySelector('[data-account-settings-panel="' + name + '"]')) name = 'general';
        accountTabs.forEach(function (button) {
          var active = button.getAttribute('data-account-settings-tab') === name;
          button.classList.toggle('active', active);
          button.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        accountPanels.forEach(function (panel) {
          var active = panel.getAttribute('data-account-settings-panel') === name;
          panel.classList.toggle('active', active);
          panel.hidden = !active;
        });
        try { savWriteViewState('savAccountDesignerSection', name); } catch (e) {}
      }
      accountTabs.forEach(function (button) {
        button.addEventListener('click', function () {
          var section = button.getAttribute('data-account-settings-tab');
          activateAccountDesignerSection(section);
          if (window.history.replaceState) window.history.replaceState(null, '', '#account/' + encodeURIComponent(section));
        });
      });
      var storedSection = 'general';
      try { storedSection = savReadViewState('savAccountDesignerSection') || 'general'; } catch (e) {}
      activateAccountDesignerSection((requestedAccount && requestedAccount[1]) || accountDesigner.getAttribute('data-account-settings-start') || storedSection);

      function previewSettingAllowed(name) {
        return !!name && (name.indexOf('sav[account_') === 0 || name === 'sav[passwordless_enabled]');
      }

      function collectPreviewSettings() {
        var settingsForm = accountDesigner.closest('form') || document.querySelector('form[action*="hmdia_registration_save_settings"]');
        var params = new URLSearchParams();
        if (!settingsForm) return params.toString();
        settingsForm.querySelectorAll('[name]').forEach(function (control) {
          var name = control.getAttribute('name') || '';
          if (!previewSettingAllowed(name) || control.disabled) return;
          var tag = (control.tagName || '').toLowerCase();
          var type = (control.getAttribute('type') || '').toLowerCase();
          if (type === 'checkbox') {
            params.append(name, control.checked ? (control.value || '1') : '0');
          } else if (type === 'radio') {
            if (control.checked) params.append(name, control.value || '');
          } else if (tag === 'select' && control.multiple) {
            Array.prototype.forEach.call(control.options || [], function (option) {
              if (option.selected) params.append(name, option.value);
            });
          } else {
            params.append(name, control.value == null ? '' : control.value);
          }
        });
        return params.toString();
      }

      savCurrentFormPreviewSettings.account = collectPreviewSettings;

      function loadPreview() {
        if (!previewFrame || !window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || !HMDIA_Registration_Admin.accountPreviewNonce) return;
        if (previewRequestController && typeof previewRequestController.abort === 'function') previewRequestController.abort();
        previewRequestController = typeof AbortController !== 'undefined' ? new AbortController() : null;
        if (previewLoading) {
          previewLoading.hidden = false;
          previewLoading.textContent = 'Loading preview…';
        }
        var body = new URLSearchParams();
        body.set('action', 'hmdia_registration_account_preview');
        body.set('nonce', HMDIA_Registration_Admin.accountPreviewNonce);
        body.set('device', previewDeviceMode);
        body.set('settings', collectPreviewSettings());
        var accountDesignValues = savDesignValuesForSurface('account', 'account');
        if (accountDesignValues && Object.keys(accountDesignValues).length) body.set('design', JSON.stringify(accountDesignValues));
        fetch(HMDIA_Registration_Admin.ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: body.toString(),
          signal: previewRequestController ? previewRequestController.signal : undefined
        }).then(function (response) {
          return response.json();
        }).then(function (payload) {
          if (!payload || !payload.success || !payload.data || !payload.data.html) throw new Error('Preview unavailable');
          previewFrame.srcdoc = payload.data.html;
          if (previewModalOpen && previewModalFrame) previewModalFrame.srcdoc = payload.data.html;
        }).catch(function (error) {
          if (error && error.name === 'AbortError') return;
          if (previewLoading) {
            previewLoading.hidden = false;
            previewLoading.textContent = 'Preview could not be loaded.';
          }
        });
      }

      function scheduleRealAccountPreview() {
        if (!previewFrame) return;
        if (previewRequestTimer) window.clearTimeout(previewRequestTimer);
        previewRequestTimer = window.setTimeout(loadPreview, 180);
      }
      savScheduleAccountPreview = scheduleRealAccountPreview;

      // v2.0.14 — shared, dependency-free Lucide icon picker for Account navigation.
      var accountIconPopover = navigationBuilder ? navigationBuilder.querySelector('[data-sav-account-icon-popover]') : null;
      var activeAccountIconTrigger = null;

      function closeAccountIconPicker(restoreFocus) {
        if (!accountIconPopover) return;
        accountIconPopover.hidden = true;
        accountIconPopover.setAttribute('aria-hidden', 'true');
        if (activeAccountIconTrigger) {
          activeAccountIconTrigger.setAttribute('aria-expanded', 'false');
          if (restoreFocus && typeof activeAccountIconTrigger.focus === 'function') activeAccountIconTrigger.focus();
        }
        activeAccountIconTrigger = null;
      }

      function positionAccountIconPicker(trigger) {
        if (!accountIconPopover || !trigger || accountIconPopover.hidden) return;
        var rect = trigger.getBoundingClientRect();
        var width = Math.min(360, Math.max(280, accountIconPopover.offsetWidth || 336));
        var height = accountIconPopover.offsetHeight || 300;
        var left = Math.max(10, Math.min(window.innerWidth - width - 10, rect.left));
        var top = rect.bottom + 7;
        if (top + height > window.innerHeight - 10 && rect.top - height - 7 > 10) top = rect.top - height - 7;
        accountIconPopover.style.left = Math.round(left) + 'px';
        accountIconPopover.style.top = Math.max(10, Math.round(top)) + 'px';
      }

      function openAccountIconPicker(trigger) {
        if (!accountIconPopover || !trigger) return;
        if (activeAccountIconTrigger && activeAccountIconTrigger !== trigger) activeAccountIconTrigger.setAttribute('aria-expanded', 'false');
        activeAccountIconTrigger = trigger;
        var picker = trigger.closest('[data-sav-account-icon-picker]');
        var input = picker ? picker.querySelector('[data-sav-account-icon-value]') : null;
        var current = input ? String(input.value || '') : '';
        accountIconPopover.querySelectorAll('[data-sav-account-icon-option]').forEach(function (option) {
          var selected = option.getAttribute('data-sav-account-icon-name') === current;
          option.classList.toggle('is-selected', selected);
          option.setAttribute('aria-selected', selected ? 'true' : 'false');
        });
        accountIconPopover.hidden = false;
        accountIconPopover.setAttribute('aria-hidden', 'false');
        trigger.setAttribute('aria-expanded', 'true');
        positionAccountIconPicker(trigger);
        var selectedOption = accountIconPopover.querySelector('[data-sav-account-icon-option].is-selected') || accountIconPopover.querySelector('[data-sav-account-icon-option]');
        if (selectedOption) window.setTimeout(function () { selectedOption.focus(); }, 0);
      }

      if (navigationBuilder && accountIconPopover) {
        navigationBuilder.addEventListener('click', function (event) {
          var trigger = event.target.closest('[data-sav-account-icon-trigger]');
          if (trigger) {
            event.preventDefault();
            if (activeAccountIconTrigger === trigger && !accountIconPopover.hidden) closeAccountIconPicker(true);
            else openAccountIconPicker(trigger);
            return;
          }
          var close = event.target.closest('[data-sav-account-icon-close]');
          if (close) {
            event.preventDefault();
            closeAccountIconPicker(true);
            return;
          }
          var option = event.target.closest('[data-sav-account-icon-option]');
          if (!option || !activeAccountIconTrigger) return;
          event.preventDefault();
          var picker = activeAccountIconTrigger.closest('[data-sav-account-icon-picker]');
          var input = picker ? picker.querySelector('[data-sav-account-icon-value]') : null;
          var current = activeAccountIconTrigger.querySelector('[data-sav-account-icon-current]');
          var optionSvg = option.querySelector('[data-sav-account-icon-option-svg]');
          var iconName = option.getAttribute('data-sav-account-icon-name') || 'link';
          var iconLabel = option.getAttribute('title') || iconName;
          if (input) {
            input.value = iconName;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
          }
          if (current && optionSvg) current.innerHTML = optionSvg.innerHTML;
          var iconRow = activeAccountIconTrigger.closest('[data-sav-account-builder-row]');
          var summaryIcon = iconRow && iconRow.querySelector('.sav-account-row-summary-icon');
          if (summaryIcon && current && current.firstElementChild) {
            summaryIcon.replaceChildren(current.firstElementChild.cloneNode(true));
          }
          if (iconRow && iconRow.getAttribute('data-sav-account-kind') === 'logout' && optionSvg) {
            var logoutPreviewIcon = iconRow.querySelector('.sav-account-logout-preview svg');
            if (logoutPreviewIcon) logoutPreviewIcon.outerHTML = optionSvg.innerHTML;
          }
          activeAccountIconTrigger.setAttribute('title', 'Choose icon: ' + iconLabel);
          closeAccountIconPicker(true);
          scheduleRealAccountPreview();
        });
        document.addEventListener('click', function (event) {
          if (!activeAccountIconTrigger || accountIconPopover.hidden) return;
          if (event.target.closest('[data-sav-account-icon-popover]') || event.target.closest('[data-sav-account-icon-trigger]')) return;
          closeAccountIconPicker(false);
        });
        document.addEventListener('keydown', function (event) {
          if (event.key === 'Escape' && activeAccountIconTrigger && !accountIconPopover.hidden) closeAccountIconPicker(true);
        });
        window.addEventListener('resize', function () { closeAccountIconPicker(false); });
        window.addEventListener('scroll', function () { closeAccountIconPicker(false); }, true);
      }

      function sizeAccountPreviewModal() {
        if (!previewModal || !previewModalDialog) return;
        var isMobile = !!(window.matchMedia && window.matchMedia('(max-width: 782px)').matches);
        if (isMobile) {
          previewModal.style.setProperty('--sav-account-preview-modal-width', '100vw');
          return;
        }
        var adminWrap = document.querySelector('.sav-admin-wrap');
        var dashboardWidth = adminWrap ? adminWrap.getBoundingClientRect().width : window.innerWidth;
        previewModal.style.setProperty('--sav-account-preview-modal-width', Math.max(560, Math.round(dashboardWidth * 0.8)) + 'px');
      }

      function openAccountPreviewModal() {
        if (!previewModal || !previewModalFrame || !previewFrame) return;
        sizeAccountPreviewModal();
        previewModalFrame.srcdoc = previewFrame.srcdoc || '';
        previewModal.hidden = false;
        previewModal.setAttribute('aria-hidden', 'false');
        previewModalOpen = true;
        document.body.classList.add('sav-account-preview-modal-open');
        var closeButton = previewModal.querySelector('.sav-account-preview-modal-close');
        if (closeButton) window.setTimeout(function () { closeButton.focus(); }, 0);
      }

      function closeAccountPreviewModal() {
        if (!previewModal) return;
        previewModal.hidden = true;
        previewModal.setAttribute('aria-hidden', 'true');
        previewModalOpen = false;
        document.body.classList.remove('sav-account-preview-modal-open');
        if (previewExpandButton) previewExpandButton.focus();
      }

      function activatePreviewDevice(name) {
        if (name !== 'mobile') name = 'desktop';
        var changed = previewDeviceMode !== name;
        previewDeviceMode = name;
        previewDeviceButtons.forEach(function (button) {
          var active = button.getAttribute('data-sav-account-preview-device') === name;
          button.classList.toggle('active', active);
          button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        if (previewStage) previewStage.classList.toggle('is-mobile', name === 'mobile');
        if (previewFrame) savSyncPreviewCanvas(previewFrame);
        if (changed) scheduleRealAccountPreview();
        try { savWriteViewState('savAccountPreviewDevice', name); } catch (e) {}
      }

      if (previewFrame) {
        previewFrame.addEventListener('load', function () {
          restoreAccountPreviewTab(previewFrame);
          if (previewLoading) previewLoading.hidden = true;
        });
        window.addEventListener('message', function (event) {
          if (!previewFrame.contentWindow || event.source !== previewFrame.contentWindow || !event.data || event.data.type !== 'savAccountPreviewHeight') return;
          var height = Math.max(1, Math.min(100000, parseInt(event.data.height, 10) || 760));
          savSetPreviewFrameSize(previewFrame, height, event.data.nativeWidth);
          if (previewLoading) previewLoading.hidden = true;
        });
      }

      if (previewModalFrame) {
        previewModalFrame.addEventListener('load', function () { restoreAccountPreviewTab(previewModalFrame); });
      }
      document.addEventListener('load', function (event) {
        if (savExpandedPreview.sourceFrame === previewFrame && event.target === savExpandedPreview.frame) {
          restoreAccountPreviewTab(savExpandedPreview.frame);
        }
      }, true);

      previewDeviceButtons.forEach(function (button) {
        button.addEventListener('click', function () {
          activatePreviewDevice(button.getAttribute('data-sav-account-preview-device'));
        });
      });
      if (previewExpandButton && !previewExpandButton.hasAttribute('data-sav-preview-expand')) previewExpandButton.addEventListener('click', openAccountPreviewModal);
      previewModalCloseButtons.forEach(function (button) {
        button.addEventListener('click', closeAccountPreviewModal);
      });
      document.addEventListener('keydown', function (event) {
        if (previewModalOpen && event.key === 'Escape') closeAccountPreviewModal();
      });
      var mobileAccountAdmin = !!(window.matchMedia && window.matchMedia('(max-width: 782px)').matches);
      var storedDevice = 'desktop';
      try { storedDevice = savReadViewState('savAccountPreviewDevice') || 'desktop'; } catch (e) {}
      // On a mobile WordPress admin screen, always open Account Preview in the
      // mobile renderer first. The user can still switch back to Desktop.
      if (mobileAccountAdmin) storedDevice = 'mobile';
      activatePreviewDevice(storedDevice);

      window.addEventListener('resize', function () {
        if (previewModalOpen) sizeAccountPreviewModal();
      });

      function accountRowSibling(row, direction) {
        var sibling = row[direction];
        while (sibling && !sibling.matches('[data-sav-account-builder-row]')) sibling = sibling[direction];
        return sibling;
      }

      function moveBuilderRow(row, direction, container) {
        var adjacent = accountRowSibling(row, direction === 'up' ? 'previousElementSibling' : 'nextElementSibling');
        if (adjacent) container.insertBefore(row, direction === 'up' ? adjacent : adjacent.nextSibling);
      }

      function newAccountItemId(prefix) {
        var random = Math.random().toString(36).slice(2, 10);
        return String(prefix || 'item') + '_' + String(Date.now()).slice(-8) + random;
      }

      function reindexAccountNavigation() {
        if (!navigationRows) return;
        var navIndex = 0;
        var buttonIndex = 0;
        var rows = Array.prototype.slice.call(navigationRows.querySelectorAll('[data-sav-account-builder-row]'));
        rows.forEach(function (row) {
          var kind = row.getAttribute('data-sav-account-kind') || '';
          var itemId = row.querySelector('[data-sav-account-item-id]');
          var orderInput = row.querySelector('[data-sav-account-order-input]');
          var token = row.getAttribute('data-sav-account-order-token') || '';

          if (kind === 'nav') {
            var navId = itemId ? String(itemId.value || '') : '';
            if (!navId) {
              navId = newAccountItemId('nav');
              if (itemId) itemId.value = navId;
            }
            row.querySelectorAll('[name]').forEach(function (field) {
              field.name = field.name.replace(/sav\[account_custom_nav_items\]\[[^\]]+\]/, 'sav[account_custom_nav_items][' + navIndex + ']');
            });
            token = 'nav:' + navId;
            navIndex += 1;
          } else if (kind === 'button') {
            var buttonId = itemId ? String(itemId.value || '') : '';
            if (!buttonId) {
              buttonId = newAccountItemId('button');
              if (itemId) itemId.value = buttonId;
            }
            row.querySelectorAll('[name]').forEach(function (field) {
              field.name = field.name.replace(/sav\[account_custom_buttons\]\[[^\]]+\]/, 'sav[account_custom_buttons][' + buttonIndex + ']');
            });
            token = 'button:' + buttonId;
            buttonIndex += 1;
          }

          if (orderInput) orderInput.value = token;
          if (token) row.setAttribute('data-sav-account-order-token', token);
        });
        customIndex = navIndex;
        customButtonIndex = buttonIndex;
      }

      function finishAccountNavigationChange(focusHandle) {
        compactAccountRows(true);
        reindexAccountNavigation();
        scheduleRealAccountPreview();
        if (focusHandle && typeof focusHandle.focus === 'function') focusHandle.focus();
      }

      function compactAccountRows(openNew) {
        if (!navigationBuilder || !window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.accountRowText) return;
        var labels = HMDIA_Registration_Admin.accountRowText;
        navigationBuilder.querySelectorAll('[data-sav-account-builder-row]:not(.sav-account-compact-row, .sav-account-compact-separator)').forEach(function (row) {
          var kind = row.getAttribute('data-sav-account-kind');
          var handle = row.querySelector('.sav-account-nav-drag-handle');
          if (!handle) return;
          if (kind === 'separator') {
            row.classList.add('sav-account-compact-separator');
            return;
          }
          var iconField = row.querySelector('[data-sav-account-icon-field]');
          var label = row.querySelector('input[type="text"]:not([readonly])');
          if (!iconField || !label) return;
          var active = row.querySelector('.sav-account-builder-active');
          var remove = row.querySelector('[data-sav-account-row-remove]');
          var header = document.createElement('div');
          var icon = document.createElement('span');
          var title = document.createElement('strong');
          var actions = document.createElement('span');
          var edit = document.createElement('button');
          var editIcon = document.createElement('span');
          var panel = document.createElement('div');
          var sourceIcon = iconField.querySelector('[data-sav-account-icon-current] svg');
          var activeInput = active && active.querySelector('input[type="checkbox"]');
          header.className = 'sav-account-row-header';
          icon.className = 'sav-account-row-summary-icon';
          icon.setAttribute('aria-hidden', 'true');
          if (sourceIcon) icon.append(sourceIcon.cloneNode(true));
          title.className = 'sav-account-row-title';
          actions.className = 'sav-account-row-actions';
          panel.className = 'sav-account-row-editor';
          panel.id = newAccountItemId('account_editor');
          edit.type = 'button';
          edit.className = 'sav-account-row-edit';
          edit.setAttribute('aria-controls', panel.id);
          editIcon.setAttribute('aria-hidden', 'true');
          edit.append(editIcon);
          header.append(handle, icon, title, actions);
          if (active) {
            active.firstElementChild.classList.add('screen-reader-text');
            actions.append(active);
          }
          if (remove) actions.append(remove);
          actions.append(edit);
          Array.from(row.children).forEach(function (child) {
            if (child.matches('.sav-field, [data-sav-account-icon-field]')) panel.append(child);
          });
          row.classList.add('sav-account-compact-row');
          row.append(header, panel);

          function updateSummary() {
            var name = label.value.trim() || labels.untitled;
            var action = (panel.hidden ? labels.edit : labels.done).replace('%s', name);
            title.textContent = name;
            edit.setAttribute('aria-label', action);
            edit.title = action;
            if (activeInput) activeInput.setAttribute('aria-label', labels.active.replace('%s', name));
          }

          function showEditor(open) {
            panel.hidden = !open;
            row.classList.toggle('sav-account-row-open', open);
            edit.setAttribute('aria-expanded', String(open));
            editIcon.className = 'dashicons dashicons-' + (open ? 'yes-alt' : 'edit');
            updateSummary();
          }

          label.addEventListener('input', updateSummary);
          edit.addEventListener('click', function () { showEditor(panel.hidden); });
          showEditor(openNew && (kind === 'nav' || kind === 'button'));
        });
      }

      if (navigationRows) {
        var draggedAccountRow = null;
        var insertMenu = navigationBuilder.querySelector('[data-sav-account-insert-menu]');
        var separatorTemplate = navigationBuilder.querySelector('[data-sav-account-separator-template]');
        var providerActions = {
          nav: navigationBuilder.querySelector('[data-sav-account-custom-nav-add]'),
          button: navigationBuilder.querySelector('[data-sav-account-custom-button-add]')
        };

        if (insertMenu) {
          window.HMDIA_Registration_Builder_Inserter(navigationRows, insertMenu, {
            rows: '[data-sav-account-builder-row]',
            choiceUnavailable: function (type) {
              if (type === 'separator') {
                return navigationRows.querySelectorAll('[data-sav-account-kind="separator"]').length >= Number(insertMenu.dataset.separatorLimit)
                  ? insertMenu.dataset.separatorLimitMessage : '';
              }
              var action = providerActions[type];
              return !action || action.disabled ? insertMenu.dataset.addUnavailable : '';
            },
            insertChoice: function (type, before, trigger) {
              var row;
              if (type === 'separator') {
                row = separatorTemplate.content.firstElementChild.cloneNode(true);
                var token = 'separator:' + newAccountItemId('divider');
                row.setAttribute('data-sav-account-order-token', token);
                row.querySelector('[data-sav-account-order-input]').value = token;
              } else {
                // Keep the provider's creation, licensing, and row template hooks.
                var last = navigationRows.lastElementChild;
                providerActions[type].click();
                row = navigationRows.lastElementChild;
                if (row === last || !row || row.getAttribute('data-sav-account-kind') !== type) {
                  trigger.focus();
                  return;
                }
              }
              navigationRows.insertBefore(row, before);
              var focus = type === 'separator' ? row.querySelector('[data-sav-account-nav-drag-handle]') : row.querySelector('input[type="text"]');
              finishAccountNavigationChange(focus);
            }
          });
          Object.values(providerActions).forEach(function (action) {
            if (action) (action.closest('.sav-account-builder-pro-action') || action).hidden = true;
          });
        }

        navigationRows.addEventListener('dragstart', function (event) {
          var handle = event.target.closest('[data-sav-account-nav-drag-handle]');
          if (!handle) {
            event.preventDefault();
            return;
          }
          draggedAccountRow = handle.closest('[data-sav-account-builder-row]');
          if (!draggedAccountRow) return;
          draggedAccountRow.classList.add('is-dragging');
          if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move';
            try { event.dataTransfer.setData('text/plain', draggedAccountRow.getAttribute('data-sav-account-order-token') || 'sav-account-navigation'); } catch (e) {}
          }
        });

        navigationRows.addEventListener('dragover', function (event) {
          if (!draggedAccountRow) return;
          event.preventDefault();
          var target = event.target.closest('[data-sav-account-builder-row]');
          if (!target || target === draggedAccountRow) return;
          var rect = target.getBoundingClientRect();
          var before = event.clientY < rect.top + rect.height / 2;
          navigationRows.insertBefore(draggedAccountRow, before ? target : target.nextSibling);
        });

        function finishAccountDrag(event) {
          if (event && event.type === 'drop') event.preventDefault();
          if (!draggedAccountRow) return;
          draggedAccountRow.classList.remove('is-dragging');
          draggedAccountRow = null;
          finishAccountNavigationChange();
        }
        navigationRows.addEventListener('drop', finishAccountDrag);
        navigationRows.addEventListener('dragend', finishAccountDrag);

        navigationRows.addEventListener('keydown', function (event) {
          var handle = event.target.closest('[data-sav-account-nav-drag-handle]');
          if (!handle || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) return;
          var row = handle.closest('[data-sav-account-builder-row]');
          if (!row) return;
          event.preventDefault();
          moveBuilderRow(row, event.key === 'ArrowUp' ? 'up' : 'down', navigationRows);
          finishAccountNavigationChange(handle);
        });

        navigationRows.addEventListener('click', function (event) {
          var remove = event.target.closest('[data-sav-account-row-remove]');
          if (!remove) return;
          var row = remove.closest('[data-sav-account-builder-row]');
          var kind = row && row.getAttribute('data-sav-account-kind');
          if (['nav', 'button', 'separator'].indexOf(kind) === -1) return;
          var next = accountRowSibling(row, 'nextElementSibling');
          var focus = next && next.querySelector('[data-sav-account-nav-drag-handle]');
          row.remove();
          finishAccountNavigationChange(focus || navigationRows.querySelector('[data-hmdia-builder-insert="end"]'));
        });

        compactAccountRows(false);
        reindexAccountNavigation();
      }

      if (navigationBuilder && navigationRows) {
        document.dispatchEvent(new CustomEvent('hmdia:account-builder-ready', {detail: {
          builder: navigationBuilder, rows: navigationRows, refresh: finishAccountNavigationChange,
          newId: newAccountItemId,
          indexes: function () { return {nav: customIndex, button: customButtonIndex}; }
        }}));
      }

      function syncAccountWidthConstraints(convertValue) {
        var widthInput = accountDesigner.querySelector('input[name="sav[account_max_width]"]');
        var unitSelect = accountDesigner.querySelector('select[name="sav[account_max_width_unit]"]');
        if (!widthInput || !unitSelect) return;
        var percent = unitSelect.value === '%';
        widthInput.min = percent ? '20' : '560';
        widthInput.max = percent ? '100' : '1400';
        if (convertValue) {
          var currentWidth = parseInt(widthInput.value, 10) || 0;
          if (percent && currentWidth > 100) widthInput.value = '100';
          if (!percent && currentWidth < 560) widthInput.value = '980';
        }
        widthInput.setCustomValidity('');
      }

      syncAccountWidthConstraints(false);

      document.addEventListener('input', function (event) {
        var name = event.target && event.target.getAttribute ? event.target.getAttribute('name') : '';
        if (previewSettingAllowed(name)) scheduleRealAccountPreview();
      });
      document.addEventListener('change', function (event) {
        var target = event.target;
        var name = target && target.getAttribute ? target.getAttribute('name') : '';
        if (!previewSettingAllowed(name)) return;
        if (name === 'sav[account_allow_email_change]') {
          previewActiveTab = 'profile';
        } else if (name === 'sav[account_require_current_password]') {
          previewActiveTab = 'password';
        }
        if (name === 'sav[account_max_width_unit]') {
          syncAccountWidthConstraints(true);
        }
        if (name === 'sav[account_mobile_navigation]') activatePreviewDevice('mobile');
        if (name === 'sav[account_navigation_layout]') activatePreviewDevice('desktop');
        scheduleRealAccountPreview();
      });

      scheduleRealAccountPreview();
    }

    // Use one accessible, reusable dropdown presentation throughout the plugin
    // so selected options match the established HMDIA tab design instead of the
    // browser's inconsistent grey native menu.
    var savOpenAdminSelect = null;
    var savAdminSelectIndex = 0;

    function savAdminSelectMenu(root) {
      if (!root) return null;
      var trigger = root.querySelector('[data-sav-admin-select-trigger]');
      var menuId = trigger ? trigger.getAttribute('aria-controls') : '';
      return menuId ? document.getElementById(menuId) : root.querySelector('[data-sav-admin-select-menu]');
    }

    function savAdminSelectContains(root, target) {
      if (!root || !target) return false;
      var menu = savAdminSelectMenu(root);
      return root.contains(target) || !!(menu && menu.contains(target));
    }

    function savCloseAdminSelect(root, restoreFocus) {
      if (!root) return;
      var menu = savAdminSelectMenu(root);
      var trigger = root.querySelector('[data-sav-admin-select-trigger]');
      if (menu) {
        menu.hidden = true;
        menu.classList.remove('is-portaled');
        menu.style.removeProperty('position');
        menu.style.removeProperty('top');
        menu.style.removeProperty('right');
        menu.style.removeProperty('bottom');
        menu.style.removeProperty('left');
        menu.style.removeProperty('width');
        menu.style.removeProperty('max-height');
        if (menu.parentNode !== root) root.appendChild(menu);
      }
      if (trigger) {
        trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus) trigger.focus();
      }
      if (savOpenAdminSelect === root) savOpenAdminSelect = null;
    }

    function savCloseUserRoleSelect(scope) {
      if (savOpenAdminSelect && scope && scope.contains(savOpenAdminSelect) && savOpenAdminSelect.querySelector('[data-sav-user-role-select]')) {
        savCloseAdminSelect(savOpenAdminSelect, false);
      }
    }

    function savFieldTypeIconSvg(type) {
      if (type === 'tel') type = 'phone';
      var icons = {
        text: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="14" rx="2"></rect><path d="M8 9h8M8 13h5"></path></svg>',
        email: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5.5" width="17" height="13" rx="2"></rect><path d="m5 7 7 5 7-5"></path></svg>',
        date: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5.5" width="16" height="14" rx="2"></rect><path d="M8 3.5v4M16 3.5v4M4 9.5h16M8 13h3M13 13h3M8 16h3"></path></svg>',
        textarea: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2"></rect><path d="M7.5 9h9M7.5 12.5h9M7.5 16h6"></path></svg>',
        select: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="14" rx="2"></rect><path d="M7.5 10h6M16 9l2 2-2 2"></path></svg>',
        multiselect: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="4" height="4" rx="1"></rect><path d="m5 7 1 1 2-2M11 7h9"></path><rect x="4" y="13" width="4" height="4" rx="1"></rect><path d="m5 15 1 1 2-2M11 15h9"></path></svg>',
        checkbox: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="3"></rect><path d="m8 12 2.5 2.5L16.5 9"></path></svg>',
        radio: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8"></circle><circle cx="12" cy="12" r="3" class="sav-field-type-dot"></circle></svg>',
        phone: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4h3l1 4-2 1c1 3 3 5 6 6l1-2 4 1v3c0 2-2 3-4 3C9 19 5 15 4 8c0-2 1-4 3-4Z"></path></svg>',
        number: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4 7 20M17 4l-2 16M4 9h16M3 15h16"></path></svg>',
        url: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-2 2M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l2-2"></path></svg>',
        datetime: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15" rx="2"></rect><path d="M8 3v4M16 3v4M4 9h16M12 12v3l2 1"></path></svg>',
        country: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8"></circle><path d="M4 12h16M12 4c3 3 3 13 0 16M12 4c-3 3-3 13 0 16"></path></svg>',
        address: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s7-6 7-12a7 7 0 1 0-14 0c0 6 7 12 7 12Z"></path><circle cx="12" cy="9" r="2"></circle></svg>',
        file: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h7l4 4v14H7zM14 3v5h5M12 17V11M9 14l3-3 3 3"></path></svg>',
        hidden: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12s3-5 9-5 9 5 9 5-3 5-9 5-9-5-9-5ZM4 4l16 16"></path></svg>'
      };
      return icons[type] || icons.text;
    }

    function savSetFieldTypeLabel(container, type, text) {
      if (!container) return;
      container.textContent = '';
      var icon = document.createElement('span');
      icon.className = 'sav-field-type-icon';
      icon.setAttribute('aria-hidden', 'true');
      icon.innerHTML = savFieldTypeIconSvg(type);
      var label = document.createElement('span');
      label.className = 'sav-field-type-text';
      label.textContent = text;
      container.appendChild(icon);
      container.appendChild(label);
    }

    function savEnhanceAdminSelect(select) {
      if (!select || select.getAttribute('data-sav-select-enhanced') === '1') return;
      if (select.multiple || Number(select.getAttribute('size') || 0) > 1) return;
      if (select.hasAttribute('data-sav-primary-authentication') || select.hasAttribute('data-sav-registration-method') || select.hasAttribute('data-sav-registration-verification-method')) return;
      if (select.name === 'sav[primary_authentication]' || select.name === 'sav[registration_method]' || select.name === 'sav[registration_verification_method]') return;
      if (select.classList.contains('sav-auth-native-select') || select.classList.contains('sav-country-native-select')) return;
      if (select.getAttribute('data-sav-auth-select-enhanced') === '1' || select.hasAttribute('data-sav-native-select')) return;

      select.setAttribute('data-sav-select-enhanced', '1');
      select.classList.add('sav-admin-native-select');
      select.tabIndex = -1;
      select.setAttribute('aria-hidden', 'true');

      var root = document.createElement('div');
      root.className = 'sav-admin-select';
      var isUserRoleSelect = select.hasAttribute('data-sav-user-role-select');
      if (isUserRoleSelect) root.classList.add('sav-user-role-select');
      var modalOwner = isUserRoleSelect ? select.closest('[data-hmdia-user-create],[data-sav-user-modal]') : null;
      var isFieldTypeSelect = select.hasAttribute('data-sav-field-type-select');
      var selectName = String(select.getAttribute('name') || '');
      var isCountrySelect = select.hasAttribute('data-sav-country-searchable') || select.hasAttribute('data-sav-contact-field-country');
      var isFieldSearch = select.hasAttribute('data-sav-searchable');
      var isPageSelect = select.hasAttribute('data-sav-page-searchable')
        || select.hasAttribute('data-sav-auth-page-select')
        || /_page_ids?(?:\]|\[|$)/i.test(selectName);
      var isSearchableSelect = isPageSelect || isCountrySelect || isFieldSearch;
      var hasSeparateSearch = isCountrySelect || isFieldSearch;
      if (isFieldTypeSelect) root.classList.add('sav-field-type-select');
      if (isPageSelect) root.classList.add('sav-page-search-select');
      if (isCountrySelect) root.classList.add('sav-country-search-select');
      root.setAttribute('data-sav-admin-select', '');
      select.parentNode.insertBefore(root, select);
      root.appendChild(select);

      var trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'sav-admin-select-trigger';
      trigger.setAttribute('data-sav-admin-select-trigger', '');
      trigger.setAttribute('aria-haspopup', 'listbox');
      trigger.setAttribute('aria-expanded', 'false');
      trigger.innerHTML = '<span data-sav-admin-select-label></span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>';

      var menu = document.createElement('div');
      var menuId = 'sav-admin-select-menu-' + (++savAdminSelectIndex);
      menu.className = 'sav-admin-select-menu';
      if (isUserRoleSelect) menu.classList.add('sav-user-role-menu');
      if (isFieldTypeSelect) menu.classList.add('sav-field-type-menu');
      if (isSearchableSelect) menu.classList.add('sav-page-search-menu');
      if (isCountrySelect) menu.classList.add('sav-country-search-menu');
      menu.id = menuId;
      menu.setAttribute('data-sav-admin-select-menu', '');
      if (!hasSeparateSearch) menu.setAttribute('role', 'listbox');
      trigger.setAttribute('aria-controls', menuId);
      if (isUserRoleSelect) {
        trigger.id = menuId + '-trigger';
        trigger.setAttribute('role', 'combobox');
        trigger.setAttribute('aria-owns', menuId);
        var visibleRoleLabel = select.closest('label');
        if (visibleRoleLabel) visibleRoleLabel.htmlFor = trigger.id;
      }
      menu.hidden = true;
      root.appendChild(trigger);
      root.appendChild(menu);

      var accessibleLabel = select.getAttribute('aria-label') || '';
      if (!accessibleLabel) {
        var field = select.closest('.sav-field');
        var fieldLabel = field ? field.querySelector('.sav-option-label-line > span:first-child') : null;
        if (!fieldLabel && field && field.firstElementChild && field.firstElementChild.tagName === 'SPAN') fieldLabel = field.firstElementChild;
        if (!fieldLabel && isUserRoleSelect) {
          var roleLabel = select.closest('label');
          fieldLabel = roleLabel ? roleLabel.querySelector('span') : null;
        }
        accessibleLabel = fieldLabel ? String(fieldLabel.textContent || '').trim() : '';
      }

      function sync() {
        var activeSearch = isSearchableSelect && !menu.hidden ? menu.querySelector('[data-sav-admin-page-search]') : null;
        var searchValue = activeSearch ? activeSearch.value : '';
        menu.innerHTML = '';

        var optionsHost = menu;
        var searchInput = null;
        var emptyMessage = null;
        if (isSearchableSelect) {
          var searchWrap = document.createElement('div');
          searchWrap.className = 'sav-admin-select-search-wrap';
          var searchControl = document.createElement('label');
          searchControl.className = 'sav-admin-select-search';
          searchControl.innerHTML = '<span class="dashicons dashicons-search" aria-hidden="true"></span>';
          searchInput = document.createElement('input');
          searchInput.type = 'search';
          searchInput.setAttribute('data-sav-admin-page-search', '');
          searchInput.setAttribute('autocomplete', 'off');
          searchInput.setAttribute('spellcheck', 'false');
          var searchPlaceholder = hasSeparateSearch ? select.getAttribute('data-sav-search-placeholder') : 'Search pages';
          searchPlaceholder = searchPlaceholder || 'Search';
          searchInput.setAttribute('placeholder', searchPlaceholder);
          searchInput.setAttribute('aria-label', hasSeparateSearch ? searchPlaceholder : (accessibleLabel ? 'Search ' + accessibleLabel : 'Search pages'));
          searchInput.value = searchValue;
          searchControl.appendChild(searchInput);
          searchWrap.appendChild(searchControl);
          menu.appendChild(searchWrap);

          optionsHost = document.createElement('div');
          optionsHost.className = 'sav-admin-select-options';
          optionsHost.setAttribute('data-sav-admin-select-options', '');
          if (hasSeparateSearch) {
            optionsHost.setAttribute('role', 'listbox');
            optionsHost.setAttribute('aria-label', accessibleLabel);
          }
          menu.appendChild(optionsHost);

          emptyMessage = document.createElement('div');
          emptyMessage.className = 'sav-admin-select-empty';
          emptyMessage.setAttribute('data-sav-admin-select-empty', '');
          emptyMessage.textContent = hasSeparateSearch ? (select.getAttribute('data-sav-search-empty') || '') : 'No pages found.';
          emptyMessage.hidden = true;
          menu.appendChild(emptyMessage);
        }

        Array.prototype.forEach.call(select.options || [], function (option) {
          var choice = document.createElement('button');
          var proFeature = option.getAttribute('data-sav-pro-feature') || '';
          var proLocked = !!proFeature && !!option.disabled;
          choice.type = 'button';
          choice.className = 'sav-admin-select-option';
          choice.setAttribute('role', 'option');
          if (hasSeparateSearch) choice.tabIndex = -1;
          choice.setAttribute('data-value', option.value);
          if (isSearchableSelect) {
            choice.setAttribute('data-sav-admin-page-option', '');
            choice.setAttribute('data-search', String((option.textContent || option.value) + ' ' + option.value).toLowerCase());
          }
          if (isFieldTypeSelect) {
            choice.classList.add('sav-field-type-option');
            savSetFieldTypeLabel(choice, option.value, option.textContent || option.value);
          } else {
            choice.textContent = option.textContent || option.value;
          }
          if (proLocked) {
            choice.classList.add('is-pro-locked');
            choice.setAttribute('aria-disabled', 'true');
            var proBadge = document.createElement('span');
            proBadge.className = 'sav-pro-badge sav-admin-select-pro-badge';
            proBadge.setAttribute('data-sav-pro-feature', proFeature);
            proBadge.setAttribute('aria-hidden', 'true');
            proBadge.textContent = 'PRO';
            choice.appendChild(proBadge);
          } else {
            choice.disabled = !!option.disabled;
          }
          var selected = option.value === select.value;
          choice.classList.toggle('is-selected', selected);
          choice.setAttribute('aria-selected', selected ? 'true' : 'false');
          choice.addEventListener('click', function () {
            if (proLocked) {
              savOpenProPopover(choice, proFeature);
              return;
            }
            if (choice.disabled) return;
            select.value = option.value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            savCloseAdminSelect(root, true);
          });
          optionsHost.appendChild(choice);
        });

        function filterPageChoices() {
          if (!isSearchableSelect || !searchInput) return;
          var query = String(searchInput.value || '').toLowerCase().trim();
          var visible = 0;
          Array.prototype.forEach.call(optionsHost.querySelectorAll('[data-sav-admin-page-option]'), function (choice) {
            var matches = !query || String(choice.getAttribute('data-search') || '').indexOf(query) !== -1;
            choice.hidden = !matches;
            if (matches) visible += 1;
          });
          if (emptyMessage) emptyMessage.hidden = visible !== 0;
          if (savOpenAdminSelect === root && typeof root._savPositionAdminSelect === 'function') root._savPositionAdminSelect();
        }
        if (searchInput) {
          searchInput.addEventListener('input', filterPageChoices);
          searchInput.addEventListener('keydown', function (event) {
            if (isFieldSearch && event.key === 'Enter') event.preventDefault();
            if (event.key === 'ArrowDown') {
              var firstVisible = optionsHost.querySelector('.sav-admin-select-option:not([hidden]):not(:disabled)');
              if (firstVisible) {
                event.preventDefault();
                event.stopPropagation();
                firstVisible.focus();
              }
            }
          });
          filterPageChoices();
        }
        var selectedOption = select.options && select.selectedIndex >= 0 ? select.options[select.selectedIndex] : null;
        var label = trigger.querySelector('[data-sav-admin-select-label]');
        var selectedText = selectedOption ? String(selectedOption.textContent || '').trim() : '';
        if (label) {
          if (isFieldTypeSelect && selectedOption) savSetFieldTypeLabel(label, selectedOption.value, selectedText);
          else label.textContent = selectedText;
          var selectedProFeature = selectedOption ? (selectedOption.getAttribute('data-sav-pro-feature') || '') : '';
          if (selectedProFeature && selectedOption.disabled) {
            var selectedProBadge = document.createElement('span');
            selectedProBadge.className = 'sav-pro-badge sav-admin-select-pro-badge';
            selectedProBadge.setAttribute('data-sav-pro-feature', selectedProFeature);
            selectedProBadge.setAttribute('aria-hidden', 'true');
            selectedProBadge.textContent = 'PRO';
            label.appendChild(selectedProBadge);
          }
        }
        trigger.setAttribute('aria-label', accessibleLabel ? accessibleLabel + ': ' + selectedText : selectedText);
        trigger.disabled = !!select.disabled;
        root.classList.toggle('is-disabled', !!select.disabled);
        if (isUserRoleSelect) {
          trigger.setAttribute('aria-required', select.required ? 'true' : 'false');
          if (select.hasAttribute('aria-invalid')) trigger.setAttribute('aria-invalid', select.getAttribute('aria-invalid'));
          else trigger.removeAttribute('aria-invalid');
          if (select.disabled && !menu.hidden) savCloseAdminSelect(root, false);
        }
      }

      function positionMenu() {
        if (menu.hidden || !document.body) return;
        if (!document.documentElement.contains(root)) {
          savCloseAdminSelect(root, false);
          return;
        }

        var rect = trigger.getBoundingClientRect();
        var viewportWidth = window.innerWidth || document.documentElement.clientWidth || 0;
        var viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        var viewportPadding = 8;
        var menuGap = 5;
        var maximumHeight = isFieldTypeSelect ? 232 : (isSearchableSelect ? 360 : 286);
        var availableWidth = Math.max(1, viewportWidth - (viewportPadding * 2));
        // v1.9.372 — the Registration custom-field Type chooser is intentionally
        // fixed at 350px on every viewport; other enhanced selects remain fluid.
        var menuWidth = isFieldTypeSelect ? 350 : Math.min(Math.max(rect.width, Math.min(180, availableWidth)), availableWidth);
        var menuLeft = Math.max(viewportPadding, Math.min(rect.left, viewportWidth - menuWidth - viewportPadding));

        var portalHost = modalOwner || document.body;
        if (menu.parentNode !== portalHost) portalHost.appendChild(menu);
        menu.classList.add('is-portaled');
        menu.style.position = 'fixed';
        menu.style.top = 'auto';
        menu.style.right = 'auto';
        menu.style.bottom = 'auto';
        menu.style.left = menuLeft + 'px';
        menu.style.width = menuWidth + 'px';
        menu.style.maxHeight = maximumHeight + 'px';

        var desiredHeight = Math.min(menu.scrollHeight, maximumHeight);
        var spaceBelow = Math.max(0, viewportHeight - rect.bottom - menuGap - viewportPadding);
        var spaceAbove = Math.max(0, rect.top - menuGap - viewportPadding);
        var openAbove = spaceBelow < Math.min(desiredHeight, 160) && spaceAbove > spaceBelow;
        var availableHeight = Math.max(72, Math.min(maximumHeight, openAbove ? spaceAbove : spaceBelow));
        menu.style.maxHeight = availableHeight + 'px';

        if (openAbove) {
          menu.style.bottom = Math.max(viewportPadding, viewportHeight - rect.top + menuGap) + 'px';
        } else {
          menu.style.top = Math.min(rect.bottom + menuGap, Math.max(viewportPadding, viewportHeight - availableHeight - viewportPadding)) + 'px';
        }
      }

      function open(focusSelected) {
        if (trigger.disabled) return;
        if (savOpenAdminSelect && savOpenAdminSelect !== root) savCloseAdminSelect(savOpenAdminSelect, false);
        sync();
        menu.hidden = false;
        positionMenu();
        trigger.setAttribute('aria-expanded', 'true');
        savOpenAdminSelect = root;
        menu.style.direction = window.getComputedStyle(trigger).direction;
        if (focusSelected || hasSeparateSearch) {
          var pageSearch = isSearchableSelect ? menu.querySelector('[data-sav-admin-page-search]') : null;
          var selectedChoice = menu.querySelector('.is-selected:not(:disabled)') || menu.querySelector('.sav-admin-select-option:not(:disabled)');
          if (pageSearch) pageSearch.focus();
          else if (selectedChoice) selectedChoice.focus();
        }
      }

      trigger.addEventListener('click', function (event) {
        if (isUserRoleSelect) event.preventDefault();
        if (menu.hidden) open(false);
        else savCloseAdminSelect(root, false);
      });
      trigger.addEventListener('keydown', function (event) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp' || event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          open(true);
        } else if (event.key === 'Escape' && !menu.hidden) {
          event.preventDefault();
          savCloseAdminSelect(root, false);
        }
      });
      menu.addEventListener('keydown', function (event) {
        if (isUserRoleSelect && event.key === 'Tab' && modalOwner) {
          event.preventDefault();
          savCloseAdminSelect(root, true);
          var controls = Array.prototype.filter.call(modalOwner.querySelectorAll('button,input,select,textarea,a[href],[tabindex]'), function (control) {
            return !control.disabled && control.tabIndex >= 0 && !control.hidden && control.getClientRects().length;
          });
          var triggerIndex = controls.indexOf(trigger);
          if (triggerIndex >= 0 && controls.length) controls[(triggerIndex + (event.shiftKey ? controls.length - 1 : 1)) % controls.length].focus();
          return;
        }
        if (hasSeparateSearch && event.key === 'Tab') {
          savCloseAdminSelect(root, true);
          return;
        }
        var choices = Array.prototype.slice.call(menu.querySelectorAll('.sav-admin-select-option:not(:disabled)')).filter(function (choice) { return !choice.hidden; });
        var index = choices.indexOf(document.activeElement);
        if (event.key === 'Escape') {
          event.preventDefault();
          savCloseAdminSelect(root, true);
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
          if (event.target.tagName === 'INPUT' && event.key === 'ArrowUp') return;
          event.preventDefault();
          if (!choices.length) return;
          index = event.key === 'ArrowDown' ? Math.min(choices.length - 1, index + 1) : Math.max(0, index < 0 ? 0 : index - 1);
          choices[index].focus();
        } else if ((event.key === 'Home' || event.key === 'End') && event.target.tagName !== 'INPUT') {
          event.preventDefault();
          if (choices.length) choices[event.key === 'Home' ? 0 : choices.length - 1].focus();
        }
      });
      function closeAfterFocusLeaves() {
        window.setTimeout(function () {
          if (!savAdminSelectContains(root, document.activeElement)) savCloseAdminSelect(root, false);
        }, 0);
      }
      root.addEventListener('focusout', closeAfterFocusLeaves);
      menu.addEventListener('focusout', closeAfterFocusLeaves);
      select.addEventListener('change', sync);
      if (isUserRoleSelect) {
        select._savAdminSelectTrigger = trigger;
        select.addEventListener('invalid', function (event) {
          event.preventDefault();
          select.setAttribute('aria-invalid', 'true');
          trigger.setAttribute('aria-invalid', 'true');
          trigger.focus();
        });
        select.addEventListener('change', function () {
          select.removeAttribute('aria-invalid');
          trigger.removeAttribute('aria-invalid');
        });
        if (select.form) select.form.addEventListener('reset', function () { window.setTimeout(sync, 0); });
      }
      if (typeof MutationObserver !== 'undefined') {
        new MutationObserver(sync).observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: isUserRoleSelect ? ['disabled', 'selected', 'aria-invalid'] : ['disabled', 'selected'] });
      }
      root._savPositionAdminSelect = positionMenu;
      sync();
    }

    function savInitializeAdminSelects(scope) {
      if (!scope) return;
      if (scope === document) {
        document.querySelectorAll('.sav-admin-wrap select,[data-hmdia-user-create] select[data-sav-user-role-select]').forEach(savEnhanceAdminSelect);
        return;
      }
      if (!scope.matches) return;
      if (scope.matches('[data-sav-user-modal-body]')) {
        scope.querySelectorAll('select[data-sav-user-role-select]').forEach(savEnhanceAdminSelect);
        return;
      }
      if (!(scope.matches('.sav-admin-wrap') || scope.closest('.sav-admin-wrap'))) return;
      if (scope.matches('select')) savEnhanceAdminSelect(scope);
      if (scope.querySelectorAll) scope.querySelectorAll('select').forEach(savEnhanceAdminSelect);
    }


    // Temporary Access — Pro-only passwordless links for recipients without an account.
    var tempAccessOwner = document.getElementById('sav-temp-access-form-owner');
    var tempAccessForm = document.querySelector('[data-sav-temp-access-form]');
    var tempAccessSubmit = tempAccessForm ? tempAccessForm.querySelector('[data-sav-temp-access-submit]') : null;
    var tempDuration = tempAccessForm ? tempAccessForm.querySelector('[data-sav-temp-duration]') : null;
    var tempCustomHours = tempAccessForm ? tempAccessForm.querySelector('[data-sav-temp-custom-hours]') : null;
    var tempRedirectTarget = tempAccessForm ? tempAccessForm.querySelector('[data-sav-temp-redirect-target]') : null;
    var tempCustomRedirect = tempAccessForm ? tempAccessForm.querySelector('[data-sav-temp-custom-redirect]') : null;
    var tempRole = tempAccessForm ? tempAccessForm.querySelector('[name="role"]') : null;
    var tempAdminConfirm = tempAccessForm ? tempAccessForm.querySelector('[data-sav-temp-admin-confirm]') : null;
    var tempAdminWarning = tempAccessForm ? tempAccessForm.querySelector('[data-sav-temp-admin-warning]') : null;
    var tempResult = document.querySelector('[data-sav-temp-access-result]');
    var tempResultMessage = tempResult ? tempResult.querySelector('[data-sav-temp-access-message]') : null;
    var tempResultLink = tempResult ? tempResult.querySelector('[data-sav-temp-access-link]') : null;
    var tempLinkContent = tempResult ? tempResult.querySelector('[data-sav-temp-access-link-content]') : null;
    var tempCopy = tempResult ? tempResult.querySelector('[data-sav-temp-access-copy]') : null;

    function setTempAccessResultLink(link) {
      var value = link || '';
      if (tempResultLink) tempResultLink.value = value;
      if (tempLinkContent) tempLinkContent.hidden = !value;
    }

    function syncTempAccessFields() {
      var customDuration = !!(tempDuration && tempDuration.value === 'custom');
      var customRedirect = !!(tempRedirectTarget && tempRedirectTarget.value === 'custom');
      var administratorRole = !!(tempRole && tempRole.value === 'administrator');

      if (tempCustomHours) {
        tempCustomHours.hidden = !customDuration;
        var customHoursInput = tempCustomHours.querySelector('[name="custom_hours"]');
        if (customHoursInput) customHoursInput.required = customDuration;
      }
      if (tempCustomRedirect) {
        tempCustomRedirect.hidden = !customRedirect;
        var customRedirectInput = tempCustomRedirect.querySelector('[name="custom_redirect"]');
        if (customRedirectInput) customRedirectInput.required = customRedirect;
      }
      if (tempAdminWarning) tempAdminWarning.hidden = !administratorRole;
      if (tempAdminConfirm) {
        tempAdminConfirm.hidden = !administratorRole;
        var adminPasswordInput = tempAdminConfirm.querySelector('[name="confirm_password"]');
        if (adminPasswordInput) adminPasswordInput.required = administratorRole;
      }
    }
    if (tempDuration) tempDuration.addEventListener('change', syncTempAccessFields);
    if (tempRedirectTarget) tempRedirectTarget.addEventListener('change', syncTempAccessFields);
    if (tempRole) tempRole.addEventListener('change', syncTempAccessFields);
    syncTempAccessFields();

    function savTempAccessRequest(action, data) {
      if (!window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || !HMDIA_Registration_Admin.temporaryAccessNonce) {
        return Promise.reject(new Error('Temporary Access is unavailable. Refresh the page and try again.'));
      }
      var body = data instanceof FormData ? data : new FormData();
      body.set('action', action);
      body.set('nonce', HMDIA_Registration_Admin.temporaryAccessNonce);
      return fetch(HMDIA_Registration_Admin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
        .then(function (response) { return response.json().catch(function () { return null; }); })
        .then(function (payload) {
          if (!payload || !payload.success) {
            var message = payload && payload.data && payload.data.message ? payload.data.message : 'The temporary access request could not be completed.';
            var error = new Error(message);
            if (payload && payload.data && payload.data.link) error.link = payload.data.link;
            throw error;
          }
          return payload.data || {};
        });
    }

    function savTempAccessFormData() {
      var data = new FormData();
      if (!tempAccessForm) return data;
      tempAccessForm.querySelectorAll('input[name], select[name], textarea[name]').forEach(function (field) {
        if (field.disabled) return;
        if ((field.type === 'checkbox' || field.type === 'radio') && !field.checked) return;
        data.append(field.name, field.value || '');
      });
      return data;
    }

    if (tempAccessOwner) {
      tempAccessOwner.addEventListener('submit', function (event) {
        event.preventDefault();
        if (tempAccessSubmit && !tempAccessSubmit.disabled) tempAccessSubmit.click();
      });
    }

    if (tempAccessForm && tempAccessSubmit) {
      tempAccessSubmit.addEventListener('click', function () {
        var submit = tempAccessSubmit;
        if (submit.disabled) return;
        var email = tempAccessForm.querySelector('[name="email"]');
        if (email && typeof email.reportValidity === 'function' && !email.reportValidity()) return;
        var requiredFields = tempAccessForm.querySelectorAll('input[required], select[required], textarea[required]');
        for (var i = 0; i < requiredFields.length; i++) {
          if (requiredFields[i].closest('[hidden]')) continue;
          if (typeof requiredFields[i].reportValidity === 'function' && !requiredFields[i].reportValidity()) return;
        }
        var original = submit.innerHTML;
        submit.disabled = true;
        submit.textContent = 'Generating…';
        var data = savTempAccessFormData();
        savTempAccessRequest('sav_temp_access_create', data).then(function (result) {
          if (tempResult) tempResult.hidden = false;
          if (tempResultMessage) tempResultMessage.textContent = result.message || 'Temporary access created.';
          setTempAccessResultLink(result.link || '');
          var password = tempAccessForm.querySelector('[name="confirm_password"]');
          if (password) password.value = '';
        }).catch(function (error) {
          if (tempResult) tempResult.hidden = false;
          if (tempResultMessage) tempResultMessage.textContent = error.message || 'The temporary access link could not be created.';
          setTempAccessResultLink(error.link || '');
        }).finally(function () {
          submit.disabled = false;
          submit.innerHTML = original;
        });
      });
    }

    if (tempCopy && tempResultLink) {
      tempCopy.addEventListener('click', function () {
        var value = tempResultLink.value || '';
        if (!value) return;
        function copied() {
          var label = tempCopy.querySelector('span:last-child');
          if (!label) return;
          var old = label.textContent;
          label.textContent = 'Copied';
          window.setTimeout(function () { label.textContent = old; }, 1200);
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(value).then(copied).catch(function () {
            tempResultLink.select();
            document.execCommand('copy');
            copied();
          });
        } else {
          tempResultLink.select();
          document.execCommand('copy');
          copied();
        }
      });
    }

    document.querySelectorAll('[data-sav-temp-action][data-sav-temp-id]').forEach(function (button) {
      button.addEventListener('click', function () {
        var action = button.getAttribute('data-sav-temp-action') || '';
        var id = button.getAttribute('data-sav-temp-id') || '';
        if (!action || !id || button.disabled) return;
        if (action === 'revoke' && !window.confirm('Revoke this temporary access and sign out its temporary user?')) return;
        if (action === 'delete' && !window.confirm('Delete this temporary access record? Any temporary user created by it will also be removed.')) return;
        var data = new FormData();
        data.set('id', id);
        button.disabled = true;
        savTempAccessRequest('sav_temp_access_' + action, data).then(function (result) {
          if (action === 'resend' && result.link && tempResult) {
            tempResult.hidden = false;
            if (tempResultMessage) tempResultMessage.textContent = result.message || 'A new link was emailed.';
            setTempAccessResultLink(result.link);
          }
          if (action !== 'resend') window.location.reload();
          else button.disabled = false;
        }).catch(function (error) {
          if (action === 'resend' && error.link && tempResult) {
            tempResult.hidden = false;
            if (tempResultMessage) tempResultMessage.textContent = error.message || 'A new link was created but could not be emailed.';
            setTempAccessResultLink(error.link);
          } else {
            window.alert(error.message || 'The temporary access request could not be completed.');
          }
          button.disabled = false;
        });
      });
    });

    // Reusable role picker. Keep saved values as normal hidden inputs while
    // presenting a compact add/remove UI for each independent policy.
    document.querySelectorAll('[data-sav-role-picker]').forEach(function (picker) {
      var select = picker.querySelector('[data-sav-role-picker-select]');
      var add = picker.querySelector('[data-sav-role-picker-add]');
      var selected = picker.querySelector('[data-sav-role-picker-selected]');
      var empty = picker.querySelector('[data-sav-role-picker-empty]');
      var inputName = picker.getAttribute('data-sav-role-picker-name') || '';
      if (!select || !add || !selected || !inputName) return;

      function roleExists(value) {
        return !!selected.querySelector('[data-sav-role-chip="' + String(value).replace(/"/g, '\\"') + '"]');
      }
      function refreshRolePicker() {
        Array.prototype.forEach.call(select.options || [], function (option) {
          if (!option.value) return;
          option.disabled = roleExists(option.value);
        });
        if (empty) empty.hidden = selected.querySelectorAll('[data-sav-role-chip]').length > 0;
        select.dispatchEvent(new Event('change', { bubbles: true }));
      }
      function addRole() {
        var value = select.value || '';
        if (!value || roleExists(value)) return;
        var option = select.options[select.selectedIndex];
        var label = option ? String(option.textContent || value).trim() : value;
        var chip = document.createElement('span');
        chip.className = 'sav-role-chip';
        chip.setAttribute('data-sav-role-chip', value);
        var chipLabel = document.createElement('span');
        var remove = document.createElement('button');
        var input = document.createElement('input');
        chipLabel.textContent = label;
        remove.type = 'button';
        remove.textContent = '×';
        remove.setAttribute('data-sav-role-remove', '');
        remove.setAttribute('aria-label', 'Remove ' + label);
        input.type = 'hidden';
        input.name = inputName;
        input.value = value;
        chip.appendChild(chipLabel);
        chip.appendChild(remove);
        chip.appendChild(input);
        selected.appendChild(chip);
        select.value = '';
        select.dispatchEvent(new Event('change', { bubbles: true }));
        refreshRolePicker();
      }
      add.addEventListener('click', addRole);
      select.addEventListener('change', function () {
        add.disabled = !select.value || roleExists(select.value);
      });
      selected.addEventListener('click', function (event) {
        var remove = event.target.closest('[data-sav-role-remove]');
        if (!remove) return;
        var chip = remove.closest('[data-sav-role-chip]');
        if (chip) chip.remove();
        refreshRolePicker();
      });
      refreshRolePicker();
      add.disabled = !select.value;
    });

    // Additional protected pages may be open to every signed-in user or only
    // selected roles. Reveal the role picker only for the latter policy.
    var protectedPageAccessMode = document.querySelector('select[name="sav[protected_page_access_mode]"]');
    var protectedPageRoleSettings = document.querySelector('[data-sav-access-role-settings]');
    function refreshProtectedPageAccessMode() {
      if (protectedPageRoleSettings) {
        protectedPageRoleSettings.hidden = !protectedPageAccessMode || protectedPageAccessMode.value !== 'roles';
      }
    }
    if (protectedPageAccessMode) protectedPageAccessMode.addEventListener('change', refreshProtectedPageAccessMode);
    refreshProtectedPageAccessMode();

    // Popup settings use the same sidebar/content/preview template as the
    // other Form designers. Runtime popup and authentication behavior remain
    // on their existing hooks and settings keys.
    var popupSettingsDesigner = document.querySelector('[data-sav-popup-settings-designer]');
    if (popupSettingsDesigner) {
      var popupSettingsTabs = popupSettingsDesigner.querySelectorAll('[data-sav-popup-settings-tab]');
      var popupSettingsPanels = popupSettingsDesigner.querySelectorAll('[data-sav-popup-settings-panel]');
      var popupSettingsTitle = popupSettingsDesigner.querySelector('[data-sav-popup-settings-title]');
      function activatePopupSettingsPanel(name) {
        var popupEnabled = document.querySelector('[name="sav[woo_popup_enabled]"]');
        if (name !== 'general' && !(popupEnabled && popupEnabled.checked)) name = 'general';
        if (!popupSettingsDesigner.querySelector('[data-sav-popup-settings-panel="' + name + '"]')) name = 'general';
        popupSettingsTabs.forEach(function (button) {
          var active = button.getAttribute('data-sav-popup-settings-tab') === name;
          button.classList.toggle('active', active);
          button.setAttribute('aria-selected', active ? 'true' : 'false');
          if (active && popupSettingsTitle) {
            var label = button.querySelector('span:last-child');
            popupSettingsTitle.textContent = label ? label.textContent : 'General';
          }
        });
        popupSettingsPanels.forEach(function (panel) {
          var active = panel.getAttribute('data-sav-popup-settings-panel') === name;
          panel.classList.toggle('active', active);
          panel.hidden = !active;
        });
        try { savWriteViewState('savPopupSettingsSection', name); } catch (e) {}
      }
      popupSettingsTabs.forEach(function (button) {
        button.addEventListener('click', function () { activatePopupSettingsPanel(button.getAttribute('data-sav-popup-settings-tab')); });
      });
      var storedPopupSettingsSection = 'general';
      try { storedPopupSettingsSection = savReadViewState('savPopupSettingsSection') || 'general'; } catch (e) {}
      activatePopupSettingsPanel(storedPopupSettingsSection);
    }

    // Contact Form is a separate, non-authentication designer. It shares the
    // main Forms template while keeping its settings and field builder isolated.
    var contactDesigner = document.querySelector('[data-sav-contact-designer]');
    var contactMultiPreviewId = 0;
    if (contactDesigner) {
      var contactFieldText = (window.HMDIA_Registration_Admin || {}).contactFieldText || {};
      var contactTabs = contactDesigner.querySelectorAll('[data-sav-contact-settings-tab]');
      var contactPanels = contactDesigner.querySelectorAll('[data-sav-contact-settings-panel]');
      var contactTitle = contactDesigner.querySelector('[data-sav-contact-settings-title]');
      var contactEnabled = contactDesigner.querySelector('[name="hmdia_contact[enabled]"]');
      function contactPanelNeedsEnabledForm(name) {
        return name === 'fields' || name === 'webhooks';
      }
      function activateContactPanel(name) {
        if (contactPanelNeedsEnabledForm(name) && !(contactEnabled && contactEnabled.checked)) {
          name = 'general';
          if (history.replaceState && window.location.hash === '#forms-contact-webhooks') {
            history.replaceState(null, '', '#forms');
          }
        }
        if (!Array.prototype.some.call(contactPanels, function (panel) {
          return panel.getAttribute('data-sav-contact-settings-panel') === name;
        })) name = 'general';
        contactDesigner.setAttribute('data-active-settings-section', name);
        contactTabs.forEach(function (button) {
          var active = button.getAttribute('data-sav-contact-settings-tab') === name;
          button.classList.toggle('active', active);
          button.setAttribute('aria-selected', active ? 'true' : 'false');
          if (active && contactTitle) {
            var label = button.querySelector('span:last-child');
            contactTitle.textContent = label ? label.textContent : 'General';
          }
        });
        contactPanels.forEach(function (panel) {
          var active = panel.getAttribute('data-sav-contact-settings-panel') === name;
          panel.classList.toggle('active', active);
          panel.hidden = !active;
        });
        savWriteViewState('savFormDesignerSection_contact', name);
      }
      function syncContactOptions() {
        var enabled = !!(contactEnabled && contactEnabled.checked);
        contactDesigner.classList.toggle('is-contact-disabled', !enabled);
        contactDesigner.querySelectorAll('[data-sav-contact-enabled-only]').forEach(function (element) {
          element.hidden = !enabled;
        });
        contactTabs.forEach(function (button) {
          var needsEnabledForm = contactPanelNeedsEnabledForm(button.getAttribute('data-sav-contact-settings-tab'));
          button.hidden = !enabled && needsEnabledForm;
          button.disabled = !enabled && needsEnabledForm;
        });
        var active = contactDesigner.getAttribute('data-active-settings-section');
        if (!enabled && contactPanelNeedsEnabledForm(active)) activateContactPanel(active);
      }
      contactTabs.forEach(function (button) {
        button.addEventListener('click', function () {
          var panelName = button.getAttribute('data-sav-contact-settings-tab');
          activateContactPanel(panelName);
          if (history.replaceState && (panelName === 'webhooks' || window.location.hash === '#forms-contact-webhooks')) {
            history.replaceState(null, '', panelName === 'webhooks' ? '#forms-contact-webhooks' : '#forms');
          }
        });
      });
      if (contactEnabled) contactEnabled.addEventListener('change', syncContactOptions);
      syncContactOptions();
      activateContactPanel(requestedContactWebhooks ? 'webhooks' : (savReadViewState('savFormDesignerSection_contact') || 'general'));

      var contactBuilder = contactDesigner.querySelector('[data-sav-contact-builder]');
      var contactList = contactBuilder ? contactBuilder.querySelector('[data-sav-contact-builder-list]') : null;
      var contactTemplate = contactBuilder ? contactBuilder.querySelector('[data-sav-contact-field-template]') : null;
      var contactLayoutTemplate = contactBuilder ? contactBuilder.querySelector('[data-sav-contact-layout-template]') : null;
      var contactMenu = contactBuilder ? contactBuilder.querySelector('[data-hmdia-builder-menu]') : null;
      var contactListSelector = '[data-sav-contact-builder-list],[data-sav-contact-group-list]';
      var contactItemSelector = '[data-sav-contact-field-row],[data-sav-contact-layout-row]';
      var contactDragged = null;
      var contactDraggedType = '';

      function contactRows() {
        return contactList ? Array.prototype.slice.call(contactList.querySelectorAll('[data-sav-contact-field-row]')) : [];
      }

      function contactLayouts() {
        return contactList ? Array.prototype.slice.call(contactList.querySelectorAll('[data-sav-contact-layout-row]')) : [];
      }

      function contactDirectRow(container) {
        if (!container) return null;
        return Array.prototype.find.call(container.children || [], function (child) {
          return child && child.hasAttribute && child.hasAttribute('data-sav-contact-field-row');
        }) || null;
      }

      function contactItems(container) {
        return container ? Array.from(container.children).filter(function (child) { return child.matches(contactItemSelector); }) : [];
      }

      function contactSlots(layout) {
        return layout.querySelectorAll(':scope > .ui-registration-layout-slots > [data-sav-contact-layout-slot]');
      }

      function contactDesignControl(name) {
        return Array.prototype.find.call(contactDesigner.querySelectorAll('[name="hmdia_contact[' + name + ']"]'), function (control) {
          return !control.closest('[data-sav-contact-legacy-appearance]');
        }) || null;
      }

      function syncContactWidthConstraints(convertValue) {
        var widthInput = contactDesignControl('max_width');
        var unitSelect = contactDesignControl('max_width_unit');
        if (!widthInput || !unitSelect) return;
        var percent = unitSelect.value === '%';
        widthInput.min = percent ? '20' : '320';
        widthInput.max = percent ? '100' : '1200';
        if (convertValue) {
          var currentWidth = parseInt(widthInput.value, 10) || 0;
          if (percent && currentWidth > 100) widthInput.value = '100';
          if (!percent && currentWidth < 320) widthInput.value = '620';
        }
        widthInput.setCustomValidity('');
      }

      function refreshContactLayoutSlots() {
        contactLayouts().forEach(function (layout) {
          contactSlots(layout).forEach(function (slot) {
            slot.classList.toggle('is-empty', !contactDirectRow(slot));
          });
        });
        contactRows().forEach(function (row) {
          var slot = row.parentElement;
          var column = slot.getAttribute('data-sav-contact-layout-slot');
          var container = slot.closest(contactListSelector);
          var group = container && container.closest('[data-sav-contact-group-row]');
          row.querySelector('[data-sav-contact-field-layout]').value = column ? slot.closest('[data-sav-contact-layout-row]').getAttribute('data-layout-id') : '';
          row.querySelector('[data-sav-contact-field-column]').value = column || '0';
          row.querySelector('[data-sav-contact-parent-group]').value = group ? group.getAttribute('data-sav-contact-stable-key') : '';
        });
      }

      function renumberContactRows() {
        refreshContactLayoutSlots();
        contactRows().forEach(function (row, index) {
          row.querySelectorAll(':scope > [name], :scope > [data-sav-contact-row-body] [name]').forEach(function (control) {
            var name = control.getAttribute('name') || '';
            control.setAttribute('name', name.replace(/hmdia_contact\[fields\]\[[^\]]+\]/, 'hmdia_contact[fields][' + index + ']'));
          });
        });
      }

      savPrepareContactFieldsForSave = function () {
        renumberContactRows();
        contactRows().forEach(function (row) {
          var stableKey = row.getAttribute('data-sav-contact-stable-key') || '';
          var keyInput = row.querySelector('[data-sav-contact-field-key]');
          if (keyInput && /^[a-z0-9_-]+$/.test(stableKey) && !/^\d+(?:_\d+)?$/.test(stableKey)) keyInput.value = stableKey;
          var separatorColor = row.querySelector(':scope > [data-sav-contact-row-body] [data-sav-contact-separator-color]');
          if (separatorColor) separatorColor.value = savNormalizeHex(separatorColor.value) || '';
        });
      };

      function contactAddressPartVisible(row, part) {
        var control = row.querySelector('[data-sav-contact-address-part="' + part + '"]');
        return !control || control.checked;
      }

      function refreshContactRow(row) {
        if (!row) return;
        var label = row.querySelector('[data-sav-contact-field-label]');
        var summary = row.querySelector('[data-sav-contact-field-summary]');
        if (row.hasAttribute('data-sav-contact-presentation-row')) {
          if (label && summary) summary.textContent = label.value.trim() || label.dataset.defaultLabel || '';
          return;
        }
        var type = row.querySelector('[data-sav-contact-field-type]');
        var badge = row.querySelector('[data-sav-contact-field-badge]');
        var options = row.querySelector('[data-sav-contact-options]');
        var optionsLayout = row.querySelector('[data-sav-contact-options-layout]');
        var countryDefault = row.querySelector('[data-sav-contact-country-default]');
        var addressParts = row.querySelector('[data-sav-contact-address-parts]');
        var addressCountryDefault = row.querySelector('[data-sav-contact-address-country-default]');
        var defaultValue = row.querySelector('[data-sav-contact-default-value]');
        var placeholder = row.querySelector('[data-sav-contact-placeholder]');
        var requiredSetting = row.querySelector('.sav-contact-required-toggle');
        var required = row.querySelector('[data-sav-contact-field-required]');
        var requiredPill = row.querySelector('[data-sav-contact-required-pill]');
        if (summary) summary.textContent = label && String(label.value || '').trim() ? label.value : 'New field';
        if (badge && type) savSetFieldTypeLabel(badge, type.value, type.options[type.selectedIndex] ? type.options[type.selectedIndex].text : 'Text');
        if (options) options.hidden = !type || ['select', 'multiselect', 'radio', 'checkbox'].indexOf(type.value) === -1;
        if (optionsLayout) optionsLayout.hidden = !type || ['checkbox', 'radio'].indexOf(type.value) === -1;
        if (countryDefault) countryDefault.hidden = !type || ['tel', 'country'].indexOf(type.value) === -1;
        if (addressParts) addressParts.hidden = !type || type.value !== 'address';
        if (addressCountryDefault) addressCountryDefault.hidden = !type || type.value !== 'address' || !contactAddressPartVisible(row, 'country');
        if (defaultValue) defaultValue.hidden = !type || type.value !== 'hidden';
        var numberSettings = row.querySelector('[data-sav-contact-number-settings]');
        if (numberSettings) {
          numberSettings.hidden = !type || type.value !== 'number';
          numberSettings.querySelectorAll('[data-sav-contact-number-rule]').forEach(function (input) { input.disabled = numberSettings.hidden; });
        }
        if (window.HMDIAFieldUploads) window.HMDIAFieldUploads.sync(row);
        var textareaSettings = row.querySelector('[data-sav-contact-textarea-settings]');
        if (textareaSettings) {
          textareaSettings.hidden = !type || type.value !== 'textarea';
          textareaSettings.querySelector('[data-sav-contact-textarea-rows]').disabled = textareaSettings.hidden;
        }
        if (placeholder) placeholder.hidden = type && ['hidden', 'address', 'file'].indexOf(type.value) !== -1;
        if (requiredSetting) requiredSetting.hidden = type && type.value === 'hidden';
        if (type && type.value === 'hidden' && required) required.checked = false;
        if (requiredPill) requiredPill.hidden = !(required && required.checked);
        var tableEditor = row.querySelector('[data-sav-contact-table-editor]');
        if (tableEditor) {
          var isTable = type && type.value === 'table';
          tableEditor.hidden = !isTable;
          tableEditor.querySelector('[data-sav-contact-table-columns]').disabled = !isTable;
          tableEditor.querySelector('[data-sav-contact-table-row-mode]').disabled = !isTable;
          tableEditor.querySelector('[data-sav-contact-table-rows]').disabled = !isTable;
          if (isTable) window.HMDIA_Contact_Table.bindEditor(tableEditor);
        }
      }

      function bindContactRow(row) {
        if (!row || row.getAttribute('data-sav-contact-bound') === '1') return;
        row.setAttribute('data-sav-contact-bound', '1');
        if (!row.hasAttribute('data-sav-contact-presentation-row')) {
          window.HMDIA_Registration_Field_Keys.bind(row, {
            label: '[data-sav-contact-field-label]',
            identity: '[data-sav-contact-field-key]',
            rows: contactRows
          });
        }
        var toggle = row.querySelector('[data-sav-contact-row-toggle]');
        var toggleIcon = toggle && toggle.querySelector('.dashicons');
        var body = row.querySelector('[data-sav-contact-row-body]');
        var remove = row.querySelector(':scope > header [data-sav-contact-row-remove], :scope > header [data-sav-contact-group-ungroup]');
        var contentEditor = body && body.querySelector('[data-sav-contact-content-editor]');
        if (contentEditor && typeof document.execCommand === 'function') window.HMDIA_Registration_FormContent.bind(contentEditor);
        var typeControl = row.querySelector('[data-sav-contact-field-type]');
        var previousType = typeControl ? typeControl.value : '';
        if (toggle && body) toggle.addEventListener('click', function () {
          var open = body.hidden;
          body.hidden = !open;
          row.classList.toggle('is-open', open);
          toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
          if (toggleIcon) {
            toggleIcon.classList.toggle('dashicons-edit', !open);
            toggleIcon.classList.toggle('dashicons-yes-alt', open);
          }
        });
        if (remove) remove.addEventListener('click', function () {
          if (remove.disabled) return;
          var groupList = row.querySelector(':scope > [data-sav-contact-group-list]');
          if (groupList) {
            var container = row.parentElement.closest(contactListSelector);
            var anchor = row.parentElement === container ? row : row.closest('[data-sav-contact-layout-row]').nextSibling;
            var contents = contactItems(groupList);
            contents.forEach(function (item) { container.insertBefore(item, anchor); });
            var focus = contents[0] && contents[0].querySelector('[data-sav-contact-field-drag-handle],[data-sav-contact-layout-drag-handle]');
            if (!focus) focus = container.querySelector(':scope > .hmdia-builder-insert-gap.is-end button');
            if (focus) focus.focus({ preventScroll: true });
          }
          row.remove();
          renumberContactRows();
          refreshContactPreview();
        });
        row.addEventListener('input', function (event) {
          if (event.target.closest('[data-sav-contact-field-row]') !== row) return;
          refreshContactRow(row);
          refreshContactPreview();
        });
        row.addEventListener('change', function (event) {
          if (event.target.closest('[data-sav-contact-field-row]') !== row) return;
          if (typeControl && event.target === typeControl) {
            var optionsControl = row.querySelector('[data-sav-contact-options] textarea');
            if (typeControl.value === 'checkbox' && previousType !== 'checkbox' && optionsControl && !optionsControl.value.trim()) {
              var choiceText = window.HMDIA_Registration_Admin || {};
              optionsControl.value = (choiceText.choiceOptionOne || 'Option 1') + '\n' + (choiceText.choiceOptionTwo || 'Option 2');
            }
            previousType = typeControl.value;
          }
          refreshContactRow(row);
          refreshContactPreview();
        });
        refreshContactRow(row);
      }

      function contactAtLimit(group) {
        var count = contactRows().filter(function (row) { return row.hasAttribute('data-sav-contact-group-row') === group; }).length;
        return count >= Number(group ? contactList.dataset.groupLimit : contactList.dataset.fieldLimit);
      }

      function addContactField(before, container, template) {
        template = template || contactTemplate;
        if (!template || !container || contactAtLimit(template.dataset.savContactPresentationTemplate === 'group')) return;
        var index = contactRows().length;
        var key = 'contact_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 8);
        var holder = document.createElement('div');
        holder.innerHTML = String(template.innerHTML || '').replace(/__INDEX__/g, String(index)).replace(/__KEY__/g, key);
        var row = holder.firstElementChild;
        if (!row) return;
        if (!row.hasAttribute('data-sav-contact-presentation-row')) row.setAttribute('data-hmdia-field-key-new', '');
        container.insertBefore(row, before);
        savInitializeAdminSelects(row);
        savInitializeColorControls(row);
        bindContactRow(row);
        renumberContactRows();
        var toggle = row.querySelector('[data-sav-contact-row-toggle]');
        if (toggle) toggle.click();
        var control = row.querySelector('[data-sav-contact-field-label],[data-sav-contact-spacer-height],[data-sav-contact-separator-thickness],[data-sav-contact-content-visual]:not([hidden]) [data-sav-contact-content-surface],[data-sav-contact-content-source]:not([hidden]) [data-sav-contact-html-content]') || toggle || row.querySelector('[data-sav-contact-field-drag-handle]');
        if (control) control.focus();
        refreshContactPreview();
        return row;
      }

      function addContactLayout(before, container) {
        if (!contactLayoutTemplate || !container || contactLayouts().length >= 20) return;
        var id = 'layout_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 6);
        var holder = document.createElement('div');
        holder.innerHTML = String(contactLayoutTemplate.innerHTML || '').replace(/__LAYOUT_ID__/g, id);
        var layout = holder.firstElementChild;
        if (!layout) return;
        container.insertBefore(layout, before);
        renumberContactRows();
        refreshContactPreview();
        var handle = layout.querySelector('[data-sav-contact-layout-drag-handle]');
        if (handle) handle.focus();
      }

      if (contactList && contactMenu) {
        window.HMDIA_Registration_Builder_Inserter(contactList, contactMenu, {
          rows: contactItemSelector,
          containers: '[data-sav-contact-group-list]',
          fieldLimit: function () { return contactAtLimit(false) ? contactMenu.dataset.fieldLimit : ''; },
          groupLimit: function (choice) { return contactAtLimit(true) ? choice.dataset.groupLimit : ''; },
          layoutLimit: function () { return contactLayouts().length >= 20 ? contactMenu.dataset.layoutLimit : ''; },
          addField: addContactField,
          addContent: function (type, before, container) {
            var template = Array.from(contactBuilder.querySelectorAll('[data-sav-contact-presentation-template]')).find(function (entry) {
              return entry.getAttribute('data-sav-contact-presentation-template') === type;
            });
            if (template) return addContactField(before, container, template);
          },
          addLayout: addContactLayout
        });
      }

      function contactItemFor(node, container) {
        while (node && node.parentElement !== container) node = node.parentElement;
        return node && node.matches(contactItemSelector) ? node : null;
      }

      function contactMoveAllowed(item, container) {
        var flow = contactDesigner.querySelector('[data-hmdia-pro-flow-editor="contact"]');
        return !flow || !flow.hmdiaProFlowEditor || flow.hmdiaProFlowEditor.allowsMove(item, container);
      }

      function removeContactLayout(layout) {
        if (!layout || !layout.parentElement.matches(contactListSelector)) return;
        var container = layout.parentElement;
        contactSlots(layout).forEach(function (slot) {
          var row = contactDirectRow(slot);
          if (row) container.insertBefore(row, layout);
        });
        layout.remove();
        renumberContactRows();
        refreshContactPreview();
      }

      function clearContactDropTargets() {
        if (!contactList) return;
        contactList.querySelectorAll('[data-sav-contact-layout-slot].is-drop-target,[data-sav-contact-group-list].is-drop-target').forEach(function (slot) {
          slot.classList.remove('is-drop-target');
        });
      }

      function finishContactDrag() {
        if (!contactDragged) return;
        contactDragged.classList.remove('is-dragging');
        contactDragged = null;
        contactDraggedType = '';
        clearContactDropTargets();
        renumberContactRows();
        refreshContactPreview();
      }

      if (contactList) {
        contactRows().forEach(bindContactRow);
        contactList.addEventListener('click', function (event) {
          var removeLayout = event.target.closest('[data-sav-contact-layout-remove]');
          if (removeLayout) removeContactLayout(removeLayout.closest('[data-sav-contact-layout-row]'));
        });
        contactList.addEventListener('dragstart', function (event) {
          var layoutHandle = event.target.closest('[data-sav-contact-layout-drag-handle]');
          var fieldHandle = event.target.closest('[data-sav-contact-field-drag-handle]');
          if (layoutHandle) {
            contactDragged = layoutHandle.closest('[data-sav-contact-layout-row]');
            contactDraggedType = 'layout';
          } else if (fieldHandle) {
            contactDragged = fieldHandle.closest('[data-sav-contact-field-row]');
            contactDraggedType = 'field';
          } else {
            return;
          }
          if (!contactDragged) return;
          contactDragged.classList.add('is-dragging');
          if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move';
            try { event.dataTransfer.setData('text/plain', contactDraggedType === 'layout' ? 'hmdia-contact-layout' : 'hmdia-contact-field'); } catch (e) {}
          }
        });
        contactList.addEventListener('dragover', function (event) {
          if (!contactDragged) return;
          clearContactDropTargets();
          var container = event.target.closest(contactListSelector);
          if (!container || contactDragged.contains(container) || !contactMoveAllowed(contactDragged, container)) return;
          event.preventDefault();
          if (contactDraggedType === 'field') {
            var slot = event.target.closest('[data-sav-contact-layout-slot]');
            if (slot && slot.closest(contactListSelector) === container && !contactDragged.contains(slot)) {
              var existing = contactDirectRow(slot);
              if (!existing || existing === contactDragged) {
                slot.appendChild(contactDragged);
                refreshContactLayoutSlots();
                slot.classList.add('is-drop-target');
                return;
              }
            }
          }
          var target = contactItemFor(event.target, container);
          if (!target || target === contactDragged) {
            if (!target && !event.target.closest('[data-hmdia-pro-flow-break]')) {
              var last = contactItems(container).pop();
              if (last !== contactDragged) container.insertBefore(contactDragged, last ? last.nextSibling : container.firstChild);
              if (container !== contactList) container.classList.add('is-drop-target');
              refreshContactLayoutSlots();
            }
            return;
          }
          if (contactDraggedType === 'field' && contactDragged.parentElement.hasAttribute('data-sav-contact-layout-slot')) {
            var ownLayout = contactDragged.closest('[data-sav-contact-layout-row]');
            if (ownLayout && target === ownLayout) return;
          }
          var rect = target.getBoundingClientRect();
          container.insertBefore(contactDragged, event.clientY < rect.top + rect.height / 2 ? target : target.nextSibling);
          refreshContactLayoutSlots();
        });
        contactList.addEventListener('drop', function (event) {
          if (!contactDragged) return;
          event.preventDefault();
          finishContactDrag();
        });
        contactList.addEventListener('dragend', finishContactDrag);
        renumberContactRows();
      }

      var contactPreview = contactDesigner.querySelector('[data-sav-contact-preview]');
      var contactPreviewDevices = contactDesigner.querySelectorAll('[data-sav-contact-preview-device]');
      contactPreviewDevices.forEach(function (button) {
        button.addEventListener('click', function () {
          contactPreview.classList.toggle('is-mobile', button.getAttribute('data-sav-contact-preview-device') === 'mobile');
          contactPreviewDevices.forEach(function (control) {
            var active = control === button;
            control.classList.toggle('active', active);
            control.setAttribute('aria-pressed', String(active));
          });
        });
      });

      function buildContactPresentationPreview(row, type, key, label) {
        var element = document.createElement('div');
        element.className = 'ui-contact-layout-item ui-contact-layout-' + type;
        element.setAttribute('data-contact-preview-field', key);
        if (type === 'separator') {
          var rule = element.appendChild(document.createElement('hr'));
          rule.setAttribute('aria-hidden', 'true');
          var thickness = row.querySelector('[data-sav-contact-separator-thickness]').valueAsNumber;
          var color = savNormalizeHex(row.querySelector('[data-sav-contact-separator-color]').value);
          if (Number.isFinite(thickness)) rule.style.setProperty('height', Math.max(1, Math.min(40, Math.trunc(thickness))) + 'px', 'important');
          if (color) rule.style.setProperty('background-color', color, 'important');
        } else if (type === 'spacer') {
          var input = row.querySelector('[data-sav-contact-spacer-height]');
          var height = input.value === '' ? 40 : Math.max(0, Math.min(600, Math.trunc(input.valueAsNumber)));
          element.style.height = height + 'px';
          element.setAttribute('aria-hidden', 'true');
        } else if (type === 'heading') {
          var level = row.querySelector('[data-sav-contact-heading-level]').value;
          var title = element.appendChild(document.createElement(/^h[2-6]$/.test(level) ? level : 'h2'));
          title.textContent = label.trim() || row.querySelector('[data-sav-contact-field-badge]').textContent.trim();
        } else if (type === 'html') {
          window.HMDIA_Registration_FormContent.append(element, row.querySelector('[data-sav-contact-html-content]').value);
        }
        return element;
      }

      function refreshContactPreview() {
        var preview = contactDesigner.querySelector('[data-sav-contact-preview]');
        if (!preview) return;
        var titleInput = contactDesigner.querySelector('[data-sav-contact-preview-input="title"]');
        var subtitleInput = contactDesigner.querySelector('[data-sav-contact-preview-input="subtitle"]');
        var buttonInput = contactDesigner.querySelector('[data-sav-contact-preview-input="button"]');
        var title = preview.querySelector('[data-contact-preview-title]');
        var subtitle = preview.querySelector('[data-contact-preview-subtitle]');
        var button = preview.querySelector('[data-contact-preview-button]');
        if (title && titleInput) title.textContent = titleInput.value || '';
        if (subtitle && subtitleInput) subtitle.textContent = subtitleInput.value || '';
        if (button && buttonInput) button.textContent = buttonInput.value || '';

        var fieldsTarget = preview.querySelector('[data-contact-preview-fields]');
        if (fieldsTarget && contactList) {
          fieldsTarget.innerHTML = '';
          function buildContactCountryPreview(row, labelId, placeholder, useDefault, required, address) {
            var countryControl = row.querySelector(address ? '[data-sav-contact-address-country]' : '[data-sav-contact-field-country]');
            var selected = useDefault && countryControl ? countryControl.value : '';
            var listId = 'hmdia-contact-preview-countries-' + (++contactMultiPreviewId);
            var root = document.createElement('div');
            root.className = 'ui-enhanced-select ui-contact-enhanced-select is-country is-ready';
            root.setAttribute('data-ui-enhanced-select', ''); root.setAttribute('data-multiple', '0'); root.setAttribute('data-placeholder', placeholder || contactFieldText.selectCountry || 'Select a country');
            var native = document.createElement('select');
            native.className = 'ui-enhanced-select-native'; native.disabled = true; native.required = required;
            native.setAttribute('data-ui-enhanced-native', ''); native.setAttribute('data-sav-native-select', '');
            native.setAttribute('aria-labelledby', labelId); native.appendChild(document.createElement('option'));
            var trigger = document.createElement('button');
            trigger.type = 'button'; trigger.disabled = true; trigger.className = 'ui-enhanced-select-trigger';
            trigger.setAttribute('data-ui-enhanced-trigger', ''); trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('role', 'combobox'); trigger.setAttribute('aria-expanded', 'false'); trigger.setAttribute('aria-controls', listId); trigger.setAttribute('aria-labelledby', labelId + ' ' + listId + '-value');
            var summary = document.createElement('span'); summary.className = 'ui-enhanced-select-value is-placeholder';
            summary.id = listId + '-value'; summary.setAttribute('data-ui-enhanced-value', ''); summary.textContent = placeholder || contactFieldText.selectCountry || 'Select a country';
            var arrow = document.createElement('span'); arrow.className = 'ui-enhanced-select-chevron'; arrow.setAttribute('aria-hidden', 'true');
            trigger.appendChild(summary); trigger.appendChild(arrow);
            var menu = document.createElement('div'); menu.className = 'ui-enhanced-select-menu'; menu.hidden = true; menu.setAttribute('data-ui-enhanced-menu', '');
            var searchLabel = document.createElement('label'); searchLabel.className = 'ui-enhanced-select-search';
            var search = document.createElement('input'); search.type = 'search'; search.disabled = true; search.placeholder = contactFieldText.searchCountry || 'Search country';
            search.setAttribute('aria-label', contactFieldText.searchCountry || 'Search country'); search.setAttribute('data-ui-enhanced-search', ''); searchLabel.appendChild(search); menu.appendChild(searchLabel);
            var options = document.createElement('div'); options.className = 'ui-enhanced-select-options'; options.id = listId;
            options.setAttribute('role', 'listbox'); options.setAttribute('aria-labelledby', labelId); options.setAttribute('data-ui-enhanced-options', '');
            Array.prototype.forEach.call(countryControl ? countryControl.options : [], function (source) {
              if (!source.value) return;
              var countryName = source.getAttribute('data-country-name') || source.textContent;
              var option = document.createElement('option'); option.value = source.value; option.textContent = countryName; option.selected = selected === source.value; native.appendChild(option);
              var button = document.createElement('button'); button.type = 'button'; button.disabled = true; button.className = 'ui-enhanced-select-option';
              button.setAttribute('role', 'option'); button.setAttribute('aria-selected', selected === source.value ? 'true' : 'false'); button.setAttribute('data-ui-enhanced-option', '');
              button.setAttribute('data-value', source.value); button.setAttribute('data-label', countryName); button.setAttribute('data-search', (countryName + ' ' + source.value).toLowerCase());
              var flag = document.createElement('span'); flag.className = 'ui-enhanced-select-flag'; flag.setAttribute('aria-hidden', 'true'); flag.textContent = source.getAttribute('data-country-flag') || '';
              var text = document.createElement('span'); text.className = 'ui-enhanced-select-option-label'; text.textContent = countryName; button.appendChild(flag); button.appendChild(text); options.appendChild(button);
              if (selected === source.value) { button.classList.add('is-selected'); summary.classList.remove('is-placeholder'); summary.textContent = ''; summary.appendChild(flag.cloneNode(true)); summary.appendChild(document.createTextNode(' ' + countryName)); }
            });
            menu.appendChild(options); root.appendChild(native); root.appendChild(trigger); root.appendChild(menu); return root;
          }
          function buildContactPreviewField(row) {
            var rules = window.HMDIAFieldRulesPreview(row);
            var field = buildContactPreviewControl(row, rules);
            var control = row.querySelector(':scope > [data-sav-contact-row-body] [data-hmdia-field-description]');
            var description = control ? control.value.trim() : '';
            if (description && field.nodeType === 1 && field.tagName !== 'INPUT') {
              var text = document.createElement('small');
              text.className = 'hmdia-field-description';
              text.textContent = description;
              if (field.classList.contains('ui-contact-layout-spacer')) {
                field.style.minHeight = field.style.height;
                field.style.height = '';
                field.removeAttribute('aria-hidden');
              }
              if (field.classList.contains('ui-contact-group')) field.prepend(text);
              else field.appendChild(text);
            }
            if (rules && field.nodeType === 1) {
              var fragment = document.createDocumentFragment();
              var marker = document.createElement('span');
              marker.hidden = true;
              marker.setAttribute('data-hmdia-rules', JSON.stringify(rules));
              fragment.appendChild(marker);
              fragment.appendChild(field);
              return fragment;
            }
            return field;
          }

          function buildContactPreviewControl(row, rules) {
            var keyControl = row.querySelector('[data-sav-contact-field-key]');
            var typeControl = row.querySelector('[data-sav-contact-field-type]');
            var labelControl = row.querySelector('[data-sav-contact-field-label]');
            var placeholderControl = row.querySelector('[name$="[placeholder]"]');
            var requiredControl = row.querySelector('[data-sav-contact-field-required]');
            var optionsLayoutControl = row.querySelector('[data-sav-contact-field-options-layout]');
            var key = keyControl ? keyControl.value : '';
            var type = typeControl ? typeControl.value : 'text';
            var fieldLabel = labelControl ? labelControl.value : 'Field';
            var placeholder = placeholderControl ? placeholderControl.value : '';
            var required = type !== 'hidden' && !!(requiredControl && requiredControl.checked);
            if (type === 'group') {
              var groupPreview = document.createElement('div');
              groupPreview.className = 'ui-contact-group';
              groupPreview.setAttribute('data-contact-preview-field', key);
              appendContactPreviewItems(row.querySelector(':scope > [data-sav-contact-group-list]'), groupPreview);
              return groupPreview;
            }
            if (row.hasAttribute('data-sav-contact-presentation-row')) {
              return buildContactPresentationPreview(row, type, key, fieldLabel);
            }
            if (type === 'table') {
              return window.HMDIA_Contact_Table.preview(row.querySelector('[data-sav-contact-table-editor]'), key, fieldLabel, placeholder, required);
            }
            if (type === 'address' && !['line1', 'line2', 'city', 'state', 'postal', 'country'].some(function (part) { return contactAddressPartVisible(row, part); })) return document.createDocumentFragment();
            if (type === 'hidden') {
              var hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.disabled = true;
              var defaultValue = row.querySelector('[data-sav-contact-field-default-value]'); hidden.value = defaultValue ? defaultValue.value : '';
              hidden.setAttribute('data-contact-preview-field', key); return hidden;
            }
            var choiceValues = row.querySelector('[name$="[options]"]');
            var choices = String(choiceValues ? choiceValues.value : '').split(/\r\n|\r|\n/).map(function (value) { return value.trim(); }).filter(function (value) { return value !== ''; });
            var checkboxGroup = type === 'checkbox' && choices.length > 0;
            var choiceGroup = type === 'radio' || type === 'multiselect' || type === 'select' || type === 'country' || type === 'address' || checkboxGroup;
            var label = document.createElement(choiceGroup ? 'fieldset' : (type === 'file' ? 'div' : 'label'));
            label.className = 'ui-contact-field ui-contact-field-' + type;
            label.setAttribute('data-contact-preview-field', key);
            if (type === 'checkbox' || type === 'radio') label.setAttribute('data-ui-options-layout', optionsLayoutControl && optionsLayoutControl.value === 'horizontal' ? 'horizontal' : 'vertical');
            if (checkboxGroup) {
              label.setAttribute('data-ui-checkbox-group', '');
              if (required) label.setAttribute('data-ui-checkbox-group-required', '');
            }
            var labelText = document.createElement(choiceGroup ? 'legend' : 'span');
            labelText.textContent = fieldLabel || 'Field';
            if (required) {
              var marker = document.createElement('i');
              marker.setAttribute('aria-hidden', 'true');
              marker.textContent = '*';
              labelText.appendChild(marker);
            }
            label.appendChild(labelText);
            var control;
            if (type === 'country' || type === 'address') {
              labelText.id = 'hmdia-contact-preview-location-' + (++contactMultiPreviewId);
              if (type === 'country') label.appendChild(buildContactCountryPreview(row, labelText.id, placeholder, true, required));
              else {
                label.classList.add('ui-custom-address-field');
                var addressGrid = document.createElement('div'); addressGrid.className = 'ui-custom-address-grid';
                [['line1', contactFieldText.addressLine1 || 'Address line 1', 'address-line1', 160, true], ['line2', contactFieldText.addressLine2 || 'Address line 2 (optional)', 'address-line2', 160, false], ['city', contactFieldText.city || 'City', 'address-level2', 100, true], ['state', contactFieldText.state || 'State / Province', 'address-level1', 100, false], ['postal', contactFieldText.postal || 'Postal / ZIP code', 'postal-code', 30, false]].forEach(function (part) {
                  if (!contactAddressPartVisible(row, part[0])) return;
                  var input = document.createElement('input'); input.type = 'text'; input.disabled = true; input.placeholder = part[1]; input.autocomplete = part[2]; input.maxLength = part[3]; input.required = required && part[4];
                  input.setAttribute('aria-label', fieldLabel + ': ' + part[1]); if (part[0] === 'line1' || part[0] === 'line2') input.className = 'is-full'; addressGrid.appendChild(input);
                });
                if (contactAddressPartVisible(row, 'country')) {
                  var addressCountry = document.createElement('div'); addressCountry.className = 'ui-address-country'; addressCountry.appendChild(buildContactCountryPreview(row, labelText.id, '', true, required, true)); addressGrid.appendChild(addressCountry);
                }
                label.appendChild(addressGrid);
              }
            } else if (type === 'file') {
              labelText.id = 'hmdia-contact-preview-upload-' + (++contactMultiPreviewId);
              var upload = document.createElement('div'); upload.className = 'ui-upload-control is-ready'; upload.setAttribute('data-ui-file-upload', '');
              var file = document.createElement('input'); file.type = 'file'; file.disabled = true; file.required = required; file.className = 'ui-upload-native'; file.setAttribute('data-ui-file-input', ''); file.setAttribute('aria-labelledby', labelText.id);
              var choose = document.createElement('button'); choose.type = 'button'; choose.disabled = true; choose.className = 'ui-upload-button'; choose.setAttribute('data-ui-file-trigger', '');
              var uploadIcon = document.createElement('span'); uploadIcon.className = 'ui-upload-icon'; uploadIcon.setAttribute('aria-hidden', 'true'); uploadIcon.textContent = '↑';
              var chooseText = document.createElement('span'); chooseText.id = labelText.id + '-choose'; chooseText.textContent = contactFieldText.chooseFile || 'Choose file'; choose.appendChild(uploadIcon); choose.appendChild(chooseText);
              var filename = document.createElement('span'); filename.id = labelText.id + '-name'; filename.className = 'ui-upload-name'; filename.setAttribute('data-ui-file-name', ''); filename.textContent = contactFieldText.noFile || 'No file selected';
              choose.setAttribute('aria-labelledby', labelText.id + ' ' + chooseText.id + ' ' + filename.id);
              upload.appendChild(file); upload.appendChild(choose); upload.appendChild(filename); label.appendChild(upload);
              if (window.HMDIAFieldUploads) window.HMDIAFieldUploads.preview(row, label);
            } else if (type === 'textarea') {
              control = document.createElement('textarea');
              var rows = row.querySelector('[data-sav-contact-textarea-rows]');
              var count = Number.isFinite(rows.valueAsNumber) ? rows.valueAsNumber : Number(rows.getAttribute('data-sav-contact-textarea-rows'));
              control.rows = Math.max(Number(rows.min), Math.min(Number(rows.max), Math.trunc(count)));
            } else if (type === 'radio' || type === 'multiselect' || type === 'select') {
              if (type === 'multiselect' || type === 'select') {
                var isMultiple = type === 'multiselect';
                label.classList.add('ui-choice-scope');
                label.setAttribute(isMultiple ? 'data-ui-contact-multiselect' : 'data-ui-choice-select', '');
                labelText.id = 'hmdia-contact-preview-choice-' + (++contactMultiPreviewId);
                control = document.createElement('select');
                control.multiple = isMultiple;
                control.disabled = true;
                control.required = required;
                if (isMultiple) control.size = Math.max(2, Math.min(5, choices.length));
                control.setAttribute('data-ui-contact-multi-native', '');
                control.setAttribute('data-sav-native-select', '');
                control.setAttribute('aria-labelledby', labelText.id);
                var multiText = window.HMDIA_Contact_Multiselect_Text || {};
                control.setAttribute('data-placeholder', placeholder || (isMultiple ? multiText.placeholder || 'Select options' : multiText.singlePlaceholder || 'Select an option'));
                control.setAttribute('data-remove-label', multiText.removeLabel || 'Remove %s');
                control.setAttribute('data-selected-label', multiText.selectedLabel || '%d options selected');
                control.setAttribute('data-empty-label', multiText.emptyLabel || 'No options available');
                if (!isMultiple) control.appendChild(document.createElement('option'));
                choices.forEach(function (choice) {
                  var option = document.createElement('option');
                  option.value = choice;
                  option.textContent = choice;
                  control.appendChild(option);
                });
                label.appendChild(control);
              } else {
                var choicesGroup = document.createElement('div');
                choicesGroup.className = 'ui-contact-radio-options';
                choices.forEach(function (choice) {
                  var optionLabel = document.createElement('label');
                  optionLabel.className = 'ui-contact-radio-option';
                  var radio = document.createElement('input');
                  radio.type = 'radio'; radio.disabled = true; radio.value = choice;
                  var optionText = document.createElement('span'); optionText.textContent = choice;
                  optionLabel.appendChild(radio); optionLabel.appendChild(optionText); choicesGroup.appendChild(optionLabel);
                });
                label.appendChild(choicesGroup);
              }
            } else if (type === 'tel') {
              var phonePreview = document.createElement('div');
              phonePreview.className = 'ui-phone-control';
              var countryControl = row.querySelector('[data-sav-contact-field-country]');
              var countryOption = countryControl && countryControl.options[countryControl.selectedIndex];
              if (rules && countryControl && countryOption) {
                var preferred = rules.preferred || [];
                var allowed = Array.from(countryControl.options).filter(function (option) {
                  return option.value && (!rules.countries_allow || !rules.countries_allow.length || rules.countries_allow.indexOf(option.value) >= 0)
                    && (!rules.countries_block || rules.countries_block.indexOf(option.value) < 0);
                });
                if (allowed.indexOf(countryOption) < 0) {
                  countryOption = preferred.map(function (code) {
                    return allowed.find(function (option) { return option.value === code; });
                  }).find(Boolean) || allowed[0];
                }
              }
              var phoneTrigger = document.createElement('button');
              phoneTrigger.type = 'button';
              phoneTrigger.className = 'ui-phone-country';
              phoneTrigger.disabled = true;
              var phoneFlag = document.createElement('b');
              phoneFlag.setAttribute('aria-hidden', 'true');
              phoneFlag.setAttribute('data-ui-phone-flag', '');
              phoneFlag.textContent = countryOption ? countryOption.getAttribute('data-country-flag') || '' : '';
              var phoneDial = document.createElement('span');
              phoneDial.setAttribute('data-ui-phone-dial', '');
              phoneDial.textContent = countryOption ? countryOption.getAttribute('data-country-dial') || '' : '';
              var phoneChevron = document.createElement('i');
              phoneChevron.setAttribute('aria-hidden', 'true');
              phoneTrigger.appendChild(phoneFlag);
              phoneTrigger.appendChild(phoneDial);
              phoneTrigger.appendChild(phoneChevron);
              phonePreview.appendChild(phoneTrigger);
              control = document.createElement('input');
              control.type = 'tel';
              control.setAttribute('data-ui-phone-local', '');
              var phoneExamples = (window.HMDIA_Registration_Admin || {}).phoneExamples || {};
              control.placeholder = placeholder || (countryOption && phoneExamples[countryOption.value]) || '';
              control.disabled = true;
              phonePreview.appendChild(control);
              label.classList.add('ui-phone-field', 'ui-phone-field-formatted');
              label.appendChild(phonePreview);
            } else if (type === 'checkbox') {
              var checkboxOptions = document.createElement('div');
              checkboxOptions.className = 'ui-contact-checkbox-options';
              (checkboxGroup ? choices : [placeholder || fieldLabel || 'Field']).forEach(function (choice, index) {
                var checkboxPreview = document.createElement(checkboxGroup ? 'label' : 'span');
                checkboxPreview.className = 'ui-contact-checkbox';
                var checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.disabled = true;
                checkbox.value = checkboxGroup ? choice : '1';
                if (checkboxGroup && index === 0) {
                  checkbox.setAttribute('data-ui-checkbox-group-validator', '');
                  checkbox.required = required;
                }
                var checkboxBox = document.createElement('i');
                checkboxBox.setAttribute('aria-hidden', 'true');
                var checkboxText = document.createElement('b');
                checkboxText.textContent = choice;
                checkboxPreview.appendChild(checkbox);
                checkboxPreview.appendChild(checkboxBox);
                checkboxPreview.appendChild(checkboxText);
                if (checkboxGroup) checkboxOptions.appendChild(checkboxPreview);
                else label.appendChild(checkboxPreview);
              });
              if (checkboxGroup) label.appendChild(checkboxOptions);
            } else {
              control = document.createElement('input');
              control.type = ['email', 'tel', 'url', 'number', 'date'].indexOf(type) !== -1 ? type : 'text';
              if (type === 'number') {
                control.step = 'any';
                row.querySelectorAll('[data-sav-contact-number-rule]').forEach(function (rule) {
                  if (rule.value) control.setAttribute(rule.getAttribute('data-sav-contact-number-rule'), rule.value);
                });
              }
            }
            if (['select', 'multiselect', 'radio', 'checkbox', 'tel', 'country', 'address', 'file'].indexOf(type) === -1) {
              control.disabled = true;
              if ('placeholder' in control) control.placeholder = placeholder;
              label.appendChild(control);
            }
            return label;
          }
          function appendContactPreviewItems(container, target) {
            contactItems(container).forEach(function (item) {
              if (item.hasAttribute('data-sav-contact-field-row')) {
                target.appendChild(buildContactPreviewField(item));
                return;
              }
              var layoutPreview = document.createElement('div');
              layoutPreview.className = 'ui-contact-layout-two';
              contactSlots(item).forEach(function (slot) {
                var row = contactDirectRow(slot);
                var columnPreview = document.createElement('div');
                columnPreview.className = 'ui-contact-layout-column';
                columnPreview.setAttribute('data-contact-layout-column', slot.getAttribute('data-sav-contact-layout-slot') || '');
                if (row) columnPreview.appendChild(buildContactPreviewField(row));
                layoutPreview.appendChild(columnPreview);
              });
              target.appendChild(layoutPreview);
            });
          }
          appendContactPreviewItems(contactList, fieldsTarget);
          if (window.HMDIAFieldRulesInit) window.HMDIAFieldRulesInit(fieldsTarget);
          if (window.HMDIA_Contact_Multiselect) window.HMDIA_Contact_Multiselect.init(fieldsTarget);
          if (window.HMDIA_Date_Picker) window.HMDIA_Date_Picker.init(fieldsTarget);
        }

        var root = preview.querySelector('[data-ui-contact-root]');
        if (root) {
          var designMap = {
            radius: ['--ui-contact-radius', 'px'], button_radius: ['--ui-contact-button-radius', 'px'],
            background: ['--ui-contact-bg', ''], text: ['--ui-contact-text', ''], muted: ['--ui-contact-muted', ''], border_width: ['--ui-contact-border-width', 'px'], border: ['--ui-contact-border', ''],
            padding_top: ['--ui-contact-padding-top', 'px'], padding_right: ['--ui-contact-padding-right', 'px'], padding_bottom: ['--ui-contact-padding-bottom', 'px'], padding_left: ['--ui-contact-padding-left', 'px'],
            label_font_size: ['--ui-contact-label-size', 'px'], label_font_weight: ['--ui-contact-label-weight', ''], label_color: ['--ui-contact-label-color', ''], required_mark_color: ['--ui-contact-required-color', ''],
            label_margin_top: ['--ui-contact-label-margin-top', 'px'], label_margin_right: ['--ui-contact-label-margin-right', 'px'], label_margin_bottom: ['--ui-contact-label-margin-bottom', 'px'], label_margin_left: ['--ui-contact-label-margin-left', 'px'],
            field_background: ['--ui-contact-field-bg', ''], field_text: ['--ui-contact-field-text', ''],
            field_font_size: ['--ui-contact-field-size', 'px'], field_font_weight: ['--ui-contact-field-weight', ''],
            field_padding_top: ['--ui-contact-field-padding-top', 'px'], field_padding_right: ['--ui-contact-field-padding-right', 'px'], field_padding_bottom: ['--ui-contact-field-padding-bottom', 'px'], field_padding_left: ['--ui-contact-field-padding-left', 'px'],
            field_border_width: ['--ui-contact-field-border-width', 'px'], field_border_style: ['--ui-contact-field-border-style', ''],
            field_border: ['--ui-contact-field-border', ''], field_radius: ['--ui-contact-field-radius', 'px'],
            button_background: ['--ui-contact-button-bg', ''], button_text: ['--ui-contact-button-text', ''], button_font_size: ['--ui-contact-button-size', 'px'], button_font_weight: ['--ui-contact-button-weight', ''],
            button_padding_top: ['--ui-contact-button-padding-top', 'px'], button_padding_right: ['--ui-contact-button-padding-right', 'px'], button_padding_bottom: ['--ui-contact-button-padding-bottom', 'px'], button_padding_left: ['--ui-contact-button-padding-left', 'px'],
            button_border_width: ['--ui-contact-button-border-width', 'px'], button_border: ['--ui-contact-button-border', '']
          };
          Object.keys(designMap).forEach(function (key) {
            var input = contactDesignControl(key);
            if (input) root.style.setProperty(designMap[key][0], String(input.value || '') + designMap[key][1]);
          });
          if (contactDesignControl('field_border')) savRefreshContactSeparatorSwatches(root);
          var widthInput = contactDesignControl('max_width');
          var widthUnit = contactDesignControl('max_width_unit');
          var percentWidth = widthUnit && widthUnit.value === '%';
          var widthValue = widthInput ? parseInt(widthInput.value, 10) : 0;
          widthValue = percentWidth ? Math.max(20, Math.min(100, widthValue || 100)) : Math.max(320, Math.min(1200, widthValue || 620));
          root.style.setProperty('--ui-contact-width', widthValue + (percentWidth ? '%' : 'px'));
        }
      }
      contactDesigner.addEventListener('input', refreshContactPreview);
      contactDesigner.addEventListener('change', function (event) {
        if (event.target && event.target.getAttribute('name') === 'hmdia_contact[max_width_unit]') syncContactWidthConstraints(true);
        refreshContactPreview();
      });
      syncContactWidthConstraints(false);
      refreshContactPreview();
    }

    /*
     * Reusable form design templates. The editor deliberately owns only
     * presentation data; authentication and form behaviour remain untouched.
     */
    var savDesignManagerRoot = document.querySelector('[data-sav-design-templates]');
    var savDesignPayloadField = document.querySelector('[data-sav-design-payload]');
    var savDesignContactPreviewSelect = savDesignManagerRoot && savDesignManagerRoot.querySelector('[data-hmdia-design-contact-preview-select]');
    var savDesignContactLabels = Object.create(null);
    if (savDesignContactPreviewSelect) {
      Array.prototype.forEach.call(savDesignContactPreviewSelect.options, function (option) {
        savDesignContactLabels[option.value] = option.textContent;
      });
    }
    var savDesignInitialState = null;
    try {
      savDesignInitialState = savDesignPayloadField ? JSON.parse(savDesignPayloadField.value || '{}') : null;
    } catch (savDesignPayloadError) {
      savDesignInitialState = null;
    }

    function savDesignPanel(id) {
      if (!savDesignManagerRoot || !id) return null;
      return Array.prototype.find.call(savDesignManagerRoot.querySelectorAll('[data-sav-design-template-panel]'), function (panel) {
        return panel.getAttribute('data-sav-design-template-panel') === id && !panel.classList.contains('is-blueprint');
      }) || null;
    }

    function savDesignTemplateType(panel) {
      var type = panel && panel.getAttribute('data-sav-design-template-type');
      return type === 'account' || type === 'contact' ? type : 'forms';
    }

    function savDesignSurfaceType(surface) {
      if (surface === 'account') return 'account';
      if (surface === 'contact' || surface === 'post-submission' || /^contact-[1-9][0-9]*$/.test(surface)) return 'contact';
      return 'forms';
    }

    function savDesignDefaultTemplate(type) {
      return type === 'forms' ? 'hmdia-default' : 'hmdia-default-' + type;
    }

    function savDesignCapacity() {
      return parseInt(savDesignManagerRoot && savDesignManagerRoot.getAttribute('data-sav-design-max-templates'), 10) || 33;
    }

    function savDesignPanelValues(panel) {
      if (!panel) return {};
      var id = panel.getAttribute('data-sav-design-template-panel');
      var initial = savDesignInitialState && savDesignInitialState.templates ? savDesignInitialState.templates[id] : null;
      // Controls may omit retained settings, such as horizontal margins.
      // Start with the saved or duplicated values before applying edits.
      var values = Object.assign({}, panel.savDesignPreservedValues || initial && initial.values || {});
      var edited = panel.savDesignEditedValues || {};
      panel.querySelectorAll('[data-sav-design-value]').forEach(function (control) {
        var key = control.getAttribute('data-sav-design-value');
        if (!key) return;
        var type = String(control.getAttribute('type') || '').toLowerCase();
        if (type === 'color' && panel.querySelector('[data-sav-color-value][data-sav-design-value="' + key + '"]')) return;
        if (!Object.prototype.hasOwnProperty.call(values, key) && !edited[key] &&
          ((key === 'button_hover_border_color' && !String(control.value || '').trim()) || (key === 'button_alignment' && control.value === 'legacy'))) return;
        if (type === 'checkbox') values[key] = control.checked ? 1 : 0;
        else if (type === 'number') {
          var number = parseInt(control.value, 10);
          values[key] = isNaN(number) ? 0 : number;
        } else values[key] = String(control.value == null ? '' : control.value);
      });
      return values;
    }

    function savDesignSetPanelValues(panel, values) {
      if (!panel || !values) return;
      panel.savDesignPreservedValues = Object.assign({}, values);
      panel.savDesignEditedValues = {};
      panel.querySelectorAll('[data-sav-design-value]').forEach(function (control) {
        var key = control.getAttribute('data-sav-design-value');
        if (!key || !Object.prototype.hasOwnProperty.call(values, key)) return;
        var type = String(control.getAttribute('type') || '').toLowerCase();
        if (type === 'checkbox') control.checked = !!values[key] && String(values[key]) !== '0';
        else if (key === 'method_font_size' && Number(values[key]) === 0) control.value = '';
        else control.value = values[key];
        if (control.tagName === 'SELECT') {
          Array.prototype.forEach.call(control.options, function (option) {
            option.toggleAttribute('selected', option.selected);
          });
        }
        if (control.matches('[data-sav-color-value]')) {
          var normalized = savNormalizeHex(control.value);
          if (normalized) control.value = normalized;
          control.classList.remove('is-invalid');
        }
      });
      panel.querySelectorAll('[data-sav-hex-color]').forEach(function (control) {
        var swatch = control.querySelector('[data-sav-color-swatch]');
        var input = control.querySelector('[data-sav-color-value]');
        if (swatch && input) swatch.style.setProperty('--sav-swatch-color', savColorControlHex(control, input) || '#000000');
      });
      savInitializeColorControls(panel);
      savInitializeAdminSelects(panel);
      panel.querySelectorAll('[data-sav-design-shadow-toggle]').forEach(savDesignSyncShadowOptions);
    }

    function savDesignPopupVariant() {
      var active = document.querySelector('[data-sav-popup-preview-type].active');
      var value = active ? String(active.getAttribute('data-sav-popup-preview-type') || '') : '';
      return value === 'reg' || value === 'registration' ? 'registration' : 'login';
    }

    function savDesignTargetsForId(id) {
      if (savDesignDraftTargets && Object.prototype.hasOwnProperty.call(savDesignDraftTargets, id)) return savDesignDraftTargets[id].slice();
      var initial = savDesignInitialState && savDesignInitialState.templates ? savDesignInitialState.templates[id] : null;
      if (initial && Array.isArray(initial.apply_to)) return savDesignNormalizeTargets(initial.apply_to);
      if (['hmdia-default', 'hmdia-default-account', 'hmdia-default-contact'].indexOf(id) !== -1) return [];
      var assigned = [];
      Object.keys(savDesignInitialState && savDesignInitialState.assignments || {}).forEach(function (surface) {
        var assignment = savDesignInitialState.assignments[surface] || {};
        if (assignment.mode === 'template' && assignment.template_id === id && !assignment.fallback) assigned.push(surface);
      });
      return savDesignNormalizeTargets(assigned);
    }

    function savDesignNormalizeTargets(targets) {
      var order = ['global', 'registration', 'login', 'account', 'popup'].concat(Object.keys(savDesignContactLabels));
      // Keep saved, currently inaccessible assignments when Pro is inactive.
      Object.keys(savDesignInitialState && savDesignInitialState.assignments || {}).forEach(function (surface) {
        if (savDesignSurfaceType(surface) === 'contact' && order.indexOf(surface) === -1) order.push(surface);
      });
      return order.filter(function (target) { return targets.indexOf(target) !== -1; });
    }

    function savDesignDraftAssignments() {
      var owners = {};
      var globalId = '';
      savDesignTemplatePanels().forEach(function (panel) {
        var id = panel.getAttribute('data-sav-design-template-panel');
        if (id === 'hmdia-default' || panel.getAttribute('data-sav-design-template-builtin') === '1') return;
        var targets = savDesignTargetsForId(id);
        if (targets.indexOf('global') !== -1) globalId = id;
        else targets.forEach(function (surface) { owners[surface] = id; });
      });
      var assignments = {};
      ['registration', 'login', 'account', 'popup'].concat(Object.keys(savDesignContactLabels)).forEach(function (surface) {
        var initial = savDesignInitialState && savDesignInitialState.assignments ? savDesignInitialState.assignments[surface] || {} : {};
        if (owners[surface]) assignments[surface] = { mode: 'template', template_id: owners[surface] };
        else if (surface === 'popup' && initial.mode === 'inherit') assignments[surface] = { mode: 'inherit', template_id: '' };
        else if (surface === 'popup' && initial.mode === 'template' && initial.template_id !== 'hmdia-default' && !initial.fallback) assignments[surface] = { mode: 'inherit', template_id: '' };
        else {
          var type = savDesignSurfaceType(surface);
          var fallback = type === 'forms' && globalId;
          assignments[surface] = { mode: 'template', template_id: fallback || savDesignDefaultTemplate(type), fallback: fallback ? 1 : 0 };
        }
      });
      return assignments;
    }

    function savDesignResolveTemplateId(surface, variant) {
      var assignments = savDesignDraftAssignments();
      var assignment = assignments[surface] || {};
      if (surface === 'popup' && assignment.mode === 'inherit') {
        var inherited = variant === 'reg' || variant === 'registration' ? 'registration' : (variant === 'login' ? 'login' : savDesignPopupVariant());
        assignment = assignments[inherited] || {};
      }
      return assignment.template_id || savDesignDefaultTemplate(savDesignSurfaceType(surface));
    }

    function savDesignValuesForSurface(surface, variant) {
      if (surface === 'registration' && registrationEditorDesign && registrationEditorDesign.value) {
        var selected = savDesignPanel(registrationEditorDesign.value);
        if (selected && savDesignTemplateType(selected) === 'forms') return savDesignPanelValues(selected);
      }
      // Match the frontend resolver: a present canonical template wins over
      // any older assignment snapshot, which remains preserved in the payload.
      return savDesignPanelValues(savDesignPanel(savDesignResolveTemplateId(surface, variant)));
    }

    function savDesignSafeNumber(values, key, fallback) {
      var number = parseInt(values && values[key], 10);
      return isNaN(number) ? fallback : number;
    }

    function savDesignSafeColor(values, key, fallback) {
      return savNormalizeHex(values && values[key]) || fallback;
    }

    function savDesignSafeChoice(values, key, allowed, fallback) {
      var value = String(values && values[key] != null ? values[key] : '');
      return allowed.indexOf(value) !== -1 ? value : fallback;
    }

    function savDesignSyncShadowOptions(toggle) {
      toggle.closest('[data-sav-design-shadow]').querySelector('[data-sav-design-shadow-options]').hidden = !toggle.checked;
    }

    function savDesignShadow(values) {
      if (String(values.main_shadow) === '0') return 'none';
      function bounded(key, min, max, fallback) {
        return Math.max(min, Math.min(max, savDesignSafeNumber(values, 'main_shadow_' + key, fallback)));
      }
      var hex = savDesignSafeColor(values, 'main_shadow_color', '#0F172A');
      var alpha = hex.length === 9 ? parseInt(hex.slice(7), 16) : 255;
      var opacity = Math.round(alpha * bounded('opacity', 0, 100, 10) / 100).toString(16).padStart(2, '0');
      return bounded('x', -80, 80, 0) + 'px ' + bounded('y', -80, 80, 18) + 'px ' +
        bounded('blur', 0, 100, 50) + 'px ' + hex.slice(0, 7) + opacity;
    }

    function savDesignStepVariables(values) {
      function size(key, fallback, min, max) {
        return Math.max(min, Math.min(max, savDesignSafeNumber(values, key, fallback)));
      }
      var vars = {
        '--ui-step-caption-font-size': size('step_caption_font_size', 14, 8, 32) + 'px',
        '--ui-step-caption-font-weight': size('step_caption_font_weight', 600, 100, 900),
        '--ui-step-progress-height': size('step_progress_height', 6, 1, 24) + 'px',
        '--ui-step-progress-radius': size('step_progress_radius', 99, 0, 99) + 'px'
      };
      [
        'caption_color', 'progress_fill', 'progress_track', 'next_background', 'next_text',
        'next_hover_background', 'next_hover_text', 'back_background', 'back_text', 'back_border'
      ].forEach(function (key) {
        vars['--ui-step-' + key.replace(/_/g, '-')] = savDesignSafeColor(values, 'step_' + key, '');
      });
      return vars;
    }

    function savDesignAuthPreviewCss(values, surface) {
      if (!values || !Object.keys(values).length) return '';
      var n = function (key, fallback) { return savDesignSafeNumber(values, key, fallback); };
      var c = function (key, fallback) { return savDesignSafeColor(values, key, fallback); };
      var radius = function (prefix) {
        return n(prefix + '_top_left', 10) + 'px ' + n(prefix + '_top_right', 10) + 'px ' + n(prefix + '_bottom_right', 10) + 'px ' + n(prefix + '_bottom_left', 10) + 'px';
      };
      var box = function (prefix, fallbackY, fallbackX) {
        return n(prefix + '_top', fallbackY) + 'px ' + n(prefix + '_right', fallbackX) + 'px ' + n(prefix + '_bottom', fallbackY) + 'px ' + n(prefix + '_left', fallbackX) + 'px';
      };
      var borderStyle = savDesignSafeChoice(values, 'main_border_style', ['solid', 'dashed', 'dotted', 'double', 'none'], 'solid');
      var fieldStyle = savDesignSafeChoice(values, 'field_border_style', ['solid', 'dashed', 'dotted', 'double', 'none'], 'solid');
      var buttonStyle = savDesignSafeChoice(values, 'button_border_style', ['solid', 'dashed', 'dotted', 'double', 'none'], 'solid');
      var align = savDesignSafeChoice(values, 'heading_align', ['left', 'center', 'right'], 'center');
      var unit = values.width_unit === '%' ? '%' : 'px';
      var width = n('width', unit === '%' ? 100 : 460);
      width = unit === '%' ? Math.max(20, Math.min(100, width)) : Math.max(240, Math.min(1200, width));
      var shadow = savDesignShadow(values);
      var css = [
        '.ui-wrap{--ui-primary:' + c('accent', '#4f46e5') + ';--ui-bg:' + c('main_background', '#ffffff') + ';--ui-text:' + c('main_text', '#111827') + ';--ui-muted:' + c('main_muted', '#6b7280') + ';--ui-border:' + c('main_border_color', '#dbe4ff') + ';--ui-max:' + width + unit + ';--ui-shadow:' + shadow + ';',
        '--ui-radius-tl:' + n('main_radius_top_left', 18) + 'px;--ui-radius-tr:' + n('main_radius_top_right', 18) + 'px;--ui-radius-br:' + n('main_radius_bottom_right', 18) + 'px;--ui-radius-bl:' + n('main_radius_bottom_left', 18) + 'px;',
        '--ui-label-size:' + n('label_font_size', 13) + 'px;--ui-label-weight:' + n('label_font_weight', 650) + ';--ui-label-color:' + c('label_color', '#111827') + ';--ui-required-marker-color:' + c('required_color', '#fd0000') + ';',
        '--hmdia-field-description-size:' + n('description_font_size', 12) + 'px;--hmdia-field-description-color:' + c('description_color', '#64748b') + ';',
        '--ui-label-margin-top:' + n('label_margin_top', 0) + 'px;--ui-label-margin-right:' + n('label_margin_right', 0) + 'px;--ui-label-margin-bottom:' + n('label_margin_bottom', 0) + 'px;--ui-label-margin-left:' + n('label_margin_left', 0) + 'px;',
        '--ui-field-bg:' + c('field_background', '#ffffff') + ';--ui-field-text:' + c('field_text', '#111827') + ';--ui-field-size:' + n('field_font_size', 15) + 'px;--ui-field-border:' + c('field_border_color', '#dbe4ff') + ';',
        '--ui-field-border-top:' + n('field_border_width_top', 1) + 'px;--ui-field-border-right:' + n('field_border_width_right', 1) + 'px;--ui-field-border-bottom:' + n('field_border_width_bottom', 1) + 'px;--ui-field-border-left:' + n('field_border_width_left', 1) + 'px;',
        '--ui-field-radius-tl:' + n('field_radius_top_left', 10) + 'px;--ui-field-radius-tr:' + n('field_radius_top_right', 10) + 'px;--ui-field-radius-br:' + n('field_radius_bottom_right', 10) + 'px;--ui-field-radius-bl:' + n('field_radius_bottom_left', 10) + 'px;',
        '--ui-field-padding-top:' + n('field_padding_top', 11) + 'px;--ui-field-padding-right:' + n('field_padding_right', 13) + 'px;--ui-field-padding-bottom:' + n('field_padding_bottom', 11) + 'px;--ui-field-padding-left:' + n('field_padding_left', 13) + 'px;',
        '--ui-field-margin-top:' + n('field_margin_top', 0) + 'px;--ui-field-margin-right:' + n('field_margin_right', 0) + 'px;--ui-field-margin-bottom:' + n('field_margin_bottom', 0) + 'px;--ui-field-margin-left:' + n('field_margin_left', 0) + 'px;',
        '--ui-button-bg:' + c('button_background', '#4f46e5') + ';--ui-button-hover-bg:' + c('button_hover_background', '#4338ca') + ';--ui-button-text:' + c('button_text', '#ffffff') + ';--ui-button-hover-text:' + c('button_hover_text', '#ffffff') + ';--ui-button-size:' + n('button_font_size', 15) + 'px;--ui-button-weight:' + n('button_font_weight', 600) + ';',
        '--ui-link-text-size:' + n('link_text_font_size', 14) + 'px;--ui-link-text-weight:' + n('link_text_font_weight', 400) + ';--ui-link-text-color:' + c('link_text_color', '#000000') + ';--ui-link-anchor-size:' + n('link_anchor_font_size', 14) + 'px;--ui-link-anchor-weight:' + n('link_anchor_font_weight', 650) + ';--ui-link-anchor-color:' + c('link_anchor_color', '#4f46e5') + ';',
        '--ui-choice-text-size:' + n('choice_text_font_size', 14) + 'px;--ui-choice-text-color:' + c('choice_text_color', '#000000') + ';--ui-choice-link-color:' + c('choice_link_color', '#4f46e5') + ';--ui-choice-box-size:' + n('choice_box_size', 15) + 'px;--ui-choice-box-bg:' + c('choice_box_background', '#ffffff') + ';--ui-choice-box-border-width:' + n('choice_box_border_width', 1) + 'px;--ui-choice-box-border:' + c('choice_box_border_color', '#b7bfc9') + ';--ui-choice-box-radius:' + n('choice_box_radius', 3) + 'px;--ui-choice-box-checked:' + c('choice_checked_background', '#4f46e5') + ';--ui-choice-check:' + c('choice_check_color', '#ffffff') + ';',
        '--ui-choice-margin-top:' + n('choice_margin_top', 0) + 'px;--ui-choice-margin-right:' + n('choice_margin_right', 0) + 'px;--ui-choice-margin-bottom:' + n('choice_margin_bottom', 0) + 'px;--ui-choice-margin-left:' + n('choice_margin_left', 0) + 'px;',
        '--ui-terms-text-size:' + n('choice_text_font_size', 14) + 'px;--ui-terms-text-color:' + c('choice_text_color', '#000000') + ';--ui-terms-link-color:' + c('choice_link_color', '#4f46e5') + ';--ui-terms-box-size:' + n('choice_box_size', 15) + 'px;--ui-terms-box-bg:' + c('choice_box_background', '#ffffff') + ';--ui-terms-box-border-width:' + n('choice_box_border_width', 1) + 'px;--ui-terms-box-border:' + c('choice_box_border_color', '#b7bfc9') + ';--ui-terms-box-radius:' + n('choice_box_radius', 3) + 'px;--ui-terms-box-checked:' + c('choice_checked_background', '#4f46e5') + ';--ui-terms-check:' + c('choice_check_color', '#ffffff') + ';',
        '--ui-remember-text-size:' + n('choice_text_font_size', 14) + 'px;--ui-remember-text-color:' + c('choice_text_color', '#000000') + ';--ui-remember-box-size:' + n('choice_box_size', 15) + 'px;--ui-remember-box-bg:' + c('choice_box_background', '#ffffff') + ';--ui-remember-box-border-width:' + n('choice_box_border_width', 1) + 'px;--ui-remember-box-border:' + c('choice_box_border_color', '#b7bfc9') + ';--ui-remember-box-radius:' + n('choice_box_radius', 3) + 'px;--ui-remember-box-checked:' + c('choice_checked_background', '#4f46e5') + ';--ui-remember-check:' + c('choice_check_color', '#ffffff') + '}',
        '.ui-wrap>.ui-card{background:' + c('main_background', '#ffffff') + '!important;color:' + c('main_text', '#111827') + '!important;border:' + n('main_border_width', 1) + 'px ' + borderStyle + ' ' + c('main_border_color', '#dbe4ff') + '!important;border-radius:' + radius('main_radius') + '!important;padding:' + box('main_padding', 34, 34) + '!important;box-shadow:' + shadow + '!important}',
        '.ui-wrap .ui-head{text-align:' + align + '!important}.ui-wrap .ui-head h2{font-size:' + n('title_font_size', 29) + 'px!important;font-weight:' + n('title_font_weight', 750) + '!important;color:' + c('title_color', '#111827') + '!important}.ui-wrap .ui-head p{font-size:' + n('subtitle_font_size', 15) + 'px!important;font-weight:' + n('subtitle_font_weight', 400) + '!important;color:' + c('subtitle_color', '#6b7280') + '!important}',
        '.ui-wrap .ui-field-front input,.ui-wrap .ui-field-front textarea,.ui-wrap .ui-field-front select{font-weight:' + n('field_font_weight', 400) + '!important;border-style:' + fieldStyle + '!important}',
        '.ui-wrap .ui-terms-row,.ui-wrap .ui-remember-row{margin:' + box('choice_margin', 0, 0) + '!important}',
        '.ui-wrap .ui-submit{border:' + n('button_border_width', 0) + 'px ' + buttonStyle + ' ' + c('button_border_color', '#4f46e5') + '!important;border-radius:' + radius('button_radius') + '!important;padding:' + box('button_padding', 12, 18) + '!important;margin:' + box('button_margin', 0, 0) + '!important}',
        '.ui-wrap .ui-submit-spacing{margin:' + box('button_margin', 0, 0) + '!important}.ui-wrap .ui-submit-spacing>.ui-submit{margin:0!important}',
        '.ui-wrap .ui-status{font-size:' + n('message_font_size', 14) + 'px!important;font-weight:' + n('message_font_weight', 600) + '!important;border-radius:' + n('message_radius', 9) + 'px!important}.ui-wrap .ui-status.is-success{background:' + c('success_background', '#f0fdf4') + '!important;color:' + c('success_text', '#166534') + '!important;border-color:' + c('success_border', '#bbf7d0') + '!important}.ui-wrap .ui-status.is-error{background:' + c('error_background', '#fef2f2') + '!important;color:' + c('error_text', '#991b1b') + '!important;border-color:' + c('error_border', '#fecaca') + '!important}'
      ].join('');
      if (surface === 'registration') {
        var stepVariables = savDesignStepVariables(values);
        css += '.ui-wrap.ui-registration{' + Object.keys(stepVariables).map(function (name) {
          return name + ':' + (stepVariables[name] || 'initial');
        }).join(';') + '}';
      }
      // The server-rendered preview carries saved values as inline custom
      // properties. Important declarations let unsaved editor values win in
      // this isolated iframe without touching runtime frontend styles.
      return css.replace(/(--ui-[a-z0-9-]+\s*:[^;{}]+)(?=;|})/gi, '$1!important');
    }

    if (savDesignManagerRoot) {
      savRegistrationPreviewDesign = function () {
        return savDesignValuesForSurface('registration', 'reg');
      };
    }
    savDesignInjectPreviewHtml = function (html, surface, variant) {
      html = String(html || '').replace(/<style\s+id=["']sav-design-template-preview-css["'][^>]*>[\s\S]*?<\/style>/gi, '');
      var values = savDesignValuesForSurface(surface, variant);
      var buttonAlign = savDesignSafeChoice(values, 'button_alignment', ['legacy', 'left', 'center', 'right', 'full'], 'legacy');
      var hoverBorder = savNormalizeHex(values.button_hover_border_color);
      // Use the runtime style markers so drafts replace saved layout values
      // with the same selectors, including physical alignment in RTL layouts.
      if (typeof DOMParser !== 'undefined' && (buttonAlign !== 'legacy' || hoverBorder || /--ui-submit-(?:align|width|hover-border)\s*:/.test(html))) {
        var parsed = new DOMParser().parseFromString(html, 'text/html');
        var roots = parsed.querySelectorAll('.ui-wrap:not(.ui-contact)');
        roots.forEach(function (root) {
          if (buttonAlign === 'legacy') {
            root.style.removeProperty('--ui-submit-align'); root.style.removeProperty('--ui-submit-width');
          } else {
            root.style.setProperty('--ui-submit-align', buttonAlign === 'full' ? 'stretch' : buttonAlign);
            root.style.setProperty('--ui-submit-width', buttonAlign === 'full' ? '100%' : 'auto');
          }
          if (hoverBorder) root.style.setProperty('--ui-submit-hover-border', hoverBorder);
          else root.style.removeProperty('--ui-submit-hover-border');
        });
        if (roots.length) html = '<!DOCTYPE html>' + parsed.documentElement.outerHTML;
      }
      var css = savDesignAuthPreviewCss(values, surface);
      if (!css) return html;
      var style = '<style id="sav-design-template-preview-css">' + css + '</style>';
      return /<\/head>/i.test(html) ? html.replace(/<\/head>/i, style + '</head>') : style + html;
    };

    function savDesignRefreshAuthPreviews() {
      document.querySelectorAll('[data-sav-auth-inline-preview-frame]').forEach(function (frame) {
        var box = frame.closest('[data-sav-auth-inline-preview]');
        var prefix = box && box.getAttribute('data-preview-prefix') === 'reg' ? 'reg' : 'login';
        if (frame.srcdoc) frame.srcdoc = savDesignInjectPreviewHtml(frame.srcdoc, prefix === 'reg' ? 'registration' : 'login', prefix);
      });
      document.querySelectorAll('[data-sav-form-preview-frame]').forEach(function (frame) {
        var prefix = String(frame.getAttribute('data-preview-prefix') || 'login');
        var surface = prefix === 'reg' ? 'registration' : 'login';
        if (frame.srcdoc) frame.srcdoc = savDesignInjectPreviewHtml(frame.srcdoc, surface, prefix);
      });
      var popupFrame = document.querySelector('[data-sav-popup-preview-frame]');
      if (popupFrame && popupFrame.srcdoc) {
        var variant = savDesignPopupVariant() === 'registration' ? 'reg' : 'login';
        popupFrame.srcdoc = savDesignInjectPreviewHtml(popupFrame.srcdoc, 'popup', variant);
      }
    }

    function savDesignApplyContactPreview() {
      var selected = document.querySelector('[data-form-designer-panel="contact"] [name="hmdia_contact_edit_id"]');
      var formId = selected && /^[1-9][0-9]*$/.test(selected.value) ? selected.value : '';
      var surface = formId ? 'contact-' + formId : 'contact';
      var values = savDesignValuesForSurface(surface, surface);
      if (!values || !Object.keys(values).length) return;
      var n = function (key, fallback) { return savDesignSafeNumber(values, key, fallback); };
      var c = function (key, fallback) { return savDesignSafeColor(values, key, fallback); };
      var unit = values.width_unit === '%' ? '%' : 'px';
      var width = n('width', unit === '%' ? 100 : 460);
      width = unit === '%' ? Math.max(20, Math.min(100, width)) : Math.max(240, Math.min(1200, width));
      var borderStyle = savDesignSafeChoice(values, 'main_border_style', ['solid', 'dashed', 'dotted', 'double', 'none'], 'solid');
      var fieldStyle = savDesignSafeChoice(values, 'field_border_style', ['solid', 'dashed', 'dotted', 'double', 'none'], 'solid');
      var buttonStyle = savDesignSafeChoice(values, 'button_border_style', ['solid', 'dashed', 'dotted', 'double', 'none'], 'solid');
      var align = savDesignSafeChoice(values, 'heading_align', ['left', 'center', 'right'], 'center');
      var buttonAlign = savDesignSafeChoice(values, 'button_alignment', ['legacy', 'left', 'center', 'right', 'full'], 'legacy');
      var hoverBorder = savNormalizeHex(values.button_hover_border_color);
      document.querySelectorAll('[data-sav-contact-preview] [data-ui-contact-root]').forEach(function (root) {
        savSetPreviewNativeWidth(root, unit === 'px' ? width : 0);
        var variableMap = {
          '--ui-contact-width': width + unit,
          '--hmdia-field-description-size': n('description_font_size', 12) + 'px',
          '--hmdia-field-description-color': c('description_color', '#64748b'),
          '--ui-contact-accent': c('accent', '#4f46e5'),
          '--ui-contact-bg': c('main_background', '#ffffff'), '--ui-contact-text': c('main_text', '#111827'), '--ui-contact-muted': c('main_muted', '#6b7280'),
          '--ui-contact-border-width': n('main_border_width', 1) + 'px', '--ui-contact-border-style': borderStyle, '--ui-contact-border': c('main_border_color', '#dbe4ff'),
          '--ui-contact-radius-top-left': n('main_radius_top_left', 18) + 'px', '--ui-contact-radius-top-right': n('main_radius_top_right', 18) + 'px', '--ui-contact-radius-bottom-right': n('main_radius_bottom_right', 18) + 'px', '--ui-contact-radius-bottom-left': n('main_radius_bottom_left', 18) + 'px', '--ui-contact-radius': n('main_radius_top_left', 18) + 'px',
          '--ui-contact-padding-top': n('main_padding_top', 34) + 'px', '--ui-contact-padding-right': n('main_padding_right', 34) + 'px', '--ui-contact-padding-bottom': n('main_padding_bottom', 34) + 'px', '--ui-contact-padding-left': n('main_padding_left', 34) + 'px',
          '--ui-contact-title-size': n('title_font_size', 29) + 'px', '--ui-contact-title-weight': n('title_font_weight', 750), '--ui-contact-title-color': c('title_color', '#111827'),
          '--ui-contact-subtitle-size': n('subtitle_font_size', 15) + 'px', '--ui-contact-subtitle-weight': n('subtitle_font_weight', 400), '--ui-contact-subtitle-color': c('subtitle_color', '#6b7280'), '--ui-contact-heading-align': align,
          '--ui-contact-label-size': n('label_font_size', 13) + 'px', '--ui-contact-label-weight': n('label_font_weight', 650), '--ui-contact-label-color': c('label_color', '#111827'), '--ui-contact-required-color': c('required_color', '#fd0000'),
          '--ui-contact-label-margin-top': n('label_margin_top', 0) + 'px', '--ui-contact-label-margin-right': n('label_margin_right', 0) + 'px', '--ui-contact-label-margin-bottom': n('label_margin_bottom', 0) + 'px', '--ui-contact-label-margin-left': n('label_margin_left', 0) + 'px',
          '--ui-contact-field-bg': c('field_background', '#ffffff'), '--ui-contact-field-text': c('field_text', '#111827'), '--ui-contact-field-size': n('field_font_size', 15) + 'px', '--ui-contact-field-weight': n('field_font_weight', 400),
          '--ui-contact-field-border-top': n('field_border_width_top', 1) + 'px', '--ui-contact-field-border-right': n('field_border_width_right', 1) + 'px', '--ui-contact-field-border-bottom': n('field_border_width_bottom', 1) + 'px', '--ui-contact-field-border-left': n('field_border_width_left', 1) + 'px', '--ui-contact-field-border-width': n('field_border_width_top', 1) + 'px', '--ui-contact-field-border-style': fieldStyle, '--ui-contact-field-border': c('field_border_color', '#dbe4ff'),
          '--ui-contact-field-radius-top-left': n('field_radius_top_left', 10) + 'px', '--ui-contact-field-radius-top-right': n('field_radius_top_right', 10) + 'px', '--ui-contact-field-radius-bottom-right': n('field_radius_bottom_right', 10) + 'px', '--ui-contact-field-radius-bottom-left': n('field_radius_bottom_left', 10) + 'px', '--ui-contact-field-radius': n('field_radius_top_left', 10) + 'px',
          '--ui-contact-field-padding-top': n('field_padding_top', 11) + 'px', '--ui-contact-field-padding-right': n('field_padding_right', 13) + 'px', '--ui-contact-field-padding-bottom': n('field_padding_bottom', 11) + 'px', '--ui-contact-field-padding-left': n('field_padding_left', 13) + 'px',
          '--ui-contact-field-margin-top': n('field_margin_top', 0) + 'px', '--ui-contact-field-margin-right': n('field_margin_right', 0) + 'px', '--ui-contact-field-margin-bottom': n('field_margin_bottom', 0) + 'px', '--ui-contact-field-margin-left': n('field_margin_left', 0) + 'px',
          '--ui-contact-choice-text-size': n('choice_text_font_size', 14) + 'px', '--ui-contact-choice-text-color': c('choice_text_color', '#000000'), '--ui-contact-choice-link-color': c('choice_link_color', '#4f46e5'),
          '--ui-contact-choice-box-size': n('choice_box_size', 15) + 'px', '--ui-contact-choice-box-bg': c('choice_box_background', '#ffffff'), '--ui-contact-choice-box-border-width': n('choice_box_border_width', 1) + 'px', '--ui-contact-choice-box-border': c('choice_box_border_color', '#b7bfc9'), '--ui-contact-choice-box-radius': n('choice_box_radius', 3) + 'px', '--ui-contact-choice-box-checked': c('choice_checked_background', '#4f46e5'), '--ui-contact-choice-check': c('choice_check_color', '#ffffff'),
          '--ui-contact-choice-margin-top': n('choice_margin_top', 0) + 'px', '--ui-contact-choice-margin-right': n('choice_margin_right', 0) + 'px', '--ui-contact-choice-margin-bottom': n('choice_margin_bottom', 0) + 'px', '--ui-contact-choice-margin-left': n('choice_margin_left', 0) + 'px',
          '--ui-contact-button-bg': c('button_background', '#4f46e5'), '--ui-contact-button-hover-bg': c('button_hover_background', '#4338ca'), '--ui-contact-button-text': c('button_text', '#ffffff'), '--ui-contact-button-hover-text': c('button_hover_text', '#ffffff'), '--ui-contact-button-size': n('button_font_size', 15) + 'px', '--ui-contact-button-weight': n('button_font_weight', 600),
          '--ui-contact-button-border-width': n('button_border_width', 0) + 'px', '--ui-contact-button-border-style': buttonStyle, '--ui-contact-button-border': c('button_border_color', '#4f46e5'),
          '--ui-contact-button-radius-top-left': n('button_radius_top_left', 10) + 'px', '--ui-contact-button-radius-top-right': n('button_radius_top_right', 10) + 'px', '--ui-contact-button-radius-bottom-right': n('button_radius_bottom_right', 10) + 'px', '--ui-contact-button-radius-bottom-left': n('button_radius_bottom_left', 10) + 'px', '--ui-contact-button-radius': n('button_radius_top_left', 10) + 'px',
          '--ui-contact-button-padding-top': n('button_padding_top', 12) + 'px', '--ui-contact-button-padding-right': n('button_padding_right', 18) + 'px', '--ui-contact-button-padding-bottom': n('button_padding_bottom', 12) + 'px', '--ui-contact-button-padding-left': n('button_padding_left', 18) + 'px',
          '--ui-contact-button-margin-top': n('button_margin_top', 0) + 'px', '--ui-contact-button-margin-right': n('button_margin_right', 0) + 'px', '--ui-contact-button-margin-bottom': n('button_margin_bottom', 0) + 'px', '--ui-contact-button-margin-left': n('button_margin_left', 0) + 'px',
          '--ui-contact-link-text-size': n('link_text_font_size', 14) + 'px', '--ui-contact-link-text-weight': n('link_text_font_weight', 400), '--ui-contact-link-text-color': c('link_text_color', '#000000'), '--ui-contact-link-anchor-size': n('link_anchor_font_size', 14) + 'px', '--ui-contact-link-anchor-weight': n('link_anchor_font_weight', 650), '--ui-contact-link-anchor-color': c('link_anchor_color', '#4f46e5'),
          '--ui-contact-message-size': n('message_font_size', 14) + 'px', '--ui-contact-message-weight': n('message_font_weight', 600), '--ui-contact-message-radius': n('message_radius', 9) + 'px', '--ui-contact-success-bg': c('success_background', '#f0fdf4'), '--ui-contact-success-text': c('success_text', '#166534'), '--ui-contact-success-border': c('success_border', '#bbf7d0'), '--ui-contact-error-bg': c('error_background', '#fef2f2'), '--ui-contact-error-text': c('error_text', '#991b1b'), '--ui-contact-error-border': c('error_border', '#fecaca'),
          '--ui-shadow': savDesignShadow(values)
        };
        Object.keys(variableMap).forEach(function (property) { root.style.setProperty(property, variableMap[property]); });
        savRefreshContactSeparatorSwatches(root);
        var stepVariables = savDesignStepVariables(values);
        Object.keys(stepVariables).forEach(function (property) { root.style.setProperty(property, stepVariables[property]); });
        if (buttonAlign === 'legacy') {
          root.style.removeProperty('--ui-submit-align'); root.style.removeProperty('--ui-submit-width');
        } else {
          root.style.setProperty('--ui-submit-align', buttonAlign === 'full' ? 'stretch' : buttonAlign);
          root.style.setProperty('--ui-submit-width', buttonAlign === 'full' ? '100%' : 'auto');
        }
        if (hoverBorder) root.style.setProperty('--ui-submit-hover-border', hoverBorder);
        else root.style.removeProperty('--ui-submit-hover-border');
        var card = root.querySelector('.ui-contact-card');
        if (card) {
          card.style.setProperty('border-style', borderStyle, 'important');
          card.style.setProperty('border-radius', n('main_radius_top_left', 18) + 'px ' + n('main_radius_top_right', 18) + 'px ' + n('main_radius_bottom_right', 18) + 'px ' + n('main_radius_bottom_left', 18) + 'px', 'important');
        }
        var head = root.querySelector('.ui-head');
        if (head) head.style.setProperty('text-align', align, 'important');
        var title = root.querySelector('.ui-head h2');
        if (title) { title.style.setProperty('font-size', n('title_font_size', 29) + 'px', 'important'); title.style.setProperty('font-weight', n('title_font_weight', 750), 'important'); title.style.setProperty('color', c('title_color', '#111827'), 'important'); }
        var subtitle = root.querySelector('.ui-head p');
        if (subtitle) { subtitle.style.setProperty('font-size', n('subtitle_font_size', 15) + 'px', 'important'); subtitle.style.setProperty('font-weight', n('subtitle_font_weight', 400), 'important'); subtitle.style.setProperty('color', c('subtitle_color', '#6b7280'), 'important'); }
        root.querySelectorAll('.ui-contact-field').forEach(function (field) { field.style.margin = n('field_margin_top', 0) + 'px ' + n('field_margin_right', 0) + 'px ' + n('field_margin_bottom', 0) + 'px ' + n('field_margin_left', 0) + 'px'; });
        root.querySelectorAll('.ui-contact-field input:not([type="radio"]):not([type="checkbox"]),.ui-contact-field textarea,.ui-contact-field select,.ui-contact .ui-enhanced-select-trigger').forEach(function (field) {
          // The shared phone styles use the design variables to join both controls.
          if (field.closest('.ui-phone-control')) return;
          field.style.setProperty('border-width', n('field_border_width_top', 1) + 'px ' + n('field_border_width_right', 1) + 'px ' + n('field_border_width_bottom', 1) + 'px ' + n('field_border_width_left', 1) + 'px', 'important');
          field.style.setProperty('border-style', fieldStyle, 'important');
          field.style.setProperty('border-radius', n('field_radius_top_left', 10) + 'px ' + n('field_radius_top_right', 10) + 'px ' + n('field_radius_bottom_right', 10) + 'px ' + n('field_radius_bottom_left', 10) + 'px', 'important');
        });
        var submit = root.querySelector('.ui-submit');
        if (submit) {
          submit.style.setProperty('border-style', buttonStyle, 'important');
          submit.style.setProperty('border-radius', n('button_radius_top_left', 10) + 'px ' + n('button_radius_top_right', 10) + 'px ' + n('button_radius_bottom_right', 10) + 'px ' + n('button_radius_bottom_left', 10) + 'px', 'important');
          submit.style.setProperty('margin', '0', 'important');
        }
        var submitSpacing = root.querySelector('.ui-submit-spacing');
        if (submitSpacing) {
          submitSpacing.style.setProperty('margin', n('button_margin_top', 0) + 'px ' + n('button_margin_right', 0) + 'px ' + n('button_margin_bottom', 0) + 'px ' + n('button_margin_left', 0) + 'px', 'important');
        }
      });
    }

    function savDesignManagerPreviewPrefix() {
      if (savDesignPreviewType === 'account') return 'account';
      if (savDesignPreviewType === 'post-submission') return 'post-submission';
      if (savDesignSurfaceType(savDesignPreviewType) === 'contact') return 'contact';
      if (savDesignPreviewType === 'popup') return 'popup';
      return savDesignPreviewType === 'login' ? 'login' : 'reg';
    }

    function savDesignSetManagerPreviewStatus(message, busy) {
      if (!savDesignManagerRoot) return;
      var shell = savDesignManagerRoot.querySelector('[data-sav-design-live-preview-shell]');
      var loading = savDesignManagerRoot.querySelector('[data-sav-design-live-preview-loading]');
      if (shell) shell.setAttribute('aria-busy', busy ? 'true' : 'false');
      if (loading) {
        loading.textContent = message || '';
        loading.hidden = !message;
      }
    }

    function savCollectDesignContactPreviewSettings(formId) {
      var editor = document.querySelector('[data-form-designer-panel="contact"]');
      var form = editor && editor.closest('form');
      var selected = editor && editor.querySelector('[name="hmdia_contact_edit_id"]');
      if (!form || (selected ? selected.value : '0') !== formId) return '';

      var params = new URLSearchParams();
      new FormData(form).forEach(function (value, name) {
        if (typeof value === 'string' && /^hmdia_contact\[(fields|fields_present|title|subtitle|button)\]/.test(name)) {
          params.append(name, value);
        }
      });
      return params.toString();
    }

    function savDesignLoadManagerPreview(requestVersion) {
      if (!savDesignManagerRoot || !window.HMDIA_Registration_Admin || !HMDIA_Registration_Admin.ajaxUrl || !HMDIA_Registration_Admin.formPreviewNonce || !HMDIA_Registration_Admin.accountPreviewNonce) {
        savDesignSetManagerPreviewStatus('Preview could not be loaded.', false);
        return;
      }
      var activePanel = savDesignPanel(savDesignActiveTemplate) || savDesignManagerRoot.querySelector('[data-sav-design-template-panel]:not([hidden]):not(.is-blueprint)');
      var frame = savDesignManagerRoot.querySelector('[data-sav-design-live-preview-frame]');
      var shell = savDesignManagerRoot.querySelector('[data-sav-design-live-preview-shell]');
      if (!activePanel || !frame) {
        savDesignSetManagerPreviewStatus('Preview could not be loaded.', false);
        return;
      }
      if (typeof requestVersion !== 'number') requestVersion = ++savDesignManagerPreviewVersion;
      if (savDesignManagerPreviewController && typeof savDesignManagerPreviewController.abort === 'function') savDesignManagerPreviewController.abort();
      savDesignManagerPreviewController = typeof AbortController !== 'undefined' ? new AbortController() : null;
      var requestController = savDesignManagerPreviewController;
      var prefix = savDesignManagerPreviewPrefix();
      var labels = { reg: 'Registration form preview', login: 'Login form preview', account: 'Account page preview', popup: 'Popup form preview', contact: 'Contact form preview', 'post-submission': savDesignText('postSubmissionPreviewTitle', 'Post Submission form preview') };
      frame.hidden = true;
      frame.setAttribute('data-preview-prefix', prefix);
      frame.setAttribute('title', prefix === 'contact' ? savDesignText('contactPreviewTitle', 'Contact form preview: %s').replace('%s', savDesignSurfaceLabel(savDesignPreviewType)) : labels[prefix]);
      if (shell) shell.setAttribute('data-preview-prefix', prefix);
      savDesignSetManagerPreviewStatus(savDesignManagerPreviewCommittedVersion ? 'Updating preview…' : 'Loading preview…', true);

      var body = new URLSearchParams();
      body.set('design_examples', '1');
      var accountPreview = prefix === 'account';
      var contactPreview = prefix === 'contact';
      var popupPreview = prefix === 'popup';
      var previewDevice = savDesignManagerRoot.querySelector('[data-sav-design-preview-stage].is-mobile') ? 'mobile' : 'desktop';
      body.set('action', accountPreview ? 'hmdia_registration_account_preview' : 'hmdia_registration_form_preview');
      body.set('nonce', accountPreview ? HMDIA_Registration_Admin.accountPreviewNonce : HMDIA_Registration_Admin.formPreviewNonce);
      body.set('device', previewDevice);
      if (!accountPreview) body.set('prefix', prefix);
      if (prefix === 'reg' && registrationEditorId) body.set('hmdia_reg_edit_id', registrationEditorId.value);
      if (popupPreview) body.set('variant', savDesignManagerPopupVariant);
      if (contactPreview) {
        var contactId = savDesignPreviewType === 'contact' ? '0' : savDesignPreviewType.slice('contact-'.length);
        if (contactId !== '0') body.set('hmdia_contact_preview_id', contactId);
        body.set('settings', savCollectDesignContactPreviewSettings(contactId));
      } else if (savCurrentFormPreviewSettings[prefix]) {
        var settingsPrefix = popupPreview && savDesignManagerPopupVariant === 'registration' ? 'reg' : 'login';
        body.set('settings', savCurrentFormPreviewSettings[prefix](settingsPrefix));
      }
      body.set('design', JSON.stringify(savDesignPanelValues(activePanel)));
      fetch(HMDIA_Registration_Admin.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
        body: body.toString(),
        signal: requestController ? requestController.signal : undefined
      }).then(function (response) { return response.json(); }).then(function (payload) {
        if (requestVersion !== savDesignManagerPreviewVersion || prefix !== savDesignManagerPreviewPrefix()) return;
        if (!payload || !payload.success || !payload.data || !payload.data.html) throw new Error('Preview unavailable');
        savDesignManagerPreviewCommittedVersion = requestVersion;
        frame.setAttribute('data-sav-design-preview-version', String(requestVersion));
        frame.srcdoc = payload.data.html;
      }).catch(function (error) {
        if (requestVersion !== savDesignManagerPreviewVersion) return;
        if (error && error.name === 'AbortError') return;
        savDesignSetManagerPreviewStatus('Preview could not be loaded.', false);
      });
    }

    function savDesignRefreshManagerPreview(delay) {
      if (!savDesignManagerRoot) return;
      var targets = savDesignUpdatePreviewTargets() || [];
      var requestVersion = ++savDesignManagerPreviewVersion;
      if (savDesignManagerPreviewTimer) window.clearTimeout(savDesignManagerPreviewTimer);
      if (savDesignManagerPreviewController && typeof savDesignManagerPreviewController.abort === 'function') {
        savDesignManagerPreviewController.abort();
        savDesignManagerPreviewController = null;
      }
      savDesignManagerPreviewLoadedVersion = 0;
      if (!targets.length) { savDesignSetManagerPreviewStatus('', false); return; }
      savDesignManagerPreviewTimer = window.setTimeout(function () {
        savDesignManagerPreviewTimer = null;
        savDesignLoadManagerPreview(requestVersion);
      }, typeof delay === 'number' ? Math.max(0, delay) : 160);
    }

    function savDesignRefreshAllPreviews() {
      savDesignRefreshManagerPreview(0);
      savDesignApplyContactPreview();
      savScheduleAccountPreview();
      savDesignRefreshAuthPreviews();
    }

    var savDesignActiveTemplate = '';
    var savDesignPreviewType = 'registration';
    var savDesignManagerPopupVariant = 'login';
    var savDesignPreviewTimer = null;
    var savDesignManagerPreviewTimer = null;
    var savDesignManagerPreviewController = null;
    var savDesignManagerPreviewVersion = 0;
    var savDesignManagerPreviewCommittedVersion = 0;
    var savDesignManagerPreviewLoadedVersion = 0;
    var savDesignInitiallyProtected = {};

    var savDesignDraftTargets = {};
    var savDesignApplyMenus = [];
    var savDesignI18n = {};
    var savDesignDefaultValues = {};
    var savDesignStepTargets = [];
    try { savDesignI18n = JSON.parse(savDesignManagerRoot ? savDesignManagerRoot.getAttribute('data-sav-design-i18n') || '{}' : '{}'); } catch (savDesignI18nError) {}
    if (savDesignManagerRoot) {
      try { savDesignDefaultValues = JSON.parse(savDesignManagerRoot.getAttribute('data-sav-design-default-values') || '{}'); } catch (savDesignDefaultsError) {}
      try {
        var savedStepTargets = JSON.parse(savDesignManagerRoot.getAttribute('data-hmdia-design-step-targets') || '[]');
        if (Array.isArray(savedStepTargets)) savDesignStepTargets = savedStepTargets;
      } catch (savDesignStepTargetError) {}
    }

    function savDesignText(key, fallback) {
      return savDesignI18n && typeof savDesignI18n[key] === 'string' ? savDesignI18n[key] : fallback;
    }

    function savDesignSurfaceLabel(surface) {
      if (Object.prototype.hasOwnProperty.call(savDesignContactLabels, surface)) return savDesignContactLabels[surface];
      var option = savDesignManagerRoot && savDesignManagerRoot.querySelector('[data-sav-design-apply-to] option[value="' + surface + '"]');
      if (option) return String(option.textContent || '').trim();
      var button = savDesignManagerRoot && savDesignManagerRoot.querySelector('[data-sav-design-preview-type="' + surface + '"]');
      return button ? String(button.textContent || '').trim() : savDesignText(surface, surface.charAt(0).toUpperCase() + surface.slice(1));
    }

    function savDesignCloseApplyMenus(restoreFocus) {
      savDesignApplyMenus.forEach(function (item) {
        if (item.menu.hidden) return;
        item.menu.hidden = true;
        item.trigger.setAttribute('aria-expanded', 'false');
        item.wrapper.appendChild(item.menu);
        if (restoreFocus && item.trigger.isConnected) item.trigger.focus();
      });
    }

    function savDesignSyncApplyControl(panel) {
      if (!panel) return;
      var id = panel.getAttribute('data-sav-design-template-panel');
      var targets = savDesignTargetsForId(id);
      var select = panel.querySelector('[data-sav-design-apply-to]');
      if (select) Array.prototype.forEach.call(select.options, function (option) { option.selected = targets.indexOf(option.value) !== -1; });
      savDesignApplyMenus.forEach(function (item) {
        if (item.id !== id) return;
        item.menu.querySelectorAll('input[type="checkbox"]').forEach(function (checkbox) { checkbox.checked = targets.indexOf(checkbox.value) !== -1; });
        var displayed = Array.prototype.filter.call(select.options, function (option) { return option.selected; });
        var contactTemplate = savDesignTemplateType(panel) === 'contact';
        item.value.textContent = displayed.length ? displayed.map(function (option) { return option.textContent; }).join(', ') : (contactTemplate ? savDesignText('selectContactForms', 'Select contact forms') : savDesignText('selectForms', 'Select forms'));
        item.value.classList.toggle('is-placeholder', !displayed.length);
      });
    }

    function savDesignChangeTargets(panel, requested) {
      var id = panel.getAttribute('data-sav-design-template-panel');
      var previous = savDesignTargetsForId(id);
      var type = savDesignTemplateType(panel);
      var targets = savDesignNormalizeTargets(requested).filter(function (target) { return savDesignSurfaceType(target) === type; });
      if (type === 'contact') {
        var hidden = previous.filter(function (target) { return !Object.prototype.hasOwnProperty.call(savDesignContactLabels, target); });
        targets = savDesignNormalizeTargets(targets.concat(hidden));
      }
      if (targets.indexOf('global') !== -1 && targets.length > 1) {
        targets = previous.indexOf('global') === -1 ? ['global'] : targets.filter(function (target) { return target !== 'global'; });
      }
      savDesignDraftTargets[id] = targets;
      savDesignTemplatePanels().forEach(function (otherPanel) {
        var otherId = otherPanel.getAttribute('data-sav-design-template-panel');
        if (otherId !== id && otherId !== 'hmdia-default') {
          savDesignDraftTargets[otherId] = savDesignTargetsForId(otherId).filter(function (target) { return targets.indexOf(target) === -1; });
        }
        savDesignSyncApplyControl(otherPanel);
      });
      savDesignUpdateUsage();
      savDesignUpdatePreviewTargets();
      savDesignMarkDirty();
      savDesignSchedulePreviews();
    }

    function savDesignInitializeApplyControl(panel) {
      if (!panel) return;
      var select = panel.querySelector('select[multiple][data-sav-design-apply-to]');
      if (!select || select.getAttribute('data-sav-design-enhanced') === '1') return;
      var id = panel.getAttribute('data-sav-design-template-panel');
      if (panel.getAttribute('data-sav-design-template-builtin') === '1') return;
      var targets = savDesignTargetsForId(id);
      savDesignDraftTargets[id] = targets;
      select.setAttribute('data-sav-design-enhanced', '1');
      var wrapper = document.createElement('div'); wrapper.className = 'sav-design-apply-control';
      var trigger = document.createElement('button'); trigger.type = 'button'; trigger.className = 'sav-design-apply-trigger';
      var value = document.createElement('span'); value.id = 'sav-design-apply-value-' + id;
      var chevron = document.createElement('span'); chevron.className = 'sav-design-apply-chevron'; chevron.setAttribute('aria-hidden', 'true');
      trigger.appendChild(value); trigger.appendChild(chevron);
      var menu = document.createElement('div'); menu.id = 'sav-design-apply-menu-' + id; menu.className = 'sav-design-apply-menu'; menu.hidden = true; menu.setAttribute('role', 'group');
      var label = select.closest('label'); var title = label && (label.querySelector('.sav-option-label-line>span') || label.querySelector('span'));
      if (title) { title.id = 'sav-design-apply-label-' + id; trigger.setAttribute('aria-labelledby', title.id + ' ' + value.id); menu.setAttribute('aria-labelledby', title.id); }
      trigger.setAttribute('aria-expanded', 'false'); trigger.setAttribute('aria-controls', menu.id);
      Array.prototype.forEach.call(select.options, function (option) {
        var row = document.createElement('label'); row.className = 'sav-design-apply-option';
        var checkbox = document.createElement('input'); checkbox.type = 'checkbox'; checkbox.value = option.value; checkbox.checked = targets.indexOf(option.value) !== -1;
        var copy = document.createElement('span'); copy.textContent = option.textContent;
        row.appendChild(checkbox); row.appendChild(copy); menu.appendChild(row);
        row.addEventListener('mousedown', function (event) {
          // Keep the portalled menu focused until the row's click reaches the checkbox.
          if (event.target !== checkbox) event.preventDefault();
        });
        row.addEventListener('click', function (event) {
          if (event.target === checkbox) return;
          event.preventDefault();
          checkbox.focus({ preventScroll: true });
          checkbox.click();
        });
        checkbox.addEventListener('change', function () {
          var next = savDesignTargetsForId(id).filter(function (target) { return target !== checkbox.value; });
          if (checkbox.checked) next.push(checkbox.value);
          savDesignChangeTargets(panel, next);
        });
      });
      function position() {
        if (menu.hidden) return;
        var rect = trigger.getBoundingClientRect(); var viewportWidth = document.documentElement.clientWidth; var viewportHeight = window.innerHeight;
        var width = Math.min(Math.max(rect.width, 240), viewportWidth - 24);
        var rtl = window.getComputedStyle(trigger).direction === 'rtl';
        var left = Math.max(12, Math.min(rtl ? rect.right - width : rect.left, viewportWidth - width - 12));
        menu.style.width = width + 'px'; menu.style.left = left + 'px';
        var below = viewportHeight - rect.bottom - 18; var above = rect.top - 18;
        var useAbove = below < 230 && above > below;
        menu.style.maxHeight = Math.max(90, Math.min(286, useAbove ? above : below)) + 'px';
        menu.style.top = useAbove ? 'auto' : rect.bottom + 6 + 'px';
        menu.style.bottom = useAbove ? viewportHeight - rect.top + 6 + 'px' : 'auto';
      }
      function open() {
        savDesignCloseApplyMenus(false); document.body.appendChild(menu); menu.hidden = false; trigger.setAttribute('aria-expanded', 'true'); position();
        var first = menu.querySelector('input:checked') || menu.querySelector('input'); if (first) first.focus();
      }
      trigger.addEventListener('click', function () { menu.hidden ? open() : savDesignCloseApplyMenus(false); });
      trigger.addEventListener('keydown', function (event) { if (event.key === 'ArrowDown' || event.key === 'ArrowUp') { event.preventDefault(); open(); } });
      menu.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') { event.preventDefault(); savDesignCloseApplyMenus(true); return; }
        if (['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(event.key) === -1) return;
        var inputs = Array.prototype.slice.call(menu.querySelectorAll('input')); var index = inputs.indexOf(document.activeElement);
        var next = event.key === 'Home' ? 0 : (event.key === 'End' ? inputs.length - 1 : (index + (event.key === 'ArrowDown' ? 1 : -1) + inputs.length) % inputs.length);
        if (inputs[next]) { event.preventDefault(); inputs[next].focus(); }
      });
      menu.addEventListener('focusout', function (event) { if (!menu.hidden && !menu.contains(event.relatedTarget) && event.relatedTarget !== trigger) savDesignCloseApplyMenus(false); });
      wrapper.appendChild(trigger); wrapper.appendChild(menu); select.parentNode.insertBefore(wrapper, select.nextSibling);
      select.classList.add('sav-design-apply-native'); select.hidden = true;
      savDesignApplyMenus.push({ id: id, menu: menu, trigger: trigger, value: value, wrapper: wrapper, position: position });
      select.addEventListener('change', function () { savDesignChangeTargets(panel, Array.prototype.filter.call(select.options, function (option) { return option.selected; }).map(function (option) { return option.value; })); });
      savDesignSyncApplyControl(panel);
    }

    function savDesignPreviewTargets() {
      var panel = savDesignPanel(savDesignActiveTemplate);
      if (!panel) return [];
      var id = panel.getAttribute('data-sav-design-template-panel');
      var type = savDesignTemplateType(panel);
      var order = type === 'account' ? ['account'] : (type === 'contact' ? Object.keys(savDesignContactLabels) : ['registration', 'login', 'popup']);
      if (panel.getAttribute('data-sav-design-template-builtin') === '1') {
        var assigned = order.filter(function (surface) {
          return surface === 'popup' ? (savDesignResolveTemplateId('popup', 'login') === id || savDesignResolveTemplateId('popup', 'registration') === id) : savDesignResolveTemplateId(surface, surface) === id;
        });
        return assigned.length ? assigned : order;
      }
      var targets = savDesignTargetsForId(id);
      return targets.indexOf('global') !== -1 ? order : order.filter(function (surface) { return targets.indexOf(surface) !== -1; });
    }

    function savDesignUpdatePreviewTargets() {
      if (!savDesignManagerRoot) return;
      var targets = savDesignPreviewTargets();
      if (targets.indexOf(savDesignPreviewType) === -1) savDesignPreviewType = targets[0] || '';
      var activePanel = savDesignPanel(savDesignActiveTemplate);
      var scaleType = savDesignTemplateType(activePanel);
      if (activePanel) {
        var stepsSection = activePanel.querySelector('[data-hmdia-design-steps]');
        if (stepsSection) stepsSection.hidden = savDesignStepTargets.indexOf(savDesignPreviewType) === -1;
      }
      savDesignManagerRoot.querySelectorAll('[data-sav-design-preview-type]').forEach(function (button) {
        var surface = button.getAttribute('data-sav-design-preview-type'); var active = surface === savDesignPreviewType;
        button.hidden = targets.indexOf(surface) === -1; button.disabled = button.hidden; button.classList.toggle('active', active); button.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
      var regularPreviewChoices = savDesignManagerRoot.querySelector('[data-hmdia-design-regular-preview-choices]');
      if (regularPreviewChoices) regularPreviewChoices.hidden = scaleType === 'contact' || !targets.length;
      if (savDesignContactPreviewSelect) {
        var contactTargets = scaleType === 'contact' ? targets : [];
        var contactPreviewChoice = savDesignContactPreviewSelect.closest('[data-hmdia-design-contact-preview-choice]');
        contactPreviewChoice.hidden = !contactTargets.length;
        var optionValues = Array.prototype.map.call(savDesignContactPreviewSelect.options, function (option) { return option.value; });
        if (optionValues.join(',') !== contactTargets.join(',')) {
          savDesignContactPreviewSelect.textContent = '';
          contactTargets.forEach(function (surface) {
            var option = document.createElement('option');
            option.value = surface;
            option.textContent = savDesignSurfaceLabel(surface);
            savDesignContactPreviewSelect.appendChild(option);
          });
        }
        if (contactTargets.length) {
          savDesignContactPreviewSelect.value = savDesignPreviewType;
          Array.prototype.forEach.call(savDesignContactPreviewSelect.options, function (option) {
            option.toggleAttribute('selected', option.value === savDesignPreviewType);
          });
        }
      }
      savDesignManagerRoot.querySelectorAll('[data-sav-design-preview-device]').forEach(function (button) { button.disabled = !targets.length; });
      var variants = ['login', 'registration'];
      if (savDesignActiveTemplate === 'hmdia-default') {
        var assignedVariants = variants.filter(function (variant) { return savDesignResolveTemplateId('popup', variant) === savDesignActiveTemplate; });
        if (assignedVariants.length) variants = assignedVariants;
      }
      if (variants.indexOf(savDesignManagerPopupVariant) === -1) savDesignManagerPopupVariant = variants[0] || 'login';
      var variantGroup = savDesignManagerRoot.querySelector('[data-sav-design-popup-variants]');
      if (variantGroup) variantGroup.hidden = savDesignPreviewType !== 'popup';
      savDesignManagerRoot.querySelectorAll('[data-sav-design-popup-variant]').forEach(function (button) {
        var variant = button.getAttribute('data-sav-design-popup-variant');
        var active = variant === savDesignManagerPopupVariant;
        button.disabled = variants.indexOf(variant) === -1;
        button.classList.toggle('active', active); button.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
      var stage = savDesignManagerRoot.querySelector('[data-sav-design-preview-stage]');
      var shell = savDesignManagerRoot.querySelector('[data-sav-design-live-preview-shell]');
      var empty = stage && stage.querySelector('[data-sav-design-preview-empty]');
      if (stage && !empty) {
        empty = document.createElement('div'); empty.className = 'sav-design-preview-empty'; empty.setAttribute('data-sav-design-preview-empty', ''); empty.setAttribute('role', 'status');
        var heading = document.createElement('strong'); var copy = document.createElement('p'); empty.appendChild(heading); empty.appendChild(copy); stage.appendChild(empty);
      }
      if (shell) shell.hidden = !targets.length;
      if (empty) {
        empty.hidden = !!targets.length;
        var messages = scaleType === 'account' ? ['accountNoPreviewTitle', 'accountNoPreview'] : ['noPreviewTitle', 'noPreview'];
        empty.querySelector('strong').textContent = savDesignText(messages[0], 'Choose where to apply this template');
        empty.querySelector('p').textContent = savDesignText(messages[1], 'Select one or more forms in Apply to to preview this design.');
      }
      return targets;
    }

    function savDesignTemplatePanels() {
      if (!savDesignManagerRoot) return [];
      return Array.prototype.filter.call(savDesignManagerRoot.querySelectorAll('[data-sav-design-template-panel]'), function (panel) {
        return !panel.classList.contains('is-blueprint') && panel.getAttribute('data-sav-design-template-panel') !== '__ID__';
      });
    }

    function savDesignTemplateName(id) {
      var panel = savDesignPanel(id);
      var input = panel ? panel.querySelector('[data-sav-design-template-name]') : null;
      var initial = savDesignInitialState && savDesignInitialState.templates ? savDesignInitialState.templates[id] : null;
      return (input ? input.value.trim() : initial && initial.name) || savDesignText('untitled', 'Untitled template');
    }

    function savDesignUsage() {
      var usage = {};
      var assignments = savDesignDraftAssignments();
      function add(id, label) { if (!usage[id]) usage[id] = []; if (usage[id].indexOf(label) === -1) usage[id].push(label); }
      ['registration', 'login', 'account'].concat(Object.keys(savDesignContactLabels)).forEach(function (surface) {
        add(savDesignResolveTemplateId(surface, surface), savDesignSurfaceLabel(surface));
      });
      if (assignments.popup && assignments.popup.mode === 'inherit') {
        var loginId = savDesignResolveTemplateId('popup', 'login'); var registrationId = savDesignResolveTemplateId('popup', 'registration');
        if (loginId === registrationId) add(loginId, savDesignSurfaceLabel('popup'));
        else {
          add(loginId, savDesignSurfaceLabel('popup') + ' (' + savDesignSurfaceLabel('login') + ')');
          add(registrationId, savDesignSurfaceLabel('popup') + ' (' + savDesignSurfaceLabel('registration') + ')');
        }
      } else add(savDesignResolveTemplateId('popup', savDesignManagerPopupVariant), savDesignSurfaceLabel('popup'));
      return usage;
    }

    function savDesignCaptureStoredAssignments() {
      savDesignInitiallyProtected = {};
      Object.keys(savDesignInitialState && savDesignInitialState.assignments || {}).forEach(function (surface) {
        var assignment = savDesignInitialState.assignments[surface] || {};
        if (assignment.mode === 'template' && assignment.template_id) savDesignInitiallyProtected[assignment.template_id] = true;
      });
      if (savDesignInitialState && savDesignInitialState.global_template_id) savDesignInitiallyProtected[savDesignInitialState.global_template_id] = true;
    }

    function savDesignWritePayload() {
      if (!savDesignPayloadField) return;
      var templates = {};
      var initialTemplates = savDesignInitialState && savDesignInitialState.templates ? savDesignInitialState.templates : {};
      var globalId = '';
      savDesignTemplatePanels().slice(0, savDesignCapacity()).forEach(function (panel) {
        var id = String(panel.getAttribute('data-sav-design-template-panel') || '');
        if (!id) return;
        var existing = initialTemplates[id] || {};
        var builtin = panel.getAttribute('data-sav-design-template-builtin') === '1';
        var targets = builtin ? [] : savDesignTargetsForId(id);
        if (targets.indexOf('global') !== -1) globalId = id;
        templates[id] = Object.assign({}, existing, {
          id: id,
          name: savDesignTemplateName(id).slice(0, 80),
          type: savDesignTemplateType(panel),
          values: savDesignPanelValues(panel),
          builtin: builtin ? 1 : 0,
          revision: Math.max(1, parseInt(existing.revision, 10) || 1),
          apply_to: targets
        });
      });
      // Keep saved assignments and their legacy snapshots intact. The server
      // reconciles explicit Apply-to edits independently at the actual save.
      var assignments = savDesignInitialState && savDesignInitialState.assignments ? JSON.parse(JSON.stringify(savDesignInitialState.assignments)) : {};
      savDesignPayloadField.value = JSON.stringify({
        schema: 1,
        manager_version: savDesignInitialState && savDesignInitialState.manager_version,
        global_template_id: globalId,
        base_hash: savDesignInitialState && savDesignInitialState.base_hash || '',
        revision: Math.max(1, parseInt(savDesignInitialState && savDesignInitialState.revision, 10) || 1),
        templates: templates,
        assignments: assignments
      });
    }

    function savDesignMarkDirty() {
      savDesignWritePayload();
      if (savDesignPayloadField) savDesignPayloadField.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function savDesignSetWidthConstraints(panel, clamp) {
      if (!panel) return;
      var width = panel.querySelector('[data-sav-design-value="width"]');
      var unit = panel.querySelector('[data-sav-design-value="width_unit"]');
      if (!width || !unit) return;
      var percent = unit.value === '%';
      width.min = percent ? '20' : '240';
      width.max = percent ? '100' : '1200';
      if (clamp) {
        var value = parseInt(width.value, 10);
        if (isNaN(value)) value = percent ? 100 : 460;
        width.value = Math.max(parseInt(width.min, 10), Math.min(parseInt(width.max, 10), value));
      }
    }

    function savDesignUpdateCapacity() {
      if (!savDesignManagerRoot) return;
      var full = savDesignTemplatePanels().length >= savDesignCapacity();
      var add = savDesignManagerRoot.querySelector('[data-sav-design-add]');
      add.disabled = full;
      add.title = full ? savDesignText('capacityLimit', 'The design template limit has been reached.') : '';
      document.querySelectorAll('[data-sav-design-duplicate],[data-sav-design-duplicate-assigned]').forEach(function (button) {
        button.disabled = full;
        if (full) button.title = savDesignText('capacityLimit', 'The design template limit has been reached.');
        else if (button.title === savDesignText('capacityLimit', 'The design template limit has been reached.')) button.title = '';
      });
    }

    function savDesignUpdateUsage() {
      if (!savDesignManagerRoot) return;
      var usage = savDesignUsage();
      savDesignTemplatePanels().forEach(function (panel) {
        var id = panel.getAttribute('data-sav-design-template-panel');
        var used = usage[id] || [];
        var targets = savDesignTargetsForId(id);
        var sidebarSummary = document.getElementById('sav-design-tab-usage-' + id);
        if (sidebarSummary) {
          sidebarSummary.textContent = used.length
            ? savDesignText('sidebarAssignedTo', 'Assigned to: %s').replace('%s', function () { return used.join(', '); })
            : savDesignText('sidebarNotAssigned', 'Not assigned');
        }
        var notice = panel.querySelector('[data-sav-design-usage]');
        if (notice) {
          var copy = notice.querySelector('[data-sav-design-usage-copy]') || notice.querySelector('p');
          var badges = notice.querySelector('[data-sav-design-usage-badges]');
          if (!badges) { badges = document.createElement('div'); badges.className = 'sav-design-usage-badges'; badges.setAttribute('data-sav-design-usage-badges', ''); notice.appendChild(badges); }
          notice.classList.remove('is-warning'); notice.classList.add('is-info');
          if (copy) copy.textContent = used.length ? savDesignText('appliedToLabel', 'Applied to:') : savDesignText('notApplied', 'Not applied to any forms.');
          badges.textContent = '';
          used.forEach(function (label) {
            var badge = document.createElement('span'); badge.className = 'sav-design-usage-badge'; badge.textContent = label; badges.appendChild(badge);
          });
          badges.hidden = !used.length;
        }
        savDesignUpdateControlVisibility(panel);
        var remove = panel.querySelector('[data-sav-design-delete]');
        if (remove) {
          var locked = !!targets.length || !!savDesignInitiallyProtected[id];
          var busy = savDesignSettingsBusy();
          remove.disabled = busy;
          remove.setAttribute('aria-disabled', locked || busy ? 'true' : 'false');
          remove.title = locked ? savDesignText('deleteInUseTitle', 'This template is still in use') : savDesignText('deleteTemplate', 'Delete this template');
        }
      });
      savDesignUpdateCapacity();
    }

    function savDesignUpdateControlVisibility(panel) {
      if (!panel || savDesignTemplateType(panel) === 'account') return;
      var targets = savDesignTargetsForId(panel.getAttribute('data-sav-design-template-panel'));
      var contactOnly = savDesignTemplateType(panel) === 'contact';
      var signInText = !targets.length || targets.some(function (target) { return ['global', 'login', 'popup'].indexOf(target) !== -1; });
      var registrationLinks = !targets.length || targets.some(function (target) { return ['global', 'registration', 'popup'].indexOf(target) !== -1; });
      panel.querySelectorAll('[data-sav-design-links-group],[data-sav-design-contact-muted]').forEach(function (control) { control.hidden = contactOnly; });
      panel.querySelectorAll('[data-sav-design-forms-main-text],[data-sav-design-signin-icons]').forEach(function (control) { control.hidden = contactOnly || !signInText; });
      panel.querySelectorAll('[data-sav-design-choice-link]').forEach(function (control) { control.hidden = contactOnly || !registrationLinks; });
    }

    function savDesignActivateTemplate(id, focusName) {
      if (!savDesignManagerRoot || !savDesignPanel(id)) id = savDesignPanel('hmdia-default') ? 'hmdia-default' : (savDesignTemplatePanels()[0] ? savDesignTemplatePanels()[0].getAttribute('data-sav-design-template-panel') : '');
      if (!id) return;
      savDesignCloseApplyMenus(false);
      savDesignActiveTemplate = id;
      savDesignManagerRoot.querySelectorAll('[data-sav-design-template-tab]').forEach(function (tab) {
        var active = tab.getAttribute('data-sav-design-template-tab') === id;
        tab.classList.toggle('active', active);
        tab.setAttribute('aria-selected', active ? 'true' : 'false');
        tab.tabIndex = active ? 0 : -1;
      });
      savDesignTemplatePanels().forEach(function (panel) {
        var active = panel.getAttribute('data-sav-design-template-panel') === id;
        panel.hidden = !active;
        panel.classList.toggle('active', active);
      });
      var editor = savDesignManagerRoot.querySelector('[data-sav-design-template-editors]');
      if (editor) {
        editor.scrollTop = 0;
        savSyncPreviewDrawerButtons(savDesignManagerRoot.querySelector('[data-sav-design-preview-pane]'));
      }
      savDesignSetWidthConstraints(savDesignPanel(id), false);
      savDesignUpdatePreviewTargets();
      savDesignRefreshManagerPreview(0);
      try { savWriteViewState('savDesignTemplate', id); } catch (e) {}
      if (focusName) {
        var input = savDesignPanel(id).querySelector('[data-sav-design-template-name]');
        if (input && !input.readOnly) window.setTimeout(function () { input.focus(); input.select(); }, 0);
      }
    }

    function savDesignNewId() {
      var bytes = new Uint8Array(12);
      if (window.crypto && typeof window.crypto.getRandomValues === 'function') window.crypto.getRandomValues(bytes);
      else for (var i = 0; i < bytes.length; i += 1) bytes[i] = Math.floor(Math.random() * 256);
      var hex = Array.prototype.map.call(bytes, function (value) { return ('0' + value.toString(16)).slice(-2); }).join('');
      var id = 'tpl-' + hex;
      return savDesignPanel(id) ? savDesignNewId() : id;
    }

    function savDesignCreateListButton(id, name) {
      var button = document.createElement('button');
      button.type = 'button';
      button.id = 'sav-design-tab-' + id;
      button.setAttribute('role', 'tab');
      button.setAttribute('aria-controls', 'sav-design-panel-' + id);
      button.setAttribute('data-sav-design-template-tab', id);

      var title = document.createElement('span');
      title.id = 'sav-design-tab-title-' + id;
      title.className = 'sav-design-template-tab-title';
      title.textContent = name;

      var summary = document.createElement('span');
      summary.id = 'sav-design-tab-usage-' + id;
      summary.className = 'sav-design-template-tab-usage';
      summary.textContent = savDesignText('sidebarNotAssigned', 'Not assigned');

      var badge = document.createElement('span');
      badge.id = 'sav-design-tab-badge-' + id;
      badge.className = 'sav-design-template-badge is-custom';
      badge.textContent = savDesignText('sidebarCustom', 'Custom');

      button.setAttribute('aria-labelledby', title.id);
      button.setAttribute('aria-describedby', summary.id + ' ' + badge.id);
      button.append(title, summary, badge);
      return button;
    }

    function savDesignAddOptions(id, name) {
      var type = savDesignTemplateType(savDesignPanel(id));
      document.querySelectorAll('[data-sav-design-assignment-select]').forEach(function (select) {
        var card = select.closest('[data-sav-design-assignment]');
        if (card && savDesignSurfaceType(card.getAttribute('data-sav-design-assignment')) !== type) return;
        if (Array.prototype.some.call(select.options, function (option) { return option.value === id; })) return;
        var option = document.createElement('option'); option.value = id; option.textContent = name; select.appendChild(option);
      });
    }

    function savDesignCreateTemplate(sourcePanel, assignSurface, requestedType) {
      if (!savDesignManagerRoot || savDesignSettingsBusy() || savDesignTemplatePanels().length >= savDesignCapacity()) return null;
      var type = sourcePanel ? savDesignTemplateType(sourcePanel) : (requestedType || savDesignSurfaceType(assignSurface));
      var blueprintSelectors = { account: '[data-sav-design-account-template-blueprint]', contact: '[data-hmdia-design-contact-template-blueprint]', forms: '[data-sav-design-template-blueprint]' };
      var blueprint = savDesignManagerRoot.querySelector(blueprintSelectors[type]);
      var editors = savDesignManagerRoot.querySelector('[data-sav-design-template-editors]');
      var list = savDesignManagerRoot.querySelector('[data-sav-design-template-list]');
      if (!blueprint || !editors || !list) return null;
      var id = savDesignNewId();
      var shell = document.createElement('div');
      shell.innerHTML = String(blueprint.innerHTML || '').replace(/__ID__|__id__/g, id).trim();
      var panel = shell.firstElementChild;
      if (!panel) return null;
      panel.classList.remove('is-blueprint');
      panel.setAttribute('data-sav-design-template-panel', id);
      panel.setAttribute('data-sav-design-template-builtin', '0');
      panel.setAttribute('data-sav-design-template-type', type);
      panel.hidden = true;
      var sourceName = sourcePanel ? savDesignTemplateName(sourcePanel.getAttribute('data-sav-design-template-panel')) : '';
      var defaultNames = { account: ['newAccountTemplate', 'New Account template'], contact: ['newContactTemplate', 'New Contact Forms template'], forms: ['newTemplate', 'New template'] };
      var name = (sourcePanel ? savDesignText('copyOf', 'Copy of %s').replace('%s', sourceName) : savDesignText(defaultNames[type][0], defaultNames[type][1])).slice(0, 80);
      var nameInput = panel.querySelector('[data-sav-design-template-name]');
      if (nameInput) { nameInput.value = name; nameInput.readOnly = false; }
      var valuesSource = sourcePanel || savDesignPanel(savDesignDefaultTemplate(type));
      if (valuesSource) savDesignSetPanelValues(panel, savDesignPanelValues(valuesSource));
      editors.insertBefore(panel, editors.querySelector('template'));
      list.appendChild(savDesignCreateListButton(id, name));
      savDesignAddOptions(id, name);
      savInitializeColorControls(panel);
      savInitializeAdminSelects(panel);
      savDesignDraftTargets[id] = [];
      savDesignInitializeApplyControl(panel);
      if (assignSurface && savDesignSurfaceType(assignSurface) === type) savDesignChangeTargets(panel, [assignSurface]);
      savDesignSetWidthConstraints(panel, true);
      savDesignActivateTemplate(id, true);
      savDesignUpdateUsage();
      savDesignMarkDirty();
      savDesignRefreshAllPreviews();
      return id;
    }

    var savDesignConfirmModal = null;
    var savDesignInUseModal = null;

    function savDesignSettingsBusy() {
      var form = savDesignManagerRoot && savDesignManagerRoot.closest('form');
      var save = form && form.querySelector('[data-sav-save-settings]');
      return !!((form && (form.getAttribute('aria-busy') === 'true' || form.hasAttribute('inert'))) || (save && save.getAttribute('aria-busy') === 'true'));
    }

    function savDesignDeleteIsProtected(id) {
      return !!(savDesignTargetsForId(id).length || (savDesignUsage()[id] || []).length || savDesignInitiallyProtected[id]);
    }

    function savDesignShowInUseNotice(trigger) {
      if (savDesignSettingsBusy()) return;
      if (!savDesignInUseModal) {
        savDesignInUseModal = document.createElement('div');
        savDesignInUseModal.className = 'sav-design-confirm sav-design-in-use';
        savDesignInUseModal.setAttribute('data-sav-design-in-use', '');
        savDesignInUseModal.hidden = true;
        savDesignInUseModal.innerHTML = '<div class="sav-design-confirm-backdrop" data-sav-design-in-use-close></div><section class="sav-design-confirm-dialog" role="alertdialog" aria-modal="true" aria-labelledby="sav-design-in-use-title" aria-describedby="sav-design-in-use-copy sav-design-in-use-intro sav-design-in-use-steps"><button type="button" class="sav-design-in-use-close" data-sav-design-in-use-close><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button><span class="dashicons dashicons-info" aria-hidden="true"></span><h2 id="sav-design-in-use-title"></h2><p id="sav-design-in-use-copy"></p><p id="sav-design-in-use-intro"></p><ol id="sav-design-in-use-steps"><li></li><li></li><li></li></ol><div class="sav-design-confirm-actions"><button type="button" class="button button-primary" data-sav-design-in-use-ok></button></div></section>';
        savDesignInUseModal.querySelector('#sav-design-in-use-title').textContent = savDesignText('deleteInUseTitle', 'This template is still in use');
        savDesignInUseModal.querySelector('#sav-design-in-use-copy').textContent = savDesignText('deleteInUseCopy', 'You cannot delete this template while it is assigned to forms.');
        savDesignInUseModal.querySelector('#sav-design-in-use-intro').textContent = savDesignText('deleteInUseIntro', 'To delete it:');
        var steps = savDesignInUseModal.querySelectorAll('#sav-design-in-use-steps li');
        steps[0].textContent = savDesignText('deleteInUseStep1', 'Open Apply to and clear all selected options.');
        steps[1].textContent = savDesignText('deleteInUseStep2', 'Click Save Changes to remove the assignments.');
        steps[2].textContent = savDesignText('deleteInUseStep3', 'After saving, click Delete again.');
        savDesignInUseModal.querySelector('button[data-sav-design-in-use-close]').setAttribute('aria-label', savDesignText('close', 'Close'));
        savDesignInUseModal.querySelector('[data-sav-design-in-use-ok]').textContent = savDesignText('ok', 'OK');
        document.body.appendChild(savDesignInUseModal);
      }
      if (!savDesignInUseModal.hidden) return;
      var accountTemplate = savDesignTemplateType(trigger && trigger.closest('[data-sav-design-template-panel]')) === 'account';
      savDesignInUseModal.querySelector('#sav-design-in-use-copy').textContent = accountTemplate
        ? savDesignText('deleteAccountInUseCopy', 'You cannot delete this template while it is applied to Account.')
        : savDesignText('deleteInUseCopy', 'You cannot delete this template while it is assigned to forms.');
      savDesignInUseModal.querySelector('#sav-design-in-use-steps li').textContent = accountTemplate
        ? savDesignText('deleteAccountStep1', 'Open Apply to and clear Account.')
        : savDesignText('deleteInUseStep1', 'Open Apply to and clear all selected options.');
      savDesignCloseApplyMenus(false);
      var previousFocus = trigger || document.activeElement;
      var background = Array.prototype.filter.call(document.body.children, function (element) { return element !== savDesignInUseModal; }).map(function (element) {
        var inert = element.getAttribute('inert');
        element.setAttribute('inert', '');
        return { element: element, inert: inert };
      });
      var wasOpen = document.documentElement.classList.contains('sav-design-confirm-open');
      savDesignInUseModal.hidden = false;
      document.documentElement.classList.add('sav-design-confirm-open');
      var closeControls = savDesignInUseModal.querySelectorAll('[data-sav-design-in-use-close], [data-sav-design-in-use-ok]');
      var ok = savDesignInUseModal.querySelector('[data-sav-design-in-use-ok]');
      function close() {
        savDesignInUseModal.hidden = true;
        background.forEach(function (item) {
          if (item.inert === null) item.element.removeAttribute('inert');
          else item.element.setAttribute('inert', item.inert);
        });
        if (!wasOpen) document.documentElement.classList.remove('sav-design-confirm-open');
        closeControls.forEach(function (control) { control.removeEventListener('click', close); });
        document.removeEventListener('keydown', keydown);
        if (previousFocus && previousFocus.isConnected && !previousFocus.disabled && typeof previousFocus.focus === 'function' && !savDesignSettingsBusy()) previousFocus.focus();
      }
      function keydown(event) {
        if (event.key === 'Escape') { event.preventDefault(); close(); return; }
        if (event.key !== 'Tab') return;
        var buttons = savDesignInUseModal.querySelectorAll('button:not(:disabled)');
        var first = buttons[0]; var last = buttons[buttons.length - 1];
        if (event.shiftKey && (document.activeElement === first || !savDesignInUseModal.contains(document.activeElement))) {
          event.preventDefault(); last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !savDesignInUseModal.contains(document.activeElement))) {
          event.preventDefault(); first.focus();
        }
      }
      closeControls.forEach(function (control) { control.addEventListener('click', close); });
      document.addEventListener('keydown', keydown);
      ok.focus();
    }

    function savDesignConfirmTemplateChange(details, confirmAction) {
      if (!savDesignConfirmModal) {
        savDesignConfirmModal = document.createElement('div');
        savDesignConfirmModal.className = 'sav-design-confirm';
        savDesignConfirmModal.hidden = true;
        savDesignConfirmModal.innerHTML = '<div class="sav-design-confirm-backdrop" data-sav-design-confirm-cancel></div><section class="sav-design-confirm-dialog" role="alertdialog" aria-modal="true" aria-labelledby="sav-design-confirm-title" aria-describedby="sav-design-confirm-copy"><span class="dashicons dashicons-trash" aria-hidden="true"></span><h2 id="sav-design-confirm-title"></h2><p id="sav-design-confirm-copy"></p><div class="sav-design-confirm-actions"><button type="button" class="button" data-sav-design-confirm-cancel></button><button type="button" class="button sav-danger-action" data-sav-design-confirm-action></button></div></section>';
        document.body.appendChild(savDesignConfirmModal);
      }
      var previousFocus = details.trigger || document.activeElement;
      savDesignConfirmModal.querySelector('#sav-design-confirm-title').textContent = details.title;
      savDesignConfirmModal.querySelector('#sav-design-confirm-copy').textContent = details.copy;
      savDesignConfirmModal.querySelector('.dashicons').className = 'dashicons ' + details.icon;
      var cancelButtons = savDesignConfirmModal.querySelectorAll('[data-sav-design-confirm-cancel]');
      var cancelButton = savDesignConfirmModal.querySelector('button[data-sav-design-confirm-cancel]');
      cancelButton.textContent = savDesignText('cancel', 'Cancel');
      var confirmButton = savDesignConfirmModal.querySelector('[data-sav-design-confirm-action]');
      confirmButton.textContent = details.label;
      confirmButton.toggleAttribute('data-sav-design-confirm-reset', details.focusCancel);
      confirmButton.toggleAttribute('data-sav-design-confirm-delete', !details.focusCancel);
      savDesignConfirmModal.hidden = false;
      document.documentElement.classList.add('sav-design-confirm-open');
      function close() {
        savDesignConfirmModal.hidden = true;
        document.documentElement.classList.remove('sav-design-confirm-open');
        cancelButtons.forEach(function (button) { button.removeEventListener('click', close); });
        confirmButton.removeEventListener('click', remove);
        document.removeEventListener('keydown', escape);
        if (previousFocus && previousFocus.isConnected) previousFocus.focus({ preventScroll: true });
      }
      function remove() { close(); confirmAction(); }
      function escape(event) {
        if (event.key === 'Escape') { event.preventDefault(); close(); return; }
        if (event.key !== 'Tab') return;
        var focusable = Array.prototype.slice.call(savDesignConfirmModal.querySelectorAll('.sav-design-confirm-dialog button:not(:disabled)'));
        if (!focusable.length) return;
        var first = focusable[0];
        var last = focusable[focusable.length - 1];
        if (event.shiftKey && (document.activeElement === first || focusable.indexOf(document.activeElement) === -1)) {
          event.preventDefault(); last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || focusable.indexOf(document.activeElement) === -1)) {
          event.preventDefault(); first.focus();
        }
      }
      cancelButtons.forEach(function (button) { button.addEventListener('click', close); });
      confirmButton.addEventListener('click', remove);
      document.addEventListener('keydown', escape);
      (details.focusCancel ? cancelButton : confirmButton).focus();
    }

    function savDesignDeleteTemplate(id) {
      var panel = savDesignPanel(id);
      if (!panel || savDesignSettingsBusy() || id === 'hmdia-default' || panel.getAttribute('data-sav-design-template-builtin') === '1') return;
      var trigger = panel.querySelector('[data-sav-design-delete]');
      if (trigger && trigger.disabled) return;
      if (savDesignDeleteIsProtected(id)) { savDesignShowInUseNotice(trigger); return; }
      savDesignConfirmTemplateChange({
        title: 'Delete design template?',
        copy: '“' + savDesignTemplateName(id) + '” will be removed permanently when you save settings. This action cannot be undone.',
        label: 'Delete template',
        icon: 'dashicons-trash',
        trigger: trigger,
        focusCancel: false
      }, function () {
        if (!panel.isConnected || savDesignSettingsBusy()) return;
        if (savDesignDeleteIsProtected(id)) { savDesignShowInUseNotice(trigger); return; }
        var tab = savDesignManagerRoot.querySelector('[data-sav-design-template-tab="' + id + '"]');
        savDesignCloseApplyMenus(false);
        savDesignApplyMenus = savDesignApplyMenus.filter(function (item) { if (item.id !== id) return true; item.menu.remove(); return false; });
        delete savDesignDraftTargets[id];
        panel.remove(); if (tab) tab.remove();
        document.querySelectorAll('[data-sav-design-assignment-select]').forEach(function (select) {
          Array.prototype.slice.call(select.options).forEach(function (option) { if (option.value === id) option.remove(); });
        });
        savDesignActivateTemplate(savDesignDefaultTemplate(savDesignTemplateType(panel)), false);
        savDesignUpdateUsage();
        savDesignMarkDirty();
        savDesignRefreshAllPreviews();
      });
    }

    function savDesignUpdatePreviewCopy(type) {
      if (!savDesignManagerRoot || savDesignPreviewTargets().indexOf(type) === -1) return;
      savDesignPreviewType = type;
      savDesignUpdatePreviewTargets();
      savDesignRefreshManagerPreview(0);
    }

    function savDesignSchedulePreviews() {
      savDesignRefreshManagerPreview();
      savDesignApplyContactPreview();
      savScheduleAccountPreview();
      if (savDesignPreviewTimer) window.clearTimeout(savDesignPreviewTimer);
      savDesignPreviewTimer = window.setTimeout(function () { savDesignRefreshAuthPreviews(); }, 100);
    }

    function savDesignResetTemplate(panel) {
      if (!panel || panel.getAttribute('data-sav-design-template-builtin') !== '1' || savDesignSettingsBusy()) return;
      var values = savDesignDefaultValues[panel.getAttribute('data-sav-design-template-panel')];
      if (!values) return;
      savDesignSetPanelValues(panel, values);
      savDesignSetWidthConstraints(panel, false);
      savDesignMarkDirty();
      savDesignSchedulePreviews();
    }

    if (savDesignManagerRoot) {
      var savDesignManagerPanel = savDesignManagerRoot.closest('[data-form-designer-panel]');
      if (savDesignManagerPanel) {
        savDesignManagerPanel.addEventListener('savFormDesignerActivated', function () {
          savDesignRefreshManagerPreview(0);
        });
      }
      var savDesignManagerPreviewFrame = savDesignManagerRoot.querySelector('[data-sav-design-live-preview-frame]');
      if (savDesignManagerPreviewFrame) {
        savDesignManagerPreviewFrame.addEventListener('load', function () {
          if (parseInt(savDesignManagerPreviewFrame.getAttribute('data-sav-design-preview-version'), 10) !== savDesignManagerPreviewVersion) return;
          savDesignManagerPreviewLoadedVersion = savDesignManagerPreviewVersion;
          savDesignManagerPreviewFrame.hidden = false;
          savSendFormPreviewDevice(savDesignManagerPreviewFrame, savDesignManagerRoot.querySelector('[data-sav-design-preview-stage]'));
          savDesignSetManagerPreviewStatus('', false);
        });
        window.addEventListener('message', function (event) {
          if (!savDesignManagerPreviewFrame.contentWindow || event.source !== savDesignManagerPreviewFrame.contentWindow) return;
          var previewPrefix = savDesignManagerPreviewPrefix();
          if (!event.data) return;
          if (previewPrefix === 'account') {
            if (event.data.type !== 'savAccountPreviewHeight') return;
          } else if (event.data.type !== 'savFormPreviewHeight' || event.data.prefix !== previewPrefix) return;
          if (savDesignManagerPreviewLoadedVersion !== savDesignManagerPreviewVersion) return;
          var height = parseInt(event.data.height, 10);
          if (!isFinite(height) || height <= 0) return;
          savSetPreviewFrameSize(savDesignManagerPreviewFrame, Math.min(100000, height), event.data.nativeWidth);
          savDesignSetManagerPreviewStatus('', false);
        });
      }
      savDesignCaptureStoredAssignments();

      savDesignTemplatePanels().forEach(function (panel) {
        savDesignInitializeApplyControl(panel);
        savDesignSetWidthConstraints(panel, false);
      });
      var designTabList = savDesignManagerRoot.querySelector('[data-sav-design-template-list]');
      var designAdd = savDesignManagerRoot.querySelector('[data-sav-design-add]');
      var designAddOptions = savDesignManagerRoot.querySelector('[data-sav-design-add-options]');
      var designChooser = designAdd.parentElement;

      function savDesignToggleChooser(open, restoreFocus) {
        designAddOptions.hidden = !open;
        designAdd.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) designAddOptions.querySelector('button').focus({ preventScroll: true });
        else if (restoreFocus) designAdd.focus({ preventScroll: true });
      }

      designChooser.addEventListener('focusout', function (event) {
        if (!designAddOptions.hidden && !designChooser.contains(event.relatedTarget)) savDesignToggleChooser(false, false);
      });
      designChooser.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || designAddOptions.hidden) return;
        event.preventDefault();
        event.stopPropagation();
        savDesignToggleChooser(false, true);
      });
      designTabList.addEventListener('keydown', function (event) {
        var current = event.target.closest('[data-sav-design-template-tab]');
        if (!current || event.altKey || event.ctrlKey || event.metaKey) return;
        var tabs = Array.from(designTabList.querySelectorAll('[data-sav-design-template-tab]'));
        var currentIndex = tabs.indexOf(current);
        var nextIndex;
        if (event.key === 'Home') nextIndex = 0;
        else if (event.key === 'End') nextIndex = tabs.length - 1;
        else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') nextIndex = (currentIndex + (event.key === 'ArrowDown' ? 1 : -1) + tabs.length) % tabs.length;
        else return;
        event.preventDefault();
        var next = tabs[nextIndex];
        savDesignActivateTemplate(next.getAttribute('data-sav-design-template-tab'), false);
        next.focus();
      });
      document.addEventListener('pointerdown', function (event) {
        if (!designAddOptions.hidden && !designChooser.contains(event.target)) savDesignToggleChooser(false, false);
        var inside = savDesignApplyMenus.some(function (item) { return !item.menu.hidden && (item.menu.contains(event.target) || item.trigger.contains(event.target)); });
        if (!inside) savDesignCloseApplyMenus(false);
      });
      function repositionDesignApplyMenus() { savDesignApplyMenus.forEach(function (item) { if (!item.menu.hidden) item.position(); }); }
      window.addEventListener('resize', repositionDesignApplyMenus);
      document.addEventListener('scroll', repositionDesignApplyMenus, true);

      savDesignManagerRoot.addEventListener('click', function (event) {
        var tab = event.target.closest('[data-sav-design-template-tab]');
        if (tab) { savDesignActivateTemplate(tab.getAttribute('data-sav-design-template-tab'), false); return; }
        if (event.target.closest('[data-sav-design-add]')) { savDesignToggleChooser(designAddOptions.hidden, false); return; }
        var addType = event.target.closest('[data-sav-design-add-type]');
        if (addType) {
          savDesignToggleChooser(false, true);
          savDesignCreateTemplate(null, '', addType.getAttribute('data-sav-design-add-type'));
          return;
        }
        var panel = event.target.closest('[data-sav-design-template-panel]');
        var reset = event.target.closest('[data-sav-design-reset]');
        if (reset && panel) {
          if (savDesignSettingsBusy()) return;
          var id = panel.getAttribute('data-sav-design-template-panel');
          savDesignConfirmTemplateChange({
            title: savDesignText('resetTitle', 'Reset this template to default?'),
            copy: savDesignText('resetCopy', 'Restore the original styles for “%s” in the preview. Click Save settings to apply the reset to live forms.').replace('%s', function () { return savDesignTemplateName(id); }),
            label: savDesignText('resetConfirm', 'Reset to default'),
            icon: 'dashicons-image-rotate',
            trigger: reset,
            focusCancel: true
          }, function () { savDesignResetTemplate(panel); });
          return;
        }
        if (event.target.closest('[data-sav-design-duplicate]') && panel) { savDesignCreateTemplate(panel, ''); return; }
        if (event.target.closest('[data-sav-design-delete]') && panel) { savDesignDeleteTemplate(panel.getAttribute('data-sav-design-template-panel')); return; }
        var popupVariant = event.target.closest('[data-sav-design-popup-variant]');
        if (popupVariant) {
          if (popupVariant.disabled) return;
          savDesignManagerPopupVariant = popupVariant.getAttribute('data-sav-design-popup-variant') === 'registration' ? 'registration' : 'login';
          savDesignUpdatePreviewTargets(); savDesignRefreshManagerPreview(0); return;
        }
        var type = event.target.closest('[data-sav-design-preview-type]');
        if (type) { savDesignUpdatePreviewCopy(type.getAttribute('data-sav-design-preview-type')); return; }
        var device = event.target.closest('[data-sav-design-preview-device]');
        if (device) {
          var mode = device.getAttribute('data-sav-design-preview-device') === 'mobile' ? 'mobile' : 'desktop';
          var stage = savDesignManagerRoot.querySelector('[data-sav-design-preview-stage]'); if (stage) stage.classList.toggle('is-mobile', mode === 'mobile');
          savDesignManagerRoot.querySelectorAll('[data-sav-design-preview-device]').forEach(function (button) { var active = button.getAttribute('data-sav-design-preview-device') === mode; button.classList.toggle('active', active); button.setAttribute('aria-pressed', active ? 'true' : 'false'); });
          if (['account', 'popup', 'contact'].indexOf(savDesignManagerPreviewPrefix()) !== -1) savDesignRefreshManagerPreview(0);
          else savSendFormPreviewDevice(savDesignManagerPreviewFrame, stage);
        }
      });
      if (savDesignContactPreviewSelect) {
        savDesignContactPreviewSelect.addEventListener('change', function () {
          savDesignUpdatePreviewCopy(savDesignContactPreviewSelect.value);
        });
      }

      savDesignManagerRoot.addEventListener('input', function (event) {
        var panel = event.target.closest('[data-sav-design-template-panel]');
        if (!panel || panel.classList.contains('is-blueprint')) return;
        var editedKey = event.target.getAttribute('data-sav-design-value');
        if (editedKey) { panel.savDesignEditedValues = panel.savDesignEditedValues || {}; panel.savDesignEditedValues[editedKey] = true; }
        if (event.target.matches('[data-sav-design-template-name]')) {
          var id = panel.getAttribute('data-sav-design-template-panel');
          var name = String(event.target.value || '').trim() || savDesignText('untitled', 'Untitled template');
          var tabTitle = document.getElementById('sav-design-tab-title-' + id);
          if (tabTitle) tabTitle.textContent = name;
          document.querySelectorAll('[data-sav-design-assignment-select]').forEach(function (select) { Array.prototype.forEach.call(select.options, function (option) { if (option.value === id) option.textContent = name; }); });
        }
        savDesignWritePayload();
        savDesignSchedulePreviews();
      });
      savDesignManagerRoot.addEventListener('change', function (event) {
        var panel = event.target.closest('[data-sav-design-template-panel]');
        var editedKey = event.target.getAttribute('data-sav-design-value');
        if (panel && editedKey) { panel.savDesignEditedValues = panel.savDesignEditedValues || {}; panel.savDesignEditedValues[editedKey] = true; }
        if (panel && event.target.getAttribute('data-sav-design-value') === 'width_unit') savDesignSetWidthConstraints(panel, true);
        if (panel && event.target.matches('[data-sav-design-shadow-toggle]')) savDesignSyncShadowOptions(event.target);
        savDesignWritePayload();
        savDesignSchedulePreviews();
      });

      document.querySelectorAll('[data-sav-design-assignment]').forEach(function (card) {
        var surface = card.getAttribute('data-sav-design-assignment');
        var select = card.querySelector('[data-sav-design-assignment-select]');
        var edit = card.querySelector('[data-sav-design-edit-assigned]');
        var duplicate = card.querySelector('[data-sav-design-duplicate-assigned]');
        if (select) select.addEventListener('change', function () { savDesignUpdateUsage(); savDesignWritePayload(); savDesignSchedulePreviews(); });
        if (edit) edit.addEventListener('click', function () {
          var id = savDesignResolveTemplateId(surface, surface === 'popup' ? savDesignPopupVariant() : surface);
          activateFormDesigner('design-templates'); savDesignActivateTemplate(id, false);
        });
        if (duplicate) duplicate.addEventListener('click', function () {
          var id = savDesignResolveTemplateId(surface, surface === 'popup' ? savDesignPopupVariant() : surface);
          var source = savDesignPanel(id); if (!source) return;
          savDesignCreateTemplate(source, surface); activateFormDesigner('design-templates');
        });
      });

      document.querySelectorAll('[data-sav-popup-preview-type]').forEach(function (button) {
        button.addEventListener('click', function () { window.setTimeout(function () { savDesignUpdateUsage(); savDesignSchedulePreviews(); }, 0); });
      });

      var designSettingsForm = savDesignManagerRoot.closest('form') || document.querySelector('form.sav-settings-form');
      if (designSettingsForm) designSettingsForm.addEventListener('submit', function () { savDesignCloseApplyMenus(false); savDesignWritePayload(); }, true);
      document.addEventListener('sav:settings-saved', function (event) {
        var committed = event.detail && event.detail.design_state;
        if (committed && committed.templates && committed.assignments) {
          savDesignInitialState = committed;
          savDesignDraftTargets = {};
          savDesignTemplatePanels().forEach(function (panel) {
            var saved = committed.templates[panel.getAttribute('data-sav-design-template-panel')];
            if (saved && saved.values) panel.savDesignPreservedValues = Object.assign({}, saved.values);
            panel.savDesignEditedValues = {};
            savDesignSyncApplyControl(panel);
          });
        }
        savDesignCaptureStoredAssignments();
        savDesignUpdateUsage();
        savDesignWritePayload();
        savDesignRefreshManagerPreview(0);
      });

      var storedTemplate = '';
      try { storedTemplate = savReadViewState('savDesignTemplate') || ''; } catch (e) {}
      if (requestedDesign && requestedDesign[1]) storedTemplate = requestedDesign[1];
      var initialTemplateTab = savDesignManagerRoot.querySelector('[data-sav-design-template-tab].active');
      var initialTemplateId = savDesignPanel(storedTemplate) ? storedTemplate : (initialTemplateTab ? initialTemplateTab.getAttribute('data-sav-design-template-tab') : 'hmdia-default');
      savDesignActivateTemplate(initialTemplateId, false);
      savDesignUpdatePreviewCopy('registration');
      savDesignUpdateUsage();
      savDesignWritePayload();
      savDesignApplyContactPreview();
      savScheduleAccountPreview();
      window.setTimeout(savDesignRefreshAuthPreviews, 60);
    }

    // Password policy always uses one strength preset. Only Custom reveals
    // the granular requirements.
    document.querySelectorAll('[data-sav-password-policy]').forEach(function (root) {
      var options = root.querySelector('[data-sav-password-policy-options]');
      var preset = root.querySelector('select[name="sav[password_policy_preset]"]');
      var custom = root.querySelector('[data-sav-password-policy-custom]');
      function refreshPasswordPolicy() {
        if (options) options.hidden = false;
        if (custom) custom.hidden = !preset || preset.value !== 'custom';
      }
      if (preset) preset.addEventListener('change', refreshPasswordPolicy);
      refreshPasswordPolicy();
    });

    savUserRoleSelects.close = savCloseUserRoleSelect;
    savUserRoleSelects.initialize = savInitializeAdminSelects;
    savInitializeAdminSelects(document);
    document.addEventListener('pointerdown', function (event) {
      if (savOpenAdminSelect && !savAdminSelectContains(savOpenAdminSelect, event.target)) savCloseAdminSelect(savOpenAdminSelect, false);
    });
    function savRepositionOpenAdminSelect() {
      if (savOpenAdminSelect && typeof savOpenAdminSelect._savPositionAdminSelect === 'function') {
        savOpenAdminSelect._savPositionAdminSelect();
      }
    }
    window.addEventListener('resize', savRepositionOpenAdminSelect);
    document.addEventListener('scroll', function (event) {
      var menu = savAdminSelectMenu(savOpenAdminSelect);
      if (menu && (event.target === menu || menu.contains(event.target))) return;
      savRepositionOpenAdminSelect();
    }, true);
    if (typeof MutationObserver !== 'undefined') {
      var savAdminWrap = document.querySelector('.sav-admin-wrap');
      if (savAdminWrap) {
        new MutationObserver(function (mutations) {
          if (savOpenAdminSelect && !document.documentElement.contains(savOpenAdminSelect)) savCloseAdminSelect(savOpenAdminSelect, false);
          mutations.forEach(function (mutation) {
            Array.prototype.forEach.call(mutation.addedNodes || [], function (node) {
              if (node && node.nodeType === 1) {
                savInitializeAdminSelects(node);
                savInitializeColorControls(node);
              }
            });
          });
        }).observe(savAdminWrap, { childList: true, subtree: true });
      }
    }

  })();

    savWriteViewState('initialized', '1');

  });

})();


// Compare registration choices with the site role without changing WordPress settings.
(function (admin) {
  'use strict';
  var config = admin && admin.roleSettings;
  var notices = document.querySelectorAll('[data-sav-role-mismatch]');
  if (!config || !notices.length) return;

  var globalRole = document.querySelector('select[name="sav[registration_role]"]');
  var formRole = document.querySelector('select[data-reg-option="role"]');
  var siteRole = config.siteRole;

  function updateNotices() {
    notices.forEach(function (notice) {
      var select = notice.parentElement.querySelector('select');
      if (!select) return;
      var choice = select.value;
      notice.hidden = !choice || choice === config.defaultChoice || choice === siteRole;
    });
  }

  // A form without its own role initially displays Default when the site role is inherited.
  if (globalRole && formRole && formRole.hasAttribute('data-sav-inherit-default')) {
    var inherited = true;
    var syncing = false;
    formRole.addEventListener('change', function () {
      if (!syncing) inherited = false;
    });
    globalRole.addEventListener('change', function () {
      if (!inherited) return;
      var value = globalRole.value === config.defaultChoice ? config.defaultChoice : '';
      if (value === formRole.value) return;
      syncing = true;
      formRole.value = value;
      formRole.dispatchEvent(new Event('change', { bubbles: true }));
      syncing = false;
    });
    if (formRole.form) formRole.form.addEventListener('reset', function () { inherited = true; });
  }

  notices.forEach(function (notice) {
    var select = notice.parentElement.querySelector('select');
    if (!select) return;
    select.addEventListener('change', updateNotices);
    if (select.form) select.form.addEventListener('reset', function () { window.setTimeout(updateNotices, 0); });
  });
  updateNotices();

  var refreshTimer;
  var revision = 0;
  function refreshSiteRole() {
    if (document.hidden) return;
    window.clearTimeout(refreshTimer);
    var request = ++revision;
    refreshTimer = window.setTimeout(function () {
      var data = new FormData();
      data.set('action', 'hmdia_registration_default_role');
      data.set('nonce', config.nonce);
      fetch(admin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data })
        .then(function (response) { return response.json(); })
        .then(function (result) {
          if (request !== revision || !result.success || !result.data || typeof result.data.role !== 'string') return;
          siteRole = result.data.role;
          updateNotices();
        })
        .catch(function () { /* Keep the last known site role while offline. */ });
    }, 150);
  }
  window.addEventListener('focus', refreshSiteRole);
  document.addEventListener('visibilitychange', refreshSiteRole);
  window.addEventListener('pageshow', function (event) { if (event.persisted) refreshSiteRole(); });
}(window.HMDIA_Registration_Admin));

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
      cancel.focus();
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
          cancel.focus();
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
