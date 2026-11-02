<?php
/**
 * SMCstylus_Dashboard – Right now: customers online, open carts, today's orders and the events since the last poll. Never cached.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Serialize\Serializer\Json;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Integration\Realtime;
use SMCstylus\Dashboard\Model\Integration\Store;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Rate\Converter;
use SMCstylus\MainCore\Logger\LoggerManager;

class Live extends AbstractCard
{
    private const CART_MINUTES = 30;
    private const MAX_EVENTS = 20;
    private const DEFAULT_WINDOW = '-24 hours';
    private const AGGREGATE_TTL = 30;

    /** @var Config */
    private Config $config;
    /** @var Converter */
    private Converter $converter;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var CacheInterface */
    private CacheInterface $cache;
    /** @var Json */
    private Json $json;
    /** @var Realtime */
    private Realtime $realtime;

    /** @var UrlInterface */
    private UrlInterface $url;

    /** @var Store */
    private Store $store;
    /** @var LoggerManager */
    private LoggerManager $loggerManager;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Config $config
     * @param Converter $converter
     * @param ScopeConfigInterface $scopeConfig
     * @param CacheInterface $cache
     * @param Json $json
     * @param Realtime $realtime
     * @param UrlInterface $url
     * @param Store $store
     * @param LoggerManager $loggerManager
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        Config $config,
        Converter $converter,
        ScopeConfigInterface $scopeConfig,
        CacheInterface $cache,
        Json $json,
        Realtime $realtime,
        LoggerManager $loggerManager,
        UrlInterface $url,
        Store $store
    ) {
        parent::__construct($resource, $periods);
        $this->config = $config;
        $this->converter = $converter;
        $this->scopeConfig = $scopeConfig;
        $this->cache = $cache;
        $this->json = $json;
        $this->realtime = $realtime;
        $this->loggerManager = $loggerManager;
        $this->url = $url;
        $this->store = $store;
    }

    public function code(): string
    {
        return 'live';
    }

    public function cacheable(): bool
    {
        return false;
    }

    /**
     * @param array $params optional `after`: ISO time, events strictly after it up to now (default: last 24 h)
     */
    public function data(Filter $filter, array $params): array
    {
        $now = $filter->now;
        $after = $this->parseAfter((string)($params['after'] ?? ''), $now);
        $to = $this->utc($now);
        $from = $this->utc($after);
        $agg = $this->aggregates($filter);

        $events = array_merge(
            $this->orderEvents($filter, $from, $to),
            $this->customerEvents($filter, $from, $to),
            $this->failedPaymentEvents($filter, $from, $to),
            $this->abandonedEvents($filter, $after, $now),
            $this->reviewEvents($filter, $from, $to)
        );
        usort($events, static fn(array $a, array $b) => strcmp($b['at'], $a['at']));

        return [
            'logged_in_now' => $agg['logged_in_now'],
            'active_carts' => $agg['active_carts'],
            'orders_today' => $agg['orders_today'],
            'currency' => $filter->currency,
            'events' => array_slice($events, 0, self::MAX_EVENTS),
            'cursor' => $this->iso($now),
        ] + $this->ga4Now();
    }

    /**
     * GA4 real-time visitors (Realtime caches 60 s); no keys at all when GA4 is off.
     *
     * @return array{visitors_now?: int|null, pages_now?: array, realtime_error?: bool}
     */
    private function ga4Now(): array
    {
        if (!$this->config->isGa4Enabled()) {
            return [];
        }
        try {
            $rt = $this->realtime->now();
        } catch (\Throwable $e) {
            // the rest of the Live card must still answer; class name only (a message could carry a secret)
            $this->loggerManager->getForModule('SMCstylus_Dashboard')->error('GA4 realtime failed: ' . get_class($e));
            return ['visitors_now' => null, 'pages_now' => [], 'realtime_error' => true];
        }
        if (!($rt['enabled'] ?? false)) {
            return [];
        }
        $pages = [];
        $links = $rt['screens'] ?? [] ? $this->titleLinks() : [];
        foreach (array_slice($rt['screens'] ?? [], 0, 5) as [$page, $users]) {
            $pages[] = ['page' => (string)$page, 'users' => (int)$users] + (isset($links[$page]) ? ['url' => $links[$page]] : []);
        }
        $countries = [];
        foreach ($rt['countries'] ?? [] as $c) {
            $countries[] = ['name' => (string)$c[0], 'users' => (int)$c[1], 'iso2' => (string)($c[2] ?? '')];
        }
        $failed = isset($rt['error']) || !isset($rt['devices']);
        // every active user has exactly one device category, so their sum is the total
        return [
            'visitors_now' => $failed ? null : array_sum(array_column($rt['devices'], 1)),
            'pages_now' => $pages,
            'countries_now' => $failed ? [] : $countries,
            'realtime_error' => $failed,
        ];
    }

    /**
     * Counters, shared by all users for 30 s (same stores, currency and day): polling must not hit the database per user.
     */
    private function aggregates(Filter $filter): array
    {
        $stores = $filter->storeIds;
        sort($stores);
        $key = 'smcdash_live_' . sha1(implode('|', [implode(',', $stores), $filter->currency, $filter->now->format('Y-m-d')]));
        if (is_string($hit = $this->cache->load($key)) && is_array($out = $this->json->unserialize($hit))) {
            return $out;
        }
        $now = $filter->now;
        $to = $this->utc($now);
        $day = $now->format('Y-m-d');
        $db = $this->resource->getConnection();

        $online = (int)($this->scopeConfig->getValue('customer/online_customers/online_minutes_interval') ?: 15);
        $loggedIn = (int)$db->fetchOne(
            'SELECT COUNT(DISTINCT customer_id) FROM ' . $this->table('customer_visitor') . ' WHERE customer_id IS NOT NULL AND last_visit_at >= ?',
            [$this->utc($now->modify("-$online minutes"))]
        );

        $carts = $db->fetchAll(
            'SELECT base_currency_code currency, COALESCE(base_grand_total, 0) total FROM ' . $this->table('quote')
            . ' WHERE is_active = 1 AND items_count > 0 AND updated_at >= ? AND updated_at <= ?' . $this->storeSql($filter, 'store_id'),
            [$this->utc($now->modify('-' . self::CART_MINUTES . ' minutes')), $to]
        );
        $cartValue = $this->convert($carts, $day, $filter->currency);

        $today = $db->fetchAll(
            'SELECT base_currency_code currency, COALESCE(base_grand_total, 0) - COALESCE(base_total_refunded, 0) total FROM ' . $this->table('sales_order')
            . " WHERE state <> 'canceled' AND store_id IS NOT NULL AND created_at >= ? AND created_at <= ?" . $this->storeSql($filter, 'store_id'),
            [$this->utc($now->setTime(0, 0)), $to]
        );
        $out = [
            'logged_in_now' => $loggedIn,
            'active_carts' => ['count' => count($carts), 'value' => $cartValue],
            'orders_today' => ['count' => count($today), 'sales' => $this->convert($today, $day, $filter->currency)],
        ];
        $this->cache->save($this->json->serialize($out), $key, [Loader::CACHE_TAG], self::AGGREGATE_TTL);
        return $out;
    }

    private function parseAfter(string $raw, \DateTimeImmutable $now): \DateTimeImmutable
    {
        try {
            $t = $raw === '' ? null : new \DateTimeImmutable($raw);
        } catch (\Exception $e) {
            $t = null;
        }
        // missing or unparsable: last 24 h
        return $t ?? $now->modify(self::DEFAULT_WINDOW);
    }

    private function utc(\DateTimeImmutable $t): string
    {
        return $t->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function iso(\DateTimeImmutable $t): string
    {
        return $t->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    private function isoDb(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
    }

    private function convert(array $rows, string $day, string $to): float
    {
        $in = [];
        foreach ($rows as $r) {
            $in[] = ['day' => $day, 'currency' => (string)$r['currency'], 'amount' => (float)$r['total']];
        }
        return $this->converter->sum($in, $to)['total'];
    }

    private function orderEvents(Filter $filter, string $from, string $to): array
    {
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT o.entity_id, o.increment_id, o.created_at, o.grand_total, o.order_currency_code, s.code FROM ' . $this->table('sales_order') . ' o JOIN '
            . $this->table('store') . " s ON s.store_id = o.store_id WHERE o.state <> 'canceled' AND o.created_at > ? AND o.created_at <= ?"
            . $this->storeSql($filter, 'o.store_id') . ' ORDER BY o.created_at DESC LIMIT ' . self::MAX_EVENTS,
            [$from, $to]
        );
        return array_map(fn(array $r) => ['type' => 'order', 'at' => $this->isoDb($r['created_at']), 'url' => $this->orderUrl($r['entity_id']), 'params' => [
            'increment_id' => (string)$r['increment_id'], 'total' => (float)$r['grand_total'], 'currency' => (string)$r['order_currency_code'], 'store_code' => (string)$r['code'],
        ]], $rows);
    }

    private function customerEvents(Filter $filter, string $from, string $to): array
    {
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT firstname, lastname, created_at FROM ' . $this->table('customer_entity') . ' WHERE created_at > ? AND created_at <= ?'
            . $this->storeSql($filter, 'store_id') . ' ORDER BY created_at DESC LIMIT ' . self::MAX_EVENTS,
            [$from, $to]
        );
        $events = [];
        foreach ($rows as $r) {
            // privacy: first name and the initial of the last name only
            $first = (string)strtok(trim((string)$r['firstname']), ' ');
            $last = trim((string)$r['lastname']);
            $name = $last === '' ? $first : $first . ' ' . mb_strtoupper(mb_substr($last, 0, 1)) . '.';
            $events[] = ['type' => 'customer', 'at' => $this->isoDb($r['created_at']), 'params' => ['name' => $name]];
        }
        return $events;
    }

    /**
     * Orders cancelled before any invoice: a payment that did not go through (spec 7.9).
     */
    private function failedPaymentEvents(Filter $filter, string $from, string $to): array
    {
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT entity_id, increment_id, updated_at, grand_total, order_currency_code FROM ' . $this->table('sales_order')
            . " WHERE state = 'canceled' AND store_id IS NOT NULL AND (total_invoiced IS NULL OR total_invoiced = 0) AND updated_at > ? AND updated_at <= ?"
            . $this->storeSql($filter, 'store_id') . ' ORDER BY updated_at DESC LIMIT ' . self::MAX_EVENTS,
            [$from, $to]
        );
        return array_map(fn(array $r) => ['type' => 'failed_payment', 'at' => $this->isoDb($r['updated_at']), 'url' => $this->orderUrl($r['entity_id']), 'params' => [
            'increment_id' => (string)$r['increment_id'], 'total' => (float)$r['grand_total'], 'currency' => (string)$r['order_currency_code'],
        ]], $rows);
    }

    /**
     * A cart turns "abandoned" when its last update + the threshold passes: one event per such moment, count and value only.
     */
    private function abandonedEvents(Filter $filter, \DateTimeImmutable $after, \DateTimeImmutable $now): array
    {
        $min = $this->config->getAbandonedCartMinutes();
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT updated_at, base_currency_code currency, COALESCE(base_grand_total, 0) total FROM ' . $this->table('quote')
            . " WHERE is_active = 1 AND items_count > 0 AND (COALESCE(customer_email, '') <> '' OR customer_id IS NOT NULL) AND updated_at > ? AND updated_at <= ?"
            . $this->storeSql($filter, 'store_id') . ' ORDER BY updated_at DESC LIMIT 500',
            [$this->utc($after->modify("-$min minutes")), $this->utc($now->modify("-$min minutes"))]
        );
        $by = [];
        foreach ($rows as $r) {
            $by[$r['updated_at']][] = $r;
        }
        $events = [];
        foreach ($by as $updated => $group) {
            $at = (new \DateTimeImmutable((string)$updated, new \DateTimeZone('UTC')))->modify("+$min minutes");
            $events[] = ['type' => 'abandoned_cart', 'at' => $this->iso($at), 'params' => [
                'count' => count($group), 'value' => $this->convert($group, $now->format('Y-m-d'), $filter->currency), 'currency' => $filter->currency,
            ]];
        }
        return $events;
    }

    private function reviewEvents(Filter $filter, string $from, string $to): array
    {
        $link = $this->linkColumn('catalog_product_entity');
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT r.created_at, r.entity_pk_value product_id, st.status_code, (SELECT v.value FROM ' . $this->table('catalog_product_entity') . ' pe JOIN '
            . $this->table('catalog_product_entity_varchar') . " v ON v.$link = pe.$link AND v.store_id = 0 AND v.attribute_id = (SELECT attribute_id FROM "
            . $this->table('eav_attribute') . " WHERE attribute_code = 'name' AND entity_type_id = (SELECT entity_type_id FROM " . $this->table('eav_entity_type')
            . " WHERE entity_type_code = 'catalog_product')) WHERE pe.entity_id = r.entity_pk_value" . $this->currentVersion('pe', $link) . ' LIMIT 1) product FROM ' . $this->table('review') . ' r JOIN ' . $this->table('review_detail')
            . ' d ON d.review_id = r.review_id JOIN ' . $this->table('review_status') . ' st ON st.status_id = r.status_id
             WHERE r.created_at > ? AND r.created_at <= ?' . $this->storeSql($filter, 'd.store_id') . ' ORDER BY r.created_at DESC LIMIT ' . self::MAX_EVENTS,
            [$from, $to]
        );
        return array_map(fn(array $r) => ['type' => 'review', 'at' => $this->isoDb($r['created_at']), 'params' => [
            'product' => (string)$r['product'], 'status' => (string)$r['status_code'],
        ]], $rows);
    }

    /**
     * Page title -> address, from the hourly GA4 report of the last 7 days (most viewed address per title).
     *
     * @return array<string, string>
     */
    private function titleLinks(): array
    {
        $links = [];
        foreach ($this->store->get('ga4', 'titles', '7d')['payload']['rows'] ?? [] as $row) {
            [$title, $host, $path] = array_map(static fn($v) => (string)($v['value'] ?? ''), array_pad($row['dimensionValues'] ?? [], 3, []));
            if ($title !== '' && $host !== '' && str_starts_with($path, '/') && !isset($links[$title])) {
                $links[$title] = 'https://' . $host . $path;
            }
        }
        return $links;
    }

    private function orderUrl($orderId): string
    {
        return $this->url->getUrl('sales/order/view', ['order_id' => (int)$orderId]);
    }
}
