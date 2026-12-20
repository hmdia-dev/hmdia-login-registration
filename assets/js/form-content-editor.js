(function () {
  'use strict';

  function contactHtmlHref(value) {
    if (!value) return '';
    try {
      if (['http:', 'https:', 'mailto:', 'tel:'].indexOf(new URL(value, document.baseURI).protocol) !== -1) return value;
    } catch (error) {}
    return '';
  }

  function appendContactHtml(target, value, editable) {
    // Parse in an inert template. Build fresh nodes without importing attributes or embedded content.
    var template = document.createElement('template');
    template.innerHTML = value;
    var allowed = new Set('p div span br hr strong b em i u s del ins small sub sup ul ol li blockquote pre code h1 h2 h3 h4 h5 h6 a'.split(' '));
    var skip = new Set(['script', 'style', 'iframe', 'object', 'embed', 'template', 'svg', 'math']);
    function append(destination, source) {
      if (source.nodeType === 3) {
        destination.appendChild(document.createTextNode(source.nodeValue));
      } else if (source.nodeType === 1 && !skip.has(source.localName)) {
        if (allowed.has(source.localName)) {
          var element = document.createElement(source.localName);
          if (source.localName === 'span') {
            var color = source.style.getPropertyValue('color');
            if (/^(?:#[0-9a-f]{3}(?:[0-9a-f]{3})?|rgb\(\d{1,3},\s*\d{1,3},\s*\d{1,3}\))$/i.test(color)) {
              element.style.setProperty('color', color, editable ? '' : 'important');
            }
          } else if (source.localName === 'a') {
            var href = contactHtmlHref(source.getAttribute('href'));
            var title = source.getAttribute('title');
            if (href) {
              element.setAttribute('href', href);
              if (!editable) {
                element.tabIndex = -1;
                element.style.pointerEvents = 'none';
              }
            }
            if (title) element.setAttribute('title', title);
          }
          destination.appendChild(element);
          destination = element;
        }
        source.childNodes.forEach(function (child) { append(destination, child); });
      }
    }
    template.content.childNodes.forEach(function (child) { append(target, child); });
  }

  function bindContactContentEditor(editor) {
    var surface = editor.querySelector('[data-sav-contact-content-surface]');
    var source = editor.querySelector('[data-sav-contact-html-content]');
    var sourcePanel = editor.querySelector('[data-sav-contact-content-source]');
    var visual = editor.querySelector('[data-sav-contact-content-visual]');
    var toggle = editor.querySelector('[data-sav-contact-content-toggle]');
    var linkToggle = editor.querySelector('[data-sav-contact-content-link-toggle]');
    var link = editor.querySelector('[data-sav-contact-content-link]');
    var url = editor.querySelector('[data-sav-contact-content-url]');
    var linkError = editor.querySelector('[data-sav-contact-content-link-error]');
    var lastRange = null;

    function remember() {
      var selection = window.getSelection();
      if (selection && selection.rangeCount && surface.contains(selection.anchorNode) && surface.contains(selection.focusNode)) {
        lastRange = selection.getRangeAt(0).cloneRange();
      }
    }

    function restore() {
      var selection = window.getSelection();
      surface.focus();
      if (!lastRange || !surface.contains(lastRange.commonAncestorContainer)) {
        lastRange = document.createRange();
        lastRange.selectNodeContents(surface);
        lastRange.collapse(false);
      }
      selection.removeAllRanges();
      selection.addRange(lastRange);
      return selection;
    }

    function syncSource() {
      var clean = document.createElement('div');
      appendContactHtml(clean, surface.innerHTML, true);
      if (source.value !== clean.innerHTML) {
        source.value = clean.innerHTML;
        source.dispatchEvent(new Event('input', { bubbles: true }));
      }
      remember();
    }

    function format(command, value) {
      restore();
      // Native editing commands preserve the caret, selection, and undo history.
      document.execCommand('styleWithCSS', false, command === 'foreColor');
      document.execCommand(command, false, value);
      document.execCommand('styleWithCSS', false, false);
      syncSource();
    }

    function closeLink() {
      link.hidden = true;
      linkToggle.setAttribute('aria-expanded', 'false');
      linkError.hidden = true;
      url.removeAttribute('aria-invalid');
    }

    function applyLink() {
      var href = contactHtmlHref(url.value.trim());
      if (!href) {
        linkError.hidden = false;
        url.setAttribute('aria-invalid', 'true');
        url.focus();
        return;
      }
      if (restore().isCollapsed) {
        var anchor = document.createElement('a');
        anchor.href = href;
        anchor.textContent = href;
        document.execCommand('insertHTML', false, anchor.outerHTML);
      } else {
        document.execCommand('createLink', false, href);
      }
      closeLink();
      syncSource();
    }

    appendContactHtml(surface, source.value, true);
    sourcePanel.hidden = true;
    visual.hidden = false;
    toggle.hidden = false;
    editor.addEventListener('pointerdown', remember, true);
    surface.addEventListener('keyup', remember);
    surface.addEventListener('focusout', remember);
    surface.addEventListener('input', function (event) {
      event.stopPropagation();
      syncSource();
    });
    surface.addEventListener('paste', function (event) {
      event.preventDefault();
      if (event.clipboardData) format('insertText', event.clipboardData.getData('text/plain'));
    });
    surface.addEventListener('drop', function (event) { event.preventDefault(); });
    surface.addEventListener('click', function (event) {
      if (event.target.closest('a')) event.preventDefault();
    });

    editor.querySelectorAll('[data-sav-contact-content-block],[data-sav-contact-content-command]').forEach(function (button) {
      button.addEventListener('click', function () {
        closeLink();
        if (button.dataset.savContactContentBlock) format('formatBlock', button.dataset.savContactContentBlock);
        else format(button.dataset.savContactContentCommand);
      });
    });
    editor.querySelector('[data-sav-contact-content-color]').addEventListener('sav-color-apply', function (event) {
      closeLink();
      format('foreColor', event.target.value);
    });
    linkToggle.addEventListener('click', function () {
      if (!link.hidden) {
        closeLink();
        return;
      }
      url.value = '';
      link.hidden = false;
      linkToggle.setAttribute('aria-expanded', 'true');
      url.focus();
    });
    editor.querySelector('[data-sav-contact-content-link-apply]').addEventListener('click', applyLink);
    url.addEventListener('keydown', function (event) {
      if (event.key === 'Enter') {
        event.preventDefault();
        applyLink();
      } else if (event.key === 'Escape') {
        event.preventDefault();
        closeLink();
        linkToggle.focus();
      }
    });
    toggle.addEventListener('click', function () {
      var showVisual = visual.hidden;
      closeLink();
      if (showVisual) {
        surface.textContent = '';
        appendContactHtml(surface, source.value, true);
        lastRange = null;
      } else {
        syncSource();
      }
      visual.hidden = !showVisual;
      sourcePanel.hidden = showVisual;
      toggle.textContent = showVisual ? toggle.dataset.sourceLabel : toggle.dataset.visualLabel;
      (showVisual ? surface : source).focus();
    });
  }

  window.HMDIA_Registration_FormContent = { append: appendContactHtml, bind: bindContactContentEditor };
})();
