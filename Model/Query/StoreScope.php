<?php
/**
 * SMCstylus_Dashboard – Store scope.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Query;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;
use SMCstylus\Dashboard\Model\Config;

class StoreScope
{
    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var Config */
    private Config $config;
    /** @var array|null */
    private ?array $stores = null;

    /**
     * @param ResourceConnection $resource
     * @param ScopeConfigInterface $scopeConfig
     * @param Config $config
     */
    public function __construct(ResourceConnection $resource, ScopeConfigInterface $scopeConfig, Config $config)
    {
        $this->resource = $resource;
        $this->scopeConfig = $scopeConfig;
        $this->config = $config;
    }

    /**
     * Active store views only.
     *
     * @return list<array{id: int, website_id: int, code: string, name: string, website: string, group: string, currency: string, country: string}>
     */
    public function stores(): array
    {
        if ($this->stores === null) {
            $db = $this->resource->getConnection();
            $this->stores = [];
            foreach ($db->fetchAll(
                'SELECT s.store_id, s.website_id, s.code, s.name, w.name website, g.name `group` FROM ' . $this->resource->getTableName('store')
                . ' s JOIN ' . $this->resource->getTableName('store_website') . ' w ON w.website_id = s.website_id JOIN '
                . $this->resource->getTableName('store_group') . ' g ON g.group_id = s.group_id
                 WHERE s.store_id > 0 AND s.is_active = 1 ORDER BY s.sort_order, s.store_id'
            ) as $row) {
                $id = (int)$row['store_id'];
                $this->stores[] = [
                    'id' => $id,
                    'website_id' => (int)$row['website_id'],
                    'code' => (string)$row['code'],
                    'name' => (string)$row['name'],
                    'website' => (string)$row['website'],
                    'group' => (string)$row['group'],
                    'currency' => (string)$this->scopeConfig->getValue('currency/options/base', ScopeInterface::SCOPE_STORE, $id),
                    'country' => (string)$this->scopeConfig->getValue('general/country/default', ScopeInterface::SCOPE_STORE, $id),
                ];
            }
        }
        return $this->stores;
    }

    /**
     * Distinct base currencies of the active stores plus the default one.
     *
     * @return string[]
     */
    public function currencies(): array
    {
        $codes = array_column($this->stores(), 'currency');
        $codes[] = $this->config->getDefaultCurrency();
        $codes = array_values(array_unique(array_filter($codes)));
        sort($codes);
        return $codes;
    }

    /**
     * @return 'buttons'|'dropdown'
     */
    public function selectorMode(): string
    {
        $mode = $this->config->getStoreSelectorMode();
        if ($mode === 'auto') {
            return count($this->stores()) <= $this->config->getStoreButtonsMax() ? 'buttons' : 'dropdown';
        }
        return $mode;
    }

    public function timezone(): \DateTimeZone
    {
        return new \DateTimeZone((string)$this->scopeConfig->getValue('general/locale/timezone') ?: 'UTC');
    }
}
