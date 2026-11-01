<?php
/**
 * SMCstylus_Dashboard – Test connection button.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Block\Adminhtml\System;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class TestButton extends Field
{
    /**
     * @inheritdoc
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $service = (string)($element->getOriginalData()['service'] ?? '');
        $init = json_encode(['SMCstylus_Dashboard/js/test-connection' => ['url' => $this->getUrl('smcdashboard/integration/test'), 'service' => $service]]);
        return '<div data-mage-init="' . $this->escapeHtmlAttr($init) . '">'
            . '<button type="button" class="action-default" data-role="run"><span>' . $this->escapeHtml(__('Test connection')) . '</span></button>'
            . ' <span data-role="result"></span></div>';
    }
}
