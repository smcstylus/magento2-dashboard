<?php
/**
 * SMCstylus_Dashboard – Manual exchange rates.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Rate;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use SMCstylus\Dashboard\Model\Config;

class ManualSource implements SourceInterface
{
    /** @var Config */
    private Config $config;
    /** @var TimezoneInterface */
    private TimezoneInterface $timezone;

    /**
     * @param Config $config
     * @param TimezoneInterface $timezone
     */
    public function __construct(Config $config, TimezoneInterface $timezone)
    {
        $this->config = $config;
        $this->timezone = $timezone;
    }

    public function fetch(?\DateTimeImmutable $since): array
    {
        $rates = $this->config->getManualRates();
        return $rates ? [$this->timezone->date()->format('Y-m-d') => $rates] : [];
    }
}
