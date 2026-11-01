<?php
/**
 * SMCstylus_Dashboard – Exchange rate source.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Rate;

interface SourceInterface
{
    /**
     * Rates per 1 EUR, by day (Y-m-d) then quote currency; days from $since on (null = the latest day only).
     *
     * @param \DateTimeImmutable|null $since
     * @return array<string, array<string, float>>
     */
    public function fetch(?\DateTimeImmutable $since): array;
}
