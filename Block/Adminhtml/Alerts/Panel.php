<?php
/**
 * SMCstylus_Dashboard – One customer alert: what happened, the customer, the cart or order lines, the marks (1.16.0).
 * Rendered in the grid's pop-up and on the alert's own page.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Block\Adminhtml\Alerts;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Locale\CurrencyInterface;
use SMCstylus\Dashboard\Model\Alert\Detector;
use SMCstylus\Dashboard\Model\Alert\Diagnosis;
use SMCstylus\Dashboard\Model\Alert\Lines;
use SMCstylus\Dashboard\Model\Alert\Mask;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Config\Source\AlertOutcome;
use SMCstylus\Dashboard\Model\Config\Source\AlertRule;
use SMCstylus\Dashboard\Model\Config\Source\AlertStatus;

class Panel extends Template
{
    /** Same colours as the dashboard card. */
    public const RULE_COLOR = ['place_failed' => '#dc2626', 'stuck_payment' => '#d97706', 'stuck_shipping' => '#0891b2',
        'no_email' => '#2563eb', 'payment_pending' => '#7c3aed'];
    public const STATUS_COLOR = ['open' => '#dc2626', 'contacted' => '#d97706', 'resolved' => '#16a34a'];

    /** Phrases of the dashboard card, by rule: what happened, probable cause, how to help. */
    private const TEXTS = [
        'stuck_payment' => ['The customer chose delivery and a payment method, then left without placing an order.',
            'The card payment probably did not go through (card declined, 3D Secure or a browser problem).',
            'Call or e-mail the customer. The automatic check above shows what the bank answered. Offer a bank transfer or a proforma invoice, or another card. If several customers fail on the same day, tell your developer: card payments may be failing for everyone.'],
        'stuck_shipping' => ['The customer entered a delivery address, but no delivery method could be chosen.',
            'There is probably no shipping rate for that address or postcode.',
            'The automatic check above shows which delivery prices exist for this address. If there are none, tell the customer the delivery price yourself and offer a proforma invoice, then ask whoever manages the shipping rates to add this area.'],
        'place_failed' => ['The customer pressed Place order, but no order was created.',
            'Placing the order started and then failed, usually at the payment step.',
            'Call the customer. The automatic check above shows what the bank answered. Offer a bank transfer or a proforma invoice, or ask them to try again with another card.'],
        'no_email' => ['The order was placed, but its confirmation e-mail did not leave.',
            'Sending e-mails probably failed (mail or SMTP settings).',
            'Open the order and press Send Email to send the confirmation again. If the automatic check above shows that e-mails are not leaving at all, tell your developer.'],
        'payment_pending' => ['The order is still waiting for its online payment.',
            'The payment provider has not confirmed the payment yet.',
            'The automatic check above shows what the payment provider answered. If the payment was refused, contact the customer and offer a bank transfer or a proforma invoice; if it went through, the order updates by itself.'],
    ];

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var Config */
    private Config $config;
    /** @var Lines */
    private Lines $lines;
    /** @var Diagnosis */
    private Diagnosis $diagnosis;
    /** @var CurrencyInterface */
    private CurrencyInterface $currency;
    /** @var array<string, mixed>|null|false false = not loaded yet */
    private $alert = false;

    /**
     * @param Context $context
     * @param ResourceConnection $resource
     * @param Config $config
     * @param Lines $lines
     * @param CurrencyInterface $currency
     * @param Diagnosis $diagnosis
     * @param array $data
     */
    public function __construct(
        Context $context,
        ResourceConnection $resource,
        Config $config,
        Lines $lines,
        CurrencyInterface $currency,
        Diagnosis $diagnosis,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->resource = $resource;
        $this->config = $config;
        $this->lines = $lines;
        $this->currency = $currency;
        $this->diagnosis = $diagnosis;
    }

    /**
     * The alert of the "id" parameter, contact details masked when the policy says so; null when it does not exist.
     *
     * @return array<string, mixed>|null
     */
    public function getAlert(): ?array
    {
        if ($this->alert !== false) {
            return $this->alert;
        }
        $db = $this->resource->getConnection();
        $r = $db->fetchRow(
            'SELECT a.*, st.code store_code FROM ' . $this->resource->getTableName(Detector::TABLE) . ' a LEFT JOIN '
            . $this->resource->getTableName('store') . ' st ON st.store_id = a.store_id WHERE a.alert_id = ?',
            [(int)$this->getRequest()->getParam('id')]
        );
        if (!$r) {
            return $this->alert = null;
        }
        $r['masked'] = $this->config->getAlertsUnsubscribedPolicy() === 'block' && !(int)$r['subscribed'];
        // the checks need the real e-mail, so they run before the masking (and leave the address out when masked)
        $r['diagnosis'] = $this->diagnosis->forAlert($r, $r['masked']);
        if ($r['masked']) {
            $r['email'] = Mask::email((string)$r['email']);
            $r['name'] = Mask::name((string)$r['name']);
            $r['phone'] = Mask::phone((string)$r['phone']);
        }
        $r['context'] = json_decode((string)$r['context'], true) ?: [];
        $r['lines'] = $this->lines->forAlerts([$r])[(int)$r['alert_id']] ?? [];
        $r['totals'] = $this->lines->totals([$r])[(int)$r['alert_id']] ?? null;
        if ($r['masked'] && $r['totals'] !== null) {
            $r['totals']['postcode'] = $r['totals']['city'] = '';
        }
        return $this->alert = $r;
    }

    /**
     * @return array{0: string, 1: string, 2: string} what happened, probable cause, how to help (translated)
     */
    public function texts(string $rule): array
    {
        return array_map(static function (string $t): string {
            return (string)__($t);
        }, self::TEXTS[$rule] ?? ['', '', '']);
    }

    public function ruleLabel(string $rule): string
    {
        return (string)__(AlertRule::LABELS[$rule] ?? $rule);
    }

    public function statusLabel(string $status): string
    {
        return (string)__(AlertStatus::LABELS[$status] ?? $status);
    }

    /**
     * @return array<string, string> outcome => translated label
     */
    public function outcomes(): array
    {
        return array_map(static function (string $l): string {
            return (string)__($l);
        }, AlertOutcome::LABELS);
    }

    public function money(float $amount, string $code): string
    {
        try {
            return $this->currency->getCurrency($code)->toCurrency($amount);
        } catch (\Throwable $e) {
            return number_format($amount, 2) . ' ' . $code;
        }
    }

    /**
     * A UTC database time in the admin's time zone; '' for none.
     */
    public function when(?string $utc): string
    {
        return $utc ? $this->_localeDate->formatDateTime(new \DateTime($utc, new \DateTimeZone('UTC')), \IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT) : '';
    }

    public function canManage(): bool
    {
        return $this->_authorization->isAllowed('SMCstylus_Dashboard::alerts_manage');
    }

    public function orderUrl(array $a): ?string
    {
        return !isset(Detector::CART_RULES[$a['rule']]) && $a['order_id'] !== null ? $this->getUrl('sales/order/view', ['order_id' => (int)$a['order_id']]) : null;
    }

    public function productUrl(int $id): ?string
    {
        return $id ? $this->getUrl('catalog/product/edit', ['id' => $id]) : null;
    }

    public function saveUrl(): string
    {
        return $this->getUrl('smcdashboard/alert/save');
    }

    public function pageUrl(int $id): string
    {
        return $this->getUrl('smcdashboard/alerts/view', ['id' => $id]);
    }
}
