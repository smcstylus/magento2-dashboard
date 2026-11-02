<?php
/**
 * SMCstylus_Dashboard – Net sales against the targets: the month so far with an end-of-month forecast, and the year month by month.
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
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Query\StoreScope;
use SMCstylus\Dashboard\Model\Rate\Converter;

class Target extends AbstractCard
{
    /** @var Config */
    private Config $config;
    /** @var StoreScope */
    private StoreScope $scope;
    /** @var Converter */
    private Converter $converter;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Config $config
     * @param StoreScope $scope
     * @param Converter $converter
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        Config $config,
        StoreScope $scope,
        Converter $converter
    ) {
        parent::__construct($resource, $periods);
        $this->config = $config;
        $this->scope = $scope;
        $this->converter = $converter;
    }

    public function code(): string
    {
        return 'target';
    }

    public function data(Filter $filter, array $params): array
    {
        $websiteId = null;
        if ($filter->storeIds) {
            foreach ($this->scope->stores() as $store) {
                if ($store['id'] === $filter->storeIds[0]) {
                    $websiteId = $store['website_id'];
                    break;
                }
            }
        }
        $tab = $this->tab($params, ['monthly', 'annual']);
        return ['tab' => $tab] + ($tab === 'annual' ? $this->annual($filter, $websiteId) : $this->monthly($filter, $websiteId));
    }

    /**
     * @return array<string, mixed>
     */
    private function monthly(Filter $filter, ?int $websiteId): array
    {
        $now = $filter->now;
        $monthly = $this->config->getMonthlyTarget($websiteId, $now->format('Y-m'));
        if ($monthly === null) {
            return ['empty' => 'no_target'];
        }
        $today = $now->format('Y-m-d');
        $sum = $this->sales($filter, $now->format('Y-m-01'), $today);
        $conv = $this->target($monthly, $today, $filter);
        $target = $conv['warnings'] ? null : $conv['total'];
        $elapsed = (int)$now->format('j');
        $inMonth = (int)$now->format('t');
        return [
            'currency' => $filter->currency,
            'month' => $now->format('Y-m'),
            'mtd' => $sum['total'],
            'target' => $target,
            'pct' => $target ? $sum['total'] / $target * 100 : null,
            'forecast' => $sum['total'] / $elapsed * $inMonth,
            'days_elapsed' => $elapsed,
            'days_in_month' => $inMonth,
            'warnings' => array_values(array_unique(array_merge($sum['warnings'], $conv['warnings']))),
        ];
    }

    /**
     * The current year month by month: target, net sales and, for the running month, the forecast.
     *
     * @return array<string, mixed>
     */
    private function annual(Filter $filter, ?int $websiteId): array
    {
        $now = $filter->now;
        $year = (int)$now->format('Y');
        $current = (int)$now->format('n');
        $today = $now->format('Y-m-d');
        $months = [];
        $warnings = [];
        $totalTarget = 0.0;
        $totalSales = 0.0;
        $any = false;
        for ($m = 1; $m <= 12; $m++) {
            $ym = sprintf('%04d-%02d', $year, $m);
            $amount = $this->config->getMonthlyTarget($websiteId, $ym);
            $target = null;
            if ($amount !== null) {
                $conv = $this->target($amount, $today, $filter);
                $warnings = array_merge($warnings, $conv['warnings']);
                $target = $conv['warnings'] ? null : $conv['total'];
            }
            $sales = null;
            $forecast = null;
            if ($m <= $current) {
                $last = $m === $current ? $today : (new \DateTimeImmutable($ym . '-01'))->format('Y-m-t');
                $sum = $this->sales($filter, $ym . '-01', $last);
                $warnings = array_merge($warnings, $sum['warnings']);
                $sales = $sum['total'];
                $totalSales += $sales;
                if ($m === $current) {
                    $forecast = $sales / (int)$now->format('j') * (int)$now->format('t');
                }
            }
            if ($target !== null) {
                $any = true;
                $totalTarget += $target;
            }
            $months[] = [
                'month' => $ym,
                'target' => $target,
                'sales' => $sales,
                'pct' => $target && $sales !== null ? $sales / $target * 100 : null,
                'forecast' => $forecast,
            ];
        }
        if (!$any) {
            return ['empty' => 'no_target'];
        }
        return [
            'currency' => $filter->currency,
            'year' => $year,
            'target' => $totalTarget,
            'sales' => $totalSales,
            'pct' => $totalTarget > 0 ? $totalSales / $totalTarget * 100 : null,
            'months' => $months,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * Net sales (grand total minus refunded) between two days, both included, in the display currency.
     *
     * @return array{total: float, warnings: string[]}
     */
    private function sales(Filter $filter, string $from, string $to): array
    {
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT day, currency, SUM(grand_total - refunded) amount FROM ' . $this->table('smcstylus_dashboard_daily')
            . ' WHERE day >= ? AND day <= ?' . $this->storeSql($filter, 'store_id') . ' GROUP BY day, currency',
            [$from, $to]
        );
        return $this->converter->sum(array_map(
            static fn(array $r) => ['day' => (string)$r['day'], 'currency' => (string)$r['currency'], 'amount' => (float)$r['amount']],
            $rows
        ), $filter->currency);
    }

    /**
     * A target is in the default display currency, converted at today's rate.
     *
     * @return array{total: float, warnings: string[]}
     */
    private function target(float $amount, string $today, Filter $filter): array
    {
        return $this->converter->sum([['day' => $today, 'currency' => $this->config->getDefaultCurrency(), 'amount' => $amount]], $filter->currency);
    }
}
