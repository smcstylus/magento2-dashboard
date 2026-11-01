<?php
/**
 * SMCstylus_Dashboard – Recalculates the recent statistics on demand.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Controller\Adminhtml\Card;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\FlagManager;
use Magento\Framework\Lock\LockManagerInterface;
use SMCstylus\Dashboard\Model\Aggregate\Builder;
use SMCstylus\MainCore\Logger\LoggerManager;

class Rebuild extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Dashboard::rebuild';
    private const LAST_RUN_FLAG = 'smcstylus_dashboard_last_run';
    /** Same lock as the cron job: one recalculation at a time. */
    private const LOCK = 'smcstylus_dashboard_aggregate';

    /** @var JsonFactory */
    private JsonFactory $jsonFactory;
    /** @var Builder */
    private Builder $builder;
    /** @var FlagManager */
    private FlagManager $flags;
    /** @var LoggerManager */
    private LoggerManager $loggerManager;
    /** @var LockManagerInterface */
    private LockManagerInterface $lockManager;

    /**
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param Builder $builder
     * @param FlagManager $flags
     * @param LoggerManager $loggerManager
     * @param LockManagerInterface $lockManager
     */
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        Builder $builder,
        FlagManager $flags,
        LoggerManager $loggerManager,
        LockManagerInterface $lockManager
    ) {
        parent::__construct($context);
        $this->jsonFactory = $jsonFactory;
        $this->builder = $builder;
        $this->flags = $flags;
        $this->loggerManager = $loggerManager;
        $this->lockManager = $lockManager;
    }

    /**
     * Today, yesterday and every day touched since the last cron run; the Builder is transactional per day.
     *
     * @inheritdoc
     */
    public function execute()
    {
        $result = $this->jsonFactory->create();
        if (!$this->lockManager->lock(self::LOCK, 0)) {
            return $result->setHttpResponseCode(409)->setData(['ok' => false, 'error' => 'busy']);
        }
        try {
            $last = $this->flags->getFlagData(self::LAST_RUN_FLAG);
            $since = new \DateTimeImmutable('@' . (is_numeric($last) ? (int)$last : time() - 86400));
            $today = new \DateTimeImmutable($this->builder->today());
            $days = array_values(array_unique(array_merge(
                [$today->format('Y-m-d'), $today->modify('-1 day')->format('Y-m-d')],
                $this->builder->dirtyDaysSince($since)
            )));
            $this->builder->rebuildDays($days);
            return $result->setData(['ok' => true, 'days' => count($days), 'updated_at' => gmdate('Y-m-d\TH:i:s\Z')]);
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_Dashboard')->error('Rebuild failed: ' . $e->getMessage());
            return $result->setHttpResponseCode(500)->setData(['ok' => false, 'error' => 'failed']);
        } finally {
            $this->lockManager->unlock(self::LOCK);
        }
    }
}
