<?php
/**
 * SMCstylus_Dashboard – Grants the cards to the roles that already see the Magento dashboard.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Setup\Patch\Data;

use Magento\Framework\Acl\Data\CacheInterface as AclCache;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use SMCstylus\Dashboard\Model\Card\Codes;

class GrantCardsToDashboardRoles implements DataPatchInterface
{
    /** @var ModuleDataSetupInterface */
    private ModuleDataSetupInterface $setup;
    /** @var AclCache */
    private AclCache $aclCache;

    /**
     * @param ModuleDataSetupInterface $setup
     * @param AclCache $aclCache
     */
    public function __construct(ModuleDataSetupInterface $setup, AclCache $aclCache)
    {
        $this->setup = $setup;
        $this->aclCache = $aclCache;
    }

    /**
     * Roles that allow Magento_Backend::dashboard get ::view, every card and the ACL tree parents; a role with
     * Magento_Backend::all already passes every check and is skipped; ::rebuild, ::config and ::about stay manual.
     *
     * @return $this
     */
    public function apply()
    {
        return $this->grantRoles($this->groupRoleIds());
    }

    /**
     * @return array<int, string> ids of every role (type G), the candidates of the grant
     */
    public function groupRoleIds(): array
    {
        $db = $this->setup->getConnection();
        return $db->fetchCol($db->select()->from($this->setup->getTable('authorization_role'), 'role_id')->where('role_type = ?', 'G'));
    }

    /**
     * A role saved in the admin between deploy and upgrade carries deny rows for our resources (Rules::saveRel
     * writes every known resource); this patch runs once at install, so no deliberate decision exists yet and
     * such a deny becomes allow. Missing rows are inserted.
     *
     * @param array $roleIds
     * @param string[]|null $resources the ACL resources to grant; null = tree parents, ::view and every card
     * @return $this
     */
    public function grantRoles(array $roleIds, ?array $resources = null)
    {
        $db = $this->setup->getConnection();
        $ruleTable = $this->setup->getTable('authorization_rule');
        $grant = $resources ?? array_merge(
            ['SMCstylus_MainCore::root', 'SMCstylus_Dashboard::root', 'SMCstylus_Dashboard::view'],
            array_map(static fn(string $code) => 'SMCstylus_Dashboard::card_' . $code, Codes::ALL)
        );
        foreach ($roleIds as $roleId) {
            $allowed = $db->fetchCol(
                $db->select()->from($ruleTable, 'resource_id')->where('role_id = ?', $roleId)
                    ->where('permission = ?', 'allow')
                    ->where('resource_id IN (?)', ['Magento_Backend::dashboard', 'Magento_Backend::all'])
            );
            if (!in_array('Magento_Backend::dashboard', $allowed, true) || in_array('Magento_Backend::all', $allowed, true)) {
                continue;
            }
            $db->update($ruleTable, ['permission' => 'allow'], ['role_id = ?' => $roleId, 'resource_id IN (?)' => $grant]);
            $have = $db->fetchCol(
                $db->select()->from($ruleTable, 'resource_id')->where('role_id = ?', $roleId)->where('resource_id IN (?)', $grant)
            );
            foreach (array_diff($grant, $have) as $resource) {
                $db->insert($ruleTable, [
                    'role_id' => $roleId, 'resource_id' => $resource, 'privileges' => null, 'permission' => 'allow',
                ]);
            }
        }
        $this->aclCache->clean();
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
