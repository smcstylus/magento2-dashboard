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
                    (string)__('Target: Monthly shows the sales of this month against its target, with a forecast at the current pace; Annual shows every month of the year with its target, its sales and the percentage reached. Targets are set per year and month in the configuration; a month without its own target uses the default monthly target. Monthly and By store also show the year so far and a 12-month chart of target against sales beside the ring; on By store the store picker sits in the card\'s title row.'),
                    (string)__('Target, By store: the whole shop or one store view, drawn like the Monthly tab (target, sales, percentage, days left and forecast of this month), with this year below. The configuration chooses which ones are offered (Stores in the By Store Tab); pick one with the buttons, or the list when there are more than five. A store view gets its own targets when they are set on its scope in the configuration, otherwise it uses those of its website or the default ones.'),
                    (string)__('Worth knowing: orders stuck in a status, searches with no result, stock running out, products taking off and abandoned carts, each with a link.'),
                    (string)__('Order flow: the orders in each status, how many are older than the limit, the time from order to shipment and the slowest stage.'),
                    (string)__('Where you sell: a map of the shipping countries. Zoom with the mouse wheel, drag to move, double click to go back.'),
                    (string)__('Critical stock, when customers buy (weekday and hour), live activity with a refresh button and store health (cron, indexers, cache, error reports and the SMCstylus modules that are installed).'),
                    (string)__('Critical stock is the quantity Magento can still sell: the quantity in the sources minus what open orders reserve. A reservation is released only when its order is shipped (a Magento shipment) or canceled, so a shop that never creates shipments sees it go below zero. The line under each product shows both numbers.'),
                    (string)__('Last orders, bestsellers, most viewed, top categories, products without sales in 90 days, new and top customers and search terms: each list has a chart of its amounts, conversion, results or days without a sale at the bottom of the card.'),
                    (string)__('In the product lists the name opens the product page on the shop (the chosen store view, or the default store view of the product\'s website when all stores are shown) and the pencil on the right opens the product in the admin.'),
                    (string)__('Money, Reviews, Audience and To do: coupons, refunds, payment and shipping methods, customer groups, exchange rates, reviews to approve and scores per store, new and returning customers, newsletter, top cities, paid orders not shipped and open returns.'),
                    (string)__('Now, Active carts: click the number to open the carts. On the left the carts with products, newest first, of the stores chosen at the top (the last 30 minutes, like the number, or 24 hours, 7 or 30 days), with a search by name or e-mail; on the right the chosen cart: products, totals, customer account or guest, the addresses (phone shown by its last three digits), the shipping and payment methods, the coupon and how far the checkout went (cart, e-mail, address, shipping, payment).'),
                    (string)__('Now, list of events: every event of the last 24 hours (new orders, failed payments, new customers, abandoned carts and reviews) of the stores chosen at the top. The chips above it filter by type and show how many each type has; the list sorts newest or oldest first. It fills the card, never shorter than Customise > Visible rows, and scrolls beyond it; Load more brings the next ones, up to Customise > Maximum rows (All stops at 1,000). While the newest come first, new events appear at the top; otherwise a “new” button reloads the list. An order opens its page and a review its pop-up; a new customer shows only the first name and the initial of the last name, abandoned carts only their number and value.'),
                    (string)__('Money, Today (the first tab): every product sold today, from midnight in the store\'s time zone, in the stores chosen at the top, newest first. Each row shows the country of the shipping address (the billing one for virtual orders) with its flag, the buyer — first name and the initial of the last name, linked to the customer in the admin, or “Guest” — with the order number below, the customer group, the product (its page on the shop; the pencil opens it in the admin) with its SKU, the quantity and the amount: the row total with tax minus the discount, in the dashboard currency (hover it to see it in the order currency). A configurable or bundle product counts once; canceled orders are left out. Under the list: the subtotal, quantity and number of orders of the whole day. The list uses the same Customise > Visible rows and Maximum rows as the Now list.'),
                    (string)__('Reviews, To approve: click a review to edit it in a pop-up (status, store views, nickname, summary, text and ratings), approve it or delete it; the arrow at the end opens the Magento review page. With SMCstylus Reviews installed the pop-up also shows the shop reply with “notify the author”, the verified buyer mark, the helpful votes and the photos, which can be deleted.'),
                    (string)__('Reviews, Scores per store: for all the stores together and for each store view, the average stars, how many reviews are approved and how many wait, the spread from 1 to 5 stars and the date of the last review; with SMCstylus Reviews also the share answered by the shop, with photos and from verified buyers.'),
                    (string)__('Money, Exchange rates: the rate per 1 EUR the dashboard uses for each currency of the stores, its day and source, the change in 30 days and a line of those days. A manual rate is marked: it changes only when someone edits it in the settings.'),
                    (string)__('Paid, not shipped lists invoiced orders without a shipment after two days. A shop that moves its orders through statuses instead of shipments lists those statuses under Order Flow > Statuses That Need No Shipping, and those orders leave the list. Each row shows the payment date and how many whole days ago it was. Orders paid longer ago than Paid, Not Shipped: Ignore Orders Older Than (days) are left out and only counted under the list.'),
                    (string)__('To do, Customers to help: every 15 minutes the cron lists the customers who got stuck (at payment, without a delivery price, an order that did not go through, a confirmation e-mail not sent or a payment not confirmed), with what happened, the probable cause and how to help. Click one to see what was in the cart and to mark it as contacted or resolved, with an outcome and a note; Dashboard > Customers to help lists every alert with filters and search, and the icon beside each alert opens it on its own page. The tab and its permission are not granted automatically: administrators see it; for other roles, grant Customers to help (and Mark alerts as contacted or resolved) in the role\'s resources under System > Permissions > User Roles. Stores > Configuration > SMCstylus > Dashboard > Customers to Help sets the delays and, under Customers Not Subscribed to the Newsletter, whether those customers can be marked as contacted (Warn only) or not (Block contact and mask data).'),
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
                $p('For the Now card and Money › Today, Customise also sets the minimum number of rows their lists show (8, 15 or 20; the lists grow with the card and scroll beyond it) and how many rows they load at most (8, 20, 50, 100 or All); the Now card\'s type filter and sort are remembered as well.'),
                $p('Arrange cards lets you drag the cards where you want them; press Done to keep the order. It is saved for each admin user, like the theme. Customise > Reset the card order brings back the default order.'),
            ]],
            ['id' => 'roles', 'title' => (string)__('5. Roles'), 'blocks' => [
                $p('Every card is a permission under System > Permissions > User Roles > SMCstylus Modules > Dashboard. A role sees only the cards it is allowed; the others are not loaded at all. Roles that could see the Magento dashboard received every card at installation.'),
                $p('Active carts has its own permission under the Live activity card; the review pop-up needs the Reviews card and Magento\'s Marketing > All Reviews permission. Version 1.8.0 gave the Reviews card and the lists card to the roles that had the Catalog card, and the active carts to those with the Live card.'),
            ]],
            ['id' => 'statistics', 'title' => (string)__('6. Statistics'), 'blocks' => [
                $p('Amounts come from daily statistics kept by the module. Cron updates them every 15 minutes and once a night; Recalculate does it at once. After installation run bin/magento smcdashboard:rebuild --rates once.'),
                ['type' => 'warn', 'text' => (string)__('A setting changed with bin/magento config:set reaches the menu after bin/magento cache:clean config block_html. Saving it in the admin does that by itself.')],
            ]],
        ];
    }
}
