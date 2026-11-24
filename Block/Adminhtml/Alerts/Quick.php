<?php
/**
 * SMCstylus_Dashboard – Customers to help: the numbers and the quick filters above the grid (1.16.0).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Block\Adminhtml\Alerts;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Locale\CurrencyInterface;
use SMCstylus\Dashboard\Model\Alert\Detector;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Ui\DataProvider\Alerts;

class Quick extends Template
{
    private const DAYS = 30;
    private const HELPED = ['paid_other_method', 'paid_other_card'];

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var Config */
    private Config $config;
    /** @var CurrencyInterface */
    private CurrencyInterface $currency;

    /**
     * @param Context $context
     * @param ResourceConnection $resource
     * @param Config $config
     * @param CurrencyInterface $currency
     * @param array $data
     */
    public function __construct(Context $context, ResourceConnection $resource, Config $config, CurrencyInterface $currency, array $data = [])
    {
        parent::__construct($context, $data);
        $this->resource = $resource;
        $this->config = $config;
        $this->currency = $currency;
    }

    public function enabled(): bool
    {
        return $this->config->isAlertsEnabled();
    }

    public function quick(): string
    {
        return Alerts::quickOf((string)$this->getRequest()->getParam('quick', ''));
    }

    /**
     * @return array<string, string> quick filter => label
     */
    public function quickLabels(): array
    {
        return ['open' => (string)__('Not resolved'), 'new' => (string)__('New'), 'contacted' => (string)__('Contacted'),
            'resolved' => (string)__('Resolved'), 'all' => (string)__('All')];
    }

    /**
     * Open and contacted now; resolved in the last DAYS days, split into helped by us (paid_*) and ordered on their own,
     * with their amounts summed per currency (no conversion: the grid shows each alert in its own currency).
     *
     * @return array{open: int, contacted: int, resolved: int, helped: int, alone: int, helped_value: string, alone_value: string, days: int}
     */
    public function numbers(): array
    {
        $db = $this->resource->getConnection();
        $t = $this->resource->getTableName(Detector::TABLE);
        $now = $db->fetchPairs("SELECT status, COUNT(*) FROM $t WHERE status IN ('open', 'contacted') GROUP BY status");
        $from = gmdate('Y-m-d H:i:s', time() - self::DAYS * 86400);
        $out = ['open' => (int)($now['open'] ?? 0), 'contacted' => (int)($now['contacted'] ?? 0), 'resolved' => 0, 'helped' => 0, 'alone' => 0,
            'helped_value' => '', 'alone_value' => '', 'days' => self::DAYS];
        $sums = ['helped' => [], 'alone' => []];
        foreach ($db->fetchAll("SELECT outcome, currency, COUNT(*) n, SUM(amount) total FROM $t WHERE status = 'resolved' AND handled_at >= ? GROUP BY outcome, currency", [$from]) as $r) {
            $out['resolved'] += (int)$r['n'];
            $group = in_array($r['outcome'], self::HELPED, true) ? 'helped' : ($r['outcome'] === 'ordered_alone' ? 'alone' : null);
            if ($group !== null) {
                $out[$group] += (int)$r['n'];
                $sums[$group][(string)$r['currency']] = ($sums[$group][(string)$r['currency']] ?? 0) + (float)$r['total'];
            }
        }
        foreach ($sums as $group => $byCurrency) {
            $out[$group . '_value'] = implode(' + ', array_map(function (string $code, float $v): string {
                try {
                    return $this->currency->getCurrency($code)->toCurrency($v);
                } catch (\Throwable $e) {
                    return number_format($v, 2) . ' ' . $code;
                }
            }, array_keys($byCurrency), $byCurrency));
        }
        return $out;
    }
}
