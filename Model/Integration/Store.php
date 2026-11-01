<?php
/**
 * SMCstylus_Dashboard – External data store.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Integration;

use Magento\Framework\App\ResourceConnection;

class Store
{
    private const TABLE = 'smcstylus_dashboard_external';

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
     * @throws \JsonException before anything is written, so the previous payload stays
     */
    public function put(string $source, string $report, string $range, array $payload): void
    {
        $db = $this->resource->getConnection();
        $db->insertOnDuplicate($this->resource->getTableName(self::TABLE), [
            'source' => $source, 'report' => $report, 'range_key' => $range,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'fetched_at' => gmdate('Y-m-d H:i:s'),
        ], ['payload', 'fetched_at']);
    }

    /**
     * @return array{payload: array, fetched_at: string}|null
     */
    public function get(string $source, string $report, string $range): ?array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow(
            $db->select()->from($this->resource->getTableName(self::TABLE))
                ->where('source = ?', $source)->where('report = ?', $report)->where('range_key = ?', $range)
        );
        $payload = $row ? json_decode((string)$row['payload'], true) : null;
        return is_array($payload) ? ['payload' => $payload, 'fetched_at' => (string)$row['fetched_at']] : null;
    }
}
