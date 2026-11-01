<?php
/**
 * SMCstylus_Dashboard – Integration connection test.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Controller\Adminhtml\Integration;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\Dashboard\Model\Integration\CloudflareClient;
use SMCstylus\Dashboard\Model\Integration\Ga4Client;
use SMCstylus\Dashboard\Model\Integration\IntegrationException;
use SMCstylus\Dashboard\Model\Config;

/**
 * Tests the SAVED settings; the answer is "OK" or a sanitised message, never secret material.
 */
class Test extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_Dashboard::config';

    /** @var JsonFactory */
    private JsonFactory $jsonFactory;
    /** @var Ga4Client */
    private Ga4Client $ga4;
    /** @var CloudflareClient */
    private CloudflareClient $cloudflare;
    /** @var Config */
    private Config $config;

    /**
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param Ga4Client $ga4
     * @param CloudflareClient $cloudflare
     * @param Config $config
     */
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        Ga4Client $ga4,
        CloudflareClient $cloudflare,
        Config $config
    ) {
        parent::__construct($context);
        $this->jsonFactory = $jsonFactory;
        $this->ga4 = $ga4;
        $this->cloudflare = $cloudflare;
        $this->config = $config;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $result = $this->jsonFactory->create();
        $service = (string)$this->getRequest()->getParam('service');
        try {
            if ($service === 'ga4') {
                $this->ga4->runReport([
                    'dateRanges' => [['startDate' => 'yesterday', 'endDate' => 'yesterday']],
                    'metrics' => [['name' => 'sessions']],
                ]);
            } elseif ($service === 'cloudflare') {
                $this->cloudflare->query(
                    'query($zone: string!) { viewer { zones(filter: {zoneTag: $zone}) { zoneTag } } }',
                    ['zone' => $this->config->getCloudflareZoneId()]
                );
            } else {
                return $result->setHttpResponseCode(400)->setData(['ok' => false, 'message' => (string)__('Unknown service.')]);
            }
            return $result->setData(['ok' => true, 'message' => (string)__('Connection OK.')]);
        } catch (IntegrationException $e) {
            return $result->setData(['ok' => false, 'message' => IntegrationException::sanitize($e->getMessage())]);
        } catch (\Throwable $e) {
            return $result->setData(['ok' => false, 'message' => (string)__('The connection test failed.')]);
        }
    }
}
