<?php
/**
 * SMCstylus_Dashboard – Period windows.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Query;

class PeriodResolver
{
    private const SPECS = [
        // period => [bucket, unit, count, label format]
        '24h' => ['hour', 'hour', 24, 'Y-m-d H:00'],
        '7d' => ['day', 'day', 7, 'Y-m-d'],
        '1m' => ['day', 'day', 30, 'Y-m-d'],
        '90d' => ['day', 'day', 90, 'Y-m-d'],
        '180d' => ['day', 'day', 180, 'Y-m-d'],
        '1y' => ['month', 'month', 12, 'Y-m'],
        '2y' => ['month', 'month', 24, 'Y-m'],
    ];

    /**
     * @return array{from: string, to: string, bucket: string}
     */
    public function range(Filter $filter): array
    {
        return $this->describe($filter, false);
    }

    /**
     * The same length immediately before range().
     *
     * @return array{from: string, to: string, bucket: string}
     */
    public function previous(Filter $filter): array
    {
        return $this->describe($filter, true);
    }

    /**
     * start/end (exclusive) in the clock's timezone, the bucket keys in order and the bucket kind.
     *
     * @return array{start: \DateTimeImmutable, end: \DateTimeImmutable, keys: string[], bucket: string}
     */
    public function span(Filter $filter, bool $previous = false): array
    {
        [$bucket, $unit, $count, $format] = self::SPECS[$filter->period];
        $now = $filter->now;
        if ($bucket === 'hour') {
            $last = $now->setTime((int)$now->format('G'), 0);
        } elseif ($bucket === 'day') {
            $last = $now->setTime(0, 0);
        } else {
            $last = $now->modify('first day of this month')->setTime(0, 0);
        }
        $start = $last->modify('-' . ($count - 1) . " $unit");
        if ($previous) {
            $start = $start->modify("-$count $unit");
        }
        $keys = [];
        for ($i = 0; $i < $count; $i++) {
            $keys[] = $start->modify("+$i $unit")->format($format);
        }
        return ['start' => $start, 'end' => $start->modify("+$count $unit"), 'keys' => $keys, 'bucket' => $bucket];
    }

    /**
     * @return array{from: string, to: string, bucket: string}
     */
    private function describe(Filter $filter, bool $previous): array
    {
        $span = $this->span($filter, $previous);
        return ['from' => $span['keys'][0], 'to' => end($span['keys']), 'bucket' => $span['bucket']];
    }
}
