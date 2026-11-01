<?php
/**
 * SMCstylus_Dashboard – Cloudflare plan limit.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Integration;

/**
 * The Cloudflare plan of the zone does not include this dataset.
 */
class PlanLimitException extends IntegrationException
{
}
