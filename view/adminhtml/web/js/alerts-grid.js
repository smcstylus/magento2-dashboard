/**
 * SMCstylus_Dashboard – Customers to help grid (1.16.0): a click on the problem opens the alert in a pop-up; after a
 * mark is saved the pop-up closes and the grid reloads.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
define(['jquery', 'uiRegistry', 'Magento_Ui/js/modal/modal'], function ($, registry) {
    'use strict';

    return function (config) {
        var $box = $('<div class="smc-page smca-modal-body"></div>');
        $box.modal({type: 'slide', title: '', buttons: [], modalClass: 'smca-modal'});

        // the id rides in the link's hash: the grid's html cells drop data attributes
        $(document).on('click', 'a.smca-open', function (e) {
            e.preventDefault();
            var id = (this.getAttribute('href') || '').replace(/^#smca-alert-/, '');
            $box.html('<p class="smca-loading">…</p>').modal('openModal');
            // type GET on purpose: the admin's ajax setup defaults to POST
            $.ajax({url: config.panelUrl, type: 'GET', data: {id: id}, dataType: 'html'})
                .done(function (html) { $box.html(html).trigger('contentUpdated'); })
                .fail(function () { $box.html('<p class="message message-error">Error</p>'); });
        });

        $(document).on('smca:saved', function () {
            $box.modal('closeModal');
            var source = registry.get('smcdashboard_alert_listing.smcdashboard_alert_listing_data_source');
            if (source) { source.reload({refresh: true}); }
        });
    };
});
