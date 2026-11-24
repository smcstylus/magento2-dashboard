<?php
/**
 * SMCstylus_Dashboard – Admin: Customers to help, View (1.16.0).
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

/** One alert on its own page. */
class View extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Dashboard::card_alerts';

    /**
     * @inheritdoc
     */
    public function execute()
    {
        /** @var \Magento\Backend\Model\View\Result\Page $page */
        $page = $this->resultFactory->create(\Magento\Framework\Controller\ResultFactory::TYPE_PAGE);
        $page->setActiveMenu('SMCstylus_Dashboard::alerts');
        $page->getConfig()->getTitle()->prepend(__('Customers to help'));
        return $page;
    }
}
