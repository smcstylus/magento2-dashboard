<?php
/**
 * SMCstylus_Dashboard – A saved order recalculates the statistics of its day after the commit (1.13.0, switch in the settings).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use SMCstylus\Dashboard\Model\Aggregate\Builder;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\MainCore\Logger\LoggerManager;

class RebuildOrderDay implements ObserverInterface
{
    /** @var Builder */
    private Builder $builder;
    /** @var Config */
    private Config $config;
    /** @var LoggerManager */
    private LoggerManager $loggerManager;

    /**
     * @param Builder $builder
     * @param Config $config
     * @param LoggerManager $loggerManager
     */
    public function __construct(Builder $builder, Config $config, LoggerManager $loggerManager)
    {
        $this->builder = $builder;
        $this->config = $config;
        $this->loggerManager = $loggerManager;
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getOrder();
        if (!$order instanceof Order || !$this->config->isRealtime()) {
            return;
        }
        // after the commit: the new rows are visible, and a failure here can never undo or slow down the order itself
        // ponytail: one day rebuilt per order save (a mass action re-runs the same day); per-request de-duplication if it ever shows up
        $order->getResource()->addCommitCallback(function () use ($order): void {
            try {
                $this->builder->rebuildDays([$this->builder->dayOf($order->getCreatedAt())]);
            } catch (\Throwable $e) {
                // the 15-minute cron catches the day up
                $this->loggerManager->getForModule('SMCstylus_Dashboard')->error('Order day rebuild failed: ' . $e->getMessage());
            }
        });
    }
}
