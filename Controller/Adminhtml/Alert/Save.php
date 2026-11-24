<?php
/**
 * SMCstylus_Dashboard – Marks a customer alert (Customers to help, To do card) as contacted or resolved (POST, form key).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Controller\Adminhtml\Alert;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\Dashboard\Model\Alert\Editor;

class Save extends Action implements HttpPostActionInterface
{
    /** Permission to mark alerts; seeing them (::card_alerts) is checked too. */
    public const ADMIN_RESOURCE = 'SMCstylus_Dashboard::alerts_manage';

    /** @var JsonFactory */
    private JsonFactory $jsonFactory;
    /** @var Editor */
    private Editor $editor;

    /**
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param Editor $editor
     */
    public function __construct(Context $context, JsonFactory $jsonFactory, Editor $editor)
    {
        parent::__construct($context);
        $this->jsonFactory = $jsonFactory;
        $this->editor = $editor;
    }

    protected function _isAllowed()
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('SMCstylus_Dashboard::card_alerts');
    }

    /**
     * Body: id, action (contact | resolve), outcome, note.
     *
     * @inheritdoc
     */
    public function execute()
    {
        $request = $this->getRequest();
        $user = $this->_auth->getUser();
        $answer = $this->editor->save((int)$request->getParam('id', 0), (string)$request->getParam('action', ''), (array)$request->getPostValue(),
            $user ? (string)$user->getUserName() : '');
        return $this->jsonFactory->create()->setHttpResponseCode($answer['ok'] ? 200 : 400)->setData($answer);
    }
}
