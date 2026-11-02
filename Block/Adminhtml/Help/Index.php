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
                    (string)__('Target: Monthly shows the sales of this month against its target, with a forecast at the current pace; Annual shows every month of the year with its target, its sales and the percentage reached. Targets are set per year and month in the configuration; a month without its own target uses the default monthly target.'),
                    (string)__('Target, By store: the whole shop or one store view with its target, sales and percentage for this month and this year. The configuration chooses which ones are offered (Stores in the By Store Tab); pick one with the buttons, or the list when there are more than five. A store view gets its own targets when they are set on its scope in the configuration, otherwise it uses those of its website or the default ones.'),
                    (string)__('Worth knowing: orders stuck in a status, searches with no result, stock running out, products taking off and abandoned carts, each with a link.'),
                    (string)__('Order flow: the orders in each status, how many are older than the limit, the time from order to shipment and the slowest stage.'),
                    (string)__('Where you sell: a map of the shipping countries. Zoom with the mouse wheel, drag to move, double click to go back.'),
                    (string)__('Critical stock, when customers buy (weekday and hour), live activity with a refresh button and store health (cron, indexers, cache, error reports and the SMCstylus modules that are installed).'),
                    (string)__('Critical stock is the quantity Magento can still sell: the quantity in the sources minus what open orders reserve. A reservation is released only when its order is shipped (a Magento shipment) or canceled, so a shop that never creates shipments sees it go below zero. The line under each product shows both numbers.'),
                    (string)__('Last orders, bestsellers, most viewed, new and top customers and search terms: each list has a chart of its amounts, conversion or results at the bottom of the card.'),
                    (string)__('Money, Catalog, Audience and To do: coupons, refunds, payment and shipping methods, customer groups, top categories, products without sales, reviews to approve, new and returning customers, newsletter, top cities, paid orders not shipped and open returns.'),
                    (string)__('Paid, not shipped lists invoiced orders without a shipment after two days. A shop that moves its orders through statuses instead of shipments lists those statuses under Order Flow > Statuses That Need No Shipping, and those orders leave the list. Each row shows the payment date and how many whole days ago it was. Orders paid longer ago than Paid, Not Shipped: Ignore Orders Older Than (days) are left out and only counted under the list.'),
                    (string)__('In the funnels, the line under a step says which share of the step above went on, for example 60% of “Opened the cart”.'),
                    (string)__('The icon in the bottom corner of a card says where its data comes from: Magento, Google Analytics or Cloudflare; hover it for the name.'),
                    (string)__('Traffic (Google Analytics): conversion of each channel and campaign (purchases per session) and a Products tab with how often each product was viewed, added to the cart and bought, and its revenue.'),
                    (string)__('Cloudflare, URLs tab: the most requested addresses, the addresses answered “not found” (404) and those answered with a server error (5xx), over at most the last 30 days.'),
                ]],
            ]],
            ['id' => 'currency', 'title' => (string)__('3. Currency'), 'blocks' => [
                $p('Every amount is converted from the base currency of its store at the rate of the order day. Rates come from the European Central Bank (history included, fetched daily), from the Magento currency rates or from a manual list. When a rate is missing the card says which currency was left out.'),
            ]],
            ['id' => 'customise', 'title' => (string)__('4. Customise'), 'blocks' => [
                $p('Customise opens a panel with five themes, the frame or full-screen layout, animations, the live feed and a switch for every card. The choices are saved for each admin user.'),
                $p('Arrange cards lets you drag the cards where you want them; press Done to keep the order. It is saved for each admin user, like the theme. Customise > Reset the card order brings back the default order.'),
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
