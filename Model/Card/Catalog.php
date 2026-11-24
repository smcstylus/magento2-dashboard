<?php
/**
 * SMCstylus_Dashboard – Catalog queries: sales by category and products without sales. Since 1.8.0 not a card of its own: the
 * lists card (Products) shows them as its Top categories and No sales tabs, Advanced reports uses the category values.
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
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Rate\Converter;

class Catalog extends AbstractMoneyCard
{
    private const LIMIT = 20;
    /** The "no sales" window, in local days ending today; independent of the period selector. */
    private const NO_SALES_DAYS = 90;

    /** @var Stock */
    private Stock $stock;
    /** @var UrlInterface */
    private UrlInterface $url;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Converter $converter
     * @param Stock $stock
     * @param UrlInterface $url
     */
    public function __construct(ResourceConnection $resource, PeriodResolver $periods, Converter $converter, Stock $stock, UrlInterface $url)
    {
        parent::__construct($resource, $periods, $converter);
        $this->stock = $stock;
        $this->url = $url;
    }

    public function code(): string
    {
        return 'catalog';
    }

    public function data(Filter $filter, array $params): array
    {
        $tab = $this->tab($params, ['categories', 'no_sales']);
        return ['tab' => $tab] + ($tab === 'no_sales' ? $this->noSales($filter) : $this->categories($filter));
    }

    /**
     * Value of the parent items of non-canceled orders (same formula as the bestsellers), per category of level 2 and below;
     * an item in several categories counts in each of them.
     *
     * @return array<string, mixed>
     */
    private function categories(Filter $filter): array
    {
        [$from, $to] = $this->bounds($filter);
        $warnings = [];
        $by = $this->categoryValues($filter, $from, $to, $warnings);
        usort($by, static fn(array $a, array $b) => [$b['value'], $a['category_id']] <=> [$a['value'], $b['category_id']]);
        $top = array_slice($by, 0, self::LIMIT);
        $names = $this->categoryNames(array_column($top, 'category_id'));
        foreach ($top as &$row) {
            $row['name'] = (string)($names[$row['category_id']] ?? '');
        }
        unset($row);
        return ['currency' => $filter->currency, 'note' => 'multi_category', 'rows' => $top, 'warnings' => array_values(array_unique($warnings))];
    }

    /**
     * Qty and value (filter currency) per category over the UTC window [$from, $to), every category with sales, keyed by category id; `name` is left empty here
     * (categoryNames() fills it for the rows that are shown).
     *
     * @param string[] $warnings collected, by reference
     * @return array<int, array{category_id: int, name: string, qty: float, value: float}>
     */
    public function categoryValues(Filter $filter, string $from, string $to, array &$warnings): array
    {
        // grouped in SQL by category, UTC day and currency (the day only picks the rate); the DISTINCT pairs make a product count once
        // in a category even when the category or product has several staged versions (Commerce)
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT cp.category_id, DATE(o.created_at) day, o.base_currency_code currency, SUM(i.qty_ordered) qty,
                SUM(i.base_row_total - COALESCE(i.base_discount_amount, 0) - COALESCE(i.base_amount_refunded, 0)) value
             FROM ' . $this->table('sales_order_item') . ' i JOIN ' . $this->table('sales_order') . ' o ON o.entity_id = i.order_id
             JOIN (SELECT DISTINCT p.product_id, p.category_id FROM ' . $this->table('catalog_category_product') . ' p JOIN ' . $this->table('catalog_category_entity')
            . ' c ON c.entity_id = p.category_id WHERE c.level >= 2) cp ON cp.product_id = i.product_id
             WHERE i.parent_item_id IS NULL AND o.store_id IS NOT NULL AND o.state <> \'canceled\'
                AND o.created_at >= ? AND o.created_at < ?' . $this->storeSql($filter, 'o.store_id') . '
             GROUP BY cp.category_id, DATE(o.created_at), o.base_currency_code',
            [$from, $to]
        );
        $by = [];
        foreach ($rows as $r) {
            $id = (int)$r['category_id'];
            $by[$id] ??= ['category_id' => $id, 'name' => '', 'qty' => 0.0, 'value' => 0.0];
            $by[$id]['qty'] += (float)$r['qty'];
            $by[$id]['value'] += $this->convertDay((string)$r['day'], (string)$r['currency'], (float)$r['value'], $filter, $warnings);
        }
        return $by;
    }

    /**
     * Admin (store 0) names of categories.
     *
     * @param int[] $ids
     * @return array<int, string>
     */
    public function categoryNames(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $link = $this->linkColumn('catalog_category_entity');
        $in = implode(',', array_map('intval', $ids));
        return $this->resource->getConnection()->fetchPairs(
            'SELECT c.entity_id, v.value FROM ' . $this->table('catalog_category_entity') . ' c JOIN ' . $this->table('catalog_category_entity_varchar')
            . " v ON v.$link = c.$link AND v.store_id = 0 AND v.attribute_id = (SELECT attribute_id FROM " . $this->table('eav_attribute')
            . " WHERE attribute_code = 'name' AND entity_type_id = (SELECT entity_type_id FROM " . $this->table('eav_entity_type')
            . " WHERE entity_type_code = 'catalog_category')) WHERE c.entity_id IN ($in)" . $this->currentVersion('c', $link)
        );
    }

    /**
     * Enabled simple and configurable products visible in the catalog (global scope) that no non-canceled order of the last 90
     * local days contains; the store filter does not apply (stock is global). A configurable's quantity is the sum of its
     * simple children, a product without a stock record counts 0.
     *
     * @return array<string, mixed>
     */
    private function noSales(Filter $filter): array
    {
        $db = $this->resource->getConnection();
        $today = $filter->now->setTime(0, 0);
        $utc = new \DateTimeZone('UTC');
        $from = $today->modify('-' . (self::NO_SALES_DAYS - 1) . ' days')->setTimezone($utc)->format('Y-m-d H:i:s');
        $to = $today->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
        $sold = array_flip(array_map('intval', $db->fetchCol(
            'SELECT DISTINCT i.product_id FROM ' . $this->table('sales_order_item') . ' i JOIN ' . $this->table('sales_order')
            . " o ON o.entity_id = i.order_id WHERE i.product_id IS NOT NULL AND o.state <> 'canceled' AND o.created_at >= ? AND o.created_at < ?",
            [$from, $to]
        )));
        $link = $this->linkColumn('catalog_product_entity');
        $int = $this->table('catalog_product_entity_int');
        $attr = 'SELECT attribute_id FROM ' . $this->table('eav_attribute') . " WHERE attribute_code = '%s' AND entity_type_id = (SELECT entity_type_id FROM "
            . $this->table('eav_entity_type') . " WHERE entity_type_code = 'catalog_product')";
        $products = $db->fetchAll(
            // ponytail: the whole matching catalog list is built in PHP (one row per product); filter and sort in SQL if catalogs reach 100k products
            'SELECT e.entity_id, MAX(e.sku) sku, MAX(e.type_id) type_id, MIN(e.created_at) created_at FROM ' . $this->table('catalog_product_entity') . " e
             JOIN $int st ON st.$link = e.$link AND st.store_id = 0 AND st.value = 1 AND st.attribute_id = (" . sprintf($attr, 'status') . ")
             JOIN $int vi ON vi.$link = e.$link AND vi.store_id = 0 AND vi.value <> 1 AND vi.attribute_id = (" . sprintf($attr, 'visibility') . ")
             WHERE e.type_id IN ('simple', 'configurable')" . $this->currentVersion('e', $link) . ' GROUP BY e.entity_id'
        );
        $products = array_values(array_filter($products, static fn(array $p) => !isset($sold[(int)$p['entity_id']])));
        $qty = array_column($this->stock->quantities(), 'qty', 'product_id');
        $children = [];
        if (array_filter($products, static fn(array $p) => $p['type_id'] === 'configurable')) {
            foreach ($db->fetchAll(
                'SELECT p.entity_id parent, l.product_id child FROM ' . $this->table('catalog_product_super_link') . ' l JOIN ' . $this->table('catalog_product_entity')
                . " p ON p.$link = l.parent_id WHERE 1 = 1" . $this->currentVersion('p', $link)
            ) as $r) {
                $children[(int)$r['parent']][] = (int)$r['child'];
            }
        }
        $rows = [];
        foreach ($products as $p) {
            $id = (int)$p['entity_id'];
            $q = $p['type_id'] === 'configurable'
                ? array_sum(array_map(static fn(int $c) => $qty[$c] ?? 0.0, $children[$id] ?? []))
                : ($qty[$id] ?? 0.0);
            $rows[] = ['product_id' => $id, 'sku' => (string)$p['sku'], 'qty' => (float)$q, 'created_at' => $this->isoUtc((string)$p['created_at'])];
        }
        usort($rows, static fn(array $a, array $b) => [$b['qty'], $a['product_id']] <=> [$a['qty'], $b['product_id']]);
        $top = array_slice($rows, 0, self::LIMIT);
        $names = $this->stock->names(array_column($top, 'product_id'));
        // last sale up to today (any non-canceled order) of the products shown; never sold = days since the product was created
        $lastSold = $top ? $db->fetchPairs(
            'SELECT i.product_id, MAX(o.created_at) FROM ' . $this->table('sales_order_item') . ' i JOIN ' . $this->table('sales_order')
            . " o ON o.entity_id = i.order_id WHERE o.state <> 'canceled' AND o.created_at < ? AND i.product_id IN (" . implode(',', array_column($top, 'product_id')) . ')
             GROUP BY i.product_id',
            [$to]
        ) : [];
        $items = [];
        foreach ($top as $r) {
            $last = isset($lastSold[$r['product_id']]) ? $this->isoUtc((string)$lastSold[$r['product_id']]) : null;
            $items[] = ['product_id' => $r['product_id'], 'sku' => $r['sku'], 'name' => (string)($names[$r['product_id']] ?? ''), 'qty' => $r['qty'],
                'created_at' => $r['created_at'], 'last_sold_at' => $last,
                'days' => max(0, (int)floor(($filter->now->getTimestamp() - (int)strtotime($last ?? $r['created_at'])) / 86400)),
                'admin_url' => $this->url->getUrl('catalog/product/edit', ['id' => $r['product_id']])];
        }
        return ['scope' => 'global', 'days' => self::NO_SALES_DAYS, 'count' => count($rows), 'items' => $items];
    }
}
