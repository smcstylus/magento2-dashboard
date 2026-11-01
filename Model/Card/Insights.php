<?php
/**
 * SMCstylus_Dashboard – Things worth a look today: stuck orders, searches without results, products running out, spikes, abandoned carts.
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
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Rate\Converter;

class Insights extends AbstractCard
{
    private const MAX = 6;
    private const CRITICAL_STUCK = 10;
    private const RECENT_DAYS = 7;
    private const SALES_DAYS = 30;

    /** @var Flow */
    private Flow $flow;
    /** @var Stock */
    private Stock $stock;
    /** @var Config */
    private Config $config;
    /** @var Converter */
    private Converter $converter;
    /** @var UrlInterface */
    private UrlInterface $url;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Flow $flow
     * @param Stock $stock
     * @param Config $config
     * @param Converter $converter
     * @param UrlInterface $url
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        Flow $flow,
        Stock $stock,
        Config $config,
        Converter $converter,
        UrlInterface $url
    ) {
        parent::__construct($resource, $periods);
        $this->flow = $flow;
        $this->stock = $stock;
        $this->config = $config;
        $this->converter = $converter;
        $this->url = $url;
    }

    public function code(): string
    {
        return 'insights';
    }

    public function data(Filter $filter, array $params): array
    {
        $items = array_merge(
            $this->stuck($filter),
            $this->stockRunsOut($filter),
            $this->zeroResults($filter),
            $this->spike($filter),
            $this->abandoned($filter)
        );
        $rank = ['critical' => 0, 'warning' => 1, 'info' => 2];
        // stable: PHP 8 usort keeps the rule order inside a severity
        usort($items, static fn(array $a, array $b) => $rank[$a['severity']] <=> $rank[$b['severity']]);
        return ['items' => array_slice($items, 0, self::MAX)];
    }

    private function item(string $type, string $severity, array $params, ?string $url): array
    {
        return ['type' => $type, 'severity' => $severity, 'params' => $params, 'url' => $url];
    }

    private function utc(\DateTimeImmutable $t): string
    {
        return $t->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function stuck(Filter $filter): array
    {
        $items = [];
        $link = $this->url->getUrl('sales/order/index');
        foreach ($this->flow->data($filter, [])['statuses'] as $s) {
            if ($s['stuck'] > 0) {
                $items[] = $this->item('stuck_orders', $s['stuck'] >= self::CRITICAL_STUCK ? 'critical' : 'warning',
                    ['status' => $s['code'], 'label' => $s['label'], 'count' => $s['stuck'], 'days' => $s['stuck_after_days']], $link);
            }
        }
        return $items;
    }

    private function zeroResults(Filter $filter): array
    {
        $where = ' FROM ' . $this->table('search_query') . ' WHERE num_results = 0 AND popularity >= 3 AND updated_at >= ? AND updated_at <= ?'
            . $this->storeSql($filter, 'store_id');
        $bind = [$this->utc($filter->now->modify('-' . self::RECENT_DAYS . ' days')), $this->utc($filter->now)];
        $db = $this->resource->getConnection();
        $count = (int)$db->fetchOne('SELECT COUNT(DISTINCT query_text)' . $where, $bind);
        if ($count === 0) {
            return [];
        }
        $terms = $db->fetchCol('SELECT query_text' . $where . ' GROUP BY query_text ORDER BY MAX(popularity) DESC, query_text LIMIT 3', $bind);
        return [$this->item('zero_results', 'info', ['terms' => $terms, 'count' => $count], $this->url->getUrl('search/term/index'))];
    }

    private function stockRunsOut(Filter $filter): array
    {
        $qty = [];
        foreach ($this->stock->quantities() as $r) {
            if ($r['qty'] > 0) {
                $qty[$r['product_id']] = $r['qty'];
            }
        }
        if (!$qty) {
            return [];
        }
        $units = $this->resource->getConnection()->fetchPairs(
            'SELECT i.product_id, SUM(i.qty_ordered) FROM ' . $this->table('sales_order_item') . ' i JOIN ' . $this->table('sales_order')
            . " o ON o.entity_id = i.order_id WHERE i.parent_item_id IS NULL AND i.product_id IS NOT NULL AND o.store_id IS NOT NULL AND o.state <> 'canceled'
                AND o.created_at >= ? AND o.created_at < ?" . $this->storeSql($filter, 'o.store_id') . ' GROUP BY i.product_id',
            [$this->utc($filter->now->modify('-' . self::SALES_DAYS . ' days')), $this->utc($filter->now)]
        );
        $days = [];
        foreach ($units as $id => $sold) {
            if (isset($qty[$id]) && (float)$sold > 0) {
                $d = $qty[$id] / ((float)$sold / self::SALES_DAYS);
                if ($d < $this->config->getStockDaysWarning()) {
                    $days[$id] = $d;
                }
            }
        }
        if (!$days) {
            return [];
        }
        asort($days);
        $top = array_slice($days, 0, 3, true);
        $names = $this->stock->names(array_keys($top));
        $products = [];
        foreach ($top as $id => $d) {
            $products[] = ['name' => (string)($names[$id] ?? ''), 'days' => round($d, 1)];
        }
        return [$this->item('stock_runs_out', 'warning', ['products' => $products], null)];
    }

    private function spike(Filter $filter): array
    {
        $sql = 'SELECT i.product_id, MAX(i.name) name, SUM(i.qty_ordered) units FROM ' . $this->table('sales_order_item') . ' i JOIN ' . $this->table('sales_order')
            . " o ON o.entity_id = i.order_id WHERE i.parent_item_id IS NULL AND i.product_id IS NOT NULL AND o.store_id IS NOT NULL AND o.state <> 'canceled'
                AND o.created_at >= ? AND o.created_at < ?" . $this->storeSql($filter, 'o.store_id') . ' GROUP BY i.product_id';
        $db = $this->resource->getConnection();
        $current = $db->fetchAll($sql, $this->bounds($filter));
        if (!$current) {
            return [];
        }
        $prev = $this->periods->span($filter, true);
        $previous = array_column($db->fetchAll($sql, [$this->utc($prev['start']), $this->utc($prev['end'])]), 'units', 'product_id');
        $best = null;
        foreach ($current as $r) {
            $units = (float)$r['units'];
            $before = (float)($previous[$r['product_id']] ?? 0);
            if ($units >= 5 && $units >= 1.5 * $before && ($best === null || $units > $best['units'])) {
                $best = ['name' => (string)$r['name'], 'units' => $units, 'previous' => $before,
                    'pct' => $before > 0 ? round(($units / $before - 1) * 100, 1) : null];
            }
        }
        return $best === null ? [] : [$this->item('product_spike', 'info', $best, null)];
    }

    private function abandoned(Filter $filter): array
    {
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT s.code, q.base_currency_code currency, COALESCE(q.base_grand_total, 0) total FROM ' . $this->table('quote') . ' q JOIN ' . $this->table('store')
            . " s ON s.store_id = q.store_id WHERE q.is_active = 1 AND q.items_count > 0 AND (COALESCE(q.customer_email, '') <> '' OR q.customer_id IS NOT NULL)
                AND q.updated_at < ? AND q.updated_at >= ?" . $this->storeSql($filter, 'q.store_id'),
            [$this->utc($filter->now->modify('-' . $this->config->getAbandonedCartMinutes() . ' minutes')),
                $this->utc($filter->now->modify('-' . self::RECENT_DAYS . ' days'))]
        );
        $day = $filter->now->format('Y-m-d');
        $by = [];
        $sums = [];
        foreach ($rows as $r) {
            $by[$r['code']]['count'] = ($by[$r['code']]['count'] ?? 0) + 1;
            $sums[$r['code']][(string)$r['currency']] = ($sums[$r['code']][(string)$r['currency']] ?? 0.0) + (float)$r['total'];
        }
        foreach ($sums as $code => $perCurrency) {
            $in = [];
            foreach ($perCurrency as $currency => $amount) {
                $in[] = ['day' => $day, 'currency' => (string)$currency, 'amount' => $amount];
            }
            $by[$code]['value'] = $this->converter->sum($in, $filter->currency)['total'];
        }
        if (!$by) {
            return [];
        }
        uasort($by, static fn(array $a, array $b) => $b['value'] <=> $a['value']);
        $code = (string)array_key_first($by);
        return [$this->item('abandoned_carts', 'info',
            ['store_code' => $code, 'count' => $by[$code]['count'], 'value' => $by[$code]['value'], 'currency' => $filter->currency],
            $this->url->getUrl('reports/report_shopcart/abandoned'))];
    }
}
