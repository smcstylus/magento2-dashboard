<?php
/**
 * SMCstylus_Dashboard – Delivered status options.
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Config\Source;

use Magento\Sales\Model\Config\Source\Order\Status;

class DeliveredStatus extends Status
{
    /**
     * Every order status, with an empty first option.
     *
     * @inheritdoc
     */
    public function toOptionArray()
    {
        $options = parent::toOptionArray();
        $options[0] = ['value' => '', 'label' => __('-- None --')];
        return $options;
    }
}
