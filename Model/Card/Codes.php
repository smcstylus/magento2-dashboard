<?php
/**
 * SMCstylus_Dashboard – Card codes.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

/**
 * The dashboard cards, in page order; each has the ACL resource SMCstylus_Dashboard::card_<code>.
 */
class Codes
{
    public const ALL = [
        'totals', 'sales', 'target', 'insights', 'kpis', 'flow', 'map', 'orders',
        'products', 'customers', 'search', 'stock', 'hours', 'live', 'health', 'money', 'reviews', 'audience', 'todo', 'traffic', 'cloudflare', 'gsc', 'reports', 'other',
    ];
}
