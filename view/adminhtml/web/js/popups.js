/**
 * SMCstylus_Dashboard – pop-ups: active carts (Now card) and the review editor (Reviews card).
 *
 * Keyboard: Esc closes, Tab stays inside the pop-up, focus goes back to the element that opened it.
 * Every value from the server goes through esc() before it reaches innerHTML.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
define(['SMCstylus_Dashboard/js/charts'], function (charts) {
    'use strict';

    var esc = charts.esc, seq = 0;
    var FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';

    /** Opens an empty pop-up inside the dashboard (so it takes the theme); returns its body and close(). */
    function modal(ctx, title, cls, opener) {
        var id = 'smcd-mt-' + (++seq), wrap = document.createElement('div'), back = opener || document.activeElement;
        wrap.className = 'smcd-modal ' + cls;
        wrap.innerHTML = '<div class="smcd-mscrim" data-role="mclose"></div><div class="smcd-mbox" role="dialog" aria-modal="true" aria-labelledby="' + id + '" tabindex="-1">'
            + '<header class="smcd-mhead"><h2 id="' + id + '">' + esc(title) + '</h2><button type="button" class="smcd-mx" data-role="mclose" aria-label="' + esc(ctx.t('close'))
            + '" title="' + esc(ctx.t('close')) + '"><i class="ri-close-line"></i></button></header><div class="smcd-mbody" data-role="mbody"></div></div>';
        ctx.root.appendChild(wrap);
        document.documentElement.classList.add('smcd-noscroll');
        var box = wrap.querySelector('.smcd-mbox');
        function key(e) {
            if (e.key === 'Escape') { e.stopPropagation(); close(); return; }
            if (e.key !== 'Tab') { return; }
            var f = Array.prototype.filter.call(box.querySelectorAll(FOCUSABLE), function (n) { return n.offsetParent !== null; });
            if (!f.length) { e.preventDefault(); box.focus(); return; }
            var first = f[0], last = f[f.length - 1], a = document.activeElement;
            if (e.shiftKey && (a === first || a === box || !box.contains(a))) { e.preventDefault(); last.focus(); } else if (!e.shiftKey && (a === last || !box.contains(a))) { e.preventDefault(); first.focus(); }
        }
        function close() {
            document.removeEventListener('keydown', key, true);
            wrap.remove();
            if (!ctx.root.querySelector('.smcd-modal')) { document.documentElement.classList.remove('smcd-noscroll'); }
            var el = typeof back === 'function' ? back() : back; // a function when the opener may be redrawn meanwhile
            if (el && el.focus && document.contains(el)) { el.focus(); }
        }
        document.addEventListener('keydown', key, true);
        wrap.addEventListener('click', function (e) { if (e.target.closest('[data-role=mclose]')) { close(); } });
        requestAnimationFrame(function () { box.focus(); });
        return {wrap: wrap, box: box, body: wrap.querySelector('[data-role=mbody]'), close: close};
    }

    function state(text) { return '<p class="smcd-state">' + esc(text) + '</p>'; }
    function flag(iso, ctx) {
        return /^[A-Za-z]{2}$/.test(iso || '') ? '<img class="smcd-flag" src="' + esc(ctx.urls.flags + String(iso).toLowerCase() + '.svg') + '" alt="" width="16" height="12" loading="lazy">' : '';
    }
    function when(ctx, iso) { return iso ? esc(ctx.dateTime(iso)) + ' <small>(' + esc(ctx.ago(iso)) + ')</small>' : '—'; }

    // ---------- active carts ----------
    var WINDOWS = [['30m', 'w_30m'], ['24h', 'p_24h'], ['7d', 'p_7d'], ['30d', 'p_1m']];
    var STEPS = ['cart', 'email', 'address', 'shipping', 'payment'];

    function carts(ctx, opener) {
        var m = modal(ctx, ctx.t('active_carts'), 'smcd-mcarts', opener), st = {window: '30m', q: '', list: [], more: false, sel: null}, timer = null, gen = 0;
        m.body.innerHTML = '<div class="smcd-cw"><div class="smcd-cl"><div class="smcd-ctool">'
            + '<input type="search" class="smcd-in" data-role="q" placeholder="' + esc(ctx.t('search_carts')) + '" aria-label="' + esc(ctx.t('search_carts')) + '" maxlength="64">'
            + '<span class="smcd-mtabs" data-role="win"><i class="smcd-pill"></i>' + WINDOWS.map(function (w) {
                return '<button type="button" data-tab="' + w[0] + '"' + (w[0] === st.window ? ' class="on"' : '') + '>' + esc(ctx.t(w[1])) + '</button>';
            }).join('') + '</span><small data-role="count" aria-live="polite"></small></div><div class="smcd-clist" data-role="list"></div></div>'
            + '<div class="smcd-cd" data-role="detail">' + state(ctx.t('pick_cart')) + '</div></div>';
        var list = m.body.querySelector('[data-role=list]'), detail = m.body.querySelector('[data-role=detail]'), cw = m.body.querySelector('.smcd-cw');
        function load(reset) {
            var mine = ++gen;
            if (reset) { st.list = []; list.innerHTML = '<div class="smcd-skel"><i></i><i></i><i></i></div>'; }
            ctx.get(ctx.urls.carts, {window: st.window, q: st.q, offset: st.list.length, stores: ctx.stores().join(',')}).then(function (j) {
                if (mine !== gen) { return; }
                if (!j.ok) { list.innerHTML = state(ctx.t('failed')); return; }
                st.list = st.list.concat(j.carts || []);
                st.more = j.more;
                m.body.querySelector('[data-role=count]').textContent = ctx.t('carts_n', ctx.int(j.total));
                drawList();
            }).catch(function () { if (mine === gen) { list.innerHTML = state(ctx.t('failed')); } });
        }
        function drawList() {
            list.innerHTML = st.list.length ? st.list.map(function (c) {
                return '<button type="button" class="smcd-ci' + (c.id === st.sel ? ' on' : '') + '" data-id="' + c.id + '" aria-pressed="' + (c.id === st.sel) + '">'
                    + '<span class="n">' + esc(c.name || ctx.t('guest')) + '</span><span class="smcd-chip" style="--c:' + (c.customer ? 'var(--a1)' : 'var(--muted)') + '">'
                    + esc(ctx.t(c.customer ? 'customer' : 'guest')) + '</span><b class="num">' + esc(ctx.money(c.value, c.currency)) + '</b>'
                    + '<small>' + esc(ctx.t('items')) + ' ' + esc(ctx.int(c.items)) + ' · ' + esc(ctx.ago(c.updated_at)) + ' · ' + esc(String(c.store_code).toUpperCase()) + '</small></button>';
            }).join('') + (st.more ? '<button type="button" class="smcd-btn smcd-more" data-role="more">' + esc(ctx.t('load_more')) + '</button>' : '')
                : state(ctx.t('no_carts'));
        }
        function open(id, btn) {
            st.sel = id;
            list.querySelectorAll('.smcd-ci').forEach(function (b) { var on = +b.getAttribute('data-id') === id; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on); });
            cw.classList.add('show-detail');
            detail.innerHTML = '<div class="smcd-skel"><i></i><i></i><i></i></div>';
            ctx.get(ctx.urls.carts, {id: id}).then(function (j) {
                if (st.sel !== id) { return; }
                detail.innerHTML = j.ok ? cartHtml(ctx, j.cart) : state(ctx.t('failed'));
                var bk = detail.querySelector('[data-role=back]');
                if (bk) { bk.addEventListener('click', function () { cw.classList.remove('show-detail'); if (btn) { btn.focus(); } }); }
                var h = detail.querySelector('h3');
                if (h && window.matchMedia('(max-width:760px)').matches) { h.focus(); }
            }).catch(function () { detail.innerHTML = state(ctx.t('failed')); });
        }
        list.addEventListener('click', function (e) {
            var b = e.target.closest('.smcd-ci');
            if (b) { open(+b.getAttribute('data-id'), b); return; }
            if (e.target.closest('[data-role=more]')) { load(false); }
        });
        var q = m.body.querySelector('[data-role=q]');
        q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { st.q = q.value.trim(); load(true); }, 300); });
        ctx.tabs(m.body.querySelector('[data-role=win]'), function (w) { st.window = w; load(true); });
        load(true);
    }

    function addrHtml(ctx, title, a) {
        if (!a) { return ''; }
        return '<div class="smcd-cb"><h4>' + esc(title) + '</h4><p>' + esc(a.name) + '<br>' + flag(a.country, ctx) + esc(a.city) + (a.country ? ', ' + esc(a.country) : '')
            + (a.phone ? '<br><i class="ri-phone-line"></i> <span class="num">' + esc(a.phone) + '</span>' : '')
            + (a.email ? '<br><i class="ri-mail-line"></i> ' + esc(a.email) : '') + '</p></div>';
    }

    function cartHtml(ctx, c) {
        var who = c.customer
            ? '<div class="smcd-cb"><h4>' + esc(ctx.t('account')) + '</h4><p><a href="' + esc(c.customer.url) + '">' + esc(c.customer.name) + '</a><br>' + esc(c.customer.email)
                + '<br><small>' + esc(ctx.t('group')) + ': ' + esc(c.customer.group) + '</small></p></div>'
            : '<div class="smcd-cb"><h4>' + esc(ctx.t('guest')) + '</h4><p>' + (c.guest_email ? esc(c.guest_email) : '<small>' + esc(ctx.t('guest_no_email')) + '</small>') + '</p></div>';
        var methods = [['shipping_method', c.shipping_method], ['payment_method', c.payment_method]].map(function (x) {
            return '<div><dt>' + esc(ctx.t(x[0])) + '</dt><dd>' + (x[1] ? esc(x[1].title || x[1].code) + ' <small>' + esc(x[1].code) + '</small>' : '—') + '</dd></div>';
        }).join('') + '<div><dt>' + esc(ctx.t('coupon')) + '</dt><dd>' + (c.coupon ? '<b>' + esc(c.coupon) + '</b>' : '—') + '</dd></div>';
        var items = (c.items || []).map(function (it) {
            return '<tr><td class="smcd-th0">' + (it.thumb ? '<img src="' + esc(it.thumb) + '" alt="" width="40" height="40" loading="lazy">' : '<i class="ri-image-line"></i>') + '</td>'
                + '<td>' + (it.url ? '<a href="' + esc(it.url) + '">' + esc(it.name) + '</a>' : esc(it.name)) + '<br><small>' + esc(it.sku) + '</small></td>'
                + '<td class="r num">' + esc(ctx.num(it.qty)) + '</td><td class="r num">' + esc(ctx.money(it.price, c.currency)) + '</td><td class="r num"><b>' + esc(ctx.money(it.row_total, c.currency)) + '</b></td></tr>';
        }).join('');
        return '<button type="button" class="smcd-btn smcd-back" data-role="back"><i class="ri-arrow-left-line"></i>' + esc(ctx.t('back')) + '</button>'
            + '<div class="smcd-cdh"><h3 tabindex="-1">' + esc(c.name || ctx.t('guest')) + '</h3><span class="smcd-chip" style="--c:' + (c.customer ? 'var(--a1)' : 'var(--muted)') + '">'
            + esc(ctx.t(c.customer ? 'customer' : 'guest')) + '</span><span class="smcd-chip" style="--c:var(--a2)" title="' + esc(c.store_name) + '">' + esc(String(c.store_code).toUpperCase()) + '</span></div>'
            + (c.active ? '' : '<p class="smcd-warn">' + esc(ctx.t('cart_closed')) + '</p>')
            + '<dl class="smcd-dl"><div><dt>' + esc(ctx.t('created')) + '</dt><dd>' + when(ctx, c.created_at) + '</dd></div><div><dt>' + esc(ctx.t('updated_lbl')) + '</dt><dd>' + when(ctx, c.updated_at) + '</dd></div></dl>'
            + '<h4 class="smcd-sub">' + esc(ctx.t('checkout_progress')) + '</h4><ol class="smcd-prog">' + STEPS.map(function (k) {
                var on = c.progress && c.progress[k];
                return '<li class="' + (on ? 'on' : '') + '"><i class="' + (on ? 'ri-checkbox-circle-fill' : 'ri-checkbox-blank-circle-line') + '" aria-hidden="true"></i>'
                    + esc(ctx.t(k === 'shipping' ? 'shipping' : 'pg_' + k)) + '<span class="smcd-vh">: ' + (on ? '✓' : '—') + '</span></li>';
            }).join('') + '</ol>'
            + '<div class="smcd-cgrid">' + who + addrHtml(ctx, ctx.t('ship_to'), c.shipping) + addrHtml(ctx, ctx.t('bill_to'), c.billing) + '</div>'
            + '<dl class="smcd-dl">' + methods + '</dl>'
            + '<table class="smcd-tbl smcd-citems"><thead><tr><th></th><th>' + esc(ctx.t('product')) + '</th><th class="r">' + esc(ctx.t('qty')) + '</th><th class="r">'
            + esc(ctx.t('price')) + '</th><th class="r">' + esc(ctx.t('row_total')) + '</th></tr></thead><tbody>' + items + '</tbody></table>'
            + '<dl class="smcd-dl smcd-tot"><div><dt>' + esc(ctx.t('subtotal')) + '</dt><dd class="num">' + esc(ctx.money(c.subtotal, c.currency)) + '</dd></div>'
            + '<div><dt>' + esc(ctx.t('grand_total')) + '</dt><dd class="num"><b>' + esc(ctx.money(c.grand_total, c.currency)) + '</b></dd></div></dl>';
    }

    // ---------- review editor ----------
    function review(ctx, id, opener, onChange) {
        var m = modal(ctx, ctx.t('edit_review'), 'smcd-mrev', opener);
        m.body.innerHTML = '<div class="smcd-skel"><i></i><i></i><i></i></div>';
        ctx.get(ctx.urls.review_load, {id: id}).then(function (j) {
            if (!j.ok) { m.body.innerHTML = state(j.error || ctx.t('failed')); return; }
            draw(j.review, []);
        }).catch(function () { m.body.innerHTML = state(ctx.t('failed')); });

        function draw(r, msgs) {
            var smc = r.smc, p = r.product;
            var stars = (r.ratings || []).map(function (rt) {
                var opts = (rt.options || []).slice().sort(function (a, b) { return b.value - a.value; });
                return '<fieldset class="smcd-stars"><legend>' + esc(rt.code) + '</legend><span class="smcd-starrow">' + opts.map(function (o) {
                    var fid = 'smcd-r' + r.id + '-' + rt.id + '-' + o.id;
                    return '<input type="radio" class="smcd-sr" id="' + fid + '" name="ratings[' + rt.id + ']" value="' + o.id + '"' + (o.id === rt.option_id ? ' checked' : '') + '>'
                        + '<label for="' + fid + '" title="' + esc(ctx.t('stars_n', o.value)) + '"><i class="ri-star-fill" aria-hidden="true"></i><span class="smcd-vh">' + esc(ctx.t('stars_n', o.value)) + '</span></label>';
                }).join('') + '</span></fieldset>';
            }).join('');
            var extra = '';
            if (smc) {
                var note = smc.can_notify ? ctx.t('notify_to', smc.author_email) : (smc.notify_off ? ctx.t('notify_off') : ctx.t('notify_no_account'));
                extra = '<div class="smcd-rsmc"><div class="smcd-chips">' + (smc.verified ? '<span class="smcd-chip" style="--c:var(--good)"><i class="ri-verified-badge-line"></i> ' + esc(ctx.t('verified_buyer')) + '</span>' : '')
                    + '<span class="smcd-chip" style="--c:var(--a2)" title="' + esc(ctx.t('helpful')) + '"><i class="ri-thumb-up-line"></i> ' + esc(ctx.int(smc.helpful_yes))
                    + ' &nbsp;<i class="ri-thumb-down-line"></i> ' + esc(ctx.int(smc.helpful_no)) + '</span></div>'
                    + '<label class="smcd-f"><span>' + esc(ctx.t('shop_reply')) + '</span><textarea class="smcd-in" name="smc_reply" rows="3">' + esc(smc.reply) + '</textarea></label>'
                    + (smc.reply_at ? '<small class="smcd-note2">' + esc(ctx.t('answered', ctx.dateTime(smc.reply_at), smc.reply_by || '—'))
                        + (smc.notified_at ? ' · ' + esc(ctx.t('emailed', ctx.dateTime(smc.notified_at))) : '') + '</small>' : '')
                    + '<label class="smcd-chk"><input type="checkbox" name="smc_reply_notify" value="1"' + (smc.can_notify ? '' : ' disabled') + '> ' + esc(ctx.t('notify_author')) + '</label>'
                    + '<small class="smcd-note2">' + esc(note) + '</small>'
                    + ((smc.photos || []).length ? '<fieldset class="smcd-photos"><legend>' + esc(ctx.t('photos')) + '</legend>' + smc.photos.map(function (ph) {
                        return '<label><a href="' + esc(ph.url) + '" target="_blank" rel="noopener"><img src="' + esc(ph.thumb) + '" alt="" width="72" height="72" loading="lazy"></a>'
                            + '<span><input type="checkbox" name="smc_photo_delete[]" value="' + ph.id + '"> ' + esc(ctx.t('delete')) + '</span></label>';
                    }).join('') + '</fieldset>' : '') + '</div>';
            }
            m.body.innerHTML = '<form class="smcd-rform" data-role="rf" novalidate>'
                + '<div class="smcd-rhead"><div><a href="' + esc(p.admin_url) + '"><b>' + esc(p.name || p.sku) + '</b></a>'
                + (p.url ? ' <a class="smcd-ico" href="' + esc(p.url) + '" target="_blank" rel="noopener" title="' + esc(ctx.t('open_on_site')) + '" aria-label="' + esc(ctx.t('open_on_site')) + '"><i class="ri-store-2-line"></i></a>' : '')
                + '<br><small>' + esc(p.sku) + ' · ' + esc(ctx.t('posted', ctx.dateTime(r.created_at))) + ' · '
                + (r.customer ? '<a href="' + esc(r.customer.url) + '">' + esc(r.customer.name) + '</a>' : esc(ctx.t('guest'))) + '</small></div>'
                + '<a class="smcd-ico" href="' + esc(r.admin_url) + '" title="' + esc(ctx.t('open_in_admin')) + '" aria-label="' + esc(ctx.t('open_in_admin')) + '"><i class="ri-external-link-line"></i></a></div>'
                + '<div class="smcd-rgrid"><label class="smcd-f"><span>' + esc(ctx.t('status')) + '</span><select class="smcd-in" name="status_id">' + r.statuses.map(function (s) {
                    return '<option value="' + s.id + '"' + (s.id === r.status_id ? ' selected' : '') + '>' + esc(s.label) + '</option>';
                }).join('') + '</select></label>'
                + '<fieldset class="smcd-f smcd-stores"><legend>' + esc(ctx.t('visible_in')) + '</legend>' + r.stores.map(function (s) {
                    return '<label class="smcd-chk" title="' + esc(s.name) + '"><input type="checkbox" name="stores[]" value="' + s.id + '"' + (s.on ? ' checked' : '') + '> ' + esc(String(s.code).toUpperCase()) + '</label>';
                }).join('') + '</fieldset>'
                + '<label class="smcd-f"><span>' + esc(ctx.t('nickname')) + '</span><input class="smcd-in" name="nickname" required value="' + esc(r.nickname) + '"></label>'
                + '<label class="smcd-f"><span>' + esc(ctx.t('summary')) + '</span><input class="smcd-in" name="title" required value="' + esc(r.title) + '"></label>'
                + '<label class="smcd-f smcd-wide"><span>' + esc(ctx.t('review_text')) + '</span><textarea class="smcd-in" name="detail" rows="5" required>' + esc(r.detail) + '</textarea></label>'
                + (stars ? '<div class="smcd-wide smcd-ratings">' + stars + '</div>' : '') + (extra ? '<div class="smcd-wide">' + extra + '</div>' : '') + '</div>'
                + '<div class="smcd-msg" data-role="msg" role="status" aria-live="polite">' + msgs.map(function (x) {
                    return '<p class="smcd-m-' + esc(x.type) + '">' + esc(x.text) + '</p>';
                }).join('') + '</div>'
                + '<footer class="smcd-mfoot"><button type="button" class="smcd-btn smcd-danger" data-act="delete"><i class="ri-delete-bin-line"></i>' + esc(ctx.t('delete')) + '</button><span class="smcd-spacer"></span>'
                + (r.status_id !== 1 ? '<button type="button" class="smcd-btn" data-act="approve"><i class="ri-check-line"></i>' + esc(ctx.t('approve')) + '</button>' : '')
                + '<button type="submit" class="smcd-btn smcd-primary" data-act="save"><i class="ri-save-3-line"></i>' + esc(ctx.t('save')) + '</button></footer></form>';
            var form = m.body.querySelector('[data-role=rf]');
            form.addEventListener('submit', function (e) { e.preventDefault(); send('save'); });
            form.querySelectorAll('[data-act]').forEach(function (b) {
                if (b.type !== 'submit') { b.addEventListener('click', function () { send(b.getAttribute('data-act')); }); }
            });

            function send(action) {
                if (action === 'delete' && !window.confirm(ctx.t('confirm_delete'))) { return; }
                var body = action === 'save' ? new URLSearchParams(new FormData(form)) : new URLSearchParams();
                body.set('id', r.id);
                body.set('action', action);
                form.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
                ctx.post(ctx.urls.review_save, body).then(function (j) {
                    if (j.ok && onChange) { onChange(); }
                    if (j.ok && j.deleted) { m.close(); return; }
                    var out = (j.messages || []).slice();
                    if (j.ok) {
                        out.unshift({type: 'success', text: ctx.t('saved')});
                        draw(j.review, out);
                        m.body.querySelector('[data-act=save]').focus();
                        return;
                    }
                    form.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
                    m.body.querySelector('[data-role=msg]').innerHTML = out.concat([{type: 'error', text: j.error || ctx.t('failed')}]).map(function (x) {
                        return '<p class="smcd-m-' + esc(x.type) + '">' + esc(x.text) + '</p>';
                    }).join('');
                }).catch(function () {
                    form.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
                    m.body.querySelector('[data-role=msg]').innerHTML = '<p class="smcd-m-error">' + esc(ctx.t('failed')) + '</p>';
                });
            }
        }
    }

    return {carts: carts, review: review, modal: modal};
});
