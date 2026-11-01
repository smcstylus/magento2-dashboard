<?php
/**
 * SMCstylus_Dashboard – Settings reader.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model;

use Magento\Directory\Model\Currency;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory as StatusCollectionFactory;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const PREFIX = 'smc_dashboard/';

    /** States whose statuses make the default order flow. */
    public const FLOW_STATES = ['new', 'pending_payment', 'payment_review', 'processing', 'holded'];

    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /** @var StatusCollectionFactory */
    private StatusCollectionFactory $statusCollectionFactory;

    /** @var EncryptorInterface */
    private EncryptorInterface $encryptor;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StatusCollectionFactory $statusCollectionFactory
     * @param EncryptorInterface $encryptor
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        StatusCollectionFactory $statusCollectionFactory,
        EncryptorInterface $encryptor
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->statusCollectionFactory = $statusCollectionFactory;
        $this->encryptor = $encryptor;
    }

    public function isReplaceEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'general/replace');
    }

    public function getStoreSelectorMode(): string
    {
        $mode = (string)$this->value('general/store_selector');
        return in_array($mode, ['auto', 'buttons', 'dropdown'], true) ? $mode : 'auto';
    }

    public function getStoreButtonsMax(): int
    {
        return max(1, (int)$this->value('general/store_buttons_max'));
    }

    /**
     * Map region: world (default), orders (fit the countries with orders) or a continent.
     */
    public function getMapRegion(): string
    {
        $region = (string)$this->value('general/map_region');
        return in_array($region, ['world', 'orders', 'europe', 'asia', 'africa', 'north_america', 'south_america', 'oceania'], true)
            ? $region : 'world';
    }

    public function getCacheSeconds(): int
    {
        return max(0, (int)$this->value('general/cache_seconds'));
    }

    /**
     * The configured display currency, or the base currency of the default scope.
     */
    public function getDefaultCurrency(): string
    {
        $code = strtoupper(trim((string)$this->value('currency/default')));
        return $code !== '' ? $code : (string)$this->scopeConfig->getValue(Currency::XML_PATH_CURRENCY_BASE);
    }

    public function getRateSource(): string
    {
        $source = (string)$this->value('currency/rate_source');
        return in_array($source, ['ecb', 'magento', 'manual'], true) ? $source : 'ecb';
    }

    /**
     * Manual rates per 1 EUR, from lines like "RON=4.9750".
     *
     * @return array<string, float>
     */
    public function getManualRates(): array
    {
        $rates = [];
        foreach ($this->pairs((string)$this->value('currency/manual_rates')) as $code => $value) {
            $code = strtoupper($code);
            $rate = (float)str_replace(',', '.', $value);
            if (preg_match('/^[A-Z]{3}$/', $code) && $rate > 0) {
                $rates[$code] = $rate;
            }
        }
        return $rates;
    }

    /**
     * The monthly target of a website, falling back to the default scope; null = no target.
     */
    public function getMonthlyTarget(?int $websiteId = null): ?float
    {
        $value = $websiteId === null
            ? $this->value('target/monthly')
            : $this->scopeConfig->getValue(self::PREFIX . 'target/monthly', ScopeInterface::SCOPE_WEBSITE, $websiteId);
        $value = trim((string)$value);
        return $value === '' || (float)$value <= 0 ? null : (float)$value;
    }

    /**
     * Order statuses of the flow, in order.
     *
     * @return string[]
     */
    public function getFlowStatuses(): array
    {
        $set = array_values(array_filter(array_map('trim', explode(',', (string)$this->value('flow/statuses')))));
        if ($set) {
            return $set;
        }
        $collection = $this->statusCollectionFactory->create()->joinStates()
            ->addFieldToFilter('state_table.state', ['in' => self::FLOW_STATES]);
        $byState = [];
        foreach ($collection as $status) {
            $byState[(string)$status->getState()][] = (string)$status->getStatus();
        }
        $statuses = [];
        foreach (self::FLOW_STATES as $state) {
            foreach ($byState[$state] ?? [] as $code) {
                $statuses[$code] = $code;
            }
        }
        return array_values($statuses);
    }

    public function getStuckDays(string $status): int
    {
        $own = $this->pairs((string)$this->value('flow/stuck_days_by_status'))[$status] ?? null;
        if ($own !== null && (int)$own > 0) {
            return (int)$own;
        }
        return max(1, (int)$this->value('flow/stuck_days'));
    }

    public function getDeliveredStatus(): ?string
    {
        $status = trim((string)$this->value('flow/delivered_status'));
        return $status === '' ? null : $status;
    }

    public function getLowStockQty(): float
    {
        return max(0.0, (float)$this->value('signals/low_stock_qty'));
    }

    public function getStockDaysWarning(): int
    {
        return max(1, (int)$this->value('signals/stock_days_warning'));
    }

    public function getAbandonedCartMinutes(): int
    {
        return max(1, (int)$this->value('signals/abandoned_cart_minutes'));
    }

    public function getLivePollSeconds(): int
    {
        return max(5, (int)$this->value('signals/live_poll_seconds'));
    }

    public function isGa4Enabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'integrations/ga4_enabled');
    }

    public function getGa4PropertyId(): string
    {
        return preg_replace('/\D+/', '', (string)$this->value('integrations/ga4_property_id')) ?? '';
    }

    /**
     * The service-account key (decrypted, decoded); null when missing or not a usable key.
     *
     * @return array{client_email: string, private_key: string}|null
     */
    public function getGa4Credentials(): ?array
    {
        $json = json_decode($this->secret('integrations/ga4_credentials'), true);
        return is_array($json) && is_string($json['client_email'] ?? null) && is_string($json['private_key'] ?? null)
            && $json['client_email'] !== '' && $json['private_key'] !== '' ? $json : null;
    }

    public function isCloudflareEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'integrations/cloudflare_enabled');
    }

    public function getCloudflareZoneId(): string
    {
        return trim((string)$this->value('integrations/cloudflare_zone_id'));
    }

    public function getCloudflareAccountId(): string
    {
        return trim((string)$this->value('integrations/cloudflare_account_id'));
    }

    public function getCloudflareSiteTag(): string
    {
        return trim((string)$this->value('integrations/cloudflare_site_tag'));
    }

    public function getCloudflareToken(): string
    {
        return trim($this->secret('integrations/cloudflare_token'));
    }

    private function secret(string $path): string
    {
        $stored = (string)$this->value($path);
        return $stored === '' ? '' : $this->encryptor->decrypt($stored);
    }

    /**
     * @return mixed
     */
    private function value(string $path)
    {
        return $this->scopeConfig->getValue(self::PREFIX . $path);
    }

    /**
     * "key=value" lines, keys as written.
     *
     * @return array<string, string>
     */
    private function pairs(string $text): array
    {
        $pairs = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (strpos($line, '=') === false) {
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            if ($key !== '') {
                $pairs[$key] = $value;
            }
        }
        return $pairs;
    }
}
