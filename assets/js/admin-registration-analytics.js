(function () {
  'use strict';

  function start() {
    var panel = document.getElementById('hmdia-analytics-panel');
    if (!panel || !window.HMDIA_Registration_Admin) return;
    var users = panel.closest('[data-panel="users"]');
    if (!users) return;
    var period = panel.querySelector('[data-stats-period]');
    var dates = panel.querySelector('[data-stats-dates]');
    var from = panel.querySelector('[data-stats-start]');
    var to = panel.querySelector('[data-stats-end]');
    var range = panel.querySelector('[data-stats-range]');
    var results = panel.querySelector('[data-stats-results]');
    var message = panel.querySelector('[data-stats-message]');
    var retry = panel.querySelector('[data-stats-retry]');
    var table = panel.querySelector('[data-stats-table]');
    var plot = panel.querySelector('[data-stats-plot]');
    var chartTypes = panel.querySelectorAll('[data-stats-type]');
    var active = false;
    var request = 0;
    var controller;
    var points = [];
    var type = 'line';
    var lastWidth = 0;

    function cell(tag, text) {
      var node = document.createElement(tag);
      node.textContent = text;
      return node;
    }

    function number(value) {
      return Number(value).toLocaleString();
    }

    function drawChart() {
      if (!points.length || !plot.clientWidth || !active) return;
      var width = plot.clientWidth;
      lastWidth = width;
      var height = 224;
      var max = Math.max.apply(null, points.map(function (point) { return point.count; }));
      var step = Math.max(1, Math.ceil(max / 4));
      var left = Math.max(34, number(step * 4).length * 8 + 14);
      var right = width - 12;
      var top = 12;
      var base = height - 34;
      var area = base - top;
      var span = (right - left) / points.length;
      var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      svg.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
      svg.setAttribute('focusable', 'false');
      svg.setAttribute('direction', 'ltr');

      function shape(tag, attributes) {
        var node = document.createElementNS(svg.namespaceURI, tag);
        Object.keys(attributes).forEach(function (key) { node.setAttribute(key, attributes[key]); });
        svg.appendChild(node);
        return node;
      }

      for (var i = 0; i <= 4; i++) {
        var y = base - i * area / 4;
        shape('line', { x1: left, y1: y, x2: right, y2: y, stroke: '#e6eaf2' });
        shape('text', { x: left - 9, y: y + 4, 'text-anchor': 'end' }).textContent = number(i * step);
      }
      var coords = points.map(function (point, index) {
        return [left + span * (index + 0.5), base - area * point.count / (step * 4)];
      });
      if (type === 'line') {
        var path = coords.map(function (point) { return point.join(','); }).join(' ');
        var bottom = coords[coords.length - 1][0] + ',' + base + ' ' + coords[0][0] + ',' + base;
        shape('polygon', { points: path + ' ' + bottom, fill: '#4f46e5', opacity: '0.07' });
        shape('polyline', { points: path, stroke: '#4f46e5', 'stroke-width': 2, 'stroke-linejoin': 'round', fill: 'none' });
      }
      var columns = Math.max(1, Math.min(points.length, Math.floor((right - left) / 110)));
      var barWidth = Math.min(44, span * 0.68);
      coords.forEach(function (point, index) {
        if (type === 'bar') {
          shape('rect', { x: point[0] - barWidth / 2, y: point[1], height: base - point[1], width: barWidth, rx: 2, fill: '#4f46e5' });
        } else {
          shape('circle', { cx: point[0], cy: point[1], r: span < 10 ? 1.6 : 3.5, fill: '#4f46e5' });
        }
        var target = shape('rect', { x: left + span * index, y: 1, width: span, height: base, class: 'hmdia-reg-hit' });
        var title = document.createElementNS(svg.namespaceURI, 'title');
        title.textContent = points[index].label + ' · ' + number(points[index].count);
        target.appendChild(title);
      });
      for (var tick = 0; tick < columns; tick++) {
        var index = columns === 1 ? 0 : Math.round(tick * (points.length - 1) / (columns - 1));
        var anchor = columns === 1 ? 'middle' : tick === 0 ? 'start' : tick === columns - 1 ? 'end' : 'middle';
        shape('text', { x: columns === 1 ? (left + right) / 2 : coords[index][0], y: height - 8, 'text-anchor': anchor }).textContent = points[index].label;
      }
      plot.replaceChildren(svg);
    }

    function render(data) {
      var total = data.cards.total;
      range.textContent = data.range;
      panel.querySelectorAll('[data-stats-count]').forEach(function (value) {
        value.textContent = number(data.cards[value.dataset.statsCount]);
      });
      panel.querySelector('[data-stats-empty]').hidden = total > 0;
      panel.querySelector('[data-stats-charts]').hidden = !total;
      results.hidden = false;
      points = total ? data.trend : [];
      if (!total) return;
      panel.querySelectorAll('[data-stats-group]').forEach(function (group) {
        var rows = document.createDocumentFragment();
        data.groups[group.dataset.statsGroup].forEach(function (item) {
          var row = document.createElement('li');
          var percent = item.count * 100 / total;
          var fill = document.createElement('span');
          fill.className = 'hmdia-reg-meter';
          fill.setAttribute('aria-hidden', 'true');
          fill.style.setProperty('--share', percent + '%');
          row.appendChild(cell('span', item.label));
          row.appendChild(cell('strong', number(item.count)));
          row.appendChild(cell('span', (percent > 0 && percent < 1 ? '<1' : Math.round(percent)) + '%'));
          row.appendChild(fill);
          rows.appendChild(row);
        });
        group.replaceChildren(rows);
      });
      var transcript = document.createDocumentFragment();
      points.forEach(function (point) {
        var row = document.createElement('tr');
        var label = cell('th', point.label);
        label.scope = 'row';
        row.appendChild(label);
        row.appendChild(cell('td', number(point.count)));
        transcript.appendChild(row);
      });
      table.replaceChildren(transcript);
      drawChart();
    }

    function cancel() {
      request++;
      if (controller) controller.abort();
      controller = null;
      results.setAttribute('aria-busy', 'false');
    }

    function load() {
      cancel();
      if (!active) return;
      var body = new URLSearchParams();
      body.set('action', panel.dataset.action);
      body.set('nonce', panel.dataset.nonce);
      body.set('period', period.value);
      retry.hidden = true;
      results.hidden = true;
      range.textContent = '';
      message.classList.remove('screen-reader-text');
      if (period.value === 'custom') {
        if (!from.value || !to.value || from.value > to.value || !from.validity.valid || !to.validity.valid) {
          message.textContent = panel.dataset.dateError;
          return;
        }
        body.set('start', from.value);
        body.set('end', to.value);
      }
      var current = request;
      message.textContent = panel.dataset.loading;
      results.setAttribute('aria-busy', 'true');
      controller = typeof AbortController === 'function' ? new AbortController() : null;
      fetch(window.HMDIA_Registration_Admin.ajaxUrl, {
        method: 'POST', credentials: 'same-origin', body: body,
        signal: controller ? controller.signal : undefined
      }).then(function (response) {
        return response.json();
      }).then(function (response) {
        if (current !== request) return;
        results.setAttribute('aria-busy', 'false');
        if (!response.success || !response.data) {
          message.textContent = (response.data && response.data.message) || panel.dataset.error;
          retry.hidden = false;
          return;
        }
        render(response.data);
        message.classList.add('screen-reader-text');
        message.textContent = response.data.status;
      }).catch(function () {
        if (current !== request) return;
        results.setAttribute('aria-busy', 'false');
        results.hidden = true;
        message.textContent = panel.dataset.error;
        retry.hidden = false;
      });
    }

    function onViewChange() {
      var open = !panel.hidden && !users.hidden && users.classList.contains('active');
      if (active === open) return;
      active = open;
      if (open) load();
      else cancel();
    }

    period.addEventListener('change', function () {
      dates.hidden = period.value !== 'custom';
      if (dates.hidden) load();
      else from.focus();
    });
    panel.querySelector('[data-stats-apply]').addEventListener('click', load);
    retry.addEventListener('click', load);
    var filter = document.getElementById('hmdia-analytics-filter');
    if (filter) filter.addEventListener('submit', function (event) {
      event.preventDefault();
      load();
    });
    dates.addEventListener('keydown', function (event) {
      if (event.key === 'Enter' && event.target.tagName === 'INPUT') {
        event.preventDefault();
        load();
      }
    });
    chartTypes.forEach(function (button) {
      button.addEventListener('click', function () {
        type = button.dataset.statsType;
        chartTypes.forEach(function (other) { other.setAttribute('aria-pressed', other === button ? 'true' : 'false'); });
        drawChart();
      });
    });
    var watch = new MutationObserver(onViewChange);
    watch.observe(users, { attributes: true, attributeFilter: ['class', 'hidden'] });
    watch.observe(panel, { attributes: true, attributeFilter: ['hidden'] });
    if (window.ResizeObserver) {
      new ResizeObserver(function () {
        if (lastWidth !== plot.clientWidth) drawChart();
      }).observe(plot);
    } else {
      window.addEventListener('resize', drawChart);
    }
    dates.hidden = period.value !== 'custom';
    onViewChange();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
