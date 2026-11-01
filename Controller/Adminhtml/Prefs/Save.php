<?php
/**
 * SMCstylus_Dashboard – Saves the dashboard settings of the current admin user.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Controller\Adminhtml\Prefs;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use SMCstylus\Dashboard\Model\Prefs;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Dashboard::view';

    /** @var JsonFactory */
    private JsonFactory $jsonFactory;

    /** @var Json */
    private Json $json;

    /** @var Prefs */
    private Prefs $prefs;

    /**
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param Json $json
     * @param Prefs $prefs
     */
    public function __construct(Context $context, JsonFactory $jsonFactory, Json $json, Prefs $prefs)
    {
        parent::__construct($context);
        $this->jsonFactory = $jsonFactory;
        $this->json = $json;
        $this->prefs = $prefs;
    }

    /**
     * Body parameter "prefs": a JSON object with the keys to change.
     *
     * @inheritdoc
     */
    public function execute()
    {
        $result = $this->jsonFactory->create();
        try {
            $raw = (string)$this->getRequest()->getParam('prefs', '');
            if (strlen($raw) > Prefs::MAX_BYTES) {
                throw new LocalizedException(__('The dashboard settings are too large.'));
            }
            $input = $raw === '' ? [] : $this->json->unserialize($raw);
            $userId = (int)$this->_auth->getUser()->getId();
            return $result->setData(['ok' => true, 'prefs' => $this->prefs->save($userId, is_array($input) ? $input : [])]);
        } catch (LocalizedException | \InvalidArgumentException $e) {
            return $result->setHttpResponseCode(400)->setData(['ok' => false, 'error' => $e->getMessage()]);
        }
    }
}
