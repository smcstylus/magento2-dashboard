<?php
/**
 * SMCstylus_Dashboard – Active carts as JSON: the list (window, search, paging) or one cart (`id`). Never cached.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Controller\Adminhtml\Carts;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\Dashboard\Model\ActiveCarts;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Prefs;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\StoreScope;
use SMCstylus\Dashboard\Model\Rate\RateRepository;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Dashboard::active_carts';

    /** @var JsonFactory */
    private JsonFactory $jsonFactory;
    /** @var ActiveCarts */
    private ActiveCarts $carts;
    /** @var Prefs */
    private Prefs $prefs;
    /** @var Config */
    private Config $config;
    /** @var StoreScope */
    private StoreScope $scope;
    /** @var RateRepository */
    private RateRepository $rates;

    /**
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param ActiveCarts $carts
     * @param Prefs $prefs
     * @param Config $config
     * @param StoreScope $scope
     * @param RateRepository $rates
     */
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        ActiveCarts $carts,
        Prefs $prefs,
        Config $config,
        StoreScope $scope,
        RateRepository $rates
    ) {
        parent::__construct($context);
        $this->jsonFactory = $jsonFactory;
        $this->carts = $carts;
        $this->prefs = $prefs;
        $this->config = $config;
        $this->scope = $scope;
        $this->rates = $rates;
    }

    /**
     * The carts sit in the Now card: its permission is needed too.
     */
    protected function _isAllowed()
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('SMCstylus_Dashboard::card_live');
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $result = $this->jsonFactory->create();
        $request = $this->getRequest();
        $id = (int)$request->getParam('id', 0);
        if ($id > 0) {
            $cart = $this->carts->cart($id);
            return $cart === null
                ? $result->setHttpResponseCode(404)->setData(['ok' => false, 'error' => 'unknown'])
                : $result->setData(['ok' => true, 'cart' => $cart]);
        }
        $filter = Filter::fromRequest($request->getParams(), $this->prefs->get((int)$this->_auth->getUser()->getId()), $this->config, $this->scope, $this->rates);
        return $result->setData(['ok' => true] + $this->carts->carts(
            $filter,
            (string)$request->getParam('window', '30m'),
            (string)$request->getParam('q', ''),
            (int)$request->getParam('offset', 0)
        ));
    }
}
