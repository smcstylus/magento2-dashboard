<?php
/**
 * SMCstylus_Dashboard – Answers one dashboard card as JSON.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Controller\Adminhtml\Card;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\Dashboard\Model\Card\Loader;
use SMCstylus\Dashboard\Model\Prefs;

class Load extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Dashboard::view';

    /** @var JsonFactory */
    private JsonFactory $jsonFactory;

    /** @var Loader */
    private Loader $loader;

    /** @var Prefs */
    private Prefs $prefs;

    /**
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param Loader $loader
     * @param Prefs $prefs
     */
    public function __construct(Context $context, JsonFactory $jsonFactory, Loader $loader, Prefs $prefs)
    {
        parent::__construct($context);
        $this->jsonFactory = $jsonFactory;
        $this->loader = $loader;
        $this->prefs = $prefs;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $userId = (int)$this->_auth->getUser()->getId();
        // cards only read: release the session lock so the page's parallel card requests are not served one by one
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $params = $this->getRequest()->getParams();
        $batch = trim((string)$this->getRequest()->getParam('cards', ''));
        if ($batch !== '') {
            // several cards in one request: one Magento bootstrap instead of one per card
            $out = [];
            $prefs = $this->prefs->get($userId); // once for the whole batch
            foreach (array_slice(array_unique(explode(',', $batch)), 0, 32) as $code) {
                $own = ['card' => $code];
                if (isset($params['tab_' . $code])) {
                    $own['tab'] = (string)$params['tab_' . $code];
                }
                $out[$code] = $this->loader->load($code, $own + $params, $userId, $prefs);
            }
            return $this->jsonFactory->create()->setData(['ok' => true, 'cards' => $out]);
        }
        $answer = $this->loader->load((string)$this->getRequest()->getParam('card', ''), $params, $userId);
        return $this->jsonFactory->create()->setHttpResponseCode($answer['status'])->setData($answer['body']);
    }
}
