<?php
/**
 * SMCstylus_Dashboard – New customers of the period and the top customers by net sales.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use SMCstylus\Dashboard\Model\Query\Filter;

class Customers extends AbstractMoneyCard
{
    private const LIMIT = 20;

    public function code(): string
    {
        return 'customers';
    }

    public function data(Filter $filter, array $params): array
    {
        $tab = $this->tab($params, ['new', 'top']);
        $db = $this->resource->getConnection();
        [$from, $to] = $this->bounds($filter);
        $total = null;
        if ($tab === 'new') {
            $where = 'created_at >= ? AND created_at < ?' . $this->storeSql($filter, 'store_id');
            $total = (int)$db->fetchOne('SELECT COUNT(*) FROM ' . $this->table('customer_entity') . " WHERE $where", [$from, $to]);
            $people = $db->fetchAll(
                'SELECT entity_id, firstname, lastname, created_at FROM ' . $this->table('customer_entity')
                . " WHERE $where ORDER BY created_at DESC, entity_id DESC LIMIT " . self::LIMIT,
                [$from, $to]
            );
            $ids = array_map('intval', array_column($people, 'entity_id'));
        } else {
            $people = null;
            $ids = null;
        }
        // registered customers' non-canceled orders in the period, net of refunds like the sales figures
        // grouped in SQL by customer, UTC day and currency (the day only picks the rate): bounded by customers x days
        $orders = $db->fetchAll(
            'SELECT customer_id, DATE(created_at) day, base_currency_code currency, COUNT(*) n,
                SUM(COALESCE(base_grand_total, 0) - COALESCE(base_total_refunded, 0)) net
             FROM ' . $this->table('sales_order') . " WHERE customer_id IS NOT NULL AND store_id IS NOT NULL AND state <> 'canceled'
                AND created_at >= ? AND created_at < ?" . $this->storeSql($filter, 'store_id')
            . ($ids !== null ? ($ids ? ' AND customer_id IN (' . implode(',', $ids) . ')' : ' AND 0') : '')
            . ' GROUP BY customer_id, DATE(created_at), base_currency_code',
            [$from, $to]
        );
        $sum = [];
        $warnings = [];
        foreach ($orders as $order) {
            $id = (int)$order['customer_id'];
            $value = $this->convertDay((string)$order['day'], (string)$order['currency'], (float)$order['net'], $filter, $warnings);
            $sum[$id] = ['orders' => ($sum[$id]['orders'] ?? 0) + (int)$order['n'], 'total' => ($sum[$id]['total'] ?? 0.0) + $value];
        }
        if ($people === null) {
            uasort($sum, static fn(array $a, array $b) => $b['total'] <=> $a['total']);
            $sum = array_slice($sum, 0, self::LIMIT, true);
            $in = $sum ? implode(',', array_keys($sum)) : '0';
            $people = $db->fetchAll('SELECT entity_id, firstname, lastname, created_at FROM ' . $this->table('customer_entity')
                . " WHERE entity_id IN ($in)");
            $order = array_flip(array_keys($sum));
            usort($people, static fn(array $a, array $b) => $order[(int)$a['entity_id']] <=> $order[(int)$b['entity_id']]);
        }
        $rows = [];
        foreach ($people as $p) {
            $id = (int)$p['entity_id'];
            $n = $sum[$id]['orders'] ?? 0;
            $t = $sum[$id]['total'] ?? 0.0;
            $rows[] = ['id' => $id, 'name' => trim($p['firstname'] . ' ' . $p['lastname']),
                'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int)strtotime($p['created_at'] . ' UTC')),
                'orders' => $n, 'total' => $t, 'aov' => $n > 0 ? $t / $n : 0.0];
        }
        $out = ['currency' => $filter->currency, 'tab' => $tab, 'rows' => $rows, 'warnings' => array_values(array_unique($warnings))];
        return $total === null ? $out : $out + ['total' => $total];
    }
}
