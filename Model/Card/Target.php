<?php
/**
 * SMCstylus_Dashboard – Month-to-date net sales against the monthly target, with an end-of-month forecast.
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
        $monthly = $this->config->getMonthlyTarget($websiteId);
        if ($monthly === null) {
            return ['empty' => 'no_target'];
        }
        $now = $filter->now;
        $today = $now->format('Y-m-d');
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT day, currency, SUM(grand_total - refunded) amount FROM ' . $this->table('smcstylus_dashboard_daily')
            . ' WHERE day >= ? AND day <= ?' . $this->storeSql($filter, 'store_id') . ' GROUP BY day, currency',
            [$now->format('Y-m-01'), $today]
        );
        $sum = $this->converter->sum(array_map(
            static fn(array $r) => ['day' => (string)$r['day'], 'currency' => (string)$r['currency'], 'amount' => (float)$r['amount']],
            $rows
        ), $filter->currency);
        // the target is in the default display currency, converted at today's rate
        $conv = $this->converter->sum([[
            'day' => $today, 'currency' => $this->config->getDefaultCurrency(), 'amount' => $monthly,
        ]], $filter->currency);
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
}
