<?php
/**
 * SMCstylus_Dashboard – Audience: new vs returning customers, newsletter subscribers and top cities.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use SMCstylus\Dashboard\Model\Query\Filter;

class Audience extends AbstractMoneyCard
{
    private const LIMIT = 20;

    public function code(): string
    {
        return 'audience';
    }

    public function data(Filter $filter, array $params): array
    {
        $tab = $this->tab($params, ['returning', 'newsletter', 'cities']);
        return ['tab' => $tab] + match ($tab) {
            'newsletter' => $this->newsletter($filter),
            'cities' => $this->cities($filter),
            default => $this->returning($filter),
        };
    }

    /**
     * Registered customers with a non-canceled order in the period: "returning" had a non-canceled order (in any store)
     * before the period start, "new" did not. Guest orders (no customer) are counted apart.
     *
     * @return array<string, mixed>
     */
    private function returning(Filter $filter): array
    {
        [$from, $to] = $this->bounds($filter);
        $order = $this->table('sales_order');
        $db = $this->resource->getConnection();
        // one derived table of every customer's first non-canceled order (any store) instead of a subquery per order
        $first = "LEFT JOIN (SELECT customer_id, MIN(created_at) first_at FROM $order WHERE customer_id IS NOT NULL AND state <> 'canceled' AND created_at < "
            . $db->quote($to) . ' GROUP BY customer_id) f ON f.customer_id = o.customer_id';
        $group = "IF(o.customer_id IS NULL, 'guests', IF(f.first_at < " . $db->quote($from) . ", 'returning', 'new'))";
        $where = "WHERE o.state <> 'canceled' AND o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ?" . $this->storeSql($filter, 'o.store_id');
        // grouped in SQL by class, UTC day (it only picks the rate) and currency: one conversion per group
        $rows = $db->fetchAll(
            "SELECT $group grp, DATE(o.created_at) day, o.base_currency_code currency, COUNT(*) n,
                SUM(COALESCE(o.base_grand_total, 0) - COALESCE(o.base_total_refunded, 0)) net
             FROM $order o $first $where GROUP BY grp, DATE(o.created_at), o.base_currency_code",
            [$from, $to]
        );
        $out = ['new' => ['customers' => 0, 'orders' => 0, 'sales' => 0.0], 'returning' => ['customers' => 0, 'orders' => 0, 'sales' => 0.0],
            'guests' => ['orders' => 0, 'sales' => 0.0]];
        $warnings = [];
        foreach ($rows as $o) {
            $out[$o['grp']]['orders'] += (int)$o['n'];
            $out[$o['grp']]['sales'] += $this->convertDay((string)$o['day'], (string)$o['currency'], (float)$o['net'], $filter, $warnings);
        }
        // distinct customers cannot be summed over the day groups
        foreach ($db->fetchPairs("SELECT $group grp, COUNT(DISTINCT o.customer_id) c FROM $order o $first $where AND o.customer_id IS NOT NULL GROUP BY grp", [$from, $to]) as $grp => $c) {
            $out[$grp]['customers'] = (int)$c;
        }
        return ['currency' => $filter->currency] + $out + ['warnings' => array_values(array_unique($warnings))];
    }

    /**
     * Subscribers per status (1 subscribed, 3 unsubscribed); the dates are the last status change, so a re-subscription counts as new.
     * Without the change_status_at column the new ones are estimated by subscriber id (ids after the last subscriber who is a
     * customer registered before the period) and the unsubscribed count is null.
     *
     * @return array<string, mixed>
     */
    private function newsletter(Filter $filter): array
    {
        $db = $this->resource->getConnection();
        $t = $this->table('newsletter_subscriber');
        $store = $this->storeSql($filter, 'store_id');
        [$from, $to] = $this->bounds($filter);
        $total = (int)$db->fetchOne("SELECT COUNT(*) FROM $t WHERE subscriber_status = 1$store");
        if ($db->tableColumnExists($t, 'change_status_at')) {
            $in = "change_status_at >= ? AND change_status_at < ?$store";
            return [
                'subscribed_total' => $total,
                'new_in_period' => (int)$db->fetchOne("SELECT COUNT(*) FROM $t WHERE subscriber_status = 1 AND $in", [$from, $to]),
                'unsubscribed_in_period' => (int)$db->fetchOne("SELECT COUNT(*) FROM $t WHERE subscriber_status = 3 AND $in", [$from, $to]),
            ];
        }
        $last = (int)$db->fetchOne(
            "SELECT MAX(s.subscriber_id) FROM $t s JOIN " . $this->table('customer_entity') . ' c ON c.entity_id = s.customer_id WHERE c.created_at < ?',
            [$from]
        );
        return [
            'subscribed_total' => $total,
            'new_in_period' => (int)$db->fetchOne("SELECT COUNT(*) FROM $t WHERE subscriber_status = 1 AND subscriber_id > ?$store", [$last]),
            'unsubscribed_in_period' => null,
            'note' => 'approx_by_subscriber_id',
        ];
    }

    /**
     * Destination city of non-canceled orders: the shipping address city, the billing one when the shipping city is empty
     * (virtual orders); grouped case-insensitively per country, shown in the most common spelling.
     *
     * @return array<string, mixed>
     */
    private function cities(Filter $filter): array
    {
        [$from, $to] = $this->bounds($filter);
        $addr = $this->table('sales_order_address');
        // grouped in SQL by exact spelling + country + UTC day + currency (the day only picks the rate); BINARY keeps spellings that
        // differ in case apart, so the most common spelling can still be told
        $rows = $this->resource->getConnection()->fetchAll(
            "SELECT CAST(IF(NULLIF(TRIM(s.city), '') IS NOT NULL, TRIM(s.city), NULLIF(TRIM(b.city), '')) AS BINARY) c_city,
                IF(NULLIF(TRIM(s.city), '') IS NOT NULL, s.country_id, b.country_id) c_iso,
                DATE(o.created_at) day, o.base_currency_code currency, COUNT(*) n,
                SUM(COALESCE(o.base_grand_total, 0) - COALESCE(o.base_total_refunded, 0)) net
             FROM " . $this->table('sales_order') . " o
             LEFT JOIN $addr s ON s.parent_id = o.entity_id AND s.address_type = 'shipping'
             LEFT JOIN $addr b ON b.parent_id = o.entity_id AND b.address_type = 'billing'
             WHERE o.state <> 'canceled' AND o.store_id IS NOT NULL AND o.created_at >= ? AND o.created_at < ?" . $this->storeSql($filter, 'o.store_id')
            . ' GROUP BY c_city, c_iso, DATE(o.created_at), o.base_currency_code',
            [$from, $to]
        );
        $by = [];
        $warnings = [];
        foreach ($rows as $o) {
            if ($o['c_city'] === null) {
                continue;
            }
            $city = (string)$o['c_city'];
            $iso = strtoupper(trim((string)$o['c_iso']));
            $key = mb_strtolower((string)preg_replace('/\s+/u', ' ', $city)) . '|' . $iso;
            $by[$key] ??= ['spellings' => [], 'iso2' => $iso, 'orders' => 0, 'sales' => 0.0];
            $by[$key]['spellings'][$city] = ($by[$key]['spellings'][$city] ?? 0) + (int)$o['n'];
            $by[$key]['orders'] += (int)$o['n'];
            $by[$key]['sales'] += $this->convertDay((string)$o['day'], (string)$o['currency'], (float)$o['net'], $filter, $warnings);
        }
        $list = [];
        foreach ($by as $r) {
            $s = $r['spellings'];
            uksort($s, static fn($a, $b) => [$s[$b], $a] <=> [$s[$a], $b]);
            $list[] = ['city' => (string)array_key_first($s), 'iso2' => $r['iso2'], 'orders' => $r['orders'], 'sales' => $r['sales']];
        }
        usort($list, static fn(array $a, array $b) => [$b['orders'], $b['sales'], $a['city']] <=> [$a['orders'], $a['sales'], $b['city']]);
        return ['currency' => $filter->currency, 'rows' => array_slice($list, 0, self::LIMIT), 'warnings' => array_values(array_unique($warnings))];
    }
}
