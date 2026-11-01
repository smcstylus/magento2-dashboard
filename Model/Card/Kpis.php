<?php
/**
 * SMCstylus_Dashboard – Orders and average order value of the period against the previous window.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\Sales;

class Kpis implements CardInterface
{
    /** @var Sales */
    private Sales $sales;

    /**
     * @param Sales $sales
     */
    public function __construct(Sales $sales)
    {
        $this->sales = $sales;
    }

    public function code(): string
    {
        return 'kpis';
    }

    public function aclResource(): string
    {
        return 'SMCstylus_Dashboard::card_kpis';
    }

    public function cacheable(): bool
    {
        return true;
    }

    public function data(Filter $filter, array $params): array
    {
        $cur = $this->sales->totals($filter);
        $prev = $this->sales->totals($filter, true);
        return [
            'currency' => $filter->currency,
            'orders' => $this->pair((float)$cur['orders'], (float)$prev['orders'], true),
            'aov' => $this->pair($cur['aov'], $prev['aov'], false),
            'warnings' => array_values(array_unique(array_merge($cur['warnings'], $prev['warnings']))),
        ];
    }

    /**
     * @return array{value: int|float, previous: int|float, delta_pct: float|null} delta null when there is nothing to compare to
     */
    private function pair(float $value, float $previous, bool $int): array
    {
        return [
            'value' => $int ? (int)$value : $value,
            'previous' => $int ? (int)$previous : $previous,
            'delta_pct' => $previous > 0 ? ($value - $previous) / $previous * 100 : null,
        ];
    }
}
