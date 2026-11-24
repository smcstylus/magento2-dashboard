<?php
/**
 * SMCstylus_Dashboard – Automatic check of one customer alert (1.16.0): what the shop's own data says happened, so
 * customer care does not have to look on the server. Read-only everywhere: the customer's later orders, the card
 * payments Braintree saw around that time, the delivery prices for the cart's address, the confirmation e-mail.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Alert;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;

class Diagnosis
{
    private const CACHE_TAG = 'smcdashboard_alert_diag';
    private const CACHE_TTL = 600;
    /** Braintree statuses of a payment that went through. */
    private const BT_OK = ['authorized', 'authorizing', 'submitted_for_settlement', 'settling', 'settled', 'settlement_pending'];
    /** Braintree's gateway rejection reasons, in words customer care can repeat. */
    private const BT_REJECTED = [
        'three_d_secure' => 'the bank\'s 3D Secure check was not passed',
        'cvv' => 'the security code (CVV) was wrong',
        'avs' => 'the billing address did not match the card',
        'avs_and_cvv' => 'the billing address and the security code did not match the card',
        'fraud' => 'it was flagged as possible fraud',
        'risk_threshold' => 'it was flagged as risky',
        'duplicate' => 'it was a duplicate of an earlier payment',
        'token_issue' => 'the card details had expired in the browser',
        'application_incomplete' => 'the payment account is not fully set up',
    ];

    /** The bank's most common refusal codes, explained (the processor text is kept beside them). */
    private const BT_CODES = [
        '2000' => 'the bank refused without giving a reason; the customer should call the bank or use another card',
        '2001' => 'there was not enough money on the card',
        '2002' => 'the card\'s spending limit was reached',
        '2004' => 'the card has expired',
        '2005' => 'the card number was wrong',
        '2010' => 'the security code (CVV) was refused',
        '2014' => 'the bank suspected fraud; the customer should call the bank',
        '2015' => 'the card is not allowed for this kind of payment',
        '2038' => 'the bank refused the payment',
        '2044' => 'the bank wants the customer to call it before allowing the payment',
        '2046' => 'the bank refused the payment',
        '2057' => 'the customer or the bank set a restriction on the card (for example on online payments)',
        '2059' => 'the address check failed',
    ];

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var ModuleManager */
    private ModuleManager $modules;
    /** @var ObjectManagerInterface */
    private ObjectManagerInterface $objectManager;
    /** @var UrlInterface */
    private UrlInterface $url;
    /** @var CacheInterface */
    private CacheInterface $cache;
    /** @var LoggerInterface */
    private LoggerInterface $logger;

    /**
     * @param ResourceConnection $resource
     * @param ScopeConfigInterface $scopeConfig
     * @param ModuleManager $modules
     * @param ObjectManagerInterface $objectManager
     * @param UrlInterface $url
     * @param CacheInterface $cache
     * @param LoggerInterface $logger
     */
    public function __construct(
        ResourceConnection $resource,
        ScopeConfigInterface $scopeConfig,
        ModuleManager $modules,
        ObjectManagerInterface $objectManager,
        UrlInterface $url,
        CacheInterface $cache,
        LoggerInterface $logger
    ) {
        $this->resource = $resource;
        $this->scopeConfig = $scopeConfig;
        $this->modules = $modules;
        $this->objectManager = $objectManager;
        $this->url = $url;
        $this->cache = $cache;
        $this->logger = $logger;
    }

    /**
     * Findings, most telling first. Each: level good (it worked out), bad (what went wrong), warn, info; the text is
     * already translated; url links to the order when there is one. Kept 10 minutes per alert (Braintree is asked).
     *
     * @param array<string, mixed> $a an alert row (raw e-mail, not masked)
     * @param bool $masked the shop's policy hides this customer's contact details: findings leave out the city, the
     *     postcode and any e-mail address
     * @return list<array{level: string, text: string, url: string|null}>
     */
    public function forAlert(array $a, bool $masked = false): array
    {
        $key = self::CACHE_TAG . '_' . (int)$a['alert_id'] . '_' . md5((string)$a['last_seen_at'] . (string)$a['status'] . ($masked ? 'm' : ''));
        $hit = $this->cache->load($key);
        if ($hit !== false) {
            return json_decode((string)$hit, true) ?: [];
        }
        $out = [];
        $context = is_array($a['context'] ?? null) ? $a['context'] : (json_decode((string)($a['context'] ?? ''), true) ?: []);
        $at = (string)($a['happened_at'] ?? '') ?: (string)$a['detected_at'];
        $cart = isset(Detector::CART_RULES[$a['rule']]);
        foreach ([
            fn() => $this->orders($a, $at, $cart),
            fn() => in_array($a['rule'], ['stuck_payment', 'place_failed', 'payment_pending'], true) ? $this->braintree($a, $context, $at, $cart) : [],
            fn() => $a['rule'] === 'stuck_shipping' ? $this->shipping($a, $masked) : [],
            fn() => $a['rule'] === 'no_email' ? $this->email($a, $masked) : [],
        ] as $check) {
            try {
                $out = array_merge($out, $check());
            } catch (\Throwable $e) {
                // ponytail: one failed check must not hide the others; the reason goes to the log, not to the screen
                $this->logger->warning('SMCstylus_Dashboard alert check failed: ' . $e->getMessage());
                $out[] = $this->finding('info', __('One of the automatic checks could not run.'));
            }
        }
        $this->cache->save(json_encode($out), $key, [self::CACHE_TAG], self::CACHE_TTL);
        return $out;
    }

    /** Orders of the same e-mail from a day before the alert on, other than the alert's own order. */
    private function orders(array $a, string $at, bool $cart): array
    {
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll(
            'SELECT entity_id, increment_id, state, status, base_grand_total, base_currency_code, created_at FROM ' . $this->resource->getTableName('sales_order')
            . ' WHERE customer_email = ? AND created_at >= ? AND entity_id <> ? ORDER BY created_at DESC LIMIT 5',
            [(string)$a['email'], gmdate('Y-m-d H:i:s', (int)strtotime($at . ' UTC') - 86400), (int)($a['order_id'] ?? 0)]
        );
        $out = [];
        foreach ($rows as $o) {
            $url = $this->url->getUrl('sales/order/view', ['order_id' => (int)$o['entity_id']]);
            $what = ['#' . $o['increment_id'], (string)$o['status'], number_format((float)$o['base_grand_total'], 2) . ' ' . $o['base_currency_code'], substr((string)$o['created_at'], 0, 16) . ' UTC'];
            if ($o['state'] === 'canceled') {
                $out[] = $this->finding('bad', __('An order attempt was canceled: %1 (%2), %3, %4.', ...$what), $url);
            } elseif (in_array($o['state'], ['pending_payment', 'payment_review'], true)) {
                $out[] = $this->finding('warn', __('An order is still waiting for its payment: %1 (%2), %3, %4.', ...$what), $url);
            } else {
                $out[] = $this->finding('good', __('The customer placed an order: %1 (%2), %3, %4.', ...$what), $url);
            }
        }
        if (!$rows && $cart) {
            $out[] = $this->finding('info', __('No order from this customer since then.'));
        }
        return $out;
    }

    /**
     * The card payments Braintree saw: by the order number Magento sent (the order, or the number the cart reserved),
     * else by the customer's e-mail, from 3 hours before to 1 hour after.
     */
    private function braintree(array $a, array $context, string $at, bool $cart): array
    {
        $method = $cart ? (string)($context['payment'] ?? '') : (string)$this->resource->getConnection()->fetchOne(
            'SELECT method FROM ' . $this->resource->getTableName('sales_order_payment') . ' WHERE parent_id = ?', [(int)$a['order_id']]
        );
        if (strpos($method, 'braintree') !== 0 || !$this->modules->isEnabled('PayPal_Braintree') || !class_exists(\Braintree\TransactionSearch::class)) {
            return [];
        }
        $db = $this->resource->getConnection();
        $number = $cart
            ? (string)$db->fetchOne('SELECT reserved_order_id FROM ' . $this->resource->getTableName('quote') . ' WHERE entity_id = ?', [(int)$a['quote_id']])
            : (string)($context['increment_id'] ?? '');
        $time = (int)strtotime($at . ' UTC');
        // the adapter sets the shop's Braintree credentials on the SDK; the search itself is read-only
        $this->objectManager->get(\PayPal\Braintree\Model\Adapter\BraintreeAdapter::class);
        $filters = [\Braintree\TransactionSearch::createdAt()->between(new \DateTime('@' . ($time - 3 * 3600)), new \DateTime('@' . ($time + 3600)))];
        $filters[] = $number !== '' ? \Braintree\TransactionSearch::orderId()->is($number) : \Braintree\TransactionSearch::customerEmail()->is((string)$a['email']);
        $out = [];
        $n = 0;
        foreach (\Braintree\Transaction::search($filters) as $t) {
            if (++$n > 5) {
                break;
            }
            $card = $t->creditCardDetails ?? null;
            $cardText = $card && $card->last4 ? trim(($card->cardType ?? '') . ' •••• ' . $card->last4) : '';
            $when = $t->createdAt instanceof \DateTime ? $t->createdAt->format('Y-m-d H:i') . ' UTC' : '';
            $amount = number_format((float)$t->amount, 2) . ' ' . ($t->currencyIsoCode ?? '');
            if (in_array($t->status, self::BT_OK, true)) {
                $out[] = $this->finding('good', __('Card payment accepted by the bank: %1, %2, %3.', $amount, $cardText ?: '—', $when));
                continue;
            }
            $reason = $t->status === 'gateway_rejected'
                ? (string)__(self::BT_REJECTED[$t->gatewayRejectionReason ?? ''] ?? 'it was refused by the payment gateway (%1)', (string)($t->gatewayRejectionReason ?? ''))
                : trim((isset(self::BT_CODES[(string)$t->processorResponseCode]) ? __(self::BT_CODES[(string)$t->processorResponseCode]) . ' — ' : '')
                    . __('the bank answered "%1"', trim(($t->processorResponseText ?? '') . ($t->processorResponseCode ? ' (' . $t->processorResponseCode . ')' : '')) ?: $t->status));
            $out[] = $this->finding('bad', __('Card payment refused: %1. %2, %3, %4.', $reason, $amount, $cardText ?: '—', $when));
        }
        if (!$out) {
            $out[] = $this->finding('warn', __('No card payment reached Braintree around that time: the customer most likely stopped at the card form or at the bank\'s 3D Secure check, before the bank was asked.'));
        }
        return $out;
    }

    /** Delivery prices Magento finds now for the cart's address, in the cart's store. */
    private function shipping(array $a, bool $masked): array
    {
        /** @var \Magento\Quote\Api\CartRepositoryInterface $quotes */
        $quotes = $this->objectManager->get(\Magento\Quote\Api\CartRepositoryInterface::class);
        $emulation = $this->objectManager->get(\Magento\Store\Model\App\Emulation::class);
        $quote = $quotes->get((int)$a['quote_id']);
        $address = $quote->getShippingAddress();
        $where = $masked ? (string)$address->getCountryId()
            : trim(implode(', ', array_filter([trim($address->getPostcode() . ' ' . $address->getCity()), $address->getCountryId()])));
        $emulation->startEnvironmentEmulation((int)$quote->getStoreId(), \Magento\Framework\App\Area::AREA_FRONTEND, true);
        try {
            // in memory only: nothing is saved
            $address->setCollectShippingRates(true)->collectShippingRates();
            $rates = $address->getAllShippingRates();
        } finally {
            $emulation->stopEnvironmentEmulation();
        }
        $ok = $errors = [];
        foreach ($rates as $r) {
            if ($r->getErrorMessage()) {
                $errors[] = $r->getCarrierTitle() . ': ' . $r->getErrorMessage();
            } else {
                $ok[] = trim($r->getCarrierTitle() . ' ' . $r->getMethodTitle()) . ' ' . number_format((float)$r->getPrice(), 2);
            }
        }
        if ($ok) {
            return [$this->finding('good', __('Delivery prices exist now for %1: %2. Ask the customer to try again.', $where ?: '—', implode('; ', array_slice($ok, 0, 4))))];
        }
        return [$this->finding('bad', $errors
            ? __('No delivery price for %1. The delivery methods answer: %2.', $where ?: '—', implode('; ', array_slice($errors, 0, 4)))
            : __('No delivery price for %1: no delivery method covers this address.', $where ?: '—'))];
    }

    /** Why the order confirmation did not leave: e-mails off, the sending job, or the mail log of SMCstylus MailManager. */
    private function email(array $a, bool $masked): array
    {
        $store = (int)$a['store_id'];
        if (!$this->scopeConfig->isSetFlag('sales_email/order/enabled', ScopeInterface::SCOPE_STORE, $store)) {
            return [$this->finding('bad', __('Order confirmation e-mails are turned off for this store view (Stores > Configuration > Sales Emails).'))];
        }
        $db = $this->resource->getConnection();
        $out = [];
        $log = $this->resource->getTableName('smcstylus_mailmanager_email');
        if ($db->isTableExists($log)) {
            $mail = $db->fetchRow("SELECT status, last_error, attempts, created_at FROM $log WHERE order_id = ? ORDER BY email_id DESC LIMIT 1", [(int)$a['order_id']]);
            if ($mail) {
                $out[] = $this->finding($mail['last_error'] ? 'bad' : 'info', $mail['last_error']
                    ? __('The mail server refused the e-mail (%1 attempts): %2', (int)$mail['attempts'], mb_substr($masked ? (string)preg_replace('/[^\s<>"\'@]+@[^\s<>"\'@]+/', '•••@•••', (string)$mail['last_error']) : (string)$mail['last_error'], 0, 200))
                    : __('The e-mail log shows it as "%1".', (string)$mail['status']));
            }
        }
        if ($this->scopeConfig->isSetFlag('sales_email/general/async_sending')) {
            $last = (string)$db->fetchOne('SELECT MAX(finished_at) FROM ' . $this->resource->getTableName('cron_schedule')
                . " WHERE job_code = 'sales_send_order_emails' AND status = 'success'");
            $stale = $last === '' || (int)strtotime($last . ' UTC') < time() - 1800;
            $out[] = $this->finding($stale ? 'bad' : 'info', $stale
                ? __('E-mails leave through a scheduled job that has not run for more than 30 minutes (last run: %1): tell your developer.', $last !== '' ? substr($last, 0, 16) . ' UTC' : '—')
                : __('The e-mail sending job runs normally (last run: %1).', substr($last, 0, 16) . ' UTC'));
        }
        if (!$out) {
            $out[] = $this->finding('warn', __('Magento tried to send the e-mail and it did not leave: the mail server probably refused it.'));
        }
        return $out;
    }

    private function finding(string $level, $text, ?string $url = null): array
    {
        return ['level' => $level, 'text' => (string)$text, 'url' => $url];
    }
}
