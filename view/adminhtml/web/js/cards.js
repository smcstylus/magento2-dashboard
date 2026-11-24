/**
 * SMCstylus_Dashboard – one render function per card.
 *
 * Every value from the server goes through ctx.esc() before it reaches innerHTML.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
define(['SMCstylus_Dashboard/js/charts', 'SMCstylus_Dashboard/js/popups'], function (charts, popups) {
    'use strict';

    var esc = charts.esc;
    var AV = ['#3b82f6', '#8b5cf6', '#ec4899', '#f59e0b', '#10b981', '#06b6d4', '#ef4444'];
    var FLOW_ICONS = ['ri-time-line', 'ri-bank-card-line', 'ri-refresh-line', 'ri-archive-line', 'ri-building-2-line',
        'ri-truck-line', 'ri-pause-circle-line', 'ri-check-line'];
    var SEV = {critical: ['var(--bad)', 'ri-error-warning-line'], warning: ['var(--warn)', 'ri-time-line'], info: ['var(--a2)', 'ri-lightbulb-line']};
    var INS_ICON = {stuck_orders: 'ri-time-line', zero_results: 'ri-search-line', stock_runs_out: 'ri-archive-line',
        product_spike: 'ri-line-chart-line', abandoned_carts: 'ri-shopping-cart-line'};

    function head(ctx, code, extra) {
        return '<h3><span>' + esc(ctx.t('c_' + code)) + '</span>' + (extra || '') + '</h3>';
    }

    /** Flag of an ISO 3166-1 alpha-2 code, nothing for anything else. */
    function flag(iso, ctx) {
        return /^[A-Za-z]{2}$/.test(iso || '') ? '<img class="smcd-flag" src="' + esc(ctx.urls.flags + String(iso).toLowerCase() + '.svg') + '" alt="" width="16" height="12" loading="lazy">' : '';
    }

    var PAY_ICONS = [[/paypal/, 'ri-paypal-line'], [/braintree|stripe|card|cc|adyen|mollie|checkout_com|authorize|klarna|afterpay/, 'ri-bank-card-line'],
        [/bank|transfer|sepa|wire/, 'ri-bank-line'], [/checkmo|cheque|check/, 'ri-file-paper-2-line'], [/cashondelivery|cod|cash/, 'ri-hand-coin-line'],
        [/purchaseorder/, 'ri-file-list-3-line'], [/^free$/, 'ri-gift-line'], [/apple/, 'ri-apple-line'], [/google/, 'ri-google-line']];
    function payIcon(method) {
        var m = String(method || '').toLowerCase(), hit = PAY_ICONS.filter(function (p) { return p[0].test(m); })[0];
        return '<i class="smcd-payic ' + (hit ? hit[1] : 'ri-wallet-3-line') + '"></i>';
    }

    function delta(pct, ctx) {
        if (pct === null || pct === undefined) { return ''; }
        var up = pct >= 0;
        return '<span class="smcd-delta ' + (up ? 'up' : 'down') + '">' + (up ? '▲ ' : '▼ ') + esc(ctx.pct(Math.abs(pct))) + '</span>';
    }

    function warnings(list, ctx) {
        var miss = (list || []).filter(function (w) { return w.indexOf('missing_rate:') === 0; }).map(function (w) { var c = w.split(':')[1]; return !c || c === '?' ? ctx.t('unknown_currency') : c; });
        return miss.length ? '<p class="smcd-warn">' + esc(ctx.t('missing_rate', miss.join(', '))) + '</p>' : '';
    }

    function initials(name) {
        return String(name || '?').split(/\s+/).map(function (w) { return w.charAt(0); }).slice(0, 2).join('').toUpperCase();
    }

    function count(root, calm) {
        root.querySelectorAll('[data-count]').forEach(function (n) {
            var to = parseFloat(n.getAttribute('data-count')), fmt = n._fmt || function (v) { return String(Math.round(v)); };
            if (calm || !isFinite(to)) { n.textContent = fmt(to); return; }
            var t0 = performance.now();
            (function step(t) {
                var k = Math.min(1, (t - t0) / 1400), e = 1 - Math.pow(1 - k, 4);
                n.textContent = fmt(to * e);
                if (k < 1) { requestAnimationFrame(step); }
            })(t0);
        });
    }

    function countable(value, fmt) {
        var s = document.createElement('span');
        s.setAttribute('data-count', String(value));
        s._fmt = fmt;
        s.textContent = fmt(0);
        return s;
    }

    var R = {};

    R.totals = function (sec, d, ctx) {
        var cells = [
            ['lifetime', d.lifetime.sales, ctx.money, ctx.t('since', d.lifetime.since_year || '—')],
            ['aov_all', d.lifetime.aov, ctx.money, null],
            ['revenue', d.period.revenue, ctx.money, ctx.periodShort()],
            ['tax', d.period.tax, ctx.money, ctx.periodShort()],
            ['shipping', d.period.shipping, ctx.money, ctx.periodShort()],
            ['quantity', d.period.qty, ctx.int, ctx.periodShort()]
        ];
        sec.innerHTML = '<div class="smcd-strip">' + cells.map(function (c, i) {
            return '<div><div class="l">' + esc(ctx.t(c[0])) + (c[3] ? ' <em>' + esc(c[3]) + '</em>' : '') + '</div>'
                + '<div class="v num" data-slot="' + i + '"></div></div>';
        }).join('') + '</div>' + warnings(d.warnings, ctx);
        cells.forEach(function (c, i) { sec.querySelector('[data-slot="' + i + '"]').appendChild(countable(c[1], c[2])); });
        count(sec, ctx.calm);
    };

    R.sales = function (sec, d, ctx) {
        var tab = d.metric || ctx.tab('sales', 'sales');
        var tabs = ['sales', 'orders', 'aov'].map(function (m) {
            return '<button type="button" data-tab="' + m + '"' + (m === tab ? ' class="on"' : '') + '>' + esc(ctx.t('m_' + m)) + '</button>';
        }).join('');
        if (d.disabled === 'charts') {
            sec.innerHTML = head(ctx, 'sales') + '<p class="smcd-state">' + esc(ctx.t('charts_disabled'))
                + ' <a href="' + esc(ctx.urls.charts) + '">' + esc(ctx.t('customise')) + '</a></p>';
            return;
        }
        var money = tab !== 'orders', fmt = money ? ctx.money : ctx.int;
        sec.innerHTML = head(ctx, 'sales', '<span class="smcd-mtabs" data-role="metric"><i class="smcd-pill"></i>' + tabs + '</span>')
            + '<div class="smcd-big num"><span data-role="big"></span>' + '</div>'
            + '<div>' + delta(d.totals.delta_pct, ctx) + '<span>' + esc(ctx.t('vs_previous')) + '</span></div>'
            + '<div class="smcd-cbox"><svg class="smcd-chart" data-role="chart"></svg></div>'
            + '<div class="smcd-legend"><span><i style="background:linear-gradient(90deg,var(--a1),var(--a2))"></i>' + esc(ctx.t('current'))
            + '</span><span><i style="background:var(--muted)"></i>' + esc(ctx.t('previous')) + '</span></div>' + warnings(d.warnings, ctx);
        sec.querySelector('[data-role=big]').appendChild(countable(d.totals.current, fmt));
        count(sec, ctx.calm);
        var svg = sec.querySelector('[data-role=chart]');
        charts.fit(svg, ctx.calm, function (z) {
            charts.area(svg, ctx.root, Object.assign({
                current: d.current, previous: d.previous, fmt: fmt, prevLabel: ctx.t('previous'),
                ax: money ? ctx.compact : ctx.int, label: function (t, long) { return ctx.bucketLabel(t, d.bucket, long); }
            }, z));
        });
        ctx.tabs(sec.querySelector('[data-role=metric]'), function (m) { ctx.setTab('sales', m); ctx.reload('sales'); });
    };

    function ringHtml(m, ctx) {
        return '<div class="smcd-ring"><svg data-role="ring" viewBox="0 0 170 170"></svg><p><b>' + esc(ctx.monthName(m.month)) + '</b><br>'
            + esc(ctx.t('target_of', ctx.money(m.mtd), ctx.money(m.target))) + '<br>' + esc(ctx.t('target_forecast', ctx.money(m.forecast))) + '</p></div>';
    }

    /** A sum against its target with the progress bar (Target: the month or the year). */
    function tline(lbl, o, ctx) {
        var w = o.target ? Math.min(100, o.sales / o.target * 100) : 0;
        return '<div class="smcd-tsl"><span>' + esc(lbl) + '</span><b class="num">' + esc(ctx.money(o.sales)) + '</b>'
            + (o.target ? '<small>' + esc(ctx.t('of_target', ctx.money(o.target))) + ' · <b class="' + (o.pct >= 100 ? 'smcd-up' : '') + '">' + esc(Math.round(o.pct) + '%') + '</b></small>'
                + '<i class="smcd-tsb"><i style="width:' + w + '%"></i></i>' : '<small>' + esc(ctx.t('no_month_target')) + '</small>') + '</div>';
    }

    /** 1.15.0: the year month by month beside the ring; the empty state when there is nothing to draw (or an old cached answer without months). */
    function tchart(ms, ctx) {
        return ms && ms.some(function (m) { return m.target || m.sales; })
            ? '<div class="smcd-cbox"><svg class="smcd-tvs" data-role="tvs"></svg></div>' : empty(ctx, ms ? 'no_target' : 'no_data');
    }

    R.target = function (sec, d, ctx) {
        var tab = d.tab || 'monthly', body, ringOf = d, ms = d.months, picker = '';
        // 1.15.0: two halves (side by side when the card is wide enough, see the CSS): ring, month and year on the left, the year's chart on the right
        var halves = function (left, months) { return '<div class="smcd-t2"><div class="smcd-t2l">' + left + '</div><div class="smcd-t2r">' + tchart(months, ctx) + '</div></div>'; };
        if (d.empty === 'no_target') {
            body = '<p class="smcd-state">' + esc(ctx.t('no_target')) + '<br><a href="' + esc(ctx.urls.settings) + '">' + esc(ctx.t('set_target')) + ' →</a></p>';
        } else if (tab === 'stores') {
            // the stores come from the settings; one at a time, picked like the store selector at the top
            var all = d.rows || [], want = ctx.pref('target_store');
            var cur = all.filter(function (r) { return r.store_id === want; })[0] || all[0];
            var label = function (r) { return r.store_id === 0 ? ctx.t('all_stores') : r.code.toUpperCase(); };
            // 1.15.0: on the title row, beside the refresh button
            picker = '<span class="smcd-tsc">' + (all.length <= 5
                ? '<span class="smcd-seg" data-role="tstore"><i class="smcd-pill"></i>' + all.map(function (r) {
                    return '<button type="button" data-tab="' + r.store_id + '"' + (r === cur ? ' class="on"' : '') + ' title="' + esc(r.store_id === 0 ? ctx.t('all_stores') : r.name) + '">' + esc(label(r)) + '</button>';
                }).join('') + '</span>'
                : '<select class="smcd-select" data-role="tstore-select" aria-label="' + esc(ctx.t('store')) + '">' + all.map(function (r) {
                    return '<option value="' + r.store_id + '"' + (r === cur ? ' selected' : '') + '>' + esc(r.store_id === 0 ? ctx.t('all_stores') : r.name + ' (' + r.code + ')') + '</option>';
                }).join('') + '</select>') + '</span>';
            // 1.8.0: the chosen store drawn like the Monthly tab, its year below; 1.13.0: the year month by month, target set against sales reached
            ringOf = cur && cur.monthly && !cur.monthly.empty ? cur.monthly : null;
            ms = cur && cur.months;
            body = cur ? halves((ringOf ? ringHtml(ringOf, ctx) : '<div class="smcd-ts">' + tline(ctx.bucketLabel(d.month, 'month', true), cur.month, ctx) + '</div>')
                    + '<div class="smcd-ts">' + tline(String(d.year), cur.year, ctx) + '</div>'
                    + (cur.month.target || cur.year.target ? '' : '<p class="smcd-state"><a href="' + esc(ctx.urls.settings) + '">' + esc(ctx.t('set_target')) + ' →</a></p>'), ms)
                : empty(ctx);
        } else if (tab === 'annual') {
            ms = null;
            var max = Math.max.apply(null, (d.months || []).map(function (m) { return Math.max(m.target || 0, m.sales || 0); }).concat([1]));
            body = '<p class="smcd-state">' + esc(ctx.t('year_target', d.year, ctx.money(d.sales), ctx.money(d.target)))
                + (d.pct === null ? '' : ' · <b>' + esc(Math.round(d.pct) + '%') + '</b>') + '</p>'
                + table([{h: ctx.t('month')}, {h: ctx.t('target'), r: 1}, {h: ctx.t('achieved'), r: 1}, {h: '%', r: 1}], (d.months || []).map(function (m, i) {
                    var pct = m.pct === null ? '—' : '<span class="' + (m.pct >= 100 ? 'smcd-up' : '') + '">' + esc(Math.round(m.pct) + '%') + '</span>';
                    return [esc(ctx.bucketLabel(m.month, 'month')), m.target === null ? '<small>' + esc(ctx.t('no_month_target')) + '</small>' : esc(ctx.money(m.target)),
                        m.sales === null ? '—' : bar(m.sales, max, i) + '<b>' + esc(ctx.money(m.sales)) + '</b>'
                            + (m.forecast !== null && m.forecast !== undefined ? '<br><small>' + esc(ctx.t('forecast_n', ctx.money(m.forecast))) + '</small>' : ''),
                        pct];
                }));
        } else {
            // 1.15.0: the year line of the ring's scope, summed from its months (like By store: the targets set, the sales so far)
            var yr = null;
            (ms || []).forEach(function (m) {
                yr = yr || {target: null, sales: 0};
                if (m.target !== null) { yr.target = (yr.target || 0) + m.target; }
                yr.sales += m.sales || 0;
            });
            if (yr) { yr.pct = yr.target ? yr.sales / yr.target * 100 : null; }
            body = halves(ringHtml(d, ctx) + (yr ? '<div class="smcd-ts">' + tline(String(d.month).slice(0, 4), yr, ctx) + '</div>' : ''), ms);
        }
        // 1.13.0: recalculates today's statistics and draws the card again, like the Now card's button
        tabbed(sec, 'target', Object.assign({}, d, {tab: tab}), ctx, body, '<span class="smcd-hx">' + picker
            + '<button type="button" class="smcd-refresh" data-role="trefresh" title="' + esc(ctx.t('refresh')) + '" aria-label="' + esc(ctx.t('refresh')) + '"><i class="ri-refresh-line"></i></button></span>');
        sec.querySelector('[data-role=trefresh]').addEventListener('click', function () { ctx.reload('target', {fresh: 1}); });
        var pick = function (id) { ctx.savePref({target_store: +id}); R.target(sec, d, ctx); };
        ctx.tabs(sec.querySelector('[data-role=tstore]'), pick);
        var tsel = sec.querySelector('[data-role=tstore-select]');
        if (tsel) { tsel.addEventListener('change', function () { pick(tsel.value); }); }
        var tvs = sec.querySelector('[data-role=tvs]');
        if (tvs) {
            // 1.15.0: drawn at the measured size of its box (charts.fit), again on every resize
            charts.fit(tvs, ctx.calm, function (z) {
                charts.versus(tvs, ctx.root, Object.assign({
                    buckets: ms.map(function (m) { return m.month; }), target: ms.map(function (m) { return m.target; }), actual: ms.map(function (m) { return m.sales; }),
                    label: function (m, long) { return long ? ctx.bucketLabel(m, 'month', true) : ctx.monthShort(m); }, fmt: ctx.money, ax: ctx.compact,
                    tLabel: ctx.t('target'), aLabel: ctx.t('achieved')
                }, z));
            });
        }
        var ring = sec.querySelector('[data-role=ring]'), g = ringOf;
        if (ring && g) {
            charts.ring(ring, ctx.root, {
                value: g.pct === null ? 0 : g.pct / 100, projection: g.target ? g.forecast / g.target : 0, calm: ctx.calm,
                center: g.pct === null ? '—' : Math.round(g.pct) + '%', sub: ctx.t('days_left', g.days_in_month - g.days_elapsed)
            });
        }
    };

    R.insights = function (sec, d, ctx) {
        var items = d.items || [];
        sec.innerHTML = head(ctx, 'insights', '<span class="smcd-badge">' + esc(ctx.t('auto')) + '</span>')
            + (items.length ? items.map(function (it) {
                var p = it.params || {}, text;
                switch (it.type) {
                case 'stuck_orders': text = ctx.th('i_stuck_orders', '<b>' + esc(p.count) + '</b>', esc(p.label), esc(p.days)); break;
                case 'zero_results': text = ctx.th('i_zero_results', '<b>' + esc(p.count) + '</b>', '<b>' + (p.terms || []).map(esc).join(', ') + '</b>'); break;
                case 'stock_runs_out': text = ctx.th('i_stock_runs_out', (p.products || []).map(function (x) { return '<b>' + esc(x.name) + '</b> (~' + esc(Math.round(x.days)) + ')'; }).join(', ')); break;
                case 'product_spike': text = ctx.th('i_product_spike', '<b>' + esc(p.name) + '</b>', esc(p.units), esc(Math.round(p.pct))); break;
                case 'abandoned_carts': text = ctx.th('i_abandoned_carts', '<b>' + esc(p.count) + '</b>', esc(p.store_code), esc(ctx.money(p.value))); break;
                default: return '';
                }
                var sev = SEV[it.severity] || SEV.info;
                return '<div class="smcd-ins" style="--c:' + sev[0] + '"><div class="ic"><i class="' + (INS_ICON[it.type] || sev[1]) + '"></i></div><div>'
                    + text + (it.url ? '<br><a href="' + esc(it.url) + '">' + esc(ctx.t('i_open')) + ' →</a>' : '') + '</div></div>';
            }).join('') : '<p class="smcd-state">' + esc(ctx.t('no_insights')) + '</p>');
    };

    R.kpis = function (sec, d, ctx) {
        var k = function (key, o, fmt) {
            var up = o.delta_pct !== null && o.delta_pct >= 0;
            return '<div class="smcd-kpi"><div class="l">' + esc(ctx.t(key)) + '</div><div class="v num" data-k="' + key + '"></div>'
                + (o.delta_pct === null ? '' : '<div class="d ' + (up ? 'smcd-up' : 'smcd-down') + '">' + (up ? '▲ ' : '▼ ') + esc(ctx.pct(Math.abs(o.delta_pct))) + '</div>') + '</div>';
        };
        sec.innerHTML = '<div class="smcd-kpiwrap">' + k('orders', d.orders) + k('aov', d.aov) + '</div>';
        sec.querySelector('[data-k=orders]').appendChild(countable(d.orders.value, ctx.int));
        sec.querySelector('[data-k=aov]').appendChild(countable(d.aov.value, ctx.money));
        count(sec, ctx.calm);
    };

    R.flow = function (sec, d, ctx) {
        var st = d.statuses || [];
        var lt = d.lead_time || {}, lead = lt.to_delivered_days !== null && lt.to_delivered_days !== undefined
            ? [ctx.t('lead_delivered'), lt.to_delivered_days] : [ctx.t('lead_shipment'), lt.to_shipment_days];
        sec.innerHTML = head(ctx, 'flow')
            + '<div class="smcd-pipe" data-role="pipe"><svg class="line" data-role="line"></svg>' + st.map(function (s, i) {
                var warn = s.stuck > 0;
                return '<a class="smcd-node' + (warn ? ' warn' : '') + '" href="' + esc(s.url) + '"><div class="o"><i class="' + FLOW_ICONS[i % FLOW_ICONS.length] + '"></i></div>'
                    + '<div class="n num">' + esc(ctx.int(s.count)) + '</div><div class="lb">' + esc(s.label) + '</div><div class="ag">'
                    + esc(warn ? ctx.t('stuck_count', ctx.int(s.stuck), s.stuck_after_days) : (s.oldest_days !== null ? ctx.t('oldest', ctx.num1(s.oldest_days)) : '—'))
                    + '</div></a>';
            }).join('') + '</div>'
            + '<div class="smcd-leadt"><span>' + esc(lead[0]) + '</span><b class="num">' + esc(lead[1] === null || lead[1] === undefined ? '—' : ctx.t('days_n', ctx.num1(lead[1]))) + '</b>'
            + (d.slowest ? '<span style="margin-left:auto">' + esc(ctx.t('slowest', ctx.statusLabel(d.slowest.status, st), ctx.num1(d.slowest.days))) + '</span>' : '') + '</div>';
        var pipe = sec.querySelector('[data-role=pipe]'), nodes = pipe.querySelectorAll('.smcd-node');
        if (nodes.length > 1) {
            var first = nodes[0], last = nodes[nodes.length - 1], line = sec.querySelector('[data-role=line]');
            var x0 = first.offsetLeft + first.offsetWidth / 2, x1 = last.offsetLeft + last.offsetWidth / 2;
            line.setAttribute('width', pipe.scrollWidth);
            line.setAttribute('viewBox', '0 0 ' + pipe.scrollWidth + ' 20');
            charts.flowLine(line, ctx.root, x0, x1, ctx.calm);
        }
    };

    R.map = function (sec, d, ctx) {
        var top = (d.countries || []).slice().sort(function (a, b) { return b.sales - a.sales; }).slice(0, 10);
        sec.innerHTML = head(ctx, 'map', '<small>' + esc(ctx.periodShort()) + '</small>') + '<div class="smcd-cbox"' + (d.viewport ? ' style="--map-ar:' + charts.mapRatio(d.viewport).toFixed(4) + '"' : '') + '><svg data-role="map"></svg></div>'
            + '<div class="smcd-mrow">' + top.map(function (c) {
                return '<div>' + flag(c.iso2, ctx) + esc(c.name) + '<b class="num">' + esc(ctx.compact(c.sales)) + '</b></div>';
            }).join('') + (d.unknown && d.unknown.orders ? '<div>' + esc(ctx.t('unknown_country')) + '<b class="num">' + esc(ctx.compact(d.unknown.sales)) + '</b></div>' : '')
            + '</div>' + warnings(d.warnings, ctx);
        var svg = sec.querySelector('[data-role=map]');
        // the hubs' pulse is ambient, not an entrance: it follows ctx.calm, not fit's "redraws are calm"
        charts.fit(svg, ctx.calm, function (z) {
            charts.map(svg, ctx.root, {
                countries: d.countries || [], viewport: d.viewport, calm: ctx.calm, dotsUrl: ctx.urls.dots, W: z.W, H: z.H,
                fmtSales: ctx.money, ordersLabel: function (n) { return ctx.t('orders_n', ctx.int(n)); }
            });
        });
    };

    function table(cols, rows) {
        return '<table class="smcd-tbl"><thead><tr>' + cols.map(function (c) {
            return '<th' + (c.r ? ' class="r"' : '') + '>' + esc(c.h) + '</th>';
        }).join('') + '</tr></thead><tbody>' + trs(cols, rows) + '</tbody></table>';
    }

    /** A row is a list of cell HTML strings, or a ready `<tr>` string (a separator) taken as is.
     *  The fade-in stagger stops at row 20, so a long table (a year of days) shows at once. */
    function trs(cols, rows) {
        return rows.map(function (r, i) {
            return typeof r === 'string' ? r : '<tr style="--r:' + Math.min(i, 20) + '">' + r.map(function (cell, j) {
                return '<td' + (cols[j].r ? ' class="r num"' : '') + '>' + cell + '</td>';
            }).join('') + '</tr>';
        }).join('');
    }

    function bar(v, max, i) {
        return '<span class="smcd-mbar" style="width:' + Math.max(4, Math.round(70 * v / (max || 1))) + 'px;animation-delay:' + (Math.min(i, 20) * 40 + 150) + 'ms"></span>';
    }

    /** Column chart under a list, one bar per row in the list's order; the bar label is a short name, the tooltip the full one. */
    function listChart(host, ctx, names, values, label, fmt, ax) {
        var svg = host && host.querySelector('[data-role=lchart]');
        if (!svg || !values.length) { return; }
        charts.fit(svg, ctx.calm, function (z) {
            var W = Math.max(320, z.W || 700);
            // as many characters as fit under one bar (about 6.5 px each at 11 px), so neighbouring labels never overlap
            var fit = Math.max(3, Math.floor((W - 56) / values.length / 6.5) - 1);
            var short = function (v) { v = String(v || ''); return v.length > fit ? v.slice(0, fit - 1) + '…' : v; };
            charts.stacked(svg, ctx.root, {buckets: names.map(function (n, i) { return String(i); }), calm: z.calm, fmt: fmt, ax: ax || fmt,
                W: W, H: z.H || 170,
                label: function (i) { return short(names[+i]); }, series: [{label: label, values: values}]});
        });
    }
    var LCHART = '<div class="smcd-cbox smcd-lchart"><svg data-role="lchart"></svg></div>';

    R.orders = function (pane, d, ctx) {
        var rows = (d.orders || []).map(function (o, i) {
            return ['<span class="smcd-av" style="background:' + AV[i % 7] + '">' + esc(initials(o.customer)) + '</span>' + esc(o.customer),
                '<a href="' + esc(o.url) + '">#' + esc(o.increment_id) + '</a><br><small>' + esc(ctx.ago(o.created_at)) + ' · ' + esc(o.store_code) + '</small>',
                esc(o.items),
                '<span class="smcd-chip" style="--c:' + ctx.statusColor(o.status) + '">' + esc(o.status_label) + '</span>',
                '<b>' + esc(ctx.money(o.grand_total, o.currency || d.currency)) + '</b>'];
        });
        pane.innerHTML = rows.length ? table([{h: ctx.t('customer')}, {h: ctx.t('order')}, {h: ctx.t('items')}, {h: ctx.t('status')}, {h: ctx.t('total'), r: 1}], rows) + LCHART
            : '<p class="smcd-state">' + esc(ctx.t('no_data')) + '</p>';
        var os = d.orders || [];
        listChart(pane, ctx, os.map(function (o) { return o.customer; }), os.map(function (o) { return +o.base_total_converted || 0; }), ctx.t('total'), ctx.money, ctx.compact);
    };

    /** Product name linking to its page on the shop, SKU below, and an icon on the right to its edit page in the admin (1.8.0). */
    function prodCell(r, ctx) {
        var name = esc(r.name || r.sku);
        return '<span class="smcd-pn"><span>' + (r.url ? '<a href="' + esc(r.url) + '" target="_blank" rel="noopener" title="' + esc(ctx.t('open_on_site')) + '">' + name + '</a>' : name)
            + '<br><small>' + esc(r.sku) + '</small></span>' + (r.admin_url ? '<a class="smcd-ico" href="' + esc(r.admin_url) + '" title="' + esc(ctx.t('edit_in_admin'))
            + '" aria-label="' + esc(ctx.t('edit_in_admin')) + '"><i class="ri-edit-line"></i></a>' : '') + '</span>';
    }

    R.products = function (pane, d, ctx) {
        if (d.tab === 'categories') {
            var cr = d.rows || [], cmax = Math.max.apply(null, cr.map(function (r) { return r.value; }).concat([1]));
            pane.innerHTML = cr.length ? table([{h: ctx.t('category')}, {h: ctx.t('quantity'), r: 1}, {h: ctx.t('value'), r: 1}], cr.map(function (r, i) {
                return [esc(r.name), esc(ctx.int(r.qty)), bar(r.value, cmax, i) + '<b>' + esc(ctx.money(r.value)) + '</b>'];
            })) + '<p class="smcd-warn" style="color:var(--ink3)">' + esc(ctx.t('multi_category')) + '</p>' + LCHART + warnings(d.warnings, ctx) : empty(ctx);
            listChart(pane, ctx, cr.map(function (r) { return r.name; }), cr.map(function (r) { return +r.value || 0; }), ctx.t('value'), ctx.money, ctx.compact);
            return;
        }
        if (d.tab === 'no_sales') {
            var it = d.items || [];
            pane.innerHTML = '<p class="smcd-state">' + esc(ctx.t('no_sales_count', ctx.int(d.count), d.days)) + '</p>' + (it.length ? table(
                [{h: ctx.t('product')}, {h: ctx.t('qty'), r: 1}, {h: ctx.t('last_sale'), r: 1}], it.map(function (r) {
                    return [prodCell(r, ctx), esc(ctx.num(r.qty)), r.last_sold_at ? esc(ctx.dateShort(r.last_sold_at)) + '<br><small>' + esc(ctx.t('days_n', ctx.int(r.days))) + '</small>'
                        : '<small>' + esc(ctx.t('never_sold')) + '</small>'];
                })) + LCHART : '');
            listChart(pane, ctx, it.map(function (r) { return r.name; }), it.map(function (r) { return +r.days || 0; }), ctx.t('days_no_sale'), function (v) { return ctx.t('days_n', ctx.int(v)); }, ctx.int);
            return;
        }
        if (d.empty === 'no_view_events') {
            pane.innerHTML = '<p class="smcd-state">' + esc(ctx.t('no_view_events')) + '</p>';
            return;
        }
        var rows = d.rows || [];
        if (!rows.length) { pane.innerHTML = '<p class="smcd-state">' + esc(ctx.t('no_data')) + '</p>'; return; }
        if (d.tab === 'viewed') {
            var mv = Math.max.apply(null, rows.map(function (r) { return r.views; }));
            pane.innerHTML = table([{h: ctx.t('product')}, {h: ctx.t('price'), r: 1}, {h: ctx.t('views')}, {h: ctx.t('conversion'), r: 1}], rows.map(function (r, i) {
                return [prodCell(r, ctx), r.price === null || r.price === undefined ? '—' : esc(ctx.money(r.price)), bar(r.views, mv, i) + esc(ctx.int(r.views)), esc(ctx.pct((r.conversion || 0) * 100))];
            })) + LCHART;
            listChart(pane, ctx, rows.map(function (r) { return r.name; }), rows.map(function (r) { return (r.conversion || 0) * 100; }), ctx.t('conversion'), ctx.pct);
            return;
        }
        var max = Math.max.apply(null, rows.map(function (r) { return r.value; }));
        pane.innerHTML = table([{h: ctx.t('product')}, {h: ctx.t('price'), r: 1}, {h: ctx.t('quantity'), r: 1}, {h: ctx.t('value'), r: 1}], rows.map(function (r, i) {
            return [prodCell(r, ctx), esc(ctx.money(r.price)), esc(ctx.int(r.qty)), bar(r.value, max, i) + '<b>' + esc(ctx.money(r.value)) + '</b>'];
        })) + LCHART;
        listChart(pane, ctx, rows.map(function (r) { return r.name; }), rows.map(function (r) { return +r.value || 0; }), ctx.t('value'), ctx.money, ctx.compact);
    };

    R.customers = function (pane, d, ctx) {
        var rows = d.rows || [];
        if (!rows.length) { pane.innerHTML = '<p class="smcd-state">' + esc(ctx.t('no_data')) + '</p>'; return; }
        var max = Math.max.apply(null, rows.map(function (r) { return r.total; }));
        pane.innerHTML = table([{h: ctx.t('customer')}, {h: ctx.t('orders'), r: 1}, {h: ctx.t('aov'), r: 1}, {h: ctx.t('total'), r: 1}], rows.map(function (r, i) {
            return ['<span class="smcd-av" style="background:' + AV[(i + 2) % 7] + '">' + esc(initials(r.name)) + '</span>' + esc(r.name)
                + (d.tab === 'new' ? '<br><small>' + esc(ctx.ago(r.created_at)) + '</small>' : ''),
                esc(ctx.int(r.orders)), esc(ctx.money(r.aov)), bar(r.total, max, i) + '<b>' + esc(ctx.money(r.total)) + '</b>'];
        })) + LCHART;
        listChart(pane, ctx, rows.map(function (r) { return r.name; }), rows.map(function (r) { return +r.total || 0; }), ctx.t('total'), ctx.money, ctx.compact);
    };

    R.search = function (pane, d, ctx) {
        var list = function (rows, title, key) {
            var max = Math.max.apply(null, rows.map(function (r) { return r[key]; }).concat([1]));
            return table([{h: title}, {h: ctx.t('results'), r: 1}, {h: ctx.t('uses'), r: 1}], rows.map(function (r, i) {
                return [esc(r.query_text) + ' <small>' + esc(r.store_code) + '</small>',
                    r.num_results ? esc(ctx.int(r.num_results)) : '<span class="smcd-chip" style="--c:var(--bad)">0</span>',
                    (key === 'popularity' ? bar(r.popularity, max, i) : '') + esc(ctx.int(r.popularity))];
            }));
        };
        pane.innerHTML = '<div class="smcd-two"><div>' + list(d.recent || [], ctx.t('recent_terms'), 'num_results')
            + '</div><div>' + list(d.top || [], ctx.t('top_terms'), 'popularity') + '</div></div>'
            + '<div class="smcd-lcharts"><div data-role="sa"><h4 class="smcd-sub">' + esc(ctx.t('recent_terms')) + ' · ' + esc(ctx.t('results')) + '</h4>' + LCHART + '</div>'
            + '<div data-role="sb"><h4 class="smcd-sub">' + esc(ctx.t('top_terms')) + ' · ' + esc(ctx.t('results')) + '</h4>' + LCHART + '</div></div>';
        [['sa', d.recent || []], ['sb', d.top || []]].forEach(function (x) {
            listChart(pane.querySelector('[data-role=' + x[0] + ']'), ctx, x[1].map(function (r) { return r.query_text; }), x[1].map(function (r) { return +r.num_results || 0; }), ctx.t('results'), ctx.int);
        });
    };

    R.stock = function (sec, d, ctx) {
        var items = d.items || [];
        sec.innerHTML = head(ctx, 'stock', '<small>' + esc(ctx.t('stock_count', ctx.int(d.count), ctx.int(d.low_qty))) + '</small>')
            + (d.at_zero_visible ? '<p class="smcd-warn">' + esc(ctx.t('at_zero_visible', ctx.int(d.at_zero_visible))) + '</p>' : '')
            + '<div style="margin-top:6px">' + items.map(function (it, i) {
                var low = it.qty <= Math.max(1, d.low_qty / 3), color = low ? 'var(--bad)' : 'var(--warn)';
                var w = Math.max(6, Math.min(100, (Math.max(0, it.qty) / (d.low_qty || 1)) * 100));
                return '<div class="smcd-sk"><a href="' + esc(it.url) + '" title="' + esc(it.sku) + '">' + esc(it.name) + '</a>'
                    + (it.visible_at_zero ? '<span class="z">' + esc(ctx.t('visible_zero')) + '</span>' : '')
                    + '<span class="bar"><i style="width:' + w + '%;background:' + color + ';animation-delay:' + (i * 50) + 'ms"></i></span>'
                    + '<span class="q num" style="color:' + color + '">' + esc(ctx.num(it.qty)) + '</span>'
                    + (it.reserved ? '<small class="smcd-skd">' + esc(ctx.t('stock_detail', ctx.num(it.source), ctx.num(-it.reserved))) + '</small>' : '') + '</div>';
            }).join('') + '</div>' + (items.length ? '' : '<p class="smcd-state">' + esc(ctx.t('no_data')) + '</p>')
            + (items.some(function (it) { return it.qty < 0; }) ? '<p class="smcd-warn" style="color:var(--ink3)">' + esc(ctx.t('stock_negative')) + '</p>' : '');
    };

    R.hours = function (sec, d, ctx) {
        var m = d.matrix || [], max = Math.max.apply(null, [].concat.apply([1], m));
        var html = '<span class="lab"></span>';
        for (var h = 0; h < 24; h++) { html += '<span class="lab" style="text-align:center">' + (h % 6 ? '' : h) + '</span>'; }
        m.forEach(function (row, wd) {
            html += '<span class="lab">' + esc(ctx.weekday(wd, true)) + '</span>';
            row.forEach(function (v, hr) {
                var k = v / max;
                html += '<span style="background:color-mix(in srgb,var(--a1) ' + Math.round(8 + k * 92) + '%,var(--track))" data-t="'
                    + esc(ctx.weekday(wd) + ' ' + hr + ':00 · ' + ctx.t('orders_n', v)) + '"></span>';
            });
        });
        var p = d.peak, q = d.quiet, s = d.suggestion;
        sec.innerHTML = head(ctx, 'hours', '<small>' + esc(ctx.t('days_n', 90)) + ' · ' + esc(ctx.int(d.total)) + '</small>') + '<div class="smcd-hm">' + html + '</div>'
            + '<div class="smcd-leadt">' + (p ? '<b>' + esc(ctx.t('peak', ctx.weekday(p.weekday), p.hour)) + '</b>' : '')
            + (q ? '<span>· ' + esc(ctx.t('quiet', ctx.weekday(q.weekday), q.hour)) + '</span>' : '')
            + (s ? '<span style="margin-left:auto">' + esc(ctx.t('suggestion', ctx.weekday(s.weekday), s.hour)) + '</span>' : '') + '</div>';
        sec.querySelectorAll('.smcd-hm [data-t]').forEach(function (c) {
            c.addEventListener('mousemove', function (e) { charts.showTip(e, esc(c.getAttribute('data-t'))); });
            c.addEventListener('mouseleave', charts.hideTip);
        });
    };

    var EV_COLOR = {order: 'var(--good)', customer: 'var(--a1)', failed_payment: 'var(--bad)', abandoned_cart: 'var(--warn)', review: 'var(--a2)'};

    function evText(ev, ctx) {
        var p = ev.params || {};
        switch (ev.type) {
        case 'order': return ctx.t('e_order', '#' + p.increment_id, ctx.money(p.total, p.currency));
        case 'customer': return ctx.t('e_customer', p.name);
        case 'failed_payment': return ctx.t('e_failed_payment', '#' + p.increment_id, ctx.money(p.total, p.currency));
        case 'abandoned_cart': return ctx.t('e_abandoned_cart', p.count, ctx.money(p.value));
        case 'review': return ctx.t('e_review', p.product, p.status);
        default: return ev.type;
        }
    }

    function evHtml(ev, ctx) {
        var c = EV_COLOR[ev.type] || 'var(--a1)';
        var text = esc(evText(ev, ctx));
        // 1.9.0: a review opens the review pop-up when the user may edit reviews
        var body = ev.url ? '<a href="' + esc(ev.url) + '">' + text + '</a>'
            : ev.type === 'review' && ctx.urls.review_load && ev.id ? '<button type="button" class="smcd-link" data-review="' + (+ev.id) + '" title="' + esc(ctx.t('edit_review')) + '">' + text + '</button>' : text;
        return '<div class="smcd-ev" role="listitem" data-key="' + esc(ev.type + '|' + ev.id) + '"><i class="dt" style="background:' + c + ';color:' + c + '"></i><div>' + body
            + '<small>' + esc(ctx.ago(ev.at)) + (ev.params && ev.params.store_code ? ' · ' + esc(ev.params.store_code) : '') + '</small></div></div>';
    }

    // ---------- Now card list (1.9.0): every event of the last 24 h, paged, filtered and sorted per user ----------
    var EV_TYPES = ['order', 'failed_payment', 'customer', 'abandoned_cart', 'review'];
    var POLL_MAX = 20; // the server's MAX_EVENTS for a poll: a full answer may hide more, so the list reloads instead
    // what is on screen: a re-render (theme, resize) draws it again, not the stale first answer
    var L = {of: null, events: [], more: false, totals: {}, fresh: 0, bar: '', busy: false};

    function liveCap(ctx) { return +ctx.pref('live_max') || 1000; }
    function liveType(ctx) { return ctx.pref('live_type') || 'all'; }
    function liveTotal(ctx) {
        var ty = liveType(ctx);
        return ty === 'all' ? EV_TYPES.reduce(function (a, k) { return a + (L.totals[k] || 0); }, 0) : (L.totals[ty] || 0);
    }

    function chipsHtml(ctx) {
        var cur = liveType(ctx);
        return [['all', ctx.t('all'), EV_TYPES.reduce(function (a, k) { return a + (L.totals[k] || 0); }, 0)]].concat(EV_TYPES.map(function (k) {
            return [k, ctx.t('lf_' + k), L.totals[k] || 0];
        })).map(function (c) {
            var on = c[0] === cur, zero = !c[2] && !on;
            return '<button type="button" class="smcd-lchip' + (on ? ' on' : '') + '" data-ltype="' + c[0] + '" aria-pressed="' + on + '"' + (zero ? ' disabled' : '')
                + ' style="--c:' + (EV_COLOR[c[0]] || 'var(--a1)') + '">' + esc(c[1]) + ' <b class="num">' + esc(ctx.int(c[2])) + '</b></button>';
        }).join('');
    }

    function footHtml(ctx) {
        var n = L.events.length, total = Math.min(liveTotal(ctx), liveCap(ctx));
        return (L.fresh ? '<button type="button" class="smcd-lnew" data-role="lnew">' + esc(ctx.t('n_new', ctx.int(L.fresh))) + '</button>' : '')
            + (n ? '<small>' + esc(ctx.t('n_of_m', ctx.int(n), ctx.int(Math.max(n, total)))) + '</small>' : '')
            + (L.more && n < liveCap(ctx) ? '<button type="button" class="smcd-btn smcd-lmore" data-role="lmore">' + esc(ctx.t('load_more')) + '</button>' : '');
    }

    /**
     * 1.15.0: height of the first n rows of a list, from the top of the rows' offset parent: measured up to the last
     * rendered row, then that row's height for each missing one (+1 px for rounding); 0 without rows.
     */
    function rowsHeight(rows, n) {
        var k = Math.min(n, rows.length) - 1, last = rows[k];
        return last ? last.offsetTop + (n - k) * last.offsetHeight + 1 : 0;
    }

    /** 1.15.0: the list fills the card (CSS) and scrolls beyond it; "visible rows" (at most 20, at most the maximum) is only its minimum height. */
    function liveHeight(sec, ctx) {
        var feed = sec.querySelector('[data-role=feed]');
        if (!feed) { return; }
        var h = rowsHeight(feed.children, Math.min(+ctx.pref('live_rows') || 8, 20, liveCap(ctx)));
        feed.style.minHeight = h ? h + 'px' : '';
    }

    /** Chips, footer, empty note and height after the list changed. */
    function livePaint(sec, ctx) {
        sec.querySelector('[data-role=lchips]').innerHTML = chipsHtml(ctx);
        sec.querySelector('[data-role=lfoot]').innerHTML = footHtml(ctx);
        sec.querySelector('[data-role=empty]').hidden = L.events.length > 0;
        liveHeight(sec, ctx);
    }

    function liveMore(sec, ctx) {
        var last = L.events[L.events.length - 1];
        if (L.busy || !last) { return; }
        L.busy = true;
        var btn = sec.querySelector('[data-role=lmore]');
        if (btn) { btn.disabled = true; }
        ctx.liveFeed({before: last.key, loaded: L.events.length}).then(function (j) {
            L.busy = false;
            if (!j.ok) { livePaint(sec, ctx); return; }
            var have = {};
            L.events.forEach(function (e) { have[e.type + '|' + e.id] = 1; });
            var add = (j.data.events || []).filter(function (e) { return !have[e.type + '|' + e.id]; });
            L.events = L.events.concat(add);
            L.more = !!j.data.has_more;
            L.totals = j.data.totals || L.totals;
            sec.querySelector('[data-role=feed]').insertAdjacentHTML('beforeend', add.map(function (ev) { return evHtml(ev, ctx); }).join(''));
            livePaint(sec, ctx);
            (sec.querySelector('[data-role=lmore]') || sec.querySelector('[data-role=feed]')).focus();
        }).catch(function () { L.busy = false; livePaint(sec, ctx); });
    }

    /** New events from a poll: counted, and put on top when the list shows the newest first and they match the filter. */
    function livePoll(sec, d, ctx) {
        var have = {}, ty = liveType(ctx), top = [], newest = ctx.pref('live_sort') !== 'oldest';
        if ((d.events || []).length >= POLL_MAX) { ctx.reload('live'); return; }
        L.events.forEach(function (e) { have[e.type + '|' + e.id] = 1; });
        (d.events || []).forEach(function (ev) {
            if (have[ev.type + '|' + ev.id]) { return; }
            L.totals[ev.type] = (L.totals[ev.type] || 0) + 1;
            if (ty !== 'all' && ev.type !== ty) { return; }
            if (newest) { top.push(ev); } else { L.fresh++; }
        });
        if (top.length) {
            var feed = sec.querySelector('[data-role=feed]'), cap = liveCap(ctx);
            L.events = top.concat(L.events);
            feed.insertAdjacentHTML('afterbegin', top.map(function (ev) { return evHtml(ev, ctx); }).join(''));
            // never more than the maximum: the oldest go, and can be loaded again only if the maximum allows it
            if (L.events.length > cap) {
                L.events = L.events.slice(0, cap);
                L.more = true;
                while (feed.children.length > cap) { feed.lastElementChild.remove(); }
            }
        }
        livePaint(sec, ctx);
    }

    /** First call renders everything; later polls only add new events and refresh the counters. */
    R.live = function (sec, d, ctx, poll) {
        var by = (d.countries_now || []).map(function (c) { return c.name + ': ' + ctx.int(c.users); }).join('\n');
        var ga = d.visitors_now !== undefined && d.visitors_now !== null ? '<div' + (by ? ' title="' + esc(by) + '"' : '') + '>' + esc(ctx.t('visitors_now')) + '<b class="num">' + esc(ctx.int(d.visitors_now)) + '</b></div>' : '';
        var gp = (d.pages_now || []).length ? '<div class="smcd-pagesnow"><small>' + esc(ctx.t('pages_now')) + '</small>' + d.pages_now.map(function (p) {
            return '<div><span>' + (p.url ? '<a href="' + esc(p.url) + '" target="_blank" rel="noopener">' + esc(p.page) + '</a>' : esc(p.page)) + '</span><b class="num">' + esc(ctx.int(p.users)) + '</b></div>';
        }).join('') + '</div>' : '';
        var bar = '<div class="smcd-livebar">' + ga + '<div>' + esc(ctx.t('logged_in')) + '<b class="num">' + esc(ctx.int(d.logged_in_now)) + '</b></div>'
            + (ctx.urls.carts
                ? '<div><button type="button" class="smcd-lcarts" data-role="carts" title="' + esc(ctx.t('open_carts')) + '">' + esc(ctx.t('active_carts'))
                    + ' <i class="ri-arrow-right-up-line" aria-hidden="true"></i><b class="num">' + esc(ctx.int(d.active_carts.count)) + '</b><small>' + esc(ctx.money(d.active_carts.value)) + '</small></button></div>'
                : '<div>' + esc(ctx.t('active_carts')) + '<b class="num">' + esc(ctx.int(d.active_carts.count)) + '</b><small>' + esc(ctx.money(d.active_carts.value)) + '</small></div>')
            + '<div>' + esc(ctx.t('orders_today')) + '<b class="num">' + esc(ctx.int(d.orders_today.count)) + '</b><small>' + esc(ctx.money(d.orders_today.sales)) + '</small></div>'
            // 1.15.0: new customers to help (the key comes only with ::card_alerts); opens To do › Customers to help
            + (typeof d.alerts === 'number' && d.alerts > 0 ? '<div><button type="button" class="smcd-lcarts" data-role="alerts">' + esc(ctx.t('tb_alerts'))
                + ' <i class="ri-arrow-right-down-line" aria-hidden="true"></i><b class="num smcd-albadge">' + esc(ctx.int(d.alerts)) + '</b></button></div>' : '')
            + '</div>' + gp;
        if (!sec.smcdCarts) {
            // one listener for the life of the card: the counters and the list are redrawn often
            sec.smcdCarts = true;
            sec.addEventListener('click', function (e) {
                var b = e.target.closest('button');
                if (!b || !sec.contains(b)) { return; }
                var role = b.getAttribute('data-role');
                if (role === 'carts') { popups.carts(ctx, b); }
                if (role === 'alerts') {
                    ctx.setTab('todo', 'alerts');
                    ctx.reload('todo');
                    var todo = ctx.root.querySelector('[data-card="todo"]');
                    if (todo) { todo.scrollIntoView({behavior: ctx.calm ? 'auto' : 'smooth', block: 'start'}); }
                }
                if (role === 'lmore') { liveMore(sec, ctx); }
                if (role === 'lnew') { ctx.reload('live'); }
                if (b.hasAttribute('data-ltype') && b.getAttribute('data-ltype') !== liveType(ctx)) { ctx.savePref({live_type: b.getAttribute('data-ltype')}); ctx.reload('live'); }
                if (b.hasAttribute('data-review')) {
                    var id = b.getAttribute('data-review');
                    popups.review(ctx, +id, function () {
                        return sec.querySelector('[data-review="' + id + '"]') || sec.querySelector('[data-role=feed]');
                    }, function () { ctx.reload('live'); });
                }
            });
        }
        if (poll && sec.querySelector('[data-role=feed]')) {
            L.bar = bar;
            sec.querySelector('[data-role=bar]').innerHTML = bar;
            livePoll(sec, d, ctx);
            return;
        }
        // a re-render of the same answer (theme, resize) keeps the list's scroll position and focus
        var old = sec.querySelector('[data-role=feed]'), keep = L.of === d && old ? {top: old.scrollTop, focus: document.activeElement === old} : null;
        if (L.of !== d) {
            L = {of: d, events: (d.events || []).slice(), more: !!d.has_more, totals: Object.assign({}, d.totals || {}), fresh: 0, bar: bar, busy: false};
        }
        var sort = ctx.pref('live_sort') === 'oldest' ? 'oldest' : 'newest';
        sec.innerHTML = head(ctx, 'live', '<span class="smcd-hx"><span class="smcd-livedot"><i></i>' + esc(ctx.t('live')) + '</span>'
            + '<button type="button" class="smcd-refresh" data-role="refresh" title="' + esc(ctx.t('refresh')) + '" aria-label="' + esc(ctx.t('refresh')) + '"><i class="ri-refresh-line"></i></button></span>')
            + '<div data-role="bar">' + L.bar + '</div>'
            + '<div class="smcd-ltools"><div class="smcd-lchips" data-role="lchips" role="group" aria-label="' + esc(ctx.t('ev_types')) + '"></div>'
            + '<span class="smcd-mtabs" data-role="lsort" role="group" aria-label="' + esc(ctx.t('sort_by')) + '"><i class="smcd-pill"></i>' + ['newest', 'oldest'].map(function (k) {
                return '<button type="button" data-tab="' + k + '"' + (k === sort ? ' class="on"' : '') + '>' + esc(ctx.t(k + '_first')) + '</button>';
            }).join('') + '</span></div>'
            + '<div class="smcd-evlist" data-role="feed" role="list" tabindex="0" aria-label="' + esc(ctx.t('events_24h')) + '">' + L.events.map(function (ev) { return evHtml(ev, ctx); }).join('') + '</div>'
            + '<p class="smcd-state" data-role="empty">' + esc(ctx.t('no_events')) + '</p><div class="smcd-lfoot" data-role="lfoot"></div>';
        livePaint(sec, ctx);
        if (keep) {
            var feed = sec.querySelector('[data-role=feed]');
            feed.scrollTop = keep.top;
            if (keep.focus) { feed.focus({preventScroll: true}); }
        }
        ctx.tabs(sec.querySelector('[data-role=lsort]'), function (k) { ctx.savePref({live_sort: k}); ctx.reload('live'); });
        sec.querySelector('[data-role=refresh]').addEventListener('click', function () { L.of = null; ctx.reload('live'); });
    };

    R.health = function (sec, d, ctx) {
        sec.innerHTML = head(ctx, 'health') + (d.rows || []).map(function (r) {
            var v;
            switch (r.key) {
            case 'cron': v = r.at ? ctx.ago(r.at) : '—'; break;
            case 'indexers': v = r.value ? ctx.t('h_invalid', r.value) : ctx.t('h_ok'); break;
            case 'cache': v = r.value ? ctx.t('h_invalidated', r.value) : ctx.t('h_ok'); break;
            case 'product_feed': v = r.at ? ctx.ago(r.at) : '—'; break;
            case 'cf_cache': case 'cf_5xx': v = ctx.pct(r.value || 0); break;
            default: v = r.value === null || r.value === undefined ? ctx.t('h_ok') : ctx.int(r.value);
            }
            return '<div class="smcd-hc"><span>' + esc(ctx.t('h_' + r.key)) + '</span><span class="smcd-st ' + esc(r.status) + '">' + esc(v) + '</span></div>';
        }).join('');
    };

    // ---------- tabbed cards: money, reviews, audience, todo ----------
    // Funnel bar; the number moves outside bars too short to hold it.
    function fbar(n, first, delay, ctx) {
        var w = Math.max(3, n / first * 100), v = esc(ctx.int(n));
        return '<div class="bx' + (w < 15 ? ' out" data-n="' + v + '"' : '"') + ' style="width:' + w + '%;animation-delay:' + delay + 'ms">' + (w < 15 ? '' : v) + '</div>';
    }

    var TABS = {
        money: ['today', 'coupons', 'refunds', 'payments', 'shipping', 'groups', 'rates'],
        reviews: ['pending', 'scores'],
        audience: ['returning', 'newsletter', 'cities'],
        todo: ['unshipped', 'returns', 'alerts'],
        target: ['monthly', 'annual', 'stores'],
        traffic: ['sources', 'pages', 'funnel', 'devices', 'geo', 'products', 'unassigned'],
        cloudflare: ['cf_traffic', 'security', 'vitals', 'errors', 'urls'],
        gsc: ['pages', 'opportunities', 'queries']
    };

    /** `extra`: controls on the right of the title; Search Console keeps its store choice with the tab ("tab:store"). */
    function tabbed(sec, code, d, ctx, body, extra) {
        var cur = d.tab || TABS[code][0];
        // 1.15.0: To do › Customers to help only for those with ::card_alerts
        sec.innerHTML = head(ctx, code, extra) + '<div class="smcd-tabs" data-role="ctabs"><i class="smcd-ink"></i>' + TABS[code].filter(function (tb) {
            return tb !== 'alerts' || ctx.canViewAlerts;
        }).map(function (tb) {
            return '<button type="button" data-tab="' + tb + '"' + (tb === cur ? ' class="on"' : '') + '>' + esc(ctx.t('tb_' + tb)) + '</button>';
        }).join('') + '</div><div class="smcd-pane">' + body + '</div>' + warnings(d.warnings, ctx);
        ctx.tabs(sec.querySelector('[data-role=ctabs]'), function (tb) { ctx.setTab(code, code === 'gsc' ? tb + ':' + (+d.store || 0) : tb); ctx.reload(code); });
    }

    function stats(cells) {
        return '<div class="smcd-strip smcd-strip-in">' + cells.map(function (c) {
            return '<div><div class="l">' + esc(c[0]) + '</div><div class="v num">' + esc(c[1]) + '</div>' + (c[2] ? '<small>' + esc(c[2]) + '</small>' : '') + '</div>';
        }).join('') + '</div>';
    }

    function empty(ctx, key) { return '<p class="smcd-state">' + esc(ctx.t(key || 'no_data')) + '</p>'; }

    // ---------- Money > Today (1.10.0): today's sold items, paged like the Now list with the same per-user settings ----------
    // what is on screen, so a re-render (theme, resize) draws the loaded rows again, not only the first page
    var T = {of: null, rows: [], more: false, busy: false};

    function todayCols(ctx) {
        return [{h: ctx.t('country')}, {h: ctx.t('buyer')}, {h: ctx.t('group')}, {h: ctx.t('product')}, {h: ctx.t('qty'), r: 1}, {h: ctx.t('amount'), r: 1}];
    }
    function qty(v, ctx) { return v % 1 ? ctx.num(v) : ctx.int(v); }
    function todayCells(r, ctx, cur) {
        var c = r.country || {}, b = r.buyer, o = r.order || {};
        var other = r.order_currency && r.order_currency !== cur ? ' title="' + esc(ctx.money(r.order_amount, r.order_currency)) + '"' : '';
        return [c.iso2 ? flag(c.iso2, ctx) + esc(c.name || c.iso2) : '—',
            (b ? (b.url ? '<a href="' + esc(b.url) + '">' + esc(b.name) + '</a>' : esc(b.name)) : esc(ctx.t('guest')))
                + '<br><small><a href="' + esc(o.url) + '">#' + esc(o.increment_id) + '</a></small>',
            esc(r.group || '—'), prodCell(r.product || {}, ctx), esc(qty(r.qty, ctx)), '<b' + other + '>' + esc(ctx.money(r.amount)) + '</b>'];
    }
    function todayCap(ctx) { return +ctx.pref('live_max') || 1000; }

    /** Subtotal of the whole day, "N of M", Load more and the list's minimum height: visible rows (at most 20, at most the maximum), as in the Now card. */
    function todayPaint(sec, d, ctx) {
        var list = sec.querySelector('[data-role=tlist]'), foot = sec.querySelector('[data-role=tfoot]');
        if (!list) { return; }
        var tot = d.total || {}, n = T.rows.length, cap = todayCap(ctx), all = Math.min(tot.rows || 0, cap);
        foot.innerHTML = (n ? '<small>' + esc(ctx.t('n_of_m', ctx.int(n), ctx.int(Math.max(n, all)))) + '</small>' : '')
            + (T.more && n < cap ? '<button type="button" class="smcd-btn smcd-lmore" data-role="tmore">' + esc(ctx.t('load_more')) + '</button>' : '');
        // header + visible rows (a row's offsetTop is relative to its table)
        var h = rowsHeight(list.querySelectorAll('tbody tr'), Math.min(+ctx.pref('live_rows') || 8, 20, cap));
        list.style.minHeight = h ? (list.querySelector('table').offsetTop + h) + 'px' : '';
    }

    function todayMore(sec, d, ctx) {
        var last = T.rows[T.rows.length - 1];
        if (T.busy || !last) { return; }
        T.busy = true;
        var btn = sec.querySelector('[data-role=tmore]');
        if (btn) { btn.disabled = true; }
        ctx.moneyFeed({before: last.key, loaded: T.rows.length}).then(function (j) {
            T.busy = false;
            if (!j.ok) { todayPaint(sec, d, ctx); return; }
            var have = {};
            T.rows.forEach(function (r) { have[r.key] = 1; });
            var add = (j.data.rows || []).filter(function (r) { return !have[r.key]; });
            T.rows = T.rows.concat(add);
            T.more = !!j.data.has_more;
            sec.querySelector('[data-role=tlist] tbody').insertAdjacentHTML('beforeend', trs(todayCols(ctx), add.map(function (r) { return todayCells(r, ctx, d.currency); })));
            todayPaint(sec, d, ctx);
            (sec.querySelector('[data-role=tmore]') || sec.querySelector('[data-role=tlist]')).focus();
        }).catch(function () { T.busy = false; todayPaint(sec, d, ctx); });
    }

    function todayBody(d, ctx) {
        if (T.of !== d) { T = {of: d, rows: (d.rows || []).slice(), more: !!d.has_more, busy: false}; }
        var tot = d.total || {};
        return T.rows.length ? '<div class="smcd-tlist" data-role="tlist" tabindex="0" aria-label="' + esc(ctx.t('tb_today')) + '">'
            + table(todayCols(ctx), T.rows.map(function (r) { return todayCells(r, ctx, d.currency); })) + '</div>'
            + '<p class="smcd-tsum">' + ctx.th('today_total', '<b class="num">' + esc(ctx.money(tot.amount || 0)) + '</b>', '<b class="num">' + esc(qty(tot.qty || 0, ctx)) + '</b>',
                '<b class="num">' + esc(ctx.int(tot.orders || 0)) + '</b>') + '</p><div class="smcd-lfoot" data-role="tfoot"></div>'
            : empty(ctx, 'no_sales_today');
    }

    R.money = function (sec, d, ctx) {
        var rows = d.rows || [], body, max;
        // a re-render of the same answer keeps the list's scroll position
        var old = sec.querySelector('[data-role=tlist]'), top = T.of === d && old ? old.scrollTop : 0;
        switch (d.tab) {
        case 'today':
            body = todayBody(d, ctx);
            break;
        case 'refunds':
            body = stats([[ctx.t('refunded'), ctx.money(d.refunded), ctx.t('of_sales', ctx.pct(d.refunded_pct))],
                [ctx.t('creditmemos'), ctx.int(d.creditmemos)],
                [ctx.t('canceled'), ctx.int(d.canceled_orders), ctx.t('of_orders', ctx.pct(d.canceled_pct))]]);
            break;
        case 'payments':
            max = Math.max.apply(null, rows.map(function (r) { return r.sales; }).concat([1]));
            body = rows.length ? table([{h: ctx.t('method')}, {h: ctx.t('orders'), r: 1}, {h: ctx.t('aov'), r: 1}, {h: ctx.t('total'), r: 1}], rows.map(function (r, i) {
                return [payIcon(r.method) + esc(r.title) + '<br><small>' + esc(r.method) + '</small>', esc(ctx.int(r.orders)), esc(ctx.money(r.aov)), bar(r.sales, max, i) + '<b>' + esc(ctx.money(r.sales)) + '</b>'];
            })) : empty(ctx);
            break;
        case 'shipping':
            max = Math.max.apply(null, rows.map(function (r) { return r.orders; }).concat([1]));
            body = rows.length ? table([{h: ctx.t('method')}, {h: ctx.t('orders'), r: 1}, {h: ctx.t('shipping'), r: 1}, {h: ctx.t('total'), r: 1}], rows.map(function (r, i) {
                return [esc(r.title || r.method) + '<br><small>' + esc(r.method) + '</small>', bar(r.orders, max, i) + esc(ctx.int(r.orders)), esc(ctx.money(r.shipping)), esc(ctx.money(r.sales))];
            })) : empty(ctx);
            break;
        case 'rates':
            var src = function (r) {
                return r.source ? (r.manual ? '<span class="smcd-chip" style="--c:var(--warn)" title="' + esc(ctx.t('manual_note')) + '">' + esc(ctx.t('manual')) + '</span>'
                    : '<small>' + esc(ctx.t('rs_' + r.source)) + '</small>') : '';
            };
            body = '<p class="smcd-state">' + esc(ctx.t('rates_note', d.base)) + ' ' + esc(ctx.t('rate_source_cfg', ctx.t('rs_' + d.rate_source))) + '</p>'
                + (rows.length ? table([{h: ctx.t('currency')}, {h: '1 ' + d.base + ' =', r: 1}, {h: ctx.t('change_n_days', d.days), r: 1}, {h: ctx.t('trend_n_days', d.days), r: 1}], rows.map(function (r, i) {
                    var ch = r.change_pct === null ? '—' : '<span class="' + (r.change_pct >= 0 ? 'smcd-up' : 'smcd-down') + '">' + (r.change_pct >= 0 ? '▲ ' : '▼ ') + esc(ctx.num(Math.abs(r.change_pct))) + '%</span>'
                        + (r.rate_before ? '<br><small>' + esc(ctx.dateShort(r.day_before)) + ': ' + esc(ctx.num4(r.rate_before)) + '</small>' : '');
                    return ['<b>' + esc(r.currency) + '</b>' + (r.stores.length ? '<br><small>' + esc(r.stores.join(', ').toUpperCase()) + '</small>' : ''),
                        (r.rate === null ? '<small>' + esc(ctx.t('no_rate')) + '</small>' : '<b>' + esc(ctx.num4(r.rate)) + '</b>') + '<br>' + (r.day ? '<small>' + esc(ctx.dateShort(r.day + 'T12:00:00Z')) + '</small> ' : '') + src(r),
                        ch, (r.series || []).length > 1 ? '<svg class="smcd-spark" data-spark="' + i + '" width="70" height="22" aria-hidden="true"></svg>' : '—'];
                })) : empty(ctx))
                + ((d.eur_stores || []).length ? '<p class="smcd-warn" style="color:var(--ink3)">' + esc(ctx.t('rates_eur_stores', d.base, d.eur_stores.join(', ').toUpperCase())) + '</p>' : '');
            break;
        case 'groups':
            max = Math.max.apply(null, rows.map(function (r) { return r.sales; }).concat([1]));
            body = rows.length ? table([{h: ctx.t('group')}, {h: ctx.t('customers_n'), r: 1}, {h: ctx.t('orders'), r: 1}, {h: ctx.t('aov'), r: 1}, {h: ctx.t('total'), r: 1}], rows.map(function (r, i) {
                return [esc(r.name), esc(ctx.int(r.customers)), esc(ctx.int(r.orders)), esc(ctx.money(r.aov)), bar(r.sales, max, i) + '<b>' + esc(ctx.money(r.sales)) + '</b>'];
            })) : empty(ctx);
            break;
        default:
            var tot = d.totals || {};
            max = Math.max.apply(null, rows.map(function (r) { return r.orders; }).concat([1]));
            body = '<p class="smcd-state">' + esc(ctx.t('coupon_totals', ctx.int(tot.orders_with_coupon || 0), ctx.pct(tot.share_pct || 0), ctx.money(tot.discount || 0))) + '</p>'
                + (rows.length ? table([{h: ctx.t('coupon')}, {h: ctx.t('orders'), r: 1}, {h: ctx.t('discount'), r: 1}, {h: ctx.t('total'), r: 1}], rows.map(function (r, i) {
                    return ['<b>' + esc(r.code) + '</b>', bar(r.orders, max, i) + esc(ctx.int(r.orders)), esc(ctx.money(r.discount)), esc(ctx.money(r.sales))];
                })) : '');
        }
        tabbed(sec, 'money', d, ctx, body);
        if (d.tab === 'today') {
            todayPaint(sec, d, ctx);
            if (top) { sec.querySelector('[data-role=tlist]').scrollTop = top; }
            var more = sec.querySelector('[data-role=tfoot]');
            if (more) { more.addEventListener('click', function (e) { if (e.target.closest('[data-role=tmore]')) { todayMore(sec, d, ctx); } }); }
        }
        sec.querySelectorAll('[data-spark]').forEach(function (svg) {
            charts.spark(svg, ctx.root, (rows[+svg.getAttribute('data-spark')].series || []).map(function (x) { return x.rate; }));
        });
    };

    function starsHtml(v, ctx) {
        if (v === null || v === undefined) { return '—'; }
        return '<span class="smcd-starv" title="' + esc(ctx.t('stars_n', ctx.num1(v))) + '"><i class="ri-star-fill"></i> ' + esc(ctx.num1(v)) + '</span>';
    }

    R.reviews = function (sec, d, ctx) {
        var body, items = d.items || [];
        if (d.tab === 'scores') {
            var rows = d.rows || [], smc = d.smc;
            var dist = function (r) {
                var mx = Math.max.apply(null, (r.dist || []).concat([1]));
                return '<span class="smcd-dist" title="' + esc((r.dist || []).map(function (n, k) { return (k + 1) + '★ ' + n; }).join(' · ')) + '">' + (r.dist || []).map(function (n, k) {
                    return '<i style="height:' + Math.max(2, Math.round(18 * n / mx)) + 'px" aria-label="' + (k + 1) + '★ ' + n + '"></i>';
                }).join('') + '</span>';
            };
            var cols = [{h: ctx.t('store')}, {h: ctx.t('avg_stars'), r: 1}, {h: ctx.t('stars')}, {h: ctx.t('approved'), r: 1}, {h: ctx.t('pending'), r: 1}, {h: ctx.t('last_review'), r: 1}];
            if (smc) { cols = cols.concat([{h: ctx.t('with_reply'), r: 1}, {h: ctx.t('with_photos'), r: 1}, {h: ctx.t('verified'), r: 1}]); }
            var pc = function (v) { return v === null || v === undefined ? '—' : esc(ctx.pct(v)); };
            body = rows.length ? '<div class="smcd-scroll">' + table(cols, rows.map(function (r) {
                var cells = [r.store_id === 0 ? '<b>' + esc(ctx.t('all')) + '</b>' : esc(String(r.code).toUpperCase()) + (String(r.name).toLowerCase() !== String(r.code).toLowerCase() ? ' <small>' + esc(r.name) + '</small>' : ''),
                    starsHtml(r.avg, ctx), dist(r), esc(ctx.int(r.approved)), r.pending ? '<span class="smcd-chip" style="--c:var(--warn)">' + esc(ctx.int(r.pending)) + '</span>' : '0',
                    r.last_at ? esc(ctx.dateShort(r.last_at)) : '—'];
                return smc ? cells.concat([pc(r.reply_pct), pc(r.photos_pct), pc(r.verified_pct)]) : cells;
            })) + '</div>' : empty(ctx);
        } else {
            var canEdit = !!ctx.urls.review_load;
            body = (d.count ? '<p class="smcd-state">' + esc(ctx.t('reviews_count', ctx.int(d.count))) + '</p>' : empty(ctx, 'reviews_none')) + items.map(function (it) {
                var title = esc(it.title || it.product);
                return '<div class="smcd-ev smcd-rv"><i class="dt" style="background:var(--a2);color:var(--a2)"></i><div>'
                    + (canEdit ? '<button type="button" class="smcd-link" data-review="' + it.review_id + '" title="' + esc(ctx.t('edit_review')) + '">' + title + '</button>' : '<a href="' + esc(it.url) + '">' + title + '</a>')
                    + '<small>' + (it.stars !== null && it.stars !== undefined ? starsHtml(it.stars, ctx) + ' · ' : '') + esc(it.product) + ' · ' + esc(it.nickname) + ' · ' + esc(ctx.ago(it.created_at)) + '</small></div>'
                    + '<a class="smcd-ico" href="' + esc(it.url) + '" title="' + esc(ctx.t('open_in_admin')) + '" aria-label="' + esc(ctx.t('open_in_admin')) + '"><i class="ri-external-link-line"></i></a></div>';
            }).join('');
        }
        tabbed(sec, 'reviews', d, ctx, body);
        sec.querySelectorAll('[data-review]').forEach(function (b) {
            b.addEventListener('click', function () {
                var id = b.getAttribute('data-review');
                // the card is redrawn after a save: focus returns to the same review, else to the first one or the tab
                popups.review(ctx, +id, function () {
                    return sec.querySelector('[data-review="' + id + '"]') || sec.querySelector('[data-review]') || sec.querySelector('.smcd-tabs button.on');
                }, function () { ctx.reload('reviews'); });
            });
        });
    };

    R.audience = function (sec, d, ctx) {
        var body;
        if (d.tab === 'newsletter') {
            body = stats([[ctx.t('subscribed'), ctx.int(d.subscribed_total)], [ctx.t('new_subscribers'), '+' + ctx.int(d.new_in_period)],
                [ctx.t('unsubscribed'), ctx.int(d.unsubscribed_in_period)]]);
        } else if (d.tab === 'cities') {
            var rows = d.rows || [], max = Math.max.apply(null, rows.map(function (r) { return r.orders; }).concat([1]));
            body = rows.length ? table([{h: ctx.t('city')}, {h: ctx.t('orders'), r: 1}, {h: ctx.t('total'), r: 1}], rows.map(function (r, i) {
                return [flag(r.iso2, ctx) + esc(r.city) + ' <small>' + esc(r.iso2) + '</small>', bar(r.orders, max, i) + esc(ctx.int(r.orders)), esc(ctx.money(r.sales))];
            })) : empty(ctx);
        } else {
            var parts = [['r_new', d['new'], 'var(--a1)'], ['r_returning', d.returning, 'var(--good)'], ['r_guests', d.guests, 'var(--muted)']];
            var all = parts.reduce(function (a, p) { return a + ((p[1] || {}).orders || 0); }, 0) || 1;
            body = '<div class="smcd-split">' + parts.map(function (p) {
                return '<i style="flex:' + (((p[1] || {}).orders || 0) / all) + ';background:' + p[2] + '"></i>';
            }).join('') + '</div>' + stats(parts.map(function (p) {
                var x = p[1] || {};
                return [ctx.t(p[0]), ctx.money(x.sales || 0), (x.customers !== undefined ? ctx.int(x.customers) + ' · ' : '') + ctx.t('orders_n', ctx.int(x.orders || 0))];
            }));
        }
        tabbed(sec, 'audience', d, ctx, body);
    };

    // ---------- To do › Customers to help (1.15.0): the server sends codes and numbers, the texts are phrases keyed by rule ----------
    var AL_COLOR = {place_failed: 'var(--bad)', stuck_payment: 'var(--warn)', stuck_shipping: 'var(--a2)', no_email: 'var(--a1)', payment_pending: 'var(--a3)'};
    var AL_STATUS = {open: 'var(--bad)', contacted: 'var(--warn)', resolved: 'var(--good)'};
    var AL_STAGE = {cart: 'pg_cart', address: 'pg_address', shipping: 'shipping', payment: 'pg_payment', placing: 'al_placing'};
    var AL_OUTCOMES = ['paid_other_method', 'paid_other_card', 'ordered_alone', 'gave_up', 'unreachable', 'no_action_needed', 'other'];

    function alSub(it, ctx) {
        return '<span class="smcd-chip" style="--c:' + (it.subscribed ? 'var(--good)' : 'var(--warn)') + '">' + esc(ctx.t(it.subscribed ? 'al_subscribed' : 'al_unsubscribed')) + '</span>'
            + (it.masked ? '<br><small>' + esc(ctx.t('al_masked')) + '</small>' : '');
    }
    function alStatus(it, ctx) {
        return '<span class="smcd-chip" style="--c:' + (AL_STATUS[it.status] || 'var(--muted)') + '">' + esc(ctx.t(it.status === 'open' ? 'al_new' : 'al_' + it.status)) + '</span>';
    }

    /** 1.16.0: the automatic check (later orders, the bank's answer, delivery prices, the e-mail), fetched when the pop-up opens. */
    var AL_ICON = {good: ['ri-checkbox-circle-fill', 'var(--good)'], bad: ['ri-close-circle-fill', 'var(--bad)'], warn: ['ri-error-warning-fill', 'var(--warn)']};
    function alDiagnose(ctx, it, body) {
        var box = body.querySelector('[data-role=aldiag]');
        if (!box) { return; }
        var url = ctx.urls.alert_diagnose + (ctx.urls.alert_diagnose.indexOf('?') < 0 ? '?' : '&') + 'id=' + encodeURIComponent(it.id) + '&isAjax=true';
        fetch(url, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(function (r) { return r.json(); }).then(function (j) {
            var f = j.findings || [];
            if (!f.length) { box.remove(); return; }
            box.innerHTML = '<h4 class="smcd-sub">' + esc(ctx.t('al_check')) + '</h4>' + f.map(function (x) {
                var ic = AL_ICON[x.level] || ['ri-information-fill', 'var(--muted)'];
                return '<p class="smcd-alp" style="display:flex;gap:8px;align-items:flex-start"><i class="' + ic[0] + '" style="color:' + ic[1] + ';font-size:17px" aria-hidden="true"></i><span>'
                    + esc(x.text) + (x.url ? ' <a href="' + esc(x.url) + '">' + esc(ctx.t('al_open_order')) + '</a>' : '') + '</span></p>';
            }).join('');
        }).catch(function () { box.remove(); });
    }

    /** 1.16.0: what the customer had in the cart (or ordered), in the alert's currency. */
    function alLines(it, ctx) {
        var lines = it.lines || [];
        if (!lines.length) { return ''; }
        var t = it.totals, cur = it.currency, foot = '';
        if (t) {
            foot = [['al_subtotal', t.subtotal, 0], Math.abs(t.discount) > 0.001 || t.coupon ? [ctx.t('al_discount') + (t.coupon ? ' (' + ctx.t('al_coupon_n', t.coupon) + ')' : '')
                    + (t.discount_label && t.discount_label !== t.coupon ? ' · ' + t.discount_label : ''), -Math.abs(t.discount), 0] : null,
                [ctx.t('shipping') + (t.shipping_method ? ' · ' + t.shipping_method : ''), t.shipping, 0], ['al_tax', t.tax, 0], ['al_grand', t.grand_total, 1]]
                .filter(Boolean).map(function (x) {
                    var label = /^al_/.test(x[0]) ? ctx.t(x[0]) : x[0];
                    return '<tr' + (x[2] ? ' class="smcd-grand"' : '') + '><td colspan="3" class="r">' + esc(label) + '</td><td class="r num">' + (x[2] ? '<b>' : '')
                        + esc(ctx.money(x[1], cur)) + (x[2] ? '</b>' : '') + '</td></tr>';
                }).join('');
        }
        var ship = t ? [((t.postcode || '') + ' ' + (t.city || '')).trim(), t.country].filter(Boolean).join(', ') : '';
        return '<h4 class="smcd-sub">' + esc(ctx.t(it.order_url ? 'al_lines_order' : 'al_lines_cart')) + '</h4>'
            + (ship ? '<p class="smcd-alp"><small>' + esc(ctx.t('al_ships_to')) + ':</small> ' + esc(ship) + '</p>' : '')
            + table([{h: ctx.t('product')}, {h: ctx.t('qty'), r: 1}, {h: ctx.t('price'), r: 1}, {h: ctx.t('total'), r: 1}], lines.map(function (l) {
                return [(l.url ? '<a href="' + esc(l.url) + '" target="_blank" rel="noopener">' : '') + esc(l.name) + (l.url ? '</a>' : '') + '<br><small>' + esc(l.sku) + '</small>',
                    esc(ctx.int(l.qty)), esc(ctx.money(l.price, it.currency)), '<b>' + esc(ctx.money(l.total, it.currency)) + '</b>'];
            })).replace('</tbody></table>', '</tbody>' + (foot ? '<tfoot>' + foot + '</tfoot>' : '') + '</table>');
    }

    function alertsBody(d, ctx) {
        if (d.empty) { return empty(ctx, {off: 'al_off', not_ready: 'al_not_ready'}[d.empty] || 'denied'); }
        var s = d.summary || {}, items = d.items || [], f = d.filter === 'all' ? 'all' : 'open';
        return '<p class="smcd-state"><small>' + esc(ctx.t('al_summary', ctx.int(s.days), ctx.int(s.cases), ctx.int(s.helped), ctx.money(s.helped_value, s.currency),
                ctx.int(s.alone), ctx.money(s.alone_value, s.currency))) + '</small></p>' + warnings(s.warnings, ctx)
            + '<span class="smcd-seg" data-role="alfilter"><i class="smcd-pill"></i>' + ['open', 'all'].map(function (k) {
                return '<button type="button" data-tab="' + k + '"' + (k === f ? ' class="on"' : '') + '>' + esc(ctx.t('al_filter_' + k)) + '</button>';
            }).join('') + '</span>'
            + (ctx.urls.alerts_page ? ' <a class="smcd-link" href="' + esc(ctx.urls.alerts_page) + '"><i class="ri-list-check-3" aria-hidden="true"></i> ' + esc(ctx.t('al_see_all')) + '</a>' : '')
            + (items.length ? '<div class="smcd-alist">' + table([{h: ctx.t('tb_alerts')}, {h: ctx.t('al_customer')}, {h: ctx.t('status')}, {h: ctx.t('al_amount'), r: 1}],
                items.map(function (it) {
                    return ['<i class="smcd-adot" style="--c:' + (AL_COLOR[it.rule] || 'var(--muted)') + '" aria-hidden="true"></i><button type="button" class="smcd-link" data-alert="'
                        + esc(it.id) + '">' + esc(ctx.t('al_' + it.rule + '_title')) + '</button>'
                        + (it.view_url ? ' <a class="smcd-link" href="' + esc(it.view_url) + '" target="_blank" rel="noopener" title="' + esc(ctx.t('al_open_page'))
                            + '" aria-label="' + esc(ctx.t('al_open_page')) + '"><i class="ri-external-link-line" aria-hidden="true"></i></a>' : '') + '<br><small>' + esc(ctx.t('al_' + it.rule + '_cause')) + '</small>',
                        esc(it.name || it.email) + '<br>' + alSub(it, ctx),
                        alStatus(it, ctx) + '<br><small>' + esc(ctx.ago(it.happened_at || it.detected_at)) + '</small>',
                        '<b>' + esc(ctx.money(it.amount, it.currency)) + '</b><br><small>' + esc(String(it.store_code || '').toUpperCase()) + '</small>'];
                })) + '</div>' : empty(ctx, 'al_none'));
    }

    /** The alert's pop-up: what happened, why, how to help, the customer, the stored summary; marks only with ctx.urls.alert_save. */
    function alertPanel(ctx, it, d, opener) {
        var m = popups.modal(ctx, ctx.t('al_' + it.rule + '_title'), 'smcd-mrev', opener), c = it.context || {}, fid = 'smcd-al' + (+it.id || 0);
        var mail = it.email && !it.masked && (it.subscribed || d.policy === 'warn')
            ? '<a href="mailto:' + esc(it.email) + '">' + esc(it.email) + '</a>' : esc(it.email || '—');
        var facts = [['al_stage', c.stage ? ctx.t(AL_STAGE[c.stage] || c.stage) : ''], ['order', c.increment_id ? '#' + c.increment_id : ''], ['status', c.status],
            ['shipping_method', c.shipping], ['payment_method', c.payment], ['coupon', c.coupon], ['items', c.items ? ctx.int(c.items) : ''],
            ['al_amount', ctx.money(it.amount, it.currency)], ['store', String(it.store_code || '').toUpperCase()], ['al_happened', ctx.dateTime(it.happened_at || it.detected_at)], ['al_detected', ctx.dateTime(it.detected_at)]];
        var done = [it.auto_resolved ? ctx.t('al_auto') : (it.handled_by ? ctx.t('al_handled_by', it.handled_by, ctx.dateTime(it.handled_at)) : ''),
            it.outcome ? ctx.t('al_o_' + it.outcome) : ''].filter(Boolean).join(' · ');
        var html = (ctx.urls.alert_diagnose ? '<div data-role="aldiag"><h4 class="smcd-sub">' + esc(ctx.t('al_check')) + '</h4><p class="smcd-alp"><small>'
                + esc(ctx.t('al_checking')) + '</small></p></div>' : '')
            + [['al_what', 'what'], ['al_cause', 'cause'], ['al_help', 'steps']].map(function (x) {
            return '<h4 class="smcd-sub">' + esc(ctx.t(x[0])) + '</h4><p class="smcd-alp">' + esc(ctx.t('al_' + it.rule + '_' + x[1])) + '</p>';
        }).join('')
            + '<div class="smcd-cgrid" style="margin-top:14px"><div class="smcd-cb"><h4>' + esc(ctx.t('al_customer')) + '</h4><p>' + esc(it.name || '—')
            + '<br><i class="ri-mail-line" aria-hidden="true"></i> ' + mail
            + (it.phone ? '<br><i class="ri-phone-line" aria-hidden="true"></i> <span class="num">' + esc(it.phone) + '</span>' : '') + '<br>' + alSub(it, ctx) + '</p></div></div>'
            + '<dl class="smcd-dl">' + facts.filter(function (x) { return x[1]; }).map(function (x) {
                return '<div><dt>' + esc(ctx.t(x[0])) + '</dt><dd>' + esc(x[1]) + '</dd></div>';
            }).join('') + '</dl>'
            + alLines(it, ctx)
            + (it.order_url ? '<a class="smcd-btn" href="' + esc(it.order_url) + '"><i class="ri-external-link-line" aria-hidden="true"></i>' + esc(ctx.t('al_open_order')) + '</a> ' : '')
            + (it.view_url ? '<a class="smcd-btn" href="' + esc(it.view_url) + '" target="_blank" rel="noopener"><i class="ri-window-line" aria-hidden="true"></i>' + esc(ctx.t('al_open_page')) + '</a>' : '')
            + '<p class="smcd-state">' + alStatus(it, ctx) + (done ? ' <small>' + esc(done) + '</small>' : '') + '</p>';
        if (!ctx.urls.alert_save) {
            m.body.innerHTML = html + (it.note ? '<h4 class="smcd-sub">' + esc(ctx.t('al_note')) + '</h4><p class="smcd-alp">' + esc(it.note) + '</p>' : '');
            alDiagnose(ctx, it, m.body);
            return;
        }
        // a posted note replaces the stored one, so the field starts with it
        m.body.innerHTML = html + '<form class="smcd-rform" data-role="af"><h4 class="smcd-sub">' + esc(ctx.t('al_mark_resolved')) + '</h4><div class="smcd-rgrid">'
            + '<label class="smcd-f" for="' + fid + '-o"><span>' + esc(ctx.t('al_outcome')) + '</span><select class="smcd-in" id="' + fid + '-o" name="outcome" required><option value="">—</option>'
            + AL_OUTCOMES.map(function (o) { return '<option value="' + o + '"' + (o === it.outcome ? ' selected' : '') + '>' + esc(ctx.t('al_o_' + o)) + '</option>'; }).join('') + '</select></label>'
            + '<label class="smcd-f smcd-wide" for="' + fid + '-n"><span>' + esc(ctx.t('al_note')) + '</span><textarea class="smcd-in" id="' + fid + '-n" name="note" rows="3" maxlength="500">'
            + esc(it.note || '') + '</textarea></label></div>'
            + '<div class="smcd-msg" data-role="msg" role="status" aria-live="polite"></div><footer class="smcd-mfoot">'
            + (it.status !== 'resolved' ? '<button type="button" class="smcd-btn" data-act="contact"' + (it.masked ? ' disabled' : '') + '><i class="ri-phone-line" aria-hidden="true"></i>'
                + esc(ctx.t('al_mark_contacted')) + '</button>' : '')
            + '<span class="smcd-spacer"></span><button type="submit" class="smcd-btn smcd-primary"><i class="ri-save-3-line" aria-hidden="true"></i>' + esc(ctx.t('al_save')) + '</button></footer></form>';
        alDiagnose(ctx, it, m.body);
        var form = m.body.querySelector('[data-role=af]'), sel = form.querySelector('[name=outcome]'), note = form.querySelector('[name=note]');
        var need = function () { note.required = sel.value === 'other'; };
        need();
        sel.addEventListener('change', need);
        form.addEventListener('submit', function (e) { e.preventDefault(); send('resolve'); });
        var cb = form.querySelector('[data-act=contact]');
        if (cb) { cb.addEventListener('click', function () { send('contact'); }); }
        function send(action) {
            var body = new URLSearchParams({id: String(it.id), action: action, note: note.value});
            if (action === 'resolve') { body.set('outcome', sel.value); }
            var btns = form.querySelectorAll('button');
            btns.forEach(function (b) { b.disabled = true; });
            ctx.post(ctx.urls.alert_save, body).then(function (j) {
                if (j.ok) { m.close(); ctx.reload('todo'); ctx.reload('live'); return; }
                btns.forEach(function (b) { b.disabled = b.getAttribute('data-act') === 'contact' && it.masked; });
                form.querySelector('[data-role=msg]').innerHTML = '<p class="smcd-m-error">' + esc(j.error || ctx.t('failed')) + '</p>';
            }).catch(function () {
                btns.forEach(function (b) { b.disabled = b.getAttribute('data-act') === 'contact' && it.masked; });
                form.querySelector('[data-role=msg]').innerHTML = '<p class="smcd-m-error">' + esc(ctx.t('failed')) + '</p>';
            });
        }
    }

    R.todo = function (sec, d, ctx) {
        var body, items = d.items || [];
        if (d.tab === 'alerts') {
            tabbed(sec, 'todo', d, ctx, alertsBody(d, ctx));
            var tb = sec.querySelector('[data-role=ctabs] [data-tab=alerts]');
            if (tb && d.new) { tb.insertAdjacentHTML('beforeend', ' <small>' + esc(ctx.int(d.new)) + '</small>'); }
            ctx.tabs(sec.querySelector('[data-role=alfilter]'), function (f) { ctx.reload('todo', {filter: f}); });
            // the whole row opens the pop-up; its title is the button for the keyboard
            sec.querySelector('.smcd-pane').addEventListener('click', function (e) {
                var tr = e.target.closest('tr'), b = tr && tr.querySelector('[data-alert]');
                if (!b || e.target.closest('a')) { return; }
                var id = b.getAttribute('data-alert'), it = items.filter(function (x) { return String(x.id) === id; })[0];
                if (it) { alertPanel(ctx, it, d, function () { return sec.querySelector('[data-alert="' + id + '"]'); }); }
            });
            return;
        }
        if (d.tab === 'returns') {
            body = d.empty === 'no_rma' ? empty(ctx, 'no_rma') : (d.count
                ? '<p class="smcd-state">' + esc(ctx.t('returns_count', ctx.int(d.count), ctx.num1(d.oldest_days || 0))) + '</p>' + table(
                    [{h: ctx.t('request')}, {h: ctx.t('order')}, {h: ctx.t('status')}], items.map(function (it) {
                        return [(it.url ? '<a href="' + esc(it.url) + '">' : '') + '#' + esc(it.increment_id) + (it.url ? '</a>' : '') + '<br><small>' + esc(ctx.ago(it.created_at)) + '</small>',
                            '#' + esc(it.order_increment_id), '<span class="smcd-chip" style="--c:var(--warn)">' + esc(it.status) + '</span>'];
                    })) : empty(ctx, 'nothing_todo'));
        } else {
            body = (d.count ? '<p class="smcd-state">' + esc(ctx.t('unshipped_count', ctx.int(d.count))) + '</p>' + table(
                [{h: ctx.t('order')}, {h: ctx.t('paid_not_shipped_for')}, {h: ctx.t('total'), r: 1}], items.map(function (it) {
                    return ['<a href="' + esc(it.url) + '">#' + esc(it.increment_id) + '</a> <small>' + esc(it.store_code) + '</small>',
                        '<span class="smcd-chip" style="--c:' + (it.days > 7 ? 'var(--bad)' : 'var(--warn)') + '">' + esc(ctx.dateShort(it.invoiced_at) + ' · ' + ctx.t('days_n', ctx.int(Math.floor(it.days)))) + '</span>',
                        '<b>' + esc(ctx.money(it.grand_total, it.currency || d.currency)) + '</b>'];
                })) : empty(ctx, 'nothing_todo'))
                + (d.older ? '<p class="smcd-state"><small>' + esc(ctx.t('unshipped_older', ctx.int(d.older), ctx.int(d.older_days))) + '</small></p>' : '');
        }
        tabbed(sec, 'todo', d, ctx, body);
    };

    // ---------- GA4 and Cloudflare ----------
    function bytes(v) {
        var u = ['B', 'KB', 'MB', 'GB', 'TB'], i = 0;
        v = +v || 0;
        while (v >= 1024 && i < 4) { v /= 1024; i++; }
        return (i ? v.toFixed(1) : String(v)) + ' ' + u[i];
    }
    function secs(v) { v = Math.round(+v || 0); return v >= 60 ? Math.floor(v / 60) + ' min ' + (v % 60) + ' s' : v + ' s'; }

    function emptyExt(d, ctx) {
        var link = /disabled|needs_site_tag/.test(d.empty) ? '<br><a href="' + esc(ctx.urls.settings) + '">' + esc(ctx.t('open_settings')) + ' →</a>' : '';
        var key = {no_data: 'no_data'}[d.empty] || ('e_' + d.empty);
        return '<p class="smcd-state">' + esc(ctx.t(key)) + link + '</p>';
    }
    function stamp(d, ctx) {
        return d.fetched_at ? '<p class="smcd-warn" style="color:var(--ink3)">' + esc(ctx.t('updated_at', ctx.ago(d.fetched_at))) + (d.range ? ' · ' + esc(ctx.t('range_used', d.range)) : '') + '</p>' : '';
    }

    // ---------- Traffic > Unassigned (1.14.0): share of Unassigned sessions per day / week / month ----------
    var UGRAINS = ['day', 'week', 'month'];
    var UGRAIN = 'day'; // grain on screen, kept while the page is open so a re-render does not reset it (not saved)

    /** Key of the period that holds `day` (YYYY-MM-DD): the day itself, its Monday, or its month (YYYY-MM). */
    function grainKey(day, g) {
        if (g !== 'week') { return g === 'month' ? day.slice(0, 7) : day; }
        var d = new Date(day + 'T00:00:00Z');
        d.setUTCDate(d.getUTCDate() - (d.getUTCDay() + 6) % 7);
        return d.toISOString().slice(0, 10);
    }

    function grainLabel(k, g, ctx) {
        if (g === 'month') { return esc(ctx.monthName(k)); }
        var d = new Date(k + 'T00:00:00Z');
        if (g === 'day') { return esc(k) + ' <small>' + esc(ctx.weekday((d.getUTCDay() + 6) % 7, true)) + '</small>'; }
        d.setUTCDate(d.getUTCDate() + 6);
        return esc(k + ' – ' + d.toISOString().slice(0, 10));
    }

    /** One table per grain; the diag column only on days (the only rows that carry it), the marker as a separator row. */
    function unassignedTable(rows, g, d, ctx) {
        var diag = g === 'day' && d.diag !== null && d.diag !== undefined;
        var cols = [{h: ctx.t('grain_' + g)}, {h: ctx.t('unassigned_sessions'), r: 1}, {h: ctx.t('total_sessions'), r: 1}, {h: ctx.t('unassigned_pct'), r: 1}]
            .concat(diag ? [{h: ctx.t('diag_no_session_hit'), r: 1}] : []);
        var cells = rows.map(function (r, i) {
            // 1.16.2: the last two days are provisional (GA4 still attributes them): marked and greyed, colour by share
            var tag = r.prov ? ' <span class="smcd-chip" style="--c:var(--ink3)">' + esc(ctx.t('provisional')) + '</span>'
                : (r.open ? ' <small>· ' + esc(ctx.t('period_open')) + '</small>' : '');
            var val = '<b style="color:' + uColor(r.pct) + (r.prov ? ';opacity:.6' : '') + '">' + esc(ctx.pct(r.pct)) + '</b>';
            return [grainLabel(r.k, g, ctx) + tag, esc(ctx.int(r.unassigned)), esc(ctx.int(r.total)), bar(r.pct, 100, i) + val]
                .concat(diag ? [r.diag_pct === null || r.diag_pct === undefined ? '—' : esc(ctx.pct(r.diag_pct))] : []);
        });
        if (/^\d{4}-\d\d-\d\d$/.test(d.marker || '')) {
            // rows are newest first: the line goes above the first period that starts before the marker's period
            var mk = grainKey(d.marker, g), at = rows.findIndex(function (r) { return r.k < mk; });
            if (at > 0) {
                cells.splice(at, 0, '<tr class="smcd-umark"><td colspan="' + cols.length + '">' + esc(ctx.t('ref_date')) + ' · ' + esc(d.marker) + '</td></tr>');
            }
        }
        return table(cols, cells);
    }

    /** Share of Unassigned sessions: green under 10 %, yellow up to 25 %, red above (thresholds agreed with the shop, 24.11.2026). */
    function uColor(pct) {
        return pct < 10 ? 'var(--good)' : (pct <= 25 ? 'var(--warn)' : 'var(--bad)');
    }

    /** The chart under the list: the share per period of the grain on screen, oldest to newest. */
    function unassignedChart(sec, d, ctx) {
        var svg = sec.querySelector('[data-role=uchart]');
        if (!svg) { return; }
        var rows = ((d.by || {})[UGRAIN] || []).slice().reverse();
        charts.fit(svg, ctx.calm, function (z) {
            charts.lines(svg, ctx.root, Object.assign({buckets: rows.map(function (r) { return r.k; }),
                series: [{label: ctx.t('unassigned_pct'), values: rows.map(function (r) { return r.pct; })}],
                label: function (k) { return UGRAIN === 'month' ? ctx.monthName(k) : k.slice(5); },
                fmt: function (v) { return ctx.pct(v); }, ax: function (v) { return ctx.pct(v); }}, z));
        });
    }

    function unassignedInsight(x, d, ctx) {
        var n = function (v) { return ctx.num1(v); }, text, color = 'var(--ink2)';
        switch (x.key) {
        case 'recent_avg':
            text = ctx.t('in_ins_recent', n(x.a)) + (x.b !== null && x.b !== undefined && d.marker ? ' · ' + ctx.t('in_ins_before', d.marker, n(x.b)) : '');
            break;
        case 'peak_day':
            text = ctx.t('in_ins_peak', x.d, n(x.a));
            break;
        case 'trend':
            if (!d.marker || ['down', 'up', 'flat'].indexOf(x.d) < 0) { return ''; }
            text = ctx.t('in_ins_' + x.d, d.marker) + ' (' + ctx.pct(x.b) + ' → ' + ctx.pct(x.a) + ')';
            color = {down: 'var(--good)', up: 'var(--warn)', flat: 'var(--ink3)'}[x.d];
            break;
        default: return '';
        }
        return '<p class="smcd-warn" style="color:' + color + '">' + esc(text) + '</p>';
    }

    function unassignedBody(d, ctx) {
        var by = d.by || {};
        if (!(by.day || []).length) { return empty(ctx, 'unassigned_empty'); }
        if (UGRAINS.indexOf(UGRAIN) < 0) { UGRAIN = 'day'; }
        return '<div class="smcd-ugrain"><span class="smcd-seg" data-role="ugrain"><i class="smcd-pill"></i>' + UGRAINS.map(function (g) {
            return '<button type="button" data-tab="' + g + '"' + (g === UGRAIN ? ' class="on"' : '') + '>' + esc(ctx.t('grain_' + g)) + '</button>';
        }).join('') + '</span></div>' + UGRAINS.map(function (g) {
            return '<div data-grain="' + g + '"' + (g === UGRAIN ? '' : ' hidden') + '>' + unassignedTable(by[g] || [], g, d, ctx) + '</div>';
        }).join('') + (d.insights || []).map(function (x) { return unassignedInsight(x, d, ctx); }).join('')
            + '<div class="smcd-cbox smcd-uchart"><svg data-role="uchart"></svg></div>'
            + '<p class="smcd-warn" style="color:var(--ink3)">' + esc(ctx.t('unassigned_legend')) + '</p>';
    }

    R.traffic = function (sec, d, ctx) {
        var tab = d.tab || 'sources', body;
        if (d.empty) { body = emptyExt(d, ctx); } else {
            var o = d.overview || {};
            body = stats([[ctx.t('sessions'), ctx.int(o.sessions)], [ctx.t('users'), ctx.int(o.users), ctx.t('new_users') + ' ' + ctx.int(o.new_users)],
                [ctx.t('engagement'), ctx.pct(o.engagement_pct || 0), ctx.t('avg_session') + ' ' + secs(o.avg_session_sec)], [ctx.t('page_views'), ctx.int(o.page_views)]]);
            var money = function (v) { return d.revenue_currency ? ctx.money(v, d.revenue_currency) : ctx.num(v); };
            var rows, max;
            switch (tab) {
            case 'pages':
                rows = d.pages || []; max = Math.max.apply(null, rows.map(function (r) { return r.views; }).concat([1]));
                body += table([{h: ctx.t('page')}, {h: ctx.t('page_views'), r: 1}, {h: ctx.t('eng_per_view'), r: 1}, {h: ctx.t('bounce'), r: 1}], rows.map(function (r, i) {
                    return [esc(r.path), bar(r.views, max, i) + esc(ctx.int(r.views)), esc(secs(r.engagement_sec_per_view)), esc(ctx.pct(r.bounce_pct))];
                })) + '<h4 class="smcd-sub">' + esc(ctx.t('landing_pages')) + '</h4>' + table([{h: ctx.t('page')}, {h: ctx.t('sessions'), r: 1}, {h: ctx.t('purchases'), r: 1}], (d.landing || []).map(function (r) {
                    return [esc(r.path), esc(ctx.int(r.sessions)), esc(ctx.int(r.purchases))];
                }));
                break;
            case 'funnel':
                var st = d.steps || [], first = (st[0] || {}).users || 0;
                body += first ? '<div class="smcd-fun">' + st.map(function (sp, i) {
                    var prev = i ? st[i - 1].users : 0;
                    return '<div class="smcd-fs"><span>' + esc(ctx.t('fn_' + sp.key)) + '</span><div>' + fbar(sp.users, first, i * 80, ctx) + '</div>'
                        + '<span class="dr">' + (i && prev ? esc(ctx.t('step_of', ctx.pct(Math.min(100, sp.users / prev * 100)), ctx.t('fn_' + st[i - 1].key))) : '') + '</span></div>';
                }).join('') + '</div>' : empty(ctx);
                break;
            case 'devices':
                rows = d.rows || []; max = Math.max.apply(null, rows.map(function (r) { return r.sessions; }).concat([1]));
                body += '<div class="smcd-two"><div>' + table([{h: ctx.t('device')}, {h: ctx.t('sessions'), r: 1}, {h: ctx.t('revenue'), r: 1}], rows.map(function (r, i) {
                    return [esc(r.device), bar(r.sessions, max, i) + esc(ctx.int(r.sessions)), esc(money(r.revenue))];
                })) + '</div><div>' + table([{h: ctx.t('browser')}, {h: ctx.t('sessions'), r: 1}], (d.browsers || []).map(function (r) {
                    return [esc(r.browser), esc(ctx.int(r.sessions))];
                })) + '</div></div>';
                break;
            case 'products':
                rows = d.rows || []; max = Math.max.apply(null, rows.map(function (r) { return r.viewed; }).concat([1]));
                body += rows.length ? table([{h: ctx.t('product')}, {h: ctx.t('viewed'), r: 1}, {h: ctx.t('added_to_cart'), r: 1}, {h: ctx.t('bought'), r: 1}, {h: ctx.t('view_to_buy'), r: 1}, {h: ctx.t('revenue'), r: 1}], rows.map(function (r, i) {
                    return [esc(r.name), bar(r.viewed, max, i) + esc(ctx.int(r.viewed)), esc(ctx.int(r.added)), esc(ctx.int(r.bought)),
                        r.view_to_buy_pct === null ? '—' : esc(ctx.pct(r.view_to_buy_pct)), esc(money(r.revenue))];
                })) : empty(ctx);
                break;
            case 'geo':
                body += '<div class="smcd-two"><div>' + table([{h: ctx.t('country')}, {h: ctx.t('sessions'), r: 1}, {h: ctx.t('users'), r: 1}], (d.countries || []).map(function (r) {
                    return [flag(r.iso2, ctx) + esc(r.country), esc(ctx.int(r.sessions)), esc(ctx.int(r.users))];
                })) + '</div><div>' + table([{h: ctx.t('city')}, {h: ctx.t('sessions'), r: 1}], (d.cities || []).map(function (r) {
                    return [flag(r.iso2, ctx) + esc(r.city) + ' <small>' + esc(r.country) + '</small>', esc(ctx.int(r.sessions))];
                })) + '</div></div>';
                break;
            case 'unassigned':
                body += unassignedBody(d, ctx);
                break;
            default:
                rows = d.rows || []; max = Math.max.apply(null, rows.map(function (r) { return r.sessions; }).concat([1]));
                var conv = function (r) { return r.sessions ? esc(ctx.pct(r.purchases / r.sessions * 100)) : '—'; };
                body += table([{h: ctx.t('channel')}, {h: ctx.t('sessions'), r: 1}, {h: ctx.t('purchases'), r: 1}, {h: ctx.t('conversion'), r: 1}, {h: ctx.t('revenue'), r: 1}], rows.map(function (r, i) {
                    return [esc(r.channel), bar(r.sessions, max, i) + esc(ctx.int(r.sessions)), esc(ctx.int(r.purchases)), conv(r), esc(money(r.revenue))];
                })) + ((d.campaigns || []).length ? '<h4 class="smcd-sub">' + esc(ctx.t('campaign')) + '</h4>' + table([{h: ctx.t('campaign')}, {h: ctx.t('sessions'), r: 1}, {h: ctx.t('purchases'), r: 1}, {h: ctx.t('conversion'), r: 1}, {h: ctx.t('revenue'), r: 1}], d.campaigns.map(function (r) {
                    return [esc(r.name), esc(ctx.int(r.sessions)), esc(ctx.int(r.purchases)), conv(r), esc(money(r.revenue))];
                })) : '');
            }
            if (d.revenue_currency && (tab === 'sources' || tab === 'devices')) { body += '<p class="smcd-warn" style="color:var(--ink3)">' + esc(ctx.t('ga4_currency', d.revenue_currency)) + '</p>'; }
            body += stamp(d, ctx);
        }
        tabbed(sec, 'traffic', Object.assign({}, d, {tab: tab}), ctx, body);
        // Day / Week / Month only shows another of the tables already drawn: no reload, nothing saved
        ctx.tabs(sec.querySelector('[data-role=ugrain]'), function (g) {
            UGRAIN = g;
            sec.querySelectorAll('[data-grain]').forEach(function (n) { n.hidden = n.getAttribute('data-grain') !== g; });
            unassignedChart(sec, d, ctx);
        });
        if (tab === 'unassigned' && !d.empty) { unassignedChart(sec, d, ctx); }
    };

    R.cloudflare = function (sec, d, ctx) {
        var tab = d.tab || 'cf_traffic', body;
        if (d.empty) { body = emptyExt(d, ctx); } else {
            switch (tab) {
            case 'security':
                var sec3 = function (rows, key, title) { return table([{h: title}, {h: ctx.t('events'), r: 1}], (rows || []).map(function (r) { return [(key === 'country' ? flag(r[key], ctx) : '') + esc(r[key]), esc(ctx.int(r.events))]; })); };
                body = '<div class="smcd-two"><div>' + sec3(d.by_action, 'action', ctx.t('action')) + sec3(d.by_source, 'source', ctx.t('source')) + '</div><div>' + sec3(d.by_country, 'country', ctx.t('country')) + '</div></div>';
                break;
            case 'vitals':
                var vc = {good: 'var(--good)', needs_improvement: 'var(--warn)', poor: 'var(--bad)'}, v = d.verdicts || {};
                var fmtV = {lcp: function (x) { return ctx.num(x / 1000) + ' s'; }, inp: function (x) { return ctx.int(x) + ' ms'; }, cls: function (x) { return ctx.num(x); }};
                body = stats(['lcp', 'inp', 'cls'].map(function (k) {
                    var x = v[k] || {};
                    return [k.toUpperCase(), x.value === undefined ? '—' : fmtV[k](x.value), x.verdict ? ctx.t('v_' + x.verdict) : ''];
                })) + '<div class="smcd-chips">' + ['lcp', 'inp', 'cls'].map(function (k) {
                    var x = v[k] || {};
                    return x.verdict ? '<span class="smcd-chip" style="--c:' + vc[x.verdict] + '">' + k.toUpperCase() + ' · ' + esc(ctx.t('v_' + x.verdict)) + '</span>' : '';
                }).join(' ') + '</div>' + table([{h: ctx.t('page')}, {h: 'LCP', r: 1}, {h: 'INP', r: 1}, {h: 'CLS', r: 1}], (d.pages || []).map(function (r) {
                    return [esc(r.path), esc(fmtV.lcp(r.lcp_ms)), esc(fmtV.inp(r.inp_ms)), esc(fmtV.cls(r.cls))];
                }));
                break;
            case 'urls':
                var plist = function (rows, title, withStatus) {
                    var mx = Math.max.apply(null, (rows || []).map(function (r) { return r.requests; }).concat([1]));
                    return '<h4 class="smcd-sub">' + esc(title) + '</h4>' + ((rows || []).length ? table([{h: ctx.t('page')}].concat(withStatus ? [{h: ctx.t('code')}] : []).concat([{h: ctx.t('requests'), r: 1}]), rows.map(function (r, i) {
                        return [esc(r.path)].concat(withStatus ? ['<span class="smcd-chip" style="--c:' + (r.status >= 500 ? 'var(--bad)' : 'var(--warn)') + '">' + esc(r.status) + '</span>'] : [])
                            .concat([bar(r.requests, mx, i) + esc(ctx.int(r.requests))]);
                    })) : empty(ctx));
                };
                body = plist(d.top, ctx.t('most_requested'), false) + '<div class="smcd-two"><div>' + plist(d.not_found, ctx.t('not_found_404'), false)
                    + '</div><div>' + plist(d.server_errors, ctx.t('server_errors_5xx'), true) + '</div></div>'
                    + (d.limited ? '<p class="smcd-warn" style="color:var(--ink3)">' + esc(ctx.t('last_n_days', 30)) + '</p>' : '');
                break;
            case 'errors':
                var tt = d.totals || {};
                body = stats([[ctx.t('errors_4xx'), ctx.int(tt.c4xx)], [ctx.t('errors_5xx'), ctx.int(tt.c5xx), ctx.t('pct_5xx', ctx.pct(tt.pct_5xx || 0))]])
                    + table([{h: ctx.t('code')}, {h: ctx.t('requests'), r: 1}], (d.status || []).map(function (r) {
                        return ['<span class="smcd-chip" style="--c:' + (r.code >= 500 ? 'var(--bad)' : 'var(--warn)') + '">' + esc(r.code) + '</span>', esc(ctx.int(r.requests))];
                    }));
                break;
            default:
                var to = d.totals || {}, days = d.days || [];
                body = stats([[ctx.t('requests'), ctx.compact(to.requests)], [ctx.t('cached'), ctx.pct(to.cached_pct || 0), bytes(to.saved_bytes) + ' ' + ctx.t('saved')],
                    [ctx.t('page_views'), ctx.compact(to.page_views)], [ctx.t('uniques'), ctx.compact(to.uniques)], [ctx.t('threats'), ctx.int(to.threats)]])
                    + '<div class="smcd-cbox"><svg class="smcd-chart" data-role="cfchart"></svg></div>';
            }
            body += stamp(d, ctx);
        }
        tabbed(sec, 'cloudflare', Object.assign({}, d, {tab: tab}), ctx, body);
        var svg = sec.querySelector('[data-role=cfchart]');
        if (svg) {
            var dd = d.days || [];
            charts.fit(svg, ctx.calm, function (z) {
                charts.stacked(svg, ctx.root, Object.assign({buckets: dd.map(function (x) { return x.date; }), ax: ctx.compact, fmt: ctx.int,
                    label: function (b) { return ctx.bucketLabel(b, 'day'); },
                    series: [{label: ctx.t('cached'), values: dd.map(function (x) { return x.cached; })}, {label: ctx.t('not_cached'), values: dd.map(function (x) { return x.requests - x.cached; })}]}, z));
            });
        }
    };

    // ---------- Search Console (1.12.0): SeoLite's last Google pull, its own store choice ("tab:store" in the tab pref) ----------
    R.gsc = function (sec, d, ctx) {
        var tab = d.tab || 'pages', store = +d.store || 0, stores = d.stores || [], body;
        var open = ctx.urls.gsc ? '<a class="smcd-gsclink" href="' + esc(ctx.urls.gsc) + '">' + esc(ctx.t('open_gsc')) + ' <i class="ri-arrow-right-up-line"></i></a>' : '';
        var pick = stores.length > 1 ? '<select class="smcd-select smcd-gscstore" data-role="gscstore" aria-label="' + esc(ctx.t('store')) + '"><option value="0">'
            + esc(ctx.t('all_stores')) + '</option>' + stores.map(function (s) {
                return '<option value="' + esc(s.id) + '"' + (s.id === store ? ' selected' : '') + '>' + esc(s.name) + '</option>';
            }).join('') + '</select>' : '';
        if (d.empty) {
            var set = d.empty === 'gsc_off' && ctx.urls.gsc_settings ? '<br><a href="' + esc(ctx.urls.gsc_settings) + '">' + esc(ctx.t('open_settings')) + ' →</a>' : '';
            body = '<p class="smcd-state">' + esc(ctx.t('e_' + d.empty)) + set + '</p>';
        } else {
            var tt = d.totals || {}, rows = d.rows || [], max = Math.max.apply(null, rows.map(function (r) { return r.clicks; }).concat([1]));
            var day = function (ymd) { return ctx.dateShort(ymd + 'T12:00:00Z'); };
            var cols = function (first) {
                return [{h: first}, {h: ctx.t('clicks'), r: 1}, {h: ctx.t('impressions'), r: 1}, {h: ctx.t('ctr'), r: 1}, {h: ctx.t('position_short'), r: 1}];
            };
            var nums = function (r, i) { return [bar(r.clicks, max, i) + esc(ctx.int(r.clicks)), esc(ctx.int(r.impressions)), esc(ctx.pct(r.ctr_pct)), esc(ctx.num1(r.position))]; };
            body = stats([[ctx.t('clicks'), ctx.int(tt.clicks)], [ctx.t('impressions'), ctx.int(tt.impressions)], [ctx.t('ctr'), ctx.pct(tt.ctr_pct || 0)],
                [ctx.t('avg_position'), ctx.num1(tt.position)]]);
            if (tab === 'queries') {
                body += rows.length ? table(cols(ctx.t('search_query')), rows.map(function (r, i) { return [esc(r.query)].concat(nums(r, i)); })) : empty(ctx, 'gsc_no_rows');
            } else {
                body += rows.length ? table(cols(ctx.t('page')), rows.map(function (r, i) {
                    var path = String(r.url).replace(/^https?:\/\/[^/]+/, '') || '/';
                    return ['<a href="' + esc(r.url) + '" target="_blank" rel="noopener noreferrer" title="' + esc(r.url) + '">' + esc(path) + '</a>'
                        + (r.opportunity && tab === 'pages' ? ' <span class="smcd-chip" style="--c:var(--warn)">' + esc(ctx.t('opportunity')) + '</span>' : '')
                        + '<br><small>' + esc([r.type ? ctx.t('gt_' + r.type) : '', store ? '' : r.store_code].filter(Boolean).join(' · ')) + '</small>'].concat(nums(r, i));
                })) : empty(ctx, tab === 'opportunities' ? 'gsc_no_opp' : 'gsc_no_rows');
                if (tab === 'opportunities') { body += '<p class="smcd-warn" style="color:var(--ink3)">' + esc(ctx.t('gsc_opp_note', 5, 20, ctx.pct(d.opportunity_ctr_pct))) + '</p>'; }
            }
            body += '<p class="smcd-warn" style="color:var(--ink3)">' + esc(ctx.t('gsc_range', day(d.from), day(d.to))) + ' · ' + esc(ctx.t('updated_at', ctx.ago(d.fetched_at)))
                + (ctx.urls.gsc ? ' · <a href="' + esc(ctx.urls.gsc) + '">' + esc(ctx.t('gsc_all_pages')) + ' →</a>' : '') + '</p>';
        }
        tabbed(sec, 'gsc', Object.assign({}, d, {tab: tab}), ctx, body, '<span class="smcd-gschead">' + pick + open + '</span>');
        var opp = sec.querySelector('[data-role=ctabs] [data-tab=opportunities]');
        if (opp && d.opportunities) { opp.insertAdjacentHTML('beforeend', ' <small>' + esc(ctx.int(d.opportunities)) + '</small>'); }
        var sel = sec.querySelector('[data-role=gscstore]');
        if (sel) { sel.addEventListener('change', function () { ctx.setTab('gsc', tab + ':' + (+sel.value || 0)); ctx.reload('gsc'); }); }
    };

    // ---------- advanced reports ----------
    var RTABS = ['stores', 'categories', 'customers', 'payments', 'cart', 'retention', 'refunds', 'shipping'];

    function legend(series) {
        return '<div class="smcd-legend">' + series.map(function (se, k) {
            return '<span><i style="background:' + (k < 5 ? 'var(--c' + (k + 1) + ')' : 'var(--muted)') + ';height:10px;width:10px;border-radius:3px"></i>' + esc(se.label) + '</span>';
        }).join('') + '</div>';
    }

    var CBOX = '<div class="smcd-cbox"><svg class="smcd-chart" data-role="chart"></svg></div>';

    R.reports = function (sec, d, ctx) {
        var tab = d.tab || 'stores', range = d.range || '12m';
        var label = function (b) { return /Q\d$/.test(b) ? b.replace('-', ' ') : ctx.bucketLabel(b, 'month'); };
        var head = '<h3><span>' + esc(ctx.t('c_reports')) + '</span><span class="smcd-mtabs" data-role="range"><i class="smcd-pill"></i>'
            + ['6m', '12m', '3y'].map(function (r) { return '<button type="button" data-tab="' + r + '"' + (r === range ? ' class="on"' : '') + '>' + esc(ctx.t('rr_' + r)) + '</button>'; }).join('')
            + '</span></h3><div class="smcd-tabs" data-role="rtabs" style="margin-top:6px"><i class="smcd-ink"></i>' + RTABS.map(function (tb) {
                return '<button type="button" data-tab="' + tb + '"' + (tb === tab ? ' class="on"' : '') + '>' + esc(ctx.t('r_' + tb)) + '</button>';
            }).join('') + '</div>';
        var body = '', after = null;
        switch (tab) {
        case 'stores':
            var ss = (d.series || []).map(function (se) { return {label: se.key === 'other' ? ctx.t('other_stores') : se.label, values: se.values}; });
            body = CBOX + legend(ss);
            after = function (svg, z) { charts.stacked(svg, ctx.root, Object.assign({buckets: d.buckets, series: ss, fmt: ctx.money, ax: ctx.compact, label: label}, z)); };
            break;
        case 'customers':
            var cs = (d.series || []).map(function (se) { return {label: ctx.t({'new': 'r_new', returning: 'r_returning', guests: 'r_guests'}[se.key] || se.key), values: se.values}; });
            body = CBOX + legend(cs);
            after = function (svg, z) { charts.stacked(svg, ctx.root, Object.assign({buckets: d.buckets, series: cs, fmt: function (v) { return ctx.t('orders_n', ctx.int(v)); }, ax: ctx.int, label: label}, z)); };
            break;
        case 'refunds':
        case 'shipping':
            var ls = (d.series || []).map(function (se) { return {label: ctx.t('s_' + se.key), values: se.values}; });
            var pctTab = tab === 'refunds';
            body = CBOX + legend(ls);
            after = function (svg, z) {
                charts.lines(svg, ctx.root, Object.assign({buckets: d.buckets, series: ls, label: label,
                    fmt: function (v) { return pctTab ? ctx.pct(v) : ctx.t('days_n', ctx.num1(v)); }, ax: function (v) { return pctTab ? ctx.pct(v) : ctx.num1(v); }}, z));
            };
            break;
        case 'categories':
            var rows = d.rows || [], max = Math.max.apply(null, rows.map(function (r) { return r.value; }).concat([1]));
            body = rows.length ? table([{h: ctx.t('category')}, {h: ctx.t('share'), r: 1}, {h: ctx.t('value'), r: 1}, {h: ctx.t('vs_before'), r: 1}], rows.map(function (r, i) {
                var dl = r.delta_pct === null ? '—' : '<span class="' + (r.delta_pct >= 0 ? 'smcd-up' : 'smcd-down') + '">' + (r.delta_pct >= 0 ? '+' : '−') + esc(ctx.pct(Math.abs(r.delta_pct))) + '</span>';
                return [esc(r.name), esc(ctx.pct(r.share_pct)), bar(r.value, max, i) + '<b>' + esc(ctx.money(r.value)) + '</b>', dl];
            })) : empty(ctx);
            break;
        case 'payments':
            var pr = d.rows || [], pm = Math.max.apply(null, pr.map(function (r) { return r.sales; }).concat([1]));
            body = (pr.length ? table([{h: ctx.t('method')}, {h: ctx.t('share'), r: 1}, {h: ctx.t('aov'), r: 1}, {h: ctx.t('total'), r: 1}], pr.map(function (r, i) {
                return [payIcon(r.method) + esc(r.title) + '<br><small>' + esc(r.method) + '</small>', esc(ctx.pct(r.share_pct)), esc(ctx.money(r.aov)), bar(r.sales, pm, i) + '<b>' + esc(ctx.money(r.sales)) + '</b>'];
            })) : empty(ctx)) + (d.refusal ? '<p class="smcd-state">' + esc(ctx.t('refusal', ctx.int(d.refusal.failed), ctx.pct(d.refusal.share_pct))) + '</p>' : '');
            break;
        case 'cart':
            var st = d.steps || [], first = (st[0] || {}).n || 0;
            body = '<p class="smcd-state">' + esc(ctx.t('last_n_days', d.days || 30)) + (first ? ' · ' + esc(ctx.t('cart_conversion', ctx.pct(((st[st.length - 1] || {}).n || 0) / first * 100))) : '') + '</p>'
                + (first ? '<div class="smcd-fun">' + st.map(function (sp, i) {
                    var prev = i ? st[i - 1].n : 0;
                    return '<div class="smcd-fs"><span>' + esc(ctx.t('f_' + sp.key)) + '</span><div>' + fbar(sp.n, first, i * 90, ctx) + '</div>'
                        + '<span class="dr">' + (i && prev ? esc(ctx.t('step_of', ctx.pct(Math.min(100, sp.n / prev * 100)), ctx.t('f_' + st[i - 1].key))) : '') + '</span></div>';
                }).join('') + '</div>' : empty(ctx));
            break;
        case 'retention':
            var rr = d.rows || [];
            body = rr.length ? '<table class="smcd-coh"><thead><tr><th>' + esc(ctx.t('first_order')) + '</th><th>' + esc(ctx.t('customers_n')) + '</th>'
                + [1, 2, 3, 4, 5].map(function (m) { return '<th>' + esc(ctx.t('month_n', m)) + '</th>'; }).join('') + '</tr></thead><tbody>'
                + rr.map(function (r, i) {
                    return '<tr><td class="lab">' + esc(ctx.monthName(r.cohort)) + '</td><td class="lab num">' + esc(ctx.int(r.customers)) + '</td>' + r.pct.map(function (v, k) {
                        if (v === null) { return '<td></td>'; }
                        return '<td style="background:color-mix(in srgb,var(--c1) ' + Math.round(Math.min(95, v * 2.5)) + '%,var(--track));color:' + (v >= 30 ? '#fff' : 'var(--ink)') + ';animation-delay:' + ((i * 5 + k) * 25) + 'ms">' + esc(ctx.pct(v)) + '</td>';
                    }).join('') + '</tr>';
                }).join('') + '</tbody></table><p class="smcd-warn" style="color:var(--ink3)">' + esc(ctx.t('retention_note')) + '</p>' : empty(ctx);
            break;
        }
        sec.innerHTML = head + '<div class="smcd-pane">' + body + '</div>' + warnings(d.warnings, ctx);
        if (after) {
            var svg = sec.querySelector('[data-role=chart]');
            charts.fit(svg, ctx.calm, function (z) { after(svg, z); });
        }
        ctx.tabs(sec.querySelector('[data-role=rtabs]'), function (tb) { ctx.setTab('reports', tb + ':' + range); ctx.reload('reports'); });
        ctx.tabs(sec.querySelector('[data-role=range]'), function (r) { ctx.setTab('reports', tab + ':' + r); ctx.reload('reports'); });
    };

    return {render: R, count: count, TABS: TABS};
});
