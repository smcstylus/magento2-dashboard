/**
 * SMCstylus_Dashboard – row filling of the card grid (pure function, no DOM; checked by Test/check-layout.js).
 *
 * plan(items, cols) simulates the CSS grid auto-placement of `.smcd-bento` (grid-auto-flow:row, sparse) and
 * returns the cards whose span must change so that no row ends in a hole:
 *  1. stack rule: a `stack` card (sales) keeps its two rows only when its own span is 6, the next two
 *     visible cards are both 6 wide (target + kpis one above the other beside it) and it lands in column 1
 *     (after other cards in its row the stack would leave a hole under them); otherwise it takes one row;
 *  2. placement: a cursor (row, col) that never moves back; each card takes the first `span` free columns
 *     in `rows` rows at or after it, else the cursor goes to the start of the next row;
 *  3. fill: the last card whose top row is a row is widened over the free cells right of it (in all its rows).
 * Known limitation: a hole under a 1-row card beside a non-stack 2-row card, or right of a 2-row card whose
 * lower row is taken, is not filled; the stack rule keeps sales out of both cases.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
(function (factory) {
    'use strict';
    if (typeof define === 'function' && define.amd) {
        define([], factory);
    } else if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    }
}(function () {
    'use strict';

    /**
     * @param {Array<{id: string, span: number, rows: number, stack: boolean}>} items visible cards, DOM order
     * @param {number} [cols] grid columns, 12 by default
     * @return {Object<string, {span?: number, rows?: number}>} only the cards to change (new totals)
     */
    function plan(items, cols) {
        cols = cols || 12;
        var grid = [], placed = [], out = {}, r = 0, c = 0;

        function free(row, col, span, rows) {
            for (var y = row; y < row + rows; y++) {
                for (var x = col; x < col + span; x++) {
                    if (grid[y] && grid[y][x]) { return false; }
                }
            }
            return true;
        }
        function take(row, col, span, rows) {
            for (var y = row; y < row + rows; y++) {
                grid[y] = grid[y] || [];
                for (var x = col; x < col + span; x++) { grid[y][x] = true; }
            }
        }
        // the clamp and the 1-or-2 rows reading never trigger with this dashboard's spans; the caller must pass
        // the real `cols` and the BASE spans (inline overrides cleared), not the widened ones
        function width(it) {
            return Math.max(1, Math.min(cols, parseInt(it && it.span, 10) || 1));
        }

        /** First position at or after the cursor with `span` x `rows` free cells (does not move the cursor). */
        function spot(span, rows) {
            var y = r, x = c;
            while (x + span > cols || !free(y, x, span, rows)) {
                if (x + span > cols) { y++; x = 0; } else { x++; }
            }
            return [y, x];
        }

        items.forEach(function (it, i) {
            var span = width(it), rows = it.rows === 2 ? 2 : 1;
            if (it.stack && rows === 2 && !(span === 6 && items[i + 2] && width(items[i + 1]) === 6
                    && width(items[i + 2]) === 6)) {
                rows = 1;
            }
            var at = spot(span, rows);
            if (rows === 2 && it.stack && at[1] !== 0) {
                rows = 1;
                at = spot(span, rows); // a 1-row card may fit earlier, from the same cursor
            }
            r = at[0];
            c = at[1];
            take(r, c, span, rows);
            placed.push({it: it, row: r, col: c, span: span, rows: rows, grow: 0});
            c += span;
        });

        placed.forEach(function (p, i) {
            if (placed[i + 1] && placed[i + 1].row === p.row) { return; }
            var end = p.col + p.span;
            while (end + p.grow < cols && free(p.row, end + p.grow, 1, p.rows)) { p.grow++; }
            take(p.row, end, p.grow, p.rows);
        });

        placed.forEach(function (p) {
            var o = {};
            if (p.grow) { o.span = p.span + p.grow; }
            if (p.rows !== (p.it.rows === 2 ? 2 : 1)) { o.rows = p.rows; }
            if (o.span || o.rows) { out[p.it.id] = o; }
        });
        return out;
    }

    return {plan: plan};
}));
