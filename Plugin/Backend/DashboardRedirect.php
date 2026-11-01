<?php
/**
 * SMCstylus_Dashboard – Redirect from the Magento dashboard.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Plugin\Backend;

use Magento\Backend\Controller\Adminhtml\Dashboard\Index;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\AuthorizationInterface;
use SMCstylus\Dashboard\Model\Config;

class DashboardRedirect
{
    /** @var Config */
    private Config $config;

    /** @var AuthorizationInterface */
    private AuthorizationInterface $authorization;

    /** @var RedirectFactory */
    private RedirectFactory $redirectFactory;

    /**
     * @param Config $config
     * @param AuthorizationInterface $authorization
     * @param RedirectFactory $redirectFactory
     */
    public function __construct(Config $config, AuthorizationInterface $authorization, RedirectFactory $redirectFactory)
    {
        $this->config = $config;
        $this->authorization = $authorization;
        $this->redirectFactory = $redirectFactory;
    }

    /**
     * Only admins who may see our page are redirected, so nobody loops.
     *
     * @param Index $subject
     * @param callable $proceed
     * @return mixed
     */
    public function aroundExecute(Index $subject, callable $proceed)
    {
        if ($this->config->isReplaceEnabled() && $this->authorization->isAllowed('SMCstylus_Dashboard::view')) {
            return $this->redirectFactory->create()->setPath('smcdashboard/index/index');
        }
        return $proceed();
    }
}
