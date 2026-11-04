<?php
/**
 * SMCstylus_Dashboard – Product lists of the details card: bestsellers, most viewed, top categories and products without sales.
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
use SMCstylus\Dashboard\Model\ProductLinks;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Rate\Converter;

class Products extends AbstractMoneyCard
{
    private const LIMIT = 10;

    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var Catalog */
    private Catalog $catalog;
    /** @var ProductLinks */
    private ProductLinks $links;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Converter $converter
     * @param ScopeConfigInterface $scopeConfig
     * @param Catalog $catalog
     * @param ProductLinks $links
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        Converter $converter,
        ScopeConfigInterface $scopeConfig,
        Catalog $catalog,
        ProductLinks $links
    ) {
        parent::__construct($resource, $periods, $converter);
        $this->scopeConfig = $scopeConfig;
        $this->catalog = $catalog;
        $this->links = $links;
    }

    public function code(): string
    {
        return 'products';
    }

    public function data(Filter $filter, array $params): array
    {
        $tab = $this->tab($params, ['bestsellers', 'viewed', 'categories', 'no_sales']);
        $body = match ($tab) {
            'viewed' => $this->viewed($filter),
            // 1.8.0: the two tabs of the former Catalog card
            'categories', 'no_sales' => $this->catalog->data($filter, ['tab' => $tab]),
            default => $this->bestsellers($filter),
        };
        $body = ['currency' => $filter->currency, 'tab' => $tab] + $body;
        foreach (['rows', 'items'] as $list) {
            if (isset($body[$list][0]['product_id'])) {
                $links = $this->links->get(array_column($body[$list], 'product_id'), $filter->storeIds);
                foreach ($body[$list] as &$row) {
                    $row += $links[$row['product_id']] ?? ['url' => null, 'admin_url' => null];
                }
                unset($row);
            }
        }
        return $body;
    }

    /**
     * Parent items only, canceled orders out; value = row total - discount - refunded, converted at the order's day.
     *
     * @return array<string, mixed>
     */
    private function bestsellers(Filter $filter): array
    {
        [$from, $to] = $this->bounds($filter);
        // grouped in SQL by product, UTC day and currency (the day only picks the rate): one conversion per group
        $items = $this->resource->getConnection()->fetchAll(
            'SELECT i.product_id, MAX(i.name) name, MAX(i.sku) sku, DATE(o.created_at) day, o.base_currency_code currency, SUM(i.qty_ordered) qty,
                SUM(i.base_row_total - COALESCE(i.base_discount_amount, 0) - COALESCE(i.base_amount_refunded, 0)) value
             FROM ' . $this->table('sales_order_item') . ' i JOIN ' . $this->table('sales_order') . ' o ON o.entity_id = i.order_id
             WHERE i.parent_item_id IS NULL AND i.product_id IS NOT NULL AND o.store_id IS NOT NULL AND o.state <> \'canceled\'
                AND o.created_at >= ? AND o.created_at < ?' . $this->storeSql($filter, 'o.store_id') . '
             GROUP BY i.product_id, DATE(o.created_at), o.base_currency_code',
            [$from, $to]
        );
        $by = [];
        $warnings = [];
        foreach ($items as $item) {
            $id = (int)$item['product_id'];
            $by[$id] ??= ['product_id' => $id, 'name' => (string)$item['name'], 'sku' => (string)$item['sku'], 'qty' => 0.0, 'value' => 0.0];
            $by[$id]['qty'] += (float)$item['qty'];
            $by[$id]['value'] += $this->convertDay((string)$item['day'], (string)$item['currency'], (float)$item['value'], $filter, $warnings);
        }
        uasort($by, static fn(array $a, array $b) => $b['value'] <=> $a['value']);
        $rows = [];
        foreach (array_slice($by, 0, self::LIMIT) as $row) {
            $row['price'] = $row['qty'] > 0 ? $row['value'] / $row['qty'] : 0.0;
            $rows[] = $row;
        }
        return ['rows' => $rows, 'warnings' => array_values(array_unique($warnings))];
    }

    /**
     * Product views logged by Magento's Reports events; conversion = units sold in the period / views.
     *
     * @return array<string, mixed>
     */
    private function viewed(Filter $filter): array
    {
        $db = $this->resource->getConnection();
        $event = $this->table('report_event');
        if ((int)$db->fetchOne("SELECT COUNT(*) FROM (SELECT 1 FROM $event LIMIT 1) x") === 0) {
            return ['empty' => 'no_view_events'];
        }
        [$from, $to] = $this->bounds($filter);
        $views = $db->fetchAll(
            "SELECT e.object_id product_id, COUNT(*) views FROM $event e
             WHERE e.event_type_id = (SELECT event_type_id FROM " . $this->table('report_event_types') . " WHERE event_name = 'catalog_product_view')
                AND e.logged_at >= ? AND e.logged_at < ?" . $this->storeSql($filter, 'e.store_id') . '
             GROUP BY e.object_id ORDER BY views DESC, e.object_id LIMIT ' . self::LIMIT,
            [$from, $to]
        );
        $ids = array_map('intval', array_column($views, 'product_id'));
        $names = $sku = $units = $price = [];
        if ($ids) {
            $in = implode(',', $ids);
            $link = $this->linkColumn('catalog_product_entity');
            $e = $this->table('catalog_product_entity');
            $attr = fn(string $code) => '(SELECT attribute_id FROM ' . $this->table('eav_attribute') . " WHERE attribute_code = '$code' AND entity_type_id = (SELECT entity_type_id FROM "
                . $this->table('eav_entity_type') . " WHERE entity_type_code = 'catalog_product'))";
            $value = fn(string $type, string $code) => $db->fetchPairs(
                "SELECT e.entity_id, v.value FROM $e e JOIN " . $this->table('catalog_product_entity_' . $type)
                . " v ON v.$link = e.$link AND v.store_id = 0 AND v.attribute_id = " . $attr($code) . " WHERE e.entity_id IN ($in)" . $this->currentVersion('e', $link)
            );
            $names = $value('varchar', 'name');
            // price: the price index (website 0, group 0) when it has the product, else the product's own price attribute (global scope)
            $price = $value('decimal', 'price');
            $indexTable = $this->table('catalog_product_index_price');
            if ($db->isTableExists($indexTable)) {
                $price = $db->fetchPairs("SELECT entity_id, price FROM $indexTable WHERE website_id = 0 AND customer_group_id = 0 AND entity_id IN ($in)") + $price;
            }
            $sku = $db->fetchPairs("SELECT entity_id, sku FROM $e e WHERE entity_id IN ($in)" . $this->currentVersion('e', $link));
            $units = $db->fetchPairs(
                'SELECT i.product_id, SUM(i.qty_ordered) FROM ' . $this->table('sales_order_item') . ' i JOIN ' . $this->table('sales_order')
                . " o ON o.entity_id = i.order_id WHERE i.parent_item_id IS NULL AND o.store_id IS NOT NULL AND o.state <> 'canceled' AND i.product_id IN ($in)
                    AND o.created_at >= ? AND o.created_at < ?" . $this->storeSql($filter, 'o.store_id') . ' GROUP BY i.product_id',
                [$from, $to]
            );
        }
        $rows = [];
        $warnings = [];
        // catalog prices are in the global base currency; shown in the dashboard currency at today's rate
        $base = (string)$this->scopeConfig->getValue('currency/options/base');
        foreach ($views as $row) {
            $id = (int)$row['product_id'];
            $count = (int)$row['views'];
            $rows[] = ['product_id' => $id, 'name' => (string)($names[$id] ?? ''), 'sku' => (string)($sku[$id] ?? ''),
                'price' => isset($price[$id]) ? $this->convertDay($filter->now->format('Y-m-d'), $base, (float)$price[$id], $filter, $warnings) : null, 'views' => $count,
                'units' => (float)($units[$id] ?? 0), 'conversion' => (float)($units[$id] ?? 0) / $count];
        }
        return ['rows' => $rows, 'warnings' => array_values(array_unique($warnings))];
    }
}
