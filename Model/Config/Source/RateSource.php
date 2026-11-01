<?php
/**
 * SMCstylus_Dashboard – Exchange rate sources.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class RateSource implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'ecb', 'label' => __('European Central Bank')],
            ['value' => 'magento', 'label' => __('Magento currency rates')],
            ['value' => 'manual', 'label' => __('Manual')],
        ];
    }
}
