<?php
/**
 * SMCstylus_Dashboard – Report fetcher (GA4 + Cloudflare).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Integration;

use SMCstylus\Dashboard\Model\Config;
use SMCstylus\MainCore\Logger\LoggerManager;

/**
 * Cron worker: every report in its own try/catch, a failure is logged once (safe message) and the previous payload stays.
 */
class Fetcher
{
    public const RANGES = ['7d' => 7, '30d' => 30, '12m' => 365];
    public const FUNNEL_EVENTS = ['view_item', 'view_item_list', 'add_to_cart', 'view_cart', 'begin_checkout', 'add_payment_info', 'purchase'];

    private const GA_SALES = ['sessions', 'totalUsers', 'ecommercePurchases', 'purchaseRevenue'];

    private const CF_TRAFFIC = 'query($zone: string!, $from: Date!, $to: Date!) { viewer { zones(filter: {zoneTag: $zone}) {
  httpRequests1dGroups(limit: 400, filter: {date_geq: $from, date_leq: $to}, orderBy: [date_ASC]) {
    dimensions { date }
    sum { requests cachedRequests bytes cachedBytes pageViews threats
      countryMap { clientCountryName requests threats bytes }
      responseStatusMap { edgeResponseStatus requests } }
    uniq { uniques } } } } }';
    private const CF_SECURITY = 'query($zone: string!, $from: Time!, $to: Time!) { viewer { zones(filter: {zoneTag: $zone}) {
  firewallEventsAdaptiveGroups(limit: 100, filter: {datetime_geq: $from, datetime_leq: $to}, orderBy: [count_DESC]) {
    count dimensions { action source clientCountryName } } } } }';
    /** Paths by requests over a window, %s = extra filter (status); adaptive dataset, 30 days at most. */
    private const CF_PATHS = 'query($zone: string!, $from: Time!, $to: Time!) { viewer { zones(filter: {zoneTag: $zone}) {
  httpRequestsAdaptiveGroups(limit: 15, filter: {datetime_geq: $from, datetime_lt: $to%s}, orderBy: [count_DESC]) {
    count dimensions { clientRequestPath edgeResponseStatus } } } } }';
    /** Web Analytics (RUM) datasets live under the account, filtered by the site tag. */
    private const CF_VITALS = 'query($account: string!, $site: string!, $from: Time!, $to: Time!) { viewer { accounts(filter: {accountTag: $account}) {
  rumWebVitalsEventsAdaptiveGroups(limit: 50, filter: {siteTag: $site, datetime_geq: $from, datetime_lt: $to}, orderBy: [count_DESC]) {
    count dimensions { requestPath }
    quantiles { largestContentfulPaintP75 interactionToNextPaintP75 cumulativeLayoutShiftP75 } } } } }';

    /** @var array<string, bool> sources that failed fatally (transport / auth) in this run: their other reports are skipped */
    private array $down = [];
    /** @var Config */
    private Config $config;
    /** @var Ga4Client */
    private Ga4Client $ga4;
    /** @var CloudflareClient */
    private CloudflareClient $cloudflare;
    /** @var Store */
    private Store $store;
    /** @var LoggerManager */
    private LoggerManager $loggerManager;

    /**
     * @param Config $config
     * @param Ga4Client $ga4
     * @param CloudflareClient $cloudflare
     * @param Store $store
     * @param LoggerManager $loggerManager
     */
    public function __construct(
        Config $config,
        Ga4Client $ga4,
        CloudflareClient $cloudflare,
        Store $store,
        LoggerManager $loggerManager
    ) {
        $this->config = $config;
        $this->ga4 = $ga4;
        $this->cloudflare = $cloudflare;
        $this->store = $store;
        $this->loggerManager = $loggerManager;
    }

    /**
     * @return array{written: int, failed: int}
     */
    public function run(): array
    {
        $r = ['written' => 0, 'failed' => 0];
        $this->down = [];
        if ($this->config->isGa4Enabled()) {
            foreach ($this->ga4Reports() as $range => $reports) {
                foreach ($reports as $name => $fn) {
                    $this->one('ga4', $name, $range, $fn, $r);
                }
            }
        }
        if ($this->config->isCloudflareEnabled()) {
            foreach ($this->cloudflareReports() as $range => $reports) {
                foreach ($reports as $name => $fn) {
                    $this->one('cloudflare', $name, $range, $fn, $r);
                }
            }
        }
        return $r;
    }

    private function one(string $source, string $name, string $range, callable $fn, array &$r): void
    {
        if (isset($this->down[$source])) {
            return;
        }
        try {
            $payload = $fn();
            $this->store->put($source, $name, $range, $payload);
            $r['written']++;
        } catch (\Throwable $e) {
            $r['failed']++;
            if ($e instanceof IntegrationException && $e->isFatal()) {
                $this->down[$source] = true;
            }
            $msg = $e instanceof IntegrationException ? $e->getMessage() : 'unexpected ' . get_class($e);
            $this->loggerManager->getForModule('SMCstylus_Dashboard')->error(
                sprintf('%s report %s/%s failed: %s', $source, $name, $range, $msg)
            );
        }
    }

    /**
     * @param string $range
     * @return array{startDate: string, endDate: string}
     */
    public function gaRange(string $range): array
    {
        return ['startDate' => self::RANGES[$range] . 'daysAgo', 'endDate' => 'today'];
    }

    /**
     * The request bodies, by report name.
     *
     * @param string $range
     * @return array<string, array>
     */
    public function ga4Bodies(string $range): array
    {
        $dr = [$this->gaRange($range)];
        $sessionsDesc = [['metric' => ['metricName' => 'sessions'], 'desc' => true]];
        $views = [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]];
        return [
            'sources' => ['dateRanges' => $dr, 'dimensions' => [['name' => 'sessionDefaultChannelGroup']],
                'metrics' => $this->metrics(self::GA_SALES), 'orderBys' => $sessionsDesc, 'limit' => 20],
            'campaigns' => ['dateRanges' => $dr, 'dimensions' => [['name' => 'sessionCampaignName']],
                'metrics' => $this->metrics(self::GA_SALES), 'orderBys' => $sessionsDesc, 'limit' => 20],
            'pages' => ['dateRanges' => $dr, 'dimensions' => [['name' => 'pagePath']],
                'metrics' => $this->metrics(['screenPageViews', 'userEngagementDuration', 'bounceRate']), 'orderBys' => $views, 'limit' => 50],
            'landing' => ['dateRanges' => $dr, 'dimensions' => [['name' => 'landingPagePlusQueryString']],
                'metrics' => $this->metrics(['sessions', 'ecommercePurchases']), 'orderBys' => $sessionsDesc, 'limit' => 50],
            'funnel' => ['dateRanges' => $dr, 'dimensions' => [['name' => 'eventName']],
                'metrics' => $this->metrics(['eventCount', 'totalUsers']),
                'dimensionFilter' => ['filter' => ['fieldName' => 'eventName', 'inListFilter' => ['values' => self::FUNNEL_EVENTS]]]],
            'funnel_sessions' => ['dateRanges' => $dr, 'metrics' => $this->metrics(['sessions'])],
            'devices' => ['dateRanges' => $dr, 'dimensions' => [['name' => 'deviceCategory'], ['name' => 'browser']],
                'metrics' => $this->metrics(['sessions', 'purchaseRevenue']), 'orderBys' => $sessionsDesc, 'limit' => 50],
            'geo' => ['dateRanges' => $dr, 'dimensions' => [['name' => 'country'], ['name' => 'city'], ['name' => 'countryId']],
                'metrics' => $this->metrics(['sessions', 'totalUsers']), 'orderBys' => $sessionsDesc, 'limit' => 20],
            'items' => ['dateRanges' => $dr, 'dimensions' => [['name' => 'itemName']],
                'metrics' => $this->metrics(['itemsViewed', 'itemsAddedToCart', 'itemsPurchased', 'itemRevenue']),
                'orderBys' => [['metric' => ['metricName' => 'itemsViewed'], 'desc' => true]], 'limit' => 20],
            'overview' => ['dateRanges' => $dr, 'metrics' => $this->metrics(
                ['sessions', 'totalUsers', 'newUsers', 'engagementRate', 'averageSessionDuration', 'screenPageViews']
            )],
            // sessions per day and channel for the Unassigned tab; internal test traffic (utm_source=smctest) left out
            'unassigned' => ['dateRanges' => $dr, 'dimensions' => [['name' => 'date'], ['name' => 'sessionDefaultChannelGroup']],
                'metrics' => $this->metrics(['sessions']),
                'dimensionFilter' => ['notExpression' => ['filter' => ['fieldName' => 'sessionSource', 'stringFilter' => ['matchType' => 'EXACT', 'value' => 'smctest']]]],
                'orderBys' => [['dimension' => ['dimensionName' => 'date']]], 'limit' => 100000],
        ] + ($range === '7d' ? [
            // realtime reports name pages by title only: this maps a title to its address for the Live card
            'titles' => ['dateRanges' => $dr, 'dimensions' => [['name' => 'pageTitle'], ['name' => 'hostName'], ['name' => 'pagePath']],
                'metrics' => $this->metrics(['screenPageViews']), 'orderBys' => $views, 'limit' => 500],
        ] : []);
    }

    private function metrics(array $names): array
    {
        return array_map(static fn(string $n): array => ['name' => $n], $names);
    }

    private function ga4Reports(): array
    {
        $out = [];
        foreach (array_keys(self::RANGES) as $range) {
            $bodies = $this->ga4Bodies($range);
            foreach ($bodies as $name => $body) {
                if ($name === 'funnel_sessions') {
                    continue;
                }
                $out[$range][$name] = function () use ($name, $body, $bodies): array {
                    $payload = $this->slim($this->ga4->runReport($body));
                    return $name === 'funnel'
                        ? ['events' => $payload, 'sessions' => $this->slim($this->ga4->runReport($bodies['funnel_sessions']))]
                        : $payload;
                };
            }
        }
        return $out;
    }

    private function slim(array $resp): array
    {
        $out = array_intersect_key($resp, array_flip(['dimensionHeaders', 'metricHeaders', 'rows', 'totals', 'rowCount']));
        if (isset($resp['metadata']['currencyCode'])) {
            $out['metadata'] = ['currencyCode' => (string)$resp['metadata']['currencyCode']]; // revenue currency of the property, nothing else of the metadata
        }
        return $out;
    }

    private function cloudflareReports(): array
    {
        $zone = $this->config->getCloudflareZoneId();
        $out = [];
        foreach (array_keys(self::RANGES) as $range) {
            $memo = new \ArrayObject();
            $get = function () use ($memo, $zone, $range): array {
                if (!isset($memo['g'])) {
                    try {
                        $memo['g'] = $this->trafficGroups($zone, self::RANGES[$range]);
                    } catch (IntegrationException $e) {
                        $memo['g'] = $e; // the failure is shared by traffic, countries and status: one query per range
                    }
                }
                if ($memo['g'] instanceof \Throwable) {
                    throw $memo['g'];
                }
                return $memo['g'];
            };
            $out[$range]['traffic'] = static function () use ($get): array {
                $g = $get();
                foreach ($g['days'] as &$d) {
                    unset($d['sum']['countryMap'], $d['sum']['responseStatusMap']);
                }
                return $g;
            };
            $out[$range]['countries'] = static fn(): array => ['rows' => self::fold($get()['days'], 'countryMap', 'clientCountryName', ['requests', 'threats', 'bytes'])];
            $out[$range]['status'] = static fn(): array => ['rows' => self::fold($get()['days'], 'responseStatusMap', 'edgeResponseStatus', ['requests'])];
        }
        $now = time();
        $span = static fn(int $days): array => ['zone' => $zone, 'from' => gmdate('Y-m-d\TH:i:s\Z', $now - $days * 86400), 'to' => gmdate('Y-m-d\TH:i:s\Z', $now)];
        $out['7d']['security'] = function () use ($span): array {
            try {
                return $this->optional(self::CF_SECURITY, $span(7), 'zones', 'firewallEventsAdaptiveGroups', 'plan', true);
            } catch (IntegrationException $e) {
                if ($e->isFatal()) {
                    throw $e;
                }
                // duration / retention refusal (Free plan): one day; still refused = not available on this plan
                return $this->optional(self::CF_SECURITY, $span(1), 'zones', 'firewallEventsAdaptiveGroups', 'plan');
            }
        };
        $out['7d']['vitals'] = function () use ($now): array {
            $account = $this->config->getCloudflareAccountId();
            $site = $this->config->getCloudflareSiteTag();
            if ($account === '' || $site === '') {
                return ['unavailable' => 'needs_site_tag'];
            }
            return $this->optional(self::CF_VITALS, [
                'account' => $account, 'site' => $site,
                'from' => gmdate('Y-m-d\TH:i:s\Z', $now - 7 * 86400), 'to' => gmdate('Y-m-d\TH:i:s\Z', $now),
            ], 'accounts', 'rumWebVitalsEventsAdaptiveGroups', 'web_analytics');
        };
        // after security and vitals: the paths come last in a run (1.5.0)
        foreach (array_keys(self::RANGES) as $range) {
            // paths: the adaptive dataset keeps 30 days, so the yearly range shows the last 30 days (limited)
            $out[$range]['paths'] = function () use ($zone, $range): array {
                $days = min(30, self::RANGES[$range]);
                $vars = ['zone' => $zone, 'from' => gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400), 'to' => gmdate('Y-m-d\TH:i:s\Z')];
                $out = ['limited' => $days < self::RANGES[$range]];
                foreach (['top' => '', 'not_found' => ', edgeResponseStatus: 404', 'server_errors' => ', edgeResponseStatus_geq: 500'] as $k => $f) {
                    $r = $this->optional(sprintf(self::CF_PATHS, $f), $vars, 'zones', 'httpRequestsAdaptiveGroups', 'plan');
                    if (isset($r['unavailable'])) {
                        return $r;
                    }
                    $out[$k] = $r['rows'];
                }
                return $out;
            };
        }
        return $out;
    }

    /**
     * Longest window the API accepts: the wanted days, then shorter ones (Free plan retention); limited=true when shortened.
     *
     * @param string $zone
     * @param int $days
     * @return array{days: array, limited: bool}
     */
    private function trafficGroups(string $zone, int $days): array
    {
        $last = null;
        foreach (array_unique([$days, 90, 30, 7]) as $try) {
            if ($try > $days) {
                continue;
            }
            try {
                $data = $this->cloudflare->query(self::CF_TRAFFIC, [
                    'zone' => $zone, 'from' => gmdate('Y-m-d', time() - $try * 86400), 'to' => gmdate('Y-m-d'),
                ]);
                return ['days' => (array)($data['viewer']['zones'][0]['httpRequests1dGroups'] ?? []), 'limited' => $try < $days];
            } catch (IntegrationException $e) {
                if ($e->isFatal()) {
                    throw $e; // auth / transport: shorter ranges would fail the same way
                }
                $last = $e; // range, retention or plan refusal: try a shorter window; the last (7 days) decides
            }
        }
        throw $last;
    }

    /**
     * One dataset the plan or the account may not offer: "unavailable" instead of an error. Fatal errors (auth, transport) pass through.
     *
     * @throws IntegrationException
     */
    private function optional(string $graphql, array $vars, string $parent, string $node, string $reason, bool $strict = false): array
    {
        try {
            $data = $this->cloudflare->query($graphql, $vars);
        } catch (IntegrationException $e) {
            if ($e->isFatal() || ($strict && !$e instanceof PlanLimitException)) {
                throw $e;
            }
            return ['unavailable' => $reason];
        }
        $rows = $data['viewer'][$parent][0][$node] ?? null;
        return $rows === null ? ['unavailable' => $reason] : ['rows' => (array)$rows];
    }

    /**
     * Sums a per-day map (countryMap, responseStatusMap) over the days, biggest first.
     *
     * @return array<int, array>
     */
    private static function fold(array $days, string $map, string $key, array $fields): array
    {
        $sum = [];
        foreach ($days as $d) {
            foreach ($d['sum'][$map] ?? [] as $row) {
                $k = (string)$row[$key];
                $sum[$k][$key] = $k;
                foreach ($fields as $f) {
                    $sum[$k][$f] = ($sum[$k][$f] ?? 0) + (int)($row[$f] ?? 0);
                }
            }
        }
        usort($sum, static fn(array $a, array $b): int => $b['requests'] <=> $a['requests']);
        return $sum;
    }
}
