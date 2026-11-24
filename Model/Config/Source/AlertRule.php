<?php
/**
 * SMCstylus_Dashboard – Options of the Customers to help grid (1.16.0): value => English label, translated on output.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class AlertRule implements OptionSourceInterface
{
    /** Same phrases as the dashboard card (Block\Adminhtml\Page). */
    public const LABELS = [
        'place_failed' => 'Order did not go through',
        'stuck_payment' => 'Stuck at payment',
        'stuck_shipping' => 'No delivery price',
        'no_email' => 'Confirmation e-mail not sent',
        'payment_pending' => 'Payment not confirmed',
    ];

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $out = [];
        foreach (static::LABELS as $value => $label) {
            $out[] = ['value' => $value, 'label' => __($label)];
        }
        return $out;
    }
}
