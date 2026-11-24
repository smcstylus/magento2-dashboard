<?php
/**
 * SMCstylus_Dashboard – Answers one card request: ACL, cache, data.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Serialize\Serializer\Json;
use SMCstylus\Dashboard\Model\Aggregate\Builder;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\Dashboard\Model\Prefs;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\StoreScope;
use SMCstylus\Dashboard\Model\Rate\RateRepository;
use SMCstylus\MainCore\Logger\LoggerManager;

class Loader
{
    public const CACHE_TAG = 'smcstylus_dashboard';

    /** Request keys that are not card-specific params. */
    private const OWN = ['card', 'cards', 'period', 'stores', 'currency', 'tab', 'form_key', 'isAjax', 'key', '_', 'fresh'];

    /** card:tab answers never cached (1.10.0: Money > Today changes with every order and is paged; 1.15.0: To do > Customers
     * to help carries personal data and depends on the user's ACL, while the cache key has no user). */
    private const LIVE_TABS = ['money:today', 'todo:alerts'];

    /** @var CardPool */
    private CardPool $pool;
    /** @var Prefs */
    private Prefs $prefs;
    /** @var Config */
    private Config $config;
    /** @var StoreScope */
    private StoreScope $scope;
    /** @var RateRepository */
    private RateRepository $rates;
    /** @var CacheInterface */
    private CacheInterface $cache;
    /** @var Json */
    private Json $json;
    /** @var ResolverInterface */
    private ResolverInterface $locale;
    /** @var LoggerManager */
    private LoggerManager $loggerManager;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var FormKey */
    private FormKey $formKey;
    /** @var Builder */
    private Builder $builder;

    /**
     * @param CardPool $pool
     * @param Prefs $prefs
     * @param Config $config
     * @param StoreScope $scope
     * @param RateRepository $rates
     * @param CacheInterface $cache
     * @param Json $json
     * @param ResolverInterface $locale
     * @param LoggerManager $loggerManager
     * @param ScopeConfigInterface $scopeConfig
     * @param FormKey $formKey
     * @param Builder $builder
     */
    public function __construct(
        CardPool $pool,
        Prefs $prefs,
        Config $config,
        StoreScope $scope,
        RateRepository $rates,
        CacheInterface $cache,
        Json $json,
        ResolverInterface $locale,
        LoggerManager $loggerManager,
        ScopeConfigInterface $scopeConfig,
        FormKey $formKey,
        Builder $builder
    ) {
        $this->pool = $pool;
        $this->prefs = $prefs;
        $this->config = $config;
        $this->scope = $scope;
        $this->rates = $rates;
        $this->cache = $cache;
        $this->json = $json;
        $this->locale = $locale;
        $this->loggerManager = $loggerManager;
        $this->scopeConfig = $scopeConfig;
        $this->formKey = $formKey;
        $this->builder = $builder;
    }

    /**
     * The ACL check comes before any cache read, so a cached answer never reaches a user without the card.
     *
     * @param string $code
     * @param array<string, mixed> $params the request params
     * @param int $userId
     * @param array<string, mixed>|null $prefs the user's settings when the caller already read them (batch), null = read here
     * @return array{status:int, body:array<string, mixed>}
     */
    public function load(string $code, array $params, int $userId, ?array $prefs = null): array
    {
        $card = $this->pool->get($code);
        if ($card === null) {
            return ['status' => 404, 'body' => ['ok' => false, 'error' => 'unknown']];
        }
        if (!$this->pool->isAllowed($card)) {
            return ['status' => 403, 'body' => ['ok' => false, 'error' => 'denied']];
        }
        try {
            $filter = Filter::fromRequest($params, $prefs ?? $this->prefs->get($userId), $this->config, $this->scope, $this->rates);
            $tab = (string)($params['tab'] ?? '');
            $extra = array_diff_key($params, array_flip(self::OWN));
            $extra = array_filter($extra, static fn($k) => strpos((string)$k, 'tab_') !== 0, ARRAY_FILTER_USE_KEY);
            ksort($extra);
            $ttl = $this->config->getCacheSeconds();
            $useCache = $ttl > 0 && $card->cacheable();
            // 1.13.0: the card's refresh button: today's statistics recalculated now, not at the next cron run
            if (!empty($params['fresh'])) {
                $this->builder->rebuildDays([$this->builder->today()]);
                $useCache = false;
            }
            $stores = $filter->storeIds;
            sort($stores);
            $key = 'smcdash_' . sha1(implode('|', [
                $code, $filter->period, implode(',', $stores), $filter->currency, $tab,
                $this->locale->getLocale(), $this->json->serialize($extra), $this->urlSecret(),
            ]));
            if ($useCache && is_string($hit = $this->cache->load($key))) {
                $body = $this->json->unserialize($hit);
                if (is_array($body) && isset($body['updated_at'])) {
                    return ['status' => 200, 'body' => $body];
                }
            }
            $body = [
                'ok' => true,
                'data' => $card->data($filter, $extra + ['tab' => $tab]),
                'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ];
            // the tab the card answered (an empty or unknown tab is its default one)
            if ($useCache && !in_array($code . ':' . ($body['data']['tab'] ?? ''), self::LIVE_TABS, true)) {
                $this->cache->save($this->json->serialize($body), $key, [self::CACHE_TAG], $ttl);
            }
            return ['status' => 200, 'body' => $body];
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_Dashboard')->error("Card $code failed: " . $e->getMessage());
            return ['status' => 500, 'body' => ['ok' => false, 'error' => 'failed']];
        }
    }

    /**
     * Admin URLs inside a card carry the secret key of whoever filled the cache: with secret keys on, the session form
     * key (the salt of those URLs) is part of the cache key, so another admin never gets someone else's links.
     */
    public function urlSecret(): string
    {
        return $this->scopeConfig->isSetFlag('admin/security/use_form_key') ? $this->formKey->getFormKey() : '';
    }
}
