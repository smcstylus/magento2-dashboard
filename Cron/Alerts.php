<?php
/**
 * SMCstylus_Dashboard – Customer alerts job (customers to help): detect, refresh, auto-resolve, expire, purge.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Cron;

use Magento\Framework\Lock\LockManagerInterface;
use SMCstylus\Dashboard\Model\Alert\Detector;
use SMCstylus\MainCore\Logger\LoggerManager;

class Alerts
{
    /** Shared with `bin/magento smcdashboard:alerts`: one alerts run at a time. */
    public const LOCK = 'smcstylus_dashboard_alerts';

    /** @var Detector */
    private Detector $detector;
    /** @var LockManagerInterface */
    private LockManagerInterface $lockManager;
    /** @var LoggerManager */
    private LoggerManager $loggerManager;

    /**
     * @param Detector $detector
     * @param LockManagerInterface $lockManager
     * @param LoggerManager $loggerManager
     */
    public function __construct(Detector $detector, LockManagerInterface $lockManager, LoggerManager $loggerManager)
    {
        $this->detector = $detector;
        $this->lockManager = $lockManager;
        $this->loggerManager = $loggerManager;
    }

    /** Every 15 minutes; a run still going skips this one. The Detector logs its own non-zero counts. */
    public function execute(): void
    {
        $log = $this->loggerManager->getForModule('SMCstylus_Dashboard');
        if (!$this->lockManager->lock(self::LOCK, 0)) {
            $log->debug('Alerts run skipped: another run holds the lock');
            return;
        }
        try {
            $this->detector->run(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        } catch (\Throwable $e) {
            // Magento appends ", query was: <SQL>" to DB errors; the SQL can hold customers' e-mails
            $log->error('Alerts run failed: ' . preg_replace('/,?\s*query was:.*$/s', '', $e->getMessage()));
        } finally {
            $this->lockManager->unlock(self::LOCK);
        }
    }
}
