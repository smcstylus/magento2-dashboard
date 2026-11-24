<?php
/**
 * SMCstylus_Dashboard – To do: invoiced orders still not shipped, open return requests and customers to help (alerts).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use SMCstylus\Dashboard\Model\Alert\Detector;
use SMCstylus\Dashboard\Model\Alert\Lines;
use SMCstylus\Dashboard\Model\Alert\Mask;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Rate\Converter;

class Todo extends AbstractCard
{
    private const LIMIT = 20;
    /** An invoiced order is late when it has waited longer than this. */
    private const UNSHIPPED_DAYS = 2;
    /** SMCstylus_Rma statuses of a request that still needs work (the others are resolved, rejected or canceled). */
    private const RMA_OPEN = "('pending', 'approved', 'received')";
    /** Alerts: rows shown at most, the summary window, the outcomes counted as "helped by us" and "ordered alone". */
    private const ALERTS_LIMIT = 50;
    private const ALERTS_DAYS = 30;
    private const HELPED = ['paid_other_method', 'paid_other_card'];
    private const ALONE = 'ordered_alone';

    /** @var UrlInterface */
    private UrlInterface $url;
    /** @var ModuleManager */
    private ModuleManager $modules;
    /** @var Config */
    private Config $config;
    /** @var AuthorizationInterface */
    private AuthorizationInterface $authorization;
    /** @var Converter */
    private Converter $converter;
    /** @var Lines */
    private Lines $lines;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param UrlInterface $url
     * @param ModuleManager $moduleManager
     * @param Config $config
     * @param AuthorizationInterface $authorization
     * @param Converter $converter
     * @param Lines $lines
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        UrlInterface $url,
        ModuleManager $moduleManager,
        Config $config,
        AuthorizationInterface $authorization,
        Converter $converter,
        Lines $lines
    ) {
        parent::__construct($resource, $periods);
        $this->url = $url;
        $this->modules = $moduleManager;
        $this->config = $config;
        $this->authorization = $authorization;
        $this->converter = $converter;
        $this->lines = $lines;
    }

    public function code(): string
    {
        return 'todo';
    }

    /**
     * The lists are current work, not period-bound. The alerts tab is never cached (Loader::LIVE_TABS) and keeps its tab
     * name in every answer, the denied one included, so no answer of it lands under another tab's cache key.
     */
    public function data(Filter $filter, array $params): array
    {
        $tab = $this->tab($params, ['unshipped', 'returns', 'alerts']);
        if ($tab === 'alerts') {
            return ['tab' => $tab] + $this->alerts($filter, $params);
        }
        return ['tab' => $tab] + ($tab === 'returns' ? $this->returns($filter) : $this->unshipped($filter));
    }

    /**
     * Open orders (not canceled, closed or complete) with an invoice older than two days and no shipment; virtual orders never ship,
     * and orders in a status set as "needs no shipping" (a shop that ships through statuses, not Magento shipments) are left out.
     *
     * @return array<string, mixed>
     */
    private function unshipped(Filter $filter): array
    {
        $db = $this->resource->getConnection();
        $cut = $filter->now->modify('-' . self::UNSHIPPED_DAYS . ' days')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $from = ' FROM ' . $this->table('sales_order') . ' o JOIN (SELECT order_id, MIN(created_at) first_at FROM ' . $this->table('sales_invoice')
            . " GROUP BY order_id) inv ON inv.order_id = o.entity_id
             WHERE o.state NOT IN ('canceled', 'closed', 'complete') AND o.is_virtual = 0 AND o.store_id IS NOT NULL AND inv.first_at < ?"
            . $this->storeSql($filter, 'o.store_id') . ' AND NOT EXISTS (SELECT 1 FROM ' . $this->table('sales_shipment') . ' s WHERE s.order_id = o.entity_id)';
        $done = $this->config->getDoneStatuses();
        if ($done) {
            $from .= ' AND ' . $db->quoteInto('o.status NOT IN (?)', $done);
        }
        // orders invoiced longer ago than the setting are left out of the list and only counted: usually shipped, status never updated
        $older = 0;
        $maxDays = $this->config->getUnshippedMaxDays();
        if ($maxDays > 0) {
            $oldCut = $filter->now->modify('-' . $maxDays . ' days')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $older = (int)$db->fetchOne('SELECT COUNT(*)' . $from . ' AND inv.first_at < ?', [$cut, $oldCut]);
            $from .= ' AND ' . $db->quoteInto('inv.first_at >= ?', $oldCut);
        }
        $count = (int)$db->fetchOne('SELECT COUNT(*)' . $from, [$cut]);
        $rows = $db->fetchAll(
            'SELECT o.entity_id, o.increment_id, o.grand_total, o.order_currency_code, inv.first_at, (SELECT st.code FROM ' . $this->table('store')
            . ' st WHERE st.store_id = o.store_id) store_code' . $from . ' ORDER BY inv.first_at, o.entity_id LIMIT ' . self::LIMIT,
            [$cut]
        );
        $items = [];
        foreach ($rows as $r) {
            $items[] = [
                'id' => (int)$r['entity_id'],
                'increment_id' => (string)$r['increment_id'],
                'invoiced_at' => $this->isoUtc((string)$r['first_at']),
                'days' => $this->daysSince((string)$r['first_at'], $filter),
                'grand_total' => (float)$r['grand_total'],
                'currency' => (string)$r['order_currency_code'],
                'store_code' => (string)$r['store_code'],
                'url' => $this->url->getUrl('sales/order/view', ['order_id' => $r['entity_id']]),
            ];
        }
        return ['count' => $count, 'older' => $older, 'older_days' => $maxDays, 'items' => $items];
    }

    /**
     * Open SMCstylus_Rma requests, newest first; {"empty":"no_rma"} when the module or its table is missing.
     *
     * @return array<string, mixed>
     */
    private function returns(Filter $filter): array
    {
        $db = $this->resource->getConnection();
        $table = $this->table('smcstylus_rma_request');
        if (!$this->modules->isEnabled('SMCstylus_Rma') || !$db->isTableExists($table)) {
            return ['empty' => 'no_rma'];
        }
        $where = 'status IN ' . self::RMA_OPEN . $this->storeSql($filter, 'store_id');
        $row = $db->fetchRow("SELECT COUNT(*) n, MIN(created_at) oldest FROM $table WHERE $where");
        $items = [];
        foreach ($db->fetchAll(
            "SELECT request_id, increment, order_increment, status, created_at FROM $table WHERE $where ORDER BY created_at DESC, request_id DESC LIMIT " . self::LIMIT
        ) as $r) {
            $items[] = [
                'id' => (int)$r['request_id'],
                'increment_id' => (string)$r['increment'],
                'order_increment_id' => (string)$r['order_increment'],
                'status' => (string)$r['status'],
                'created_at' => $this->isoUtc((string)$r['created_at']),
                'days' => $this->daysSince((string)$r['created_at'], $filter),
                'url' => $this->url->getUrl('smcrma/request/view', ['id' => (int)$r['request_id']]),
            ];
        }
        return ['count' => (int)$row['n'], 'oldest_days' => (int)$row['n'] > 0 ? $this->daysSince((string)$row['oldest'], $filter) : null, 'items' => $items];
    }

    /**
     * Customers to help: the counts, up to 50 alerts (newest detected first; filter "open" = open + contacted, "all" adds
     * resolved), contact data masked for unsubscribed customers in policy "block", and the summary of the last 30 days.
     *
     * @return array<string, mixed>
     */
    private function alerts(Filter $filter, array $params): array
    {
        if (!$this->authorization->isAllowed('SMCstylus_Dashboard::card_alerts')) {
            return ['empty' => 'denied'];
        }
        if (!$this->config->isAlertsEnabled()) {
            return ['empty' => 'off'];
        }
        $db = $this->resource->getConnection();
        $table = $this->table(Detector::TABLE);
        if (!$db->isTableExists($table)) {
            return ['empty' => 'not_ready'];
        }
        $show = ($params['filter'] ?? '') === 'all' ? 'all' : 'open';
        $policy = $this->config->getAlertsUnsubscribedPolicy();
        $stores = $this->storeSql($filter, 'a.store_id');
        $counts = $db->fetchRow("SELECT COALESCE(SUM(a.status IN ('open', 'contacted')), 0) n, COALESCE(SUM(a.status = 'open'), 0) fresh FROM $table a WHERE 1 = 1$stores");
        $rows = $db->fetchAll(
            'SELECT a.*, st.code store_code FROM ' . $table . ' a LEFT JOIN ' . $this->table('store') . ' st ON st.store_id = a.store_id WHERE '
            . ($show === 'all' ? '1 = 1' : "a.status IN ('open', 'contacted')") . $stores . ' ORDER BY a.detected_at DESC, a.alert_id DESC LIMIT ' . self::ALERTS_LIMIT
        );
        $items = [];
        $lines = $this->lines->forAlerts($rows);
        $totals = $this->lines->totals($rows);
        foreach ($rows as $r) {
            $subscribed = (bool)$r['subscribed'];
            $masked = $policy === 'block' && !$subscribed;
            $email = (string)$r['email'];
            $name = (string)$r['name'];
            $phone = (string)$r['phone'];
            $context = json_decode((string)$r['context'], true);
            $items[] = [
                'id' => (int)$r['alert_id'],
                'rule' => (string)$r['rule'],
                'status' => (string)$r['status'],
                'outcome' => $r['outcome'] === null ? null : (string)$r['outcome'],
                'note' => $r['note'] === null ? null : (string)$r['note'],
                'handled_by' => $r['handled_by'] === null ? null : (string)$r['handled_by'],
                'handled_at' => $r['handled_at'] === null ? null : $this->isoUtc((string)$r['handled_at']),
                'auto_resolved' => (bool)$r['auto_resolved'],
                'detected_at' => $this->isoUtc((string)$r['detected_at']),
                'happened_at' => $this->isoUtc((string)($r['happened_at'] ?? $r['detected_at'])),
                'last_seen_at' => $this->isoUtc((string)$r['last_seen_at']),
                'email' => $masked ? Mask::email($email) : $email,
                'name' => $masked ? Mask::name($name) : $name,
                'phone' => $masked ? Mask::phone($phone) : $phone,
                'subscribed' => $subscribed,
                'masked' => $masked,
                'amount' => (float)$r['amount'],
                'currency' => (string)$r['currency'],
                'store_code' => (string)$r['store_code'],
                'context' => is_array($context) ? $context : [],
                // cart alerts have no admin page (Open Source has none for a quote): their context carries the summary
                'order_url' => !isset(Detector::CART_RULES[$r['rule']]) && $r['order_id'] !== null
                    ? $this->url->getUrl('sales/order/view', ['order_id' => (int)$r['order_id']]) : null,
                // 1.16.0: what was in the cart (or ordered), and the alert's own page
                'lines' => array_map(function (array $l): array {
                    return $l + ['url' => $l['product_id'] ? $this->url->getUrl('catalog/product/edit', ['id' => $l['product_id']]) : null];
                }, $lines[(int)$r['alert_id']] ?? []),
                'view_url' => $this->url->getUrl('smcdashboard/alerts/view', ['id' => (int)$r['alert_id']]),
                'totals' => isset($totals[(int)$r['alert_id']]) ? ['postcode' => $masked ? '' : $totals[(int)$r['alert_id']]['postcode']] + $totals[(int)$r['alert_id']] : null,
            ];
        }
        return [
            'filter' => $show,
            'policy' => $policy,
            'can_manage' => $this->authorization->isAllowed('SMCstylus_Dashboard::alerts_manage'),
            'count' => (int)$counts['n'],
            'new' => (int)$counts['fresh'],
            'items' => $items,
            'summary' => $this->alertSummary($filter, $table, $stores),
        ];
    }

    /**
     * Last 30 days: cases = alerts detected in the window; helped / alone = alerts resolved in the window with a paid_*
     * outcome / ordered_alone, with their amounts (at detection) converted on the day of detection.
     *
     * @return array<string, mixed>
     */
    private function alertSummary(Filter $filter, string $table, string $stores): array
    {
        $db = $this->resource->getConnection();
        $from = $filter->now->modify('-' . self::ALERTS_DAYS . ' days')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $cases = (int)$db->fetchOne("SELECT COUNT(*) FROM $table a WHERE a.detected_at >= ?$stores", [$from]);
        $groups = ['helped' => [], 'alone' => []];
        foreach ($db->fetchAll(
            "SELECT a.outcome, a.amount, a.currency, a.detected_at FROM $table a WHERE a.status = 'resolved' AND a.handled_at >= ? AND "
            . $db->quoteInto('a.outcome IN (?)', array_merge(self::HELPED, [self::ALONE])) . $stores,
            [$from]
        ) as $r) {
            $groups[$r['outcome'] === self::ALONE ? 'alone' : 'helped'][] = [
                'day' => substr((string)$r['detected_at'], 0, 10), 'currency' => (string)$r['currency'], 'amount' => (float)$r['amount'],
            ];
        }
        $helped = $this->converter->sum($groups['helped'], $filter->currency);
        $alone = $this->converter->sum($groups['alone'], $filter->currency);
        return [
            'days' => self::ALERTS_DAYS,
            'cases' => $cases,
            'helped' => count($groups['helped']),
            'alone' => count($groups['alone']),
            'helped_value' => (float)$helped['total'],
            'alone_value' => (float)$alone['total'],
            'currency' => $filter->currency,
            'warnings' => array_values(array_unique(array_merge($helped['warnings'], $alone['warnings']))),
        ];
    }

    private function daysSince(string $utcTime, Filter $filter): float
    {
        return round(max(0.0, ($filter->now->getTimestamp() - (int)strtotime($utcTime . ' UTC')) / 86400), 1);
    }
}
