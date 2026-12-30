(function () {
  'use strict';

  var menu = document.querySelector('[data-hmdia-menu-check]');
  var email = document.querySelector('[data-hmdia-email-check]');

  function address(value) {
    try {
      var url = new URL(value, window.location.href);
      return url.host + url.pathname.replace(/\/+$/, '') + (url.searchParams.get('page_id') || '');
    } catch (error) {
      return '';
    }
  }

  // Look at the homepage as a signed-out visitor. Stay silent when it cannot be read.
  function checkMenu() {
    var home = menu.getAttribute('data-home');
    var forms = JSON.parse(menu.getAttribute('data-forms')).map(address);
    if (forms.indexOf(address(home)) !== -1) return;
    fetch(home, { credentials: 'omit', headers: { Accept: 'text/html' } }).then(function (response) {
      if (!response.ok || address(response.url) !== address(home)) throw new Error('unreadable');
      return response.text();
    }).then(function (html) {
      var page = new DOMParser().parseFromString(html, 'text/html');
      page.querySelectorAll('#wpadminbar, script, iframe, img, video, audio, object, embed').forEach(function (element) { element.remove(); });
      if (page.querySelector('[data-ui-form="login"], [data-ui-form="register"]')) return;
      function leadsToForm(link) {
        var href = link.getAttribute('href');
        return href.indexOf('wp-login.php') !== -1 || forms.indexOf(address(new URL(href, home).href)) !== -1;
      }
      if (!Array.prototype.some.call(page.querySelectorAll('a[href]'), leadsToForm)) {
        menu.hidden = false;
        return;
      }
      // Themes often print a second menu for phones. Only links that show on a wide screen count here.
      var base = page.createElement('base');
      base.href = home;
      page.head.insertBefore(base, page.head.firstChild);
      var frame = document.createElement('iframe');
      frame.setAttribute('sandbox', 'allow-same-origin');
      frame.setAttribute('aria-hidden', 'true');
      frame.tabIndex = -1;
      frame.style.cssText = 'position:fixed;left:-9999px;top:0;width:1280px;height:800px;border:0;visibility:hidden';
      function measure(attempts) {
        // Safari can report the frame as loaded before its stylesheets are.
        var waiting = Array.prototype.some.call(frame.contentDocument.querySelectorAll('link[rel="stylesheet"]'), function (link) { return !link.sheet; });
        if (waiting && attempts) {
          window.setTimeout(measure, 250, attempts - 1);
          return;
        }
        var visible = Array.prototype.some.call(frame.contentDocument.querySelectorAll('a[href]'), function (link) {
          if (!leadsToForm(link)) return false;
          // A link in a closed submenu belongs to a visible menu item.
          for (var element = link; element; element = element.parentElement) {
            if ((element === link || element.matches('li, nav, [role="navigation"]')) && element.offsetWidth && element.offsetHeight) return true;
          }
          return false;
        });
        menu.hidden = visible;
        frame.remove();
      }
      frame.addEventListener('load', function () { measure(20); });
      frame.srcdoc = '<!DOCTYPE html>' + page.documentElement.outerHTML;
      document.body.appendChild(frame);
    }).catch(function () {});
  }

  function sendTestEmail(button) {
    var text = email.querySelector('p');
    var input = email.querySelector('input');
    var to = input.value.trim();
    var show = function (state, icon) {
      email.classList.toggle('is-sent', state === 'sent');
      email.classList.toggle('is-failed', state !== 'sent');
      email.querySelector('.dashicons').className = 'dashicons ' + icon;
      text.querySelector('strong').textContent = email.getAttribute('data-' + state + '-title').replace('%s', to);
      text.querySelector('span').textContent = email.getAttribute('data-' + state + '-text') || '';
    };
    if (!to || !input.checkValidity()) {
      show('invalid', 'dashicons-warning');
      input.focus();
      return;
    }
    var body = new URLSearchParams({ action: 'hmdia_registration_setup_test_email', nonce: email.getAttribute('data-nonce'), email: to });
    button.disabled = true;
    button.textContent = email.getAttribute('data-sending');
    fetch(email.getAttribute('data-endpoint'), { method: 'POST', credentials: 'same-origin', body: body }).then(function (response) {
      return response.json();
    }).then(function (result) {
      if (result.success) return 'sent';
      return result.data && result.data.code === 'invalid_email' ? 'invalid' : 'failed';
    }).catch(function () {
      return 'failed';
    }).then(function (state) {
      show(state, state === 'sent' ? 'dashicons-yes-alt' : 'dashicons-warning');
      email.querySelector('[data-hmdia-email-help]').hidden = state !== 'failed';
      button.textContent = email.getAttribute(state === 'sent' ? 'data-sent-button' : 'data-failed-button');
      button.disabled = false;
    });
  }

  if (menu) {
    menu.querySelector('[data-hmdia-menu-close]').addEventListener('click', function () { menu.hidden = true; });
    checkMenu();
  }
  if (email) {
    var send = email.querySelector('button');
    send.addEventListener('click', function () { sendTestEmail(send); });
  }
})();
