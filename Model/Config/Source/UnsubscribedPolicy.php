<?php
/**
 * SMCstylus_Dashboard – Customers to help: policy for customers not subscribed to the newsletter.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class UnsubscribedPolicy implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'warn', 'label' => __('Warn only')],
            ['value' => 'block', 'label' => __('Block contact and mask data')],
        ];
    }
}
