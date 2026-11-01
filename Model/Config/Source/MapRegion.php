<?php
/**
 * SMCstylus_Dashboard – Map regions.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class MapRegion implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'world', 'label' => __('Whole world')],
            ['value' => 'orders', 'label' => __('Fit the countries with orders')],
            ['value' => 'europe', 'label' => __('Europe')],
            ['value' => 'asia', 'label' => __('Asia')],
            ['value' => 'africa', 'label' => __('Africa')],
            ['value' => 'north_america', 'label' => __('North America')],
            ['value' => 'south_america', 'label' => __('South America')],
            ['value' => 'oceania', 'label' => __('Oceania')],
        ];
    }
}
