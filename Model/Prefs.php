<?php
/**
 * SMCstylus_Dashboard – Dashboard settings per admin user.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use SMCstylus\Dashboard\Model\Card\Codes;
use SMCstylus\Dashboard\Model\Card\Live;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\StoreScope;
use SMCstylus\Dashboard\Model\Rate\RateRepository;

class Prefs
{
    public const THEMES = ['aurora', 'vision', 'mono', 'classic', 'clear'];
    public const LAYOUTS = ['frame', 'full'];
    public const MAX_BYTES = 16384;
    private const TABLE = 'smcstylus_dashboard_user_pref';

    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var Json */
    private Json $json;

    /** @var Config */
    private Config $config;

    /** @var StoreScope */
    private StoreScope $storeScope;

    /** @var RateRepository */
    private RateRepository $rates;

    /**
     * @param ResourceConnection $resource
     * @param Json $json
     * @param Config $config
     * @param StoreScope $storeScope
     * @param RateRepository $rates
     */
    public function __construct(
        ResourceConnection $resource,
        Json $json,
        Config $config,
        StoreScope $storeScope,
        RateRepository $rates
    ) {
        $this->resource = $resource;
        $this->json = $json;
        $this->config = $config;
        $this->storeScope = $storeScope;
        $this->rates = $rates;
    }

    /**
     * Stored settings of a user, cleaned against what exists today and completed with defaults.
     */
    public function get(int $userId): array
    {
        return $this->sanitise($this->stored($userId));
    }

    /**
     * What the user saved, unchecked.
     */
    private function stored(int $userId): array
    {
        $db = $this->resource->getConnection();
        $raw = (string)$db->fetchOne(
            $db->select()->from($this->resource->getTableName(self::TABLE), 'prefs')->where('user_id = ?', $userId)
        );
        try {
            $stored = $raw === '' ? [] : $this->json->unserialize($raw);
        } catch (\InvalidArgumentException $e) {
            $stored = [];
        }
        return is_array($stored) ? $stored : [];
    }

    /**
     * Merges $input over the stored settings, cleans and stores them.
     *
     * @throws LocalizedException when the payload is too large
     */
    public function save(int $userId, array $input): array
    {
        if (strlen($this->json->serialize($input)) > self::MAX_BYTES) {
            throw new LocalizedException(__('The dashboard settings are too large.'));
        }
        $merged = array_merge($this->stored($userId), $input);
        $prefs = $this->sanitise($merged);
        $keep = $prefs;
        if (!isset($merged['currency']) || $merged['currency'] === '') {
            // never chosen: keep following the module's default currency instead of freezing it
            unset($keep['currency']);
        }
        $this->resource->getConnection()->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            ['user_id' => $userId, 'prefs' => $this->json->serialize($keep)],
            ['prefs']
        );
        return $prefs;
    }

    /**
     * Keeps only known keys with valid values; anything else falls back to the default.
     */
    public function sanitise(array $in): array
    {
        $theme = $in['theme'] ?? null;
        $layout = $in['layout'] ?? null;
        $period = $in['period'] ?? null;
        $active = array_column($this->storeScope->stores(), 'id');
        $stores = array_values(array_intersect(array_map('intval', (array)($in['stores'] ?? [])), $active));
        $hidden = array_values(array_intersect(Codes::ALL, array_map('strval', (array)($in['hidden'] ?? []))));
        $tabs = [];
        foreach ((array)($in['tabs'] ?? []) as $card => $tab) {
            // "details" is the tab strip of the detail cards (a tab key, not a card code); its value is "card:tab"
            // "gsc" keeps "tab:store id" (its own store choice)
            $pattern = $card === 'details' ? '/^[a-z0-9_]{1,32}(:[a-z0-9_]{0,32})?$/'
                : ($card === 'gsc' ? '/^[a-z0-9_]{1,32}(:\d{1,5})?$/' : '/^[a-z0-9_]{1,32}$/');
            if (($card === 'details' || in_array($card, Codes::ALL, true)) && is_string($tab) && preg_match($pattern, $tab)
                && ($card !== 'details' || in_array(explode(':', $tab)[0], Codes::ALL, true))) {
                $tabs[$card] = $tab;
            }
        }
        // the order the user arranged the cards in; known codes only (the "details" tile included), each once; cards it does not
        // name keep their default place, a removed card (catalog, 1.8.0) is dropped
        $order = [];
        $tiles = array_merge(Codes::ALL, ['details']);
        foreach ((array)($in['order'] ?? []) as $code) {
            if (is_string($code) && in_array($code, $tiles, true) && !in_array($code, $order, true)) {
                $order[] = $code;
            }
        }
        // the store the Target card's By store tab shows (0 = the whole shop); null = the first one offered
        $ts = $in['target_store'] ?? null;
        $targetStore = (is_int($ts) || (is_string($ts) && ctype_digit($ts))) && in_array((int)$ts, array_merge([0], $active), true) ? (int)$ts : null;
        // Now card list (1.9.0): rows shown, events at most (0 = all), type filter and sort; the same checks as the card's own
        $feed = Live::feedQuery(['limit' => $in['live_rows'] ?? null, 'max' => $in['live_max'] ?? null, 'type' => $in['live_type'] ?? null, 'sort' => $in['live_sort'] ?? null]);
        return [
            'theme' => in_array($theme, self::THEMES, true) ? $theme : 'clear',
            'layout' => in_array($layout, self::LAYOUTS, true) ? $layout : 'frame',
            'animations' => (bool)($in['animations'] ?? true),
            'live' => (bool)($in['live'] ?? true),
            'hidden' => $hidden,
            'currency' => $this->currency((string)($in['currency'] ?? '')),
            'period' => in_array($period, Filter::PERIODS, true) ? $period : Filter::DEFAULT_PERIOD,
            'stores' => $stores,
            'tabs' => $tabs,
            'order' => $order,
            'target_store' => $targetStore,
            'live_rows' => $feed['limit'],
            'live_max' => $feed['max'],
            'live_type' => $feed['type'],
            'live_sort' => $feed['sort'],
        ];
    }

    private function currency(string $code): string
    {
        $code = strtoupper($code);
        if ($code !== '' && (in_array($code, $this->storeScope->currencies(), true)
            || $this->rates->rate('EUR', $code, date('Y-m-d')) !== null)) {
            return $code;
        }
        return $this->config->getDefaultCurrency();
    }
}
