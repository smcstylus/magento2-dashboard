<?php
/**
 * SMCstylus_Dashboard – About page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Block\Adminhtml\About;

use SMCstylus\MainCore\Block\Adminhtml\AbstractAbout;

class Index extends AbstractAbout
{
    /**
     * @inheritdoc
     */
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_Dashboard';
    }

    /**
     * @inheritdoc
     */
    public function getIconClass(): string
    {
        return 'ri-dashboard-3-line';
    }

    /**
     * @inheritdoc
     */
    public function getHelpUrl(): ?string
    {
        return $this->getUrl('smcdashboard/help/index');
    }

    /**
     * @inheritdoc
     */
    public function getConfigUrl(): ?string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_dashboard']);
    }

    /**
     * @inheritdoc
     */
    public function getCapabilityGroups(): array
    {
        return [
            [
                'label' => (string)__('What it does'),
                'items' => [
                    ['icon' => 'ri-dashboard-3-line', 'title' => (string)__('The whole shop at a glance'), 'text' => (string)__('Everything the Magento dashboard showed, plus monthly target, insights, order flow, sales map, critical stock, buying hours, live activity and store health.')],
                    ['icon' => 'ri-exchange-dollar-line', 'title' => (string)__('One currency'), 'text' => (string)__('Stores with different currencies are converted at the rate of the order day, into the currency each user picks.')],
                    ['icon' => 'ri-palette-line', 'title' => (string)__('Made for each user'), 'text' => (string)__('Five themes, frame or full screen, cards to show or hide, saved per admin user; roles decide which cards each user may see.')],
                ],
            ],
        ];
    }
}
