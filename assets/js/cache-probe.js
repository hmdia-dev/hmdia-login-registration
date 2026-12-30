(function (config) {
    'use strict';

    const panel = document.querySelector('[data-hmdia-cache-probe]');
    if (!panel || !config) return;

    const button = panel.querySelector('button');
    const status = panel.querySelector('[role="status"]');
    const results = panel.querySelector('.sav-diagnostics-grid');
    const help = panel.querySelector('details');
    const instructions = help.querySelector('ul');

    // Returns a render marker, or closed, raw, open or unknown.
    async function sample(url) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 10000);
        try {
            // No cache buster or reload flag. The two visits must use the normal page cache key.
            // Some caches serve saved pages only to requests that ask for HTML.
            const response = await fetch(url, {
                mode: 'same-origin',
                credentials: 'omit',
                redirect: 'manual',
                referrerPolicy: 'no-referrer',
                headers: {Accept: 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'},
                signal: controller.signal
            });
            if (response.type === 'opaqueredirect' || response.status === 401 || response.status === 403) return 'closed';
            if (response.status !== 200 || !/^text\/html\b/i.test(response.headers.get('Content-Type') || '')) {
                return 'unknown';
            }
            // Never insert the guest document into the admin DOM or load its subresources.
            const html = await response.text();
            if (/\bid=["']wpadminbar["']/.test(html)) return 'unknown';
            const tag = html.match(/<meta\s[^>]*\bname\s*=\s*["']?hmdia-cache-render(?=["'\s/>])[^>]*>/i);
            const marker = tag && tag[0].match(/\bcontent\s*=\s*["']?([a-f0-9-]{36})(?=["'\s/>])/i);
            if (marker) return marker[1];
            // A copy saved before the plugin was active shows the shortcode as text.
            return /\[hmdia_[a-z_]+/.test(html.replace(/<(script|style)\b[\s\S]*?<\/\1>/gi, '')) ? 'raw' : 'open';
        } finally {
            clearTimeout(timer);
        }
    }

    async function checkPage(page) {
        try {
            const url = new URL(page.url);
            if (url.origin !== window.location.origin || url.username || url.password || url.hash) return 'unknown';
            const first = await sample(url);
            const second = await sample(url);
            if (first === 'unknown' || second === 'unknown') return 'unknown';
            if (page.role === 'protected') return first === 'closed' && second === 'closed' ? 'private' : 'public';
            if (first === 'closed' || second === 'closed') return page.role === 'account' && first === second ? 'private' : 'unknown';
            if (first === 'raw' || second === 'raw') return 'cached';
            if (first === 'open' || second === 'open') return 'unknown';
            return first === second ? 'cached' : 'fresh';
        } catch (error) {
            return 'unknown';
        }
    }

    // After a page becomes members-only, warn while a saved copy is still public.
    const warning = document.querySelector('[data-hmdia-public-copy]');
    if (warning) {
        const protectedPages = JSON.parse(warning.getAttribute('data-pages'));
        const again = warning.querySelector('button');
        const heading = warning.querySelector('h2');
        const publicCopies = async function () {
            const outcomes = await Promise.all(protectedPages.map(page => checkPage({url: page.url, role: 'protected'})));
            return protectedPages.filter((page, index) => outcomes[index] === 'public');
        };
        const checkCopies = async function () {
            again.disabled = true;
            let open = await publicCopies();
            if (open.length) {
                // Some caches need a few seconds to drop a page.
                await new Promise(resolve => setTimeout(resolve, 6000));
                open = await publicCopies();
            }
            again.disabled = false;
            heading.textContent = warning.getAttribute('data-title').replace('%s', open.map(page => '“' + page.title + '”').join(', '));
            const appeared = warning.hidden && open.length;
            warning.hidden = !open.length;
            // The page reopens at its last scroll position, below this message.
            if (appeared) warning.scrollIntoView({block: 'center'});
        };
        again.addEventListener('click', checkCopies);
        checkCopies();
    }

    function addResult(page, outcome) {
        const card = document.createElement('article');
        const text = document.createElement('div');
        const title = document.createElement('h3');
        const message = document.createElement('p');
        const icon = document.createElement('span');
        const style = {cached: 'bad', public: 'bad', fresh: 'good', private: 'good', unknown: 'warning'};
        const symbol = {bad: 'dismiss', good: 'yes-alt', warning: 'warning'};
        card.className = 'sav-diagnostic-card is-' + style[outcome];
        icon.className = 'dashicons dashicons-' + symbol[style[outcome]];
        icon.setAttribute('aria-hidden', 'true');
        title.textContent = page.labels.join(' / ');
        message.textContent = config[outcome];
        text.append(title, message);
        card.append(icon, text);
        results.appendChild(card);
    }

    button.addEventListener('click', async function () {
        button.disabled = true;
        status.textContent = config.running;
        help.hidden = results.hidden = true;
        instructions.textContent = results.textContent = '';
        try {
            const response = await fetch(config.endpoint, {
                method: 'POST',
                mode: 'same-origin',
                credentials: 'same-origin',
                redirect: 'error',
                body: new URLSearchParams({action: 'hmdia_registration_cache_probe', nonce: config.nonce})
            });
            const reply = await response.json();
            if (!response.ok || !reply.success) throw new Error();
            const {pages, help: guidance} = reply.data;
            for (const item of pages.map(page => page.url).concat(guidance)) {
                const line = document.createElement('li');
                line.textContent = item;
                instructions.appendChild(line);
            }
            help.hidden = false;
            results.hidden = !pages.length;
            await Promise.all(pages.map(async page => addResult(page, await checkPage(page))));
            status.textContent = pages.length ? config.complete : config.empty;
        } catch (error) {
            status.textContent = config.error;
        } finally {
            button.disabled = false;
        }
    });
})(window.hmdiaRegistrationCacheProbe);
