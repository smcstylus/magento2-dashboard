<?php
/**
 * SMCstylus_Dashboard – Aggregate cron jobs.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Cron;

use Magento\Framework\FlagManager;
use SMCstylus\Dashboard\Model\Aggregate\Builder;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\MainCore\Model\Job\BoundedRun;

class Aggregate
{
    private const LAST_RUN_FLAG = 'smcstylus_dashboard_last_run';
    private const LOCK = 'smcstylus_dashboard_aggregate';

    /** @var Builder */
    private Builder $builder;
    /** @var BoundedRun */
    private BoundedRun $boundedRun;
    /** @var FlagManager */
    private FlagManager $flags;
    /** @var LoggerManager */
    private LoggerManager $loggerManager;

    /**
     * @param Builder $builder
     * @param BoundedRun $boundedRun
     * @param FlagManager $flags
     * @param LoggerManager $loggerManager
     */
    public function __construct(Builder $builder, BoundedRun $boundedRun, FlagManager $flags, LoggerManager $loggerManager)
    {
        $this->builder = $builder;
        $this->boundedRun = $boundedRun;
        $this->flags = $flags;
        $this->loggerManager = $loggerManager;
    }

    /** Every 15 minutes: today, yesterday and everything touched since the last finished run. */
    public function execute(): void
    {
        $this->run('smcstylus_dashboard_aggregate', 240, 1);
    }

    /** Nightly: the last 3 days and everything touched since the last finished run. */
    public function nightly(): void
    {
        $this->run('smcstylus_dashboard_aggregate_nightly', 1800, 2);
    }

    private function run(string $jobCode, int $budget, int $backDays): void
    {
        $started = time();
        $last = $this->flags->getFlagData(self::LAST_RUN_FLAG);
        $since = (new \DateTimeImmutable('@' . (is_numeric($last) ? (int)$last : $started - 86400)));
        $today = new \DateTimeImmutable($this->builder->today());
        $days = [];
        for ($i = 0; $i <= $backDays; $i++) {
            $days[] = $today->modify("-$i day")->format('Y-m-d');
        }
        $queue = [array_values(array_unique(array_merge($days, $this->builder->dirtyDaysSince($since))))];
        $log = $this->loggerManager->getForModule('SMCstylus_Dashboard');
        $summary = $this->boundedRun->execute(
            self::LOCK,
            $budget,
            static function () use (&$queue): array {
                return array_shift($queue) ?? [];
            },
            function (string $day): void {
                $this->builder->rebuildDays([$day]);
            },
            null,
            static function ($day, \Throwable $e) use ($log): void {
                $log->error("Aggregate of $day failed: " . $e->getMessage());
            },
            $jobCode
        );
        // a day that failed or was not reached must stay visible to the next run
        if ($summary->stoppedBy === 'empty' && $summary->failed === 0) {
            $this->flags->saveFlag(self::LAST_RUN_FLAG, (string)$started);
        }
    }
}
