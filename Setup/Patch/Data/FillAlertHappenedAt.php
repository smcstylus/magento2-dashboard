<?php
/**
 * SMCstylus_Dashboard – Fills happened_at of the alerts saved before 1.16.0 (context "at" from 1.15.1, else detection).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use SMCstylus\Dashboard\Model\Alert\Detector;

class FillAlertHappenedAt implements DataPatchInterface
{
    /** @var ModuleDataSetupInterface */
    private ModuleDataSetupInterface $setup;

    /**
     * @param ModuleDataSetupInterface $setup
     */
    public function __construct(ModuleDataSetupInterface $setup)
    {
        $this->setup = $setup;
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $db = $this->setup->getConnection();
        $t = $this->setup->getTable(Detector::TABLE);
        foreach ($db->fetchPairs("SELECT alert_id, context FROM $t WHERE happened_at IS NULL") as $id => $context) {
            $at = json_decode((string)$context, true)['at'] ?? '';
            $db->update($t, ['happened_at' => new \Zend_Db_Expr(is_string($at) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $at)
                ? $db->quote($at) : 'detected_at')], ['alert_id = ?' => (int)$id]);
        }
        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
