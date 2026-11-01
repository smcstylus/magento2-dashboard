<?php
/**
 * SMCstylus_Dashboard – Exchange rate storage.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Rate;

use Magento\Framework\App\ResourceConnection;

class RateRepository
{
    private const BASE = 'EUR';

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var array<string, float|null> */
    private array $cache = [];

    /** @var array<string, array<string, string>> day => rate per pair */
    private array $series = [];

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    /**
     * Stores rates per 1 EUR.
     *
     * @param array<string, array<string, float>> $byDay
     */
    public function save(array $byDay, string $source): int
    {
        $count = 0;
        foreach ($byDay as $day => $rates) {
            $pairs = [];
            foreach ($rates as $quote => $rate) {
                $pairs[] = ['base' => self::BASE, 'quote' => (string)$quote, 'rate' => (float)$rate];
            }
            $count += $this->savePairs((string)$day, $pairs, $source);
        }
        return $count;
    }

    /**
     * @param list<array{base: string, quote: string, rate: float}> $pairs
     */
    public function savePairs(string $day, array $pairs, string $source): int
    {
        $rows = [];
        foreach ($pairs as $pair) {
            if ($pair['rate'] > 0) {
                $rows[] = ['day' => $day, 'base' => $pair['base'], 'quote' => $pair['quote'],
                    'rate' => $pair['rate'], 'source' => $source];
            }
        }
        $this->cache = [];
        $this->series = [];
        return $rows ? $this->resource->getConnection()
            ->insertOnDuplicate($this->resource->getTableName('smcstylus_dashboard_rate'), $rows, ['rate', 'source']) : 0;
    }

    public function latestDay(string $source): ?string
    {
        $db = $this->resource->getConnection();
        $day = $db->fetchOne($db->select()->from($this->resource->getTableName('smcstylus_dashboard_rate'), 'MAX(day)')
            ->where('source = ?', $source));
        return $day ? (string)$day : null;
    }

    /**
     * Units of $to per 1 $from on $day (nearest earlier day, else the pair's first known rate); null when the pair is unknown.
     */
    public function rate(string $from, string $to, string $day): ?float
    {
        $key = $from . '>' . $to . '@' . $day;
        if (!array_key_exists($key, $this->cache)) {
            $this->cache[$key] = $this->resolve($from, $to, $day);
        }
        return $this->cache[$key];
    }

    private function resolve(string $from, string $to, string $day): ?float
    {
        if ($from === $to) {
            return 1.0;
        }
        $direct = $this->lookup($from, $to, $day);
        if ($direct !== null) {
            return $direct;
        }
        $inverse = $this->lookup($to, $from, $day);
        if ($inverse !== null) {
            return 1 / $inverse;
        }
        $eurTo = $to === self::BASE ? 1.0 : $this->lookup(self::BASE, $to, $day);
        $eurFrom = $from === self::BASE ? 1.0 : $this->lookup(self::BASE, $from, $day);
        return $eurTo !== null && $eurFrom !== null ? $eurTo / $eurFrom : null;
    }

    private function lookup(string $base, string $quote, string $day): ?float
    {
        $key = $base . '>' . $quote;
        if (!isset($this->series[$key])) {
            // the whole history of one pair, loaded once: every day lookup is then in memory
            $db = $this->resource->getConnection();
            $this->series[$key] = $db->fetchPairs($db->select()
                ->from($this->resource->getTableName('smcstylus_dashboard_rate'), ['day', 'rate'])
                ->where('base = ?', $base)->where('quote = ?', $quote)->where('rate > 0')->order('day ASC'));
        }
        $days = array_keys($this->series[$key]);
        if (!$days) {
            return null;
        }
        // greatest day <= $day (binary search)
        $lo = 0;
        $hi = count($days) - 1;
        $found = -1;
        while ($lo <= $hi) {
            $mid = ($lo + $hi) >> 1;
            if ($days[$mid] <= $day) {
                $found = $mid;
                $lo = $mid + 1;
            } else {
                $hi = $mid - 1;
            }
        }
        if ($found >= 0) {
            return (float)$this->series[$key][$days[$found]];
        }
        // a day before the first known rate (weekend, holiday, or a source that only stores today's rate, like Magento/manual:
        // older orders then use the first rate), no cap
        return (float)$this->series[$key][$days[0]];
    }

}
