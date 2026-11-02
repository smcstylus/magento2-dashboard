<?php
/**
 * SMCstylus_Dashboard – Real-time GA4 snapshot.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Integration;

use Magento\Framework\App\CacheInterface;
use SMCstylus\Dashboard\Model\Config;

class Realtime
{
    private const KEY = 'smcdash_ga4_realtime';
    private const TTL = 60;

    /** @var Ga4Client */
    private Ga4Client $ga4;
    /** @var Config */
    private Config $config;
    /** @var CacheInterface */
    private CacheInterface $cache;

    /**
     * @param Ga4Client $ga4
     * @param Config $config
     * @param CacheInterface $cache
     */
    public function __construct(Ga4Client $ga4, Config $config, CacheInterface $cache)
    {
        $this->ga4 = $ga4;
        $this->config = $config;
        $this->cache = $cache;
    }

    /**
     * Active users now (top 5 screens, countries, devices) and add_to_cart / purchase events of the last 30 minutes.
     * Cached 60 s, a failure too (error "unavailable").
     *
     * @return array{enabled: bool, error?: string, screens?: array, countries?: array, devices?: array, events?: array, fetched_at?: int}
     */
    public function now(): array
    {
        if (!$this->config->isGa4Enabled()) {
            return ['enabled' => false];
        }
        $cached = $this->cache->load(self::KEY);
        if (is_string($cached) && is_array($data = json_decode($cached, true))) {
            return $data;
        }
        try {
            $users = static fn(string $dim, int $limit): array => [
                'dimensions' => [['name' => $dim]], 'metrics' => [['name' => 'activeUsers']],
                'orderBys' => [['metric' => ['metricName' => 'activeUsers'], 'desc' => true]], 'limit' => $limit,
            ];
            $data = [
                'enabled' => true,
                'screens' => $this->rows($this->ga4->runRealtime($users('unifiedScreenName', 5))),
                'countries' => $this->countries($this->ga4->runRealtime([
                    'dimensions' => [['name' => 'country'], ['name' => 'countryId']], 'metrics' => [['name' => 'activeUsers']],
                    'orderBys' => [['metric' => ['metricName' => 'activeUsers'], 'desc' => true]], 'limit' => 10,
                ])),
                'devices' => $this->rows($this->ga4->runRealtime($users('deviceCategory', 5))),
                'events' => $this->rows($this->ga4->runRealtime($this->eventsBody())),
                'fetched_at' => time(),
            ];
        } catch (IntegrationException $e) {
            // negative cache: a broken connection is not retried on every poll
            $data = ['enabled' => true, 'error' => 'unavailable'];
        }
        $this->cache->save(json_encode($data), self::KEY, [], self::TTL);
        return $data;
    }

    /**
     * @return array
     */
    public function eventsBody(): array
    {
        return [
            'dimensions' => [['name' => 'eventName']], 'metrics' => [['name' => 'eventCount']],
            'dimensionFilter' => ['filter' => ['fieldName' => 'eventName', 'inListFilter' => ['values' => ['add_to_cart', 'purchase']]]],
            'minuteRanges' => [['startMinutesAgo' => 29, 'endMinutesAgo' => 0]],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: int, 2: string}> name, active users, ISO code
     */
    private function countries(array $resp): array
    {
        $out = [];
        foreach ($resp['rows'] ?? [] as $row) {
            $out[] = [(string)($row['dimensionValues'][0]['value'] ?? ''), (int)($row['metricValues'][0]['value'] ?? 0), (string)($row['dimensionValues'][1]['value'] ?? '')];
        }
        return $out;
    }

    private function rows(array $resp): array
    {
        $out = [];
        foreach ($resp['rows'] ?? [] as $row) {
            $out[] = [(string)($row['dimensionValues'][0]['value'] ?? ''), (int)($row['metricValues'][0]['value'] ?? 0)];
        }
        return $out;
    }
}
