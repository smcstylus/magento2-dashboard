<?php
/**
 * SMCstylus_Dashboard – Links of products: the page on the shop and the edit page in the admin.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Dashboard\Model\Query\StoreScope;

class ProductLinks
{
    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var UrlInterface */
    private UrlInterface $url;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var StoreScope */
    private StoreScope $scope;

    /**
     * @param ResourceConnection $resource
     * @param UrlInterface $url
     * @param StoreManagerInterface $storeManager
     * @param StoreScope $scope
     */
    public function __construct(ResourceConnection $resource, UrlInterface $url, StoreManagerInterface $storeManager, StoreScope $scope)
    {
        $this->resource = $resource;
        $this->url = $url;
        $this->storeManager = $storeManager;
        $this->scope = $scope;
    }

    /**
     * Per product: `url`, its page on the shop (null when no active store view sells it), and `admin_url`, its edit page.
     * The shop page is that of the chosen store view when the product is in its website, else that of the default store view
     * of the product's website (the default website first).
     *
     * @param int[] $productIds
     * @param int[] $storeIds the dashboard's store filter
     * @return array<int, array{url: ?string, admin_url: string}>
     */
    public function get(array $productIds, array $storeIds = []): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if (!$ids) {
            return [];
        }
        $db = $this->resource->getConnection();
        $active = array_column($this->scope->stores(), 'website_id', 'id');
        $chosen = count($storeIds) === 1 ? (int)$storeIds[0] : 0;
        $defaultWebsite = (int)$db->fetchOne('SELECT website_id FROM ' . $this->resource->getTableName('store_website') . ' WHERE is_default = 1');
        $websites = [];
        foreach ($db->fetchAll(
            'SELECT product_id, website_id FROM ' . $this->resource->getTableName('catalog_product_website')
            . ' WHERE product_id IN (' . implode(',', $ids) . ') ORDER BY product_id, website_id = ' . $defaultWebsite . ' DESC, website_id'
        ) as $r) {
            $websites[(int)$r['product_id']][] = (int)$r['website_id'];
        }
        $storeOf = [];
        foreach ($ids as $id) {
            $in = $websites[$id] ?? [];
            if ($chosen && isset($active[$chosen]) && in_array($active[$chosen], $in, true)) {
                $storeOf[$id] = $chosen;
                continue;
            }
            foreach ($in as $websiteId) {
                $store = $this->defaultStore($websiteId);
                if ($store && isset($active[$store])) {
                    $storeOf[$id] = $store;
                    break;
                }
            }
        }
        $paths = [];
        if ($storeOf) {
            foreach ($db->fetchAll(
                'SELECT entity_id, store_id, request_path FROM ' . $this->resource->getTableName('url_rewrite')
                . " WHERE entity_type = 'product' AND redirect_type = 0 AND metadata IS NULL AND entity_id IN (" . implode(',', array_keys($storeOf))
                . ') AND store_id IN (' . implode(',', array_unique($storeOf)) . ')'
            ) as $r) {
                $paths[(int)$r['entity_id'] . '@' . (int)$r['store_id']] = (string)$r['request_path'];
            }
        }
        $out = [];
        foreach ($ids as $id) {
            $url = null;
            if (isset($storeOf[$id])) {
                $base = $this->storeManager->getStore($storeOf[$id])->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_LINK, true);
                $url = $base . ($paths[$id . '@' . $storeOf[$id]] ?? 'catalog/product/view/id/' . $id);
            }
            $out[$id] = ['url' => $url, 'admin_url' => $this->url->getUrl('catalog/product/edit', ['id' => $id])];
        }
        return $out;
    }

    private function defaultStore(int $websiteId): ?int
    {
        try {
            return (int)$this->storeManager->getWebsite($websiteId)->getDefaultStore()->getId() ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
