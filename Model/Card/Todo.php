<?php
/**
 * SMCstylus_Dashboard – To do: invoiced orders still not shipped and open return requests.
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
use Magento\Framework\Module\Manager as ModuleManager;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;

class Todo extends AbstractCard
{
    private const LIMIT = 10;
    /** An invoiced order is late when it has waited longer than this. */
    private const UNSHIPPED_DAYS = 2;
    /** SMCstylus_Rma statuses of a request that still needs work (the others are resolved, rejected or canceled). */
    private const RMA_OPEN = "('pending', 'approved', 'received')";

    /** @var UrlInterface */
    private UrlInterface $url;
    /** @var ModuleManager */
    private ModuleManager $modules;
    /** @var Config */
    private Config $config;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param UrlInterface $url
     * @param ModuleManager $moduleManager
     * @param Config $config
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        UrlInterface $url,
        ModuleManager $moduleManager,
        Config $config
    ) {
        parent::__construct($resource, $periods);
        $this->url = $url;
        $this->modules = $moduleManager;
        $this->config = $config;
    }

    public function code(): string
    {
        return 'todo';
    }

    /**
     * Both lists are current work, not period-bound.
     */
    public function data(Filter $filter, array $params): array
    {
        $tab = $this->tab($params, ['unshipped', 'returns']);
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

    private function daysSince(string $utcTime, Filter $filter): float
    {
        return round(max(0.0, ($filter->now->getTimestamp() - (int)strtotime($utcTime . ' UTC')) / 86400), 1);
    }
}
