<?php
/**
 * SMCstylus_Dashboard – Admin: Customers to help, Panel (1.16.0).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Controller\Adminhtml\Alerts;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use SMCstylus\Dashboard\Block\Adminhtml\Alerts\Panel as PanelBlock;

/** One alert as an HTML fragment, for the grid's pop-up. */
class Panel extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Dashboard::card_alerts';

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $html = $this->_view->getLayout()->createBlock(PanelBlock::class)->setTemplate('SMCstylus_Dashboard::alerts/panel.phtml')->toHtml();
        return $this->resultFactory->create(ResultFactory::TYPE_RAW)->setHeader('Cache-Control', 'no-store', true)->setContents($html);
    }
}
