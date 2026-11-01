<?php
/**
 * SMCstylus_Dashboard – Safe HTTP POST for the integration clients.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Integration;

/**
 * A fresh Curl per request (the shared DI Curl would carry another service's Authorization header), connect timeout 8 s,
 * transport errors turned into a fatal IntegrationException with a fixed text (no URL, no header).
 * The using class has a `curlFactory` property and a SERVICE constant ("Google" / "Cloudflare").
 */
trait PostsJson
{
    /**
     * @param string $url
     * @param array|string $body
     * @param array $headers
     * @return array{0: int, 1: string} status, body
     * @throws IntegrationException
     */
    private function send(string $url, $body, array $headers): array
    {
        try {
            $curl = $this->curlFactory->create();
            $curl->setTimeout(30);
            $curl->setOption(CURLOPT_CONNECTTIMEOUT, 8);
            $curl->setHeaders($headers);
            $curl->post($url, $body);
            return [(int)$curl->getStatus(), (string)$curl->getBody()];
        } catch (\Throwable $e) {
            $text = IntegrationException::sanitize((string)preg_replace('#https?://\S+#i', '', $e->getMessage()));
            throw IntegrationException::transport('Network error contacting ' . self::SERVICE . ($text !== '' ? ': ' . $text : ''));
        }
    }
}
