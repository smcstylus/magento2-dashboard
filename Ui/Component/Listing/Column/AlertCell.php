<?php
/**
 * SMCstylus_Dashboard – Cells of the Customers to help grid (1.16.0): the problem (pop-up link + own-page icon),
 * the status chip and the amount in its currency. Filters and sorting still work on the raw values.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Ui\Component\Listing\Column;

use Magento\Framework\Escaper;
use Magento\Framework\Locale\CurrencyInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use SMCstylus\Dashboard\Block\Adminhtml\Alerts\Panel;
use SMCstylus\Dashboard\Model\Config\Source\AlertRule;
use SMCstylus\Dashboard\Model\Config\Source\AlertStatus;

class AlertCell extends Column
{
    /** @var UrlInterface */
    private UrlInterface $url;
    /** @var Escaper */
    private Escaper $escaper;
    /** @var CurrencyInterface */
    private CurrencyInterface $currency;

    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param UrlInterface $url
     * @param Escaper $escaper
     * @param CurrencyInterface $currency
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        UrlInterface $url,
        Escaper $escaper,
        CurrencyInterface $currency,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
        $this->url = $url;
        $this->escaper = $escaper;
        $this->currency = $currency;
    }

    /**
     * @inheritdoc
     */
    public function prepareDataSource(array $dataSource)
    {
        $name = (string)$this->getData('name');
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }
        foreach ($dataSource['data']['items'] as &$item) {
            $item[$name] = $this->cell($name, $item);
        }
        return $dataSource;
    }

    private function cell(string $name, array $item): string
    {
        $e = $this->escaper;
        if ($name === 'rule') {
            $id = (int)$item['alert_id'];
            $label = (string)__(AlertRule::LABELS[$item['rule']] ?? $item['rule']);
            $page = (string)__('Open in its own page');
            return '<span class="smca-dot" style="--c:' . $e->escapeHtmlAttr(Panel::RULE_COLOR[$item['rule']] ?? '#6b7280') . '"></span>'
                . '<a href="#smca-alert-' . $id . '" class="smca-open">' . $e->escapeHtml($label) . '</a> '
                . '<a class="smca-page-link" href="' . $e->escapeUrl($this->url->getUrl('smcdashboard/alerts/view', ['id' => $id])) . '" target="_blank" rel="noopener"'
                . ' title="' . $e->escapeHtmlAttr($page) . '" aria-label="' . $e->escapeHtmlAttr($page) . '"><i class="ri-external-link-line" aria-hidden="true"></i></a>';
        }
        if ($name === 'status') {
            return '<span class="smca-chip" style="--c:' . $e->escapeHtmlAttr(Panel::STATUS_COLOR[$item['status']] ?? '#6b7280') . '">'
                . $e->escapeHtml((string)__(AlertStatus::LABELS[$item['status']] ?? $item['status'])) . '</span>';
        }
        try {
            return $this->currency->getCurrency((string)$item['currency'])->toCurrency((float)$item['amount']);
        } catch (\Throwable $ex) {
            return number_format((float)$item['amount'], 2) . ' ' . $item['currency'];
        }
    }
}
