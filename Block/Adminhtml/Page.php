<?php
/**
 * SMCstylus_Dashboard – Dashboard page block.
 *
 * Builds the configuration the dashboard script starts from: endpoints, the user's settings, stores,
 * currencies, the cards this user may see and the interface texts.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Backend\ViewModel\ChartDisabled;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\FlagManager;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Serialize\Serializer\Json;
use SMCstylus\Dashboard\Model\Card\CardPool;
use SMCstylus\Dashboard\Model\Card\Codes;
use SMCstylus\Dashboard\Model\Card\SearchConsole;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Prefs;
use SMCstylus\Dashboard\Model\Query\StoreScope;

class Page extends Template
{
    private const LAST_RUN_FLAG = 'smcstylus_dashboard_last_run';

    /** @var ChartDisabled */
    private ChartDisabled $chartDisabled;

    /** @var Prefs */
    private Prefs $prefs;

    /** @var StoreScope */
    private StoreScope $storeScope;

    /** @var CardPool */
    private CardPool $cardPool;

    /** @var Config */
    private Config $config;

    /** @var FlagManager */
    private FlagManager $flags;

    /** @var ResolverInterface */
    private ResolverInterface $localeResolver;

    /** @var Json */
    private Json $json;

    /** @var AuthSession */
    private AuthSession $authSession;

    /** @var ResourceConnection */
    private ResourceConnection $resourceConnection;

    /** @var ModuleManager */
    private ModuleManager $moduleManager;

    /**
     * @param Context $context
     * @param ChartDisabled $chartDisabled
     * @param Prefs $prefs
     * @param StoreScope $storeScope
     * @param CardPool $cardPool
     * @param Config $config
     * @param FlagManager $flags
     * @param ResolverInterface $localeResolver
     * @param Json $json
     * @param AuthSession $authSession
     * @param ResourceConnection $resourceConnection
     * @param ModuleManager $moduleManager
     * @param array $data
     */
    public function __construct(
        Context $context,
        ChartDisabled $chartDisabled,
        Prefs $prefs,
        StoreScope $storeScope,
        CardPool $cardPool,
        Config $config,
        FlagManager $flags,
        ResolverInterface $localeResolver,
        Json $json,
        AuthSession $authSession,
        ResourceConnection $resourceConnection,
        ModuleManager $moduleManager,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->chartDisabled = $chartDisabled;
        $this->prefs = $prefs;
        $this->storeScope = $storeScope;
        $this->cardPool = $cardPool;
        $this->config = $config;
        $this->flags = $flags;
        $this->localeResolver = $localeResolver;
        $this->json = $json;
        $this->authSession = $authSession;
        $this->resourceConnection = $resourceConnection;
        $this->moduleManager = $moduleManager;
    }

    /**
     * Magento's "Enable Charts" setting.
     */
    public function chartsEnabled(): bool
    {
        return $this->chartDisabled->isChartEnabled();
    }

    /**
     * Where to switch charts on.
     */
    public function chartsConfigUrl(): string
    {
        return $this->chartDisabled->getConfigUrl();
    }

    /**
     * Link to Adobe Advanced Reporting, only when the module is enabled, the subscription is on and the user may open it.
     */
    public function analyticsUrl(): ?string
    {
        return $this->moduleManager->isEnabled('Magento_Analytics') && $this->_authorization->isAllowed('Magento_Analytics::analytics')
            && $this->_scopeConfig->isSetFlag('analytics/subscription/enabled')
            ? $this->getUrl('analytics/reports/show') : null;
    }

    /**
     * Settings of the current admin user (theme and layout are applied server-side to avoid a flash).
     */
    public function userPrefs(): array
    {
        return $this->prefs->get((int)$this->getUser()->getId());
    }

    /**
     * Card codes this user may see, in page order.
     *
     * @return string[]
     */
    public function allowedCards(): array
    {
        $codes = array_map(static fn($card) => $card->code(), $this->cardPool->allowed());
        if ($this->_authorization->isAllowed('SMCstylus_Dashboard::card_other')) {
            $codes[] = 'other';
        }
        return array_values(array_intersect(Codes::ALL, $codes));
    }

    /**
     * Everything the dashboard script needs, as JSON for x-magento-init.
     */
    public function configJson(): string
    {
        $prefs = $this->userPrefs();
        $last = $this->flags->getFlagData(self::LAST_RUN_FLAG);
        $user = $this->getUser();
        return $this->json->serialize([
            'urls' => [
                'card' => $this->getUrl('smcdashboard/card/load'),
                'prefs' => $this->getUrl('smcdashboard/prefs/save'),
                'rebuild' => $this->getUrl('smcdashboard/card/rebuild'),
                'settings' => $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_dashboard']),
                'charts' => $this->chartsConfigUrl(),
                'analytics' => $this->analyticsUrl(),
                'dots' => $this->getViewFileUrl('SMCstylus_Dashboard::js/world-dots.json'),
                // folder of the flag SVGs, one file per lower-case ISO code
                'flags' => preg_replace('#[^/]+$#', '', $this->getViewFileUrl('SMCstylus_Dashboard::flags/fr.svg')),
                // 1.8.0 pop-ups, only for the users allowed to use them
                'carts' => $this->_authorization->isAllowed('SMCstylus_Dashboard::active_carts') && $this->_authorization->isAllowed('SMCstylus_Dashboard::card_live')
                    ? $this->getUrl('smcdashboard/carts/index') : null,
                'review_load' => $this->canEditReviews() ? $this->getUrl('smcdashboard/review/load') : null,
                'review_save' => $this->canEditReviews() ? $this->getUrl('smcdashboard/review/save') : null,
                // 1.12.0 Search Console card: SeoLite's page and its settings, only with SeoLite on
                'gsc' => $this->moduleManager->isEnabled(SearchConsole::MODULE) ? $this->getUrl('smcseolite/gsc/index') : null,
                'gsc_settings' => $this->moduleManager->isEnabled(SearchConsole::MODULE)
                    ? $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_seolite_tools']) : null,
                // 1.15.0 customers to help: marks only for those who may see and manage the alerts
                'alert_save' => $this->_authorization->isAllowed('SMCstylus_Dashboard::alerts_manage') && $this->_authorization->isAllowed('SMCstylus_Dashboard::card_alerts')
                    ? $this->getUrl('smcdashboard/alert/save') : null,
                // 1.16.0 the Customers to help page
                'alerts_page' => $this->_authorization->isAllowed('SMCstylus_Dashboard::card_alerts') ? $this->getUrl('smcdashboard/alerts/index') : null,
                'alert_diagnose' => $this->_authorization->isAllowed('SMCstylus_Dashboard::card_alerts') ? $this->getUrl('smcdashboard/alerts/diagnose') : null,
            ],
            'formKey' => $this->formKey->getFormKey(),
            'prefs' => $prefs,
            'cards' => $this->allowedCards(),
            'canRebuild' => $this->_authorization->isAllowed('SMCstylus_Dashboard::rebuild'),
            'canViewAlerts' => $this->_authorization->isAllowed('SMCstylus_Dashboard::card_alerts'),
            'canManageAlerts' => $this->_authorization->isAllowed('SMCstylus_Dashboard::alerts_manage'),
            'chartsEnabled' => $this->chartsEnabled(),
            'stores' => $this->storeScope->stores(),
            'storeSelector' => $this->storeScope->selectorMode(),
            'currencies' => $this->storeScope->currencies(),
            'livePoll' => $this->config->getLivePollSeconds(),
            'realtime' => $this->config->isRealtime(),
            'lastRun' => $last ? gmdate('c', (int)$last) : null,
            'lastOrderAt' => $this->lastOrderAt(),
            'locale' => str_replace('_', '-', $this->localeResolver->getLocale()),
            'timezone' => $this->storeScope->timezone()->getName(),
            'user' => (string)$user->getFirstName(),
            'strings' => $this->strings(),
        ]);
    }

    /**
     * Magento's review editing permission and the Reviews card.
     */
    private function canEditReviews(): bool
    {
        return $this->_authorization->isAllowed('Magento_Review::reviews_all') && $this->_authorization->isAllowed('SMCstylus_Dashboard::card_reviews');
    }

    /**
     * Time of the newest order (ISO UTC), to explain an empty period.
     */
    private function lastOrderAt(): ?string
    {
        $db = $this->resourceConnection->getConnection();
        $at = $db->fetchOne($db->select()->from($this->resourceConnection->getTableName('sales_order'), ['MAX(created_at)'])
            ->where('store_id IS NOT NULL'));
        return $at ? gmdate('c', strtotime($at . ' UTC')) : null;
    }

    /**
     * @return \Magento\User\Model\User
     */
    private function getUser()
    {
        return $this->authSession->getUser();
    }

    /**
     * Interface texts, translated on the server (%1, %2 … are filled in by the script).
     *
     * @return array<string, string>
     */
    private function strings(): array
    {
        $s = [
            'morning' => 'Good morning, %1', 'afternoon' => 'Good afternoon, %1', 'evening' => 'Good evening, %1',
            'subline' => '%1 · %2 stores · amounts in %3',
            'p_24h' => '24h', 'p_7d' => '7 days', 'p_1m' => '30 days', 'p_90d' => '90 days', 'p_180d' => '180 days', 'p_1y' => '1 year', 'p_2y' => '2 years',
            'all_stores' => 'All stores', 'store' => 'Store', 'currency' => 'Currency',
            'recalculate' => 'Recalculate', 'updated' => 'Updated %1', 'never' => 'not calculated yet',
            'customise' => 'Customise', 'close' => 'Close', 'reports' => 'Advanced Reporting',
            'theme' => 'Theme', 'display' => 'Display', 'behaviour' => 'Behaviour', 'cards_shown' => 'Cards shown',
            't_aurora' => 'Aurora', 't_aurora_d' => 'glass, dark', 't_vision' => 'Vision', 't_vision_d' => 'glass, light',
            't_mono' => 'Mono', 't_mono_d' => 'black and lime', 't_classic' => 'Classic', 't_classic_d' => 'like Magento',
            't_clear' => 'Clear', 't_clear_d' => 'light, high contrast',
            'frame' => 'In the Magento frame', 'full' => 'Full screen', 'menu' => 'Magento menu',
            'animations' => 'Animations', 'live_refresh' => 'Live feed (refreshes by itself)',
            'loading' => 'Loading…', 'failed' => 'This card could not be loaded.', 'retry' => 'Retry',
            'denied' => 'You are not allowed to see this card.', 'no_data' => 'No data for this period.',
            'no_cards' => 'Your role does not allow any dashboard card. Ask an administrator to grant access under System > Permissions > User Roles.',
            'charts_disabled' => 'Chart is disabled. To enable the chart, open the setting.',
            'missing_rate' => 'No exchange rate for %1: those amounts are left out.',
            'vs_previous' => 'vs. previous period', 'previous' => 'Previous period', 'current' => 'Current period',
            // cards
            'c_totals' => 'Totals', 'c_sales' => 'Sales', 'c_target' => 'Target', 'c_insights' => 'Worth knowing',
            'c_kpis' => 'Orders and average order', 'c_flow' => 'Order flow', 'c_map' => 'Where you sell',
            'c_orders' => 'Last orders', 'c_products' => 'Bestsellers and most viewed', 'c_customers' => 'Customers',
            'c_search' => 'Search terms', 'c_stock' => 'Critical stock', 'c_hours' => 'When customers buy',
            'c_live' => 'Now', 'c_health' => 'Store health', 'c_other' => 'From other modules',
            'lifetime' => 'Lifetime sales', 'since' => 'since %1', 'aov_all' => 'Average order', 'revenue' => 'Revenue',
            'tax' => 'Tax', 'shipping' => 'Shipping', 'quantity' => 'Quantity', 'orders' => 'Orders', 'aov' => 'Average order',
            'm_sales' => 'Amounts', 'm_orders' => 'Orders', 'm_aov' => 'Average order',
            'target_of' => 'you made %1 of %2', 'target_forecast' => 'at this pace you reach %1',
            'days_left' => '%1 days left', 'no_target' => 'No monthly target set.', 'set_target' => 'Set a target',
            'tb_monthly' => 'Monthly', 'tb_annual' => 'Annual', 'tb_stores' => 'By store', 'of_target' => 'of %1', 'month' => 'Month', 'target' => 'Target', 'achieved' => 'Achieved',
            'year_target' => '%1: you made %2 of %3', 'forecast_n' => 'forecast %1', 'no_month_target' => 'no target',
            'stock_detail' => 'in stock %1 · reserved %2',
            'stock_negative' => 'Below zero: open orders reserve more than the sources hold. Magento releases a reservation only when the order is shipped or canceled.',
            'step_of' => '%1 of “%2”', 'refresh' => 'Refresh',
            'arrange' => 'Arrange cards', 'src_magento' => 'Data from Magento', 'src_ga4' => 'Data from Google Analytics', 'src_cloudflare' => 'Data from Cloudflare',
            'tb_products' => 'Products', 'viewed' => 'Viewed', 'added_to_cart' => 'Added to cart', 'bought' => 'Bought', 'view_to_buy' => 'View to purchase',
            'tb_urls' => 'URLs', 'most_requested' => 'Most requested', 'not_found_404' => 'Not found (404)', 'server_errors_5xx' => 'Server errors (5xx)', 'arrange_done' => 'Done', 'reset_order' => 'Reset the card order',
            'stuck_count' => '%1 older than %2 days', 'oldest' => 'oldest: %1 days',
            'lead_shipment' => 'From order to shipment', 'lead_delivered' => 'From order to delivery',
            'slowest' => 'slowest stage: %1 · %2 days', 'days_n' => '%1 days',
            'unknown_country' => 'Unknown country', 'orders_n' => '%1 orders',
            't_orders' => 'Last orders', 't_bestsellers' => 'Bestsellers', 't_viewed' => 'Most viewed',
            't_new' => 'New customers', 't_top' => 'Top customers', 't_search' => 'Search terms',
            'customer' => 'Customer', 'order' => 'Order', 'items' => 'Items', 'status' => 'Status', 'total' => 'Total',
            'product' => 'Product', 'price' => 'Price', 'value' => 'Value', 'views' => 'Views', 'conversion' => 'Conversion',
            'guest' => 'Guest', 'recent_terms' => 'Last search terms', 'top_terms' => 'Top search terms',
            'results' => 'Results', 'uses' => 'Uses', 'created' => 'Created',
            'no_view_events' => 'Magento records no product views here, so this list is empty. Product views are recorded when report events are enabled (Stores > Configuration > General > Reports).',
            'stock_count' => '%1 products at or below %2', 'at_zero_visible' => '%1 at zero but still visible',
            'qty' => 'Qty', 'visible_zero' => 'visible at zero',
            'peak' => 'Peak: %1 %2:00', 'quiet' => 'quietest: %1 %2:00', 'suggestion' => 'Best time for a newsletter: %1 %2:00',
            'logged_in' => 'Logged in now', 'active_carts' => 'Active carts', 'orders_today' => 'Orders today',
            'live' => 'live', 'no_events' => 'Nothing new in the last 24 hours.',
            'e_order' => 'New order %1 · %2', 'e_customer' => 'New customer: %1', 'e_failed_payment' => 'Canceled before payment: %1 · %2',
            'e_abandoned_cart' => '%1 abandoned carts · %2', 'e_review' => 'New review: %1 (%2)',
            'ago_min' => '%1 min ago', 'ago_h' => '%1 h ago', 'ago_d' => '%1 days ago', 'just_now' => 'just now',
            'h_cron' => 'Cron', 'h_indexers' => 'Indexers', 'h_cache' => 'Cache', 'h_errors_24h' => 'Error reports / 24 h',
            'h_cron_manager' => 'Cron Manager incidents', 'h_js_guard' => 'JsGuard incidents', 'h_product_feed' => 'Product feed',
            'h_ok' => 'ok', 'h_invalid' => '%1 invalid', 'h_invalidated' => '%1 to refresh',
            'i_stuck_orders' => '%1 orders have been in “%2” for more than %3 days.',
            'i_zero_results' => '%1 searches found nothing, for example: %2.',
            'i_stock_runs_out' => 'Running out soon: %1.',
            'i_product_spike' => '%1 sold %2 units, %3% more than the previous period.',
            'i_abandoned_carts' => '%1 abandoned carts in store %2, worth %3.',
            'i_open' => 'Open', 'no_insights' => 'Nothing needs your attention right now.',
            'auto' => 'automatic',
            'c_traffic' => 'Traffic', 'c_cloudflare' => 'Cloudflare',
            'c_gsc' => 'Search Console', 'src_gsc' => 'Data from Google Search Console',
            'tb_opportunities' => 'Opportunities', 'tb_queries' => 'Top searches',
            'clicks' => 'Clicks', 'impressions' => 'Impressions', 'ctr' => 'CTR', 'avg_position' => 'Average position', 'position_short' => 'Pos.',
            'search_query' => 'Search', 'opportunity' => 'Opportunity', 'open_gsc' => 'Open Search Console',
            'gsc_range' => '%1 – %2 (28 days, Google)', 'gsc_all_pages' => 'All pages in Search Console',
            'gsc_opp_note' => 'Position %1 to %2 with a CTR under %3: a better title and description can bring clicks.',
            'gt_product' => 'product', 'gt_category' => 'category', 'gt_cms_page' => 'page',
            'e_gsc_off' => 'Turn on Search Console in the SeoLite settings to see Google searches here.',
            'e_gsc_not_fetched' => 'No data yet: SeoLite brings it from Google once a day.',
            'gsc_no_rows' => 'Nothing here in the last pull from Google.', 'gsc_no_opp' => 'No opportunities in the last pull from Google.',
            'tb_sources' => 'Sources', 'tb_pages' => 'Pages', 'tb_funnel' => 'Funnel', 'tb_devices' => 'Devices', 'tb_geo' => 'Countries and cities',
            'tb_unassigned' => 'Unassigned', 'grain_day' => 'Day', 'grain_week' => 'Week', 'grain_month' => 'Month',
            'unassigned_sessions' => 'Unassigned sessions', 'total_sessions' => 'Total sessions', 'unassigned_pct' => '% Unassigned', 'provisional' => 'provisional',
            'unassigned_legend' => 'Green under 10 %, yellow up to 25 %, red above. The last two days are provisional: Google Analytics still assigns their sessions, so they are not in the averages.',
            'diag_no_session_hit' => 'Pages without a session hit', 'period_open' => 'in progress', 'ref_date' => 'Reference date',
            'in_ins_recent' => 'Last 7 complete days: %1% Unassigned', 'in_ins_before' => 'before %1: %2%', 'in_ins_peak' => 'Highest day: %1 (%2%)',
            'in_ins_down' => 'Since %1 the share is falling.', 'in_ins_up' => 'Since %1 the share is rising.',
            'in_ins_flat' => 'Since %1 the share is about the same.', 'unassigned_empty' => 'No sessions in this period.',
            'tb_cf_traffic' => 'Traffic and cache', 'tb_security' => 'Security', 'tb_vitals' => 'Real speed', 'tb_errors' => 'Errors',
            'sessions' => 'Sessions', 'users' => 'Users', 'new_users' => 'New users', 'engagement' => 'Engaged', 'avg_session' => 'Average session',
            'page_views' => 'Page views', 'channel' => 'Channel', 'campaign' => 'Campaign', 'purchases' => 'Purchases', 'page' => 'Page',
            'landing_pages' => 'Landing pages', 'eng_per_view' => 'Time per view', 'bounce' => 'Bounce', 'device' => 'Device', 'browser' => 'Browser',
            'country' => 'Country', 'ga4_currency' => 'Revenue in the Google Analytics currency (%1), not converted.',
            'fn_sessions' => 'Visits', 'fn_view_item_list' => 'Saw a product list', 'fn_view_item' => 'Saw a product', 'fn_add_to_cart' => 'Added to cart',
            'fn_view_cart' => 'Opened the cart', 'fn_begin_checkout' => 'Started checkout', 'fn_add_payment_info' => 'Chose payment', 'fn_purchase' => 'Bought',
            'requests' => 'Requests', 'cached' => 'From cache', 'saved' => 'Bandwidth saved', 'uniques' => 'Unique visitors (daily, summed)', 'threats' => 'Threats',
            'not_cached' => 'Not from cache', 'action' => 'Action', 'source' => 'Source', 'events' => 'Events', 'code' => 'Code',
            'v_good' => 'good', 'v_needs_improvement' => 'needs improvement', 'v_poor' => 'poor', 'errors_4xx' => '4xx', 'errors_5xx' => '5xx',
            'pct_5xx' => '%1 of requests are 5xx', 'updated_at' => 'updated %1', 'range_used' => 'range: %1',
            'e_ga4_disabled' => 'Connect Google Analytics in the settings to see your traffic here.',
            'e_cloudflare_disabled' => 'Connect Cloudflare in the settings to see traffic, cache and security here.',
            'e_not_fetched' => 'The data arrives with the next hourly update.', 'e_plan' => 'Not available on your Cloudflare plan.',
            'e_web_analytics' => 'Turn on Cloudflare Web Analytics for this site to see the speed real visitors get.',
            'e_needs_site_tag' => 'Add the Cloudflare account ID and site tag in the settings to see real speed.',
            'e_no_events' => 'No security events in this period.', 'open_settings' => 'Open the settings',
            'visitors_now' => 'Visitors now', 'pages_now' => 'Pages being read now', 'h_cf_cache' => 'Cloudflare cache', 'h_cf_5xx' => 'Cloudflare 5xx / 7 days',
            'c_reports' => 'Advanced reports', 'rr_6m' => '6 months', 'rr_12m' => '12 months', 'rr_3y' => '3 years',
            'r_stores' => 'By store', 'r_categories' => 'Categories', 'r_customers' => 'New vs returning', 'r_payments' => 'Payments',
            'r_cart' => 'Cart to order', 'r_retention' => 'Retention', 'r_refunds' => 'Refunds and cancellations', 'r_shipping' => 'Delivery times',
            'other_stores' => 'Other', 'share' => 'Share', 'vs_before' => 'vs. before',
            's_refunded_pct' => 'Refunded (% of sales)', 's_canceled_pct' => 'Canceled (% of orders)',
            's_to_invoice' => 'Order to invoice (days)', 's_to_shipment' => 'Invoice to shipment (days)', 's_to_delivered' => 'Shipment to delivery (days)',
            'f_created' => 'Carts created', 'f_with_items' => 'With products', 'f_checkout' => 'Reached checkout', 'f_ordered' => 'Ordered',
            'last_n_days' => 'Last %1 days', 'cart_conversion' => 'Cart to order: %1',
            'first_order' => 'First order', 'month_n' => 'month +%1',
            'retention_note' => 'Share of the customers of a month who ordered again in the following months.',
            'refusal' => 'Canceled before payment: %1 orders (%2)',
            'c_money' => 'Money', 'c_reviews' => 'Reviews', 'c_audience' => 'Audience', 'c_todo' => 'To do',
            'tb_coupons' => 'Coupons', 'tb_refunds' => 'Refunds and cancellations', 'tb_payments' => 'Payment methods',
            'tb_shipping' => 'Shipping methods', 'tb_groups' => 'Customer groups', 'tb_categories' => 'Top categories',
            'tb_no_sales' => 'No sales in 90 days', 'tb_reviews' => 'Reviews to approve', 'tb_returning' => 'New vs returning',
            'tb_newsletter' => 'Newsletter', 'tb_cities' => 'Top cities', 'tb_unshipped' => 'Paid, not shipped', 'tb_returns' => 'Open returns',
            'coupon' => 'Coupon', 'discount' => 'Discount', 'coupon_totals' => '%1 orders used a coupon (%2 of all) · discounts %3',
            'refunded' => 'Refunded', 'of_sales' => '%1 of sales', 'creditmemos' => 'Credit memos', 'canceled' => 'Canceled orders',
            'of_orders' => '%1 of orders', 'method' => 'Method', 'group' => 'Group', 'customers_n' => 'Customers',
            'category' => 'Category', 'multi_category' => 'A product in several categories counts in each of them.',
            'no_sales_count' => '%1 products sold nothing in %2 days — the most stock first', 'reviews_count' => '%1 reviews wait for approval',
            'r_new' => 'New customers', 'r_returning' => 'Returning customers', 'r_guests' => 'Guests',
            'subscribed' => 'Subscribed', 'new_subscribers' => 'New in this period', 'unsubscribed' => 'Unsubscribed in this period',
            'city' => 'City', 'unshipped_count' => '%1 paid orders not shipped after 2 days', 'paid_not_shipped_for' => 'Paid, not shipped for',
            'unshipped_older' => '%1 orders paid more than %2 days ago are not listed: they were probably shipped without a status change.',
            'returns_count' => '%1 open returns · oldest %2 days', 'no_rma' => 'Returns appear here when SMCstylus RMA is installed.',
            'request' => 'Request', 'nothing_todo' => 'Nothing to do here.',
            'empty_period' => 'No orders in this period. The last order was placed %1.',
            'show_period' => 'Show %1',
            'recalc_busy' => 'Recalculation already running', 'unknown_currency' => 'unknown currency',
            // 1.8.0: active carts
            'open_carts' => 'Show the active carts', 'w_30m' => '30 min', 'search_carts' => 'Search by name or e-mail', 'carts_n' => '%1 carts',
            'load_more' => 'Load more', 'no_carts' => 'No active carts in this time window.', 'pick_cart' => 'Pick a cart to see it here.', 'back' => 'Back',
            'updated_lbl' => 'Updated', 'checkout_progress' => 'Checkout progress', 'pg_cart' => 'Cart', 'pg_email' => 'E-mail', 'pg_address' => 'Address',
            'pg_payment' => 'Payment', 'account' => 'Customer account', 'email' => 'E-mail', 'guest_no_email' => 'Guest, no e-mail entered yet',
            'ship_to' => 'Shipping address', 'bill_to' => 'Billing address', 'shipping_method' => 'Shipping method', 'payment_method' => 'Payment method',
            'subtotal' => 'Subtotal', 'grand_total' => 'Grand total', 'row_total' => 'Row total', 'cart_closed' => 'This cart is no longer active: it was ordered or emptied.',
            // 1.8.0: reviews
            'tb_pending' => 'To approve', 'tb_scores' => 'Scores per store', 'reviews_none' => 'No reviews wait for approval.', 'edit_review' => 'Edit the review',
            'open_in_admin' => 'Open in the admin', 'open_on_site' => 'Open on the shop', 'visible_in' => 'Visible in', 'nickname' => 'Nickname',
            'summary' => 'Summary', 'review_text' => 'Review', 'ratings' => 'Ratings', 'stars_n' => '%1 of 5 stars', 'save' => 'Save', 'approve' => 'Approve',
            'delete' => 'Delete', 'confirm_delete' => 'Delete this review? This cannot be undone.', 'saved' => 'Saved.', 'deleted' => 'The review was deleted.',
            'shop_reply' => 'Shop reply', 'notify_author' => 'Notify the author by e-mail', 'notify_to' => 'Sent to %1 when you save.',
            'notify_no_account' => 'The author has no customer account, so there is no e-mail address.',
            'notify_off' => 'E-mails to the authors are switched off in the SMCstylus Reviews settings.', 'verified_buyer' => 'Verified buyer',
            'helpful' => 'Helpful', 'photos' => 'Photos', 'answered' => 'Answered %1 by %2', 'emailed' => 'Author e-mailed %1', 'posted' => 'Posted %1',
            'avg_stars' => 'Average', 'approved' => 'Approved', 'pending' => 'Pending', 'last_review' => 'Last review', 'with_reply' => 'With shop reply',
            'with_photos' => 'With photos', 'verified' => 'Verified', 'stars' => 'Stars', 'all' => 'All',
            // 1.8.0: product lists and exchange rates
            'last_sale' => 'Last sale', 'never_sold' => 'never sold', 'days_no_sale' => 'Days without a sale', 'edit_in_admin' => 'Edit in the admin',
            'tb_rates' => 'Exchange rates', 'rates_note' => 'Rates per 1 %1 used to convert the amounts, with their day and source.', 'rate' => 'Rate',
            'change_n_days' => 'Change in %1 days', 'trend_n_days' => 'Last %1 days', 'manual' => 'manual', 'no_rate' => 'no rate',
            'rate_source_cfg' => 'Rate source in the settings: %1', 'rs_ecb' => 'European Central Bank', 'rs_magento' => 'Magento currency rates', 'rs_manual' => 'Manual rates',
            'rates_eur_stores' => 'Stores already in %1: %2', 'manual_note' => 'A manual rate changes only when someone edits it in the settings.',
            // 1.9.0: Now card list
            'live_list' => 'Lists: visible rows / maximum', 'live_rows' => 'Visible rows', 'live_max' => 'Maximum rows',
            'lf_order' => 'Orders', 'lf_failed_payment' => 'Failed payments', 'lf_customer' => 'New customers', 'lf_abandoned_cart' => 'Abandoned carts',
            'lf_review' => 'Reviews', 'newest_first' => 'Newest first', 'oldest_first' => 'Oldest first', 'n_new' => '%1 new', 'n_of_m' => '%1 of %2',
            'ev_types' => 'Event type', 'sort_by' => 'Sort', 'events_24h' => 'Events of the last 24 hours',
            // 1.10.0: Money > Today
            'tb_today' => 'Today', 'buyer' => 'Buyer', 'amount' => 'Amount', 'no_sales_today' => 'No sales today yet.',
            'today_total' => 'Subtotal: %1 · quantity %2 · %3 orders', 'lists_note' => 'Now events and Money › Today',
            // 1.15.0: To do › Customers to help (one title / what / cause / steps per rule)
            'tb_alerts' => 'Customers to help', 'al_filter_open' => 'Not resolved', 'al_filter_all' => 'All',
            'al_new' => 'New', 'al_contacted' => 'Contacted', 'al_resolved' => 'Resolved',
            'al_subscribed' => 'Newsletter subscriber', 'al_unsubscribed' => 'Not subscribed',
            'al_masked' => 'Contact details hidden: the shop settings do not allow contacting customers who are not subscribed.',
            'al_summary' => 'Last %1 days: %2 cases · helped by us %3 (%4) · ordered on their own %5 (%6)',
            'al_none' => 'No customer needs help right now.', 'al_off' => 'Customer alerts are turned off in the settings.',
            'al_not_ready' => 'Customer alerts are not installed yet: run setup:upgrade to create their table.',
            'al_stuck_payment_title' => 'Stuck at payment',
            'al_stuck_payment_what' => 'The customer chose delivery and a payment method, then left without placing an order.',
            'al_stuck_payment_cause' => 'The card payment probably did not go through (card declined, 3D Secure or a browser problem).',
            'al_stuck_payment_steps' => 'Call or e-mail the customer. The automatic check above shows what the bank answered. Offer a bank transfer or a proforma invoice, or another card. If several customers fail on the same day, tell your developer: card payments may be failing for everyone.',
            'al_stuck_shipping_title' => 'No delivery price',
            'al_stuck_shipping_what' => 'The customer entered a delivery address, but no delivery method could be chosen.',
            'al_stuck_shipping_cause' => 'There is probably no shipping rate for that address or postcode.',
            'al_stuck_shipping_steps' => 'The automatic check above shows which delivery prices exist for this address. If there are none, tell the customer the delivery price yourself and offer a proforma invoice, then ask whoever manages the shipping rates to add this area.',
            'al_place_failed_title' => 'Order did not go through',
            'al_place_failed_what' => 'The customer pressed Place order, but no order was created.',
            'al_place_failed_cause' => 'Placing the order started and then failed, usually at the payment step.',
            'al_place_failed_steps' => 'Call the customer. The automatic check above shows what the bank answered. Offer a bank transfer or a proforma invoice, or ask them to try again with another card.',
            'al_no_email_title' => 'Confirmation e-mail not sent',
            'al_no_email_what' => 'The order was placed, but its confirmation e-mail did not leave.',
            'al_no_email_cause' => 'Sending e-mails probably failed (mail or SMTP settings).',
            'al_no_email_steps' => 'Open the order and press Send Email to send the confirmation again. If the automatic check above shows that e-mails are not leaving at all, tell your developer.',
            'al_payment_pending_title' => 'Payment not confirmed',
            'al_payment_pending_what' => 'The order is still waiting for its online payment.',
            'al_payment_pending_cause' => 'The payment provider has not confirmed the payment yet.',
            'al_payment_pending_steps' => 'The automatic check above shows what the payment provider answered. If the payment was refused, contact the customer and offer a bank transfer or a proforma invoice; if it went through, the order updates by itself.',
            'al_what' => 'What happened', 'al_cause' => 'Probable cause', 'al_help' => 'How to help', 'al_customer' => 'Customer', 'al_amount' => 'Amount',
            'al_stage' => 'Checkout step', 'al_placing' => 'Placing the order', 'al_open_order' => 'Open the order',
            'al_mark_contacted' => 'Mark as contacted', 'al_mark_resolved' => 'Mark as resolved', 'al_outcome' => 'Outcome', 'al_note' => 'Note',
            'al_save' => 'Save','al_handled_by' => 'Handled by %1, %2', 'al_auto' => 'Resolved automatically', 'al_happened' => 'Last activity', 'al_detected' => 'Detected',
            'al_open_page' => 'Open in its own page', 'al_lines_cart' => 'In the cart', 'al_lines_order' => 'Ordered', 'al_see_all' => 'See all',
            'al_subtotal' => 'Subtotal', 'al_discount' => 'Discount', 'al_coupon_n' => 'coupon %1', 'al_tax' => 'Tax', 'al_grand' => 'Grand total', 'al_ships_to' => 'Ships to', 'al_check' => 'Automatic check', 'al_checking' => 'Checking…',
            'al_o_paid_other_method' => 'Paid with another method (transfer, proforma)', 'al_o_paid_other_card' => 'Paid with another card',
            'al_o_ordered_alone' => 'Ordered on their own', 'al_o_gave_up' => 'Gave up', 'al_o_unreachable' => 'Could not be reached',
            'al_o_no_action_needed' => 'No action needed', 'al_o_other' => 'Other (write a note)',
        ];
        return array_map(static fn(string $text) => (string)__($text), $s);
    }
}
