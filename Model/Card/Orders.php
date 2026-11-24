<?php
/**
 * SMCstylus_Dashboard – Last orders of the scope, each in its own order currency.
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
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Rate\Converter;

class Orders extends AbstractCard
{
    private const LIMIT = 20;

    /** @var Converter */
    private Converter $converter;
    /** @var UrlInterface */
    private UrlInterface $url;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Converter $converter
     * @param UrlInterface $url
     */
    public function __construct(ResourceConnection $resource, PeriodResolver $periods, Converter $converter, UrlInterface $url)
    {
        parent::__construct($resource, $periods);
        $this->converter = $converter;
        $this->url = $url;
    }

    public function code(): string
    {
        return 'orders';
    }

    public function data(Filter $filter, array $params): array
    {
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT o.entity_id, o.increment_id, o.customer_firstname, o.customer_lastname, o.total_item_count, o.grand_total,
                o.order_currency_code, o.base_grand_total, o.base_currency_code, o.status, o.created_at, s.code store_code,
                (SELECT st.label FROM ' . $this->table('sales_order_status') . ' st WHERE st.status = o.status) status_label
             FROM ' . $this->table('sales_order') . ' o LEFT JOIN ' . $this->table('store') . ' s ON s.store_id = o.store_id
             WHERE o.store_id IS NOT NULL' . $this->storeSql($filter, 'o.store_id') . '
             ORDER BY o.created_at DESC, o.entity_id DESC LIMIT ' . self::LIMIT
        );
        $warnings = [];
        $out = [];
        foreach ($rows as $row) {
            $converted = $this->converter->sum([[
                'day' => $this->localDay((string)$row['created_at'], $filter),
                'currency' => (string)$row['base_currency_code'],
                'amount' => (float)$row['base_grand_total'],
            ]], $filter->currency);
            $warnings = array_merge($warnings, $converted['warnings']);
            $name = trim($row['customer_firstname'] . ' ' . $row['customer_lastname']);
            $out[] = [
                'id' => (int)$row['entity_id'],
                'increment_id' => (string)$row['increment_id'],
                'customer' => $name !== '' ? $name : (string)__('Guest'),
                'items' => (int)$row['total_item_count'],
                'grand_total' => (float)$row['grand_total'],
                'currency' => (string)$row['order_currency_code'],
                'base_total_converted' => $converted['total'],
                'status' => (string)$row['status'],
                'status_label' => (string)($row['status_label'] ?? $row['status']),
                'store_code' => (string)$row['store_code'],
                'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int)strtotime($row['created_at'] . ' UTC')),
                'url' => $this->url->getUrl('sales/order/view', ['order_id' => $row['entity_id']]),
            ];
        }
        return ['currency' => $filter->currency, 'orders' => $out, 'warnings' => array_values(array_unique($warnings))];
    }
}
