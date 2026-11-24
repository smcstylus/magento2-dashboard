<?php
/**
 * SMCstylus_Dashboard – Right now: customers online, open carts, today's orders and the events of the last 24 hours (paged) or since the last poll. Never cached.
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
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Serialize\Serializer\Json;
use SMCstylus\Dashboard\Model\Alert\Detector;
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
    /** Event types, in their tiebreak order (alphabetical). */
    public const TYPES = ['abandoned_cart', 'customer', 'failed_payment', 'order', 'review'];
    /** Feed (1.9.0): rows shown before the list scrolls (= rows per page), events at most (0 = all), sort orders. */
    public const ROWS = [8, 15, 20];
    public const MAXES = [8, 20, 50, 100, 0];
    public const DEFAULT_MAX = 50;
    public const SORTS = ['newest', 'oldest'];
    /** "All" still stops here. */
    public const HARD_CAP = 1000;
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
    /** @var AuthorizationInterface */
    private AuthorizationInterface $authorization;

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
     * @param AuthorizationInterface $authorization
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
        Store $store,
        AuthorizationInterface $authorization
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
        $this->authorization = $authorization;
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
     * Two modes. Polling (no `feed`): the events strictly after `after` (ISO time; default the last 24 h), newest first,
     * at most MAX_EVENTS. Feed (1.9.0, `feed=1`): one page of the last 24 h, see feedQuery() for the parameters; the
     * sources are merged in (time, type, id) order and paged by the position of the last row loaded (`before`).
     */
    public function data(Filter $filter, array $params): array
    {
        $now = $filter->now;
        $agg = $this->aggregates($filter);
        $out = [
            'logged_in_now' => $agg['logged_in_now'],
            'active_carts' => $agg['active_carts'],
            'orders_today' => $agg['orders_today'],
            'currency' => $filter->currency,
            'cursor' => $this->iso($now),
        ] + $this->alertCount($filter);
        if (!isset($params['feed'])) {
            $from = $this->utc($this->parseAfter((string)($params['after'] ?? ''), $now));
            $events = $this->merge($filter, self::TYPES, $from, $this->utc($now), null, true, self::MAX_EVENTS);
            return $out + ['events' => array_slice($events, 0, self::MAX_EVENTS)] + $this->ga4Now();
        }
        $q = self::feedQuery($params);
        $from = $this->utc($now->modify(self::DEFAULT_WINDOW));
        $to = $this->utc($now);
        $cap = $q['max'] ?: self::HARD_CAP;
        $limit = max(0, min($q['limit'], $cap - $q['loaded']));
        // limit + 1 per source: one row past the page says whether there is more
        $events = $limit ? $this->merge($filter, $q['type'] === 'all' ? self::TYPES : [$q['type']], $from, $to, $q['before'], $q['sort'] === 'newest', $limit + 1) : [];
        $more = count($events) > $limit;
        $events = array_slice($events, 0, $limit);
        return $out + [
            'events' => $events,
            'has_more' => $more && $q['loaded'] + count($events) < $cap,
            'totals' => $this->totals($filter, $from, $to),
            'feed' => ['limit' => $q['limit'], 'max' => $q['max'], 'type' => $q['type'], 'sort' => $q['sort']],
        ] + $this->ga4Now();
    }

    /**
     * Feed parameters, each checked against its allowed values (anything else = the default):
     * limit (rows per page) 8|15|20, max (events at most, 0 = all up to HARD_CAP) 8|20|50|100|0, type all|one of TYPES,
     * sort newest|oldest, loaded (rows already shown) >= 0, before = "ISO|type|id" of the last row shown, or null.
     *
     * @return array{limit:int, max:int, type:string, sort:string, loaded:int, before:array{at:string,type:string,id:int}|null}
     */
    public static function feedQuery(array $p): array
    {
        $int = static fn($v, array $allowed, int $def): int => (is_int($v) || (is_string($v) && ctype_digit($v))) && in_array((int)$v, $allowed, true) ? (int)$v : $def;
        // request values may be arrays (type[]=…): only strings count
        $str = static fn(string $k): string => isset($p[$k]) && is_string($p[$k]) ? $p[$k] : '';
        $type = $str('type');
        $loaded = $str('loaded');
        $before = null;
        if (preg_match('/^(\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ)\|([a-z_]+)\|(\d{1,18})$/', $str('before'), $m) && in_array($m[2], self::TYPES, true)) {
            $before = ['at' => $m[1], 'type' => $m[2], 'id' => (int)$m[3]];
        }
        return [
            'limit' => $int($p['limit'] ?? null, self::ROWS, self::ROWS[0]),
            'max' => $int($p['max'] ?? null, self::MAXES, self::DEFAULT_MAX),
            'type' => in_array($type, self::TYPES, true) ? $type : 'all',
            'sort' => in_array($str('sort'), self::SORTS, true) ? $str('sort') : self::SORTS[0],
            'loaded' => ctype_digit($loaded) && strlen($loaded) < 7 ? (int)$loaded : 0,
            'before' => $before,
        ];
    }

    /**
     * Events of the given types with their time in ($from, $to] (UTC), after the cursor in list order, sorted by
     * (time, type, id) descending or ascending; each source gives at most $limit rows.
     *
     * @param array{at:string,type:string,id:int}|null $cursor
     */
    private function merge(Filter $filter, array $types, string $from, string $to, ?array $cursor, bool $desc, int $limit): array
    {
        $events = [];
        foreach ($types as $type) {
            foreach ($this->fetch($type, $filter, $from, $to, $cursor, $desc, $limit) as $e) {
                $events[] = $e + ['key' => $e['at'] . '|' . $e['type'] . '|' . $e['id']];
            }
        }
        usort($events, static function (array $a, array $b) use ($desc): int {
            $c = [$a['at'], $a['type'], $a['id']] <=> [$b['at'], $b['type'], $b['id']];
            return $desc ? -$c : $c;
        });
        return $events;
    }

    /**
     * How many events of each type the last 24 h hold (same rules as the list).
     *
     * @return array<string, int>
     */
    private function totals(Filter $filter, string $from, string $to): array
    {
        $db = $this->resource->getConnection();
        $out = [];
        foreach (self::TYPES as $type) {
            $s = $this->spec($type, $filter);
            [$where, $bind] = $this->window($s, $type, $from, $to, null, true);
            $out[$type] = (int)$db->fetchOne('SELECT ' . ($s['id'] === null ? 'COUNT(DISTINCT ' . $s['at'] . ')' : 'COUNT(*)') . ' FROM ' . $s['from'] . ' WHERE ' . $where, $bind);
        }
        return $out;
    }

    /**
     * Where each type of event comes from: tables, the time column, the id column (null: one event per time, abandoned
     * carts), the conditions and the minutes between the time column and the event time.
     */
    private function spec(string $type, Filter $filter): array
    {
        switch ($type) {
            case 'order':
                return ['from' => $this->table('sales_order') . ' o JOIN ' . $this->table('store') . ' s ON s.store_id = o.store_id', 'at' => 'o.created_at', 'id' => 'o.entity_id', 'shift' => 0,
                    'where' => "o.state <> 'canceled'" . $this->storeSql($filter, 'o.store_id'),
                    'cols' => 'o.entity_id id, o.increment_id, o.created_at at, o.grand_total, o.order_currency_code, s.code'];
            case 'customer':
                return ['from' => $this->table('customer_entity'), 'at' => 'created_at', 'id' => 'entity_id', 'shift' => 0,
                    'where' => '1 = 1' . $this->storeSql($filter, 'store_id'), 'cols' => 'entity_id id, firstname, lastname, created_at at'];
            case 'failed_payment':
                // orders canceled before any invoice: a payment that did not go through (spec 7.9)
                return ['from' => $this->table('sales_order'), 'at' => 'updated_at', 'id' => 'entity_id', 'shift' => 0,
                    'where' => "state = 'canceled' AND store_id IS NOT NULL AND (total_invoiced IS NULL OR total_invoiced = 0)" . $this->storeSql($filter, 'store_id'),
                    'cols' => 'entity_id id, increment_id, updated_at at, grand_total, order_currency_code'];
            case 'abandoned_cart':
                // a cart turns "abandoned" when its last update + the threshold passes: one event per such moment
                return ['from' => $this->table('quote'), 'at' => 'updated_at', 'id' => null, 'shift' => $this->config->getAbandonedCartMinutes(),
                    'where' => "is_active = 1 AND items_count > 0 AND (COALESCE(customer_email, '') <> '' OR customer_id IS NOT NULL)" . $this->storeSql($filter, 'store_id'),
                    'cols' => 'updated_at at'];
            default:
                $link = $this->linkColumn('catalog_product_entity');
                return ['from' => $this->table('review') . ' r JOIN ' . $this->table('review_detail') . ' d ON d.review_id = r.review_id JOIN '
                    . $this->table('review_status') . ' st ON st.status_id = r.status_id', 'at' => 'r.created_at', 'id' => 'r.review_id', 'shift' => 0,
                    'where' => '1 = 1' . $this->storeSql($filter, 'd.store_id'),
                    'cols' => 'r.review_id id, r.created_at at, st.status_code, (SELECT v.value FROM ' . $this->table('catalog_product_entity') . ' pe JOIN '
                        . $this->table('catalog_product_entity_varchar') . " v ON v.$link = pe.$link AND v.store_id = 0 AND v.attribute_id = (SELECT attribute_id FROM "
                        . $this->table('eav_attribute') . " WHERE attribute_code = 'name' AND entity_type_id = (SELECT entity_type_id FROM " . $this->table('eav_entity_type')
                        . " WHERE entity_type_code = 'catalog_product')) WHERE pe.entity_id = r.entity_pk_value" . $this->currentVersion('pe', $link) . ' LIMIT 1) product'];
        }
    }

    /**
     * WHERE of one source: its conditions, event time in ($from, $to] and, with a cursor, only the rows after it in list
     * order. The type is constant in a source, so the (time, type, id) comparison reduces to the time and, for the
     * cursor's own type, the id.
     *
     * @return array{0:string, 1:array}
     */
    private function window(array $s, string $type, string $from, string $to, ?array $cursor, bool $desc): array
    {
        $shift = static fn(string $utc) => $s['shift'] ? gmdate('Y-m-d H:i:s', (int)strtotime($utc . ' UTC') - $s['shift'] * 60) : $utc;
        $where = $s['where'] . ' AND ' . $s['at'] . ' > ? AND ' . $s['at'] . ' <= ?';
        $bind = [$shift($from), $shift($to)];
        if ($cursor !== null) {
            $at = $shift(str_replace(['T', 'Z'], [' ', ''], $cursor['at']));
            $op = $desc ? '<' : '>';
            $cmp = strcmp($type, $cursor['type']) <=> 0;
            if ($cmp === 0 && $s['id'] !== null) {
                $where .= " AND ({$s['at']} $op ? OR ({$s['at']} = ? AND {$s['id']} $op ?))";
                array_push($bind, $at, $at, $cursor['id']);
            } else {
                // a type after the cursor's in list order may share its time; one before it (or its own type without ids) may not
                $where .= " AND {$s['at']} $op" . ($cmp === ($desc ? -1 : 1) ? '=' : '') . ' ?';
                $bind[] = $at;
            }
        }
        return [$where, $bind];
    }

    /**
     * Up to $limit events of one type in list order.
     */
    private function fetch(string $type, Filter $filter, string $from, string $to, ?array $cursor, bool $desc, int $limit): array
    {
        $s = $this->spec($type, $filter);
        [$where, $bind] = $this->window($s, $type, $from, $to, $cursor, $desc);
        $dir = $desc ? 'DESC' : 'ASC';
        $db = $this->resource->getConnection();
        if ($s['id'] === null) {
            return $this->abandoned($filter, $s, $where, $bind, $dir, $limit);
        }
        $rows = $db->fetchAll('SELECT ' . $s['cols'] . ' FROM ' . $s['from'] . ' WHERE ' . $where . " ORDER BY {$s['at']} $dir, {$s['id']} $dir LIMIT " . (int)$limit, $bind);
        $events = [];
        foreach ($rows as $r) {
            $e = ['type' => $type, 'id' => (int)$r['id'], 'at' => $this->isoDb($r['at'])];
            switch ($type) {
                case 'order':
                    $e += ['url' => $this->orderUrl($r['id']), 'params' => ['increment_id' => (string)$r['increment_id'], 'total' => (float)$r['grand_total'],
                        'currency' => (string)$r['order_currency_code'], 'store_code' => (string)$r['code']]];
                    break;
                case 'customer':
                    // privacy: first name and the initial of the last name only
                    $first = (string)strtok(trim((string)$r['firstname']), ' ');
                    $last = trim((string)$r['lastname']);
                    $e['params'] = ['name' => $last === '' ? $first : $first . ' ' . mb_strtoupper(mb_substr($last, 0, 1)) . '.'];
                    break;
                case 'failed_payment':
                    $e += ['url' => $this->orderUrl($r['id']), 'params' => ['increment_id' => (string)$r['increment_id'], 'total' => (float)$r['grand_total'],
                        'currency' => (string)$r['order_currency_code']]];
                    break;
                default:
                    $e['params'] = ['product' => (string)$r['product'], 'status' => (string)$r['status_code']];
            }
            $events[] = $e;
        }
        return $events;
    }

    /**
     * Abandoned-cart events: the update times first (paged), then count and value per time; no customer data.
     */
    private function abandoned(Filter $filter, array $s, string $where, array $bind, string $dir, int $limit): array
    {
        $db = $this->resource->getConnection();
        $times = $db->fetchCol("SELECT DISTINCT {$s['at']} FROM {$s['from']} WHERE $where ORDER BY {$s['at']} $dir LIMIT " . (int)$limit, $bind);
        if (!$times) {
            return [];
        }
        $rows = $db->fetchAll("SELECT {$s['at']} at, base_currency_code currency, COUNT(*) n, SUM(COALESCE(base_grand_total, 0)) total FROM {$s['from']} WHERE {$s['where']} AND {$s['at']} IN (" . implode(',', array_map([$db, 'quote'], $times)) . ") GROUP BY {$s['at']}, base_currency_code");
        $by = [];
        foreach ($rows as $r) {
            $by[$r['at']][] = $r;
        }
        $events = [];
        $day = $filter->now->format('Y-m-d');
        foreach ($times as $updated) {
            $group = $by[$updated] ?? [];
            $at = (new \DateTimeImmutable((string)$updated, new \DateTimeZone('UTC')))->modify('+' . $s['shift'] . ' minutes');
            // id: the update time as digits, so every event has its own key
            $events[] = ['type' => 'abandoned_cart', 'id' => (int)preg_replace('/\D/', '', (string)$updated), 'at' => $this->iso($at), 'params' => [
                'count' => (int)array_sum(array_column($group, 'n')), 'value' => $this->convert($group, $day, $filter->currency), 'currency' => $filter->currency,
            ]];
        }
        return $events;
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
     * New (open) customer alerts, per request and per user: outside aggregates(), whose cache is shared by all users.
     * No key at all without ::card_alerts, with alerts off or before setup:upgrade made the table.
     *
     * @return array{alerts?: int}
     */
    private function alertCount(Filter $filter): array
    {
        $db = $this->resource->getConnection();
        $table = $this->table(Detector::TABLE);
        if (!$this->authorization->isAllowed('SMCstylus_Dashboard::card_alerts') || !$this->config->isAlertsEnabled() || !$db->isTableExists($table)) {
            return [];
        }
        return ['alerts' => (int)$db->fetchOne("SELECT COUNT(*) FROM $table WHERE status = 'open'" . $this->storeSql($filter, 'store_id'))];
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
