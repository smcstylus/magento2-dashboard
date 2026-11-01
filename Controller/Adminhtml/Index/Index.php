<?php
/**
 * SMCstylus_Dashboard – Dashboard page controller.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Controller\Adminhtml\Index;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\View\Result\PageFactory;
use SMCstylus\Dashboard\Model\Config;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Dashboard::view';

    /** @var PageFactory */
    private PageFactory $resultPageFactory;

    /** @var ForwardFactory */
    private ForwardFactory $forwardFactory;

    /** @var Config */
    private Config $config;

    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param ForwardFactory $forwardFactory
     * @param Config $config
     */
    public function __construct(
        Context $context,
        PageFactory $resultPageFactory,
        ForwardFactory $forwardFactory,
        Config $config
    ) {
        parent::__construct($context);
        $this->resultPageFactory = $resultPageFactory;
        $this->forwardFactory = $forwardFactory;
        $this->config = $config;
    }

    /**
     * The start page is this URL for every admin (the menu is cached for all), so an admin
     * without our ACL must not get a 403 here: Magento's own dashboard runs instead.
     *
     * @inheritdoc
     */
    protected function _isAllowed()
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        if (!$this->_authorization->isAllowed(self::ADMIN_RESOURCE)) {
            return $this->forwardFactory->create()->setModule('admin')->setController('dashboard')->forward('index');
        }
        $page = $this->resultPageFactory->create();
        $page->setActiveMenu($this->config->isReplaceEnabled() ? 'Magento_Backend::dashboard' : 'SMCstylus_Dashboard::open');
        $page->getConfig()->getTitle()->prepend(__('Dashboard'));

        return $page;
    }
}
