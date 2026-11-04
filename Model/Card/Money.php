<?php
/**
 * SMCstylus_Dashboard – Money details: today's sales, coupons, refunds, payment methods, shipping methods, customer groups and exchange rates.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Locale\ListsInterface;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\ProductLinks;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Query\StoreScope;
use SMCstylus\Dashboard\Model\Rate\Converter;
use SMCstylus\Dashboard\Model\Rate\RateRepository;

class Money extends AbstractMoneyCard
{
    private const LIMIT = 10;

    /** Tabs, the first is the default (1.10.0: Today, the most used). */
    public const TABS = ['today', 'coupons', 'refunds', 'payments', 'shipping', 'groups', 'rates'];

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
    /** @var ProductLinks */
    private ProductLinks $links;
    /** @var ListsInterface */
    private ListsInterface $lists;
    /** @var UrlInterface */
    private UrlInterface $url;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Converter $converter
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreScope $scope
     * @param Config $config
     * @param RateRepository $rates
     * @param ProductLinks $links
     * @param ListsInterface $lists
     * @param UrlInterface $url
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        Converter $converter,
        ScopeConfigInterface $scopeConfig,
        StoreScope $scope,
        Config $config,
        RateRepository $rates,
        ProductLinks $links,
        ListsInterface $lists,
        UrlInterface $url
    ) {
        parent::__construct($resource, $periods, $converter);
        $this->scopeConfig = $scopeConfig;
        $this->scope = $scope;
        $this->config = $config;
        $this->rates = $rates;
        $this->links = $links;
        $this->lists = $lists;
        $this->url = $url;
    }

    public function code(): string
    {
        return 'money';
    }

    public function data(Filter $filter, array $params): array
    {
        $tab = $this->tab($params, self::TABS);
        $warnings = [];
        $body = match ($tab) {
            'today' => $this->today($filter, $params, $warnings),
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
     * Today tab (1.10.0): one row per item sold today (store-timezone day of the filter clock; non-canceled orders; parent items
     * only, so a configurable or bundle counts once), newest first, paged like the Now card's list: `limit` rows per page and
     * `max` rows at most (Live::feedQuery, the same per-user settings), `loaded` rows already shown and `before` =
     * "ISO time|item id" of the last one. Amounts: row total incl. tax minus discount, base currency converted at the rate of
     * the order's UTC day like the other tabs; the subtotal covers every row of the day, not only the loaded ones.
     * Buyer privacy: first name and the initial of the last name, nothing for guests, never the e-mail.
     *
     * @param string[] $warnings
     * @return array<string, mixed>
     */
    private function today(Filter $filter, array $params, array &$warnings): array
    {
        $q = Live::feedQuery($params);
        $cursor = preg_match('/^(\d{4}-\d\d-\d\d)T(\d\d:\d\d:\d\d)Z\|(\d{1,18})$/', is_string($params['before'] ?? null) ? $params['before'] : '', $m)
            ? [$m[1] . ' ' . $m[2], (int)$m[3]] : null;
        $utc = new \DateTimeZone('UTC');
        $start = $filter->now->setTime(0, 0);
        $dayFrom = $start->setTimezone($utc)->format('Y-m-d H:i:s');
        $dayTo = $start->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
        $db = $this->resource->getConnection();
        $amount = 'COALESCE(i.%1$srow_total_incl_tax, i.%1$srow_total + COALESCE(i.%1$stax_amount, 0), 0) - COALESCE(i.%1$sdiscount_amount, 0)';
        $from = ' FROM ' . $this->table('sales_order_item') . ' i JOIN ' . $this->table('sales_order') . ' o ON o.entity_id = i.order_id';
        $where = " WHERE i.parent_item_id IS NULL AND o.state <> 'canceled' AND o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ?"
            . $this->storeSql($filter, 'o.store_id');
        $bind = [$dayFrom, $dayTo];

        $total = ['rows' => 0, 'orders' => 0, 'qty' => 0.0, 'amount' => 0.0];
        foreach ($db->fetchAll('SELECT DATE(o.created_at) day, o.base_currency_code currency, COUNT(*) n, SUM(i.qty_ordered) qty, SUM('
            . sprintf($amount, 'base_') . ') amount' . $from . $where . ' GROUP BY DATE(o.created_at), o.base_currency_code', $bind) as $g) {
            $total['rows'] += (int)$g['n'];
            $total['qty'] += (float)$g['qty'];
            $total['amount'] += $this->conv($g, 'amount', $filter, $warnings);
        }
        $total['orders'] = (int)$db->fetchOne('SELECT COUNT(DISTINCT o.entity_id)' . $from . $where, $bind);

        $cap = $q['max'] ?: Live::HARD_CAP;
        $limit = max(0, min($q['limit'], $cap - $q['loaded']));
        if ($cursor !== null) {
            $where .= ' AND (o.created_at < ? OR (o.created_at = ? AND i.item_id < ?))';
            array_push($bind, $cursor[0], $cursor[0], $cursor[1]);
        }
        // Adobe Commerce keeps one row per staged version: join the current one only
        $version = $this->currentVersion('pe', $this->linkColumn('catalog_product_entity'));
        $address = fn(string $alias, string $type) => ' LEFT JOIN ' . $this->table('sales_order_address')
            . " $alias ON $alias.parent_id = o.entity_id AND $alias.address_type = '$type'";
        // limit + 1: one row past the page says whether there is more
        $rows = $limit ? $db->fetchAll(
            'SELECT i.item_id, i.name, i.sku, i.qty_ordered qty, pe.entity_id product_id, o.entity_id order_id, o.increment_id, o.created_at,
                o.base_currency_code currency, o.order_currency_code, o.customer_id, o.customer_is_guest, o.customer_firstname, o.customer_lastname,
                COALESCE(g.customer_group_code, \'\') grp, COALESCE(sa.country_id, ba.country_id, \'\') country, '
            . sprintf($amount, 'base_') . ' base_amount, ' . sprintf($amount, '') . ' order_amount' . $from
            . ' LEFT JOIN ' . $this->table('catalog_product_entity') . " pe ON pe.entity_id = i.product_id$version"
            . ' LEFT JOIN ' . $this->table('customer_group') . ' g ON g.customer_group_id = o.customer_group_id'
            // the shipping address, the billing one for virtual orders
            . $address('sa', 'shipping') . $address('ba', 'billing')
            . $where . ' ORDER BY o.created_at DESC, i.item_id DESC LIMIT ' . ($limit + 1),
            $bind
        ) : [];
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $links = $this->links->get(array_column($rows, 'product_id'), $filter->storeIds);
        $names = [];
        $out = [];
        foreach ($rows as $r) {
            $at = gmdate('Y-m-d\TH:i:s\Z', (int)strtotime($r['created_at'] . ' UTC'));
            $iso = strtoupper((string)$r['country']);
            if ($iso !== '' && !isset($names[$iso])) {
                $names[$iso] = (string)$this->lists->getCountryTranslation($iso) ?: $iso;
            }
            $customer = $r['customer_id'] !== null && !(int)$r['customer_is_guest'];
            $first = (string)strtok(trim((string)$r['customer_firstname']), ' ');
            $last = trim((string)$r['customer_lastname']);
            $pid = (int)$r['product_id'];
            $out[] = [
                'key' => $at . '|' . (int)$r['item_id'],
                'at' => $at,
                'country' => ['iso2' => $iso, 'name' => $names[$iso] ?? ''],
                // privacy: first name and the initial of the last name only
                'buyer' => $customer ? ['name' => trim($first . ($last === '' ? '' : ' ' . mb_strtoupper(mb_substr($last, 0, 1)) . '.')),
                    'url' => $this->url->getUrl('customer/index/edit', ['id' => (int)$r['customer_id']])] : null,
                'group' => (string)$r['grp'],
                'order' => ['increment_id' => (string)$r['increment_id'], 'url' => $this->url->getUrl('sales/order/view', ['order_id' => (int)$r['order_id']])],
                'product' => ['name' => (string)$r['name'], 'sku' => (string)$r['sku'], 'url' => $links[$pid]['url'] ?? null, 'admin_url' => $links[$pid]['admin_url'] ?? null],
                'qty' => (float)$r['qty'],
                'amount' => $this->convertDay(substr((string)$r['created_at'], 0, 10), (string)$r['currency'], (float)$r['base_amount'], $filter, $warnings),
                'order_amount' => (float)$r['order_amount'],
                'order_currency' => (string)$r['order_currency_code'],
            ];
        }
        return [
            'rows' => $out,
            'has_more' => $more && $q['loaded'] + count($out) < $cap,
            'total' => $total,
            'feed' => ['limit' => $q['limit'], 'max' => $q['max']],
        ];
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
