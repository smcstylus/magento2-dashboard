<?php
/**
 * SMCstylus_Dashboard – Currency conversion.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Rate;

class Converter
{
    /** @var RateRepository */
    private RateRepository $rates;

    /**
     * @param RateRepository $rates
     */
    public function __construct(RateRepository $rates)
    {
        $this->rates = $rates;
    }

    /**
     * Sums amounts in $to, each at the rate of its day; a currency without a rate is left out and reported.
     *
     * @param list<array{day: string, currency: string, amount: float}> $rows
     * @return array{total: float, warnings: string[]}
     */
    public function sum(array $rows, string $to): array
    {
        $total = 0.0;
        $warnings = [];
        foreach ($rows as $row) {
            if ((string)$row['currency'] === '') {
                $warnings['missing_rate:?'] = 'missing_rate:?'; // broken or test orders without a currency cannot be converted
                continue;
            }
            $rate = $this->rates->rate($row['currency'], $to, $row['day']);
            if ($rate === null) {
                $warnings['missing_rate:' . $row['currency']] = 'missing_rate:' . $row['currency'];
                continue;
            }
            $total += $row['amount'] * $rate;
        }
        return ['total' => $total, 'warnings' => array_values($warnings)];
    }
}
