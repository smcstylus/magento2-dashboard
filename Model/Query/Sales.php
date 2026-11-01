<?php
/**
 * SMCstylus_Dashboard – Sales queries.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Query;

use Magento\Framework\App\ResourceConnection;
use SMCstylus\Dashboard\Model\Rate\Converter;

class Sales
{
    private const METRICS = ['sales', 'orders', 'aov'];

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var Converter */
    private Converter $converter;
    /** @var PeriodResolver */
    private PeriodResolver $periods;

    /**
     * @param ResourceConnection $resource
     * @param Converter $converter
     * @param PeriodResolver $periods
     */
    public function __construct(ResourceConnection $resource, Converter $converter, PeriodResolver $periods)
    {
        $this->resource = $resource;
        $this->converter = $converter;
        $this->periods = $periods;
    }

    /**
     * Net sales = grand total - refunded, canceled orders excluded. $previous = the window right before the period.
     *
     * @return array{sales: float, orders: int, aov: float, tax: float, shipping: float, qty: float, warnings: string[]}
     */
    public function totals(Filter $filter, bool $previous = false): array
    {
        $span = $this->periods->span($filter, $previous);
        $sum = $this->sum($this->fetch($filter, $span), $filter->currency);
        return [
            'sales' => $sum['sales'], 'orders' => $sum['orders'], 'aov' => $sum['aov'], 'tax' => $sum['tax'],
            'shipping' => $sum['shipping'], 'qty' => $sum['qty'], 'warnings' => $sum['warnings'],
        ];
    }

    /**
     * Over all days in scope, whatever the period.
     *
     * @return array{sales: float, aov: float, since_year: int|null, warnings: string[]}
     */
    public function lifetime(Filter $filter): array
    {
        $rows = $this->fetch($filter, null);
        $first = null;
        foreach ($rows as $row) {
            if ($row['orders'] > 0 && ($first === null || $row['day'] < $first)) {
                $first = $row['day'];
            }
        }
        $sum = $this->sum($rows, $filter->currency, ['sales']);
        return [
            'sales' => $sum['sales'], 'aov' => $sum['aov'],
            'since_year' => $first === null ? null : (int)substr($first, 0, 4), 'warnings' => $sum['warnings'],
        ];
    }

    /**
     * One point per bucket (empty = 0); the previous series has the same number of points, aligned by index.
     *
     * @param string $metric sales|orders|aov
     * @return array{current: list<array{t: string, v: float}>, previous: list<array{t: string, v: float}>, warnings: string[]}
     */
    public function series(Filter $filter, string $metric): array
    {
        if (!in_array($metric, self::METRICS, true)) {
            throw new \InvalidArgumentException('Unknown metric ' . $metric);
        }
        $warnings = [];
        $out = [];
        $cur = $this->periods->span($filter);
        $prev = $this->periods->span($filter, true);
        // one query over previous.start .. current.end, split by key in PHP
        $rows = $this->fetch($filter, ['start' => $prev['start'], 'end' => $cur['end'], 'keys' => [], 'bucket' => $cur['bucket']]);
        foreach (['current' => $cur, 'previous' => $prev] as $name => $span) {
            $byKey = array_fill_keys($span['keys'], []);
            foreach ($rows as $row) {
                if (isset($byKey[$row['key']])) {
                    $byKey[$row['key']][] = $row;
                }
            }
            $points = [];
            foreach ($byKey as $key => $bucketRows) {
                $sum = $this->sum($bucketRows, $filter->currency, $metric === 'orders' ? [] : ['sales']);
                $warnings = array_merge($warnings, $sum['warnings']);
                $points[] = ['t' => (string)$key, 'v' => (float)($metric === 'orders' ? $sum['orders'] : $sum[$metric])];
            }
            $out[$name] = $points;
        }
        $out['warnings'] = array_values(array_unique($warnings));
        return $out;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param string[] $convert money fields to convert
     * @return array{sales: float, orders: int, aov: float, tax: float, shipping: float, qty: float, warnings: string[]}
     */
    private function sum(array $rows, string $currency, array $convert = ['sales', 'tax', 'shipping']): array
    {
        $out = ['sales' => 0.0, 'orders' => 0, 'aov' => 0.0, 'tax' => 0.0, 'shipping' => 0.0, 'qty' => 0.0, 'warnings' => []];
        foreach ($rows as $row) {
            $out['orders'] += $row['orders'];
            $out['qty'] += $row['qty'];
        }
        foreach ($convert as $field) {
            $result = $this->converter->sum(array_map(
                static fn(array $r) => ['day' => $r['day'], 'currency' => $r['currency'], 'amount' => (float)$r[$field]],
                $rows
            ), $currency);
            $out[$field] = $result['total'];
            $out['warnings'] = array_merge($out['warnings'], $result['warnings']);
        }
        $out['warnings'] = array_values(array_unique($out['warnings']));
        $out['aov'] = $out['orders'] > 0 ? $out['sales'] / $out['orders'] : 0.0;
        return $out;
    }

    /**
     * Rows of key (bucket), day (local, for the rate), currency, sales, orders, qty, tax, shipping.
     * $span null = every day of the daily table. 24h reads sales_order, anything else the daily table in one query.
     *
     * @param array{start: \DateTimeImmutable, end: \DateTimeImmutable, keys: string[], bucket: string}|null $span
     * @return list<array<string, mixed>>
     */
    private function fetch(Filter $filter, ?array $span): array
    {
        $db = $this->resource->getConnection();
        $stores = $filter->storeIds;
        $rows = [];
        if ($span !== null && $span['bucket'] === 'hour') {
            $utc = new \DateTimeZone('UTC');
            $sql = 'SELECT created_at, base_currency_code currency,
                    COALESCE(base_grand_total, 0) - COALESCE(base_total_refunded, 0) sales, COALESCE(total_qty_ordered, 0) qty,
                    COALESCE(base_tax_amount, 0) tax, COALESCE(base_shipping_amount, 0) shipping
                FROM ' . $this->resource->getTableName('sales_order')
                . " WHERE state <> 'canceled' AND store_id IS NOT NULL AND created_at >= ? AND created_at < ?"
                . ($stores ? ' AND store_id IN (' . implode(',', array_map('intval', $stores)) . ')' : '');
            foreach ($db->fetchAll($sql, [
                $span['start']->setTimezone($utc)->format('Y-m-d H:i:s'),
                $span['end']->setTimezone($utc)->format('Y-m-d H:i:s'),
            ]) as $row) {
                $local = (new \DateTimeImmutable((string)$row['created_at'], $utc))->setTimezone($filter->now->getTimezone());
                $rows[] = [
                    'key' => $local->format('Y-m-d H:00'), 'day' => $local->format('Y-m-d'), 'currency' => (string)$row['currency'],
                    'sales' => (float)$row['sales'], 'orders' => 1, 'qty' => (float)$row['qty'],
                    'tax' => (float)$row['tax'], 'shipping' => (float)$row['shipping'],
                ];
            }
            return $rows;
        }
        $where = [];
        $bind = [];
        if ($span !== null) {
            $where[] = 'day >= ? AND day <= ?';
            $bind[] = $span['start']->format('Y-m-d');
            $bind[] = $span['end']->modify('-1 day')->format('Y-m-d');
        }
        if ($stores) {
            $where[] = 'store_id IN (' . implode(',', array_map('intval', $stores)) . ')';
        }
        $sql = 'SELECT day, currency, SUM(grand_total - refunded) sales, SUM(orders) orders, SUM(items_qty) qty,
                SUM(tax) tax, SUM(shipping) shipping FROM ' . $this->resource->getTableName('smcstylus_dashboard_daily')
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' GROUP BY day, currency';
        $month = $span !== null && $span['bucket'] === 'month';
        foreach ($db->fetchAll($sql, $bind) as $row) {
            $day = (string)$row['day'];
            $rows[] = [
                'key' => $month ? substr($day, 0, 7) : $day, 'day' => $day, 'currency' => (string)$row['currency'],
                'sales' => (float)$row['sales'], 'orders' => (int)$row['orders'], 'qty' => (float)$row['qty'],
                'tax' => (float)$row['tax'], 'shipping' => (float)$row['shipping'],
            ];
        }
        return $rows;
    }
}
