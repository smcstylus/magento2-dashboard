<?php
/**
 * SMCstylus_Dashboard – Exchange rate fetch job.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Cron;

use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Rate\EcbSource;
use SMCstylus\Dashboard\Model\Rate\MagentoSource;
use SMCstylus\Dashboard\Model\Rate\ManualSource;
use SMCstylus\Dashboard\Model\Rate\RateRepository;
use SMCstylus\MainCore\Logger\LoggerManager;

class FetchRates
{
    /** @var Config */
    private Config $config;
    /** @var RateRepository */
    private RateRepository $rates;
    /** @var EcbSource */
    private EcbSource $ecb;
    /** @var MagentoSource */
    private MagentoSource $magento;
    /** @var ManualSource */
    private ManualSource $manual;
    /** @var LoggerManager */
    private LoggerManager $loggerManager;

    /**
     * @param Config $config
     * @param RateRepository $rates
     * @param EcbSource $ecb
     * @param MagentoSource $magento
     * @param ManualSource $manual
     * @param LoggerManager $loggerManager
     */
    public function __construct(
        Config $config,
        RateRepository $rates,
        EcbSource $ecb,
        MagentoSource $magento,
        ManualSource $manual,
        LoggerManager $loggerManager
    ) {
        $this->config = $config;
        $this->rates = $rates;
        $this->ecb = $ecb;
        $this->magento = $magento;
        $this->manual = $manual;
        $this->loggerManager = $loggerManager;
    }

    public function execute(): void
    {
        try {
            switch ($this->config->getRateSource()) {
                case 'magento':
                    $this->rates->save($this->magento->fetch(null), 'magento');
                    $this->rates->savePairs($this->magento->today(), $this->magento->otherPairs(), 'magento');
                    break;
                case 'manual':
                    $this->rates->save($this->manual->fetch(null), 'manual');
                    break;
                default:
                    $latest = $this->rates->latestDay('ecb');
                    $since = $latest !== null
                        ? (new \DateTimeImmutable($latest))->modify('+1 day')
                        : new \DateTimeImmutable('-90 days');
                    $this->rates->save($this->ecb->fetch($since), 'ecb');
            }
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_Dashboard')->error('Rate fetch failed: ' . $e->getMessage());
        }
    }
}
