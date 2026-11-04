<?php
/**
 * SMCstylus_Dashboard – Saves, approves or deletes a product review from the pop-up editor of the Reviews card (POST, form key).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Controller\Adminhtml\Review;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\Dashboard\Model\ReviewEditor;

class Save extends Action implements HttpPostActionInterface
{
    /** Magento's own permission for editing reviews; the Reviews card's is checked too. */
    public const ADMIN_RESOURCE = 'Magento_Review::reviews_all';

    /** @var JsonFactory */
    private JsonFactory $jsonFactory;
    /** @var ReviewEditor */
    private ReviewEditor $editor;

    /**
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param ReviewEditor $editor
     */
    public function __construct(Context $context, JsonFactory $jsonFactory, ReviewEditor $editor)
    {
        parent::__construct($context);
        $this->jsonFactory = $jsonFactory;
        $this->editor = $editor;
    }

    protected function _isAllowed()
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('SMCstylus_Dashboard::card_reviews');
    }

    /**
     * Body: id, action (save | approve | delete) and, for save, the fields of the review edit page; with SMCstylus_Reviews,
     * smc_reply, smc_reply_notify and smc_photo_delete[] are read by that module's observer of the save.
     *
     * @inheritdoc
     */
    public function execute()
    {
        $request = $this->getRequest();
        $answer = $this->editor->save((int)$request->getParam('id', 0), (string)$request->getParam('action', ''), (array)$request->getPostValue());
        return $this->jsonFactory->create()->setHttpResponseCode($answer['ok'] ? 200 : 400)->setData($answer);
    }
}
