<?php
/**
 * SMCstylus_Dashboard – CLI rebuild: bin/magento smcdashboard:rebuild [--from=Y-m-d] [--to=Y-m-d] [--resume] [--rates].
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Console\Command;

use SMCstylus\Dashboard\Model\Aggregate\Builder;
use SMCstylus\Dashboard\Model\Rate\EcbSource;
use SMCstylus\Dashboard\Model\Rate\RateRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Rebuild extends Command
{
    /** @var Builder */
    private Builder $builder;
    /** @var EcbSource */
    private EcbSource $ecb;
    /** @var RateRepository */
    private RateRepository $rates;

    /**
     * @param Builder $builder
     * @param EcbSource $ecb
     * @param RateRepository $rates
     */
    public function __construct(Builder $builder, EcbSource $ecb, RateRepository $rates)
    {
        $this->builder = $builder;
        $this->ecb = $ecb;
        $this->rates = $rates;
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('smcdashboard:rebuild')
            ->setDescription('Rebuilds the dashboard daily aggregates (resumable, one month at a time).')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'First day, Y-m-d (default: earliest order)')
            ->addOption('to', null, InputOption::VALUE_REQUIRED, 'Last day, Y-m-d (default: today)')
            ->addOption('resume', null, InputOption::VALUE_NONE, 'Continue after the last finished month')
            ->addOption('rates', null, InputOption::VALUE_NONE, 'Fetch the ECB rate history first');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $first = $this->builder->firstOrderDay();
        $from = (string)($input->getOption('from') ?: $first);
        $to = (string)($input->getOption('to') ?: $this->builder->today());
        if ($input->getOption('resume')) {
            $from = $this->builder->resumeFrom() ?? $from;
        }
        foreach ([$from, $to] as $day) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                $output->writeln('<error>No orders and no --from; nothing to rebuild, or bad date (use Y-m-d).</error>');
                return Command::FAILURE;
            }
        }
        if ($input->getOption('rates') && $first !== null) {
            $saved = $this->rates->save($this->ecb->fetch(new \DateTimeImmutable($first)), 'ecb');
            $output->writeln("Rates: $saved rows saved (ecb)");
        }
        $rows = $this->builder->rebuildRange($from, $to, static function (string $month, int $days, float $seconds) use ($output): void {
            $output->writeln(sprintf('%s  %2d days  %.1f s', $month, $days, $seconds));
        });
        $output->writeln("Done: $rows rows ($from .. $to)");
        return Command::SUCCESS;
    }
}
