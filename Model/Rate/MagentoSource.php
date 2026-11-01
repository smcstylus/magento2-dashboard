<?php
/**
 * SMCstylus_Dashboard – Rates from Magento currency rates.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Rate;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

class MagentoSource implements SourceInterface
{
    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var TimezoneInterface */
    private TimezoneInterface $timezone;

    /**
     * @param ResourceConnection $resource
     * @param TimezoneInterface $timezone
     */
    public function __construct(ResourceConnection $resource, TimezoneInterface $timezone)
    {
        $this->resource = $resource;
        $this->timezone = $timezone;
    }

    /**
     * Rows with base EUR only, as one day (today).
     */
    public function fetch(?\DateTimeImmutable $since): array
    {
        $rates = [];
        foreach ($this->rows() as $row) {
            if ($row['base'] === 'EUR') {
                $rates[$row['quote']] = $row['rate'];
            }
        }
        return $rates ? [$this->today() => $rates] : [];
    }

    /**
     * Rows with another base than EUR, for RateRepository::savePairs().
     *
     * @return list<array{base: string, quote: string, rate: float}>
     */
    public function otherPairs(): array
    {
        return array_values(array_filter($this->rows(), static fn(array $row): bool => $row['base'] !== 'EUR'));
    }

    public function today(): string
    {
        return $this->timezone->date()->format('Y-m-d');
    }

    /**
     * @return list<array{base: string, quote: string, rate: float}>
     */
    private function rows(): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->resource->getTableName('directory_currency_rate'))->where('rate > 0');
        $rows = [];
        foreach ($db->fetchAll($select) as $row) {
            $rows[] = [
                'base' => strtoupper((string)$row['currency_from']),
                'quote' => strtoupper((string)$row['currency_to']),
                'rate' => (float)$row['rate'],
            ];
        }
        return $rows;
    }
}
