<?php
/**
 * SMCstylus_Dashboard – Store views the Target card's By store tab offers: the whole shop and every active store view.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use SMCstylus\Dashboard\Model\Query\StoreScope;

class TargetStores implements OptionSourceInterface
{
    /** @var StoreScope */
    private StoreScope $scope;

    /**
     * @param StoreScope $scope
     */
    public function __construct(StoreScope $scope)
    {
        $this->scope = $scope;
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray()
    {
        $options = [['value' => '0', 'label' => __('All stores')]];
        foreach ($this->scope->stores() as $s) {
            $options[] = ['value' => (string)$s['id'], 'label' => $s['name'] . ' (' . $s['code'] . ')'];
        }
        return $options;
    }
}
