<?php
/**
 * SMCstylus_Dashboard – Orders/Amounts chart: sales, orders or AOV, current period against the previous one.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Framework\App\Config\ScopeConfigInterface;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Query\Sales;

class SalesChart implements CardInterface
{
    /** @var Sales */
    private Sales $sales;
    /** @var PeriodResolver */
    private PeriodResolver $periods;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param Sales $sales
     * @param PeriodResolver $periods
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(Sales $sales, PeriodResolver $periods, ScopeConfigInterface $scopeConfig)
    {
        $this->sales = $sales;
        $this->periods = $periods;
        $this->scopeConfig = $scopeConfig;
    }

    public function code(): string
    {
        return 'sales';
    }

    public function aclResource(): string
    {
        return 'SMCstylus_Dashboard::card_sales';
    }

    public function cacheable(): bool
    {
        return true;
    }

    public function data(Filter $filter, array $params): array
    {
        if (!$this->scopeConfig->isSetFlag('admin/dashboard/enable_charts')) {
            return ['disabled' => 'charts'];
        }
        $tab = (string)($params['tab'] ?? '');
        $metric = in_array($tab, ['orders', 'aov'], true) ? $tab : 'sales';
        $series = $this->sales->series($filter, $metric);
        $warnings = $series['warnings'];
        if ($metric === 'aov') {
            // an average is not the sum of its points: ask for the period totals, the previous period as its own window
            $span = $this->periods->span($filter, true);
            $prevNow = $span['end']->modify('-1 ' . $span['bucket']);
            $prev = new Filter($filter->period, $filter->storeIds, $filter->currency, $prevNow);
            $cur = $this->sales->totals($filter);
            $old = $this->sales->totals($prev);
            $current = $cur['aov'];
            $previous = $old['aov'];
            $warnings = array_merge($warnings, $cur['warnings'], $old['warnings']);
        } else {
            $current = array_sum(array_column($series['current'], 'v'));
            $previous = array_sum(array_column($series['previous'], 'v'));
        }
        return [
            'currency' => $filter->currency,
            'metric' => $metric,
            'bucket' => $this->periods->span($filter)['bucket'],
            'current' => $series['current'],
            'previous' => $series['previous'],
            'totals' => [
                'current' => (float)$current,
                'previous' => (float)$previous,
                'delta_pct' => $previous > 0 ? ($current - $previous) / $previous * 100 : null,
            ],
            'warnings' => array_values(array_unique($warnings)),
        ];
    }
}
