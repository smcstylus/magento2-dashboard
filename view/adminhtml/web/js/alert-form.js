/**
 * SMCstylus_Dashboard – The marks form of one alert (1.16.0): contacted, or resolved with an outcome and a note
 * (required for Other). Posts to alert/save; in the grid's pop-up it tells the grid to reload, on the page it reloads.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
define(['jquery', 'mage/translate'], function ($, $t) {
    'use strict';

    return function (config, form) {
        var $form = $(form), $sel = $form.find('[name=outcome]'), $note = $form.find('[name=note]'), $msg = $form.find('.smca-msg');
        var need = function () { $note.prop('required', $sel.val() === 'other'); };
        need();
        $sel.on('change', need);

        function send(action) {
            var $btns = $form.find('button'), data = {form_key: window.FORM_KEY, id: config.id, action: action, note: $note.val()};
            if (action === 'resolve') { data.outcome = $sel.val(); }
            $btns.prop('disabled', true);
            $msg.empty();
            $.ajax({url: config.saveUrl, type: 'POST', data: data, dataType: 'json'})
                .done(function (j) {
                    if (!j.ok) { return fail(j.error); }
                    if ($form.closest('.smca-modal').length) { $(document).trigger('smca:saved'); } else { window.location.reload(); }
                })
                .fail(function (x) { fail(x.responseJSON && x.responseJSON.error); });
            function fail(error) {
                $btns.prop('disabled', false);
                $form.find('[data-act=contact][data-masked]').prop('disabled', true);
                $msg.text(error || $t('Something went wrong. Try again.'));
            }
        }

        $form.on('submit', function (e) { e.preventDefault(); send('resolve'); });
        $form.on('click', '[data-act=contact]', function () { send('contact'); });
    };
});
