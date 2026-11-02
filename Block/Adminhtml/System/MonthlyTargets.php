<?php
/**
 * SMCstylus_Dashboard – Monthly targets grid in the settings: one row per year, one column per month.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Block\Adminhtml\System;

use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;

class MonthlyTargets extends AbstractFieldArray
{
    public const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    /**
     * @inheritdoc
     */
    protected function _prepareToRender(): void
    {
        $this->addColumn('year', ['label' => __('Year'), 'class' => 'required-entry validate-digits', 'style' => 'width:60px']);
        foreach (self::MONTHS as $i => $label) {
            $this->addColumn('m' . ($i + 1), ['label' => __($label), 'class' => 'validate-number validate-zero-or-greater', 'style' => 'width:70px']);
        }
        $this->_addAfter = false;
        $this->_addButtonLabel = __('Add Year');
    }
}
