<?php
/**
 * SMCstylus_Dashboard – External data fetch job.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Cron;

use SMCstylus\Dashboard\Model\Integration\Fetcher;

class FetchExternal
{
    /** @var Fetcher */
    private Fetcher $fetcher;

    /**
     * @param Fetcher $fetcher
     */
    public function __construct(Fetcher $fetcher)
    {
        $this->fetcher = $fetcher;
    }

    public function execute(): void
    {
        $this->fetcher->run();
    }
}
