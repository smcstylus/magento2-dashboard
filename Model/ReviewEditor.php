<?php
/**
 * SMCstylus_Dashboard – The review pop-up of the Reviews card: reads a product review with what Marketing > All Reviews > edit
 * shows and saves, approves or deletes it the way that page does. With SMCstylus_Reviews enabled it also reads the shop reply,
 * the verified flag, the helpful votes and the photos; their changes (reply, notify the author, photo delete) are saved by
 * that module's own observer of the review save, from the same request fields its edit form posts.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Review\Model\Rating\Option\VoteFactory;
use Magento\Review\Model\RatingFactory;
use Magento\Review\Model\Review;
use Magento\Review\Model\ReviewFactory;
use SMCstylus\Dashboard\Model\Card\Reviews;
use SMCstylus\Dashboard\Model\Card\Stock;

class ReviewEditor
{
    public const STATUSES = [Review::STATUS_APPROVED => 'Approved', Review::STATUS_PENDING => 'Pending', Review::STATUS_NOT_APPROVED => 'Not Approved'];

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var ReviewFactory */
    private ReviewFactory $reviewFactory;
    /** @var RatingFactory */
    private RatingFactory $ratingFactory;
    /** @var VoteFactory */
    private VoteFactory $voteFactory;
    /** @var MessageManager */
    private MessageManager $messages;
    /** @var UrlInterface */
    private UrlInterface $url;
    /** @var Stock */
    private Stock $stock;
    /** @var ProductLinks */
    private ProductLinks $links;
    /** @var Reviews */
    private Reviews $card;
    /** @var ModuleManager */
    private ModuleManager $modules;
    /** @var ObjectManagerInterface */
    private ObjectManagerInterface $objectManager;
    /** @var array session messages that were there before the save */
    private array $before = [];

    /**
     * SMCstylus_Reviews is optional: its classes are reached through the object manager only when it is enabled, so this
     * module compiles and runs without it.
     *
     * @param ResourceConnection $resource
     * @param ReviewFactory $reviewFactory
     * @param RatingFactory $ratingFactory
     * @param VoteFactory $voteFactory
     * @param MessageManager $messages
     * @param UrlInterface $url
     * @param Stock $stock
     * @param ProductLinks $links
     * @param Reviews $card
     * @param ModuleManager $modules
     * @param ObjectManagerInterface $objectManager
     */
    public function __construct(
        ResourceConnection $resource,
        ReviewFactory $reviewFactory,
        RatingFactory $ratingFactory,
        VoteFactory $voteFactory,
        MessageManager $messages,
        UrlInterface $url,
        Stock $stock,
        ProductLinks $links,
        Reviews $card,
        ModuleManager $modules,
        ObjectManagerInterface $objectManager
    ) {
        $this->resource = $resource;
        $this->reviewFactory = $reviewFactory;
        $this->ratingFactory = $ratingFactory;
        $this->voteFactory = $voteFactory;
        $this->messages = $messages;
        $this->url = $url;
        $this->stock = $stock;
        $this->links = $links;
        $this->card = $card;
        $this->modules = $modules;
        $this->objectManager = $objectManager;
    }

    /**
     * @return array<string, mixed>|null null when there is no such product review
     */
    public function load(int $id): ?array
    {
        $db = $this->resource->getConnection();
        $r = $db->fetchRow(
            'SELECT r.review_id, r.created_at, r.status_id, r.entity_pk_value product_id, d.title, d.detail, d.nickname, d.customer_id, d.store_id
             FROM ' . $this->table('review') . ' r JOIN ' . $this->table('review_detail') . ' d ON d.review_id = r.review_id
             JOIN ' . $this->table('review_entity') . " e ON e.entity_id = r.entity_id AND e.entity_code = 'product' WHERE r.review_id = ?",
            [$id]
        );
        if (!$r) {
            return null;
        }
        $productId = (int)$r['product_id'];
        $on = array_map('intval', $db->fetchCol('SELECT store_id FROM ' . $this->table('review_store') . ' WHERE review_id = ?', [$id]));
        $stores = [];
        foreach ($db->fetchAll('SELECT store_id, code, name FROM ' . $this->table('store') . ' WHERE store_id > 0 ORDER BY sort_order, store_id') as $s) {
            $stores[] = ['id' => (int)$s['store_id'], 'code' => (string)$s['code'], 'name' => (string)$s['name'], 'on' => in_array((int)$s['store_id'], $on, true)];
        }
        $customer = null;
        if ((int)$r['customer_id'] > 0) {
            $c = $db->fetchRow('SELECT entity_id, firstname, lastname, email FROM ' . $this->table('customer_entity') . ' WHERE entity_id = ?', [(int)$r['customer_id']]);
            if ($c) {
                $customer = ['id' => (int)$c['entity_id'], 'name' => trim($c['firstname'] . ' ' . $c['lastname']), 'email' => (string)$c['email'],
                    'url' => $this->url->getUrl('customer/index/edit', ['id' => (int)$c['entity_id']])];
            }
        }
        $link = $this->links->get([$productId])[$productId] ?? ['url' => null, 'admin_url' => null];
        $out = [
            'id' => $id,
            'status_id' => (int)$r['status_id'],
            'statuses' => array_map(static fn($k, $v) => ['id' => $k, 'label' => (string)__($v)], array_keys(self::STATUSES), self::STATUSES),
            'nickname' => (string)$r['nickname'],
            'title' => (string)$r['title'],
            'detail' => (string)$r['detail'],
            'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int)strtotime($r['created_at'] . ' UTC')),
            'product' => ['id' => $productId, 'name' => (string)($this->stock->names([$productId])[$productId] ?? ''),
                'sku' => (string)$db->fetchOne('SELECT sku FROM ' . $this->table('catalog_product_entity') . ' WHERE entity_id = ?', [$productId])] + $link,
            'stores' => $stores,
            'customer' => $customer,
            'ratings' => $this->ratings($id),
            'admin_url' => $this->url->getUrl('review/product/edit', ['id' => $id]),
        ];
        if ($this->card->smcReviews()) {
            $out['smc'] = $this->smc($id, (int)$r['store_id']);
        }
        return $out;
    }

    /**
     * @param string $action save | approve | delete
     * @param array<string, mixed> $post the request fields (status_id, nickname, title, detail, stores[], ratings[id] = option id)
     * @return array{ok: bool, error?: string, deleted?: bool, messages: list<array{type: string, text: string}>, review?: array}
     */
    public function save(int $id, string $action, array $post): array
    {
        $review = $this->reviewFactory->create()->load($id);
        if (!$review->getId() || $this->load($id) === null) {
            return ['ok' => false, 'error' => (string)__('The review was removed by another user or does not exist.'), 'messages' => []];
        }
        $this->before = $this->messages->getMessages(false)->getItems();
        try {
            if ($action === 'delete') {
                $review->aggregate()->delete();
                return ['ok' => true, 'deleted' => true, 'messages' => $this->drainMessages()];
            }
            if ($action === 'approve') {
                $review->setStatusId(Review::STATUS_APPROVED)->save();
            } elseif ($action === 'save') {
                $review->addData($this->validated($review, $post))->save();
                $this->saveRatings($review, (array)($post['ratings'] ?? []));
            } else {
                throw new LocalizedException(__('Unknown action.'));
            }
            $review->aggregate();
        } catch (LocalizedException $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'messages' => $this->drainMessages()];
        }
        return ['ok' => true, 'messages' => $this->drainMessages(), 'review' => $this->load($id)];
    }

    /**
     * @throws LocalizedException
     */
    private function validated(Review $review, array $post): array
    {
        $data = [];
        foreach (['nickname', 'title', 'detail'] as $field) {
            $data[$field] = trim(str_replace("\r\n", "\n", (string)($post[$field] ?? '')));
            if ($data[$field] === '') {
                throw new LocalizedException(__('Nickname, summary and review are required.'));
            }
        }
        $status = (int)($post['status_id'] ?? 0);
        if (!isset(self::STATUSES[$status])) {
            throw new LocalizedException(__('Unknown review status.'));
        }
        $data['status_id'] = $status;
        $db = $this->resource->getConnection();
        $known = array_map('intval', $db->fetchCol('SELECT store_id FROM ' . $this->table('store') . ' WHERE store_id > 0'));
        $stores = array_values(array_intersect(array_map('intval', (array)($post['stores'] ?? [])), $known));
        if (!$stores) {
            throw new LocalizedException(__('Choose at least one store view.'));
        }
        // the admin store (0) row that Magento keeps for every review stays
        $had = array_map('intval', $db->fetchCol('SELECT store_id FROM ' . $this->table('review_store') . ' WHERE review_id = ?', [(int)$review->getId()]));
        $data['stores'] = in_array(0, $had, true) ? array_merge([0], $stores) : $stores;
        return $data;
    }

    /**
     * Same as Magento's review save: an existing vote of a rating is changed, a missing one added; options of another rating are ignored.
     *
     * @param array<int|string, mixed> $ratings rating id => option id
     */
    private function saveRatings(Review $review, array $ratings): void
    {
        if (!$ratings) {
            return;
        }
        $db = $this->resource->getConnection();
        $valid = $db->fetchPairs('SELECT option_id, rating_id FROM ' . $this->table('rating_option'));
        $votes = $this->voteFactory->create()->getResourceCollection()->setReviewFilter($review->getId())->addOptionInfo()->load()->addRatingOptions();
        foreach ($ratings as $ratingId => $optionId) {
            if ((int)($valid[(int)$optionId] ?? 0) !== (int)$ratingId) {
                continue;
            }
            $vote = $votes->getItemByColumnValue('rating_id', (int)$ratingId);
            if ($vote) {
                $this->ratingFactory->create()->setVoteId($vote->getId())->setReviewId($review->getId())->updateOptionVote((int)$optionId);
            } else {
                $this->ratingFactory->create()->setRatingId((int)$ratingId)->setReviewId($review->getId())
                    ->addOptionVote((int)$optionId, $review->getEntityPkValue());
            }
        }
    }

    /**
     * The ratings the storefront shows for this review: active product ratings assigned to one of the review's store
     * views (as on the product page), plus any rating the review already has a vote for; with options and the chosen one.
     */
    private function ratings(int $reviewId): array
    {
        $db = $this->resource->getConnection();
        $chosen = $db->fetchPairs('SELECT rating_id, option_id FROM ' . $this->table('rating_option_vote') . ' WHERE review_id = ?', [$reviewId]);
        $stores = array_map('intval', $db->fetchCol('SELECT store_id FROM ' . $this->table('review_store') . ' WHERE review_id = ? AND store_id > 0', [$reviewId]));
        // a review visible only in the admin store keeps every active rating
        $inStores = $stores
            ? ' AND EXISTS (SELECT 1 FROM ' . $this->table('rating_store') . ' rs WHERE rs.rating_id = r.rating_id AND rs.store_id IN (' . implode(',', $stores) . '))'
            : '';
        $rows = $db->fetchAll(
            'SELECT r.rating_id, r.rating_code FROM ' . $this->table('rating') . ' r JOIN ' . $this->table('rating_entity')
            . " e ON e.entity_id = r.entity_id AND e.entity_code = 'product' WHERE (r.is_active = 1" . $inStores . ')'
            . ($chosen ? ' OR r.rating_id IN (' . implode(',', array_map('intval', array_keys($chosen))) . ')' : '') . ' ORDER BY r.position, r.rating_id'
        );
        $options = [];
        foreach ($db->fetchAll('SELECT option_id, rating_id, value FROM ' . $this->table('rating_option') . ' ORDER BY rating_id, position, value') as $o) {
            $options[(int)$o['rating_id']][] = ['id' => (int)$o['option_id'], 'value' => (int)$o['value']];
        }
        $out = [];
        foreach ($rows as $r) {
            $rid = (int)$r['rating_id'];
            $out[] = ['id' => $rid, 'code' => (string)$r['rating_code'], 'options' => $options[$rid] ?? [], 'option_id' => isset($chosen[$rid]) ? (int)$chosen[$rid] : null];
        }
        return $out;
    }

    /**
     * SMCstylus_Reviews data of a review, through its own services.
     */
    private function smc(int $id, int $storeId): array
    {
        $row = $this->objectManager->get('SMCstylus\Reviews\Model\ReviewData')->get($id);
        $photos = $this->objectManager->get('SMCstylus\Reviews\Model\Photos')->forReviews([$id])[$id] ?? [];
        $email = (string)$this->objectManager->get('SMCstylus\Reviews\Model\ReplyMailer')->authorEmail($id);
        $mailOn = (bool)$this->objectManager->get('SMCstylus\Reviews\Model\Config')->replyEmail($storeId);
        $iso = static fn($t) => $t ? gmdate('Y-m-d\TH:i:s\Z', (int)strtotime($t . ' UTC')) : null;
        return [
            'reply' => (string)$row['reply'],
            'reply_at' => $iso($row['reply_at']),
            'reply_by' => (string)$row['reply_admin_user'],
            'notified_at' => $iso($row['reply_notified_at']),
            'verified' => (bool)$row['verified'],
            'helpful_yes' => (int)$row['helpful_yes'],
            'helpful_no' => (int)$row['helpful_no'],
            'photos' => array_map(static fn(array $p) => ['id' => (int)$p['id'], 'thumb' => (string)$p['thumb'], 'url' => (string)$p['url']], $photos),
            'author_email' => $email,
            'can_notify' => $email !== '' && $mailOn,
            'notify_off' => $email !== '' && !$mailOn,
        ];
    }

    /**
     * Messages added during the save (by Magento or SMCstylus_Reviews), taken off the session so they do not show on the next
     * page; messages that were already waiting stay.
     *
     * @return list<array{type: string, text: string}>
     */
    private function drainMessages(): array
    {
        $out = [];
        foreach ($this->messages->getMessages(true)->getItems() as $m) {
            if (!in_array($m, $this->before, true)) {
                $out[] = ['type' => (string)$m->getType(), 'text' => (string)$m->getText()];
            }
        }
        if ($this->before) {
            $this->messages->addMessages($this->before);
        }
        return $out;
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
