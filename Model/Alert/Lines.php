<?php
/**
 * SMCstylus_Dashboard – What the customer had in the cart (or ordered) for each alert (1.16.0).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Alert;

use Magento\Framework\App\ResourceConnection;

class Lines
{
    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    /**
     * Visible lines (configurable/bundle parents, not their children) in base currency, like the alert's amount. Cart
     * alerts read the quote, order alerts the order; a quote purged since detection simply has no lines.
     *
     * @param array<int, array{alert_id: int|string, rule: string, quote_id: int|string|null, order_id: int|string|null}> $alerts
     * @return array<int, list<array{product_id: int, name: string, sku: string, qty: float, price: float, total: float}>> by alert_id
     */
    public function forAlerts(array $alerts): array
    {
        $quotes = $orders = [];
        foreach ($alerts as $a) {
            if (isset(Detector::CART_RULES[$a['rule']]) && $a['quote_id'] !== null) {
                $quotes[(int)$a['quote_id']][] = (int)$a['alert_id'];
            } elseif ($a['order_id'] !== null) {
                $orders[(int)$a['order_id']][] = (int)$a['alert_id'];
            }
        }
        $db = $this->resource->getConnection();
        $out = [];
        $read = function (string $table, string $key, string $qty, array $owners) use ($db, &$out): void {
            if (!$owners) {
                return;
            }
            $rows = $db->fetchAll(
                "SELECT $key owner, product_id, name, sku, $qty qty, base_price price, base_row_total total FROM " . $this->resource->getTableName($table)
                . ' WHERE parent_item_id IS NULL AND ' . $db->quoteInto("$key IN (?)", array_keys($owners)) . ' ORDER BY item_id'
            );
            foreach ($rows as $r) {
                foreach ($owners[(int)$r['owner']] as $alertId) {
                    $out[$alertId][] = ['product_id' => (int)$r['product_id'], 'name' => (string)$r['name'], 'sku' => (string)$r['sku'],
                        'qty' => (float)$r['qty'], 'price' => (float)$r['price'], 'total' => (float)$r['total']];
                }
            }
        };
        $read('quote_item', 'quote_id', 'qty', $quotes);
        $read('sales_order_item', 'order_id', 'qty_ordered', $orders);
        return $out;
    }

    /**
     * The totals of each alert's cart or order in base currency (discount negative, as Magento stores it on orders),
     * the coupon and where it ships. Carts read their shipping address (Magento keeps the totals there).
     *
     * @param array<int, array{alert_id: int|string, rule: string, quote_id: int|string|null, order_id: int|string|null}> $alerts
     * @return array<int, array{subtotal: float, discount: float, shipping: float, tax: float, grand_total: float, coupon: string,
     *     discount_label: string, shipping_method: string, city: string, postcode: string, country: string}> by alert_id
     */
    public function totals(array $alerts): array
    {
        $quotes = $orders = [];
        foreach ($alerts as $a) {
            if (isset(Detector::CART_RULES[$a['rule']]) && $a['quote_id'] !== null) {
                $quotes[(int)$a['quote_id']][] = (int)$a['alert_id'];
            } elseif ($a['order_id'] !== null) {
                $orders[(int)$a['order_id']][] = (int)$a['alert_id'];
            }
        }
        $db = $this->resource->getConnection();
        $t = fn(string $n) => $this->resource->getTableName($n);
        $rows = [];
        if ($quotes) {
            // a virtual cart has only a billing address; the shipping one wins when both exist
            $rows[] = [$quotes, $db->fetchAll(
                'SELECT q.entity_id owner, q.base_subtotal subtotal, q.base_grand_total grand_total, q.coupon_code coupon,
                    COALESCE(s.base_discount_amount, b.base_discount_amount, 0) discount, COALESCE(s.discount_description, b.discount_description) discount_label,
                    COALESCE(s.base_shipping_amount, 0) shipping, COALESCE(s.base_tax_amount, b.base_tax_amount, 0) tax,
                    s.shipping_description shipping_method, COALESCE(s.city, b.city) city, COALESCE(s.postcode, b.postcode) postcode,
                    COALESCE(s.country_id, b.country_id) country
                 FROM ' . $t('quote') . ' q
                 LEFT JOIN ' . $t('quote_address') . " s ON s.quote_id = q.entity_id AND s.address_type = 'shipping'
                 LEFT JOIN " . $t('quote_address') . " b ON b.quote_id = q.entity_id AND b.address_type = 'billing'
                 WHERE " . $db->quoteInto('q.entity_id IN (?)', array_keys($quotes))
            )];
        }
        if ($orders) {
            $rows[] = [$orders, $db->fetchAll(
                'SELECT o.entity_id owner, o.base_subtotal subtotal, o.base_grand_total grand_total, o.coupon_code coupon,
                    COALESCE(o.base_discount_amount, 0) discount, o.discount_description discount_label, COALESCE(o.base_shipping_amount, 0) shipping,
                    COALESCE(o.base_tax_amount, 0) tax, o.shipping_description shipping_method, a.city, a.postcode, a.country_id country
                 FROM ' . $t('sales_order') . ' o
                 LEFT JOIN ' . $t('sales_order_address') . " a ON a.entity_id = (SELECT MIN(x.entity_id) FROM " . $t('sales_order_address')
                    . " x WHERE x.parent_id = o.entity_id AND x.address_type = 'shipping')
                 WHERE " . $db->quoteInto('o.entity_id IN (?)', array_keys($orders))
            )];
        }
        $out = [];
        foreach ($rows as [$owners, $found]) {
            foreach ($found as $r) {
                foreach ($owners[(int)$r['owner']] as $alertId) {
                    $out[$alertId] = ['subtotal' => (float)$r['subtotal'], 'discount' => (float)$r['discount'], 'shipping' => (float)$r['shipping'],
                        'tax' => (float)$r['tax'], 'grand_total' => (float)$r['grand_total'], 'coupon' => (string)$r['coupon'],
                        'discount_label' => (string)$r['discount_label'], 'shipping_method' => (string)$r['shipping_method'],
                        'city' => (string)$r['city'], 'postcode' => (string)$r['postcode'], 'country' => (string)$r['country']];
                }
            }
        }
        return $out;
    }
}
