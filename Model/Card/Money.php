<?php
/**
 * SMCstylus_Dashboard – Money details: coupons, refunds, payment methods, shipping methods, customer groups and exchange rates.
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
use SMCstylus\Dashboard\Model\Query\StoreScope;
use SMCstylus\Dashboard\Model\Rate\Converter;
use SMCstylus\Dashboard\Model\Rate\RateRepository;

class Money extends AbstractMoneyCard
{
    private const LIMIT = 10;

    /** Days back for the change and the trend line of the Exchange rates tab. */
    private const RATE_DAYS = 30;

    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var StoreScope */
    private StoreScope $scope;
    /** @var Config */
    private Config $config;
    /** @var RateRepository */
    private RateRepository $rates;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Converter $converter
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreScope $scope
     * @param Config $config
     * @param RateRepository $rates
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        Converter $converter,
        ScopeConfigInterface $scopeConfig,
        StoreScope $scope,
        Config $config,
        RateRepository $rates
    ) {
        parent::__construct($resource, $periods, $converter);
        $this->scopeConfig = $scopeConfig;
        $this->scope = $scope;
        $this->config = $config;
        $this->rates = $rates;
    }

    public function code(): string
    {
        return 'money';
    }

    public function data(Filter $filter, array $params): array
    {
        $tab = $this->tab($params, ['coupons', 'refunds', 'payments', 'shipping', 'groups', 'rates']);
        $warnings = [];
        $body = match ($tab) {
            'rates' => $this->exchangeRates($filter),
            'refunds' => $this->refunds($filter, $warnings),
            'payments' => $this->payments($filter, $warnings),
            'shipping' => $this->shipping($filter, $warnings),
            'groups' => $this->groups($filter, $warnings),
            default => $this->coupons($filter, $warnings),
        };
        return ['currency' => $filter->currency, 'tab' => $tab] + $body + ['warnings' => array_values(array_unique($warnings))];
    }

    /**
     * Non-canceled orders of the period grouped in SQL by UTC day (it only picks the rate), base currency and the extra key columns;
     * each row carries the order count n, the net (grand total minus refunded, base currency) and the extra aggregates, so a
     * conversion is needed once per group instead of once per order.
     *
     * @param string $columns extra select list, e.g. "COALESCE(o.customer_group_id, 0) gid" or "SUM(...) refunded" (leading ", " added here)
     * @param string $groupBy extra GROUP BY terms, aliases of the key columns (leading ", " added here)
     * @return array<int, array<string, mixed>>
     */
    private function orders(Filter $filter, string $columns = '', string $groupBy = '', string $join = '', string $where = ''): array
    {
        [$from, $to] = $this->bounds($filter);
        return $this->resource->getConnection()->fetchAll(
            'SELECT DATE(o.created_at) day, o.base_currency_code currency, COUNT(*) n,
                SUM(COALESCE(o.base_grand_total, 0) - COALESCE(o.base_total_refunded, 0)) net' . ($columns !== '' ? ", $columns" : '')
            . ' FROM ' . $this->table('sales_order') . " o $join
             WHERE o.state <> 'canceled' AND o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ? $where" . $this->storeSql($filter, 'o.store_id')
            . ' GROUP BY DATE(o.created_at), o.base_currency_code' . ($groupBy !== '' ? ", $groupBy" : ''),
            [$from, $to]
        );
    }

    /**
     * One amount of a grouped row, converted at the rate of its UTC day.
     *
     * @param array<string, mixed> $row
     * @param string[] $warnings
     */
    private function conv(array $row, string $field, Filter $filter, array &$warnings): float
    {
        return $this->convertDay((string)$row['day'], (string)$row['currency'], (float)$row[$field], $filter, $warnings);
    }

    /**
     * @param string[] $warnings
     * @return array<string, mixed>
     */
    private function coupons(Filter $filter, array &$warnings): array
    {
        $rows = $this->orders(
            $filter,
            'LOWER(TRIM(o.coupon_code)) k, MIN(TRIM(o.coupon_code)) code, SUM(ABS(COALESCE(o.base_discount_amount, 0))) discount',
            'k',
            '',
            "AND o.coupon_code IS NOT NULL AND TRIM(o.coupon_code) <> ''"
        );
        $by = [];
        $discount = 0.0;
        $used = 0;
        foreach ($rows as $o) {
            $key = (string)$o['k'];
            $d = $this->conv($o, 'discount', $filter, $warnings);
            $by[$key] ??= ['code' => (string)$o['code'], 'orders' => 0, 'discount' => 0.0, 'sales' => 0.0];
            $by[$key]['orders'] += (int)$o['n'];
            $by[$key]['discount'] += $d;
            $by[$key]['sales'] += $this->conv($o, 'net', $filter, $warnings);
            $discount += $d;
            $used += (int)$o['n'];
        }
        usort($by, static fn(array $a, array $b) => [$b['orders'], $b['sales'], $a['code']] <=> [$a['orders'], $a['sales'], $b['code']]);
        [$from, $to] = $this->bounds($filter);
        $all = (int)$this->resource->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->table('sales_order') . " o WHERE o.state <> 'canceled' AND o.store_id IS NOT NULL
                AND o.created_at >= ? AND o.created_at < ?" . $this->storeSql($filter, 'o.store_id'),
            [$from, $to]
        );
        return [
            'rows' => array_slice($by, 0, self::LIMIT),
            'totals' => ['orders_with_coupon' => $used, 'share_pct' => $all > 0 ? $used / $all * 100 : 0.0, 'discount' => $discount],
        ];
    }

    /**
     * Refunds are read on the non-canceled orders (a canceled order has nothing to refund); the canceled count and its share
     * are over every order of the period.
     *
     * @param string[] $warnings
     * @return array<string, mixed>
     */
    private function refunds(Filter $filter, array &$warnings): array
    {
        $refunded = $grand = 0.0;
        foreach ($this->orders($filter, 'SUM(COALESCE(o.base_total_refunded, 0)) refunded, SUM(COALESCE(o.base_grand_total, 0)) grand') as $o) {
            $refunded += $this->conv($o, 'refunded', $filter, $warnings);
            $grand += $this->conv($o, 'grand', $filter, $warnings);
        }
        $db = $this->resource->getConnection();
        [$from, $to] = $this->bounds($filter);
        $creditmemos = (int)$db->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->table('sales_creditmemo') . ' WHERE created_at >= ? AND created_at < ?' . $this->storeSql($filter, 'store_id'),
            [$from, $to]
        );
        $counts = $db->fetchRow(
            'SELECT COUNT(*) n, COALESCE(SUM(o.state = \'canceled\'), 0) canceled FROM ' . $this->table('sales_order')
            . ' o WHERE o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ?' . $this->storeSql($filter, 'o.store_id'),
            [$from, $to]
        );
        $n = (int)$counts['n'];
        $canceled = (int)$counts['canceled'];
        return [
            'refunded' => $refunded,
            'refunded_pct' => $grand > 0 ? $refunded / $grand * 100 : 0.0,
            'creditmemos' => $creditmemos,
            'canceled_orders' => $canceled,
            'canceled_pct' => $n > 0 ? $canceled / $n * 100 : 0.0,
        ];
    }

    /**
     * @param string[] $warnings
     * @return array<string, mixed>
     */
    private function payments(Filter $filter, array &$warnings): array
    {
        $by = [];
        foreach ($this->orders(
            $filter,
            "COALESCE(NULLIF(p.method, ''), 'unknown') meth",
            'meth',
            'LEFT JOIN ' . $this->table('sales_order_payment') . ' p ON p.parent_id = o.entity_id'
        ) as $o) {
            $by[$o['meth']] ??= ['method' => (string)$o['meth'], 'orders' => 0, 'sales' => 0.0];
            $by[$o['meth']]['orders'] += (int)$o['n'];
            $by[$o['meth']]['sales'] += $this->conv($o, 'net', $filter, $warnings);
        }
        $rows = [];
        foreach ($by as $r) {
            $title = trim((string)$this->scopeConfig->getValue('payment/' . $r['method'] . '/title'));
            $rows[] = ['method' => $r['method'], 'title' => $title !== '' ? $title : $r['method'], 'orders' => $r['orders'],
                'sales' => $r['sales'], 'aov' => $r['sales'] / $r['orders']];
        }
        usort($rows, static fn(array $a, array $b) => [$b['sales'], $a['method']] <=> [$a['sales'], $b['method']]);
        return ['rows' => $rows];
    }

    /**
     * A NULL or empty shipping method (virtual and downloadable orders) is the 'virtual' bucket.
     *
     * @param string[] $warnings
     * @return array<string, mixed>
     */
    private function shipping(Filter $filter, array &$warnings): array
    {
        $by = [];
        foreach ($this->orders(
            $filter,
            "COALESCE(NULLIF(o.shipping_method, ''), 'virtual') method, COALESCE(o.shipping_description, '') descr, SUM(COALESCE(o.base_shipping_amount, 0)) shipping",
            'method, descr'
        ) as $o) {
            $m = (string)$o['method'];
            $by[$m] ??= ['method' => $m, 'titles' => [], 'orders' => 0, 'shipping' => 0.0, 'sales' => 0.0];
            $by[$m]['orders'] += (int)$o['n'];
            if (trim((string)$o['descr']) !== '') {
                $by[$m]['titles'][trim((string)$o['descr'])] = ($by[$m]['titles'][trim((string)$o['descr'])] ?? 0) + (int)$o['n'];
            }
            $by[$m]['shipping'] += $this->conv($o, 'shipping', $filter, $warnings);
            $by[$m]['sales'] += $this->conv($o, 'net', $filter, $warnings);
        }
        $rows = [];
        foreach ($by as $r) {
            $titles = $r['titles'];
            uksort($titles, static fn($a, $b) => [$titles[$b], $a] <=> [$titles[$a], $b]);
            $rows[] = ['method' => $r['method'], 'title' => (string)(array_key_first($titles) ?? $r['method']), 'orders' => $r['orders'],
                'shipping' => $r['shipping'], 'sales' => $r['sales']];
        }
        usort($rows, static fn(array $a, array $b) => [$b['orders'], $a['method']] <=> [$a['orders'], $b['method']]);
        return ['rows' => $rows];
    }

    /**
     * @param string[] $warnings
     * @return array<string, mixed>
     */
    private function groups(Filter $filter, array &$warnings): array
    {
        $by = [];
        foreach ($this->orders($filter, 'COALESCE(o.customer_group_id, 0) gid', 'gid') as $o) {
            $g = (int)$o['gid'];
            $by[$g] ??= ['group_id' => $g, 'orders' => 0, 'sales' => 0.0, 'who' => 0];
            $by[$g]['orders'] += (int)$o['n'];
            $by[$g]['sales'] += $this->conv($o, 'net', $filter, $warnings);
        }
        // distinct customers cannot be summed over the day groups: one more grouped query; a guest is told apart by the e-mail address
        // (all guests have no customer id, so counting ids made every guest group "1 customer")
        [$from, $to] = $this->bounds($filter);
        foreach ($this->resource->getConnection()->fetchPairs(
            'SELECT COALESCE(o.customer_group_id, 0) gid, COUNT(DISTINCT IF(o.customer_id IS NULL, CONCAT(\'g:\', LOWER(COALESCE(o.customer_email, \'\'))), CONCAT(\'c:\', o.customer_id))) who FROM ' . $this->table('sales_order')
            . " o WHERE o.state <> 'canceled' AND o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ?" . $this->storeSql($filter, 'o.store_id')
            . ' GROUP BY gid',
            [$from, $to]
        ) as $g => $who) {
            if (isset($by[(int)$g])) {
                $by[(int)$g]['who'] = (int)$who;
            }
        }
        $names = $this->resource->getConnection()->fetchPairs('SELECT customer_group_id, customer_group_code FROM ' . $this->table('customer_group'));
        $rows = [];
        foreach ($by as $g => $r) {
            $rows[] = ['group_id' => $g, 'name' => (string)($names[$g] ?? ''), 'orders' => $r['orders'], 'sales' => $r['sales'],
                'aov' => $r['sales'] / $r['orders'], 'customers' => $r['who']];
        }
        usort($rows, static fn(array $a, array $b) => [$b['sales'], $a['group_id']] <=> [$a['sales'], $b['group_id']]);
        return ['rows' => $rows];
    }

    /**
     * The currencies of the stores in the filter (and the display currency) against EUR, the base of the rates table: the rate
     * the dashboard uses today with its day and source, the change against RATE_DAYS ago and the stored days in between.
     * Not period-bound.
     *
     * @return array<string, mixed>
     */
    private function exchangeRates(Filter $filter): array
    {
        $db = $this->resource->getConnection();
        $table = $this->table('smcstylus_dashboard_rate');
        $stores = $this->scope->stores();
        if ($filter->storeIds) {
            $stores = array_filter($stores, static fn(array $s) => in_array($s['id'], $filter->storeIds, true));
        }
        $codes = array_values(array_unique(array_filter(array_merge(array_column($stores, 'currency'), [$filter->currency]))));
        sort($codes);
        $today = $filter->now->format('Y-m-d');
        $before = $filter->now->modify('-' . self::RATE_DAYS . ' days')->format('Y-m-d');
        $at = static fn(string $code, string $day) => $db->fetchRow(
            "SELECT day, rate, source FROM $table WHERE base = 'EUR' AND quote = ? AND day <= ? AND rate > 0 ORDER BY day DESC LIMIT 1",
            [$code, $day]
        ) ?: null;
        $rows = [];
        foreach ($codes as $code) {
            if ($code === 'EUR') {
                continue;
            }
            $now = $at($code, $today);
            $then = $at($code, $before);
            $series = $db->fetchPairs(
                "SELECT day, rate FROM $table WHERE base = 'EUR' AND quote = ? AND day > ? AND day <= ? AND rate > 0 ORDER BY day",
                [$code, $before, $today]
            );
            // a pair stored only the other way round or through another base: the rate the converter uses, without day or source
            $rate = $now ? (float)$now['rate'] : $this->rates->rate('EUR', $code, $today);
            $rows[] = [
                'currency' => $code,
                'stores' => array_values(array_column(array_filter($stores, static fn(array $s) => $s['currency'] === $code), 'code')),
                'rate' => $rate,
                'day' => $now['day'] ?? null,
                'source' => $now['source'] ?? null,
                'manual' => ($now['source'] ?? '') === 'manual',
                'rate_before' => $then ? (float)$then['rate'] : null,
                'day_before' => $then['day'] ?? null,
                'change_pct' => $then && $rate ? ($rate / (float)$then['rate'] - 1) * 100 : null,
                'series' => array_map(static fn($d, $r) => ['day' => (string)$d, 'rate' => (float)$r], array_keys($series), $series),
            ];
        }
        return [
            'base' => 'EUR',
            'rate_source' => $this->config->getRateSource(),
            'days' => self::RATE_DAYS,
            'eur_stores' => array_values(array_column(array_filter($stores, static fn(array $s) => $s['currency'] === 'EUR'), 'code')),
            'rows' => $rows,
        ];
    }
}
