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
        $tab = $this->tab($params, ['monthly', 'annual', 'stores']);
        if ($tab === 'stores') {
            return ['tab' => $tab] + $this->byStore($filter);
        }
        if ($tab === 'annual') {
            return ['tab' => $tab] + $this->annual($filter, $websiteId);
        }
        $out = $this->monthly($filter, $websiteId);
        if (empty($out['empty'])) {
            // 1.15.0: the chart beside the ring, the year month by month in the ring's scope (one query; only on this tab,
            // the By store rows carry their own months)
            $year = (int)$filter->now->format('Y');
            $targets = [];
            for ($m = 1; $m <= 12; $m++) {
                $targets[$m] = $this->config->getMonthlyTarget($websiteId, sprintf('%04d-%02d', $year, $m));
            }
            $warnings = $out['warnings'];
            $out['months'] = $this->months($filter, $year, null, $targets, $warnings);
            $out['warnings'] = array_values(array_unique($warnings));
        }
        return ['tab' => $tab] + $out;
    }

    /**
     * The month so far against its target: the dashboard's store filter and website target, or, with $storeId, one store view
     * of the By store tab (0 = the whole shop with the default-scope target).
     *
     * @return array<string, mixed>
     */
    public function monthly(Filter $filter, ?int $websiteId, ?int $storeId = null): array
    {
        $now = $filter->now;
        $monthly = $storeId === null
            ? $this->config->getMonthlyTarget($websiteId, $now->format('Y-m'))
            : $this->config->getMonthlyTarget(null, $now->format('Y-m'), $storeId ?: null);
        if ($monthly === null) {
            return ['empty' => 'no_target'];
        }
        $today = $now->format('Y-m-d');
        $sum = $this->sales($filter, $now->format('Y-m-01'), $today, $storeId);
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
     * The whole shop (store id 0, default-scope targets) and every active store view with its own target (store view, else
     * website, else default scope): this month and this year.
     * The store filter of the dashboard does not apply; the settings choose the stores offered (Stores in the By Store Tab).
     *
     * @return array<string, mixed>
     */
    private function byStore(Filter $filter): array
    {
        $now = $filter->now;
        $year = (int)$now->format('Y');
        $today = $now->format('Y-m-d');
        $rows = [];
        $warnings = [];
        $any = false;
        // the whole shop first (store id 0, the default-scope targets), then every store view
        $all = [['id' => 0, 'code' => 'all', 'name' => '']];
        $chosen = $this->config->getTargetStores();
        foreach (array_merge($all, $this->scope->stores()) as $store) {
            $id = (int)$store['id'];
            if ($chosen && !in_array($id, $chosen, true)) {
                continue;
            }
            $sid = $id === 0 ? null : $id;
            $mTarget = $this->config->getMonthlyTarget(null, $now->format('Y-m'), $sid);
            $yTarget = null;
            $monthTargets = [];
            for ($m = 1; $m <= 12; $m++) {
                $t = $this->config->getMonthlyTarget(null, sprintf('%04d-%02d', $year, $m), $sid);
                $yTarget = $t === null ? $yTarget : ($yTarget ?? 0.0) + $t;
                $monthTargets[$m] = $t;
            }
            $month = $this->sales($filter, $now->format('Y-m-01'), $today, $id);
            $ytd = $this->sales($filter, $year . '-01-01', $today, $id);
            $warnings = array_merge($warnings, $month['warnings'], $ytd['warnings']);
            $mt = $mTarget === null ? null : $this->target($mTarget, $today, $filter);
            $yt = $yTarget === null ? null : $this->target($yTarget, $today, $filter);
            foreach ([$mt, $yt] as $c) {
                $warnings = array_merge($warnings, $c['warnings'] ?? []);
            }
            $mtv = $mt && !$mt['warnings'] ? $mt['total'] : null;
            $ytv = $yt && !$yt['warnings'] ? $yt['total'] : null;
            $any = $any || $mtv !== null || $ytv !== null;
            $rows[] = [
                'store_id' => $id,
                'code' => (string)$store['code'],
                'name' => (string)$store['name'],
                'month' => ['target' => $mtv, 'sales' => $month['total'], 'pct' => $mtv ? $month['total'] / $mtv * 100 : null,
                    'forecast' => $month['total'] / (int)$now->format('j') * (int)$now->format('t')],
                'year' => ['target' => $ytv, 'sales' => $ytd['total'], 'pct' => $ytv ? $ytd['total'] / $ytv * 100 : null],
                // 1.8.0: the store drawn like the Monthly tab
                'monthly' => $this->monthly($filter, null, $id),
                // 1.13.0: the year month by month (target set, sales reached) for the chart under the year line
                'months' => $this->months($filter, $year, $id, $monthTargets, $warnings),
            ];
        }
        return [
            'currency' => $filter->currency,
            'month' => $now->format('Y-m'),
            'year' => $year,
            'rows' => $rows,
            'any_target' => $any,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * Every month of the year: its target (null without one) and its net sales (null for the months still to come);
     * one store view ($storeId, 0 = every store) or, with null, the dashboard's store filter (the Monthly tab's scope).
     *
     * @param array<int, float|null> $targets target per month number, in the default display currency
     * @param string[] $warnings
     * @return array<int, array{month: string, target: float|null, sales: float|null}>
     */
    private function months(Filter $filter, int $year, ?int $storeId, array $targets, array &$warnings): array
    {
        $current = (int)$filter->now->format('Y') === $year ? (int)$filter->now->format('n') : 12;
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT day, currency, SUM(grand_total - refunded) amount FROM ' . $this->table('smcstylus_dashboard_daily')
            . ' WHERE day >= ? AND day <= ?' . ($storeId === null ? $this->storeSql($filter, 'store_id') : ($storeId === 0 ? '' : ' AND store_id = ' . $storeId))
            . ' GROUP BY day, currency',
            [$year . '-01-01', $filter->now->format('Y-m-d')]
        );
        $byMonth = [];
        foreach ($rows as $r) {
            $byMonth[(int)substr((string)$r['day'], 5, 2)][] = ['day' => (string)$r['day'], 'currency' => (string)$r['currency'], 'amount' => (float)$r['amount']];
        }
        $today = $filter->now->format('Y-m-d');
        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            $sales = null;
            if ($m <= $current) {
                $sum = $this->converter->sum($byMonth[$m] ?? [], $filter->currency);
                $warnings = array_merge($warnings, $sum['warnings']);
                $sales = $sum['total'];
            }
            $target = null;
            if ($targets[$m] !== null) {
                $conv = $this->target($targets[$m], $today, $filter);
                $warnings = array_merge($warnings, $conv['warnings']);
                $target = $conv['warnings'] ? null : $conv['total'];
            }
            $out[] = ['month' => sprintf('%04d-%02d', $year, $m), 'target' => $target, 'sales' => $sales];
        }
        return $out;
    }

    /**
     * Net sales (grand total minus refunded) between two days, both included, in the display currency;
     * one store view when $storeId is given (0 = every store), else the dashboard's store filter.
     *
     * @return array{total: float, warnings: string[]}
     */
    private function sales(Filter $filter, string $from, string $to, ?int $storeId = null): array
    {
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT day, currency, SUM(grand_total - refunded) amount FROM ' . $this->table('smcstylus_dashboard_daily')
            . ' WHERE day >= ? AND day <= ?' . ($storeId === null ? $this->storeSql($filter, 'store_id') : ($storeId === 0 ? '' : ' AND store_id = ' . $storeId))
            . ' GROUP BY day, currency',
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
