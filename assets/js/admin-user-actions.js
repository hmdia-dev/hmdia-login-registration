(function () {
  'use strict';

  var root = document.querySelector('[data-sav-user-directory]');
  var tools = document.getElementById('hmdia-user-tools');
  var config = window.HMDIA_User_Actions;
  if (!root || !tools || !config) return;

  var toolbar = root.querySelector('.sav-directory-toolbar');
  var search = root.querySelector('[data-sav-user-search]');
  var filter = root.querySelector('[data-sav-user-filter]');
  var rows = root.querySelector('[data-sav-user-directory-rows]');
  var table = root.querySelector('.sav-users-table-wrap');
  var retry = root.querySelector('[data-sav-user-directory-retry]');
  if (!toolbar || !search || !filter || !rows || !table || !retry) return;

  var bulk = tools.querySelector('.hmdia-user-bulk');
  var count = bulk.querySelector('[data-hmdia-user-count]');
  var clear = bulk.querySelector('[data-hmdia-clear-users]');
  var reviewButtons = bulk.querySelectorAll('[data-hmdia-review]');
  var result = tools.querySelector('.hmdia-user-result');
  var exportButton = tools.querySelector('[data-hmdia-export-open]');
  var exportDialog = document.getElementById('hmdia-user-export');
  var reviewDialog = document.getElementById('hmdia-registration-review');
  var selection = new Map();
  var reviewing = false;

  table.before(bulk, result);
  if (exportButton) {
    var actions = document.createElement('div');
    actions.className = 'hmdia-user-tools';
    actions.appendChild(exportButton);
    var create = toolbar.querySelector('[data-hmdia-user-create-open], a.button');
    if (create) actions.appendChild(create);
    toolbar.appendChild(actions);
  }
  tools.remove();

  function checkbox(title) {
    var control = document.createElement('input');
    control.type = 'checkbox';
    control.className = 'hmdia-user-select';
    control.setAttribute('aria-label', title);
    return control;
  }

  var selectPage = checkbox(config.selectPage);
  var heading = document.createElement('th');
  heading.scope = 'col';
  heading.className = 'hmdia-user-check';
  heading.appendChild(selectPage);
  table.querySelector('thead tr').prepend(heading);

  function pageControls() {
    return rows.querySelectorAll('.hmdia-user-select');
  }

  function pending() {
    var ids = [];
    selection.forEach(function (reviewable, id) { if (reviewable) ids.push(id); });
    return ids;
  }

  function refresh() {
    var all = pageControls();
    var checked = 0;
    var busy = reviewing || root.getAttribute('aria-busy') === 'true';
    all.forEach(function (box) {
      box.checked = selection.has(box.value);
      box.disabled = busy;
      if (box.checked) checked++;
    });
    selectPage.disabled = busy || !all.length;
    selectPage.checked = checked > 0 && checked === all.length;
    selectPage.indeterminate = checked > 0 && checked !== all.length;
    bulk.hidden = !selection.size;
    count.textContent = config.selected.replace('%d', selection.size);
    clear.disabled = reviewing;
    var reviewable = pending().length;
    reviewButtons.forEach(function (button) {
      button.disabled = busy || !reviewable;
    });
    if (exportButton) exportButton.disabled = reviewing;
  }

  function decorateRows() {
    Array.prototype.forEach.call(rows.rows, function (row) {
      if (row.querySelector('.hmdia-user-check')) return;
      var cell = row.insertCell(0);
      cell.className = 'hmdia-user-check';
      var id = row.dataset.savUserId;
      if (!id || !/^[1-9]\d*$/.test(id)) return;
      var isPending = row.dataset.savUserApproval === 'pending';
      if (!exportButton && !isPending) return;
      if (selection.has(id)) selection.set(id, isPending);
      var label = row.querySelector('[data-sav-user-row-name]');
      var box = checkbox(config.selectUser.replace('%s', function () { return label ? label.textContent : id; }));
      box.value = id;
      cell.appendChild(box);
    });
    refresh();
  }

  function toggle(box, checked) {
    if (checked) selection.set(box.value, box.closest('tr').dataset.savUserApproval === 'pending');
    else selection.delete(box.value);
    result.hidden = true;
  }

  function resetSelection() {
    selection.clear();
    result.hidden = true;
    refresh();
  }

  selectPage.addEventListener('change', function () {
    pageControls().forEach(function (box) { toggle(box, selectPage.checked); });
    refresh();
  });
  rows.addEventListener('change', function (event) {
    if (!event.target.matches('.hmdia-user-select')) return;
    toggle(event.target, event.target.checked);
    refresh();
  });
  clear.addEventListener('click', function () {
    resetSelection();
    if (selectPage.disabled) search.focus();
    else selectPage.focus();
  });
  search.addEventListener('input', resetSelection);
  filter.addEventListener('change', resetSelection);
  // Directory pagination and sorting replace the body rows without a full page load.
  new MutationObserver(decorateRows).observe(rows, { childList: true });
  new MutationObserver(refresh).observe(root, { attributes: true, attributeFilter: ['aria-busy'] });
  decorateRows();

  [exportDialog, reviewDialog].forEach(function (dialog) {
    if (!dialog) return;
    dialog.querySelector('[data-hmdia-close]').addEventListener('click', function () {
      dialog.close();
    });
  });

  function report(message) {
    result.hidden = false;
    result.textContent = message;
  }

  function progress(message, done, total) {
    return message.replace('%1$d', done).replace('%2$d', total);
  }

  if (reviewDialog) {
    var confirm = reviewDialog.querySelector('[data-hmdia-confirm-review]');
    var decision;
    var targets;
    reviewButtons.forEach(function (button) {
      button.addEventListener('click', function () {
        targets = pending();
        if (reviewing || !targets.length) return;
        decision = button.dataset.hmdiaReview;
        reviewDialog.querySelector('h2').textContent = config[decision].replace('%d', targets.length);
        reviewDialog.querySelector('p').textContent = config[decision + 'Note'];
        confirm.textContent = button.textContent;
        confirm.classList.toggle('hmdia-user-danger', decision === 'reject');
        reviewDialog.showModal();
      });
    });

    confirm.addEventListener('click', async function () {
      if (reviewing || !targets.length) return;
      reviewDialog.close();
      reviewing = true;
      refresh();
      var changed = 0;
      var batchSize = Number(config.batch);
      try {
        for (var start = 0; start < targets.length; start += batchSize) {
          report(progress(config.progress, start, targets.length));
          if (!start) result.focus({ preventScroll: true });
          var batch = targets.slice(start, start + batchSize);
          var data = new URLSearchParams();
          data.set('action', config.action);
          data.set('nonce', config.nonce);
          data.set('decision', decision);
          data.set('ids', batch.join(','));
          var response = await fetch(window.HMDIA_Registration_Admin.ajaxUrl, {
            method: 'POST', credentials: 'same-origin', body: data
          });
          var payload = await response.json();
          if (!response.ok || !payload.success || !payload.data || typeof payload.data.changed !== 'number') {
            throw new Error(config.error);
          }
          changed += payload.data.changed;
        }
        report(progress(decision === 'approve' ? config.approved : config.rejected, changed, targets.length - changed));
      } catch (error) {
        report(config.error);
      } finally {
        selection.clear();
        reviewing = false;
        refresh();
        retry.click();
      }
    });
  }

  if (exportDialog) {
    var form = exportDialog.querySelector('form');
    var fields = form.elements;
    var scope = fields.namedItem('scope');
    var filters = form.querySelector('.hmdia-export-filters');
    var alert = form.querySelector('[role="alert"]');
    var directoryFilter = fields.namedItem('filter');

    function showFilters() {
      filters.hidden = filters.disabled = scope.value !== 'filtered';
      alert.textContent = '';
    }

    exportButton.addEventListener('click', function () {
      var selected = scope.querySelector('[value="selected"]');
      selected.disabled = selection.size === 0;
      selected.textContent = config.selected.replace('%d', selection.size);
      scope.value = selection.size ? 'selected' : (search.value.trim() || filter.value !== 'all' ? 'filtered' : 'all');
      fields.namedItem('search').value = search.value;
      directoryFilter.options.length = 0;
      Array.prototype.forEach.call(filter.options, function (item) {
        if (item.value !== 'verification' || filter.value === 'verification') {
          directoryFilter.add(new Option(item.textContent, item.value));
        }
      });
      directoryFilter.value = filter.value;
      showFilters();
      exportDialog.showModal();
    });
    scope.addEventListener('change', showFilters);
    form.addEventListener('input', function () { alert.textContent = ''; });
    form.addEventListener('submit', function (event) {
      var columns = Array.from(form.querySelectorAll('input[type="checkbox"]:checked'), function (box) { return box.value; });
      var start = fields.namedItem('start').value;
      var end = fields.namedItem('end').value;
      var filtered = scope.value === 'filtered';
      var error = '';
      if (!columns.length) error = config.columnsError;
      else if (filtered && end && start > end) error = config.dateError;
      else if (filtered && directoryFilter.value === 'verification') error = config.verification;
      if (error) {
        event.preventDefault();
        alert.textContent = error;
        return;
      }
      fields.namedItem('columns').value = columns.join(',');
      fields.namedItem('ids').value = scope.value === 'selected' ? Array.from(selection.keys()).join(',') : '';
      exportDialog.close();
    });
  }
}());
