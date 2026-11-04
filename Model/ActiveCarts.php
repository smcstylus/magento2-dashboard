<?php
/**
 * SMCstylus_Dashboard – Active carts of the Now card: the list and one cart in detail (who, what, how far in checkout).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\Dashboard\Model\Query\Filter;

class ActiveCarts
{
    public const PAGE = 50;
    /** Updated within; '30m' is the window of the Now card's counter. */
    public const WINDOWS = ['30m' => '-30 minutes', '24h' => '-24 hours', '7d' => '-7 days', '30d' => '-30 days'];

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var UrlInterface */
    private UrlInterface $url;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param ResourceConnection $resource
     * @param UrlInterface $url
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        ResourceConnection $resource,
        UrlInterface $url,
        StoreManagerInterface $storeManager,
        ScopeConfigInterface $scopeConfig
    ) {
        $this->resource = $resource;
        $this->url = $url;
        $this->storeManager = $storeManager;
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Active quotes with products of the filter's stores updated within the window, newest first, PAGE at a time;
     * `q` searches the customer's and the shipping address's name and e-mail.
     *
     * @return array{total: int, offset: int, more: bool, window: string, carts: list<array<string, mixed>>}
     */
    public function carts(Filter $filter, string $window, string $q = '', int $offset = 0): array
    {
        $window = isset(self::WINDOWS[$window]) ? $window : '30m';
        $offset = max(0, $offset);
        $db = $this->resource->getConnection();
        $utc = new \DateTimeZone('UTC');
        $where = ['q.is_active = 1', 'q.items_count > 0', 'q.updated_at >= ' . $db->quote($filter->now->modify(self::WINDOWS[$window])->setTimezone($utc)->format('Y-m-d H:i:s')),
            'q.updated_at <= ' . $db->quote($filter->now->setTimezone($utc)->format('Y-m-d H:i:s'))];
        if ($filter->storeIds) {
            $where[] = 'q.store_id IN (' . implode(',', array_map('intval', $filter->storeIds)) . ')';
        }
        $q = mb_substr(trim($q), 0, 64);
        if ($q !== '') {
            $like = $db->quote('%' . addcslashes($q, '%_\\') . '%');
            $where[] = "(CONCAT_WS(' ', q.customer_firstname, q.customer_lastname) LIKE $like OR q.customer_email LIKE $like
                OR CONCAT_WS(' ', a.firstname, a.lastname) LIKE $like OR a.email LIKE $like)";
        }
        $from = $this->table('quote') . ' q LEFT JOIN ' . $this->table('quote_address') . " a ON a.address_id = (SELECT MIN(x.address_id) FROM "
            . $this->table('quote_address') . " x WHERE x.quote_id = q.entity_id AND x.address_type = 'shipping') WHERE " . implode(' AND ', $where);
        $total = (int)$db->fetchOne("SELECT COUNT(*) FROM $from");
        $rows = $db->fetchAll(
            'SELECT q.entity_id, q.store_id, q.created_at, q.updated_at, q.items_count, q.items_qty, q.grand_total, q.subtotal, q.quote_currency_code,
                q.customer_id, q.customer_firstname, q.customer_lastname, q.customer_email, a.firstname, a.lastname, a.email
             FROM ' . $from . ' ORDER BY q.updated_at DESC, q.entity_id DESC LIMIT ' . self::PAGE . ' OFFSET ' . $offset
        );
        $codes = $this->storeCodes();
        $carts = [];
        foreach ($rows as $r) {
            $carts[] = [
                'id' => (int)$r['entity_id'],
                'name' => $this->name($r),
                'customer' => (int)$r['customer_id'] > 0,
                'store_code' => $codes[(int)$r['store_id']] ?? '',
                'items' => (int)$r['items_count'],
                'qty' => (float)$r['items_qty'],
                'value' => (float)($r['grand_total'] ?: $r['subtotal']),
                'currency' => (string)$r['quote_currency_code'],
                'created_at' => $this->iso((string)$r['created_at']),
                'updated_at' => $this->iso((string)$r['updated_at']),
            ];
        }
        return ['total' => $total, 'offset' => $offset, 'more' => $offset + count($carts) < $total, 'window' => $window, 'carts' => $carts];
    }

    /**
     * One cart: products, totals, the customer account or guest, addresses (phone masked), methods, coupon and checkout progress.
     *
     * @return array<string, mixed>|null null when the cart does not exist
     */
    public function cart(int $id): ?array
    {
        $db = $this->resource->getConnection();
        $q = $db->fetchRow('SELECT * FROM ' . $this->table('quote') . ' WHERE entity_id = ?', [$id]);
        if (!$q) {
            return null;
        }
        $storeId = (int)$q['store_id'];
        $addresses = [];
        foreach ($db->fetchAll('SELECT * FROM ' . $this->table('quote_address') . ' WHERE quote_id = ? ORDER BY address_id', [$id]) as $a) {
            $addresses[(string)$a['address_type']] ??= $a;
        }
        $ship = $addresses['shipping'] ?? null;
        $bill = $addresses['billing'] ?? null;
        $payment = (string)$db->fetchOne('SELECT method FROM ' . $this->table('quote_payment') . ' WHERE quote_id = ? ORDER BY payment_id DESC LIMIT 1', [$id]);
        $virtual = (int)$q['is_virtual'] === 1;
        $customer = null;
        if ((int)$q['customer_id'] > 0) {
            $c = $db->fetchRow(
                'SELECT c.entity_id, c.firstname, c.lastname, c.email, g.customer_group_code grp FROM ' . $this->table('customer_entity') . ' c LEFT JOIN '
                . $this->table('customer_group') . ' g ON g.customer_group_id = c.group_id WHERE c.entity_id = ?',
                [(int)$q['customer_id']]
            );
            if ($c) {
                $customer = ['id' => (int)$c['entity_id'], 'name' => trim($c['firstname'] . ' ' . $c['lastname']), 'email' => (string)$c['email'],
                    'group' => (string)$c['grp'], 'url' => $this->url->getUrl('customer/index/edit', ['id' => (int)$c['entity_id']])];
            }
        }
        $email = (string)($q['customer_email'] ?: ($ship['email'] ?? '') ?: ($bill['email'] ?? ''));
        $addr = $virtual ? $bill : $ship;
        $hasAddress = $addr && trim((string)$addr['firstname']) !== '' && trim((string)$addr['city']) !== '' && (string)$addr['country_id'] !== '';
        $method = (string)($ship['shipping_method'] ?? '');
        $codes = $this->storeCodes();
        return [
            'id' => $id,
            'active' => (int)$q['is_active'] === 1,
            'name' => $this->name($q + ['firstname' => $ship['firstname'] ?? null, 'lastname' => $ship['lastname'] ?? null, 'email' => $ship['email'] ?? null]),
            'store_code' => $codes[$storeId] ?? '',
            'store_name' => $this->storeName($storeId),
            'currency' => (string)$q['quote_currency_code'],
            'subtotal' => (float)$q['subtotal'],
            'grand_total' => (float)$q['grand_total'],
            'coupon' => (string)$q['coupon_code'],
            'created_at' => $this->iso((string)$q['created_at']),
            'updated_at' => $this->iso((string)$q['updated_at']),
            'customer' => $customer,
            'guest_email' => $customer ? '' : $email,
            'shipping' => $virtual ? null : $this->address($ship),
            'billing' => $this->address($bill),
            'shipping_method' => $method === '' ? null : ['code' => $method, 'title' => (string)($ship['shipping_description'] ?? '')],
            'payment_method' => $payment === '' ? null : ['code' => $payment, 'title' => (string)$this->scopeConfig->getValue('payment/' . $payment . '/title', ScopeInterface::SCOPE_STORE, $storeId)],
            'progress' => [
                'cart' => (int)$q['items_count'] > 0,
                'email' => $customer !== null || $email !== '',
                'address' => (bool)$hasAddress,
                'shipping' => $virtual || $method !== '',
                'payment' => $payment !== '',
            ],
            'items' => $this->items($id, $storeId),
        ];
    }

    /**
     * Masks all but the last three digits.
     */
    public static function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        return $digits === '' ? '' : (strlen($digits) > 3 ? '••• ' . substr($digits, -3) : '•••');
    }

    private function address(?array $a): ?array
    {
        if (!$a || trim((string)$a['firstname'] . (string)$a['city'] . (string)$a['country_id']) === '') {
            return null;
        }
        return [
            'name' => trim($a['firstname'] . ' ' . $a['lastname']),
            'city' => (string)$a['city'],
            'country' => (string)$a['country_id'],
            'phone' => self::maskPhone((string)$a['telephone']),
            'email' => (string)$a['email'],
        ];
    }

    /**
     * Parent items, in the cart's currency; thumbnail = the product's own image file (global value), not resized.
     */
    private function items(int $quoteId, int $storeId): array
    {
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll(
            'SELECT item_id, product_id, sku, name, qty, price, row_total, product_type FROM ' . $this->table('quote_item')
            . ' WHERE quote_id = ? AND parent_item_id IS NULL ORDER BY item_id',
            [$quoteId]
        );
        $ids = array_filter(array_map('intval', array_column($rows, 'product_id')));
        $thumbs = [];
        if ($ids) {
            $link = $db->tableColumnExists($this->table('catalog_product_entity'), 'row_id') ? 'row_id' : 'entity_id';
            // ponytail: the original image, scaled by the browser; use the image helper's cached size if carts get long
            $thumbs = $db->fetchPairs(
                'SELECT e.entity_id, v.value FROM ' . $this->table('catalog_product_entity') . ' e JOIN ' . $this->table('catalog_product_entity_varchar')
                . " v ON v.$link = e.$link AND v.store_id = 0 AND v.attribute_id = (SELECT attribute_id FROM " . $this->table('eav_attribute')
                . " WHERE attribute_code = 'thumbnail' AND entity_type_id = (SELECT entity_type_id FROM " . $this->table('eav_entity_type')
                . " WHERE entity_type_code = 'catalog_product')) WHERE e.entity_id IN (" . implode(',', $ids) . ") AND v.value LIKE '/%'"
            );
        }
        $media = $thumbs ? $this->storeManager->getStore($storeId)->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_MEDIA, true) . 'catalog/product' : '';
        $out = [];
        foreach ($rows as $r) {
            $pid = (int)$r['product_id'];
            $out[] = [
                'product_id' => $pid,
                'sku' => (string)$r['sku'],
                'name' => (string)$r['name'],
                'qty' => (float)$r['qty'],
                'price' => (float)$r['price'],
                'row_total' => (float)$r['row_total'],
                'thumb' => isset($thumbs[$pid]) ? $media . $thumbs[$pid] : null,
                'url' => $pid ? $this->url->getUrl('catalog/product/edit', ['id' => $pid]) : null,
            ];
        }
        return $out;
    }

    private function name(array $r): string
    {
        foreach ([[$r['customer_firstname'] ?? '', $r['customer_lastname'] ?? ''], [$r['firstname'] ?? '', $r['lastname'] ?? '']] as [$f, $l]) {
            $n = trim((string)$f . ' ' . (string)$l);
            if ($n !== '') {
                return $n;
            }
        }
        return (string)($r['customer_email'] ?: ($r['email'] ?? ''));
    }

    /**
     * @return array<int, string>
     */
    private function storeCodes(): array
    {
        $db = $this->resource->getConnection();
        return array_map('strval', $db->fetchPairs('SELECT store_id, code FROM ' . $this->table('store')));
    }

    private function storeName(int $storeId): string
    {
        try {
            return (string)$this->storeManager->getStore($storeId)->getName();
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function iso(string $utc): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', (int)strtotime($utc . ' UTC'));
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
