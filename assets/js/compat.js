(function (window, document) {
  'use strict';

  // HMDIA browser compatibility layer. Keep plugin button/event code functional
  // in older Safari/WebViews/Firefox ESR builds that lack a few DOM helpers.
  if (!Object.assign) {
    Object.assign = function (target) {
      if (target === null || typeof target === 'undefined') throw new TypeError('Cannot convert undefined or null to object');
      var to = Object(target);
      for (var i = 1; i < arguments.length; i += 1) {
        var source = arguments[i];
        if (source === null || typeof source === 'undefined') continue;
        for (var key in source) {
          if (Object.prototype.hasOwnProperty.call(source, key)) to[key] = source[key];
        }
      }
      return to;
    };
  }

  function addForEach(proto) {
    if (proto && !proto.forEach) {
      proto.forEach = function (callback, thisArg) {
        for (var i = 0; i < this.length; i += 1) callback.call(thisArg, this[i], i, this);
      };
    }
  }
  addForEach(window.NodeList && window.NodeList.prototype);
  addForEach(window.HTMLCollection && window.HTMLCollection.prototype);

  if (!window.requestAnimationFrame) {
    window.requestAnimationFrame = function (callback) { return window.setTimeout(function () { callback(new Date().getTime()); }, 16); };
  }
  if (!window.cancelAnimationFrame) {
    window.cancelAnimationFrame = function (id) { window.clearTimeout(id); };
  }

  var elementProto = window.Element && window.Element.prototype;
  if (elementProto) {
    if (!elementProto.matches) {
      elementProto.matches = elementProto.msMatchesSelector || elementProto.webkitMatchesSelector || function (selector) {
        var nodes = (this.document || this.ownerDocument).querySelectorAll(selector);
        var i = nodes.length;
        while (i > 0) {
          i -= 1;
          if (nodes[i] === this) return true;
        }
        return false;
      };
    }
    if (!elementProto.closest) {
      elementProto.closest = function (selector) {
        var node = this;
        while (node && node.nodeType === 1) {
          if (node.matches(selector)) return node;
          node = node.parentElement || node.parentNode;
        }
        return null;
      };
    }
    if (!elementProto.remove) {
      elementProto.remove = function () {
        if (this.parentNode) this.parentNode.removeChild(this);
      };
    }
    if (!elementProto.append) {
      elementProto.append = function () {
        for (var i = 0; i < arguments.length; i += 1) {
          var value = arguments[i];
          this.appendChild(value && value.nodeType ? value : document.createTextNode(String(value)));
        }
      };
    }
  }

  // Older browsers implement classList.toggle() but ignore its second "force"
  // argument, which HMDIA uses heavily for tab/button states.
  if (window.DOMTokenList && window.DOMTokenList.prototype && window.document && document.createElement) {
    try {
      var testClassList = document.createElement('div').classList;
      testClassList.add('sav-force-test');
      testClassList.toggle('sav-force-test', false);
      if (testClassList.contains('sav-force-test')) {
        var nativeToggle = window.DOMTokenList.prototype.toggle;
        window.DOMTokenList.prototype.toggle = function (token, force) {
          if (arguments.length > 1) {
            if (force) { this.add(token); return true; }
            this.remove(token); return false;
          }
          return nativeToggle.call(this, token);
        };
      }
    } catch (e) {}
  }

  // Safari 9 and older WebViews expose CustomEvent but do not allow `new CustomEvent()`.
  try {
    new window.CustomEvent('sav-test');
  } catch (e) {
    var CustomEventPolyfill = function (event, params) {
      params = params || { bubbles: false, cancelable: false, detail: null };
      var customEvent = document.createEvent('CustomEvent');
      customEvent.initCustomEvent(event, !!params.bubbles, !!params.cancelable, params.detail);
      return customEvent;
    };
    CustomEventPolyfill.prototype = window.Event ? window.Event.prototype : {};
    window.CustomEvent = CustomEventPolyfill;
  }

  // Minimal standards-compatible subset used by HMDIA request/query handling.
  if (!window.URLSearchParams) {
    var decode = function (value) {
      value = String(value || '').replace(/\+/g, ' ');
      try { return decodeURIComponent(value); } catch (e) { return value; }
    };
    var encode = function (value) {
      return encodeURIComponent(String(value == null ? '' : value)).replace(/%20/g, '+');
    };
    var URLSearchParamsPolyfill = function (init) {
      this._pairs = [];
      var input = String(init == null ? '' : init);
      if (input.charAt(0) === '?' || input.charAt(0) === '#') input = input.substring(1);
      if (!input) return;
      var parts = input.split('&');
      for (var i = 0; i < parts.length; i += 1) {
        if (!parts[i]) continue;
        var pos = parts[i].indexOf('=');
        var name = pos === -1 ? parts[i] : parts[i].substring(0, pos);
        var value = pos === -1 ? '' : parts[i].substring(pos + 1);
        this._pairs.push([decode(name), decode(value)]);
      }
    };
    URLSearchParamsPolyfill.prototype.append = function (name, value) {
      this._pairs.push([String(name), String(value == null ? '' : value)]);
    };
    URLSearchParamsPolyfill.prototype.get = function (name) {
      name = String(name);
      for (var i = 0; i < this._pairs.length; i += 1) if (this._pairs[i][0] === name) return this._pairs[i][1];
      return null;
    };
    URLSearchParamsPolyfill.prototype.has = function (name) {
      return this.get(name) !== null;
    };
    URLSearchParamsPolyfill.prototype.delete = function (name) {
      name = String(name);
      var kept = [];
      for (var i = 0; i < this._pairs.length; i += 1) if (this._pairs[i][0] !== name) kept.push(this._pairs[i]);
      this._pairs = kept;
    };
    URLSearchParamsPolyfill.prototype.set = function (name, value) {
      this.delete(name);
      this.append(name, value);
    };
    URLSearchParamsPolyfill.prototype.toString = function () {
      var out = [];
      for (var i = 0; i < this._pairs.length; i += 1) out.push(encode(this._pairs[i][0]) + '=' + encode(this._pairs[i][1]));
      return out.join('&');
    };
    window.URLSearchParams = URLSearchParamsPolyfill;
  }

  if (window.FormData && !window.FormData.prototype.set) {
    window.FormData.prototype.set = function (name, value, filename) {
      if (typeof this.delete === 'function') this.delete(name);
      if (typeof filename !== 'undefined') this.append(name, value, filename);
      else this.append(name, value);
    };
  }

  if (window.Promise && !window.Promise.prototype.finally) {
    window.Promise.prototype.finally = function (callback) {
      var PromiseCtor = this.constructor || window.Promise;
      return this.then(
        function (value) { return PromiseCtor.resolve(callback()).then(function () { return value; }); },
        function (reason) { return PromiseCtor.resolve(callback()).then(function () { throw reason; }); }
      );
    };
  }

  // WordPress 6.4 provides Promise via wp-polyfill. Supply fetch for browsers/WebViews
  // that still lack it so AJAX-backed buttons do not silently fail.
  if (!window.fetch && window.XMLHttpRequest && window.Promise) {
    window.fetch = function (url, options) {
      options = options || {};
      return new window.Promise(function (resolve, reject) {
        var xhr = new window.XMLHttpRequest();
        xhr.open(options.method || 'GET', url, true);
        var headers = options.headers || {};
        Object.keys(headers).forEach(function (name) { xhr.setRequestHeader(name, headers[name]); });
        if (options.credentials === 'include') xhr.withCredentials = true;
        xhr.onload = function () {
          var responseText = xhr.responseText == null ? '' : String(xhr.responseText);
          resolve({
            ok: xhr.status >= 200 && xhr.status < 300,
            status: xhr.status,
            statusText: xhr.statusText,
            url: xhr.responseURL || String(url),
            text: function () { return window.Promise.resolve(responseText); },
            json: function () {
              return new window.Promise(function (resolveJson, rejectJson) {
                try { resolveJson(JSON.parse(responseText)); } catch (error) { rejectJson(error); }
              });
            }
          });
        };
        xhr.onerror = function () { reject(new TypeError('Network request failed')); };
        xhr.ontimeout = function () { reject(new TypeError('Network request timed out')); };
        xhr.onabort = function () { reject(new TypeError('Network request was aborted')); };
        if (options.signal && typeof options.signal.addEventListener === 'function') {
          if (options.signal.aborted) { xhr.abort(); return; }
          options.signal.addEventListener('abort', function () { xhr.abort(); });
        }
        xhr.send(typeof options.body === 'undefined' ? null : options.body);
      });
    };
  }

  function queryParam(name, url) {
    var source = typeof url === 'string' ? url : window.location.href;
    var query = source.split('#')[0].split('?')[1] || '';
    return new window.URLSearchParams(query).get(name) || '';
  }

  function updateQuery(url, name, value, removeNames) {
    var source = String(url || window.location.href);
    var hashPos = source.indexOf('#');
    var hash = hashPos === -1 ? '' : source.substring(hashPos);
    if (hashPos !== -1) source = source.substring(0, hashPos);
    var queryPos = source.indexOf('?');
    var base = queryPos === -1 ? source : source.substring(0, queryPos);
    var params = new window.URLSearchParams(queryPos === -1 ? '' : source.substring(queryPos + 1));
    var removes = removeNames || [];
    for (var i = 0; i < removes.length; i += 1) params.delete(removes[i]);
    if (name) {
      if (value === null || typeof value === 'undefined') params.delete(name);
      else params.set(name, value);
    }
    var query = params.toString();
    return base + (query ? '?' + query : '') + hash;
  }

  function appendFormToParams(form, params) {
    if (!form || !params) return params;
    var elements = form.elements || [];
    for (var i = 0; i < elements.length; i += 1) {
      var field = elements[i];
      if (!field || !field.name || field.disabled) continue;
      var type = String(field.type || '').toLowerCase();
      if ((type === 'checkbox' || type === 'radio') && !field.checked) continue;
      if (type === 'file' || type === 'submit' || type === 'button' || type === 'reset') continue;
      if (field.tagName && field.tagName.toLowerCase() === 'select' && field.multiple) {
        for (var j = 0; j < field.options.length; j += 1) if (field.options[j].selected) params.append(field.name, field.options[j].value);
      } else {
        params.append(field.name, field.value == null ? '' : field.value);
      }
    }
    return params;
  }

  // Called by the owning form only after its submit listener is installed.
  function formReady(form) {
    if (!form || !form.hasAttribute('data-hmdia-form-guard') || String(form.method).toLowerCase() !== 'post' || typeof window.fetch !== 'function') return false;
    form.setAttribute('data-hmdia-form-ready', '1');
    form.querySelectorAll('[data-hmdia-await-handler]').forEach(function (button) {
      button.disabled = false;
      button.removeAttribute('data-hmdia-await-handler');
    });
    form.querySelectorAll('[data-hmdia-form-script-notice]').forEach(function (notice) { notice.hidden = true; });
    return true;
  }

  // Browsers describe a lost connection in technical, untranslated text.
  function request(url, options) {
    return window.fetch(url, options).catch(function (error) {
      if (error && error.name === 'AbortError') throw error;
      var failure = new Error(window.HMDIA_Registration_Compat.offline || 'No connection. Check your internet and try again.');
      failure.offline = true;
      throw failure;
    });
  }

  function failureText(error, fallback) {
    return error && error.offline ? error.message : fallback;
  }

  // One-time codes contain only digits. Copied codes often include spaces.
  function codeInput(target) {
    return target && target.matches && target.matches('input[autocomplete="one-time-code"][inputmode="numeric"]') ? target : null;
  }
  document.addEventListener('paste', function (event) {
    var input = codeInput(event.target);
    var clipboard = event.clipboardData || window.clipboardData;
    var digits = input && clipboard ? String(clipboard.getData('text') || '').replace(/\D+/g, '') : '';
    if (!digits) return;
    event.preventDefault();
    input.value = input.maxLength > 0 ? digits.slice(0, input.maxLength) : digits;
    input.dispatchEvent(new window.CustomEvent('input', { bubbles: true }));
  }, true);
  document.addEventListener('input', function (event) {
    var input = codeInput(event.target);
    if (input && /\D/.test(input.value)) input.value = input.value.replace(/\D+/g, '');
  }, true);

  document.addEventListener('click', function (event) {
    var close = event.target && event.target.closest ? event.target.closest('[data-hmdia-close-message]') : null;
    if (close) close.parentNode.remove();
  });
  // The sign-out message belongs to this visit only, not to a reload or a shared address.
  if (/[?&]hmdia_registration_signed_out=/.test(window.location.search) && window.history.replaceState) {
    window.history.replaceState(window.history.state, '', updateQuery(window.location.href, '', null, ['hmdia_registration_signed_out']));
  }

  window.HMDIA_Registration_Compat = window.HMDIA_Registration_Compat || {};
  window.HMDIA_Registration_Compat.request = request;
  window.HMDIA_Registration_Compat.failureText = failureText;
  window.HMDIA_Registration_Compat.queryParam = queryParam;
  window.HMDIA_Registration_Compat.updateQuery = updateQuery;
  window.HMDIA_Registration_Compat.appendFormToParams = appendFormToParams;
  window.HMDIA_Registration_Compat.formReady = formReady;
})(window, document);

