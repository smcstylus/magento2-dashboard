<?php
/**
 * SMCstylus_Dashboard – When orders arrive: weekday by hour over the last 90 local days, with peak, quietest hour and a newsletter slot.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use SMCstylus\Dashboard\Model\Query\Filter;

class Hours extends AbstractCard
{
    private const DAYS = 90;

    public function code(): string
    {
        return 'hours';
    }

    /**
     * Window: local midnight 90 days before today up to now (the period selector does not apply). Weekday 0 = Monday.
     */
    public function data(Filter $filter, array $params): array
    {
        $tz = $filter->now->getTimezone();
        $utc = new \DateTimeZone('UTC');
        $start = $filter->now->setTime(0, 0)->modify('-' . self::DAYS . ' days');
        $rows = $this->resource->getConnection()->fetchCol(
            'SELECT created_at FROM ' . $this->table('sales_order')
            . " WHERE state <> 'canceled' AND store_id IS NOT NULL AND created_at >= ? AND created_at < ?" . $this->storeSql($filter, 'store_id'),
            [$start->setTimezone($utc)->format('Y-m-d H:i:s'), $filter->now->setTimezone($utc)->format('Y-m-d H:i:s')]
        );
        $matrix = array_fill(0, 7, array_fill(0, 24, 0));
        foreach ($rows as $createdAt) {
            $local = (new \DateTimeImmutable((string)$createdAt, $utc))->setTimezone($tz);
            $matrix[(int)$local->format('N') - 1][(int)$local->format('G')]++;
        }
        $total = count($rows);
        $flat = array_merge(...$matrix);
        $cell = static fn(int $i): array => ['weekday' => intdiv($i, 24), 'hour' => $i % 24];
        $peak = $total ? $cell((int)array_search(max($flat), $flat, true)) : null;
        return [
            'matrix' => $matrix,
            'total' => $total,
            'peak' => $peak,
            'quiet' => $total ? $cell((int)array_search(min($flat), $flat, true)) : null,
            // the front end words it as "send the newsletter ..."
            'suggestion' => $peak === null ? null : ['weekday' => ($peak['weekday'] + 6) % 7, 'hour' => ($peak['hour'] + 23) % 24],
            'warnings' => [],
        ];
    }
}
