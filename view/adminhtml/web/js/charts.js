/**
 * SMCstylus_Dashboard – hand-drawn SVG charts (no chart library).
 *
 * Colours come from the theme's CSS variables at render time; every chart re-renders on theme change.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
define([], function () {
    'use strict';

    var NS = 'http://www.w3.org/2000/svg';
    var tip = null;

    function el(tag, attrs, parent) {
        var e = document.createElementNS(NS, tag);
        Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); });
        if (parent) { parent.appendChild(e); }
        return e;
    }

    /** Escapes text for HTML (all data from the server goes through this before innerHTML). */
    function esc(v) {
        return String(v === null || v === undefined ? '' : v).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }

    function css(root, name) {
        return getComputedStyle(root).getPropertyValue(name).trim();
    }

    function showTip(e, html) {
        if (!tip) {
            tip = document.createElement('div');
            tip.className = 'smcd-tip';
            document.body.appendChild(tip);
        }
        tip.innerHTML = html;
        tip.style.opacity = 1;
        var x = Math.min(e.clientX + 14, window.innerWidth - tip.offsetWidth - 8);
        tip.style.left = x + 'px';
        tip.style.top = Math.max(8, e.clientY - 12 - tip.offsetHeight) + 'px';
    }

    function hideTip() {
        if (tip) { tip.style.opacity = 0; }
    }

    /** Smooth path through points (Catmull-Rom → Bézier). */
    function smooth(p) {
        if (!p.length) { return ''; }
        var d = 'M' + p[0][0] + ',' + p[0][1];
        for (var i = 0; i < p.length - 1; i++) {
            var p0 = p[i - 1] || p[i], p1 = p[i], p2 = p[i + 1], p3 = p[i + 2] || p2;
            d += 'C' + (p1[0] + (p2[0] - p0[0]) / 6).toFixed(1) + ',' + (p1[1] + (p2[1] - p0[1]) / 6).toFixed(1) + ' '
                + (p2[0] - (p3[0] - p1[0]) / 6).toFixed(1) + ',' + (p2[1] - (p3[1] - p1[1]) / 6).toFixed(1) + ' '
                + p2[0].toFixed(1) + ',' + p2[1].toFixed(1);
        }
        return d;
    }

    function niceMax(v) {
        if (v <= 0) { return 1; }
        var p = Math.pow(10, Math.floor(Math.log10(v))), n = v / p;
        return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10) * p;
    }

    function drawIn(path, calm) {
        if (calm) { return; }
        var len = path.getTotalLength();
        path.style.strokeDasharray = len;
        path.style.strokeDashoffset = len;
        path.getBoundingClientRect();
        path.style.transition = 'stroke-dashoffset 1.6s cubic-bezier(.23,1,.32,1)';
        path.style.strokeDashoffset = 0;
    }

    /**
     * Area chart of the current period with the previous one dashed, crosshair tooltip.
     * o: {current:[{t,v}], previous:[{t,v}], fmt(v), ax(v), label(t), calm}
     */
    function area(svg, root, o) {
        svg.innerHTML = '';
        var W = 720, H = 300, L = 46, B = 26, T = 14, cur = o.current, prev = o.previous, n = cur.length;
        svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
        if (!n) { return; }
        var all = cur.concat(prev).map(function (p) { return p.v; });
        var mx = niceMax(Math.max.apply(null, all.concat([0])));
        var x = function (i) { return n === 1 ? (L + W) / 2 : L + i * (W - L - 6) / (n - 1); };
        var y = function (v) { return T + (H - T - B) * (1 - v / mx); };
        var defs = el('defs', {}, svg), uid = 'g' + Math.random().toString(36).slice(2, 8);
        var g1 = el('linearGradient', {id: uid + 's', x1: 0, x2: 1, y1: 0, y2: 0}, defs);
        el('stop', {offset: 0, 'stop-color': css(root, '--a1')}, g1);
        el('stop', {offset: 1, 'stop-color': css(root, '--a2')}, g1);
        var g2 = el('linearGradient', {id: uid + 'f', x1: 0, x2: 0, y1: 0, y2: 1}, defs);
        el('stop', {offset: 0, 'stop-color': css(root, '--a2'), 'stop-opacity': 0.3}, g2);
        el('stop', {offset: 1, 'stop-color': css(root, '--a2'), 'stop-opacity': 0}, g2);
        for (var k = 0; k <= 4; k++) {
            var gv = mx / 4 * k;
            el('line', {x1: L, x2: W, y1: y(gv), y2: y(gv), stroke: css(root, '--grid')}, svg);
            el('text', {x: L - 10, y: y(gv) + 4, 'text-anchor': 'end', 'font-size': 11, fill: css(root, '--ink3')}, svg).textContent = o.ax(gv);
        }
        var ticks = [0, Math.round((n - 1) / 4), Math.round((n - 1) / 2), Math.round(3 * (n - 1) / 4), n - 1]
            .filter(function (v, i, a) { return a.indexOf(v) === i; });
        ticks.forEach(function (i, idx) {
            el('text', {x: x(i), y: H - 4, 'text-anchor': idx === 0 ? 'start' : (i === n - 1 ? 'end' : 'middle'),
                'font-size': 11, fill: css(root, '--ink3')}, svg).textContent = o.label(cur[i].t);
        });
        var pp = prev.map(function (p, i) { return [x(i), y(p.v)]; });
        var cp = cur.map(function (p, i) { return [x(i), y(p.v)]; });
        el('path', {d: smooth(pp), fill: 'none', stroke: css(root, '--muted'), 'stroke-width': 1.6, 'stroke-dasharray': '4 5'}, svg);
        var areaPath = el('path', {d: smooth(cp) + 'L' + x(n - 1) + ',' + y(0) + 'L' + x(0) + ',' + y(0) + 'Z', fill: 'url(#' + uid + 'f)'}, svg);
        var line = el('path', {d: smooth(cp), fill: 'none', stroke: 'url(#' + uid + 's)', 'stroke-width': 2.4, 'stroke-linecap': 'round'}, svg);
        if (+css(root, '--glow')) { line.setAttribute('style', 'filter:drop-shadow(0 0 6px ' + css(root, '--a2') + ')'); }
        drawIn(line, o.calm);
        if (!o.calm) { areaPath.style.opacity = 0; areaPath.style.transition = 'opacity 1s .6s'; requestAnimationFrame(function () { areaPath.style.opacity = 1; }); }
        var last = cp[n - 1];
        el('circle', {cx: last[0], cy: last[1], r: 10, fill: css(root, '--a2'), opacity: 0.18}, svg);
        el('circle', {cx: last[0], cy: last[1], r: 4.5, fill: css(root, '--a2'), stroke: css(root, '--bg'), 'stroke-width': 2}, svg);
        var ch = el('line', {y1: T, y2: H - B, stroke: css(root, '--ink'), 'stroke-opacity': 0.25, 'stroke-dasharray': '3 3', opacity: 0}, svg);
        var d1 = el('circle', {r: 5, fill: css(root, '--a1'), stroke: css(root, '--bg'), 'stroke-width': 2, opacity: 0}, svg);
        var hit = el('rect', {x: L, y: 0, width: W - L, height: H, fill: 'transparent'}, svg);
        hit.addEventListener('mousemove', function (e) {
            var r = svg.getBoundingClientRect(), px = (e.clientX - r.left) * W / r.width;
            var i = Math.max(0, Math.min(n - 1, Math.round((px - L) / (W - L - 6) * (n - 1))));
            ch.setAttribute('x1', x(i)); ch.setAttribute('x2', x(i)); ch.setAttribute('opacity', 1);
            d1.setAttribute('cx', x(i)); d1.setAttribute('cy', y(cur[i].v)); d1.setAttribute('opacity', 1);
            var pv = prev[i] ? prev[i].v : null;
            var pct = pv ? Math.round((cur[i].v / pv - 1) * 100) : null;
            showTip(e, '<b>' + esc(o.label(cur[i].t, true)) + '</b><br>' + esc(o.fmt(cur[i].v))
                + (pv !== null ? '<br><span style="opacity:.65">' + esc(o.prevLabel) + ': ' + esc(o.fmt(pv))
                + (pct !== null ? ' · ' + (pct > 0 ? '+' : '') + pct + '%' : '') + '</span>' : ''));
        });
        hit.addEventListener('mouseleave', function () { ch.setAttribute('opacity', 0); d1.setAttribute('opacity', 0); hideTip(); });
    }

    /** Progress ring with a faint projection arc. */
    function ring(svg, root, o) {
        svg.innerHTML = '';
        var c = 85, R = 70, sw = 13, C = 2 * Math.PI * R, defs = el('defs', {}, svg), uid = 'r' + Math.random().toString(36).slice(2, 8);
        var g = el('linearGradient', {id: uid, x1: 0, y1: 0, x2: 1, y2: 1}, defs);
        el('stop', {offset: 0, 'stop-color': css(root, '--a1')}, g);
        el('stop', {offset: 1, 'stop-color': css(root, '--a2')}, g);
        el('circle', {cx: c, cy: c, r: R, fill: 'none', stroke: css(root, '--track'), 'stroke-width': sw}, svg);
        el('circle', {cx: c, cy: c, r: R, fill: 'none', stroke: css(root, '--a2'), 'stroke-opacity': 0.22, 'stroke-width': sw,
            'stroke-dasharray': (C * Math.min(o.projection, 1)) + ' ' + C, 'stroke-linecap': 'round', transform: 'rotate(-90 ' + c + ' ' + c + ')'}, svg);
        var a = el('circle', {cx: c, cy: c, r: R, fill: 'none', stroke: 'url(#' + uid + ')', 'stroke-width': sw, 'stroke-linecap': 'round',
            'stroke-dasharray': C + ' ' + C, 'stroke-dashoffset': C, transform: 'rotate(-90 ' + c + ' ' + c + ')'}, svg);
        var target = C * (1 - Math.min(o.value, 1));
        if (o.calm) {
            a.setAttribute('stroke-dashoffset', target);
        } else {
            a.getBoundingClientRect();
            a.style.transition = 'stroke-dashoffset 1.6s cubic-bezier(.23,1,.32,1) .2s';
            requestAnimationFrame(function () { a.setAttribute('stroke-dashoffset', target); });
        }
        el('text', {x: c, y: c + 6, 'text-anchor': 'middle', 'font-size': 34, 'font-weight': 600, fill: css(root, '--ink')}, svg).textContent = o.center;
        el('text', {x: c, y: c + 26, 'text-anchor': 'middle', 'font-size': 11, fill: css(root, '--ink3')}, svg).textContent = o.sub;
    }

    /** Small trend line. */
    function spark(svg, root, values) {
        svg.innerHTML = '';
        if (values.length < 2) { return; }
        var mx = Math.max.apply(null, values), mn = Math.min.apply(null, values), w = 70, h = 22;
        el('path', {d: smooth(values.map(function (v, i) { return [i * w / (values.length - 1), h - 2 - (v - mn) / (mx - mn || 1) * (h - 4)]; })),
            fill: 'none', stroke: css(root, '--a1'), 'stroke-width': 1.6, 'vector-effect': 'non-scaling-stroke'}, svg);
    }

    /** Line between the flow nodes with travelling particles. */
    function flowLine(svg, root, x0, x1, calm) {
        svg.innerHTML = '';
        el('line', {x1: x0, x2: x1, y1: 10, y2: 10, stroke: css(root, '--muted'), 'stroke-width': 1.5}, svg);
        if (calm || x1 <= x0) { return; }
        for (var k = 0; k < 6; k++) {
            var c = el('circle', {r: 2.5, cy: 10, fill: css(root, '--a1')}, svg);
            el('animate', {attributeName: 'cx', from: x0, to: x1, dur: '4.5s', begin: (-k * 0.75) + 's', repeatCount: 'indefinite'}, c);
            el('animate', {attributeName: 'opacity', values: '0;1;1;0', dur: '4.5s', begin: (-k * 0.75) + 's', repeatCount: 'indefinite'}, c);
        }
    }

    var land = null;

    function landAt(lon, lat) {
        var r = Math.floor((90 - lat) / land.step), c = Math.floor((lon + 180) / land.step);
        if (r < 0 || r >= land.h || c < 0 || c >= land.w) { return false; }
        var n = r * land.w + c;
        return (land.bits.charCodeAt(n >> 3) >> (n & 7)) & 1;
    }

    /**
     * Dot-matrix map with glowing hubs; mouse wheel zooms, drag pans, double click resets.
     * o: {countries:[{iso2,name,orders,sales,lon,lat}], viewport, fmtSales(v), ordersLabel(n), calm, dotsUrl}
     */
    function map(svg, root, o) {
        var start = o.viewport, view = Object.assign({}, start), W = 520;
        function render() {
            svg.innerHTML = '';
            var lonSpan = view.max_lon - view.min_lon, latSpan = view.max_lat - view.min_lat;
            var mid = (view.max_lat + view.min_lat) / 2 * Math.PI / 180;
            var H = Math.round(Math.max(220, Math.min(420, W * latSpan / (lonSpan * Math.max(0.35, Math.cos(mid))))));
            svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
            var px = function (lon) { return (lon - view.min_lon) / lonSpan * W; };
            var py = function (lat) { return (view.max_lat - lat) / latSpan * H; };
            var step = 7, dots = el('g', {}, svg), muted = css(root, '--muted');
            for (var X = step / 2; X < W; X += step) {
                for (var Y = step / 2; Y < H; Y += step) {
                    var lon = view.min_lon + X / W * lonSpan, lat = view.max_lat - Y / H * latSpan;
                    if (landAt(lon, lat)) { el('circle', {cx: X.toFixed(1), cy: Y.toFixed(1), r: 1.5, fill: muted}, dots); }
                }
            }
            var defs = el('defs', {}, svg), uid = 'm' + Math.random().toString(36).slice(2, 8);
            var rg = el('radialGradient', {id: uid}, defs);
            el('stop', {offset: 0, 'stop-color': css(root, '--a1'), 'stop-opacity': 0.55}, rg);
            el('stop', {offset: 1, 'stop-color': css(root, '--a1'), 'stop-opacity': 0}, rg);
            var maxSales = Math.max.apply(null, o.countries.map(function (c) { return c.sales; }).concat([1]));
            o.countries.forEach(function (c, idx) {
                if (c.lon === null) { return; }
                var X = px(c.lon), Y = py(c.lat), R = 10 + 26 * Math.sqrt(c.sales / maxSales);
                if (X < -R || X > W + R || Y < -R || Y > H + R) { return; }
                el('circle', {cx: X, cy: Y, r: R * 1.6, fill: 'url(#' + uid + ')'}, svg);
                var ring = el('circle', {cx: X, cy: Y, r: 5, fill: 'none', stroke: css(root, '--a2'), 'stroke-width': 1.5}, svg);
                if (!o.calm) {
                    el('animate', {attributeName: 'r', from: 5, to: R, dur: '2.6s', begin: (idx * 0.4 % 2.6) + 's', repeatCount: 'indefinite'}, ring);
                    el('animate', {attributeName: 'opacity', from: 0.9, to: 0, dur: '2.6s', begin: (idx * 0.4 % 2.6) + 's', repeatCount: 'indefinite'}, ring);
                }
                el('circle', {cx: X, cy: Y, r: 5, fill: css(root, '--a2'), stroke: css(root, '--bg'), 'stroke-width': 2}, svg);
                var hit = el('circle', {cx: X, cy: Y, r: Math.max(R, 12), fill: 'transparent', style: 'cursor:pointer'}, svg);
                hit.addEventListener('mousemove', function (e) { showTip(e, '<b>' + esc(c.name) + '</b><br>' + esc(o.fmtSales(c.sales)) + ' · ' + esc(o.ordersLabel(c.orders))); });
                hit.addEventListener('mouseleave', hideTip);
            });
        }
        function zoom(f, cx, cy) {
            var lonSpan = view.max_lon - view.min_lon, latSpan = view.max_lat - view.min_lat;
            var nl = Math.min(360, Math.max(8, lonSpan * f)), nt = Math.min(170, Math.max(5, latSpan * f));
            var lon = view.min_lon + cx * lonSpan, lat = view.max_lat - cy * latSpan;
            view = {min_lon: lon - cx * nl, max_lon: lon - cx * nl + nl, max_lat: lat + cy * nt, min_lat: lat + cy * nt - nt};
            render();
        }
        svg.addEventListener('wheel', function (e) {
            e.preventDefault();
            var r = svg.getBoundingClientRect();
            zoom(e.deltaY > 0 ? 1.25 : 0.8, (e.clientX - r.left) / r.width, (e.clientY - r.top) / r.height);
        }, {passive: false});
        var drag = null, frame = 0;
        svg.addEventListener('pointerdown', function (e) { drag = {x: e.clientX, y: e.clientY, v: Object.assign({}, view)}; svg.setPointerCapture(e.pointerId); svg.style.cursor = 'grabbing'; });
        svg.addEventListener('pointermove', function (e) {
            if (!drag) { return; }
            var r = svg.getBoundingClientRect(), v = drag.v;
            var dLon = (e.clientX - drag.x) / r.width * (v.max_lon - v.min_lon), dLat = (e.clientY - drag.y) / r.height * (v.max_lat - v.min_lat);
            view = {min_lon: v.min_lon - dLon, max_lon: v.max_lon - dLon, min_lat: v.min_lat + dLat, max_lat: v.max_lat + dLat};
            // at most one redraw per frame while dragging
            if (!frame) { frame = requestAnimationFrame(function () { frame = 0; render(); }); }
        });
        svg.addEventListener('pointerup', function () { drag = null; svg.style.cursor = 'grab'; });
        svg.addEventListener('dblclick', function () { view = Object.assign({}, start); render(); });
        svg.style.cursor = 'grab';
        svg.style.touchAction = 'none';
        if (land) {
            render();
            return;
        }
        fetch(o.dotsUrl).then(function (r) { return r.json(); }).then(function (d) {
            land = {step: d.step, w: d.w, h: d.h, bits: atob(d.bits)};
            render();
        });
    }

    /**
     * Bottom labels that would run into each other are turned: 45 degrees, or 90 when the slots are very narrow.
     * Returns the room they need under the plot and a function drawing one label at x.
     */
    function xAxis(svg, root, texts, slot, H) {
        var wide = Math.max.apply(null, texts.map(function (t) { return String(t).length; }).concat([0])) * 6.2;
        var rot = wide <= slot * 0.9 ? 0 : (slot >= 20 ? 45 : 90);
        var B = rot ? Math.ceil(wide * (rot === 90 ? 1 : 0.72)) + 16 : 26;
        return {B: B, draw: function (x, text) {
            var a = rot ? {x: x, y: H - B + 14, 'text-anchor': 'end', transform: 'rotate(-' + rot + ' ' + x + ' ' + (H - B + 14) + ')'} : {x: x, y: H - 6, 'text-anchor': 'middle'};
            a['font-size'] = 11; a.fill = css(root, '--ink3');
            el('text', a, svg).textContent = text;
        }};
    }

    /** Stacked bars, one colour per series (--c1..--c6), tooltip per segment. o: {buckets, series:[{label, values}], fmt, calm} */
    function stacked(svg, root, o) {
        svg.innerHTML = '';
        // o.W / o.H draw at the real size of a small chart, so its labels keep their pixel size
        var W = o.W || 1100, H = o.H || 300, L = 56, T = 10, n = o.buckets.length;
        svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
        var axis = xAxis(svg, root, o.buckets.map(function (b) { return o.label(b); }), (W - L) / Math.max(n, 1), H), B = axis.B;
        var tot = o.buckets.map(function (b, i) { return o.series.reduce(function (a, se) { return a + (+se.values[i] || 0); }, 0); });
        var mx = niceMax(Math.max.apply(null, tot.concat([0])));
        var y = function (v) { return T + (H - T - B) * (1 - v / mx); }, gw = (W - L) / n, bw = Math.min(46, gw * 0.56);
        for (var k = 0; k <= 4; k++) {
            var gv = mx / 4 * k;
            el('line', {x1: L, x2: W, y1: y(gv), y2: y(gv), stroke: css(root, '--grid')}, svg);
            el('text', {x: L - 10, y: y(gv) + 4, 'text-anchor': 'end', 'font-size': 11, fill: css(root, '--ink3')}, svg).textContent = o.ax(gv);
        }
        o.buckets.forEach(function (lb, i) {
            var acc = 0, x = L + i * gw + (gw - bw) / 2, g = el('g', {}, svg);
            if (!o.calm) {
                g.style.transformOrigin = '0 ' + y(0) + 'px';
                g.style.transform = 'scaleY(0)';
                g.style.transition = 'transform .9s cubic-bezier(.23,1,.32,1) ' + (i * 40) + 'ms';
                requestAnimationFrame(function () { requestAnimationFrame(function () { g.style.transform = 'none'; }); });
            }
            o.series.forEach(function (se, k) {
                var v = +se.values[i] || 0;
                if (v <= 0) { return; }
                var y0 = y(acc), y1 = y(acc + v);
                acc += v;
                var r = el('rect', {x: x, y: y1 + 1, width: bw, height: Math.max(0, y0 - y1 - 2), rx: 2, fill: css(root, k < 5 ? '--c' + (k + 1) : '--muted')}, g);
                r.addEventListener('mousemove', function (e) {
                    showTip(e, '<b>' + esc(o.label(lb)) + ' · ' + esc(se.label) + '</b><br>' + esc(o.fmt(v)) + (tot[i] ? ' · ' + Math.round(v / tot[i] * 100) + '%' : ''));
                });
                r.addEventListener('mouseleave', hideTip);
            });
            axis.draw(x + bw / 2, o.label(lb));
        });
    }

    /**
     * Target against reached, one pair per bucket (1.13.0): the target as an outlined bar, the reached part filled over it
     * (--good once the target is met). o: {buckets, target:[], actual:[] (null = still to come), label, fmt, ax, W, H, calm, tLabel, aLabel}
     */
    function versus(svg, root, o) {
        svg.innerHTML = '';
        var W = o.W || 520, H = o.H || 170, L = 46, T = 8, n = o.buckets.length;
        svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
        var axis = xAxis(svg, root, o.buckets.map(function (b) { return o.label(b); }), (W - L) / Math.max(n, 1), H), B = axis.B;
        var mx = niceMax(Math.max.apply(null, o.target.concat(o.actual).map(function (v) { return +v || 0; }).concat([0])));
        var y = function (v) { return T + (H - T - B) * (1 - v / mx); }, gw = (W - L) / n, bw = Math.min(26, gw * 0.62);
        for (var k = 0; k <= 2; k++) {
            var gv = mx / 2 * k;
            el('line', {x1: L, x2: W, y1: y(gv), y2: y(gv), stroke: css(root, '--grid')}, svg);
            el('text', {x: L - 8, y: y(gv) + 4, 'text-anchor': 'end', 'font-size': 11, fill: css(root, '--ink3')}, svg).textContent = o.ax(gv);
        }
        o.buckets.forEach(function (b, i) {
            var x = L + i * gw + (gw - bw) / 2, t = o.target[i], a = o.actual[i], g = el('g', {}, svg);
            if (t) { el('rect', {x: x, y: y(t), width: bw, height: Math.max(0, y(0) - y(t)), rx: 3, fill: 'none', stroke: css(root, '--muted'), 'stroke-dasharray': '3 3'}, g); }
            if (a) {
                var r = el('rect', {x: x + 3, y: y(a), width: Math.max(1, bw - 6), height: Math.max(0, y(0) - y(a)), rx: 2, fill: css(root, t && a >= t ? '--good' : '--a2')}, g);
                if (!o.calm) {
                    r.style.transformOrigin = '0 ' + y(0) + 'px';
                    r.style.transform = 'scaleY(0)';
                    r.style.transition = 'transform .9s cubic-bezier(.23,1,.32,1) ' + (i * 40) + 'ms';
                    requestAnimationFrame(function () { requestAnimationFrame(function () { r.style.transform = 'none'; }); });
                }
            }
            var hit = el('rect', {x: L + i * gw, y: 0, width: gw, height: H - B, fill: 'transparent'}, g);
            hit.addEventListener('mousemove', function (e) {
                showTip(e, '<b>' + esc(o.label(b, true)) + '</b><br>' + esc(o.tLabel) + ': ' + (t ? esc(o.fmt(t)) : '—') + '<br>' + esc(o.aLabel) + ': '
                    + (a === null || a === undefined ? '—' : esc(o.fmt(a)) + (t ? ' · ' + Math.round(a / t * 100) + '%' : '')));
            });
            hit.addEventListener('mouseleave', hideTip);
            axis.draw(x + bw / 2, o.label(b));
        });
    }

    /** Several lines on one axis (same unit), points with tooltips. o: {buckets, series:[{label, values}], fmt, ax, label, calm} */
    function lines(svg, root, o) {
        svg.innerHTML = '';
        var W = 1100, H = 280, L = 56, T = 14, n = o.buckets.length;
        svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
        var axis = xAxis(svg, root, o.buckets.map(function (b) { return o.label(b); }), n > 1 ? (W - L - 20) / (n - 1) : W, H), B = axis.B;
        var all = [].concat.apply([], o.series.map(function (se) { return se.values.filter(function (v) { return v !== null; }); }));
        var mx = niceMax(Math.max.apply(null, all.concat([0])) * 1.1);
        var x = function (i) { return n === 1 ? (L + W) / 2 : L + i * (W - L - 20) / (n - 1); }, y = function (v) { return T + (H - T - B) * (1 - v / mx); };
        for (var k = 0; k <= 4; k++) {
            var gv = mx / 4 * k;
            el('line', {x1: L, x2: W, y1: y(gv), y2: y(gv), stroke: css(root, '--grid')}, svg);
            el('text', {x: L - 10, y: y(gv) + 4, 'text-anchor': 'end', 'font-size': 11, fill: css(root, '--ink3')}, svg).textContent = o.ax(gv);
        }
        o.buckets.forEach(function (lb, i) { axis.draw(x(i), o.label(lb)); });
        o.series.forEach(function (se, k) {
            var color = css(root, k < 5 ? '--c' + (k + 1) : '--muted'), pts = [];
            se.values.forEach(function (v, i) { if (v !== null) { pts.push([x(i), y(v), i]); } });
            if (!pts.length) { return; }
            // straight segments: a smoothed curve would dip below zero between points
            var path = el('path', {d: pts.map(function (q, i) { return (i ? 'L' : 'M') + q[0].toFixed(1) + ',' + q[1].toFixed(1); }).join(''), fill: 'none', stroke: color, 'stroke-width': 2.2, 'stroke-linecap': 'round', 'stroke-linejoin': 'round'}, svg);
            drawIn(path, o.calm);
            pts.forEach(function (p) {
                el('circle', {cx: p[0], cy: p[1], r: 4, fill: css(root, '--card') || '#fff', stroke: color, 'stroke-width': 2}, svg);
                var hit = el('circle', {cx: p[0], cy: p[1], r: 12, fill: 'transparent'}, svg);
                hit.addEventListener('mousemove', function (e) { showTip(e, '<b>' + esc(o.label(o.buckets[p[2]])) + ' · ' + esc(se.label) + '</b><br>' + esc(o.fmt(se.values[p[2]]))); });
                hit.addEventListener('mouseleave', hideTip);
            });
        });
    }

    return {el: el, esc: esc, css: css, stacked: stacked, versus: versus, lines: lines, showTip: showTip, hideTip: hideTip, area: area, ring: ring, spark: spark, flowLine: flowLine, map: map};
});
