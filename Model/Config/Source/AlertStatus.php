<?php
/**
 * SMCstylus_Dashboard – Options of the Customers to help grid (1.16.0).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Config\Source;

class AlertStatus extends AlertRule
{
    public const LABELS = ['open' => 'New', 'contacted' => 'Contacted', 'resolved' => 'Resolved'];
}
