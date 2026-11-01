<?php
/**
 * SMCstylus_Dashboard – Base of the extra cards that sum money: each amount converted at its order's local day.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Framework\App\ResourceConnection;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Rate\Converter;

abstract class AbstractMoneyCard extends AbstractCard
{
    /** @var Converter */
    protected Converter $converter;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Converter $converter
     */
    public function __construct(ResourceConnection $resource, PeriodResolver $periods, Converter $converter)
    {
        parent::__construct($resource, $periods);
        $this->converter = $converter;
    }

    /**
     * One amount of a UTC-dated order in the filter currency (0.0 and a warning when no rate exists).
     *
     * @param string[] $warnings collected, by reference
     */
    protected function convert(string $utcTime, string $currency, float $amount, Filter $filter, array &$warnings): float
    {
        return $this->convertDay($this->localDay($utcTime, $filter), $currency, $amount, $filter, $warnings);
    }

    /**
     * One amount at the rate of an explicit day (for amounts already grouped by day in SQL).
     *
     * @param string[] $warnings collected, by reference
     */
    protected function convertDay(string $day, string $currency, float $amount, Filter $filter, array &$warnings): float
    {
        $sum = $this->converter->sum([['day' => $day, 'currency' => $currency, 'amount' => $amount]], $filter->currency);
        $warnings = array_merge($warnings, $sum['warnings']);
        return $sum['total'];
    }
}
