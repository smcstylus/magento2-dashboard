<?php
/**
 * SMCstylus_Dashboard – Totals bar: lifetime sales and AOV, and the period's revenue, tax, shipping, quantity and orders.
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

class Totals implements CardInterface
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
        return 'totals';
    }

    public function aclResource(): string
    {
        return 'SMCstylus_Dashboard::card_totals';
    }

    public function cacheable(): bool
    {
        return true;
    }

    public function data(Filter $filter, array $params): array
    {
        $life = $this->sales->lifetime($filter);
        $period = $this->sales->totals($filter);
        return [
            'currency' => $filter->currency,
            'lifetime' => ['sales' => $life['sales'], 'aov' => $life['aov'], 'since_year' => $life['since_year']],
            'period' => [
                'revenue' => $period['sales'], 'tax' => $period['tax'], 'shipping' => $period['shipping'],
                'qty' => $period['qty'], 'orders' => $period['orders'],
            ],
            'warnings' => array_values(array_unique(array_merge($life['warnings'], $period['warnings']))),
        ];
    }
}
