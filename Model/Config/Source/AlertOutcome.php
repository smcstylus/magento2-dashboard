<?php
/**
 * SMCstylus_Dashboard – Options of the Customers to help grid (1.16.0).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Config\Source;

class AlertOutcome extends AlertRule
{
    /** Keys of Model\Alert\Editor::OUTCOMES. */
    public const LABELS = [
        'paid_other_method' => 'Paid with another method (transfer, proforma)',
        'paid_other_card' => 'Paid with another card',
        'ordered_alone' => 'Ordered on their own',
        'gave_up' => 'Gave up',
        'unreachable' => 'Could not be reached',
        'no_action_needed' => 'No action needed',
        'other' => 'Other (write a note)',
    ];
}
