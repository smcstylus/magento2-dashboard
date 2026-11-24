/**
 * SMCstylus_Dashboard – dashboard shell: top bar, settings drawer, card loading, live polling.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
define(['SMCstylus_Dashboard/js/charts', 'SMCstylus_Dashboard/js/cards', 'SMCstylus_Dashboard/js/layout'], function (charts, cards, layout) {
    'use strict';

    var esc = charts.esc;
    var THEMES = {
        aurora: ['radial-gradient(120px 80px at 0 0,#5d4fd8,transparent),#07080c', 'rgba(255,255,255,.08)', 'linear-gradient(90deg,#38d9f5,#8b7bff)'],
        vision: ['radial-gradient(120px 80px at 0 0,#c9bfff,transparent),#e9ecf3', 'rgba(255,255,255,.9)', '#2f7bff'],
        mono: ['#0a0a0a', '#181818', '#c8f53c'],
        classic: ['#fff', '#f4f4f4', '#eb5202'],
        clear: ['#f4f4f1', '#fff', '#0047d6']
    };
    var DETAIL_TABS = [['orders', '', 't_orders'], ['products', 'bestsellers', 't_bestsellers'], ['products', 'viewed', 't_viewed'],
        ['products', 'categories', 'tb_categories'], ['products', 'no_sales', 'tb_no_sales'],
        ['customers', 'new', 't_new'], ['customers', 'top', 't_top'], ['search', '', 't_search']];

    return function (config, element) {
        var root = element, prefs = config.prefs, last = {}, liveTimer = null, targetTimer = null, saveTimer = null, pending = {};
        var lastActive = Date.now(), IDLE_MS = 600000;
        // tabs must be an object: PHP sends an empty map as [], and keys set on an array are lost by JSON.stringify
        var state = {period: prefs.period, stores: prefs.stores, currency: prefs.currency, tabs: Object.assign({}, prefs.tabs)};
        // 1.15.0: a stored To do › Customers to help for a user without ::card_alerts falls back to the first tab
        if (state.tabs.todo === 'alerts' && !config.canViewAlerts) { delete state.tabs.todo; }
        // Open / All of Customers to help: kept for the session, not stored per user
        var alertFilter = 'open';
        var locale = config.locale || 'en-US';
        var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        // ---------- formatting ----------
        function t(key) {
            var s = config.strings[key] || key, args = Array.prototype.slice.call(arguments, 1);
            return s.replace(/%(\d)/g, function (m, n) { return args[n - 1] !== undefined ? String(args[n - 1]) : m; });
        }
        /** Template escaped, arguments inserted as given (callers escape them). */
        function th(key) {
            var s = esc(config.strings[key] || key), args = Array.prototype.slice.call(arguments, 1);
            return s.replace(/%(\d)/g, function (m, n) { return args[n - 1] !== undefined ? String(args[n - 1]) : m; });
        }
        function money(v, cur) {
            v = +v || 0;
            try {
                return new Intl.NumberFormat(locale, {style: 'currency', currency: cur || state.currency,
                    maximumFractionDigits: Math.abs(v) >= 1000 ? 0 : 2, minimumFractionDigits: 0}).format(v);
            } catch (e) { return Math.round(v) + ' ' + (cur || state.currency); }
        }
        function compact(v) {
            try { return new Intl.NumberFormat(locale, {notation: 'compact', maximumFractionDigits: 1}).format(+v || 0); } catch (e) { return String(Math.round(v)); }
        }
        var intF = new Intl.NumberFormat(locale, {maximumFractionDigits: 0});
        var num1F = new Intl.NumberFormat(locale, {maximumFractionDigits: 1});
        var num2F = new Intl.NumberFormat(locale, {maximumFractionDigits: 2});
        var num4F = new Intl.NumberFormat(locale, {minimumFractionDigits: 4, maximumFractionDigits: 4});
        function ymd(s) { var p = String(s).split(/[- :]/); return new Date(Date.UTC(+p[0], (+p[1] || 1) - 1, +p[2] || 1, +p[3] || 12)); }
        function bucketLabel(key, bucket, long) {
            var d = ymd(key);
            if (bucket === 'hour') { return long ? d.toLocaleDateString(locale, {day: 'numeric', month: 'short', timeZone: 'UTC'}) + ' ' + key.slice(11) : key.slice(11); }
            if (bucket === 'month') { return d.toLocaleDateString(locale, {month: long ? 'long' : 'short', year: '2-digit', timeZone: 'UTC'}); }
            return d.toLocaleDateString(locale, {day: 'numeric', month: long ? 'long' : 'short', timeZone: 'UTC'});
        }
        function weekday(i, short) {
            var d = new Date(Date.UTC(2024, 0, 1 + i)); // 2024-01-01 is a Monday
            return d.toLocaleDateString(locale, {weekday: short ? 'short' : 'long', timeZone: 'UTC'});
        }
        function ago(iso) {
            var s = (Date.now() - new Date(iso).getTime()) / 1000;
            if (!isFinite(s)) { return ''; }
            if (s < 60) { return t('just_now'); }
            if (s < 3600) { return t('ago_min', Math.round(s / 60)); }
            if (s < 86400 * 2) { return t('ago_h', Math.round(s / 3600)); }
            return t('ago_d', Math.round(s / 86400));
        }
        function statusColor(code) {
            if (/cancel|closed|fraud|fail/.test(code)) { return 'var(--bad)'; }
            if (/complete|deliver|shipped/.test(code)) { return 'var(--good)'; }
            if (/pending|hold|review|payment/.test(code)) { return 'var(--warn)'; }
            return /process/.test(code) ? 'var(--a1)' : 'var(--a2)';
        }

        function placePill(box) {
            if (!box) { return; }
            var pill = box.querySelector('.smcd-pill,.smcd-ink'), on = box.querySelector('button.on');
            if (pill && on) { pill.style.left = on.offsetLeft + 'px'; pill.style.width = on.offsetWidth + 'px'; }
            // a long tab strip scrolls sideways: keep the chosen tab in view (1.8.0, Money > Exchange rates)
            if (on && box.scrollWidth > box.clientWidth) {
                if (on.offsetLeft + on.offsetWidth > box.scrollLeft + box.clientWidth) { box.scrollLeft = on.offsetLeft + on.offsetWidth - box.clientWidth + 16; }
                if (on.offsetLeft < box.scrollLeft) { box.scrollLeft = Math.max(0, on.offsetLeft - 16); }
            }
        }
        function tabs(box, onPick) {
            if (!box) { return; }
            requestAnimationFrame(function () { placePill(box); });
            box.querySelectorAll('button').forEach(function (b) {
                b.addEventListener('click', function () {
                    box.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
                    placePill(box);
                    onPick(b.getAttribute('data-tab'));
                });
            });
        }

        var ctx = {
            root: root, urls: config.urls, esc: esc, t: t, th: th, money: money, compact: compact, canViewAlerts: !!config.canViewAlerts,
            int: function (v) { return intF.format(+v || 0); }, num: function (v) { return num2F.format(+v || 0); },
            num1: function (v) { return num1F.format(+v || 0); },
            num4: function (v) { return num4F.format(+v || 0); },
            dateTime: function (iso) { var d = new Date(iso); return isFinite(d) ? d.toLocaleString(locale, {dateStyle: 'medium', timeStyle: 'short', timeZone: config.timezone}) : ''; },
            stores: function () { return state.stores; },
            get: function (url, params) {
                return fetch(url + (url.indexOf('?') < 0 ? '?' : '&') + new URLSearchParams(Object.assign({isAjax: 'true'}, params)).toString(),
                    {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(function (r) { return r.json(); });
            },
            post: function (url, data) { return post(url, data); },
            pct: function (v) { return num1F.format(+v || 0) + '%'; },
            periodShort: function () { return t('p_' + state.period); },
            monthShort: function (ym) { return ymd(ym).toLocaleDateString(locale, {month: 'short', timeZone: 'UTC'}); },
            bucketLabel: bucketLabel, weekday: weekday, ago: ago, statusColor: statusColor,
            dateShort: function (iso) { var d = new Date(iso); return isFinite(d) ? d.toLocaleDateString(locale, {day: '2-digit', month: '2-digit', year: 'numeric', timeZone: config.timezone}) : ''; },
            monthName: function (ym) { return ymd(ym + '-01').toLocaleDateString(locale, {month: 'long', year: 'numeric', timeZone: 'UTC'}); },
            statusLabel: function (code, list) { var s = (list || []).filter(function (x) { return x.code === code; })[0]; return s ? s.label : code; },
            tab: function (card, def) { return state.tabs[card] || def; },
            pref: function (key) { return prefs[key]; },
            savePref: function (change) { save(change); },
            setTab: function (card, tab) { state.tabs[card] = tab; save({tabs: state.tabs}); },
            /** `more`: extra request params (1.13.0: {fresh: 1} recalculates today's statistics first). */
            reload: function (code, more) {
                var sec = root.querySelector('[data-card="' + code + '"]');
                if (sec) { sec.classList.add('smcd-busy'); }
                var tb = String(state.tabs[code] || ''), extra = {tab: tb};
                if (code === 'reports') { extra = {tab: tb.split(':')[0], range: tb.split(':')[1] || '12m'}; }
                if (code === 'gsc') { extra = {tab: tb.split(':')[0], store: tb.split(':')[1] || '0'}; }
                if (code === 'live') { extra = liveParams(); }
                if (code === 'money') { extra = moneyParams(); }
                if (code === 'todo' && tb === 'alerts') {
                    if (more && more.filter) { alertFilter = more.filter === 'all' ? 'all' : 'open'; }
                    extra = {tab: tb, filter: alertFilter};
                }
                loadCard(sec, code, null, Object.assign(extra, more));
            },
            /** One page of the Now card's list (1.9.0) with the user's settings plus `extra` (before, loaded). */
            liveFeed: function (extra) { return getCard('live', Object.assign(liveParams(), extra)); },
            /** One page of Money > Today (1.10.0), with the same visible rows / maximum as the Now list, plus `extra`. */
            moneyFeed: function (extra) { return getCard('money', Object.assign(moneyParams(), extra)); },
            tabs: tabs
        };
        function liveParams() {
            return {feed: 1, limit: prefs.live_rows, max: prefs.live_max, type: prefs.live_type, sort: prefs.live_sort};
        }
        /** Money's own request: its tab, and on Today (the default tab) the list settings. */
        function moneyParams() {
            var tb = state.tabs.money || cards.TABS.money[0];
            return tb === 'today' ? {tab: tb, limit: prefs.live_rows, max: prefs.live_max} : {tab: tb};
        }
        Object.defineProperty(ctx, 'calm', {get: function () { return reduce || !prefs.animations || root.getAttribute('data-calm') === '1'; }});

        // ---------- server ----------
        function query(code, extra) {
            var p = new URLSearchParams({period: state.period, currency: state.currency, stores: state.stores.join(','), isAjax: 'true'});
            if (code) { p.set('card', code); }
            Object.keys(extra || {}).forEach(function (k) { p.set(k, extra[k]); });
            return config.urls.card + (config.urls.card.indexOf('?') < 0 ? '?' : '&') + p.toString();
        }
        function getCard(code, extra) {
            return fetch(query(code, extra), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})
                .then(function (r) { return r.json().then(function (j) { j.status = r.status; return j; }); });
        }
        function post(url, data) {
            var body = data instanceof URLSearchParams ? data : new URLSearchParams(data);
            body.set('form_key', config.formKey);
            body.set('isAjax', 'true');
            return fetch(url, {method: 'POST', credentials: 'same-origin', body: body, headers: {'X-Requested-With': 'XMLHttpRequest'}})
                .then(function (r) { return r.json(); });
        }
        function save(change) {
            Object.assign(prefs, change);
            Object.assign(pending, change); // changes made within the 300 ms are posted together
            clearTimeout(saveTimer);
            saveTimer = setTimeout(function () {
                var body = pending;
                pending = {};
                post(config.urls.prefs, {prefs: JSON.stringify(body)});
            }, 300);
        }

        // ---------- cards ----------
        function stateHtml(text, retry) {
            return '<p class="smcd-state">' + esc(text) + (retry ? '<button type="button" class="smcd-btn" data-role="retry">' + esc(t('retry')) + '</button>' : '') + '</p>';
        }
        // where each card's data comes from: an icon in the card's corner, the name on hover (1.5.0)
        var SOURCES = {traffic: ['ga4'], cloudflare: ['cloudflare'], gsc: ['gsc'], live: ['magento', 'ga4'], health: ['magento', 'cloudflare']};
        var SOURCE_ICON = {magento: 'ri-store-2-line', ga4: 'ri-google-fill', cloudflare: 'ri-cloud-fill', gsc: 'ri-search-line'};
        function sourceBadge(sec) {
            if (!sec || sec.querySelector(':scope > .smcd-src')) { return; }
            var list = SOURCES[sec.getAttribute('data-card')] || ['magento'];
            sec.insertAdjacentHTML('beforeend', '<span class="smcd-src">' + list.map(function (s) {
                return '<i class="' + SOURCE_ICON[s] + '" title="' + esc(t('src_' + s)) + '" aria-label="' + esc(t('src_' + s)) + '"></i>';
            }).join('') + '</span>');
        }
        function renderInto(sec, code, data, target) {
            var r = cards.render[code];
            if (r) { r(target || sec, data, ctx); }
            sourceBadge(sec);
            last[code + (target ? ':pane' : '')] = {data: data, target: target};
        }
        function loadCard(sec, code, target, extra) {
            if (!sec) { return; }
            var into = target || sec;
            if (!last[code] && !target) { into.innerHTML = '<div class="smcd-skel"><i></i><i></i><i></i></div>'; }
            getCard(code, extra).then(function (j) {
                if (!target) { sec.classList.remove('smcd-busy'); }
                if (j.ok) { renderInto(sec, code, j.data, target); return; }
                into.innerHTML = (target ? '' : '<h3>' + esc(t('c_' + code)) + '</h3>') + stateHtml(j.status === 403 ? t('denied') : t('failed'), j.status !== 403);
                var b = into.querySelector('[data-role=retry]');
                if (b) { b.addEventListener('click', function () { loadCard(sec, code, target, extra); }); }
            }).catch(function () {
                into.innerHTML = stateHtml(t('failed'), true);
                var b = into.querySelector('[data-role=retry]');
                if (b) { b.addEventListener('click', function () { loadCard(sec, code, target, extra); }); }
            });
        }
        function details(sec) {
            var allowed = (sec.getAttribute('data-tabs') || '').split(','), list = DETAIL_TABS.filter(function (x) {
                return allowed.indexOf(x[0]) >= 0 && (prefs.hidden || []).indexOf(x[0]) < 0;
            });
            sec.hidden = !list.length;
            if (!list.length) { return; }
            var cur = state.tabs.details || (list[0][0] + ':' + list[0][1]);
            if (!list.some(function (x) { return x[0] + ':' + x[1] === cur; })) { cur = list[0][0] + ':' + list[0][1]; }
            sec.innerHTML = '<div class="smcd-tabs" data-role="tabs"><i class="smcd-ink"></i>' + list.map(function (x) {
                var k = x[0] + ':' + x[1];
                return '<button type="button" data-tab="' + k + '"' + (k === cur ? ' class="on"' : '') + '>' + esc(t(x[2])) + '</button>';
            }).join('') + '</div><div data-role="pane"></div>';
            var pane = sec.querySelector('[data-role=pane]');
            function open(k) {
                var p = k.split(':'), box = document.createElement('div');
                box.className = 'smcd-pane';
                pane.innerHTML = '';
                pane.appendChild(box);
                box.innerHTML = '<div class="smcd-skel"><i></i><i></i><i></i></div>';
                loadCard(sec, p[0], box, {tab: p[1]});
            }
            tabs(sec.querySelector('[data-role=tabs]'), function (k) { state.tabs.details = k; save({tabs: state.tabs}); open(k); });
            open(cur);
        }
        var OWN = ['reports', 'live', 'money', 'gsc'];
        function sections() { return root.querySelectorAll('.smcd-bento > [data-card]'); }
        // cards that scan the whole period are slower: their own batch, so the fast cards do not wait for them
        var SCAN = ['map', 'hours', 'audience'], generation = {fast: 0, scan: 0};
        function failed(sec, code, j) {
            sec.innerHTML = '<h3>' + esc(t('c_' + code)) + '</h3>' + stateHtml(j && j.status === 403 ? t('denied') : t('failed'), !(j && j.status === 403));
            sourceBadge(sec);
            var b = sec.querySelector('[data-role=retry]');
            if (b) { b.addEventListener('click', function () { loadCard(sec, code); }); }
        }
        /** One batch request for the given cards; answers to an older filter are dropped, a failure marks only its own cards. */
        function loadBatch(kind, codes, secs) {
            var mine = ++generation[kind];
            if (!codes.length) { return; }
            var extra = {cards: codes.join(',')};
            codes.forEach(function (c) { if (state.tabs[c]) { extra['tab_' + c] = state.tabs[c]; } });
            getCard('', extra).then(function (j) {
                if (mine !== generation[kind]) { return; }
                codes.forEach(function (code) {
                    var a = j.cards && j.cards[code], sec = secs[code];
                    sec.classList.remove('smcd-busy');
                    if (a && a.status === 200 && a.body.ok) { renderInto(sec, code, a.body.data); } else { failed(sec, code, a); }
                });
                emptyNote();
            }).catch(function () {
                if (mine !== generation[kind]) { return; }
                codes.forEach(function (code) { secs[code].classList.remove('smcd-busy'); failed(secs[code], code, null); });
            });
        }
        /** Every visible card, in two parallel requests (fast cards, period-scan cards). */
        function loadAll() {
            var batches = {fast: [], scan: []}, secs = {};
            sections().forEach(function (sec) {
                var code = sec.getAttribute('data-card');
                if (code === 'other') { return; }
                if (code === 'details') { details(sec); return; }
                sec.hidden = (prefs.hidden || []).indexOf(code) >= 0;
                if (sec.hidden) { return; }
                // reports, the Now card and Money (Today is paged, never cached) carry their own parameters: their own request
                if (OWN.indexOf(code) >= 0 || (code === 'todo' && state.tabs.todo === 'alerts')) { ctx.reload(code); return; }
                batches[SCAN.indexOf(code) >= 0 ? 'scan' : 'fast'].push(code);
                secs[code] = sec;
                sec.classList.add('smcd-busy');
            });
            fillRows(); // the hidden cards are known now, before any card data arrives (first paint without holes)
            loadBatch('fast', batches.fast, secs);
            loadBatch('scan', batches.scan, secs);
            startLive();
        }
        /** When the period has no orders, say so and offer a period that has them. */
        function emptyNote() {
            var box = root.querySelector('[data-role=empty-note]'), tot = last.totals && last.totals.data;
            if (box) { box.remove(); }
            if (!tot || tot.period.orders > 0 || !config.lastOrderAt) { return; }
            var age = (Date.now() - new Date(config.lastOrderAt).getTime()) / 86400000;
            var pick = age <= 7 ? '7d' : age <= 30 ? '1m' : age <= 90 ? '90d' : age <= 180 ? '180d' : age <= 365 ? '1y' : '2y';
            var note = document.createElement('div');
            note.className = 'smcd-note';
            note.setAttribute('data-role', 'empty-note');
            note.innerHTML = '<i class="ri-information-line"></i><span>' + esc(t('empty_period', ago(config.lastOrderAt))) + '</span>'
                + (pick !== state.period ? '<button type="button" class="smcd-btn">' + esc(t('show_period', t('p_' + pick))) + '</button>' : '');
            root.querySelector('.smcd-bento').before(note);
            var b = note.querySelector('button');
            if (b) { b.addEventListener('click', function () { var tb = root.querySelector('[data-role=period] [data-tab="' + pick + '"]'); if (tb) { tb.click(); } }); }
        }
        function rerender() {
            // a re-render (theme, resize) shows the final state at once: no count-up or entrance animation again
            var calm = root.getAttribute('data-calm');
            root.setAttribute('data-calm', '1');
            requestAnimationFrame(function () { requestAnimationFrame(function () { root.setAttribute('data-calm', calm); }); });
            Object.keys(last).forEach(function (k) {
                var code = k.replace(':pane', ''), e = last[k], sec = root.querySelector('[data-card="' + code + '"]') || root.querySelector('[data-card="details"]');
                if (sec && !sec.hidden && cards.render[code]) { cards.render[code](e.target || sec, e.data, ctx); sourceBadge(sec); }
            });
        }

        // ---------- live ----------
        function startLive() {
            startTarget();
            clearInterval(liveTimer);
            var sec = root.querySelector('[data-card="live"]');
            if (!sec || sec.hidden || !prefs.live) { return; }
            liveTimer = setInterval(function () {
                // no pointer/keyboard/scroll for 10 minutes: stop polling, so the admin session can expire; the next activity resumes it
                if (document.hidden || !last.live || Date.now() - lastActive > IDLE_MS) { return; }
                getCard('live', {after: last.live.data.cursor}).then(function (j) {
                    if (!j.ok) { return; }
                    cards.render.live(sec, j.data, ctx, true);
                    last.live.data.cursor = j.data.cursor;
                });
            }, Math.max(5, config.livePoll) * 1000);
        }

        /** 1.13.0, with real-time updates on: the Target card asks again at the live interval and redraws only when its answer changed. */
        function startTarget() {
            clearInterval(targetTimer);
            var sec = root.querySelector('[data-card="target"]');
            if (!sec || sec.hidden || !config.realtime) { return; }
            targetTimer = setInterval(function () {
                if (document.hidden || !last.target || Date.now() - lastActive > IDLE_MS) { return; }
                getCard('target', {tab: String(state.tabs.target || '')}).then(function (j) {
                    if (j.ok && last.target && JSON.stringify(j.data) !== JSON.stringify(last.target.data)) { renderInto(sec, 'target', j.data); }
                });
            }, Math.max(5, config.livePoll) * 1000);
        }

        // ---------- top bar ----------
        function top() {
            var h = new Date().getHours(), greet = t(h < 12 ? 'morning' : h < 18 ? 'afternoon' : 'evening', config.user);
            var date = new Date().toLocaleDateString(locale, {weekday: 'long', day: 'numeric', month: 'long', timeZone: config.timezone});
            var periods = ['24h', '7d', '1m', '90d', '180d', '1y', '2y'].map(function (p) {
                return '<button type="button" data-tab="' + p + '"' + (p === state.period ? ' class="on"' : '') + '>' + esc(t('p_' + p)) + '</button>';
            }).join('');
            var stores = config.stores, sel = state.stores[0] || 0, storeUi;
            if (config.storeSelector === 'buttons') {
                storeUi = '<span class="smcd-seg" data-role="stores"><i class="smcd-pill"></i><button type="button" data-tab="0"' + (sel ? '' : ' class="on"') + '>'
                    + esc(t('all_stores')) + '</button>' + stores.map(function (s) {
                        return '<button type="button" data-tab="' + s.id + '"' + (s.id === sel ? ' class="on"' : '') + ' title="' + esc(s.name) + '">' + esc(s.code.toUpperCase()) + '</button>';
                    }).join('') + '</span>';
            } else {
                var groups = {};
                stores.forEach(function (s) { var g = s.website + ' / ' + s.group; (groups[g] = groups[g] || []).push(s); });
                storeUi = '<select class="smcd-select" data-role="store-select" aria-label="' + esc(t('store')) + '"><option value="0">' + esc(t('all_stores')) + '</option>'
                    + Object.keys(groups).map(function (g) {
                        return '<optgroup label="' + esc(g) + '">' + groups[g].map(function (s) {
                            return '<option value="' + s.id + '"' + (s.id === sel ? ' selected' : '') + '>' + esc(s.name + ' (' + s.code + ')') + '</option>';
                        }).join('') + '</optgroup>';
                    }).join('') + '</select>';
            }
            var currencies = config.currencies.length <= 6
                ? '<span class="smcd-seg" data-role="currency-seg" aria-label="' + esc(t('currency')) + '"><i class="smcd-pill"></i>' + config.currencies.map(function (c) {
                    return '<button type="button" data-tab="' + esc(c) + '"' + (c === state.currency ? ' class="on"' : '') + '>' + esc(c) + '</button>';
                }).join('') + '</span>'
                : '<select class="smcd-select" data-role="currency" aria-label="' + esc(t('currency')) + '">' + config.currencies.map(function (c) {
                    return '<option' + (c === state.currency ? ' selected' : '') + '>' + esc(c) + '</option>';
                }).join('') + '</select>';
            root.querySelector('[data-role=top]').innerHTML =
                '<button type="button" class="smcd-menubtn" data-role="menu" title="' + esc(t('menu')) + '">☰</button>'
                + '<div class="smcd-hello"><h2>' + esc(greet) + '</h2><p>' + esc(t('subline', date, stores.length, state.currency)) + '</p></div>'
                + '<div class="smcd-spacer"></div>'
                + '<span class="smcd-seg" data-role="period"><i class="smcd-pill"></i>' + periods + '</span>' + storeUi + currencies
                + (config.canRebuild ? '<span class="smcd-updated" data-role="updated">' + esc(config.lastRun ? t('updated', ago(config.lastRun)) : t('never')) + '</span>'
                    + '<button type="button" class="smcd-btn" data-role="rebuild"><i class="ri-refresh-line"></i>' + esc(t('recalculate')) + '</button>' : '')
                + (config.urls.analytics ? '<a class="smcd-btn" href="' + esc(config.urls.analytics) + '" target="_blank" rel="noopener"><i class="ri-bar-chart-2-line"></i>' + esc(t('reports')) + '</a>' : '')
                + '<button type="button" class="smcd-btn' + (arranging ? ' on' : '') + '" data-role="arrange"><i class="ri-drag-move-2-line"></i>' + esc(t(arranging ? 'arrange_done' : 'arrange')) + '</button>'
                + '<button type="button" class="smcd-btn" data-role="customise"><i class="ri-equalizer-line"></i>' + esc(t('customise')) + '</button>';
            tabs(root.querySelector('[data-role=period]'), function (p) { state.period = p; save({period: p}); top(); loadAll(); });
            tabs(root.querySelector('[data-role=stores]'), function (id) { state.stores = +id ? [+id] : []; save({stores: state.stores}); loadAll(); });
            var ss = root.querySelector('[data-role=store-select]');
            if (ss) { ss.addEventListener('change', function () { state.stores = +ss.value ? [+ss.value] : []; save({stores: state.stores}); loadAll(); }); }
            var pickCurrency = function (c) { state.currency = c; save({currency: c}); top(); loadAll(); };
            var cs = root.querySelector('[data-role=currency]');
            if (cs) { cs.addEventListener('change', function (e) { pickCurrency(e.target.value); }); }
            tabs(root.querySelector('[data-role=currency-seg]'), pickCurrency);
            root.querySelector('[data-role=customise]').addEventListener('click', function () {
                root.classList.add('drawer-open');
                root.querySelectorAll('.smcd-drawer .smcd-mtabs').forEach(placePill);
            });
            root.querySelector('[data-role=arrange]').addEventListener('click', function () { arrange(!arranging); });
            root.querySelector('[data-role=menu]').addEventListener('click', function () { document.body.classList.toggle('smcd-menu-open'); });
            var rb = root.querySelector('[data-role=rebuild]');
            if (rb) {
                rb.addEventListener('click', function () {
                    rb.disabled = true;
                    rb.classList.add('spin');
                    post(config.urls.rebuild, {}).then(function (j) {
                        if (j.ok) { config.lastRun = j.updated_at; last = {}; loadAll(); } else if (j.error === 'busy') { window.alert(t('recalc_busy')); }
                    }).finally(function () { rb.disabled = false; rb.classList.remove('spin'); top(); });
                });
            }
        }

        // ---------- card order (per admin user, like the theme) ----------
        var arranging = false, dragged = null, firstOrder = [];
        function bento() { return root.querySelector('.smcd-bento'); }
        function codes() { return Array.prototype.map.call(sections(), function (s) { return s.getAttribute('data-card'); }); }
        /** Puts the cards in the given order; cards it does not name (new ones) keep their place relative to each other, after them. */
        function applyOrder(order) {
            var list = Array.prototype.slice.call(sections()), pos = function (s, i) {
                var k = order.indexOf(s.getAttribute('data-card'));
                return k < 0 ? order.length + i : k;
            };
            list.map(function (s, i) { return [pos(s, i), s]; }).sort(function (a, b) { return a[0] - b[0]; })
                .forEach(function (x) { bento().appendChild(x[1]); });
        }
        function spanOf(v) { var m = /span\s+(\d+)/.exec(v || ''); return m ? +m[1] : 1; }
        /**
         * 1.15.0: no row ends in a hole. Clears its own inline spans (data-fill), reads the BASE spans the CSS gives the
         * visible cards at this width, and widens / un-stacks the cards layout.plan() names. Arrange mode shows the base layout.
         * Callers run it BEFORE rerender(): the charts measure the card widths.
         */
        function fillRows() {
            var list = Array.prototype.slice.call(sections());
            function clear() {
                list.forEach(function (s) {
                    if (s.getAttribute('data-fill')) { s.style.gridColumn = ''; s.style.gridRow = ''; s.removeAttribute('data-fill'); }
                });
            }
            clear();
            if (root.classList.contains('smcd-arranging')) { return; }
            try {
                var items = [], el = {};
                list.forEach(function (s) {
                    var cs = getComputedStyle(s), id = s.getAttribute('data-card');
                    if (s.hidden || cs.display === 'none') { return; }
                    el[id] = s;
                    // `grid-column:span 6` computes as start "span 6" / end "auto": read the span from either side
                    items.push({id: id, span: spanOf(cs.gridColumnStart + ' ' + cs.gridColumnEnd), rows: spanOf(cs.gridRowStart + ' ' + cs.gridRowEnd),
                        stack: s.getAttribute('data-stack') === '1'});
                });
                var out = layout.plan(items, 12); // the grid has 12 columns at every width
                Object.keys(out).forEach(function (id) {
                    var o = out[id], s = el[id];
                    if (o.span) { s.style.gridColumn = 'span ' + o.span; }
                    if (o.rows) { s.style.gridRow = o.rows === 2 ? 'span 2' : 'auto'; }
                    s.setAttribute('data-fill', '1');
                });
            } catch (e) { clear(); } // never a blank page: the CSS spans stay
        }
        function arrange(on) {
            arranging = on;
            root.classList.toggle('smcd-arranging', on);
            sections().forEach(function (s) { s.draggable = on; });
            top();
            fillRows(); // on: base layout for dragging; off: fill the rows of the new order
            if (!on) { save({order: codes()}); rerender(); }
        }
        function initArrange() {
            var b = bento();
            b.addEventListener('dragstart', function (e) {
                var sec = arranging && e.target.closest && e.target.closest('.smcd-bento > [data-card]');
                if (!sec) { return; }
                dragged = sec;
                sec.classList.add('smcd-drag');
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', sec.getAttribute('data-card'));
            });
            b.addEventListener('dragover', function (e) {
                if (!dragged) { return; }
                e.preventDefault();
                var over = e.target.closest && e.target.closest('.smcd-bento > [data-card]');
                if (!over || over === dragged) { return; }
                var r = over.getBoundingClientRect();
                // before the card under the pointer when on its first half (left half on a row, top half otherwise)
                var before = r.width > b.clientWidth * 0.7 ? e.clientY < r.top + r.height / 2 : e.clientX < r.left + r.width / 2;
                b.insertBefore(dragged, before ? over : over.nextSibling);
            });
            b.addEventListener('drop', function (e) { if (dragged) { e.preventDefault(); } });
            b.addEventListener('dragend', function () {
                if (!dragged) { return; }
                dragged.classList.remove('smcd-drag');
                dragged = null;
                save({order: codes()});
            });
        }

        // ---------- drawer ----------
        function sw(on, attrs) { return '<button type="button" role="switch" class="smcd-sw" aria-checked="' + (on ? 'true' : 'false') + '" ' + attrs + '></button>'; }
        function drawer() {
            var box = document.createElement('div');
            var hidden = prefs.hidden || [];
            box.innerHTML = '<div class="smcd-scrim" data-role="scrim"></div><aside class="smcd-drawer" aria-label="' + esc(t('customise')) + '">'
                + '<h2>' + esc(t('customise')) + '<button type="button" data-role="close" aria-label="' + esc(t('close')) + '">×</button></h2>'
                + '<h4>' + esc(t('theme')) + '</h4><div class="smcd-themes">' + Object.keys(THEMES).map(function (k) {
                    var c = THEMES[k];
                    return '<button type="button" class="smcd-th' + (k === prefs.theme ? ' on' : '') + '" data-theme="' + k + '"><div class="pv" style="background:' + c[0] + '">'
                        + '<i style="background:' + c[1] + '"></i><i style="background:' + c[1] + '"></i><i style="background:' + c[2] + ';height:4px;align-self:end"></i><i style="background:' + c[1] + '"></i>'
                        + '</div><span>' + esc(t('t_' + k)) + '</span><small>' + esc(t('t_' + k + '_d')) + '</small></button>';
                }).join('') + '</div>'
                + '<h4>' + esc(t('display')) + '</h4><span class="smcd-mtabs" data-role="layout" style="display:flex"><i class="smcd-pill"></i>'
                + ['frame', 'full'].map(function (l) { return '<button type="button" style="flex:1" data-tab="' + l + '"' + (l === prefs.layout ? ' class="on"' : '') + '>' + esc(t(l)) + '</button>'; }).join('') + '</span>'
                + '<h4>' + esc(t('behaviour')) + '</h4>'
                + '<div class="smcd-opt"><span>' + esc(t('animations')) + '</span>' + sw(prefs.animations, 'data-pref="animations"') + '</div>'
                + '<div class="smcd-opt"><span>' + esc(t('live_refresh')) + '</span>' + sw(prefs.live, 'data-pref="live"') + '</div>'
                // 1.10.0: the same two settings for the Now list and Money > Today
                + (config.cards.indexOf('live') >= 0 || config.cards.indexOf('money') >= 0 ? '<h4>' + esc(t('live_list')) + '</h4><p class="smcd-dnote">' + esc(t('lists_note')) + '</p>'
                    + [['live_rows', [8, 15, 20]], ['live_max', [8, 20, 50, 100, 0]]].map(function (o) {
                        return '<div class="smcd-opt"><span>' + esc(t(o[0])) + '</span><span class="smcd-mtabs" data-role="' + o[0] + '" role="group" aria-label="' + esc(t(o[0])) + '"><i class="smcd-pill"></i>'
                            + o[1].map(function (v) { return '<button type="button" data-tab="' + v + '"' + (v === prefs[o[0]] ? ' class="on"' : '') + '>' + esc(v ? String(v) : t('all')) + '</button>'; }).join('') + '</span></div>';
                    }).join('') : '')
                + '<h4>' + esc(t('cards_shown')) + '</h4><button type="button" class="smcd-btn" data-role="reset-order" style="margin-bottom:8px"><i class="ri-arrow-go-back-line"></i>'
                + esc(t('reset_order')) + '</button>' + config.cards.map(function (c) {
                    return '<div class="smcd-opt"><span>' + esc(t('c_' + c)) + '</span>' + sw(hidden.indexOf(c) < 0, 'data-card-switch="' + c + '"') + '</div>';
                }).join('') + '</aside>';
            root.appendChild(box);
            var close = function () { root.classList.remove('drawer-open'); };
            box.querySelector('[data-role=scrim]').addEventListener('click', close);
            box.querySelector('[data-role=close]').addEventListener('click', close);
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { close(); } });
            box.querySelectorAll('.smcd-th').forEach(function (b) {
                b.addEventListener('click', function () {
                    box.querySelectorAll('.smcd-th').forEach(function (x) { x.classList.toggle('on', x === b); });
                    root.setAttribute('data-theme', b.getAttribute('data-theme'));
                    save({theme: b.getAttribute('data-theme')});
                    rerender();
                    root.querySelectorAll('.smcd-seg,.smcd-mtabs,.smcd-tabs').forEach(placePill);
                });
            });
            ['live_rows', 'live_max'].forEach(function (k) {
                tabs(box.querySelector('[data-role=' + k + ']'), function (v) {
                    var ch = {};
                    ch[k] = +v;
                    save(ch);
                    ctx.reload('live');
                    if (moneyParams().tab === 'today') { ctx.reload('money'); }
                });
            });
            var lay = box.querySelector('[data-role=layout]');
            root.addEventListener('transitionend', function () { placePill(lay); }, {once: true});
            tabs(lay, function (l) { root.setAttribute('data-layout', l); document.body.classList.remove('smcd-menu-open'); save({layout: l}); setTimeout(rerender, 400); });
            box.querySelectorAll('[data-pref]').forEach(function (b) {
                b.addEventListener('click', function () {
                    var on = b.getAttribute('aria-checked') !== 'true', key = b.getAttribute('data-pref'), ch = {};
                    b.setAttribute('aria-checked', on ? 'true' : 'false');
                    ch[key] = on;
                    save(ch);
                    if (key === 'animations') { root.setAttribute('data-calm', on ? '0' : '1'); rerender(); }
                    if (key === 'live') { startLive(); }
                });
            });
            box.querySelector('[data-role=reset-order]').addEventListener('click', function () {
                applyOrder(firstOrder);
                save({order: []});
                fillRows(); // fillRows then rerender
                rerender();
            });
            box.querySelectorAll('[data-card-switch]').forEach(function (b) {
                b.addEventListener('click', function () {
                    var on = b.getAttribute('aria-checked') !== 'true', code = b.getAttribute('data-card-switch');
                    var list = (prefs.hidden || []).filter(function (x) { return x !== code; });
                    if (!on) { list.push(code); }
                    b.setAttribute('aria-checked', on ? 'true' : 'false');
                    save({hidden: list});
                    var other = document.querySelector('.smcd-bento > [data-card="other"]'), sec = root.querySelector('[data-card="' + code + '"]');
                    if (code === 'other' && other) {
                        other.hidden = !on;
                    } else if (['orders', 'products', 'customers', 'search'].indexOf(code) >= 0) {
                        details(root.querySelector('[data-card="details"]'));
                    } else if (sec) {
                        sec.hidden = !on;
                        if (on) { if (OWN.indexOf(code) >= 0) { ctx.reload(code); } else { loadCard(sec, code); } }
                    }
                    if (code === 'live') { startLive(); }
                    fillRows(); // fillRows then rerender: the widened cards redraw their charts at the new width
                    rerender();
                });
            });
        }

        // ---------- start ----------
        if (!config.cards.length) {
            var none = root.querySelector('[data-role=no-cards]');
            if (none) { none.textContent = t('no_cards'); }
        }
        var other = document.querySelector('section[data-card="other"]');
        if (other && other.parentNode !== root.querySelector('.smcd-bento')) {
            other.classList.add('smcd-t', 'smcd-other');
            other.insertAdjacentHTML('afterbegin', '<h3><span>' + esc(t('c_other')) + '</span></h3>');
            other.hidden = (prefs.hidden || []).indexOf('other') >= 0;
            root.querySelector('.smcd-bento').appendChild(other);
        }
        firstOrder = codes();
        applyOrder(prefs.order || []);
        initArrange();
        top();
        drawer();
        loadAll();
        root.addEventListener('pointermove', function (e) {
            var tile = e.target.closest && e.target.closest('.smcd-t');
            if (!tile) { return; }
            var r = tile.getBoundingClientRect();
            tile.style.setProperty('--mx', (e.clientX - r.left) + 'px');
            tile.style.setProperty('--my', (e.clientY - r.top) + 'px');
        });
        ['pointermove', 'pointerdown', 'keydown', 'scroll', 'wheel', 'touchstart'].forEach(function (ev) {
            window.addEventListener(ev, function () { lastActive = Date.now(); }, {passive: true, capture: true});
        });
        document.addEventListener('visibilitychange', function () {
            root.classList.toggle('paused', document.hidden);
            root.querySelectorAll('svg').forEach(function (s) { if (s.pauseAnimations) { document.hidden ? s.pauseAnimations() : s.unpauseAnimations(); } });
        });
        // fillRows then rerender: the row filling follows the width at once (inline spans beat the media queries), the charts redraw debounced
        var resizeTimer, frame = 0, bentoW = 0;
        function relayout() {
            if (!frame) { frame = requestAnimationFrame(function () { frame = 0; fillRows(); }); }
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function () { fillRows(); rerender(); }, 250);
        }
        window.addEventListener('resize', relayout);
        ['(max-width:1280px)', '(max-width:760px)'].forEach(function (q) {
            var mq = window.matchMedia && window.matchMedia(q), on = function () { fillRows(); relayout(); };
            if (mq && mq.addEventListener) { mq.addEventListener('change', on); } else if (mq && mq.addListener) { mq.addListener(on); }
        });
        if (window.ResizeObserver) {
            // only a width change of the bento (menu, frame/full layout); its height changes with every card render
            new ResizeObserver(function (en) {
                var w = Math.round(en[0].contentRect.width);
                if (w !== bentoW) { if (bentoW) { relayout(); } bentoW = w; }
            }).observe(bento());
        }
    };
});
