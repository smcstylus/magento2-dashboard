<?php
/**
 * SMCstylus_Dashboard – Product reviews: those waiting for approval and the scores per store view.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Module\Manager as ModuleManager;
use SMCstylus\Dashboard\Model\Query\Filter;
use SMCstylus\Dashboard\Model\Query\PeriodResolver;
use SMCstylus\Dashboard\Model\Query\StoreScope;

class Reviews extends AbstractCard
{
    private const LIMIT = 10;
    private const APPROVED = 1;
    private const PENDING = 2;

    /** @var Stock */
    private Stock $stock;
    /** @var UrlInterface */
    private UrlInterface $url;
    /** @var StoreScope */
    private StoreScope $scope;
    /** @var ModuleManager */
    private ModuleManager $modules;

    /**
     * @param ResourceConnection $resource
     * @param PeriodResolver $periods
     * @param Stock $stock
     * @param UrlInterface $url
     * @param StoreScope $scope
     * @param ModuleManager $modules
     */
    public function __construct(
        ResourceConnection $resource,
        PeriodResolver $periods,
        Stock $stock,
        UrlInterface $url,
        StoreScope $scope,
        ModuleManager $modules
    ) {
        parent::__construct($resource, $periods);
        $this->stock = $stock;
        $this->url = $url;
        $this->scope = $scope;
        $this->modules = $modules;
    }

    public function code(): string
    {
        return 'reviews';
    }

    /**
     * Never cached: the list changes as soon as a review is approved from the card.
     */
    public function cacheable(): bool
    {
        return false;
    }

    public function data(Filter $filter, array $params): array
    {
        $tab = $this->tab($params, ['pending', 'scores']);
        return ['tab' => $tab, 'smc' => $this->smcReviews()] + ($tab === 'scores' ? $this->scores($filter) : $this->pending($filter));
    }

    /**
     * True when SMCstylus_Reviews is enabled (shop reply, verified buyers, photos, helpful votes).
     */
    public function smcReviews(): bool
    {
        return $this->modules->isEnabled('SMCstylus_Reviews') && $this->resource->getConnection()->isTableExists($this->table('smcstylus_review'));
    }

    /**
     * Product reviews waiting for moderation, newest first; not period-bound.
     *
     * @return array<string, mixed>
     */
    private function pending(Filter $filter): array
    {
        $db = $this->resource->getConnection();
        $where = 'r.status_id = ' . self::PENDING . ' AND r.entity_id = ' . $this->productEntity()
            . ($filter->storeIds ? ' AND EXISTS (SELECT 1 FROM ' . $this->table('review_store') . ' rs WHERE rs.review_id = r.review_id'
                . $this->storeSql($filter, 'rs.store_id') . ')' : '');
        $count = (int)$db->fetchOne('SELECT COUNT(*) FROM ' . $this->table('review') . " r WHERE $where");
        $rows = $db->fetchAll(
            'SELECT r.review_id, r.entity_pk_value product_id, r.created_at, d.title, d.nickname,
                (SELECT AVG(v.value) FROM ' . $this->table('rating_option_vote') . ' v WHERE v.review_id = r.review_id) stars
             FROM ' . $this->table('review') . ' r JOIN ' . $this->table('review_detail') . " d ON d.review_id = r.review_id WHERE $where
             ORDER BY r.created_at DESC, r.review_id DESC LIMIT " . self::LIMIT
        );
        $names = $this->stock->names(array_map('intval', array_column($rows, 'product_id')));
        $items = [];
        foreach ($rows as $r) {
            $items[] = ['review_id' => (int)$r['review_id'], 'product' => (string)($names[(int)$r['product_id']] ?? ''), 'title' => (string)$r['title'],
                'nickname' => self::firstName((string)$r['nickname']), 'created_at' => $this->isoUtc((string)$r['created_at']),
                'stars' => $r['stars'] === null ? null : round((float)$r['stars'], 1),
                'url' => $this->url->getUrl('review/product/edit', ['id' => (int)$r['review_id']])];
        }
        return ['count' => $count, 'items' => $items];
    }

    /**
     * One row for the stores of the filter together (store_id 0), then one per store view of the filter (every active
     * store view when none is chosen; a single chosen store gives one row). Stars = the average of a review's votes.
     *
     * @return array<string, mixed>
     */
    private function scores(Filter $filter): array
    {
        $db = $this->resource->getConnection();
        $stores = $this->scope->stores();
        $ids = $filter->storeIds ?: array_column($stores, 'id');
        $smc = $this->smcReviews();
        $extra = $smc ? ', x.reply, x.verified, (SELECT COUNT(*) FROM ' . $this->table('smcstylus_review_photo') . ' p WHERE p.review_id = r.review_id) photos' : '';
        // ponytail: one row per review and store view, summed in PHP; group in SQL if a shop has hundreds of thousands of reviews
        $rows = $db->fetchAll(
            'SELECT r.review_id, rs.store_id, r.status_id, r.created_at,
                (SELECT AVG(v.value) FROM ' . $this->table('rating_option_vote') . ' v WHERE v.review_id = r.review_id) stars' . $extra . '
             FROM ' . $this->table('review') . ' r JOIN ' . $this->table('review_store') . ' rs ON rs.review_id = r.review_id
             ' . ($smc ? 'LEFT JOIN ' . $this->table('smcstylus_review') . ' x ON x.review_id = r.review_id' : '') . '
             WHERE r.entity_id = ' . $this->productEntity() . ' AND rs.store_id IN (' . implode(',', array_map('intval', $ids ?: [-1])) . ')'
        );
        $groups = [0 => []];
        foreach ($rows as $r) {
            $groups[0][(int)$r['review_id']] = $r;
            $groups[(int)$r['store_id']][(int)$r['review_id']] = $r;
        }
        $byId = array_column($stores, null, 'id');
        $out = [$this->score(0, 'all', '', $groups[0], $smc)];
        if (count($ids) > 1) {
            foreach ($ids as $id) {
                $out[] = $this->score((int)$id, (string)($byId[$id]['code'] ?? ''), (string)($byId[$id]['name'] ?? ''), $groups[$id] ?? [], $smc);
            }
        } else {
            $out[0] = ['store_id' => (int)$ids[0], 'code' => (string)($byId[$ids[0]]['code'] ?? ''), 'name' => (string)($byId[$ids[0]]['name'] ?? '')] + $out[0];
        }
        return ['rows' => $out];
    }

    /**
     * @param array<int, array<string, mixed>> $reviews one row per review
     * @return array<string, mixed>
     */
    private function score(int $storeId, string $code, string $name, array $reviews, bool $smc): array
    {
        $approved = array_filter($reviews, static fn(array $r) => (int)$r['status_id'] === self::APPROVED);
        $rated = array_filter($approved, static fn(array $r) => $r['stars'] !== null);
        $dist = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        foreach ($rated as $r) {
            $dist[max(1, min(5, (int)round((float)$r['stars'])))]++;
        }
        $last = $reviews ? max(array_column($reviews, 'created_at')) : null;
        $n = count($approved);
        $row = [
            'store_id' => $storeId, 'code' => $code, 'name' => $name,
            'avg' => $rated ? round(array_sum(array_map(static fn($r) => (float)$r['stars'], $rated)) / count($rated), 2) : null,
            'approved' => $n,
            'pending' => count(array_filter($reviews, static fn(array $r) => (int)$r['status_id'] === self::PENDING)),
            'dist' => array_values($dist),
            'last_at' => $last ? $this->isoUtc((string)$last) : null,
        ];
        if ($smc) {
            $share = static fn(callable $f) => $n ? count(array_filter($approved, $f)) / $n * 100 : null;
            $row += [
                'reply_pct' => $share(static fn($r) => trim((string)$r['reply']) !== ''),
                'photos_pct' => $share(static fn($r) => (int)$r['photos'] > 0),
                'verified_pct' => $share(static fn($r) => (int)$r['verified'] === 1),
            ];
        }
        return $row;
    }

    private function productEntity(): int
    {
        return (int)$this->resource->getConnection()->fetchOne(
            'SELECT entity_id FROM ' . $this->table('review_entity') . " WHERE entity_code = 'product'"
        );
    }

    /**
     * First word of a nickname; a nickname typed as an email must not leak the address.
     */
    public static function firstName(string $nickname): string
    {
        $nick = preg_split('/\s+/', trim($nickname))[0] ?? '';
        if (str_contains($nick, '@')) {
            $nick = explode('@', $nick)[0] !== '' ? explode('@', $nick)[0] : '—';
        }
        return $nick;
    }
}
