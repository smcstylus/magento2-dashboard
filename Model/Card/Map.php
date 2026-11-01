<?php
/**
 * SMCstylus_Dashboard – Orders and net sales per destination country, with label points for the map.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use SMCstylus\Dashboard\Model\Config;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Locale\ListsInterface;
use SMCstylus\Dashboard\Model\Geo\Countries;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Rate\Converter;

class Map extends AbstractMoneyCard
{
    private const PAD = 5.0;
    /** Map regions offered in the settings; "orders" fits the countries that have orders. */
    public const REGIONS = [
        'world' => ['min_lon' => -170.0, 'min_lat' => -56.0, 'max_lon' => 180.0, 'max_lat' => 75.0],
        'europe' => ['min_lon' => -25.0, 'min_lat' => 34.0, 'max_lon' => 45.0, 'max_lat' => 71.0],
        'asia' => ['min_lon' => 25.0, 'min_lat' => -11.0, 'max_lon' => 150.0, 'max_lat' => 60.0],
        'africa' => ['min_lon' => -20.0, 'min_lat' => -36.0, 'max_lon' => 55.0, 'max_lat' => 38.0],
        'north_america' => ['min_lon' => -170.0, 'min_lat' => 7.0, 'max_lon' => -50.0, 'max_lat' => 72.0],
        'south_america' => ['min_lon' => -93.0, 'min_lat' => -56.0, 'max_lon' => -32.0, 'max_lat' => 14.0],
        'oceania' => ['min_lon' => 110.0, 'min_lat' => -48.0, 'max_lon' => 180.0, 'max_lat' => 0.0],
    ];

    /** @var Countries */
    private Countries $countries;
    /** @var ListsInterface */
    private ListsInterface $lists;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Converter $converter
     * @param Countries $countries
     * @param ListsInterface $lists
     */
    /** @var Config */
    private Config $config;

    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        Converter $converter,
        Countries $countries,
        ListsInterface $lists,
        Config $config
    ) {
        parent::__construct($resource, $periods, $converter);
        $this->countries = $countries;
        $this->lists = $lists;
        $this->config = $config;
    }

    public function code(): string
    {
        return 'map';
    }

    public function data(Filter $filter, array $params): array
    {
        [$from, $to] = $this->bounds($filter);
        $orders = $this->resource->getConnection()->fetchAll(
            // grouped in SQL by country, UTC day and currency (the day only picks the rate): one conversion per group
            "SELECT DATE(o.created_at) day, o.base_currency_code currency, COUNT(*) n,
                SUM(COALESCE(o.base_grand_total, 0) - COALESCE(o.base_total_refunded, 0)) net,
                COALESCE(NULLIF(s.country_id, ''), NULLIF(b.country_id, ''), '??') iso
             FROM " . $this->table('sales_order') . ' o
             LEFT JOIN ' . $this->table('sales_order_address') . " s ON s.parent_id = o.entity_id AND s.address_type = 'shipping'
             LEFT JOIN " . $this->table('sales_order_address') . " b ON b.parent_id = o.entity_id AND b.address_type = 'billing'
             WHERE o.state <> 'canceled' AND o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ?" . $this->storeSql($filter, 'o.store_id')
            . ' GROUP BY iso, DATE(o.created_at), o.base_currency_code',
            [$from, $to]
        );
        $by = [];
        $warnings = [];
        foreach ($orders as $o) {
            $iso = strtoupper((string)$o['iso']);
            $by[$iso]['orders'] = ($by[$iso]['orders'] ?? 0) + (int)$o['n'];
            $by[$iso]['sales'] = ($by[$iso]['sales'] ?? 0.0) + $this->convertDay((string)$o['day'], (string)$o['currency'], (float)$o['net'], $filter, $warnings);
        }
        $unknown = $by['??'] ?? ['orders' => 0, 'sales' => 0.0];
        unset($by['??']);
        uasort($by, static fn(array $a, array $b) => $b['orders'] <=> $a['orders']);

        $countries = [];
        $box = null;
        foreach ($by as $iso => $v) {
            $geo = $this->countries->get((string)$iso);
            $name = (string)$this->lists->getCountryTranslation((string)$iso);
            $countries[] = [
                'iso2' => (string)$iso,
                'name' => $name !== '' ? $name : ($geo['name'] ?? (string)$iso),
                'orders' => $v['orders'],
                'sales' => $v['sales'],
                'lon' => $geo['lon'] ?? null,
                'lat' => $geo['lat'] ?? null,
            ];
            if ($geo !== null) {
                $box = $box === null
                    ? ['min_lon' => $geo['lon'], 'min_lat' => $geo['lat'], 'max_lon' => $geo['lon'], 'max_lat' => $geo['lat']]
                    : [
                        'min_lon' => min($box['min_lon'], $geo['lon']), 'min_lat' => min($box['min_lat'], $geo['lat']),
                        'max_lon' => max($box['max_lon'], $geo['lon']), 'max_lat' => max($box['max_lat'], $geo['lat']),
                    ];
            }
        }
        $region = $this->config->getMapRegion();
        $viewport = $region !== 'orders' || $box === null ? (self::REGIONS[$region] ?? self::REGIONS['world']) : [
            'min_lon' => max(-180.0, $box['min_lon'] - self::PAD), 'min_lat' => max(-90.0, $box['min_lat'] - self::PAD),
            'max_lon' => min(180.0, $box['max_lon'] + self::PAD), 'max_lat' => min(90.0, $box['max_lat'] + self::PAD),
        ];
        return [
            'currency' => $filter->currency,
            'countries' => $countries,
            'unknown' => $unknown,
            'viewport' => $viewport,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }
}
