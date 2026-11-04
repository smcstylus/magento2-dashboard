<?php
/**
 * SMCstylus_Dashboard – 1.8.0: the Reviews card and the moved catalog tabs follow the old Catalog card, the active carts
 * follow the Live card.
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

class GrantReviewsAndCarts implements DataPatchInterface
{
    /** resource a role must allow => resources it gets */
    private const FOLLOW = [
        // the Catalog card is gone: its pending reviews are the Reviews card, its two other tabs moved to the lists card (::card_products)
        'SMCstylus_Dashboard::card_catalog' => ['SMCstylus_Dashboard::card_reviews', 'SMCstylus_Dashboard::card_products'],
        'SMCstylus_Dashboard::card_live' => ['SMCstylus_Dashboard::active_carts'],
    ];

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
     * @return $this
     */
    public function apply()
    {
        $db = $this->setup->getConnection();
        return $this->grantRoles($db->fetchCol(
            $db->select()->from($this->setup->getTable('authorization_role'), 'role_id')->where('role_type = ?', 'G')
        ));
    }

    /**
     * A role that allows the source resource gets the new ones (a deny row written by a role save between deploy and upgrade
     * becomes allow, as in the earlier grants); then the rows of the removed ::card_catalog are dropped.
     *
     * @param array $roleIds
     * @return $this
     */
    public function grantRoles(array $roleIds)
    {
        $db = $this->setup->getConnection();
        $rules = $this->setup->getTable('authorization_rule');
        foreach ($roleIds as $roleId) {
            $allowed = $db->fetchCol($db->select()->from($rules, 'resource_id')->where('role_id = ?', $roleId)
                ->where('permission = ?', 'allow')->where('resource_id IN (?)', array_keys(self::FOLLOW)));
            $grant = array_values(array_unique(array_merge([], ...array_map(static fn($r) => self::FOLLOW[$r], $allowed))));
            if (!$grant) {
                continue;
            }
            $db->update($rules, ['permission' => 'allow'], ['role_id = ?' => $roleId, 'resource_id IN (?)' => $grant]);
            $have = $db->fetchCol($db->select()->from($rules, 'resource_id')->where('role_id = ?', $roleId)->where('resource_id IN (?)', $grant));
            foreach (array_diff($grant, $have) as $resource) {
                $db->insert($rules, ['role_id' => $roleId, 'resource_id' => $resource, 'privileges' => null, 'permission' => 'allow']);
            }
        }
        if ($roleIds) {
            $db->delete($rules, ['role_id IN (?)' => $roleIds, 'resource_id = ?' => 'SMCstylus_Dashboard::card_catalog']);
        }
        $this->aclCache->clean();
        return $this;
    }

    public static function getDependencies(): array
    {
        return [GrantExtraCards::class];
    }

    public function getAliases(): array
    {
        return [];
    }
}
