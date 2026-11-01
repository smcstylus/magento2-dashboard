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

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\Client\CurlFactory;
use SMCstylus\Dashboard\Model\Config;

/**
 * GA4 Data API over REST: service-account JWT (RS256, openssl) -> access token -> runReport / runRealtimeReport.
 * Nothing secret is logged, returned or put into an exception message.
 */
class Ga4Client
{
    use PostsJson;

    private const SERVICE = 'Google';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';
    private const API = 'https://analyticsdata.googleapis.com/v1beta/properties/';
    private const TOKEN_TTL = 3300;
    /** Cache tag of the access tokens: cleared when the settings are saved. */
    public const TOKEN_TAG = 'SMCDASH_GA4_TOKEN';

    /** @var CurlFactory */
    private CurlFactory $curlFactory;
    /** @var Config */
    private Config $config;
    /** @var CacheInterface */
    private CacheInterface $cache;

    /**
     * @param CurlFactory $curlFactory
     * @param Config $config
     * @param CacheInterface $cache
     */
    public function __construct(CurlFactory $curlFactory, Config $config, CacheInterface $cache)
    {
        $this->curlFactory = $curlFactory;
        $this->config = $config;
        $this->cache = $cache;
    }

    /**
     * @return string
     * @throws IntegrationException
     */
    public function accessToken(): string
    {
        $cred = $this->config->getGa4Credentials();
        if ($cred === null) {
            throw (new IntegrationException('The GA4 service account key is missing or not valid.'))->asFatal();
        }
        $key = 'smcdash_ga4_token_' . sha1($cred['client_email']);
        $cached = $this->cache->load($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $now = time();
        $signing = $this->b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']))
            . '.' . $this->b64(json_encode([
                'iss' => $cred['client_email'], 'scope' => self::SCOPE, 'aud' => self::TOKEN_URL,
                'iat' => $now, 'exp' => $now + 3600,
            ]));
        $signature = '';
        $pk = @openssl_pkey_get_private($cred['private_key']);
        if ($pk === false || !openssl_sign($signing, $signature, $pk, OPENSSL_ALGO_SHA256)) {
            throw (new IntegrationException('The GA4 private key is not valid.'))->asFatal();
        }
        $data = $this->decode($this->send(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $signing . '.' . $this->b64($signature),
        ], ['Content-Type' => 'application/x-www-form-urlencoded']));
        $token = (string)($data['access_token'] ?? '');
        if ($token === '') {
            throw (new IntegrationException('Google did not return an access token.'))->asFatal();
        }
        $this->cache->save($token, $key, [self::TOKEN_TAG], self::TOKEN_TTL);
        return $token;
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

    private function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
