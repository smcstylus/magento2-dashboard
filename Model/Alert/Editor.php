<?php
/**
 * SMCstylus_Dashboard – Customers to help (1.15.0): the marks an admin puts on an alert from the panel of the To do card
 * (contacted, resolved with an outcome and a note). The shop's policy for customers not subscribed to the newsletter is
 * enforced here, not only in the interface.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Alert;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\Dashboard\Model\Card\Loader;
use SMCstylus\Dashboard\Model\Config;

class Editor
{
    /** The fixed list of outcomes of a resolved alert; `other` needs a note. */
    public const OUTCOMES = ['paid_other_method', 'paid_other_card', 'ordered_alone', 'gave_up', 'unreachable', 'no_action_needed', 'other'];

    public const NOTE_MAX = 500;

    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /** @var Config */
    private Config $config;

    /** @var CacheInterface */
    private CacheInterface $cache;

    /**
     * @param ResourceConnection $resource
     * @param Config $config
     * @param CacheInterface $cache
     */
    public function __construct(ResourceConnection $resource, Config $config, CacheInterface $cache)
    {
        $this->resource = $resource;
        $this->config = $config;
        $this->cache = $cache;
    }

    /**
     * contact: status `contacted` (refused for an unsubscribed customer when the policy is `block`, and for a resolved alert);
     * resolve: status `resolved` with an outcome from OUTCOMES (`other` needs a note), allowed in every policy and also on an
     * alert already resolved, so a person can correct an automatic outcome. Both record who and when (UTC); `note` in the
     * post replaces the stored note (empty clears it), a post without `note` keeps it.
     *
     * @param string $action contact | resolve
     * @param array<string, mixed> $post outcome, note
     * @param string $adminUser the user name of the admin who marks the alert
     * @return array{ok: bool, error: string}
     */
    public function save(int $id, string $action, array $post, string $adminUser): array
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(Detector::TABLE);
        try {
            $alert = $db->isTableExists($table) ? $db->fetchRow('SELECT status, subscribed FROM ' . $table . ' WHERE alert_id = ?', [$id]) : false;
            if (!$alert) {
                throw new LocalizedException(__('The alert was removed or does not exist.'));
            }
            $data = ['handled_by' => mb_substr($adminUser, 0, 64), 'handled_at' => gmdate('Y-m-d H:i:s')];
            if (array_key_exists('note', $post)) {
                $note = mb_substr(trim(str_replace("\r\n", "\n", (string)$post['note'])), 0, self::NOTE_MAX);
                $data['note'] = $note === '' ? null : $note;
            }
            if ($action === 'contact') {
                if ($alert['status'] === 'resolved') {
                    throw new LocalizedException(__('This alert is already resolved.'));
                }
                if (!(int)$alert['subscribed'] && $this->config->getAlertsUnsubscribedPolicy() === 'block') {
                    throw new LocalizedException(__('This customer is not subscribed to the newsletter; the shop settings do not allow contacting them.'));
                }
                $data['status'] = 'contacted';
            } elseif ($action === 'resolve') {
                $outcome = (string)($post['outcome'] ?? '');
                if (!in_array($outcome, self::OUTCOMES, true)) {
                    throw new LocalizedException(__('Choose an outcome.'));
                }
                if ($outcome === 'other' && ($data['note'] ?? null) === null) {
                    throw new LocalizedException(__('Write a note when the outcome is Other.'));
                }
                $data += ['status' => 'resolved', 'outcome' => $outcome, 'auto_resolved' => 0];
            } else {
                throw new LocalizedException(__('Unknown action.'));
            }
            $db->update($table, $data, ['alert_id = ?' => $id]);
        } catch (LocalizedException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        $this->cache->clean([Loader::CACHE_TAG]);
        return ['ok' => true, 'error' => ''];
    }
}
