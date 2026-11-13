<?php
/**
 * SMCstylus_Dashboard – GA4 Data API client.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Integration;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Client\CurlFactory;
use SMCstylus\Dashboard\Model\Config;
use SMCstylus\MainCore\Model\Google\ServiceAccountToken;

/**
 * GA4 Data API over REST: the access token comes from MainCore (the shared Google service-account key and its
 * ServiceAccountToken) -> runReport / runRealtimeReport.
 * Nothing secret is logged, returned or put into an exception message.
 */
class Ga4Client
{
    use PostsJson;

    private const SERVICE = 'Google';
    private const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';
    private const API = 'https://analyticsdata.googleapis.com/v1beta/properties/';

    /** @var CurlFactory */
    private CurlFactory $curlFactory;
    /** @var Config */
    private Config $config;
    /** @var ServiceAccountToken */
    private ServiceAccountToken $token;

    /**
     * @param CurlFactory $curlFactory
     * @param Config $config
     * @param ServiceAccountToken $token
     */
    public function __construct(CurlFactory $curlFactory, Config $config, ServiceAccountToken $token)
    {
        $this->curlFactory = $curlFactory;
        $this->config = $config;
        $this->token = $token;
    }

    /**
     * @return string
     * @throws IntegrationException fatal: without a token no report of the run can work
     */
    public function accessToken(): string
    {
        $cred = $this->config->getGa4Credentials();
        if ($cred === null) {
            throw (new IntegrationException('The Google service account key is missing or not valid (Main Core > Google).'))->asFatal();
        }
        try {
            return $this->token->get($cred, self::SCOPE);
        } catch (LocalizedException $e) {
            // MainCore's texts are fixed: no key, URL or Google description
            throw (new IntegrationException($e->getMessage()))->asFatal();
        }
    }

    /**
     * @param array $body
     * @return array
     * @throws IntegrationException
     */
    public function runReport(array $body): array
    {
        return $this->call('runReport', $body);
    }

    /**
     * @param array $body
     * @return array
     * @throws IntegrationException
     */
    public function runRealtime(array $body): array
    {
        return $this->call('runRealtimeReport', $body);
    }

    private function call(string $method, array $body): array
    {
        $property = $this->config->getGa4PropertyId();
        if ($property === '') {
            throw new IntegrationException('The GA4 property ID is missing.');
        }
        $token = $this->accessToken();
        return $this->decode($this->send(
            self::API . $property . ':' . $method,
            json_encode($body),
            ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json']
        ));
    }

    private function decode(array $response): array
    {
        [$status, $raw] = $response;
        if ($status !== 200) {
            throw IntegrationException::fromResponse($status, $raw);
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new IntegrationException('Google returned an unreadable answer.');
        }
        return $data;
    }
}
