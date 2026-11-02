<?php
/**
 * SMCstylus_Dashboard – Low stock: simple products at or under the configured quantity, lowest first.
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
use Magento\Framework\Module\Manager as ModuleManager;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;

class Stock extends AbstractCard
{
    private const LIMIT = 10;
    private const TYPES = "('simple','virtual')";

    /** @var Config */
    private Config $config;
    /** @var UrlInterface */
    private UrlInterface $url;
    /** @var ModuleManager */
    private ModuleManager $modules;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Config $config
     * @param UrlInterface $url
     * @param ModuleManager $moduleManager
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        Config $config,
        UrlInterface $url,
        ModuleManager $moduleManager,
        ScopeConfigInterface $scopeConfig
    ) {
        parent::__construct($resource, $periods);
        $this->config = $config;
        $this->url = $url;
        $this->modules = $moduleManager;
        $this->scopeConfig = $scopeConfig;
    }

    public function code(): string
    {
        return 'stock';
    }

    /**
     * Stock is global: the store filter does not apply.
     */
    public function data(Filter $filter, array $params): array
    {
        $low = $this->config->getLowStockQty();
        $rows = array_values(array_filter($this->quantities(), static fn(array $r) => $r['qty'] <= $low));
        $zero = array_column(array_filter($rows, static fn(array $r) => $r['qty'] <= 0), 'product_id');
        $visible = $this->visibleAtZero($zero);
        $top = array_slice($rows, 0, self::LIMIT);
        $names = $this->names(array_column($top, 'product_id'));
        $items = [];
        foreach ($top as $r) {
            $id = $r['product_id'];
            $items[] = [
                'product_id' => $id,
                'sku' => $r['sku'],
                'name' => (string)($names[$id] ?? ''),
                'qty' => $r['qty'],
                'source' => $r['source'],
                'reserved' => $r['reserved'],
                'visible_at_zero' => isset($visible[$id]),
                'url' => $this->url->getUrl('catalog/product/edit', ['id' => $id]),
            ];
        }
        return ['scope' => 'global', 'low_qty' => $low, 'count' => count($rows), 'at_zero_visible' => count($visible), 'items' => $items];
    }

    /**
     * Saleable quantity of every simple/virtual product, lowest first: MSI sources (enabled) plus stock-1 reservations when
     * Magento_Inventory is on, else the legacy stock item (only products that manage stock).
     *
     * @return array<int, array{product_id: int, sku: string, qty: float, source: float, reserved: float}> reserved is negative:
     *     open orders not shipped or canceled yet
     */
    public function quantities(): array
    {
        $db = $this->resource->getConnection();
        $e = $this->table('catalog_product_entity');
        $version = $this->currentVersion('e', $this->linkColumn('catalog_product_entity'));
        $manage = (int)$this->scopeConfig->getValue('cataloginventory/item_options/manage_stock') === 1 ? 1 : 0;
        // a product that does not manage stock has no quantity to run out of (item setting, or the config default when it uses it)
        $managed = "IF(i.use_config_manage_stock = 1, $manage, i.manage_stock) = 1";
        $item = ' LEFT JOIN ' . $this->table('cataloginventory_stock_item') . ' i ON i.product_id = e.entity_id';
        if ($this->modules->isEnabled('Magento_Inventory') && $db->isTableExists($this->table('inventory_source_item'))) {
            // quantity of every enabled source (the item's own in-stock flag is irrelevant: it is off exactly for zero stock)
            $sql = "SELECT e.entity_id, e.sku, s.q source, COALESCE(r.q, 0) reserved, s.q + COALESCE(r.q, 0) qty FROM $e e
                JOIN (SELECT si.sku, SUM(si.quantity) q FROM " . $this->table('inventory_source_item') . ' si JOIN ' . $this->table('inventory_source')
                . ' src ON src.source_code = si.source_code AND src.enabled = 1 GROUP BY si.sku) s ON s.sku = e.sku
                LEFT JOIN (SELECT sku, SUM(quantity) q FROM ' . $this->table('inventory_reservation') . " WHERE stock_id = 1 GROUP BY sku) r ON r.sku = e.sku
                $item WHERE e.type_id IN " . self::TYPES . "$version AND (i.item_id IS NULL OR $managed) ORDER BY qty, e.entity_id";
        } else {
            $sql = "SELECT e.entity_id, e.sku, i.qty source, 0 reserved, i.qty FROM $e e JOIN " . $this->table('cataloginventory_stock_item') . ' i ON i.product_id = e.entity_id
                WHERE e.type_id IN ' . self::TYPES . "$version AND i.qty IS NOT NULL AND $managed ORDER BY i.qty, e.entity_id";
        }
        $rows = [];
        foreach ($db->fetchAll($sql) as $r) {
            $rows[] = ['product_id' => (int)$r['entity_id'], 'sku' => (string)$r['sku'], 'qty' => (float)$r['qty'],
                'source' => (float)$r['source'], 'reserved' => (float)$r['reserved']];
        }
        return $rows;
    }

    /**
     * @param int[] $ids
     * @return array<int, string> product id => name (global scope)
     */
    public function names(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_map('intval', $ids));
        $link = $this->linkColumn('catalog_product_entity');
        return $this->resource->getConnection()->fetchPairs(
            'SELECT e.entity_id, v.value FROM ' . $this->table('catalog_product_entity') . ' e JOIN ' . $this->table('catalog_product_entity_varchar')
            . " v ON v.$link = e.$link AND v.store_id = 0 AND v.attribute_id = " . $this->attributeId('name')
            . " WHERE e.entity_id IN ($in)" . $this->currentVersion('e', $link)
        );
    }

    /**
     * @param int[] $ids products at zero
     * @return array<int, true> those enabled and visible (global scope)
     */
    private function visibleAtZero(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $db = $this->resource->getConnection();
        $in = implode(',', array_map('intval', $ids));
        $link = $this->linkColumn('catalog_product_entity');
        $value = fn(string $code) => $db->fetchPairs(
            'SELECT e.entity_id, v.value FROM ' . $this->table('catalog_product_entity') . ' e JOIN ' . $this->table('catalog_product_entity_int')
            . " v ON v.$link = e.$link AND v.store_id = 0 AND v.attribute_id = " . $this->attributeId($code)
            . " WHERE e.entity_id IN ($in)" . $this->currentVersion('e', $link)
        );
        $enabled = $value('status');
        $visibility = $value('visibility');
        $out = [];
        foreach ($ids as $id) {
            if ((int)($enabled[$id] ?? 0) === 1 && (int)($visibility[$id] ?? 1) !== 1) {
                $out[(int)$id] = true;
            }
        }
        return $out;
    }

    private function attributeId(string $code): int
    {
        return (int)$this->resource->getConnection()->fetchOne(
            'SELECT attribute_id FROM ' . $this->table('eav_attribute') . ' WHERE attribute_code = ? AND entity_type_id = (SELECT entity_type_id FROM '
            . $this->table('eav_entity_type') . " WHERE entity_type_code = 'catalog_product')",
            [$code]
        );
    }
}
