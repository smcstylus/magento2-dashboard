<?php
/**
 * SMCstylus_Dashboard – Query filter.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Query;

use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Rate\RateRepository;

final class Filter
{
    public const PERIODS = ['24h', '7d', '1m', '90d', '180d', '1y', '2y'];
    public const DEFAULT_PERIOD = '1m';

    /** @var string */
    public readonly string $period;
    /** @var int[] empty = no store filter */
    public readonly array $storeIds;
    /** @var string */
    public readonly string $currency;
    /** @var \DateTimeImmutable */
    public readonly \DateTimeImmutable $now;

    /**
     * @param string $period
     * @param int[] $storeIds
     * @param string $currency
     * @param \DateTimeImmutable $now
     */
    public function __construct(string $period, array $storeIds, string $currency, \DateTimeImmutable $now)
    {
        $this->period = $period;
        $this->storeIds = array_values(array_map('intval', $storeIds));
        $this->currency = $currency;
        $this->now = $now;
    }

    /**
     * Params win over prefs; an invalid value (for stores: a list with no active store id) falls back to the next
     * source, then to the default (stores: none = all).
     * Needs the scope and rates to validate stores and currency (a static method has no other way to reach them).
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $prefs
     */
    public static function fromRequest(
        array $params,
        array $prefs,
        Config $cfg,
        StoreScope $scope,
        RateRepository $rates,
        ?\DateTimeImmutable $now = null
    ): self {
        $now = $now ?? new \DateTimeImmutable('now', $scope->timezone());
        $sources = [$params, $prefs];

        $period = self::DEFAULT_PERIOD;
        foreach ($sources as $source) {
            if (in_array($source['period'] ?? null, self::PERIODS, true)) {
                $period = $source['period'];
                break;
            }
        }

        $active = array_column($scope->stores(), 'id');
        $ids = [];
        foreach ($sources as $source) {
            if (!isset($source['stores']) || $source['stores'] === '' || $source['stores'] === []) {
                continue;
            }
            $raw = is_array($source['stores']) ? $source['stores'] : explode(',', (string)$source['stores']);
            $ids = array_values(array_unique(array_filter(
                array_map('intval', $raw),
                static fn(int $id) => in_array($id, $active, true)
            )));
            if ($ids !== []) {
                break;
            }
        }

        $currency = $cfg->getDefaultCurrency();
        $known = $scope->currencies();
        $today = $now->format('Y-m-d');
        foreach ($sources as $source) {
            $code = strtoupper(trim((string)($source['currency'] ?? '')));
            if (preg_match('/^[A-Z]{3}$/', $code)
                && (in_array($code, $known, true) || $rates->rate('EUR', $code, $today) !== null)
            ) {
                $currency = $code;
                break;
            }
        }
        return new self($period, $ids, $currency, $now);
    }
}
