<?php
/**
 * SMCstylus_Dashboard – Daily aggregate builder.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Aggregate;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\FlagManager;
use Magento\Store\Model\ScopeInterface;

class Builder
{
    public const CURSOR_FLAG = 'smcstylus_dashboard_rebuild_cursor';
    public const CACHE_TAG = 'smcstylus_dashboard';

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var FlagManager */
    private FlagManager $flags;
    /** @var CacheInterface */
    private CacheInterface $cache;
    /** @var \DateTimeZone|null */
    private ?\DateTimeZone $tz = null;

    /**
     * @param ResourceConnection $resource
     * @param ScopeConfigInterface $scopeConfig
     * @param FlagManager $flags
     * @param CacheInterface $cache
     */
    public function __construct(
        ResourceConnection $resource,
        ScopeConfigInterface $scopeConfig,
        FlagManager $flags,
        CacheInterface $cache
    ) {
        $this->resource = $resource;
        $this->scopeConfig = $scopeConfig;
        $this->flags = $flags;
        $this->cache = $cache;
    }

    /**
     * Replaces the rows of the given days (Y-m-d in the config timezone), one transaction per day.
     *
     * @param string[] $days
     * @return int rows written
     */
    public function rebuildDays(array $days): int
    {
        $rows = 0;
        try {
            foreach (array_unique($days) as $day) {
                $rows += $this->rebuildDay((string)$day);
            }
        } finally {
            $this->cache->clean([self::CACHE_TAG]);
        }
        return $rows;
    }

    /**
     * Local days touched by orders (updated), credit memos and customers (created) since the given moment.
     *
     * @return string[]
     */
    public function dirtyDaysSince(\DateTimeImmutable $since): array
    {
        $db = $this->resource->getConnection();
        $at = $since->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $times = array_merge(
            $db->fetchCol(
                'SELECT created_at FROM ' . $this->table('sales_order') . ' WHERE updated_at >= ? AND store_id IS NOT NULL',
                [$at]
            ),
            $db->fetchCol(
                'SELECT o.created_at FROM ' . $this->table('sales_creditmemo') . ' c JOIN ' . $this->table('sales_order')
                . ' o ON o.entity_id = c.order_id WHERE c.created_at >= ? AND o.store_id IS NOT NULL',
                [$at]
            ),
            $db->fetchCol('SELECT created_at FROM ' . $this->table('customer_entity') . ' WHERE created_at >= ?', [$at])
        );
        $days = [];
        foreach ($times as $time) {
            $days[$this->localDay((string)$time)] = true;
        }
        $days = array_keys($days);
        sort($days);
        return $days;
    }

    /**
     * Rebuilds from..to (Y-m-d) month by month; the cursor flag holds the last finished month (Y-m).
     * $progress(string $month, int $days, float $seconds) runs after each month; if it throws, the run
     * stops with the cursor on that month.
     */
    public function rebuildRange(string $from, string $to, ?callable $progress = null): int
    {
        $rows = 0;
        $utc = new \DateTimeZone('UTC');
        $end = new \DateTimeImmutable($to, $utc);
        for ($month = (new \DateTimeImmutable($from, $utc))->modify('first day of this month');
             $month <= $end;
             $month = $month->modify('first day of next month')) {
            $start = microtime(true);
            $first = max($month, new \DateTimeImmutable($from, $utc));
            $last = min($month->modify('last day of this month'), $end);
            $days = [];
            for ($d = $first; $d <= $last; $d = $d->modify('+1 day')) {
                $days[] = $d->format('Y-m-d');
            }
            $rows += $this->rebuildDays($days);
            $this->flags->saveFlag(self::CURSOR_FLAG, $month->format('Y-m'));
            if ($progress !== null) {
                $progress($month->format('Y-m'), count($days), microtime(true) - $start);
            }
        }
        $this->flags->deleteFlag(self::CURSOR_FLAG);
        return $rows;
    }

    /** First day after the cursor month, null when no rebuild was interrupted. */
    public function resumeFrom(): ?string
    {
        $cursor = $this->flags->getFlagData(self::CURSOR_FLAG);
        if (!is_string($cursor) || !preg_match('/^\d{4}-\d{2}$/', $cursor)) {
            return null;
        }
        return (new \DateTimeImmutable($cursor . '-01', new \DateTimeZone('UTC')))->modify('+1 month')->format('Y-m-d');
    }

    /** Local day of the oldest order, null when there are none. */
    public function firstOrderDay(): ?string
    {
        $min = $this->resource->getConnection()->fetchOne('SELECT MIN(created_at) FROM ' . $this->table('sales_order'));
        return $min ? $this->localDay((string)$min) : null;
    }

    /** Local day of an order created at the given UTC time; today when it has none yet (an order being placed). */
    public function dayOf(?string $utcTime): string
    {
        return $utcTime ? $this->localDay($utcTime) : $this->today();
    }

    public function today(): string
    {
        return (new \DateTimeImmutable('now', $this->timezone()))->format('Y-m-d');
    }

    private function rebuildDay(string $day): int
    {
        $db = $this->resource->getConnection();
        $daily = $this->table('smcstylus_dashboard_daily');
        $start = new \DateTimeImmutable($day . ' 00:00:00', $this->timezone());
        $utc = new \DateTimeZone('UTC');
        $range = [
            $start->setTimezone($utc)->format('Y-m-d H:i:s'),
            $start->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),
        ];
        $live = "state <> 'canceled'";
        $byStore = [];
        // orders with a NULL store_id (deleted store view) cannot be attributed and are skipped
        foreach ($db->fetchAll(
            "SELECT store_id, NULLIF(MAX(base_currency_code), '') currency,
                SUM($live) orders, COALESCE(SUM(IF($live, total_qty_ordered, 0)), 0) items_qty,
                COALESCE(SUM(IF($live, base_grand_total, 0)), 0) grand_total,
                COALESCE(SUM(IF($live, base_subtotal, 0)), 0) subtotal,
                COALESCE(SUM(IF($live, base_tax_amount, 0)), 0) tax,
                COALESCE(SUM(IF($live, base_shipping_amount, 0)), 0) shipping,
                COALESCE(SUM(IF($live, base_discount_amount, 0)), 0) discount,
                COALESCE(SUM(IF($live, base_total_refunded, 0)), 0) refunded,
                SUM(state = 'canceled') canceled_orders
             FROM " . $this->table('sales_order') . '
             WHERE created_at >= ? AND created_at < ? AND store_id IS NOT NULL GROUP BY store_id',
            $range
        ) as $row) {
            // an order with an empty currency (column is NOT NULL) falls back to the store's base currency
            $row['currency'] = $row['currency'] ?: (string)$this->scopeConfig->getValue(
                'currency/options/base',
                ScopeInterface::SCOPE_STORE,
                (int)$row['store_id']
            );
            $byStore[(int)$row['store_id']] = $row + ['new_customers' => 0];
        }
        foreach ($db->fetchPairs(
            'SELECT store_id, COUNT(*) FROM ' . $this->table('customer_entity')
            . ' WHERE created_at >= ? AND created_at < ? AND store_id IS NOT NULL GROUP BY store_id',
            $range
        ) as $storeId => $count) {
            $storeId = (int)$storeId;
            $byStore[$storeId] = $byStore[$storeId] ?? [
                'store_id' => $storeId, 'currency' => (string)$this->scopeConfig->getValue(
                    'currency/options/base',
                    ScopeInterface::SCOPE_STORE,
                    $storeId
                ),
                'orders' => 0, 'items_qty' => 0, 'grand_total' => 0, 'subtotal' => 0, 'tax' => 0,
                'shipping' => 0, 'discount' => 0, 'refunded' => 0, 'canceled_orders' => 0,
            ];
            $byStore[$storeId]['new_customers'] = (int)$count;
        }

        $db->beginTransaction();
        try {
            $db->delete($daily, ['day = ?' => $day]);
            foreach ($byStore as $row) {
                $db->insert($daily, ['day' => $day] + $row);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return count($byStore);
    }

    private function localDay(string $utcTime): string
    {
        return (new \DateTimeImmutable($utcTime, new \DateTimeZone('UTC')))->setTimezone($this->timezone())->format('Y-m-d');
    }

    private function timezone(): \DateTimeZone
    {
        return $this->tz ??= new \DateTimeZone((string)$this->scopeConfig->getValue('general/locale/timezone') ?: 'UTC');
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
