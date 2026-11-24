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
use SMCstylus\MainCore\Model\Google\ServiceAccountKey;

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

    /** @var ServiceAccountKey */
    private ServiceAccountKey $googleKey;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StatusCollectionFactory $statusCollectionFactory
     * @param EncryptorInterface $encryptor
     * @param ServiceAccountKey $googleKey
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        StatusCollectionFactory $statusCollectionFactory,
        EncryptorInterface $encryptor,
        ServiceAccountKey $googleKey
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->statusCollectionFactory = $statusCollectionFactory;
        $this->encryptor = $encryptor;
        $this->googleKey = $googleKey;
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
     * The target of a month ("Y-m") of a website: its own month target, else the default monthly target; null = no target.
     * Both fall back from the website to the default scope.
     */
    public function getMonthlyTarget(?int $websiteId = null, ?string $month = null, ?int $storeId = null): ?float
    {
        if ($month !== null) {
            [$year, $m] = array_map('intval', explode('-', $month)) + [0, 0];
            $own = $this->getYearTargets($websiteId, $storeId)[$year][$m] ?? null;
            if ($own !== null) {
                return $own;
            }
        }
        $value = trim((string)$this->scoped('target/monthly', $websiteId, $storeId));
        return $value === '' || (float)$value <= 0 ? null : (float)$value;
    }

    /**
     * Targets set month by month: year => [month 1-12 => amount]; empty or zero months are left out.
     *
     * @param int|null $websiteId
     * @return array<int, array<int, float>>
     */
    public function getYearTargets(?int $websiteId = null, ?int $storeId = null): array
    {
        $raw = $this->scoped('target/months', $websiteId, $storeId);
        $rows = is_array($raw) ? $raw : json_decode((string)$raw, true);
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $year = (int)($row['year'] ?? 0);
            if ($year < 2000) {
                continue;
            }
            for ($m = 1; $m <= 12; $m++) {
                $v = trim((string)($row['m' . $m] ?? ''));
                if ($v !== '' && (float)$v > 0) {
                    $out[$year][$m] = (float)$v;
                }
            }
        }
        return $out;
    }

    /**
     * What the Target card's By store tab offers: 0 = the whole shop, else store view ids; empty = everything.
     *
     * @return int[]
     */
    public function getTargetStores(): array
    {
        $raw = trim((string)$this->value('target/stores'));
        return $raw === '' ? [] : array_values(array_unique(array_map('intval', explode(',', $raw))));
    }

    /**
     * "Paid, not shipped" leaves out orders invoiced longer ago than this (they are only counted); 0 = no limit.
     */
    public function getUnshippedMaxDays(): int
    {
        return max(0, (int)$this->value('flow/unshipped_max_days'));
    }

    /**
     * Order statuses that need no shipping: they leave the "Paid, not shipped" list.
     *
     * @return string[]
     */
    public function getDoneStatuses(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string)$this->value('flow/done_statuses')))));
    }

    /**
     * @param string $path
     * @param int|null $websiteId null = default scope
     * @param int|null $storeId a store view (falls back to its website, then the default scope); wins over $websiteId
     * @return mixed
     */
    private function scoped(string $path, ?int $websiteId, ?int $storeId = null)
    {
        if ($storeId !== null) {
            return $this->scopeConfig->getValue(self::PREFIX . $path, ScopeInterface::SCOPE_STORE, $storeId);
        }
        return $websiteId === null
            ? $this->value($path)
            : $this->scopeConfig->getValue(self::PREFIX . $path, ScopeInterface::SCOPE_WEBSITE, $websiteId);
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

    /** 1.13.0: every saved order recalculates the statistics of its day at once (else only the cron, every 15 minutes). */
    public function isRealtime(): bool
    {
        return (bool)$this->value('signals/realtime');
    }

    public function getLivePollSeconds(): int
    {
        return max(5, (int)$this->value('signals/live_poll_seconds'));
    }

    /** 1.15.0: customers to help (alerts), detected by cron. */
    public function isAlertsEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'alerts/enabled');
    }

    /** What happens to alerts of customers not subscribed to the newsletter: warn (default) or block. */
    public function getAlertsUnsubscribedPolicy(): string
    {
        $policy = (string)$this->value('alerts/unsubscribed');
        return in_array($policy, ['warn', 'block'], true) ? $policy : 'warn';
    }

    /**
     * Minutes before a rule raises an alert.
     *
     * @param string $key stuck, place_failed, no_email or payment_pending
     * @throws \InvalidArgumentException for any other key
     */
    public function getAlertMinutes(string $key): int
    {
        if (!in_array($key, ['stuck', 'place_failed', 'no_email', 'payment_pending'], true)) {
            throw new \InvalidArgumentException('Unknown alert threshold: ' . $key);
        }
        return max(1, (int)$this->value('alerts/' . $key . '_minutes'));
    }

    public function getAlertCartMaxAgeDays(): int
    {
        return max(1, (int)$this->value('alerts/cart_max_age_days'));
    }

    public function getAlertExpireDays(): int
    {
        return max(1, (int)$this->value('alerts/expire_days'));
    }

    /** Never below the carts' look-back: a resolved row must outlive it, or a handled cart comes back as new. */
    public function getAlertPurgeDays(): int
    {
        return max(1, (int)$this->value('alerts/purge_days'), $this->getAlertCartMaxAgeDays());
    }

    /**
     * Payment method codes whose orders wait in pending payment on purpose (no alert).
     *
     * @return string[]
     */
    public function getAlertOfflineMethods(): array
    {
        $codes = array_map(static fn($c) => strtolower(trim($c)), explode(',', (string)$this->value('alerts/offline_methods')));
        return array_values(array_filter($codes, static fn($c) => $c !== ''));
    }

    public function isGa4Enabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'integrations/ga4_enabled');
    }

    public function getGa4PropertyId(): string
    {
        return preg_replace('/\D+/', '', (string)$this->value('integrations/ga4_property_id')) ?? '';
    }

    /** 1.14.0: the Traffic › Unassigned reference date (YYYY-MM-DD, a real calendar day), else null. */
    public function getGa4UnassignedMarker(): ?string
    {
        $v = trim((string)$this->value('integrations/ga4_unassigned_marker'));
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $v) : false;
        return $d !== false && $d->format('Y-m-d') === $v ? $v : null;
    }

    /**
     * The Google service-account key shared by every SMCstylus module (MainCore > Google, 1.11.0); null when missing
     * or not a usable key.
     *
     * @return array{client_email: string, private_key: string}|null
     */
    public function getGa4Credentials(): ?array
    {
        return $this->googleKey->credentials();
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
