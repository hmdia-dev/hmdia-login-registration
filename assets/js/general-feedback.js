(function () {
  'use strict';
  function ready() {
    var form = document.querySelector('[data-hmdia-general-feedback-form]'), config = window.HMDIA_General_Feedback;
    if (!form || !config) return;
    var settings = document.querySelector('.sav-settings-form'), feedbackTab = document.querySelector('.sav-tabs [data-tab="feedback"]');
    function syncFeedbackSpacing() {
      if (!settings || !feedbackTab) return;
      var active = feedbackTab.classList.contains('active');
      if (settings.classList.contains('hmdia-feedback-open') !== active) settings.classList.toggle('hmdia-feedback-open', active);
    }
    syncFeedbackSpacing();
    if (feedbackTab && window.MutationObserver) new MutationObserver(syncFeedbackSpacing).observe(feedbackTab, { attributes: true, attributeFilter: ['class'] });
    if (!window.fetch) return;
    var button = form.querySelector('button[type="submit"]'), label = form.querySelector('[data-hmdia-general-feedback-label]'), status = form.querySelector('[data-hmdia-general-feedback-status]'), original = label.textContent, busy = false;
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (busy || !form.reportValidity()) return;
      var data = new FormData(form), controller = window.AbortController ? new AbortController() : null;
      data.set('action', config.action);
      busy = true; button.disabled = true; button.setAttribute('aria-busy', 'true'); label.textContent = config.sending;
      status.hidden = true; status.classList.remove('is-error'); status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite');
      var timer = controller ? setTimeout(function () { controller.abort(); }, 15000) : 0;
      fetch(config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data, signal: controller ? controller.signal : undefined })
        .then(function (response) { return response.json().then(function (result) { if (!response.ok || !result || !result.success || !result.data || result.data.sent !== true) throw new Error(result && result.data && result.data.message || config.error); return result; }); })
        .then(function () { form.reset(); status.textContent = config.success; status.hidden = false; })
        .catch(function (error) { status.textContent = error.name === 'AbortError' ? config.error : error.message || config.error; status.classList.add('is-error'); status.setAttribute('role', 'alert'); status.setAttribute('aria-live', 'assertive'); status.hidden = false; })
        .finally(function () { clearTimeout(timer); busy = false; button.disabled = false; button.removeAttribute('aria-busy'); label.textContent = original; });
    });
    window.addEventListener('pageshow', function (event) { if (event.persisted) { busy = false; button.disabled = false; button.removeAttribute('aria-busy'); label.textContent = original; } });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();
