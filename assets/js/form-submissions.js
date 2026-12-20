/* Administrative reporting controls and progressive submission details. */
(function () {
    'use strict';
    var root = document.querySelector('.sav-form-submissions-page');
    if (!root || !window.fetch || !window.AbortController) { return; }
    var text = window.HMDIA_Form_Submissions_Text || {}, form = root.querySelector('.sav-submission-filters');
    function el(tag, className, content) { var node = document.createElement(tag); if (className) { node.className = className; } if (content !== undefined) { node.textContent = content; } return node; }
    function button(className, label) { var node = el('button', className, label); node.type = 'button'; return node; }
    function icon(name) { var node = el('span', 'dashicons dashicons-' + name); node.setAttribute('aria-hidden', 'true'); return node; }
    function focus(node) { if (node && node.isConnected) { try { node.focus({preventScroll: true}); } catch (error) { var x = scrollX, y = scrollY; node.focus(); window.scrollTo(x, y); } } }
    function reduced() { return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches; }
    function focusables(node) { return Array.prototype.filter.call(node.querySelectorAll('a[href],button,input,select,textarea,[tabindex]'), function (item) { return item.tabIndex >= 0 && !item.disabled && item.getClientRects().length; }); }
    function fragment(html) { var doc = new DOMParser().parseFromString(html, 'text/html'); doc.querySelectorAll('script,style,iframe,object,embed,link,base').forEach(function (node) { node.remove(); }); var frag = document.createDocumentFragment(); Array.prototype.forEach.call(doc.body.childNodes, function (node) { frag.appendChild(document.importNode(node, true)); }); return frag; }
    function replace(node, html) { if (node) { node.replaceChildren(fragment(html)); } }
    var filtersController = null, filtersSerial = 0, searchTimer = 0, chartData = null, chartType = 'line';
    var period = form && form.elements.period, start = form && form.elements.start, end = form && form.elements.end, search = form && form.elements.s, status = form && form.elements.status;
    var formFilter = form && form.elements.hmdia_form;
    var filterNames = ['status', 'period', 's', 'start', 'end', 'hmdia_form'];
    var reportStatus = el('p', 'sav-submission-report-status'); reportStatus.setAttribute('role', 'status'); reportStatus.setAttribute('aria-live', 'polite'); reportStatus.hidden = true;
    if (form) { form.insertAdjacentElement('afterend', reportStatus); }
    function syncMetrics(value) { root.querySelectorAll('[data-sav-submission-status]').forEach(function (node) { var selected = node.getAttribute('data-sav-submission-status') === value && !node.classList.contains('is-total'); node.classList.toggle('is-active', selected); node.setAttribute('aria-current', selected ? 'true' : 'false'); }); }
    function syncExport() { var exportForm = root.querySelector('[data-sav-submission-export]'); if (!form || !exportForm) { return; } filterNames.forEach(function (key) { if (form.elements[key] && exportForm.elements[key]) { exportForm.elements[key].value = form.elements[key].value; } }); }
    function filterSnapshot() {
        return form ? JSON.stringify(filterNames.map(function (key) { return form.elements[key] ? form.elements[key].value : null; })) : '';
    }
    function fetchReport(page) {
        if (!form || !text.ajax_url || !text.nonce) { return; }
        clearTimeout(searchTimer);
        searchTimer = 0;
        if (filtersController) { filtersController.abort(); }
        var request = ++filtersSerial, controller = filtersController = new AbortController(), body = new FormData();
        body.set('action', 'hmdia_registration_filter_form_submissions'); body.set('nonce', text.nonce);
        filterNames.forEach(function (key) { if (form.elements[key]) { body.set(key, form.elements[key].value); } }); body.set('paged', String(page || 1));
        root.classList.add('is-filtering'); root.querySelector('.sav-submissions-card').setAttribute('aria-busy', 'true');
        reportStatus.hidden = false; reportStatus.setAttribute('role', 'status'); reportStatus.textContent = text.search_loading;
        var timer = setTimeout(function () { controller.abort(); }, 20000);
        fetch(text.ajax_url, {method:'POST',body:body,credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal}).then(function (response) { if (!response.ok) { throw Error('response'); } return response.json(); }).then(function (result) {
            if (request !== filtersSerial) { return; }
            if (!result || result.success !== true || !result.data || typeof result.data.table_html !== 'string' || typeof result.data.pagination_html !== 'string') { throw Error('shape'); }
            var data = result.data;
            var currentFocus=document.activeElement, table=root.querySelector('.sav-submission-table-wrap'), pagination=root.querySelector('[data-sav-submission-pagination]');
            var focusedRow=table.contains(currentFocus)&&currentFocus.closest('a.sav-submission-title,a.sav-submission-view')?currentFocus:null;
            var focusedId=focusedRow?new URL(focusedRow.href,location.href).searchParams.get('submission'):null, paginationFocused=pagination.contains(currentFocus);
            replace(table, data.table_html); replace(pagination, data.pagination_html);
            if (columnsControl) { columnsControl.sync(); }
            if(focusedId){var replacement=Array.prototype.find.call(table.querySelectorAll('a.sav-submission-view'),function(link){return new URL(link.href,location.href).searchParams.get('submission')===focusedId;});focus(replacement||search);}else if(paginationFocused){var currentPage=pagination.querySelector('[aria-current="page"]');if(currentPage){currentPage.tabIndex=-1;focus(currentPage);}else{focus(search);}}
            Object.keys(data.counts || {}).forEach(function (key) { root.querySelectorAll('.sav-submission-metric.is-' + key + ' strong' + (key === 'total' ? ',.sav-submission-metric.is-all strong' : '')).forEach(function (node) { node.textContent = String(data.counts[key]); }); });
            if (data.filters) { status.value = data.filters.status; period.value = data.filters.period; start.value = data.filters.start || ''; end.value = data.filters.end || ''; }
            syncMetrics(status.value); if (statusProxy) { statusProxy.sync(); } if (dateControl) { dateControl.sync(); }
            if (formProxy && data.filters) {
                formFilter.value = data.filters.hmdia_form;
                formProxy.sync();
            }
            chartData = data.chart; drawChart(); syncExport();
            if (data.url) { var url = new URL(data.url, location.href); if (url.origin === location.origin && url.pathname === location.pathname) { history.replaceState(history.state, '', url.href); } }
            reportStatus.textContent = ''; reportStatus.hidden = true;
        }).catch(function () { if (request === filtersSerial) { reportStatus.setAttribute('role', 'alert'); reportStatus.textContent = text.search_error; reportStatus.hidden = false; } }).finally(function () { clearTimeout(timer); if (request === filtersSerial) { filtersController = null; root.classList.remove('is-filtering'); root.querySelector('.sav-submissions-card').removeAttribute('aria-busy'); } });
    }
    function drawChart() {
        var target = root.querySelector('[data-sav-submission-chart]'); if (!target || !chartData) { return; }
        var labels = chartData.labels || [], values = chartData.values || [], ns = 'http://www.w3.org/2000/svg'; target.replaceChildren();
        if (!labels.length) { target.appendChild(el('p', 'sav-submission-chart-empty', text.chart_empty)); return; }
        var w = 1200, h = 230, pad = {left:40,right:15,top:18,bottom:34}, maximum = Math.max(4, Math.ceil(Math.max.apply(null, values)/4)*4), from = Date.parse(chartData.range_start || labels[0]), until = Date.parse(chartData.range_end || labels[labels.length - 1]), span = Math.max(86400000, until - from);
        var svg = document.createElementNS(ns, 'svg'); svg.setAttribute('viewBox', '0 0 ' + w + ' ' + h); svg.setAttribute('role', 'img'); svg.setAttribute('aria-label', text.submissions);
        var title = document.createElementNS(ns, 'title'); title.textContent = text.submissions; svg.appendChild(title);
        function shape(tag, attrs) { var node = document.createElementNS(ns, tag); Object.keys(attrs).forEach(function (key) { node.setAttribute(key, attrs[key]); }); svg.appendChild(node); return node; }
        for (var i = 0; i < 5; i++) { var yy = pad.top + (h-pad.top-pad.bottom)*i/4; shape('line', {x1:pad.left,y1:yy,x2:w-pad.right,y2:yy,stroke:'#eef2f7'}); var axis = shape('text', {x:pad.left-8,y:yy+4,'text-anchor':'end',class:'sav-submission-chart-label'}); axis.textContent = String(Math.round(maximum*(4-i)/4)); }
        var points = [], innerWidth = w-pad.left-pad.right, innerHeight = h-pad.top-pad.bottom;
        labels.forEach(function (day,index) { var x = pad.left + (Date.parse(day)-from)/span*innerWidth; if (labels.length === 1) { x = pad.left + innerWidth/2; } var y = pad.top + innerHeight*(1-(Number(values[index]) || 0)/maximum); points.push([x,y]); });
        if (chartType === 'line') { shape('polyline', {points:points.map(function (p) { return p.join(','); }).join(' '),fill:'none',stroke:'#4f46e5','stroke-width':'3','stroke-linejoin':'round','stroke-linecap':'round'}); }
        var dayWidth = Math.max(2, Math.min(48, innerWidth/(span/86400000+1)*.65));
        points.forEach(function (point,index) { var node = chartType === 'bar' ? shape('rect', {x:point[0]-dayWidth/2,y:point[1],width:dayWidth,height:Math.max(0,pad.top+innerHeight-point[1]),rx:'2',fill:'#4f46e5'}) : shape('circle', {cx:point[0],cy:point[1],r:labels.length < 40 ? 4 : 2,fill:'#4f46e5'}); var tip = document.createElementNS(ns,'title'); tip.textContent = labels[index] + ': ' + values[index]; node.appendChild(tip); });
        var indices = [0,Math.floor((labels.length-1)/3),Math.floor((labels.length-1)*2/3),labels.length-1].filter(function (value,index,array) { return array.indexOf(value) === index; });
        indices.forEach(function (index) { var label = shape('text', {x:points[index][0],y:h-8,'text-anchor':index===0?'start':index===labels.length-1?'end':'middle',class:'sav-submission-chart-label'}); label.textContent = labels[index]; });
        target.appendChild(svg);
        var accessibleChart = el('div', 'sav-submission-chart-transcript');
        var table = el('table'), caption = el('caption', '', text.submissions), row = el('tr');
        table.appendChild(caption);
        row.appendChild(el('th', '', text.from));
        row.appendChild(el('th', '', text.submissions));
        table.appendChild(row);
        labels.forEach(function (day, index) {
            var entry = el('tr');
            entry.appendChild(el('td', '', day));
            entry.appendChild(el('td', '', String(values[index])));
            table.appendChild(entry);
        });
        accessibleChart.appendChild(table);
        target.appendChild(accessibleChart);
    }
    // Native select remains the data authority; only the HMDIA presentation is enhanced.
    function enhanceFilter(select) {
        var wrap = el('div','sav-submission-status-select'), trigger = button('sav-submission-select-trigger',''), label=el('span'), menu=el('div','sav-submission-select-menu');
        var id='sav-submission-' + select.name + '-options';menu.id=id;menu.setAttribute('role','listbox');menu.setAttribute('aria-label', select.getAttribute('aria-label'));
        trigger.appendChild(label);trigger.appendChild(icon('arrow-down-alt2'));trigger.setAttribute('aria-haspopup','listbox');trigger.setAttribute('aria-expanded','false');trigger.setAttribute('aria-controls',id);
        select.parentNode.insertBefore(wrap,select);wrap.appendChild(select);wrap.appendChild(trigger);wrap.appendChild(menu);menu.hidden=true;select.classList.add('sav-submission-native-select');select.tabIndex=-1;select.setAttribute('aria-hidden','true');
        function close(restore) { menu.hidden=true;trigger.setAttribute('aria-expanded','false');wrap.appendChild(menu);if(restore){focus(trigger);} }
        function position() { var rect=trigger.getBoundingClientRect(),width=Math.min(Math.max(rect.width,180),innerWidth-16);menu.style.width=width+'px';menu.style.left=Math.min(Math.max(8,rect.left),innerWidth-width-8)+'px';var below=innerHeight-rect.bottom-13,above=rect.top-13,useAbove=below<180&&above>below;menu.style.maxHeight=Math.max(50,Math.min(286,useAbove?above:below))+'px';menu.style.top=(useAbove?Math.max(8,rect.top-menu.offsetHeight-5):rect.bottom+5)+'px'; }
        function sync() { var focusedValue=!menu.hidden&&menu.contains(document.activeElement)?document.activeElement.dataset.value:null;var selected=select.options[select.selectedIndex];label.textContent=selected?selected.textContent:'';trigger.setAttribute('aria-label',(select.getAttribute('aria-label')||'')+': '+label.textContent);menu.replaceChildren();Array.prototype.forEach.call(select.options,function(option){var item=button('',option.textContent);item.setAttribute('role','option');item.setAttribute('aria-selected',option.selected?'true':'false');item.disabled=option.disabled;item.dataset.value=option.value;item.addEventListener('click',function(){select.value=option.value;select.dispatchEvent(new Event('change',{bubbles:true}));close(true);});menu.appendChild(item);});if(focusedValue!==null&&focusedValue!==undefined){focus(Array.prototype.find.call(menu.querySelectorAll('button'),function(node){return node.dataset.value===focusedValue;}));} }
        function open() { if(dateControl){dateControl.close(false);}menu.hidden=false;document.body.appendChild(menu);trigger.setAttribute('aria-expanded','true');position();focus(menu.querySelector('[aria-selected="true"]')||menu.querySelector('button')); }
        trigger.addEventListener('click',function(){if(menu.hidden){open();}else{close(true);}});
        trigger.addEventListener('keydown',function(event){if(['ArrowDown','ArrowUp','Enter',' '].includes(event.key)){event.preventDefault();open();}});
        menu.addEventListener('keydown',function(event){var options=Array.prototype.slice.call(menu.querySelectorAll('button:not(:disabled)')),index=options.indexOf(document.activeElement),next=index;if(event.key==='Escape'){event.preventDefault();close(true);return;}if(event.key==='ArrowDown'){next=Math.min(options.length-1,index+1);}else if(event.key==='ArrowUp'){next=Math.max(0,index-1);}else if(event.key==='Home'){next=0;}else if(event.key==='End'){next=options.length-1;}else{return;}event.preventDefault();focus(options[next]);});
        select.addEventListener('change',sync);document.addEventListener('pointerdown',function(event){if(!menu.hidden&&!menu.contains(event.target)&&!trigger.contains(event.target)){close(false);}});document.addEventListener('focusin',function(event){if(!menu.hidden&&!menu.contains(event.target)&&!trigger.contains(event.target)){close(false);}});window.addEventListener('resize',function(){if(!menu.hidden){position();}});document.addEventListener('scroll',function(event){if(!menu.hidden&&!menu.contains(event.target)){position();}},true);sync();return{sync:sync,close:close};
    }
    function iso(date) { return date.getUTCFullYear()+'-'+String(date.getUTCMonth()+1).padStart(2,'0')+'-'+String(date.getUTCDate()).padStart(2,'0'); }
    function parse(date) { return new Date(date+'T00:00:00Z'); }
    function createDates(container) {
        var trigger=button('sav-submission-date-trigger',''), value=el('span'), popup=el('div','sav-submission-date-popup'), calendar=el('div','sav-submission-calendars'), controls=el('div','sav-submission-range-controls'), message=el('p','sav-submission-range-error');
        var first=el('input'),last=el('input');first.type=last.type='date';first.setAttribute('aria-label',text.from);last.setAttribute('aria-label',text.to);first.max=last.max=text.today;
        var apply=button('button button-primary',text.apply),cancel=button('button',text.cancel),previous=button('sav-submission-calendar-prev',''),next=button('sav-submission-calendar-next','');previous.appendChild(icon('arrow-left-alt2'));next.appendChild(icon('arrow-right-alt2'));previous.setAttribute('aria-label',text.previous_month);next.setAttribute('aria-label',text.next_month);
        var month=0,draftStart='',draftEnd='',selectingEnd=false,opened=false,lastFocus=null;
        trigger.appendChild(icon('calendar-alt'));trigger.appendChild(value);trigger.appendChild(icon('arrow-down-alt2'));trigger.setAttribute('aria-expanded','false');trigger.setAttribute('aria-controls','sav-submission-date-popup');popup.id='sav-submission-date-popup';popup.setAttribute('role','dialog');popup.setAttribute('aria-label',text.date_range);popup.hidden=true;
        controls.appendChild(first);controls.appendChild(el('span','','–'));controls.appendChild(last);controls.appendChild(apply);controls.appendChild(cancel);popup.appendChild(controls);popup.appendChild(calendar);popup.appendChild(message);message.hidden=true;message.setAttribute('role','alert');
        var presets=el('div','sav-submission-date-presets');var keys=['today','yesterday','this_week','last_week','7','30','60','90','this_month','last_month','3_months','6_months','12_months','this_year','last_year','all'];
        keys.forEach(function(key){var label=text.presets&&text.presets[key];if(!label){return;}var pick=button('',label);pick.dataset.preset=key;pick.addEventListener('click',function(){period.value=key;start.value='';end.value='';close(true);fetchReport(1);});presets.appendChild(pick);});popup.appendChild(presets);container.appendChild(trigger);container.appendChild(popup);
        function position() { var rect=trigger.getBoundingClientRect(),width=Math.min(585,innerWidth-24);popup.style.width=width+'px';popup.style.left=Math.min(Math.max(12,rect.left),innerWidth-width-12)+'px';popup.style.maxHeight=(innerHeight-24)+'px';popup.style.top=Math.min(rect.bottom+8,Math.max(12,innerHeight-Math.min(popup.scrollHeight,innerHeight-24)-12))+'px'; }
        function sync() { value.textContent=(period.value==='custom'&&start.value&&end.value)?start.value+' – '+end.value:(text.presets&&text.presets[period.value])||text.date_range; }
        function close(restore) { opened=false;popup.hidden=true;trigger.setAttribute('aria-expanded','false');container.appendChild(popup);if(restore){focus(trigger);} }
        function render() {
            calendar.replaceChildren();calendar.appendChild(previous);calendar.appendChild(next);
            for(var offset=0;offset<2;offset++) {var d=new Date(month);d.setUTCMonth(d.getUTCMonth()+offset);var grid=el('section','sav-submission-month'),heading=el('h3','',(text.months[d.getUTCMonth()]||'')+' '+d.getUTCFullYear()),days=el('div','sav-submission-days');grid.appendChild(heading);var weekStart=Number(text.week_start)||0;for(var k=0;k<7;k++){days.appendChild(el('span','sav-submission-weekday',text.weekdays[(k+weekStart)%7]));}var count=new Date(Date.UTC(d.getUTCFullYear(),d.getUTCMonth()+1,0)).getUTCDate(),shift=(d.getUTCDay()-weekStart+7)%7;for(var gap=0;gap<shift;gap++){days.appendChild(el('span'));}for(var number=1;number<=count;number++){var day=iso(new Date(Date.UTC(d.getUTCFullYear(),d.getUTCMonth(),number))),pick=button('',String(number));pick.dataset.day=day;pick.disabled=day>text.today;pick.setAttribute('aria-label',day);pick.classList.toggle('is-start',day===draftStart);pick.classList.toggle('is-end',day===draftEnd);pick.classList.toggle('is-in-range',!!draftStart&&!!draftEnd&&day>draftStart&&day<draftEnd);pick.addEventListener('click',function(event){var chosen=event.currentTarget.dataset.day;if(!selectingEnd){draftStart=chosen;draftEnd='';selectingEnd=true;}else{if(chosen<draftStart){draftEnd=draftStart;draftStart=chosen;}else{draftEnd=chosen;}selectingEnd=false;}first.value=draftStart;last.value=draftEnd;render();focus(calendar.querySelector('[data-day="'+chosen+'"]'));});days.appendChild(pick);}grid.appendChild(days);calendar.appendChild(grid);}
            presets.querySelectorAll('button').forEach(function(node){node.classList.toggle('is-active',node.dataset.preset===period.value);});if(opened){position();}
        }
        previous.addEventListener('click',function(){var d=new Date(month);d.setUTCMonth(d.getUTCMonth()-1);month=d.getTime();render();focus(previous);});next.addEventListener('click',function(){var d=new Date(month);d.setUTCMonth(d.getUTCMonth()+1);month=d.getTime();render();focus(next);});
        first.addEventListener('change',function(){draftStart=first.value;render();});last.addEventListener('change',function(){draftEnd=last.value;render();});
        apply.addEventListener('click',function(){if(!first.value||!last.value||first.value>last.value||last.value>text.today){message.hidden=false;message.textContent=text.range_error;position();return;}period.value='custom';start.value=first.value;end.value=last.value;close(true);sync();fetchReport(1);});cancel.addEventListener('click',function(){close(true);});
        trigger.addEventListener('click',function(){if(opened){close(true);return;}if(statusProxy){statusProxy.close(false);}draftStart=start.value||text.today;draftEnd=end.value||text.today;first.value=draftStart;last.value=draftEnd;selectingEnd=false;message.hidden=true;var d=parse(draftEnd);d.setUTCDate(1);if(innerWidth>480){d.setUTCMonth(d.getUTCMonth()-1);}month=d.getTime();opened=true;popup.hidden=false;document.body.appendChild(popup);trigger.setAttribute('aria-expanded','true');render();position();focus(first);});
        popup.addEventListener('keydown',function(event){if(event.key==='Escape'){event.preventDefault();close(true);}else if(['ArrowLeft','ArrowRight','ArrowUp','ArrowDown','Home','End'].includes(event.key)&&event.target.dataset.day){event.preventDefault();var d=parse(event.target.dataset.day),key=event.key,step=key==='ArrowLeft'?-1:key==='ArrowRight'?1:key==='ArrowUp'?-7:key==='ArrowDown'?7:key==='Home'?-((d.getUTCDay()-(Number(text.week_start)||0)+7)%7):6-((d.getUTCDay()-(Number(text.week_start)||0)+7)%7);d.setUTCDate(d.getUTCDate()+step);var target=iso(d);if(target>text.today){return;}var found=calendar.querySelector('[data-day="'+target+'"]');if(!found){d.setUTCDate(1);month=d.getTime();render();found=calendar.querySelector('[data-day="'+target+'"]');}focus(found);}});
        document.addEventListener('pointerdown',function(event){if(opened&&!popup.contains(event.target)&&!trigger.contains(event.target)){close(false);}});document.addEventListener('focusin',function(event){if(opened&&!popup.contains(event.target)&&!trigger.contains(event.target)){close(false);}});window.addEventListener('resize',function(){if(opened){position();}});document.addEventListener('scroll',function(event){if(opened&&!popup.contains(event.target)){position();}},true);
        var native=form.querySelector('[data-sav-submission-native-dates]');if(native){native.hidden=true;}sync();return{sync:sync,close:close};
    }
    function createColumnControls() {
        var trigger = root.querySelector('[data-hmdia-submission-columns]');
        if (!trigger || !text.ajax_url || !text.columns_nonce) { return null; }

        var home = trigger.parentElement;
        var popup = root.querySelector('#hmdia-submission-columns');
        var switches = popup.querySelector('[data-hmdia-submission-column-switches]');
        var closeButton = popup.querySelector('.sav-submission-columns-close');
        var resetButton = popup.querySelector('.sav-submission-columns-reset');
        var error = root.querySelector('[data-hmdia-submission-column-error]');
        var defaults = text.column_defaults;
        var saved = Object.assign({}, text.column_preferences);
        var pending = [];

        function paint() {
            var settings = Object.assign({}, saved);
            pending.forEach(function (change) {
                if (change.column === 'reset') { Object.assign(settings, defaults); }
                else { settings[change.column] = change.visible; }
            });
            root.querySelectorAll('[data-hmdia-submission-column]').forEach(function (cell) {
                cell.hidden = settings[cell.dataset.hmdiaSubmissionColumn] === false;
            });
            var empty = root.querySelector('.sav-submission-empty');
            if (empty) { empty.colSpan = root.querySelectorAll('.sav-submission-table th:not([hidden])').length; }
            switches.querySelectorAll('input').forEach(function (input) {
                input.checked = settings[input.dataset.column] !== false;
            });
        }

        function saveNext() {
            var change = pending[0];
            if (!change) { return; }

            var body = new FormData();
            body.set('action', 'hmdia_registration_save_submission_columns');
            body.set('nonce', text.columns_nonce);
            body.set('column', change.column);
            if (change.column !== 'reset') { body.set('visible', change.visible ? '1' : '0'); }
            var controller = new AbortController();
            var timer = setTimeout(function () { controller.abort(); }, 20000);
            fetch(text.ajax_url, {method: 'POST', body: body, credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal})
                .then(function (response) {
                    if (!response.ok) { throw Error('response'); }
                    return response.json();
                })
                .then(function (result) {
                    if (!result || result.success !== true || !result.data || !Object.keys(defaults).every(function (key) { return typeof result.data[key] === 'boolean'; })) { throw Error('shape'); }
                    saved = result.data;
                })
                .catch(function () {
                    error.textContent = text.column_save_error;
                    error.hidden = false;
                })
                .finally(function () {
                    clearTimeout(timer);
                    pending.shift();
                    paint();
                    saveNext();
                });
        }

        function changeColumn(column, visible) {
            error.hidden = true;
            pending.push({column: column, visible: visible});
            paint();
            if (pending.length === 1) { saveNext(); }
        }

        function sync() {
            var focused = switches.contains(document.activeElement) ? document.activeElement.dataset.column : '';
            switches.replaceChildren();
            root.querySelectorAll('.sav-submission-table th[data-hmdia-submission-column]').forEach(function (heading) {
                var row = el('label', 'sav-submission-column-option');
                var control = el('span', 'sav-switch');
                var input = el('input');
                input.type = 'checkbox';
                input.dataset.column = heading.dataset.hmdiaSubmissionColumn;
                input.setAttribute('role', 'switch');
                input.addEventListener('change', function () { changeColumn(input.dataset.column, input.checked); });
                var track = el('i');
                track.setAttribute('aria-hidden', 'true');
                control.append(input, track);
                row.append(el('span', '', heading.textContent), control);
                switches.appendChild(row);
            });
            paint();
            if (focused) {
                focus(Array.prototype.find.call(switches.querySelectorAll('input'), function (input) { return input.dataset.column === focused; }) || closeButton);
            }
            if (!popup.hidden) { position(); }
        }

        function position() {
            var rect = trigger.getBoundingClientRect();
            var width = Math.min(304, innerWidth - 24);
            var left = popup.dir === 'rtl' ? rect.left : rect.right - width;
            popup.style.width = width + 'px';
            popup.style.left = Math.min(Math.max(12, left), innerWidth - width - 12) + 'px';
            var below = innerHeight - rect.bottom - 20;
            var above = rect.top - 20;
            var placeAbove = below < popup.scrollHeight && above > below;
            var height = Math.max(72, placeAbove ? above : below);
            popup.style.maxHeight = height + 'px';
            var top = placeAbove ? rect.top - Math.min(height, popup.scrollHeight) - 8 : rect.bottom + 8;
            popup.style.top = Math.min(Math.max(12, top), Math.max(12, innerHeight - Math.min(height, popup.scrollHeight) - 12)) + 'px';
        }

        function close(restore) {
            if (popup.hidden) { return; }
            popup.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
            home.appendChild(popup);
            popup.removeAttribute('style');
            if (restore) { focus(trigger); }
        }

        trigger.addEventListener('click', function () {
            if (!popup.hidden) { close(true); return; }
            if (statusProxy) { statusProxy.close(false); }
            if (formProxy) { formProxy.close(false); }
            if (dateControl) { dateControl.close(false); }
            popup.dir = window.getComputedStyle(trigger).direction === 'rtl' ? 'rtl' : 'ltr';
            document.body.appendChild(popup);
            popup.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
            position();
            focus(closeButton);
        });
        closeButton.addEventListener('click', function () { close(true); });
        resetButton.addEventListener('click', function () { changeColumn('reset'); });
        popup.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                close(true);
            } else if (event.key === 'Tab' && event.shiftKey && event.target === closeButton) {
                event.preventDefault();
                close(true);
            } else if (event.key === 'Tab' && !event.shiftKey && event.target === resetButton) {
                var next = focusables(root).find(function (item) {
                    return trigger.compareDocumentPosition(item) & Node.DOCUMENT_POSITION_FOLLOWING && !item.closest('[hidden]');
                });
                close(!next);
                if (next) { event.preventDefault(); focus(next); }
            }
        });
        function closeOutside(event) {
            if (!popup.contains(event.target) && !trigger.contains(event.target)) { close(false); }
        }
        document.addEventListener('pointerdown', closeOutside);
        document.addEventListener('focusin', closeOutside);
        window.addEventListener('resize', function () { if (!popup.hidden) { position(); } });
        document.addEventListener('scroll', function (event) { if (!popup.hidden && !popup.contains(event.target)) { position(); } }, true);

        sync();
        trigger.hidden = false;
        return {sync: sync, close: close};
    }
    var statusProxy = status ? enhanceFilter(status) : null;
    var formProxy = formFilter ? enhanceFilter(formFilter) : null;
    var dateControl = form && root.querySelector('[data-sav-submission-date]') ? createDates(root.querySelector('[data-sav-submission-date]')) : null;
    var columnsControl = createColumnControls();
    if (formFilter) { formFilter.addEventListener('change', function () { fetchReport(1); }); }
    if(form&&text.ajax_url&&text.nonce){form.addEventListener('submit',function(event){event.preventDefault();fetchReport(1);});search.addEventListener('input',function(){clearTimeout(searchTimer);searchTimer=setTimeout(function(){fetchReport(1);},300);});status.addEventListener('change',function(){syncMetrics(status.value);fetchReport(1);});form.classList.add('is-enhanced');syncExport();root.addEventListener('click',function(event){var metric=event.target.closest('[data-sav-submission-status]'),pageLink=event.target.closest('[data-sav-submission-pagination] a');if(metric){event.preventDefault();status.value=metric.getAttribute('data-sav-submission-status');status.dispatchEvent(new Event('change',{bubbles:true}));}else if(pageLink){event.preventDefault();fetchReport(Number(new URL(pageLink.href).searchParams.get('paged'))||1);}});}
    root.querySelectorAll('[data-sav-submission-chart-type]').forEach(function(node){node.addEventListener('click',function(){chartType=node.getAttribute('data-sav-submission-chart-type')==='bar'?'bar':'line';root.querySelectorAll('[data-sav-submission-chart-type]').forEach(function(item){item.setAttribute('aria-pressed',item===node?'true':'false');});drawChart();});});
    function readChart(source) {
        var data = source.querySelector('#sav-submission-chart-data');
        if (!data) { return; }
        try {
            chartData = JSON.parse(data.textContent);
            drawChart();
        } catch (error) {}
    }
    readChart(root);

    // The same off-canvas lifecycle as Users → View/Edit: stable panel, no early focus.
    var active=null,drawerController=null,drawerSerial=0,opener=null,inertNodes=[],oldOverflow='',closeTimer=0,focusTimer=0;
    function lock(drawer){oldOverflow=document.body.style.overflow;document.body.style.overflow='hidden';inertNodes=Array.prototype.map.call(document.body.children,function(node){var was=node.inert;if(node!==drawer&&!/^(SCRIPT|STYLE|LINK)$/.test(node.tagName)){node.inert=true;}return[node,was];});}
    function unlock(){inertNodes.forEach(function(item){item[0].inert=item[1];});inertNodes=[];document.body.style.overflow=oldOverflow;}
    function attach(drawer, pointerOpened) {
        clearTimeout(closeTimer);
        document.querySelectorAll('.sav-submission-drawer[aria-hidden="true"]').forEach(function (node) { node.remove(); });
        if (inertNodes.length) { unlock(); }
        active = drawer;
        drawer.classList.remove('is-open');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.appendChild(drawer);
        lock(drawer);
        var panel = drawer.querySelector('.sav-submission-drawer-panel');
        panel.tabIndex = -1;
        void panel.offsetWidth;
        function arrive() {
            if (active !== drawer) { return; }
            focus(pointerOpened ? panel : drawer.querySelector('.sav-submission-drawer-close'));
        }
        requestAnimationFrame(function () {
            if (active !== drawer) { return; }
            drawer.classList.add('is-open');
            if (reduced()) { arrive(); }
            else { focusTimer = setTimeout(arrive, 420); }
        });
    }
    function closeDrawer() {
        drawerSerial++;
        if (drawerController) { drawerController.abort(); drawerController = null; }
        clearTimeout(focusTimer);
        var drawer = active;
        if (!drawer) { return; }
        active = null;
        drawer.classList.remove('is-open');
        drawer.setAttribute('aria-hidden', 'true');
        var target = opener;
        opener = null;
        function finish() {
            drawer.remove();
            unlock();
            var restored = target;
            if (target && !target.isConnected) {
                var id = new URL(target.href, location.href).searchParams.get('submission');
                var selector = target.classList.contains('sav-submission-title') ? 'a.sav-submission-title' : 'a.sav-submission-view';
                restored = Array.prototype.find.call(root.querySelectorAll(selector), function (link) {
                    return new URL(link.href, location.href).searchParams.get('submission') === id;
                });
            }
            focus(restored && restored.isConnected ? restored : search);
        }
        if (reduced()) { finish(); }
        else { closeTimer = setTimeout(finish, 400); }
        var url = new URL(location.href);
        if (url.searchParams.has('submission')) {
            url.searchParams.delete('submission');
            url.searchParams.delete('_sav_read_nonce');
            history.replaceState(history.state, '', url.href);
        }
    }
    function shell(){var drawer=el('div','sav-submission-drawer'),backdrop=el('a','sav-submission-drawer-backdrop'),panel=el('section','sav-submission-drawer-panel'),header=el('header'),heading=el('h2','',text.title),exit=el('a','sav-submission-drawer-close'),message=el('div','sav-submission-drawer-message',text.loading);drawer.setAttribute('role','dialog');drawer.setAttribute('aria-modal','true');drawer.setAttribute('aria-label',text.title);backdrop.href=location.href;backdrop.tabIndex=-1;backdrop.setAttribute('aria-label',text.close);exit.href=location.href;exit.setAttribute('aria-label',text.close);exit.appendChild(icon('no-alt'));header.appendChild(heading);header.appendChild(exit);panel.appendChild(header);message.setAttribute('role','status');panel.appendChild(message);panel.setAttribute('aria-busy','true');drawer.appendChild(backdrop);drawer.appendChild(panel);return drawer;}
    function refreshReportFromDrawer(source) {
        var table = source.querySelector('.sav-submission-table-wrap');
        var pagination = source.querySelector('[data-sav-submission-pagination]');
        if (!table || !pagination) { return; }
        replace(root.querySelector('.sav-submission-table-wrap'), table.innerHTML);
        if (columnsControl) { columnsControl.sync(); }
        replace(root.querySelector('[data-sav-submission-pagination]'), pagination.innerHTML);
        Array.prototype.forEach.call(root.querySelectorAll('.sav-submission-metric'), function (metric) {
            var incoming = source.querySelector('.sav-submission-metric.is-' + (metric.classList.contains('is-total') ? 'total' : metric.getAttribute('data-sav-submission-status')) + ' strong');
            if (incoming) { metric.querySelector('strong').textContent = incoming.textContent; }
        });
        readChart(source);
        reportStatus.textContent = '';
        reportStatus.hidden = true;
    }
    root.classList.add('has-submission-row-links');
    root.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.detail > 1) { return; }
        var link = event.target.closest('a.sav-submission-title,a.sav-submission-view');
        if (!link) {
            var row = event.target.closest('[data-sav-submission-row]');
            if (!row || event.target.closest('a,button,input,select,textarea,label,summary,[role=button],[role=link],[contenteditable]') || (window.getSelection && String(window.getSelection()).length)) { return; }
            link = row.querySelector('a.sav-submission-title');
        }
        if (!link) { return; }
        var url = new URL(link.href, location.href);
        if (url.origin !== location.origin || url.pathname !== location.pathname || url.searchParams.get('page') !== 'hmdia-registration-form-submissions') { return; }
        event.preventDefault();
        if (active) {
            closeDrawer();
            clearTimeout(closeTimer);
            document.querySelectorAll('.sav-submission-drawer').forEach(function (node) { node.remove(); });
            unlock();
        }
        if (statusProxy) { statusProxy.close(false); }
        if (dateControl) { dateControl.close(false); }
        if (columnsControl) { columnsControl.close(false); }
        opener = link;
        var request = ++drawerSerial, controller = drawerController = new AbortController(), drawer = shell();
        var pointerOpened = event.detail > 0, reportSerial = filtersSerial, requestedFilters = filterSnapshot();
        attach(drawer, pointerOpened);
        var timer = setTimeout(function () { controller.abort(); }, 20000);
        fetch(url.href, {credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal}).then(function (response) {
            if (!response.ok || !/text\/html/i.test(response.headers.get('content-type') || '')) { throw Error('response'); }
            return response.text();
        }).then(function (html) {
            if (request !== drawerSerial || active !== drawer) { return; }
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var report = doc.querySelector('.sav-form-submissions-page');
            var source = report && report.querySelector('.sav-submission-drawer-panel');
            if (!source) { throw Error('missing'); }
            source.querySelectorAll('script,style,iframe,object,embed,link,base').forEach(function (node) { node.remove(); });
            var panel = drawer.querySelector('.sav-submission-drawer-panel');
            var restoreClose = document.activeElement === panel.querySelector('.sav-submission-drawer-close');
            panel.replaceChildren();
            Array.prototype.forEach.call(source.childNodes, function (node) { panel.appendChild(document.importNode(node, true)); });
            panel.removeAttribute('aria-busy');
            if (restoreClose) { focus(panel.querySelector('.sav-submission-drawer-close')); }
            // The drawer GET marks the record read and already renders the resulting report.
            // Reuse it only if no newer filter request owns the list.
            if (!filtersController && !searchTimer && reportSerial === filtersSerial && requestedFilters === filterSnapshot() && link.isConnected) {
                refreshReportFromDrawer(report);
            } else {
                var rowStatus = source.querySelector('.sav-submission-status'), row = link.closest('tr');
                if (rowStatus && row) {
                    var badge = row.querySelector('.sav-submission-status');
                    badge.className = rowStatus.className;
                    badge.textContent = rowStatus.textContent;
                    row.classList.toggle('is-new', rowStatus.classList.contains('is-new'));
                }
            }
        }).catch(function () {
            if (request !== drawerSerial || active !== drawer) { return; }
            var panel = drawer.querySelector('.sav-submission-drawer-panel');
            panel.removeAttribute('aria-busy');
            var message = panel.querySelector('.sav-submission-drawer-message');
            if (!message) { return; }
            message.setAttribute('role', 'alert');
            message.textContent = text.error;
            var fallback = el('a', '', text.open);
            fallback.href = url.href;
            message.appendChild(el('br'));
            message.appendChild(fallback);
        }).finally(function () {
            clearTimeout(timer);
            if (request === drawerSerial) { drawerController = null; }
        });
    });
    document.addEventListener('click',function(event){if(active&&event.target.closest('.sav-submission-drawer-close,.sav-submission-drawer-backdrop')&&active.contains(event.target)){event.preventDefault();closeDrawer();}});
    document.addEventListener('keydown',function(event){if(!active){return;}if(event.key==='Escape'){event.preventDefault();closeDrawer();return;}if(event.key!=='Tab'){return;}var options=focusables(active),first=options[0],last=options[options.length-1];if(!first){event.preventDefault();return;}if(event.shiftKey&&(document.activeElement===first||!options.includes(document.activeElement))){event.preventDefault();focus(last);}else if(!event.shiftKey&&(document.activeElement===last||!options.includes(document.activeElement))){event.preventDefault();focus(first);}});
    var existing=root.querySelector('.sav-submission-drawer');if(existing){attach(existing);}
}());
