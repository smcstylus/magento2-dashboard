<?php
/**
 * SMCstylus_Dashboard – Help page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Block\Adminhtml\Help;

use SMCstylus\MainCore\Block\Adminhtml\AbstractHelp;

class Index extends AbstractHelp
{
    /**
     * @inheritdoc
     */
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_Dashboard';
    }

    /**
     * @inheritdoc
     */
    public function getIconClass(): string
    {
        return 'ri-dashboard-3-line';
    }

    /**
     * @inheritdoc
     */
    public function getConfigUrl(): ?string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_dashboard']);
    }

    /**
     * @inheritdoc
     */
    public function getAboutUrl(): ?string
    {
        return $this->getUrl('smcdashboard/about/index');
    }

    /**
     * @inheritdoc
     */
    public function getDocSections(): array
    {
        $p = static fn(string $text): array => ['type' => 'p', 'text' => (string)__($text)];
        return [
            ['id' => 'overview', 'title' => (string)__('1. Overview'), 'blocks' => [
                $p('The dashboard replaces the Magento dashboard and opens after login. Everything the Magento dashboard showed is here: lifetime sales, average order, revenue, tax, shipping and quantity, the orders and amounts chart, last orders, bestsellers, most viewed products, new and top customers, last and top search terms.'),
                $p('At the top choose the period (24 hours to 2 years), one store or all stores, and the currency every amount is shown in. Each card loads on its own and shows the time of the data it is based on.'),
            ]],
            ['id' => 'cards', 'title' => (string)__('2. Cards'), 'blocks' => [
                ['type' => 'ul', 'items' => [
                    (string)__('Monthly target: sales of the month against the target set in the configuration, with a forecast at the current pace.'),
                    (string)__('Worth knowing: orders stuck in a status, searches with no result, stock running out, products taking off and abandoned carts, each with a link.'),
                    (string)__('Order flow: the orders in each status, how many are older than the limit, the time from order to shipment and the slowest stage.'),
                    (string)__('Where you sell: a map of the shipping countries. Zoom with the mouse wheel, drag to move, double click to go back.'),
                    (string)__('Critical stock, when customers buy (weekday and hour), live activity and store health (cron, indexers, cache, error reports and the SMCstylus modules that are installed).'),
                    (string)__('Money, Catalog, Audience and To do: coupons, refunds, payment and shipping methods, customer groups, top categories, products without sales, reviews to approve, new and returning customers, newsletter, top cities, paid orders not shipped and open returns.'),
                ]],
            ]],
            ['id' => 'currency', 'title' => (string)__('3. Currency'), 'blocks' => [
                $p('Every amount is converted from the base currency of its store at the rate of the order day. Rates come from the European Central Bank (history included, fetched daily), from the Magento currency rates or from a manual list. When a rate is missing the card says which currency was left out.'),
            ]],
            ['id' => 'customise', 'title' => (string)__('4. Customise'), 'blocks' => [
                $p('Customise opens a panel with five themes, the frame or full-screen layout, animations, the live feed and a switch for every card. The choices are saved for each admin user.'),
            ]],
            ['id' => 'roles', 'title' => (string)__('5. Roles'), 'blocks' => [
                $p('Every card is a permission under System > Permissions > User Roles > SMCstylus Modules > Dashboard. A role sees only the cards it is allowed; the others are not loaded at all. Roles that could see the Magento dashboard received every card at installation.'),
            ]],
            ['id' => 'statistics', 'title' => (string)__('6. Statistics'), 'blocks' => [
                $p('Amounts come from daily statistics kept by the module. Cron updates them every 15 minutes and once a night; Recalculate does it at once. After installation run bin/magento smcdashboard:rebuild --rates once.'),
                ['type' => 'warn', 'text' => (string)__('A setting changed with bin/magento config:set reaches the menu after bin/magento cache:clean config block_html. Saving it in the admin does that by itself.')],
            ]],
        ];
    }
}
