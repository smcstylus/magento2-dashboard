<?php
/**
 * SMCstylus_Dashboard – Customers to help (1.15.0): the five detection rules and the life of the alert rows
 * (detect, refresh the newsletter flag, auto-resolve, expire, purge).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Alert;

use Magento\Framework\App\ResourceConnection;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\MainCore\Logger\LoggerManager;

class Detector
{
    public const TABLE = 'smcstylus_dashboard_alert';

    /** Cart rules by precedence: a cart (or an e-mail's alert) takes the highest one it meets. */
    public const CART_RULES = ['place_failed' => 3, 'stuck_payment' => 2, 'stuck_shipping' => 1];

    /** Order states that do not count as "the customer ordered" (a failed retry must not close a cart alert). */
    private const NOT_ORDERED = ['canceled', 'pending_payment', 'payment_review'];

    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var Config */
    private Config $config;

    /** @var LoggerManager */
    private LoggerManager $loggerManager;

    /**
     * @param ResourceConnection $resource
     * @param Config $config
     * @param LoggerManager $loggerManager
     */
    public function __construct(ResourceConnection $resource, Config $config, LoggerManager $loggerManager)
    {
        $this->resource = $resource;
        $this->config = $config;
        $this->loggerManager = $loggerManager;
    }

    /**
     * Detect, refresh `subscribed`, auto-resolve, expire, purge; a no-op when switched off or before setup:upgrade.
     *
     * @return array{created: int, updated: int, resolved: int, expired: int, purged: int}
     */
    public function run(\DateTimeImmutable $now): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'resolved' => 0, 'expired' => 0, 'purged' => 0];
        if (!$this->config->isAlertsEnabled() || !$this->resource->getConnection()->isTableExists($this->table(self::TABLE))) {
            return $counts;
        }
        $at = $this->utc($now);
        [$counts['created'], $counts['updated']] = $this->store($this->candidates($now), $at);
        $this->refreshSubscribed();
        $counts['resolved'] = $this->autoResolve($at);
        $counts['expired'] = $this->expire($at, $this->utc($now->modify('-' . $this->config->getAlertExpireDays() . ' days')));
        $counts['purged'] = (int)$this->resource->getConnection()->delete($this->table(self::TABLE), [
            'status = ?' => 'resolved',
            'handled_at < ?' => $this->utc($now->modify('-' . $this->config->getAlertPurgeDays() . ' days')),
        ]);
        // `updated` alone (open alerts seen again) is every run's normal state: not worth a log line every 15 minutes
        if ($counts['created'] + $counts['resolved'] + $counts['expired'] + $counts['purged'] > 0) {
            $this->loggerManager->getForModule('SMCstylus_Dashboard')->info('Alerts: ' . http_build_query($counts, '', ' '));
        }
        return $counts;
    }

    /**
     * What the rules see now, without writing anything: cart candidates newest first, then the order ones.
     *
     * @return list<array{rule: string, dedupe_key: string, email: string, store_id: int, quote_id: ?int, order_id: ?int,
     *     name: string, phone: string, amount: float, currency: string, context: array<string, mixed>, updated_at?: string}>
     *     cart candidates also carry the quote's `updated_at` (UTC), used against resolved alerts of the same e-mail
     */
    public function candidates(\DateTimeImmutable $now): array
    {
        return array_merge($this->carts($now), $this->noEmail($now), $this->paymentPending($now));
    }

    /**
     * Active carts with products and no order, idle past a threshold within cart_max_age_days, whose e-mail placed no
     * valid order since, each classified once by precedence (one scan of `quote` instead of one per rule).
     */
    private function carts(\DateTimeImmutable $now): array
    {
        $db = $this->resource->getConnection();
        $placeCut = $this->utc($now->modify('-' . $this->config->getAlertMinutes('place_failed') . ' minutes'));
        $stuckCut = $this->utc($now->modify('-' . $this->config->getAlertMinutes('stuck') . ' minutes'));
        $qa = $this->table('quote_address');
        $address = static fn(string $type) => "(SELECT MIN(x.address_id) FROM $qa x WHERE x.quote_id = q.entity_id AND x.address_type = '$type')";
        $rows = $db->fetchAll(
            'SELECT q.entity_id, q.store_id, q.is_virtual, q.updated_at, q.items_count, q.base_grand_total, q.base_currency_code, q.customer_email,
                q.customer_firstname, q.customer_lastname, q.coupon_code, q.reserved_order_id,
                b.email b_email, b.firstname b_firstname, b.lastname b_lastname, b.telephone b_telephone,
                s.email s_email, s.firstname s_firstname, s.lastname s_lastname, s.telephone s_telephone, s.city s_city, s.country_id s_country,
                s.shipping_method,
                (SELECT p.method FROM ' . $this->table('quote_payment') . ' p WHERE p.quote_id = q.entity_id ORDER BY p.payment_id DESC LIMIT 1) payment,
                EXISTS(SELECT 1 FROM ' . $this->table('quote_shipping_rate') . ' r WHERE r.address_id = s.address_id) has_rates
             FROM ' . $this->table('quote') . " q
             LEFT JOIN $qa b ON b.address_id = " . $address('billing') . "
             LEFT JOIN $qa s ON s.address_id = " . $address('shipping') . '
             WHERE q.updated_at >= ? AND q.updated_at < ? AND q.is_active = 1 AND q.items_count > 0
               AND NOT EXISTS (SELECT 1 FROM ' . $this->table('sales_order') . ' o WHERE o.quote_id = q.entity_id)
             ORDER BY q.updated_at DESC, q.entity_id DESC',
            [$oldest = $this->utc($now->modify('-' . $this->config->getAlertCartMaxAgeDays() . ' days')), max($placeCut, $stuckCut)]
        );
        $ordered = $rows ? $this->orderedSince($oldest) : [];
        $out = [];
        foreach ($rows as $r) {
            $rule = $this->cartRule($r, $placeCut, $stuckCut);
            $contact = $this->contact([$r['customer_email'], $r['b_email'], $r['s_email']],
                [[$r['b_firstname'], $r['b_lastname']], [$r['s_firstname'], $r['s_lastname']], [$r['customer_firstname'], $r['customer_lastname']]],
                [$r['b_telephone'], $r['s_telephone']]);
            // the customer ordered (from another cart or device) after leaving this one: nobody to help
            if ($rule === null || $contact === null || ($ordered[$contact['email']] ?? '') >= (string)$r['updated_at']) {
                continue;
            }
            $id = (int)$r['entity_id'];
            $out[] = ['rule' => $rule, 'dedupe_key' => 'cart:' . $id, 'store_id' => (int)$r['store_id'], 'quote_id' => $id, 'order_id' => null]
                + $contact + [
                    'amount' => (float)$r['base_grand_total'],
                    'currency' => (string)$r['base_currency_code'],
                    'context' => [
                        'stage' => $this->stage($r),
                        'shipping' => (string)$r['shipping_method'],
                        'payment' => (string)$r['payment'],
                        'coupon' => (string)$r['coupon_code'],
                        'items' => (int)$r['items_count'],
                        'at' => (string)$r['updated_at'],
                    ],
                    'updated_at' => (string)$r['updated_at'],
                ];
        }
        return $out;
    }

    /**
     * Lower-cased e-mail => latest created_at of its valid orders (not canceled / pending_payment / payment_review) since
     * $since. One range read on sales_order.created_at per run, compared in PHP, instead of a lookup per cart; $since is
     * the carts' own look-back, so every order newer than a candidate cart is in it. Only sales_order.customer_email is
     * read (Magento fills it for guests too), not the order's billing address e-mail.
     *
     * @return array<string, string>
     */
    private function orderedSince(string $since): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchPairs(
            'SELECT LOWER(TRIM(o.customer_email)), MAX(o.created_at) FROM ' . $this->table('sales_order') . ' o
             WHERE o.created_at >= ? AND o.customer_email IS NOT NULL AND ' . $db->quoteInto('o.state NOT IN (?)', self::NOT_ORDERED) . '
             GROUP BY 1',
            [$since]
        );
    }

    /**
     * place_failed > stuck_payment > stuck_shipping; null = none. A virtual cart needs no shipping step.
     */
    private function cartRule(array $r, string $placeCut, string $stuckCut): ?string
    {
        if ((string)$r['reserved_order_id'] !== '' && $r['updated_at'] < $placeCut) {
            return 'place_failed';
        }
        if ($r['updated_at'] >= $stuckCut) {
            return null;
        }
        $virtual = (int)$r['is_virtual'] === 1;
        $method = (string)$r['shipping_method'] !== '';
        if ((string)$r['payment'] !== '' && ($method || $virtual)) {
            return 'stuck_payment';
        }
        // "with an address" (spec §4) = the shipping address has name, city and country, as ActiveCarts' progress step
        return !$virtual && !$method && !(int)$r['has_rates'] && $this->hasAddress($r) ? 'stuck_shipping' : null;
    }

    private function hasAddress(array $r): bool
    {
        return trim((string)$r['s_firstname']) !== '' && trim((string)$r['s_city']) !== '' && (string)$r['s_country'] !== '';
    }

    /**
     * The furthest checkout step the cart reached: placing, payment, shipping, address or cart.
     */
    private function stage(array $r): string
    {
        if ((string)$r['reserved_order_id'] !== '') {
            return 'placing';
        }
        if ((string)$r['payment'] !== '') {
            return 'payment';
        }
        if ((string)$r['shipping_method'] !== '') {
            return 'shipping';
        }
        return $this->hasAddress($r) ? 'address' : 'cart';
    }

    /**
     * Orders whose confirmation e-mail did not leave; orders waiting for their payment (pending_payment,
     * payment_review) send it later by design and are left to payment_pending, so one order never makes two alerts.
     */
    private function noEmail(\DateTimeImmutable $now): array
    {
        $db = $this->resource->getConnection();
        return $this->orders('no_email', $now, $this->config->getAlertMinutes('no_email'),
            'o.send_email = 1 AND (o.email_sent IS NULL OR o.email_sent = 0) AND ' . $db->quoteInto('o.state NOT IN (?)', self::NOT_ORDERED));
    }

    /**
     * Orders still in pending_payment, except the payment methods that wait on purpose (offline ones, from the settings).
     */
    private function paymentPending(\DateTimeImmutable $now): array
    {
        $db = $this->resource->getConnection();
        $offline = $this->config->getAlertOfflineMethods();
        return $this->orders('payment_pending', $now, $this->config->getAlertMinutes('payment_pending'),
            "o.state = 'pending_payment'" . ($offline ? ' AND (p.method IS NULL OR ' . $db->quoteInto('p.method NOT IN (?)', $offline) . ')' : ''));
    }

    /**
     * Orders created more than $minutes ago that match $where. Like the cart rules they look back cart_max_age_days at
     * most, so the first run on an old shop does not raise an alert for every historic order.
     */
    private function orders(string $rule, \DateTimeImmutable $now, int $minutes, string $where): array
    {
        $db = $this->resource->getConnection();
        $soa = $this->table('sales_order_address');
        $rows = $db->fetchAll(
            'SELECT o.entity_id, o.store_id, o.state, o.status, o.increment_id, o.customer_email, o.customer_firstname, o.customer_lastname,
                o.base_grand_total, o.base_currency_code, o.created_at, p.method, a.email a_email, a.firstname a_firstname, a.lastname a_lastname, a.telephone a_telephone
             FROM ' . $this->table('sales_order') . ' o
             LEFT JOIN ' . $this->table('sales_order_payment') . " p ON p.parent_id = o.entity_id
             LEFT JOIN $soa a ON a.entity_id = (SELECT MIN(x.entity_id) FROM $soa x WHERE x.parent_id = o.entity_id AND x.address_type = 'billing')
             WHERE o.created_at >= ? AND o.created_at < ? AND $where
             ORDER BY o.created_at DESC, o.entity_id DESC",
            [$this->utc($now->modify('-' . $this->config->getAlertCartMaxAgeDays() . ' days')), $this->utc($now->modify("-$minutes minutes"))]
        );
        $out = [];
        foreach ($rows as $r) {
            $contact = $this->contact([$r['customer_email'], $r['a_email']],
                [[$r['a_firstname'], $r['a_lastname']], [$r['customer_firstname'], $r['customer_lastname']]], [$r['a_telephone']]);
            if ($contact === null) {
                continue;
            }
            $id = (int)$r['entity_id'];
            $out[$id] = ['rule' => $rule, 'dedupe_key' => 'order:' . $id, 'store_id' => (int)$r['store_id'], 'quote_id' => null, 'order_id' => $id]
                + $contact + [
                    'amount' => (float)$r['base_grand_total'],
                    'currency' => (string)$r['base_currency_code'],
                    'context' => ['status' => (string)$r['status'], 'payment' => (string)$r['method'], 'increment_id' => (string)$r['increment_id'],
                        'at' => (string)$r['created_at']],
                ];
        }
        return array_values($out);
    }

    /**
     * The contact of an alert: the first non-empty e-mail (lower-cased), name and phone of the given sources, in order;
     * null when there is no e-mail (nobody to help).
     *
     * @param array<string|null> $emails
     * @param array<array{0: string|null, 1: string|null}> $names
     * @param array<string|null> $phones
     * @return array{email: string, name: string, phone: string}|null
     */
    private function contact(array $emails, array $names, array $phones): ?array
    {
        $first = static function (array $values): string {
            foreach ($values as $v) {
                $v = trim((string)$v);
                if ($v !== '') {
                    return $v;
                }
            }
            return '';
        };
        $email = mb_strtolower($first($emails));
        if ($email === '') {
            return null;
        }
        $name = $first(array_map(static fn(array $n) => trim((string)$n[0] . ' ' . (string)$n[1]), $names));
        return ['email' => mb_substr($email, 0, 255), 'name' => mb_substr($name, 0, 255), 'phone' => mb_substr($first($phones), 0, 64)];
    }

    /**
     * Writes the candidates: an order alert per order; for carts one unresolved alert per e-mail, moved to the newest
     * cart, its rule only going up. A row already resolved is never reopened.
     *
     * @return array{0: int, 1: int} created, updated
     */
    private function store(array $candidates, string $at): array
    {
        if (!$candidates) {
            return [0, 0];
        }
        $db = $this->resource->getConnection();
        $t = $this->table(self::TABLE);
        $existing = $db->fetchAssoc(
            "SELECT dedupe_key, alert_id, status, rule FROM $t WHERE " . $db->quoteInto('dedupe_key IN (?)', array_column($candidates, 'dedupe_key'))
        );
        // a cart not touched since a cart alert of its e-mail was resolved belongs to that closed case (it may have been folded
        // into it as an older cart of the e-mail): only a cart changed after the resolution opens a new alert
        $cartEmails = array_values(array_unique(array_column(array_filter($candidates, static fn($c) => $c['order_id'] === null), 'email')));
        $closed = $cartEmails ? $db->fetchPairs(
            "SELECT email, MAX(COALESCE(handled_at, last_seen_at)) FROM $t WHERE status = 'resolved' AND "
            . $db->quoteInto('rule IN (?)', array_keys(self::CART_RULES)) . ' AND ' . $db->quoteInto('email IN (?)', $cartEmails) . ' GROUP BY email'
        ) : [];
        $carts = $groups = [];
        foreach ($candidates as $c) {
            if (($existing[$c['dedupe_key']]['status'] ?? '') === 'resolved'
                || ($c['order_id'] === null && isset($closed[$c['email']]) && $c['updated_at'] <= $closed[$c['email']])) {
                continue;
            }
            if ($c['order_id'] === null) {
                $carts[$c['email']][] = $c; // newest cart first, as candidates() lists them
            } else {
                $groups[] = [$c];
            }
        }
        $open = [];
        $emails = array_map('strval', array_keys($carts));
        $groups = array_merge(array_values($carts), $groups);
        if ($emails) {
            // ordered by id, so the newest unresolved row of an e-mail wins
            $open = $db->fetchAssoc(
                "SELECT email, alert_id, rule FROM $t WHERE status <> 'resolved' AND "
                . $db->quoteInto('rule IN (?)', array_keys(self::CART_RULES)) . ' AND ' . $db->quoteInto('email IN (?)', $emails) . ' ORDER BY alert_id'
            );
        }
        $created = $updated = 0;
        $used = [];
        foreach ($groups as $group) {
            $c = $group[0];
            $rule = $c['rule'];
            if ($c['order_id'] === null) {
                foreach ($group as $cart) {
                    $rule = self::CART_RULES[$cart['rule']] > self::CART_RULES[$rule] ? $cart['rule'] : $rule;
                }
            }
            // ponytail: a cart whose e-mail changed may leave two unresolved rows for one e-mail; they expire on their own
            $target = $existing[$c['dedupe_key']] ?? null;
            if ($target === null && $c['order_id'] === null && isset($open[$c['email']]) && !isset($used[$open[$c['email']]['alert_id']])) {
                $target = $open[$c['email']];
            }
            if ($target !== null && isset(self::CART_RULES[$target['rule']], self::CART_RULES[$rule])
                && self::CART_RULES[$target['rule']] > self::CART_RULES[$rule]) {
                $rule = $target['rule'];
            }
            $fields = ['rule' => $rule, 'dedupe_key' => $c['dedupe_key'], 'store_id' => $c['store_id'], 'quote_id' => $c['quote_id'],
                'order_id' => $c['order_id'], 'email' => $c['email'], 'name' => $c['name'], 'phone' => $c['phone'], 'amount' => $c['amount'],
                'currency' => $c['currency'], 'context' => json_encode($c['context'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'last_seen_at' => $at, 'happened_at' => ($c['context']['at'] ?? '') !== '' ? $c['context']['at'] : $at];
            if ($target !== null) {
                $used[$target['alert_id']] = true;
                $db->update($t, $fields, ['alert_id = ?' => (int)$target['alert_id']]);
                $updated++;
                continue;
            }
            // ponytail: two runs at once (cron + CLI) meet on the unique key instead of failing; the caller's lock is the real guard
            $created += $db->insertOnDuplicate($t, $fields + ['status' => 'open', 'detected_at' => $at], ['last_seen_at']) === 1 ? 1 : 0;
        }
        return [$created, $updated];
    }

    /**
     * subscribed = an exact e-mail row of newsletter_subscriber with status 1 (the columns' collation ignores case).
     */
    private function refreshSubscribed(): void
    {
        $this->resource->getConnection()->query(
            'UPDATE ' . $this->table(self::TABLE) . ' a SET a.subscribed = IF(EXISTS(SELECT 1 FROM ' . $this->table('newsletter_subscriber')
            . " n WHERE n.subscriber_email = a.email AND n.subscriber_status = 1), 1, 0) WHERE a.status <> 'resolved'"
        );
    }

    /**
     * Cart alerts whose cart became an order or whose e-mail ordered after the alert (orders still waiting for payment,
     * in review or canceled do not count) → ordered_alone; no_email once the e-mail left; payment_pending once the order
     * left pending_payment (ordered_alone, or no_action_needed when it was canceled). A human outcome is kept.
     */
    private function autoResolve(string $at): int
    {
        $db = $this->resource->getConnection();
        $t = $this->table(self::TABLE);
        $so = $this->table('sales_order');
        $ordered = $db->quoteInto('o.state NOT IN (?)', self::NOT_ORDERED);
        $set = static fn(string $outcome) => "a.status = 'resolved', a.auto_resolved = 1, a.handled_at = " . $db->quote($at)
            . ", a.outcome = IF(a.outcome IS NULL OR a.outcome = '', $outcome, a.outcome)";
        $resolved = $db->query(
            "UPDATE $t a SET " . $set("'ordered_alone'") . " WHERE a.status <> 'resolved' AND " . $db->quoteInto('a.rule IN (?)', array_keys(self::CART_RULES))
            . " AND (EXISTS(SELECT 1 FROM $so o WHERE o.quote_id = a.quote_id AND $ordered)
                OR EXISTS(SELECT 1 FROM $so o WHERE o.created_at > a.detected_at AND o.customer_email = a.email AND $ordered))"
        )->rowCount();
        $resolved += $db->query(
            "UPDATE $t a JOIN $so o ON o.entity_id = a.order_id SET " . $set("'no_action_needed'")
            . " WHERE a.status <> 'resolved' AND a.rule = 'no_email' AND o.email_sent = 1"
        )->rowCount();
        $resolved += $db->query(
            "UPDATE $t a JOIN $so o ON o.entity_id = a.order_id SET " . $set("IF(o.state = 'canceled', 'no_action_needed', 'ordered_alone')")
            . " WHERE a.status <> 'resolved' AND a.rule = 'payment_pending' AND o.state <> 'pending_payment'"
        )->rowCount();
        return $resolved;
    }

    /**
     * Open or contacted alerts the detector has not seen since $cut (strictly older) close as no_action_needed.
     */
    private function expire(string $at, string $cut): int
    {
        $db = $this->resource->getConnection();
        return $db->query(
            'UPDATE ' . $this->table(self::TABLE) . " SET status = 'resolved', auto_resolved = 1, handled_at = ?,
                outcome = IF(outcome IS NULL OR outcome = '', 'no_action_needed', outcome)
             WHERE status IN ('open', 'contacted') AND last_seen_at < ?",
            [$at, $cut]
        )->rowCount();
    }

    private function utc(\DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
