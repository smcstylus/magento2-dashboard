<?php
/**
 * SMCstylus_Dashboard – Shared plumbing of the cards that carry the old Magento dashboard.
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

abstract class AbstractCard implements CardInterface
{
    /** @var ResourceConnection */
    protected ResourceConnection $resource;
    /** @var PeriodResolver */
    protected PeriodResolver $periods;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     */
    public function __construct(ResourceConnection $resource, PeriodResolver $periods)
    {
        $this->resource = $resource;
        $this->periods = $periods;
    }

    public function aclResource(): string
    {
        return 'SMCstylus_Dashboard::card_' . $this->code();
    }

    public function cacheable(): bool
    {
        return true;
    }

    /**
     * The period as UTC bounds [from, to) for created_at comparisons.
     *
     * @return array{0: string, 1: string}
     */
    protected function bounds(Filter $filter): array
    {
        $span = $this->periods->span($filter);
        $utc = new \DateTimeZone('UTC');
        return [$span['start']->setTimezone($utc)->format('Y-m-d H:i:s'), $span['end']->setTimezone($utc)->format('Y-m-d H:i:s')];
    }

    /**
     * Local (filter clock) day of a UTC created_at, the day whose rate applies.
     */
    protected function localDay(string $utcTime, Filter $filter): string
    {
        return (new \DateTimeImmutable($utcTime, new \DateTimeZone('UTC')))->setTimezone($filter->now->getTimezone())->format('Y-m-d');
    }

    /**
     * " AND <column> IN (...)" for the filter's stores, empty when all.
     */
    protected function storeSql(Filter $filter, string $column): string
    {
        return $filter->storeIds ? " AND $column IN (" . implode(',', array_map('intval', $filter->storeIds)) . ')' : '';
    }

    /**
     * ISO 8601 UTC of a UTC datetime string.
     */
    protected function isoUtc(string $utcTime): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', (int)strtotime($utcTime . ' UTC'));
    }

    /**
     * Join column of an EAV value table: row_id on Adobe Commerce (staging), entity_id on Open Source.
     */
    protected function linkColumn(string $entityTable): string
    {
        return $this->resource->getConnection()->tableColumnExists($this->table($entityTable), 'row_id') ? 'row_id' : 'entity_id';
    }

    /**
     * " AND <alias> is the current staged version" on Adobe Commerce (row_id tables), empty on Open Source.
     */
    protected function currentVersion(string $alias, string $link): string
    {
        return $link === 'row_id' ? " AND $alias.created_in <= UNIX_TIMESTAMP() AND $alias.updated_in > UNIX_TIMESTAMP()" : '';
    }

    protected function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }

    /**
     * @param string $tab
     * @param string[] $allowed first = default
     */
    protected function tab(array $params, array $allowed): string
    {
        $tab = (string)($params['tab'] ?? '');
        return in_array($tab, $allowed, true) ? $tab : $allowed[0];
    }
}
