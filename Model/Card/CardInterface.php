<?php
/**
 * SMCstylus_Dashboard – Contract of a dashboard card.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use SMCstylus\Dashboard\Model\Query\Filter;

interface CardInterface
{
    /**
     * One of Codes::ALL.
     */
    public function code(): string;

    /**
     * Must be 'SMCstylus_Dashboard::card_' . code(); CardPool refuses a card that points elsewhere.
     */
    public function aclResource(): string;

    /**
     * False = the answer is never cached (live data).
     */
    public function cacheable(): bool;

    /**
     * @param Filter $filter
     * @param array<string, mixed> $params card-specific request params, plus "tab"
     * @return array<string, mixed> JSON-serialisable; may contain "warnings"
     */
    public function data(Filter $filter, array $params): array;
}
