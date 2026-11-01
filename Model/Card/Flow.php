<?php
/**
 * SMCstylus_Dashboard – Order flow: current orders per status with age and stuck counts, lead times and the slowest stage.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\ResourceConnection;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;

class Flow extends AbstractCard
{
    private const LEAD_DAYS = 30;
    private const DWELL_DAYS = 90;

    /** @var Config */
    private Config $config;
    /** @var UrlInterface */
    private UrlInterface $url;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Config $config
     * @param UrlInterface $url
     */
    public function __construct(ResourceConnection $resource, PeriodResolver $periods, Config $config, UrlInterface $url)
    {
        parent::__construct($resource, $periods);
        $this->config = $config;
        $this->url = $url;
    }

    public function code(): string
    {
        return 'flow';
    }

    public function data(Filter $filter, array $params): array
    {
        $db = $this->resource->getConnection();
        $utc = new \DateTimeZone('UTC');
        $at = static fn(\DateTimeImmutable $t): string => $t->setTimezone($utc)->format('Y-m-d H:i:s');
        $codes = $this->config->getFlowStatuses();
        $labels = $db->fetchPairs('SELECT status, label FROM ' . $this->table('sales_order_status'));
        // the order grid cannot be pre-filtered by URL reliably: every status links to the grid
        $link = $this->url->getUrl('sales/order/index');
        $statuses = [];
        foreach ($codes as $code) {
            $after = $this->config->getStuckDays($code);
            // time in the current status: since the last history row with that status, else since the order was placed
            $row = $db->fetchRow(
                'SELECT COUNT(*) n, MIN(t.entered) oldest, SUM(t.entered < ?) stuck FROM (
                    SELECT COALESCE((SELECT MAX(h.created_at) FROM ' . $this->table('sales_order_status_history')
                . ' h WHERE h.parent_id = o.entity_id AND h.status = o.status), o.created_at) entered FROM ' . $this->table('sales_order')
                . ' o WHERE o.status = ? AND o.store_id IS NOT NULL' . $this->storeSql($filter, 'o.store_id') . ') t',
                [$at($filter->now->modify("-$after days")), $code]
            );
            $count = (int)$row['n'];
            $statuses[] = [
                'code' => $code,
                'label' => (string)($labels[$code] ?? $code),
                'count' => $count,
                'oldest_days' => $count ? round(max(0.0, ($filter->now->getTimestamp() - (new \DateTimeImmutable((string)$row['oldest'], $utc))->getTimestamp()) / 86400), 1) : null,
                'stuck' => (int)$row['stuck'],
                'stuck_after_days' => $after,
                'url' => $link,
            ];
        }

        $from = $at($filter->now->modify('-' . self::LEAD_DAYS . ' days'));
        $to = $at($filter->now);
        $base = "o.state <> 'canceled' AND o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ?" . $this->storeSql($filter, 'o.store_id');
        $ship = $db->fetchOne(
            'SELECT AVG(TIMESTAMPDIFF(SECOND, o.created_at, s.first_at)) / 86400 FROM ' . $this->table('sales_order') . ' o JOIN
             (SELECT order_id, MIN(created_at) first_at FROM ' . $this->table('sales_shipment') . ' GROUP BY order_id) s ON s.order_id = o.entity_id
             WHERE ' . $base,
            [$from, $to]
        );
        $delivered = $this->config->getDeliveredStatus();
        $deliv = null;
        if ($delivered !== null) {
            $deliv = $db->fetchOne(
                'SELECT AVG(TIMESTAMPDIFF(SECOND, o.created_at, h.first_at)) / 86400 FROM ' . $this->table('sales_order') . ' o JOIN
                 (SELECT parent_id, MIN(created_at) first_at FROM ' . $this->table('sales_order_status_history')
                . ' WHERE status = ? GROUP BY parent_id) h ON h.parent_id = o.entity_id WHERE ' . $base,
                [$delivered, $from, $to]
            );
        }
        return [
            'statuses' => $statuses,
            'lead_time' => [
                'to_shipment_days' => $ship === null || $ship === false ? null : round((float)$ship, 2),
                'to_delivered_days' => $deliv === null || $deliv === false ? null : round((float)$deliv, 2),
                'delivered_status' => $delivered,
            ],
            'slowest' => $this->slowest($filter, $codes, $at($filter->now->modify('-' . self::DWELL_DAYS . ' days'))),
        ];
    }

    /**
     * Highest average dwell time over status changes recorded since $since: time from a row with status X to the next
     * change of status on the same order. The still-open last stage of an order has no end and is not counted.
     *
     * @param string[] $codes
     * @return array{status: string, days: float}|null
     */
    private function slowest(Filter $filter, array $codes, string $since): ?array
    {
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT h.parent_id, h.status, h.created_at FROM ' . $this->table('sales_order_status_history') . ' h JOIN '
            . $this->table('sales_order') . ' o ON o.entity_id = h.parent_id
             WHERE h.status IS NOT NULL AND h.created_at >= ? AND o.store_id IS NOT NULL' . $this->storeSql($filter, 'o.store_id')
            . ' ORDER BY h.parent_id, h.created_at, h.entity_id',
            [$since]
        );
        $sum = [];
        $n = [];
        $open = null;
        foreach ($rows as $row) {
            $id = (int)$row['parent_id'];
            $ts = (int)strtotime($row['created_at'] . ' UTC');
            if ($open !== null && $open['id'] === $id && $open['status'] === $row['status']) {
                continue;
            }
            if ($open !== null && $open['id'] === $id && in_array($open['status'], $codes, true)) {
                $sum[$open['status']] = ($sum[$open['status']] ?? 0) + ($ts - $open['ts']);
                $n[$open['status']] = ($n[$open['status']] ?? 0) + 1;
            }
            $open = ['id' => $id, 'status' => $row['status'], 'ts' => $ts];
        }
        $best = null;
        foreach ($sum as $status => $seconds) {
            $avg = $seconds / $n[$status] / 86400;
            if ($best === null || $avg > $best['days']) {
                $best = ['status' => (string)$status, 'days' => round($avg, 2)];
            }
        }
        return $best;
    }
}
