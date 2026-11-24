<?php
/**
 * SMCstylus_Dashboard – Last and top search terms.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use SMCstylus\Dashboard\Model\Query\Filter;

class Search extends AbstractCard
{
    private const LIMIT = 20;

    public function code(): string
    {
        return 'search';
    }

    public function data(Filter $filter, array $params): array
    {
        return [
            'recent' => $this->terms($filter, 'q.updated_at DESC, q.query_id DESC', ''),
            'top' => $this->terms($filter, 'q.popularity DESC, q.query_id DESC', ' AND q.num_results > 0'),
        ];
    }

    /**
     * @return list<array{query_text: string, num_results: int, popularity: int, store_code: string}>
     */
    private function terms(Filter $filter, string $order, string $extra): array
    {
        $rows = $this->resource->getConnection()->fetchAll(
            'SELECT q.query_text, q.num_results, q.popularity, s.code store_code FROM ' . $this->table('search_query') . ' q
             LEFT JOIN ' . $this->table('store') . ' s ON s.store_id = q.store_id WHERE 1 = 1' . $extra
            . $this->storeSql($filter, 'q.store_id') . " ORDER BY $order LIMIT " . self::LIMIT
        );
        return array_map(static fn(array $r) => [
            'query_text' => (string)$r['query_text'], 'num_results' => (int)$r['num_results'],
            'popularity' => (int)$r['popularity'], 'store_code' => (string)$r['store_code'],
        ], $rows);
    }
}
