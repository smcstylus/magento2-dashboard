<?php
/**
 * SMCstylus_Dashboard – Grants the Search Console card (1.12.0) to the roles that already see the dashboard; the card still needs SeoLite and its Search Console permission.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Setup\Patch\Data;

use Magento\Framework\Setup\Patch\DataPatchInterface;

class GrantSearchConsoleCard implements DataPatchInterface
{
    private const CARDS = ['gsc'];

    /** @var GrantCardsToDashboardRoles */
    private GrantCardsToDashboardRoles $grants;

    /**
     * @param GrantCardsToDashboardRoles $grants
     */
    public function __construct(GrantCardsToDashboardRoles $grants)
    {
        $this->grants = $grants;
    }

    /**
     * Same rule as the first grant (role allows Magento_Backend::dashboard and not ::all; a deny row becomes allow), for the
     * Search Console card only: ::view, the tree parents and every other resource are left as the role has them.
     *
     * @return $this
     */
    public function apply()
    {
        return $this->grantRoles($this->grants->groupRoleIds());
    }

    /**
     * @param array $roleIds
     * @return $this
     */
    public function grantRoles(array $roleIds)
    {
        $this->grants->grantRoles($roleIds, array_map(static fn(string $code) => 'SMCstylus_Dashboard::card_' . $code, self::CARDS));
        return $this;
    }

    public static function getDependencies(): array
    {
        return [GrantCardsToDashboardRoles::class];
    }

    public function getAliases(): array
    {
        return [];
    }
}
