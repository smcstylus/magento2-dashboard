<?php
/**
 * SMCstylus_Dashboard – One product review for the pop-up editor of the Reviews card, as JSON.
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
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\Dashboard\Model\ReviewEditor;

class Load extends Action implements HttpGetActionInterface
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
     * @inheritdoc
     */
    public function execute()
    {
        $review = $this->editor->load((int)$this->getRequest()->getParam('id', 0));
        $result = $this->jsonFactory->create();
        return $review === null
            ? $result->setHttpResponseCode(404)->setData(['ok' => false, 'error' => (string)__('The review was removed by another user or does not exist.')])
            : $result->setData(['ok' => true, 'review' => $review]);
    }
}
