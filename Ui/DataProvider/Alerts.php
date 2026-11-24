<?php
/**
 * SMCstylus_Dashboard – Customers to help grid data (1.16.0).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Ui\DataProvider;

use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\Search\ReportingInterface;
use Magento\Framework\Api\Search\SearchCriteriaBuilder;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider;
use SMCstylus\Dashboard\Model\Alert\Mask;
use SMCstylus\Dashboard\Model\Config;

/**
 * The "quick" request parameter (open|new|contacted|resolved|all, default open = new + contacted) narrows the grid on the
 * server and rides on the grid's update URL, like the return requests grid. Contact details are masked here when the
 * shop's policy blocks customers who are not subscribed to the newsletter.
 */
class Alerts extends DataProvider
{
    public const QUICK = ['open' => ['in', ['open', 'contacted']], 'new' => ['eq', 'open'], 'contacted' => ['eq', 'contacted'],
        'resolved' => ['eq', 'resolved'], 'all' => null];

    /** @var Config */
    private Config $config;

    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param ReportingInterface $reporting
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param RequestInterface $request
     * @param FilterBuilder $filterBuilder
     * @param Config $config
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        ReportingInterface $reporting,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        RequestInterface $request,
        FilterBuilder $filterBuilder,
        Config $config,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct($name, $primaryFieldName, $requestFieldName, $reporting, $searchCriteriaBuilder, $request, $filterBuilder, $meta, $data);
        $this->config = $config;
    }

    public static function quickOf(string $param): string
    {
        return array_key_exists($param, self::QUICK) ? $param : 'open';
    }

    /**
     * @inheritdoc
     */
    public function getSearchCriteria()
    {
        if (!$this->searchCriteria) {
            $cond = self::QUICK[self::quickOf((string)$this->request->getParam('quick', ''))];
            if ($cond !== null) {
                $this->addFilter($this->filterBuilder->setField('status')->setConditionType($cond[0])->setValue($cond[1])->create());
            }
        }
        return parent::getSearchCriteria();
    }

    /**
     * Under the block policy a search on name, e-mail or phone (or the keyword search) only looks at newsletter
     * subscribers, so it cannot confirm the hidden contact details of the others.
     *
     * @inheritdoc
     */
    public function addFilter(\Magento\Framework\Api\Filter $filter)
    {
        if (in_array($filter->getField(), ['name', 'email', 'phone', 'fulltext'], true) && $this->config->getAlertsUnsubscribedPolicy() === 'block') {
            parent::addFilter($this->filterBuilder->setField('subscribed')->setConditionType('eq')->setValue(1)->create());
        }
        parent::addFilter($filter);
    }

    /**
     * Under the block policy, sorting by name, e-mail or phone is ignored: the order would hint at the hidden values.
     *
     * @inheritdoc
     */
    public function addOrder($field, $direction)
    {
        if (in_array($field, ['name', 'email', 'phone'], true) && $this->config->getAlertsUnsubscribedPolicy() === 'block') {
            return;
        }
        parent::addOrder($field, $direction);
    }

    /**
     * @inheritdoc
     */
    public function getConfigData()
    {
        $config = parent::getConfigData();
        $quick = self::quickOf((string)$this->request->getParam('quick', ''));
        if (isset($config['update_url']) && $quick !== 'open') {
            $config['update_url'] = rtrim((string)$config['update_url'], '/') . '/quick/' . $quick . '/';
        }
        return $config;
    }

    /**
     * @inheritdoc
     */
    public function getData()
    {
        $data = parent::getData();
        $block = $this->config->getAlertsUnsubscribedPolicy() === 'block';
        foreach ($data['items'] ?? [] as $i => $row) {
            unset($data['items'][$i]['context']);
            if ($block && !(int)($row['subscribed'] ?? 0)) {
                $data['items'][$i]['email'] = Mask::email((string)$row['email']);
                $data['items'][$i]['name'] = Mask::name((string)$row['name']);
                $data['items'][$i]['phone'] = Mask::phone((string)$row['phone']);
            }
        }
        return $data;
    }
}
