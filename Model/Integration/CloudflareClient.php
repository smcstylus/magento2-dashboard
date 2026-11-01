<?php
/**
 * SMCstylus_Dashboard – Cloudflare GraphQL client.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Integration;

use Magento\Framework\HTTP\Client\CurlFactory;
use SMCstylus\Dashboard\Model\Config;

class CloudflareClient
{
    use PostsJson;

    private const SERVICE = 'Cloudflare';
    private const URL = 'https://api.cloudflare.com/client/v4/graphql';
    private const PLAN_PATTERNS = ['not authorized for that account tier', 'does not have access to the path', 'zone plan'];

    /** @var CurlFactory */
    private CurlFactory $curlFactory;
    /** @var Config */
    private Config $config;

    /**
     * @param CurlFactory $curlFactory
     * @param Config $config
     */
    public function __construct(CurlFactory $curlFactory, Config $config)
    {
        $this->curlFactory = $curlFactory;
        $this->config = $config;
    }

    /**
     * @param string $graphql
     * @param array $vars
     * @return array the "data" node
     * @throws PlanLimitException when the plan does not include the dataset
     * @throws IntegrationException
     */
    public function query(string $graphql, array $vars): array
    {
        $token = $this->config->getCloudflareToken();
        if ($token === '') {
            throw (new IntegrationException('The Cloudflare API token is missing.'))->asFatal();
        }
        [$status, $raw] = $this->send(
            self::URL,
            json_encode(['query' => $graphql, 'variables' => (object)$vars]),
            ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json']
        );
        $data = json_decode($raw, true);
        if (!is_array($data) || ($status !== 200 && empty($data['errors']))) {
            throw IntegrationException::fromResponse($status, $raw);
        }
        if (!empty($data['errors'])) {
            $text = '';
            foreach ($data['errors'] as $err) {
                $text .= (is_array($err) ? (string)($err['message'] ?? '') : '') . ' ';
            }
            $safe = IntegrationException::sanitize($text);
            foreach (self::PLAN_PATTERNS as $p) {
                if (stripos($text, $p) !== false) {
                    throw new PlanLimitException($safe);
                }
            }
            throw new IntegrationException($safe !== '' ? $safe : 'Cloudflare returned an error.');
        }
        return (array)($data['data'] ?? []);
    }
}
