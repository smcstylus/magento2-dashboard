<?php
/**
 * SMCstylus_Dashboard – Cleans the cached admin menu after our settings were saved.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Observer;

use Magento\Backend\Model\Menu\Config as MenuConfig;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class CleanMenuCache implements ObserverInterface
{
    /** @var ConfigCache */
    private ConfigCache $configCache;

    /** @var TypeListInterface */
    private TypeListInterface $cacheTypes;

    /**
     * @param ConfigCache $configCache
     * @param TypeListInterface $cacheTypes
     */
    public function __construct(ConfigCache $configCache, TypeListInterface $cacheTypes)
    {
        $this->configCache = $configCache;
        $this->cacheTypes = $cacheTypes;
    }

    /**
     * Runs after the config save finished: the event inside the save fires before the config is
     * reloaded, so the menu rebuilt in that same request would still see the old value.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $request = $observer->getEvent()->getControllerAction()->getRequest();
        if ($request->getParam('section') !== 'smc_dashboard') {
            return;
        }
        $this->configCache->remove(MenuConfig::CACHE_MENU_OBJECT);
        // the rendered menu HTML is cached too
        $this->cacheTypes->cleanType('block_html');
    }
}
