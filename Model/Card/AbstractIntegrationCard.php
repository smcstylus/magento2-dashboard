<?php
/**
 * SMCstylus_Dashboard – Shared plumbing of the cards that read the hourly GA4 / Cloudflare store.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Framework\App\ResourceConnection;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Integration\Store;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;

abstract class AbstractIntegrationCard extends AbstractCard
{
    private const RANGES = ['7d', '30d', '12m'];
    private const BY_PERIOD = ['24h' => '7d', '7d' => '7d', '1m' => '30d', '90d' => '30d', '180d' => '12m', '1y' => '12m', '2y' => '12m'];

    /** @var Config */
    protected Config $config;
    /** @var Store */
    protected Store $store;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Config $config
     * @param Store $store
     */
    public function __construct(ResourceConnection $resource, PeriodResolver $periods, Config $config, Store $store)
    {
        parent::__construct($resource, $periods);
        $this->config = $config;
        $this->store = $store;
    }

    /** "ga4" or "cloudflare". */
    abstract protected function source(): string;

    abstract protected function enabled(): bool;

    /**
     * What a tab shows, from the stored payloads.
     *
     * @return array<string, mixed>|string the data, or the "empty" reason
     */
    abstract protected function build(string $tab, string $range, Filter $filter): array|string;

    /**
     * @return string[] tabs, first = default
     */
    abstract protected function tabs(): array;

    public function data(Filter $filter, array $params): array
    {
        $tab = $this->tab($params, $this->tabs());
        $head = ['scope' => 'site', 'tab' => $tab];
        if (!$this->enabled()) {
            return $head + ['empty' => $this->source() . '_disabled'];
        }
        $out = $this->build($tab, self::BY_PERIOD[$filter->period] ?? '30d', $filter);
        return $head + (is_string($out) ? ['empty' => $out] : $out);
    }

    /**
     * The stored payload of a report in the wanted range, else (Cloudflare only) in the closest one that exists.
     *
     * @return array{0: array, 1: string, 2: string}|string payload, range used, ISO fetched_at; or "not_fetched" / the stored reason
     */
    protected function load(string $report, string $range): array|string
    {
        $at = (int)array_search($range, self::RANGES, true);
        $order = self::RANGES;
        usort($order, static fn(string $a, string $b): int => abs((int)array_search($a, self::RANGES, true) - $at) <=> abs((int)array_search($b, self::RANGES, true) - $at));
        // GA4 ranges are separate queries: a number of another range would be wrong, so only the exact one counts
        foreach ($this->source() === 'ga4' ? [$range] : $order as $try) {
            if (($row = $this->store->get($this->source(), $report, $try)) !== null) {
                $p = $row['payload'];
                return isset($p['unavailable']) ? (string)$p['unavailable'] : [$p, $try, $this->isoUtc($row['fetched_at'])];
            }
        }
        return 'not_fetched';
    }
}
