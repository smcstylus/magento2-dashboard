<?php
/**
 * SMCstylus_Dashboard – Shop health: cron, indexers, cache, error reports and the status of other SMCstylus modules.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Module\Manager as ModuleManager;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;

class Health extends AbstractCard
{
    private const CRON_OK_MINUTES = 15;
    private const CRON_WARN_MINUTES = 60;
    private const ERRORS_WARN_BELOW = 10;
    private const FEED_OK_HOURS = 48;

    /** @var ModuleManager */
    private ModuleManager $modules;
    /** @var TypeListInterface */
    private TypeListInterface $cacheTypes;
    /** @var DirectoryList */
    private DirectoryList $dirs;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param ModuleManager $moduleManager
     * @param TypeListInterface $cacheTypes
     * @param DirectoryList $dirs
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        ModuleManager $moduleManager,
        TypeListInterface $cacheTypes,
        DirectoryList $dirs
    ) {
        parent::__construct($resource, $periods);
        $this->modules = $moduleManager;
        $this->cacheTypes = $cacheTypes;
        $this->dirs = $dirs;
    }

    public function code(): string
    {
        return 'health';
    }

    public function data(Filter $filter, array $params): array
    {
        $db = $this->resource->getConnection();
        $now = $filter->now->getTimestamp();
        $rows = [];

        $last = $db->fetchOne('SELECT MAX(executed_at) FROM ' . $this->table('cron_schedule'));
        $ts = $last ? (int)strtotime($last . ' UTC') : null;
        $age = $ts === null ? null : max(0, intdiv($now - $ts, 60));
        $rows[] = $this->row('cron', $age === null ? 'error' : ($age < self::CRON_OK_MINUTES ? 'ok' : ($age < self::CRON_WARN_MINUTES ? 'warn' : 'error')), $age, $ts);

        $invalid = (int)$db->fetchOne('SELECT COUNT(*) FROM ' . $this->table('indexer_state') . " WHERE status = 'invalid'");
        $rows[] = $this->row('indexers', $invalid === 0 ? 'ok' : 'warn', $invalid, null);

        $stale = count($this->cacheTypes->getInvalidated());
        $rows[] = $this->row('cache', $stale === 0 ? 'ok' : 'warn', $stale, null);

        $reports = $this->reportFiles($now);
        $rows[] = $this->row('errors_24h', $reports === 0 ? 'ok' : ($reports < self::ERRORS_WARN_BELOW ? 'warn' : 'error'), $reports, null);

        if ($this->has('SMCstylus_CronManager', 'smcstylus_cron_incident')) {
            $open = (int)$db->fetchOne('SELECT COUNT(*) FROM ' . $this->table('smcstylus_cron_incident') . ' WHERE resolved_at IS NULL');
            $rows[] = $this->row('cron_manager', $open === 0 ? 'ok' : 'warn', $open, null);
        }
        if ($this->has('SMCstylus_JsGuard', 'smcstylus_jsguard_incident')) {
            // optional rows never go beyond warn; an open incident = a guarded file changed and nobody has restored or accepted it yet
            $open = (int)$db->fetchOne('SELECT COUNT(*) FROM ' . $this->table('smcstylus_jsguard_incident') . " WHERE status = 'open'");
            $rows[] = $this->row('js_guard', $open === 0 ? 'ok' : 'warn', $open, null);
        }
        if ($this->has('SMCstylus_ProductFeed', 'smcstylus_product_feed')) {
            $pub = $db->fetchOne('SELECT MAX(published_at) FROM ' . $this->table('smcstylus_product_feed'));
            $ts = $pub ? (int)strtotime($pub . ' UTC') : null;
            $rows[] = $this->row('product_feed', $ts !== null && $now - $ts < self::FEED_OK_HOURS * 3600 ? 'ok' : 'warn', null, $ts);
        }
        return ['rows' => $rows];
    }

    private function row(string $key, string $status, ?int $value, ?int $at): array
    {
        return ['key' => $key, 'status' => $status, 'value' => $value, 'at' => $at === null ? null : gmdate('Y-m-d\TH:i:s\Z', $at)];
    }

    private function has(string $module, string $table): bool
    {
        return $this->modules->isEnabled($module) && $this->resource->getConnection()->isTableExists($this->table($table));
    }

    private function reportFiles(int $now): int
    {
        $n = 0;
        foreach (glob($this->dirs->getPath(DirectoryList::VAR_DIR) . '/report/*') ?: [] as $file) {
            $n += is_file($file) && (int)filemtime($file) >= $now - 86400 ? 1 : 0;
        }
        return $n;
    }
}
