<?php
/**
 * SMCstylus_Dashboard – Blocks from other modules.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Block\Adminhtml;

use Magento\Backend\Block\Template;

/**
 * Collects whatever other modules added to the dashboard content, so the new page
 * does not lose it. Shown as the card "other" for admins allowed to see it.
 */
class OtherModules extends Template
{
    public const ACL = 'SMCstylus_Dashboard::card_other';

    /** Blocks the dashboard handles itself or renders as system pop-ups. */
    public const KNOWN = [
        'dashboard', 'store_switcher', 'refresh_statistics', 'analytics_service_external_link',
        'release_notification', 'admin_usage_notification', 'tracking_notification',
        'smcstylus_dashboard_page',
    ];

    /**
     * Moves the foreign children of `content` into this block. Called once the whole layout
     * structure exists (event layout_generate_blocks_after); doing it in _prepareLayout fails
     * because this element may not be in the structure yet, and doing it at render time would
     * render a block twice when `content` already iterated over it.
     */
    public function collect(): void
    {
        $layout = $this->getLayout();
        foreach ($layout->getChildNames('content') as $name) {
            if ($name !== $this->getNameInLayout() && !in_array($name, self::KNOWN, true)) {
                $layout->setChild($this->getNameInLayout(), $name, $name);
            }
        }
    }

    /**
     * @inheritdoc
     */
    protected function _toHtml()
    {
        $html = $this->_authorization->isAllowed(self::ACL) ? $this->getChildHtml('', false) : '';
        return trim($html) === '' ? '' : '<section data-card="other" class="smc-dashboard-other">' . $html . '</section>';
    }
}
