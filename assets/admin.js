/* LW Campaign Link Inspector: local, admin-only presentation. Nothing is stored; results live in this page only. */
(function () {
    'use strict';
    const $ = id => document.getElementById(id);
    const start = $('cpli-start');
    if (!start || !window.CPLI) return;
    const startText = start.querySelector('.cpli-start-text');
    const next = $('cpli-next');
    const stop = $('cpli-stop');
    const exp = $('cpli-export');
    const reset = $('cpli-reset');
    const options = $('cpli-options');
    const unpublished = $('cpli-unpublished');
    const status = $('cpli-status');
    const spinner = $('cpli-spinner');
    const progress = $('cpli-progress');
    const progressBar = $('cpli-progress-bar');
    const progressText = $('cpli-progress-text');
    const empty = $('cpli-empty');
    const report = $('cpli-report');
    const tiles = $('cpli-tiles');
    const reportTitle = $('cpli-report-title');
    const stamp = $('cpli-stamp');
    const chart = $('cpli-chart');
    const bars = $('cpli-bars');
    const filterLine = $('cpli-filter-line');
    const filterText = $('cpli-filter-text');
    const filterReset = $('cpli-filter-reset');
    const tableBox = $('cpli-table');
    const body = $('cpli-results');
    const shownText = $('cpli-shown');
    const moreRows = $('cpli-more');
    const success = $('cpli-success');
    const successText = $('cpli-success-text');
    const ringCard = $('cpli-ring-card');
    const ringBox = $('cpli-ring');
    const ringLegend = $('cpli-ring-legend');
    const ringHelp = $('cpli-ring-help');
    const historyBox = $('cpli-history');
    const historyBars = $('cpli-history-bars');
    const historySum = $('cpli-history-sum');
    const tools = $('cpli-tools');
    const search = $('cpli-search');
    const sort = $('cpli-sort');
    const toolsReset = $('cpli-tools-reset');
    const kindBox = $('cpli-kinds');
    const matches = $('cpli-matches');
    const single = $('cpli-single');
    const singleText = $('cpli-single-text');
    const text = CPLI.text || {};
    const labels = CPLI.labels || {};
    const kinds = CPLI.kinds || {};
    const fixes = CPLI.fixes || {};
    const order = ['check', 'review', 'hint'];
    const kindText = {check: text.kindCheck, review: text.kindReview, hint: text.kindHint, clean: text.kindClean};
    const fieldText = {ok: text.fieldOk, empty: text.fieldEmpty, missing: text.fieldMiss, issue: text.fieldIssue};
    const fieldIcon = {ok: '✓', empty: '○', missing: '–', issue: '!'};
    const PAGE = 100;
    // Namespace taken from the inline illustration of the page, so no address is written in the code.
    const svgNs = document.querySelector('#cpli-empty svg').namespaceURI;
    const calm = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    const postId = parseInt(new URLSearchParams(location.search).get('cpli_post') || '0', 10) || 0;

    // Batches read on this page, kept in memory only.
    const seen = new Map();
    let rows = [], busy = false, auto = false, stopWanted = false, controller = null;
    let filter = '', kindFilter = '', query = '', limit = PAGE, total = 0, endBatch = 0, lastBatch = 0;
    // Options of the running report: a batch read again must come from the same list, even if the boxes changed since.
    let used = {types: '', unpublished: '1'};
    let dirty = false, lastAction = null, singleMode = postId > 0, shownBatch = 0;

    function el(tag, className, content) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (content !== undefined && content !== null) node.textContent = String(content);
        return node;
    }
    function svg(tag, attrs) {
        const node = document.createElementNS(svgNs, tag);
        Object.keys(attrs || {}).forEach(key => node.setAttribute(key, attrs[key]));
        return node;
    }
    function format(template, values) {
        let i = 0;
        return String(template || '').replace(/%(\d+\$)?[sd]/g, (match, pos) => {
            const index = pos ? parseInt(pos, 10) - 1 : i++;
            return values[index] === undefined ? '' : String(values[index]);
        }).replace(/%%/g, '%');
    }
    const number = value => (Number(value) || 0).toLocaleString();
    const kindOf = code => kinds[code] || 'hint';
    // The most serious group of a row: one color per link in the ring.
    function worstKind(row) {
        const list = (row.codes || []).map(kindOf);
        return order.find(kind => list.includes(kind)) || 'hint';
    }
    function notice(type, lines, actions) {
        status.replaceChildren();
        const box = el('div', 'notice inline notice-' + type);
        lines.filter(Boolean).forEach(line => box.append(el('p', '', line)));
        if (actions && actions.length) {
            const p = el('p', 'cpli-notice-actions');
            actions.forEach(([label, fn]) => {
                const b = el('button', 'button', label);
                b.type = 'button';
                b.addEventListener('click', fn);
                p.append(b);
            });
            box.append(p);
        }
        status.append(box);
    }
    function types() {
        return Array.from(options.querySelectorAll('input[name="cpli_types[]"]:checked')).map(box => box.value);
    }
    function complete() {
        return singleMode ? seen.size > 0 : endBatch > 0;
    }
    function syncButtons() {
        const has = seen.size > 0;
        startText.textContent = (has && !complete() && !dirty && !singleMode) ? text.continue : (has ? text.startAgain : text.startAll);
        start.disabled = busy;
        next.disabled = busy || dirty || singleMode || complete();
        stop.hidden = !auto;
        exp.disabled = busy || !rows.length;
        reset.hidden = busy || !has;
        options.disabled = busy;
        spinner.classList.toggle('is-active', busy);
        report.setAttribute('aria-busy', busy ? 'true' : 'false');
    }

    // Numbers count up once when a scan finishes; while scanning and with reduced motion they are set at once.
    function countUp(node, value) {
        const end = Number(value) || 0;
        node.textContent = number(end);
        if (calm || auto || end < 2) return;
        const t0 = performance.now(), span = 600;
        node.textContent = '0';
        const step = now => {
            const p = Math.min(1, (now - t0) / span);
            node.textContent = number(Math.round(end * (1 - Math.pow(1 - p, 3))));
            if (p < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    }

    function sums() {
        let posts = 0, links = 0, limited = 0, flagged = 0;
        seen.forEach(item => { posts += item.posts; links += item.links; limited += item.limited; flagged += item.flagged; });
        return {posts, links, limited, flagged};
    }

    function renderTiles() {
        tiles.replaceChildren();
        const s = sums();
        [
            [text.posts, s.posts, total && !singleMode ? format(text.ofTotal, [number(total)]) : '', ''],
            [text.links, s.links, '', ''],
            [text.findings, s.flagged, '', s.flagged ? 'is-warn' : 'is-ok'],
            [text.limits, s.limited, '', s.limited ? 'is-warn' : ''],
            [text.batches, seen.size, '', '']
        ].forEach(([label, value, sub, mod]) => {
            const tile = el('div', 'cpli-tile ' + mod);
            tile.append(el('dt', '', label));
            const dd = el('dd');
            const num = el('span', 'cpli-tile-num', value);
            dd.append(num);
            if (sub) dd.append(el('span', 'cpli-tile-sub', sub));
            tile.append(dd);
            tiles.append(tile);
            countUp(num, value);
        });
        stamp.textContent = format(text.scannedAt, [new Date().toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'})]);
    }

    // One tooltip for the ring, shown on hover and on keyboard focus.
    let tipNode = null;
    function tip(label) {
        if (!tipNode || tipNode.parentNode !== ringBox) {
            tipNode = el('div', 'cpli-tip');
            tipNode.setAttribute('aria-hidden', 'true');
            ringBox.append(tipNode);
        }
        tipNode.textContent = label;
        tipNode.hidden = false;
    }
    function untip() {
        if (tipNode) tipNode.hidden = true;
    }

    // Ring: every inspected link once, by its most serious finding, plus the links without findings.
    function renderRing() {
        const parts = {check: 0, review: 0, hint: 0};
        rows.forEach(row => { if (row.position) parts[worstKind(row)]++; });
        const flagged = parts.check + parts.review + parts.hint;
        const total = Math.max(sums().links, flagged);
        ringCard.hidden = !total;
        ringBox.replaceChildren();
        ringLegend.replaceChildren();
        tipNode = null;
        if (!total) return;
        const clean = total - flagged;
        const share = n => Math.round(n / total * 100);
        ringHelp.textContent = flagged ? text.ringFilter : '';
        const r = 15.9155, len = 2 * Math.PI * r;
        const chartSvg = svg('svg', {viewBox: '0 0 42 42', class: 'cpli-ring-svg', role: 'group', 'aria-label': format(text.ringCenter, [share(clean)])});
        chartSvg.append(svg('circle', {cx: 21, cy: 21, r: r, class: 'cpli-ring-track'}));
        let offset = 0;
        const list = [['clean', clean]].concat(order.map(kind => [kind, parts[kind]])).filter(item => item[1] > 0);
        list.forEach(([kind, n], index) => {
            const dash = n / total * len;
            const gap = list.length > 1 ? Math.min(0.6, dash / 3) : 0;
            const label = format(text.ringPart, [n, share(n), kindText[kind]]);
            const seg = svg('circle', {
                cx: 21, cy: 21, r: r, class: 'cpli-ring-seg is-' + kind + (kindFilter && kind !== kindFilter ? ' is-dim' : ''),
                'stroke-dasharray': (dash - gap).toFixed(3) + ' ' + (len - dash + gap).toFixed(3),
                'stroke-dashoffset': (len / 4 - offset).toFixed(3),
                tabindex: kind === 'clean' ? '-1' : '0', role: kind === 'clean' ? 'img' : 'button', 'aria-label': label, 'data-kind': kind
            });
            if (kind !== 'clean') seg.setAttribute('aria-pressed', kindFilter === kind ? 'true' : 'false');
            seg.style.setProperty('--cpli-delay', (index * 90) + 'ms');
            const title = svg('title');
            title.textContent = label;
            seg.append(title);
            offset += dash;
            const pick = () => { if (kind !== 'clean') setKind(kindFilter === kind ? '' : kind, true); };
            seg.addEventListener('click', pick);
            seg.addEventListener('keydown', event => {
                if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); pick(); }
            });
            seg.addEventListener('mouseenter', () => tip(label));
            seg.addEventListener('focus', () => tip(label));
            seg.addEventListener('mouseleave', untip);
            seg.addEventListener('blur', untip);
            chartSvg.append(seg);
            const li = el('li', 'is-' + kind);
            li.append(el('span', 'cpli-ring-key'), el('span', 'cpli-ring-name', kindText[kind]), el('strong', 'cpli-ring-num', number(n)));
            ringLegend.append(li);
        });
        const center = el('div', 'cpli-ring-center');
        center.append(el('strong', '', share(clean) + ' %'), el('span', '', text.ringClean));
        center.setAttribute('aria-hidden', 'true');
        ringBox.append(chartSvg, center);
        ringBox.classList.remove('is-drawn');
        if (calm || auto) {
            ringBox.classList.add('is-drawn');
        } else {
            requestAnimationFrame(() => requestAnimationFrame(() => ringBox.classList.add('is-drawn')));
        }
    }

    function renderChart() {
        const counts = {};
        rows.forEach(row => (row.codes || []).forEach(code => { counts[code] = (counts[code] || 0) + 1; }));
        const codes = Object.keys(counts).sort((a, b) =>
            order.indexOf(kindOf(a)) - order.indexOf(kindOf(b)) || counts[b] - counts[a]);
        bars.replaceChildren();
        chart.hidden = !codes.length;
        if (filter && !counts[filter]) filter = '';
        const max = Math.max(1, ...codes.map(code => counts[code]));
        codes.forEach(code => {
            const li = el('li');
            const button = el('button', 'cpli-bar is-' + kindOf(code));
            button.type = 'button';
            button.dataset.code = code;
            button.setAttribute('aria-pressed', filter === code ? 'true' : 'false');
            button.append(el('span', 'cpli-bar-label', labels[code] || code));
            const track = el('span', 'cpli-bar-track');
            track.setAttribute('aria-hidden', 'true');
            const fill = el('span', 'cpli-bar-fill');
            fill.style.width = Math.max(4, Math.round(counts[code] / max * 100)) + '%';
            track.append(fill);
            button.append(track, el('span', 'cpli-bar-value', number(counts[code])));
            button.addEventListener('click', () => setFilter(filter === code ? '' : code));
            li.append(button);
            bars.append(li);
        });
    }

    // URLs break only after "/", "?", "&" or "=": each piece is kept together, so words are never cut in the middle.
    function addText(node, value) {
        if (node.tagName !== 'CODE') {
            node.append(document.createTextNode(value));
            return;
        }
        let part = '';
        const flush = () => { if (part) node.append(el('span', 'cpli-seg', part)); part = ''; };
        for (const ch of String(value)) {
            part += ch;
            if ('/?&='.includes(ch)) flush();
        }
        flush();
    }
    // Marks every hit of the filter text inside an element; text is only ever added as text nodes.
    function highlight(node, raw, needle) {
        node.replaceChildren();
        if (!needle) {
            addText(node, raw);
            return;
        }
        const lower = raw.toLowerCase();
        let from = 0, at;
        while ((at = lower.indexOf(needle, from)) !== -1) {
            if (at > from) addText(node, raw.slice(from, at));
            node.append(el('mark', 'cpli-mark', raw.slice(at, at + needle.length)));
            from = at + needle.length;
        }
        if (from < raw.length) addText(node, raw.slice(from));
    }

    function fieldMatrix(fields) {
        const names = Object.keys(fields || {});
        if (!names.length) return null;
        const list = el('ul', 'cpli-fields');
        list.setAttribute('aria-label', text.fieldsLabel);
        names.forEach(name => {
            const state = fields[name];
            const li = el('li', 'is-' + state);
            li.title = 'utm_' + name + ': ' + (fieldText[state] || state);
            const icon = el('span', 'cpli-field-icon', fieldIcon[state] || '');
            icon.setAttribute('aria-hidden', 'true');
            li.append(icon, el('span', 'cpli-field-name', name), el('span', 'screen-reader-text', ': ' + (fieldText[state] || state)));
            list.append(li);
        });
        return list;
    }

    // Only same-origin admin and front-end addresses become links.
    function safeUrl(value) {
        if (!value) return '';
        try {
            const url = new URL(value, location.href);
            return ['http:', 'https:'].includes(url.protocol) ? url.href : '';
        } catch (_) {
            return '';
        }
    }
    function tabLink(className, label, href) {
        const a = el('a', className, label);
        a.href = href;
        a.target = '_blank';
        a.rel = 'noopener';
        a.append(el('span', 'screen-reader-text', ' ' + text.newTab));
        const icon = el('span', 'dashicons dashicons-external');
        icon.setAttribute('aria-hidden', 'true');
        a.append(icon);
        return a;
    }

    function rowNode(row) {
        const tr = el('tr');
        const content = el('td', 'cpli-col-content');
        content.dataset.label = text.colContent;
        const title = el('strong', 'cpli-title');
        highlight(title, row.titleText, query);
        content.append(title);
        const meta = el('span', 'cpli-meta');
        meta.append(el('span', 'cpli-type', row.type || ''));
        if (row.status) meta.append(el('span', 'cpli-status-badge', row.status));
        content.append(meta);
        const actions = el('span', 'cpli-row-actions');
        const editUrl = safeUrl(row.edit);
        const edit = editUrl && new URL(editUrl).origin === location.origin ? editUrl : '';
        if (edit) actions.append(tabLink('cpli-edit', text.edit, edit));
        const view = safeUrl(row.view);
        if (view) actions.append(tabLink('cpli-view', text.view, view));
        if (!singleMode || row.batch) {
            const again = el('button', 'button-link cpli-again', text.again);
            again.type = 'button';
            again.setAttribute('aria-label', format(text.againLabel, [row.titleText]));
            again.addEventListener('click', () => scan(row.batch, false, again));
            actions.append(again);
        }
        content.append(actions);
        const position = el('td', 'cpli-col-position');
        position.dataset.label = text.colPosition;
        position.append(el('span', 'cpli-pos', row.position ? format(text.position, [row.position]) : text.whole));
        if (row.position) {
            const anchor = el('span', 'cpli-anchor' + (row.text ? '' : ' is-none'));
            if (row.text) {
                anchor.append(document.createTextNode('“'));
                const t = el('span');
                highlight(t, row.text, query);
                anchor.append(t, document.createTextNode('”'));
            } else {
                anchor.textContent = text.noText;
            }
            position.append(anchor);
        }
        const link = el('td', 'cpli-col-url');
        link.dataset.label = text.colUrl;
        if (row.url) {
            const code = el('code');
            highlight(code, row.url, query);
            link.append(code);
            const matrix = fieldMatrix(row.fields);
            if (matrix) link.append(matrix);
        } else {
            link.textContent = '—';
        }
        const findings = el('td', 'cpli-col-finding');
        findings.dataset.label = text.colFinding;
        const badges = el('div', 'cpli-badges');
        (row.codes || []).forEach(code => badges.append(el('span', 'cpli-badge is-' + kindOf(code), labels[code] || code)));
        findings.append(badges);
        const list = el('ul', 'cpli-messages');
        (row.codes || []).forEach((code, i) => {
            const li = el('li', '', (row.messages || [])[i] || '');
            if (fixes[code]) {
                const fix = el('span', 'cpli-fix');
                fix.append(el('strong', '', text.fix + ' '), document.createTextNode(fixes[code]));
                li.append(' ', fix);
            }
            list.append(li);
        });
        findings.append(list);
        Object.entries(row.suggest || {}).forEach(([bad, good]) => {
            findings.append(el('p', 'cpli-suggest', format(text.suggest, [bad, good])));
        });
        tr.append(content, position, link, findings);
        return tr;
    }

    function matching() {
        const list = rows.filter(row => (!filter || row.codes.includes(filter))
            && (!kindFilter || row.codes.some(code => kindOf(code) === kindFilter))
            && (!query || row.find.includes(query)));
        const rank = row => order.indexOf(worstKind(row));
        if (sort.value === 'serious') list.sort((a, b) => rank(a) - rank(b) || a.seq - b.seq);
        if (sort.value === 'title') list.sort((a, b) => a.titleText.localeCompare(b.titleText) || a.seq - b.seq);
        return list;
    }

    function applyFilter() {
        const list = matching();
        body.replaceChildren(...list.slice(0, limit).map(rowNode));
        tableBox.hidden = !rows.length;
        tools.hidden = !rows.length;
        filterLine.hidden = !filter;
        filterText.textContent = filter ? format(text.filtered, [labels[filter] || filter]) : '';
        const active = !!(filter || kindFilter || query);
        matches.textContent = active ? (list.length ? format(text.matches, [number(list.length)]) : text.noMatch) : format(text.rowsAll, [number(rows.length)]);
        matches.classList.toggle('is-none', active && !list.length);
        toolsReset.hidden = !active;
        shownText.textContent = list.length > limit ? format(text.shown, [number(limit), number(list.length)]) : '';
        moreRows.hidden = list.length <= limit;
    }

    // Group chips with counts above the table.
    function renderKinds() {
        kindBox.replaceChildren();
        const counts = {check: 0, review: 0, hint: 0};
        rows.forEach(row => new Set((row.codes || []).map(kindOf)).forEach(kind => counts[kind]++));
        if (kindFilter && !counts[kindFilter]) kindFilter = '';
        order.filter(kind => counts[kind]).forEach(kind => {
            const chip = el('button', 'cpli-kind is-' + kind);
            chip.type = 'button';
            chip.dataset.kind = kind;
            chip.setAttribute('aria-pressed', kindFilter === kind ? 'true' : 'false');
            const dot = el('span', 'cpli-kind-dot');
            dot.setAttribute('aria-hidden', 'true');
            chip.append(dot, el('span', '', kindText[kind]), el('span', 'cpli-kind-num', number(counts[kind])));
            chip.addEventListener('click', () => setKind(kindFilter === kind ? '' : kind, false));
            kindBox.append(chip);
        });
    }

    function setFilter(code) {
        filter = code;
        limit = PAGE;
        bars.querySelectorAll('.cpli-bar').forEach(button =>
            button.setAttribute('aria-pressed', button.dataset.code === filter ? 'true' : 'false'));
        applyFilter();
    }
    function setKind(kind, scroll) {
        kindFilter = kind;
        limit = PAGE;
        kindBox.querySelectorAll('.cpli-kind').forEach(chip =>
            chip.setAttribute('aria-pressed', chip.dataset.kind === kindFilter ? 'true' : 'false'));
        ringBox.querySelectorAll('.cpli-ring-seg').forEach(seg => {
            seg.classList.toggle('is-dim', !!kindFilter && seg.dataset.kind !== kindFilter);
            if (seg.dataset.kind !== 'clean') seg.setAttribute('aria-pressed', seg.dataset.kind === kindFilter ? 'true' : 'false');
        });
        applyFilter();
        if (scroll && kindFilter && !tools.hidden) tools.scrollIntoView({behavior: calm ? 'auto' : 'smooth', block: 'start'});
    }
    function resetFilters() {
        search.value = '';
        query = '';
        setFilter('');
        setKind('', false);
    }

    // Progress strip: one stacked column per batch read on this page.
    function renderHistory() {
        historyBars.replaceChildren();
        const list = Array.from(seen.values()).sort((a, b) => a.batch - b.batch);
        historyBox.hidden = singleMode || !list.length;
        if (historyBox.hidden) return;
        const max = Math.max(1, ...list.map(item => item.links));
        let items = 0, links = 0, flagged = 0;
        list.forEach(item => {
            items += item.posts; links += item.links; flagged += item.flagged;
            const li = el('li');
            const button = el('button', 'cpli-hbar' + (item.batch === shownBatch ? ' is-current' : ''));
            button.type = 'button';
            button.setAttribute('aria-label', format(text.histBar, [item.batch, item.posts, item.links, item.flagged]));
            button.title = button.getAttribute('aria-label');
            if (item.batch === shownBatch) button.setAttribute('aria-current', 'true');
            const column = el('span', 'cpli-hbar-col');
            column.setAttribute('aria-hidden', 'true');
            column.style.height = Math.max(8, Math.round(item.links / max * 100)) + '%';
            const clean = Math.max(0, item.links - item.flagged);
            [['clean', clean]].concat(order.map(kind => [kind, item.parts[kind]])).forEach(([kind, n]) => {
                if (!n) return;
                const part = el('span', 'cpli-hbar-part is-' + kind);
                part.style.flexGrow = String(n);
                column.append(part);
            });
            if (!item.links) column.classList.add('is-empty');
            const num = el('span', 'cpli-hbar-num', item.batch);
            num.setAttribute('aria-hidden', 'true');
            button.append(column, num);
            button.addEventListener('click', () => scan(item.batch, false, button));
            li.append(button);
            historyBars.append(li);
        });
        if (endBatch) {
            const li = el('li', 'cpli-hend');
            const flag = el('span', 'dashicons dashicons-flag');
            flag.setAttribute('aria-hidden', 'true');
            li.append(flag, el('span', 'screen-reader-text', text.histEnd));
            li.title = text.histEnd;
            historyBars.append(li);
        }
        historySum.textContent = format(text.histSum, [list.length, items, links, flagged]) + (endBatch ? ' ' + text.histEnd : '');
        const current = historyBars.querySelector('.is-current');
        if (current && auto) current.scrollIntoView({block: 'nearest', inline: 'nearest'});
    }

    function showSuccess(on, message) {
        success.hidden = !on;
        success.classList.remove('is-play');
        if (!on) return;
        successText.textContent = message;
        if (calm) {
            success.classList.add('is-play');
        } else {
            requestAnimationFrame(() => requestAnimationFrame(() => success.classList.add('is-play')));
        }
    }

    function rebuild() {
        let seq = 0;
        rows = [];
        Array.from(seen.keys()).sort((a, b) => a - b).forEach(key => seen.get(key).rows.forEach(row => {
            row.seq = seq++;
            rows.push(row);
        }));
    }
    function renderAll() {
        empty.hidden = seen.size > 0;
        report.hidden = seen.size === 0;
        renderTiles();
        renderRing();
        renderChart();
        renderKinds();
        applyFilter();
        renderHistory();
        showSuccess(seen.size > 0 && !rows.length, text.clean);
    }
    function setProgress() {
        const read = sums().posts;
        progress.hidden = !auto;
        if (!auto) return;
        if (total) {
            progressBar.max = total;
            progressBar.value = Math.min(total, (lastBatch) * 10);
        } else {
            progressBar.removeAttribute('value');
        }
        progressText.textContent = format(text.progress, [lastBatch + 1, number(read), number(total || read)]);
    }

    function failure(error, retry) {
        if (error && error.name === 'AbortError') return;
        const kind = error && error.kind;
        const lines = [kind === 'nonce' ? text.errorNonce : (kind === 'net' ? text.errorNet : text.error)];
        if (error && error.detail) lines.push(error.detail);
        const actions = [[text.reload, () => location.reload()]];
        if (kind !== 'nonce') actions.unshift([text.retry, retry]);
        notice('error', lines, actions);
    }

    async function request(number) {
        controller = new AbortController();
        const data = new URLSearchParams({action: 'cpli_scan', nonce: CPLI.nonce, batch: String(number),
            types: used.types, unpublished: used.unpublished});
        if (singleMode) data.set('post', String(postId));
        let response;
        try {
            response = await fetch(CPLI.url, {method: 'POST', credentials: 'same-origin', body: data, signal: controller.signal});
        } catch (error) {
            if (error.name === 'AbortError') throw error;
            throw Object.assign(new Error('net'), {kind: 'net'});
        }
        const raw = await response.text();
        let json = null;
        try { json = JSON.parse(raw); } catch (_) { json = null; }
        if (raw.trim() === '-1' || (response.status === 403 && !json)) throw Object.assign(new Error('nonce'), {kind: 'nonce'});
        if (!response.ok || !json || !json.success || !json.data || !Array.isArray(json.data.rows)) {
            throw Object.assign(new Error('scan'), {kind: 'scan', detail: json && json.data && json.data.message ? String(json.data.message) : ''});
        }
        return json.data;
    }

    function store(number, result) {
        const parts = {check: 0, review: 0, hint: 0};
        result.rows.forEach(row => {
            if (row.position) parts[worstKind(row)]++;
            row.batch = number;
            row.codes = Array.isArray(row.codes) ? row.codes : [];
            row.titleText = String(row.title || '').trim() || text.noTitle;
            row.find = (row.titleText + ' ' + (row.url || '') + ' ' + (row.text || '')).toLowerCase();
        });
        seen.set(number, {batch: number, posts: result.posts, links: result.links, limited: result.limited,
            flagged: parts.check + parts.review + parts.hint, parts: parts, rows: result.rows});
        total = result.total || total;
        lastBatch = Math.max(lastBatch, number);
        if (!result.more) endBatch = number;
        else if (endBatch && number >= endBatch) endBatch = 0;
        if (singleMode && result.single) singleText.textContent = format(text.singleIntro, [result.single]);
    }

    function finalNotice(stopped) {
        const s = sums();
        if (singleMode && !s.posts) {
            notice('warning', [text.singleNone]);
            return;
        }
        if (stopped) {
            notice('info', [format(text.stopped, [lastBatch]), text.more]);
            return;
        }
        const lines = [complete() ? format(text.summary, [s.posts, s.links, s.flagged]) : '', rows.length ? '' : text.empty,
            complete() ? (singleMode ? '' : text.done) : text.more];
        notice(rows.length ? 'info' : 'success', lines);
    }

    // Reads one batch (again) or, with all = true, every following batch until the end or "Stop".
    async function scan(number, all, focusBack) {
        if (busy) return;
        if (!seen.size) {
            if (!singleMode && !types().length) {
                notice('warning', [text.noTypes]);
                return;
            }
            used = {types: types().join(','), unpublished: unpublished.checked ? '1' : '0'};
        }
        busy = true;
        auto = !!all;
        stopWanted = false;
        lastAction = () => scan(number, all);
        syncButtons();
        notice('info', [text.loading]);
        let current = number, stopped = false;
        try {
            for (;;) {
                if (auto) { lastBatch = current - 1; setProgress(); }
                const result = await request(current);
                store(current, result);
                shownBatch = current;
                lastBatch = Math.max(lastBatch, current);
                rebuild();
                renderAll();
                if (!auto || !result.more) break;
                if (stopWanted) { stopped = true; break; }
                current++;
                lastAction = () => scan(current, true);
                await new Promise(resolve => setTimeout(resolve, 120));
                if (stopWanted) { stopped = true; current--; break; }
            }
            lastBatch = Math.max(...seen.keys());
            busy = false;
            auto = false;
            setProgress();
            renderAll();
            finalNotice(stopped);
        } catch (error) {
            busy = false;
            auto = false;
            setProgress();
            if (error && error.name === 'AbortError') {
                if (seen.size) { renderAll(); finalNotice(true); } else { status.replaceChildren(); }
            } else {
                failure(error, lastAction);
            }
        } finally {
            busy = false;
            auto = false;
            controller = null;
            syncButtons();
            if (stopWanted && !focusBack) {
                start.focus();
            } else if (focusBack && document.contains(focusBack)) {
                focusBack.focus();
            } else if (focusBack) {
                const target = focusBack.classList.contains('cpli-hbar') ? historyBars.querySelector('.is-current') : null;
                if (target) {
                    target.focus();
                } else {
                    reportTitle.tabIndex = -1;
                    reportTitle.focus();
                }
            }
        }
    }

    function clearAll() {
        seen.clear();
        rows = [];
        endBatch = 0;
        lastBatch = 0;
        total = 0;
        dirty = false;
        resetFilters();
        renderAll();
        report.hidden = true;
        empty.hidden = false;
        status.replaceChildren();
    }

    function csv(value) {
        let out = String(value == null ? '' : value);
        // Protect spreadsheet consumers from formula interpretation.
        if (/^[\s\u0000-\u001f]*[=+@-]/.test(out) || /^[\t\r\n]/.test(out)) out = "'" + out;
        return '"' + out.replace(/"/g, '""') + '"';
    }

    start.addEventListener('click', () => {
        if (seen.size && !complete() && !dirty && !singleMode) {
            scan(lastBatch + 1, true);
            return;
        }
        if (singleMode && seen.size) {
            scan(1, false);
            return;
        }
        clearAll();
        scan(1, !singleMode);
    });
    next.addEventListener('click', () => scan(lastBatch + 1, false));
    stop.addEventListener('click', () => {
        stopWanted = true;
        if (controller) controller.abort();
    });
    reset.addEventListener('click', () => { clearAll(); syncButtons(); start.focus(); });
    filterReset.addEventListener('click', () => setFilter(''));
    toolsReset.addEventListener('click', () => { resetFilters(); search.focus(); });
    moreRows.addEventListener('click', () => {
        const before = limit;
        limit += PAGE;
        applyFilter();
        const row = body.rows[before];
        if (row) {
            const target = row.querySelector('a, button');
            if (target) target.focus();
        }
    });
    sort.addEventListener('change', () => { limit = PAGE; applyFilter(); });
    options.addEventListener('change', () => {
        if (!seen.size) return;
        dirty = true;
        syncButtons();
        notice('warning', [text.changed]);
    });
    search.addEventListener('input', () => { query = search.value.trim().toLowerCase(); limit = PAGE; applyFilter(); });
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape' && search.value) { event.preventDefault(); event.stopPropagation(); search.value = ''; query = ''; applyFilter(); }
    });
    // "/" jumps to the filter field; Escape stops a running scan. Never while typing in another field.
    document.addEventListener('keydown', event => {
        const t = event.target;
        const typing = t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName));
        if (event.key === 'Escape' && auto && !typing) {
            stop.click();
            return;
        }
        if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey || tools.hidden || typing) return;
        event.preventDefault();
        search.focus();
    });
    exp.addEventListener('click', () => {
        const list = matching();
        const data = [['batch', 'post_id', 'content_type', 'status', 'title', 'anchor_position', 'link_text', 'url_query_values_omitted', 'group', 'rule_codes', 'findings', 'how_to_fix', 'edit_url']];
        list.forEach(row => data.push([row.batch, row.post_id, row.type, row.status, row.titleText, row.position, row.text,
            row.url, kindText[worstKind(row)], row.codes.join('|'), (row.messages || []).join(' '),
            row.codes.map(code => fixes[code] || '').filter(Boolean).join(' '), safeUrl(row.edit)]));
        const blob = new Blob(['\ufeff' + data.map(row => row.map(csv).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'});
        const url = URL.createObjectURL(blob), a = document.createElement('a');
        const day = new Date();
        const pad = n => String(n).padStart(2, '0');
        const host = String(CPLI.host || 'site').replace(/[^a-z0-9.-]+/gi, '-');
        a.href = url;
        a.download = 'campaign-links-' + host + '-' + day.getFullYear() + '-' + pad(day.getMonth() + 1) + '-' + pad(day.getDate()) + '.csv';
        document.body.append(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });

    if (singleMode) {
        options.hidden = true;
        single.hidden = false;
        singleText.textContent = format(text.singleIntro, ['#' + postId]);
        const all = el('button', 'button-link cpli-single-all', text.singleAll);
        all.type = 'button';
        all.addEventListener('click', () => {
            singleMode = false;
            single.hidden = true;
            options.hidden = false;
            const url = new URL(location.href);
            url.searchParams.delete('cpli_post');
            if (window.history && window.history.replaceState) window.history.replaceState(null, '', url.href);
            clearAll();
            syncButtons();
            start.focus();
        });
        single.append(' ', all);
        syncButtons();
        scan(1, false);
    } else {
        syncButtons();
    }
}());
