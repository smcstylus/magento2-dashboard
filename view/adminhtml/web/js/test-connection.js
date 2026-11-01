/**
 * SMCstylus_Dashboard – Test connection button (settings page).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
define(['jquery', 'mage/translate'], function ($, $t) {
    'use strict';

    return function (config, element) {
        var $el = $(element), $out = $el.find('[data-role=result]');

        $el.find('[data-role=run]').on('click', function () {
            $out.text('…').css('color', '');
            $.ajax({
                url: config.url, type: 'POST', dataType: 'json',
                data: {service: config.service, form_key: window.FORM_KEY}
            }).done(function (r) {
                $out.text(r.message).css('color', r.ok ? '#217346' : '#e22626');
            }).fail(function () {
                $out.text($t('Request failed.')).css('color', '#e22626');
            });
        });
    };
});
