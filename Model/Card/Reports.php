<?php
/**
 * SMCstylus_Dashboard – Advanced reports: eight tabs of time series over 6 months, 12 months or 3 years.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Rate\Converter;

class Reports extends AbstractMoneyCard
{
    private const RANGES = ['12m', '6m', '3y'];
    private const TABS = ['stores', 'categories', 'customers', 'payments', 'cart', 'retention', 'refunds', 'shipping'];
    private const TOP_STORES = 5;
    private const TOP_CATEGORIES = 10;
    private const COHORTS = 6;
    private const CART_DAYS = 30;

    /** @var Catalog */
    private Catalog $catalog;
    /** @var Config */
    private Config $config;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Converter $converter
     * @param Catalog $catalog
     * @param Config $config
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        Converter $converter,
        Catalog $catalog,
        Config $config,
        ScopeConfigInterface $scopeConfig
    ) {
        parent::__construct($resource, $periods, $converter);
        $this->catalog = $catalog;
        $this->config = $config;
        $this->scopeConfig = $scopeConfig;
    }

    public function code(): string
    {
        return 'reports';
    }

    public function data(Filter $filter, array $params): array
    {
        $tab = $this->tab($params, self::TABS);
        $range = in_array($params['range'] ?? '', self::RANGES, true) ? (string)$params['range'] : self::RANGES[0];
        $win = $this->window($filter, $range);
        $warnings = [];
        $body = match ($tab) {
            'categories' => $this->categories($filter, $range, $win, $warnings),
            'customers' => $this->customers($filter, $win),
            'payments' => $this->payments($filter, $win, $warnings),
            'cart' => $this->cart($filter),
            'retention' => $this->retention($filter),
            'refunds' => $this->refunds($filter, $win, $warnings),
            'shipping' => $this->shipping($filter, $win),
            default => $this->stores($filter, $win, $warnings),
        };
        // a tab body may replace buckets (retention: its own monthly cohorts; cart: none)
        return array_merge(['currency' => $filter->currency, 'tab' => $tab, 'range' => $range, 'buckets' => $win['labels']], $body,
            ['warnings' => array_values(array_unique($warnings))]);
    }

    /**
     * Buckets ending with the current month (3y: the current quarter) of the filter clock: labels and the UTC bounds
     * (count + 1 values, ascending) of the local calendar months/quarters.
     *
     * @return array{labels: string[], bounds: string[]}
     */
    private function window(Filter $filter, string $range): array
    {
        $step = $range === '3y' ? 3 : 1;
        $count = $range === '6m' ? 6 : 12;
        $month = $filter->now->modify('first day of this month')->setTime(0, 0);
        if ($step === 3) {
            $month = $month->modify('-' . (((int)$month->format('n') - 1) % 3) . ' months');
        }
        $start = $month->modify('-' . (($count - 1) * $step) . ' months');
        $utc = new \DateTimeZone('UTC');
        $labels = [];
        $bounds = [];
        for ($i = 0; $i <= $count; $i++) {
            $at = $start->modify('+' . ($i * $step) . ' months');
            $bounds[] = $at->setTimezone($utc)->format('Y-m-d H:i:s');
            if ($i < $count) {
                $labels[] = $step === 3 ? $at->format('Y') . '-Q' . (intdiv((int)$at->format('n') - 1, 3) + 1) : $at->format('Y-m');
            }
        }
        return ['labels' => $labels, 'bounds' => $bounds];
    }

    /**
     * SQL index of the bucket a UTC datetime column falls in: -1 before the window, count at or after its end.
     *
     * @param string[] $bounds
     */
    private function bucketSql(string $column, array $bounds): string
    {
        $parts = [];
        foreach (array_slice($bounds, 0, -1) as $b) {
            $parts[] = "($column >= '$b')";
        }
        return '(' . implode(' + ', $parts) . ' - 1)';
    }

    /**
     * Orders of the window grouped in SQL by bucket, UTC day (it only picks the rate), base currency and the extra key columns;
     * every row carries n and the net (grand total minus refunded, base currency) next to the extra aggregates.
     *
     * @param array{labels: string[], bounds: string[]} $win
     * @return array<int, array<string, mixed>>
     */
    private function orders(
        Filter $filter,
        array $win,
        string $columns = '',
        string $groupBy = '',
        string $join = ''
    ): array {
        return $this->resource->getConnection()->fetchAll(
            'SELECT ' . $this->bucketSql('o.created_at', $win['bounds']) . ' b, DATE(o.created_at) day, o.base_currency_code currency, COUNT(*) n,
                SUM(COALESCE(o.base_grand_total, 0) - COALESCE(o.base_total_refunded, 0)) net' . ($columns !== '' ? ", $columns" : '')
            . ' FROM ' . $this->table('sales_order') . " o $join
             WHERE o.state <> 'canceled' AND o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ?" . $this->storeSql($filter, 'o.store_id')
            . ' GROUP BY b, DATE(o.created_at), o.base_currency_code' . ($groupBy !== '' ? ", $groupBy" : ''),
            [$win['bounds'][0], end($win['bounds'])]
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param string[] $warnings
     */
    private function conv(array $row, string $field, Filter $filter, array &$warnings): float
    {
        return $this->convertDay((string)$row['day'], (string)$row['currency'], (float)$row[$field], $filter, $warnings);
    }

    /**
     * Net sales per store and bucket: the five biggest stores of the range, the rest summed in "other".
     *
     * @param array{labels: string[], bounds: string[]} $win
     * @param string[] $warnings
     * @return array<string, mixed>
     */
    private function stores(Filter $filter, array $win, array &$warnings): array
    {
        $by = [];
        foreach ($this->orders($filter, $win, 'o.store_id sid', 'sid') as $o) {
            $by[(int)$o['sid']] ??= array_fill(0, count($win['labels']), 0.0);
            $by[(int)$o['sid']][(int)$o['b']] += $this->conv($o, 'net', $filter, $warnings);
        }
        $total = array_map('array_sum', $by);
        uksort($by, static fn(int $a, int $b) => [$total[$b], $a] <=> [$total[$a], $b]);
        $names = $this->resource->getConnection()->fetchPairs('SELECT store_id, name FROM ' . $this->table('store'));
        $series = [];
        $other = array_fill(0, count($win['labels']), 0.0);
        foreach (array_keys($by) as $rank => $sid) {
            if ($rank < self::TOP_STORES) {
                $series[] = ['key' => $sid, 'label' => (string)($names[$sid] ?? '#' . $sid), 'values' => $by[$sid]];
                continue;
            }
            foreach ($by[$sid] as $i => $v) {
                $other[$i] += $v;
            }
        }
        if (count($by) > self::TOP_STORES) {
            $series[] = ['key' => 'other', 'label' => 'Other', 'values' => $other];
        }
        return ['series' => $series];
    }

    /**
     * Top categories by value over the whole range (Catalog's value formula) with the change against the range of the same
     * length right before; the share is of the sum over all categories (an item in several categories counts in each).
     *
     * @param array{labels: string[], bounds: string[]} $win
     * @param string[] $warnings
     * @return array<string, mixed>
     */
    private function categories(Filter $filter, string $range, array $win, array &$warnings): array
    {
        $now = $this->catalog->categoryValues($filter, $win['bounds'][0], end($win['bounds']), $warnings);
        $months = $range === '3y' ? 36 : ($range === '6m' ? 6 : 12);
        $utc = new \DateTimeZone('UTC');
        $prevFrom = (new \DateTimeImmutable($win['bounds'][0], $utc))->setTimezone($filter->now->getTimezone())->modify("-$months months")
            ->setTimezone($utc)->format('Y-m-d H:i:s');
        $prev = $this->catalog->categoryValues($filter, $prevFrom, $win['bounds'][0], $warnings);
        usort($now, static fn(array $a, array $b) => [$b['value'], $a['category_id']] <=> [$a['value'], $b['category_id']]);
        $sum = array_sum(array_column($now, 'value'));
        $top = array_slice($now, 0, self::TOP_CATEGORIES);
        $names = $this->catalog->categoryNames(array_column($top, 'category_id'));
        $rows = [];
        foreach ($top as $r) {
            $p = $prev[$r['category_id']]['value'] ?? 0.0;
            $rows[] = ['category_id' => $r['category_id'], 'name' => (string)($names[$r['category_id']] ?? ''), 'value' => $r['value'], 'qty' => $r['qty'],
                'share_pct' => $sum > 0 ? $r['value'] / $sum * 100 : 0.0, 'delta_pct' => $p > 0 ? ($r['value'] - $p) / $p * 100 : null];
        }
        return ['rows' => $rows];
    }

    /**
     * Orders per bucket of new customers (first non-canceled order, any store, in that bucket), returning ones (an earlier
     * bucket or before the window) and guests.
     *
     * @param array{labels: string[], bounds: string[]} $win
     * @return array<string, mixed>
     */
    private function customers(Filter $filter, array $win): array
    {
        $order = $this->table('sales_order');
        $db = $this->resource->getConnection();
        $first = "LEFT JOIN (SELECT customer_id, MIN(created_at) first_at FROM $order WHERE customer_id IS NOT NULL AND state <> 'canceled' AND created_at < "
            . $db->quote(end($win['bounds'])) . ' GROUP BY customer_id) f ON f.customer_id = o.customer_id';
        $group = "IF(o.customer_id IS NULL, 'guests', IF(" . $this->bucketSql('f.first_at', $win['bounds']) . ' = ' . $this->bucketSql('o.created_at', $win['bounds'])
            . ", 'new', 'returning'))";
        $out = ['new' => 0, 'returning' => 0, 'guests' => 0];
        $values = array_map(static fn() => array_fill(0, count($win['labels']), 0), $out);
        foreach ($db->fetchAll(
            'SELECT ' . $this->bucketSql('o.created_at', $win['bounds']) . " b, $group grp, COUNT(*) n FROM $order o $first
             WHERE o.state <> 'canceled' AND o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ?" . $this->storeSql($filter, 'o.store_id') . ' GROUP BY b, grp',
            [$win['bounds'][0], end($win['bounds'])]
        ) as $r) {
            $values[$r['grp']][(int)$r['b']] += (int)$r['n'];
        }
        return ['series' => [['key' => 'new', 'values' => $values['new']], ['key' => 'returning', 'values' => $values['returning']],
            ['key' => 'guests', 'values' => $values['guests']]]];
    }

    /**
     * Payment methods over the range (non-canceled orders) and the refusals: canceled orders that were never invoiced, as a
     * share of every order of the range.
     *
     * @param array{labels: string[], bounds: string[]} $win
     * @param string[] $warnings
     * @return array<string, mixed>
     */
    private function payments(Filter $filter, array $win, array &$warnings): array
    {
        $by = [];
        foreach ($this->orders(
            $filter,
            $win,
            "COALESCE(NULLIF(p.method, ''), 'unknown') meth",
            'meth',
            'LEFT JOIN ' . $this->table('sales_order_payment') . ' p ON p.parent_id = o.entity_id'
        ) as $o) {
            $by[$o['meth']] ??= ['method' => (string)$o['meth'], 'orders' => 0, 'sales' => 0.0];
            $by[$o['meth']]['orders'] += (int)$o['n'];
            $by[$o['meth']]['sales'] += $this->conv($o, 'net', $filter, $warnings);
        }
        $all = array_sum(array_column($by, 'orders'));
        $rows = [];
        foreach ($by as $r) {
            $title = trim((string)$this->scopeConfig->getValue('payment/' . $r['method'] . '/title'));
            $rows[] = ['method' => $r['method'], 'title' => $title !== '' ? $title : $r['method'], 'orders' => $r['orders'],
                'share_pct' => $r['orders'] / $all * 100, 'aov' => $r['sales'] / $r['orders'], 'sales' => $r['sales']];
        }
        usort($rows, static fn(array $a, array $b) => [$b['sales'], $a['method']] <=> [$a['sales'], $b['method']]);
        $counts = $this->resource->getConnection()->fetchRow(
            "SELECT COUNT(*) n, COALESCE(SUM(o.state = 'canceled' AND COALESCE(o.total_invoiced, 0) = 0), 0) failed FROM " . $this->table('sales_order')
            . ' o WHERE o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ?' . $this->storeSql($filter, 'o.store_id'),
            [$win['bounds'][0], end($win['bounds'])]
        );
        $n = (int)$counts['n'];
        return ['rows' => $rows, 'refusal' => ['failed' => (int)$counts['failed'], 'share_pct' => $n > 0 ? (int)$counts['failed'] / $n * 100 : 0.0]];
    }

    /**
     * The cart funnel of quotes created in the last 30 days (not the range); each step is a subset of the one before it (checkout: a shipping address with a country or
     * an order already placed, so virtual quotes count; ordered: an order exists for the reserved order number).
     *
     * @return array<string, mixed>
     */
    private function cart(Filter $filter): array
    {
        $utc = new \DateTimeZone('UTC');
        $q = $this->table('quote');
        $address = 'EXISTS (SELECT 1 FROM ' . $this->table('quote_address') . " a WHERE a.quote_id = q.entity_id AND a.address_type = 'shipping' AND a.country_id IS NOT NULL)";
        $placed = 'EXISTS (SELECT 1 FROM ' . $this->table('sales_order') . ' o WHERE o.increment_id = q.reserved_order_id)';
        $row = $this->resource->getConnection()->fetchRow(
            "SELECT COUNT(*) created, COALESCE(SUM(q.items_count > 0), 0) with_items, COALESCE(SUM(q.items_count > 0 AND ($address OR $placed)), 0) checkout,
                COALESCE(SUM(q.items_count > 0 AND $placed), 0) ordered
             FROM $q q WHERE q.created_at >= ? AND q.created_at < ?" . $this->storeSql($filter, 'q.store_id'),
            [$filter->now->modify('-' . self::CART_DAYS . ' days')->setTimezone($utc)->format('Y-m-d H:i:s'), $filter->now->setTimezone($utc)->format('Y-m-d H:i:s')]
        );
        $steps = [];
        foreach (['created', 'with_items', 'checkout', 'ordered'] as $key) {
            $steps[] = ['key' => $key, 'n' => (int)$row[$key]];
        }
        return ['buckets' => [], 'note' => 'last_days', 'days' => self::CART_DAYS, 'steps' => $steps];
    }

    /**
     * Registered customers by the month of their first non-canceled order (within the store filter), for the last six months
     * whatever the range: the share of each cohort that ordered again 1..5 months later, null for months still to come.
     *
     * @return array<string, mixed>
     */
    private function retention(Filter $filter): array
    {
        $win = $this->window($filter, '6m');
        $order = $this->table('sales_order');
        $db = $this->resource->getConnection();
        $store = $this->storeSql($filter, 'store_id');
        $cohort = $this->bucketSql('f.fa', $win['bounds']);
        $rows = $db->fetchAll(
            'SELECT ' . $cohort . ' coh, ' . $this->bucketSql('o.created_at', $win['bounds']) . " oi, COUNT(DISTINCT o.customer_id) n
             FROM (SELECT customer_id, MIN(created_at) fa FROM $order WHERE customer_id IS NOT NULL AND state <> 'canceled' AND store_id IS NOT NULL$store
                AND created_at < ? GROUP BY customer_id HAVING fa >= ?) f
             JOIN $order o ON o.customer_id = f.customer_id AND o.state <> 'canceled' AND o.store_id IS NOT NULL" . $this->storeSql($filter, 'o.store_id') . '
                AND o.created_at >= ? AND o.created_at < ?
             GROUP BY coh, oi',
            [end($win['bounds']), $win['bounds'][0], $win['bounds'][0], end($win['bounds'])]
        );
        $n = [];
        foreach ($rows as $r) {
            $n[(int)$r['coh']][(int)$r['oi']] = (int)$r['n'];
        }
        $out = [];
        foreach ($win['labels'] as $c => $label) {
            $size = $n[$c][$c] ?? 0;
            $pct = [];
            for ($k = 1; $k < self::COHORTS; $k++) {
                $pct[] = $c + $k >= self::COHORTS || $size === 0 ? null : ($n[$c][$c + $k] ?? 0) / $size * 100;
            }
            $out[] = ['cohort' => $label, 'customers' => $size, 'pct' => $pct];
        }
        return ['buckets' => $win['labels'], 'rows' => $out];
    }

    /**
     * Per bucket: refunded amount as a share of the grand total (non-canceled orders, converted) and canceled orders as a share
     * of all orders.
     *
     * @param array{labels: string[], bounds: string[]} $win
     * @param string[] $warnings
     * @return array<string, mixed>
     */
    private function refunds(Filter $filter, array $win, array &$warnings): array
    {
        $count = count($win['labels']);
        $refunded = $grand = array_fill(0, $count, 0.0);
        foreach ($this->orders($filter, $win, 'SUM(COALESCE(o.base_total_refunded, 0)) refunded, SUM(COALESCE(o.base_grand_total, 0)) grand') as $o) {
            $refunded[(int)$o['b']] += $this->conv($o, 'refunded', $filter, $warnings);
            $grand[(int)$o['b']] += $this->conv($o, 'grand', $filter, $warnings);
        }
        $all = $canceled = array_fill(0, $count, 0);
        foreach ($this->resource->getConnection()->fetchAll(
            'SELECT ' . $this->bucketSql('o.created_at', $win['bounds']) . " b, COUNT(*) n, SUM(o.state = 'canceled') canceled FROM " . $this->table('sales_order')
            . ' o WHERE o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ?' . $this->storeSql($filter, 'o.store_id') . ' GROUP BY b',
            [$win['bounds'][0], end($win['bounds'])]
        ) as $r) {
            $all[(int)$r['b']] = (int)$r['n'];
            $canceled[(int)$r['b']] = (int)$r['canceled'];
        }
        $refPct = $canPct = [];
        for ($i = 0; $i < $count; $i++) {
            $refPct[] = $grand[$i] > 0 ? $refunded[$i] / $grand[$i] * 100 : 0.0;
            $canPct[] = $all[$i] > 0 ? $canceled[$i] / $all[$i] * 100 : 0.0;
        }
        return ['series' => [['key' => 'refunded_pct', 'values' => $refPct], ['key' => 'canceled_pct', 'values' => $canPct]]];
    }

    /**
     * Average days per bucket (by order month, non-canceled orders): order to first invoice, first invoice to first shipment,
     * first shipment to the first history row with the delivered status (series left out without that status). A step
     * counts only where its end is not before its start (shipping before invoicing, e.g. cash on delivery, is skipped);
     * null for a bucket without data.
     *
     * @param array{labels: string[], bounds: string[]} $win
     * @return array<string, mixed>
     */
    private function shipping(Filter $filter, array $win): array
    {
        $db = $this->resource->getConnection();
        // first row per order of a table, as a derived table with its time in "fa"
        $first = fn(string $table, string $key, string $where = '1 = 1') => '(SELECT ' . $key . ', MIN(created_at) fa FROM ' . $this->table($table)
            . " WHERE $where GROUP BY $key)";
        $invoice = $first('sales_invoice', 'order_id');
        $shipment = $first('sales_shipment', 'order_id');
        // step => [join to the orders, start, end, guard]
        $steps = [
            'to_invoice' => ["$invoice a ON a.order_id = o.entity_id", 'o.created_at', 'a.fa', ''],
            'to_shipment' => ["($invoice a JOIN $shipment c ON c.order_id = a.order_id) ON a.order_id = o.entity_id", 'a.fa', 'c.fa', ' AND c.fa >= a.fa'],
        ];
        $delivered = $this->config->getDeliveredStatus();
        if ($delivered !== null) {
            $history = $first('sales_order_status_history', 'parent_id', 'status = ' . $db->quote($delivered));
            $steps['to_delivered'] = ["($shipment a JOIN $history c ON c.parent_id = a.order_id) ON a.order_id = o.entity_id", 'a.fa', 'c.fa', ' AND c.fa >= a.fa'];
        }
        $series = [];
        foreach ($steps as $key => [$from, $start, $end, $guard]) {
            $values = array_fill(0, count($win['labels']), null);
            foreach ($db->fetchAll(
                'SELECT ' . $this->bucketSql('o.created_at', $win['bounds']) . " b, AVG(TIMESTAMPDIFF(SECOND, $start, $end)) / 86400 days
                 FROM " . $this->table('sales_order') . " o JOIN $from"
                . " WHERE o.state <> 'canceled' AND o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ?$guard" . $this->storeSql($filter, 'o.store_id')
                . ' GROUP BY b',
                [$win['bounds'][0], end($win['bounds'])]
            ) as $r) {
                $values[(int)$r['b']] = round((float)$r['days'], 2);
            }
            $series[] = ['key' => $key, 'values' => $values];
        }
        return ['series' => $series];
    }
}
