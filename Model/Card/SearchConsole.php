<?php
/**
 * SMCstylus_Dashboard – Search Console: what SMCstylus_SeoLite pulled from Google Search Console (clicks, impressions,
 * CTR, position; top pages, opportunities, top queries), for all store views or one.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Store\Model\ScopeInterface;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Query\StoreScope;

class SearchConsole extends AbstractCard
{
    public const MODULE = 'SMCstylus_SeoLite';
    /** The SeoLite page this card summarises: whoever may not open it does not get the card either. */
    public const SEOLITE_ACL = 'SMCstylus_SeoLite::search_console';
    private const TABLE = 'smcstylus_seolite_gsc';
    private const LIMIT = 20;
    /** SeoLite's settings, read by path: the Dashboard must not need SeoLite's classes (it works without the module). */
    private const ON_PATH = 'smc_seolite/search_console/enabled';
    private const CTR_PATH = 'smc_seolite/search_console/opportunity_ctr';
    /** Same rule as SeoLite's "Opportunity" filter: position 5 to 20, CTR under the setting (2 % by default). */
    private const OPP_FROM = 5;
    private const OPP_TO = 20;

    /** @var ModuleManager */
    private ModuleManager $modules;
    /** @var AuthorizationInterface */
    private AuthorizationInterface $authorization;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var StoreScope */
    private StoreScope $scope;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param ModuleManager $moduleManager
     * @param AuthorizationInterface $authorization
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreScope $scope
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        ModuleManager $moduleManager,
        AuthorizationInterface $authorization,
        ScopeConfigInterface $scopeConfig,
        StoreScope $scope
    ) {
        parent::__construct($resource, $periods);
        $this->modules = $moduleManager;
        $this->authorization = $authorization;
        $this->scopeConfig = $scopeConfig;
        $this->scope = $scope;
    }

    public function code(): string
    {
        return 'gsc';
    }

    /**
     * Only with SeoLite enabled (its table exists) and for users who may open its Search Console page.
     */
    public function isAvailable(): bool
    {
        return $this->modules->isEnabled(self::MODULE) && $this->authorization->isAllowed(self::SEOLITE_ACL)
            && $this->resource->getConnection()->isTableExists($this->table(self::TABLE));
    }

    /**
     * The card's own store choice (param "store", 0 = all), not the dashboard's store filter or period: the data is
     * SeoLite's last 28-day pull.
     */
    public function data(Filter $filter, array $params): array
    {
        $tab = $this->tab($params, ['pages', 'opportunities', 'queries']);
        $stores = $this->stores();
        $out = ['tab' => $tab, 'stores' => $stores, 'store' => 0];
        if (!$stores) {
            return $out + ['empty' => 'gsc_off'];
        }
        $ids = array_column($stores, 'id');
        $pick = (int)($params['store'] ?? 0);
        $out['store'] = in_array($pick, $ids, true) ? $pick : 0;
        $in = ' AND g.store_id IN (' . implode(',', $out['store'] ? [$out['store']] : $ids) . ')';
        $db = $this->resource->getConnection();
        $from = ' FROM ' . $this->table(self::TABLE) . ' g';
        $tot = $db->fetchRow(
            'SELECT SUM(g.clicks) clicks, SUM(g.impressions) impressions, SUM(g.position * g.impressions) pos_w, MAX(g.fetched_at) fetched_at'
            . $from . " WHERE g.query = ''" . $in
        );
        if (!$tot || $tot['fetched_at'] === null) {
            return $out + ['empty' => 'gsc_not_fetched'];
        }
        $clicks = (int)$tot['clicks'];
        $impr = (int)$tot['impressions'];
        // SeoLite pulls the 28 days ending 3 days before the pull, in Google's (Pacific) dates
        $end = (new \DateTimeImmutable($tot['fetched_at'], new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone('America/Los_Angeles'))->modify('-3 days');
        $ctr = $this->opportunityCtr();
        $opp = ' AND g.position BETWEEN ' . self::OPP_FROM . ' AND ' . self::OPP_TO . ' AND g.ctr < ' . $ctr;
        $out += [
            'totals' => [
                'clicks' => $clicks, 'impressions' => $impr,
                'ctr_pct' => $impr ? round($clicks / $impr * 100, 2) : 0.0,
                'position' => $impr ? round((float)$tot['pos_w'] / $impr, 1) : 0.0,
            ],
            'opportunities' => (int)$db->fetchOne('SELECT COUNT(*)' . $from . " WHERE g.query = ''" . $in . $opp),
            'opportunity_ctr_pct' => round($ctr * 100, 2),
            'fetched_at' => $this->isoUtc((string)$tot['fetched_at']),
            'from' => $end->modify('-27 days')->format('Y-m-d'),
            'to' => $end->format('Y-m-d'),
        ];
        if ($tab === 'queries') {
            $rows = $db->fetchAll(
                'SELECT MIN(g.query) query, SUM(g.clicks) clicks, SUM(g.impressions) impressions, SUM(g.position * g.impressions) pos_w'
                . $from . " WHERE g.query <> ''" . $in . ' GROUP BY g.query_hash ORDER BY clicks DESC, impressions DESC LIMIT ' . self::LIMIT
            );
            $out['rows'] = array_map(static function (array $r) {
                $i = (int)$r['impressions'];
                return [
                    'query' => (string)$r['query'], 'clicks' => (int)$r['clicks'], 'impressions' => $i,
                    'ctr_pct' => $i ? round((int)$r['clicks'] / $i * 100, 2) : 0.0, 'position' => $i ? round((float)$r['pos_w'] / $i, 1) : 0.0,
                ];
            }, $rows);
            return $out;
        }
        $order = $tab === 'opportunities' ? 'g.impressions DESC, g.clicks DESC' : 'g.clicks DESC, g.impressions DESC';
        $rows = $db->fetchAll(
            'SELECT g.page_url, g.entity_type, g.store_id, g.clicks, g.impressions, g.ctr, g.position, s.code store_code' . $from
            . ' LEFT JOIN ' . $this->table('store') . " s ON s.store_id = g.store_id WHERE g.query = ''" . $in
            . ($tab === 'opportunities' ? $opp : '') . " ORDER BY $order, g.id LIMIT " . self::LIMIT
        );
        $out['rows'] = array_map(static fn(array $r) => [
            'url' => (string)$r['page_url'], 'type' => (string)$r['entity_type'], 'store_code' => (string)$r['store_code'],
            'clicks' => (int)$r['clicks'], 'impressions' => (int)$r['impressions'],
            'ctr_pct' => round((float)$r['ctr'] * 100, 2), 'position' => round((float)$r['position'], 1),
            'opportunity' => (float)$r['position'] >= self::OPP_FROM && (float)$r['position'] <= self::OPP_TO && (float)$r['ctr'] < $ctr,
        ], $rows);
        return $out;
    }

    /**
     * Active store views with SeoLite's Search Console switch on (SeoLite shows only those; rows of a store view switched
     * off stay in its table until the next pull).
     *
     * @return list<array{id: int, code: string, name: string}>
     */
    private function stores(): array
    {
        $out = [];
        foreach ($this->scope->stores() as $s) {
            if ($this->scopeConfig->isSetFlag(self::ON_PATH, ScopeInterface::SCOPE_STORE, $s['id'])) {
                $out[] = ['id' => $s['id'], 'code' => $s['code'], 'name' => $s['name']];
            }
        }
        return $out;
    }

    /**
     * SeoLite's "Opportunity" CTR limit as a fraction, with SeoLite's default and bounds.
     */
    private function opportunityCtr(): float
    {
        $v = str_replace(',', '.', trim((string)$this->scopeConfig->getValue(self::CTR_PATH)));
        return min(is_numeric($v) && (float)$v >= 0 ? (float)$v : 2.0, 100.0) / 100;
    }
}
