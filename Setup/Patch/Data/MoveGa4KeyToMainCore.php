<?php
/**
 * SMCstylus_Dashboard – Moves the GA4 service-account key to the key MainCore shares with every SMCstylus module (1.11.0).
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
use SMCstylus\MainCore\Model\Google\ServiceAccountKey;

class MoveGa4KeyToMainCore implements DataPatchInterface
{
    public const OLD_PATH = 'smc_dashboard/integrations/ga4_credentials';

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
     * The stored (encrypted) value is copied as it is: same Magento crypt key, nothing is decrypted. The MainCore key
     * is default scope only: the source is the default value, else the first non-empty value of another scope
     * (websites before stores, lowest id first). A key already saved in MainCore wins. Removed afterwards: the
     * default row, empty rows and the row that was copied; any other non-default value stays (never lost).
     *
     * @return $this
     */
    public function apply()
    {
        $db = $this->setup->getConnection();
        $table = $this->setup->getTable('core_config_data');
        $rows = $db->fetchAll(
            $db->select()->from($table, ['config_id', 'scope', 'scope_id', 'value'])->where('path = ?', self::OLD_PATH)
                ->order(new \Zend_Db_Expr("FIELD(scope, 'default', 'websites', 'stores')"))->order('scope_id')
        );
        $source = null;
        foreach ($rows as $row) {
            if ((string)$row['value'] !== '') {
                $source = $row;
                break;
            }
        }
        $current = (string)$db->fetchOne(
            $db->select()->from($table, 'value')->where('path = ?', ServiceAccountKey::PATH)
                ->where('scope = ?', 'default')->where('scope_id = ?', 0)
        );
        $copied = null;
        if ($source !== null && $current === '') {
            $db->insertOnDuplicate(
                $table,
                ['scope' => 'default', 'scope_id' => 0, 'path' => ServiceAccountKey::PATH, 'value' => $source['value']],
                ['value']
            );
            $copied = (int)$source['config_id'];
        }
        $drop = [];
        foreach ($rows as $row) {
            if ($row['scope'] === 'default' || (string)$row['value'] === '' || (int)$row['config_id'] === $copied) {
                $drop[] = (int)$row['config_id'];
            }
        }
        if ($drop) {
            $db->delete($table, ['config_id IN (?)' => $drop]);
        }
        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
