<?php
/**
 * SMCstylus_Dashboard – Menu builder plugin.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Plugin\Backend;

use Magento\Backend\Model\Menu;
use Magento\Backend\Model\Menu\Builder;
use SMCstylus\Dashboard\Model\Config;

/**
 * Points the Magento "Dashboard" menu item (and so the start page) at our page.
 * The built menu is cached for all admins, so the per-admin ACL fallback lives
 * in the Index controller, which forwards to Magento's dashboard when not allowed.
 */
class MenuBuilderPlugin
{
    /** @var Config */
    private Config $config;

    /**
     * @param Config $config
     */
    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * @param Builder $subject
     * @param Menu $result
     * @return Menu
     */
    public function afterGetResult(Builder $subject, Menu $result): Menu
    {
        $item = $this->config->isReplaceEnabled() ? $result->get('Magento_Backend::dashboard') : null;
        if ($item !== null) {
            $item->setAction('smcdashboard/index/index');
        }
        return $result;
    }
}
