<?php
/**
 * SMCstylus_Dashboard – Admin: the automatic check of one alert as JSON, for the dashboard card's pop-up (1.16.0).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Controller\Adminhtml\Alerts;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Controller\ResultFactory;
use SMCstylus\Dashboard\Model\Alert\Detector;
use SMCstylus\Dashboard\Model\Alert\Diagnosis;
use SMCstylus\Dashboard\Model\Config;

class Diagnose extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Dashboard::card_alerts';

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var Diagnosis */
    private Diagnosis $diagnosis;
    /** @var Config */
    private Config $config;

    /**
     * @param Context $context
     * @param ResourceConnection $resource
     * @param Diagnosis $diagnosis
     * @param Config $config
     */
    public function __construct(Context $context, ResourceConnection $resource, Diagnosis $diagnosis, Config $config)
    {
        parent::__construct($context);
        $this->resource = $resource;
        $this->diagnosis = $diagnosis;
        $this->config = $config;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $row = $this->resource->getConnection()->fetchRow(
            'SELECT * FROM ' . $this->resource->getTableName(Detector::TABLE) . ' WHERE alert_id = ?',
            [(int)$this->getRequest()->getParam('id')]
        );
        return $this->resultFactory->create(ResultFactory::TYPE_JSON)->setHeader('Cache-Control', 'no-store', true)
            ->setData(['findings' => $row ? $this->diagnosis->forAlert($row,
                $this->config->getAlertsUnsubscribedPolicy() === 'block' && !(int)$row['subscribed']) : []]);
    }
}
