<?php
/**
 * SMCstylus_Dashboard – CLI customer alerts run: bin/magento smcdashboard:alerts [--dry-run]. Prints counts only.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Console\Command;

use Magento\Framework\Lock\LockManagerInterface;
use SMCstylus\Dashboard\Cron\Alerts as AlertsJob;
use SMCstylus\Dashboard\Model\Alert\Detector;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Alerts extends Command
{
    /** @var Detector */
    private Detector $detector;
    /** @var LockManagerInterface */
    private LockManagerInterface $lockManager;

    /**
     * @param Detector $detector
     * @param LockManagerInterface $lockManager
     */
    public function __construct(Detector $detector, LockManagerInterface $lockManager)
    {
        $this->detector = $detector;
        $this->lockManager = $lockManager;
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('smcdashboard:alerts')
            ->setDescription('Runs the customer alerts detection now (customers to help); prints counts only.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count what the rules see now, per rule; write nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($input->getOption('dry-run')) {
            $counts = array_count_values(array_column($this->detector->candidates($now), 'rule'));
            ksort($counts);
            foreach ($counts as $rule => $n) {
                $output->writeln("$rule: $n");
            }
            $output->writeln('total: ' . array_sum($counts) . ' (dry run, nothing written)');
            return Command::SUCCESS;
        }
        if (!$this->lockManager->lock(AlertsJob::LOCK, 0)) {
            $output->writeln('<error>Another alerts run (cron or CLI) is in progress; try again later.</error>');
            return Command::FAILURE;
        }
        try {
            $counts = $this->detector->run($now);
        } finally {
            $this->lockManager->unlock(AlertsJob::LOCK);
        }
        $output->writeln(implode(', ', array_map(static fn($k, $v) => "$k $v", array_keys($counts), $counts)));
        return Command::SUCCESS;
    }
}
