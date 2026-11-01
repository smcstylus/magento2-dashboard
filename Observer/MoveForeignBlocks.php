<?php
/**
 * SMCstylus_Dashboard – Gathers blocks from other modules on the dashboard page.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use SMCstylus\Dashboard\Block\Adminhtml\OtherModules;

class MoveForeignBlocks implements ObserverInterface
{
    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $block = $observer->getEvent()->getLayout()->getBlock('smcstylus_dashboard_other');
        if ($block instanceof OtherModules) {
            $block->collect();
        }
    }
}
