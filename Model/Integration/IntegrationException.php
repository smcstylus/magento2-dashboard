<?php
/**
 * SMCstylus_Dashboard – Integration error.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Integration;

/**
 * Every message is already safe to show: no token, no key material, no account e-mail.
 */
class IntegrationException extends \RuntimeException
{
    /** @var bool the source itself is unreachable or refuses us: the other reports of the run would fail the same way */
    private bool $fatal = false;

    public function isFatal(): bool
    {
        return $this->fatal;
    }

    public function asFatal(): static
    {
        $this->fatal = true;
        return $this;
    }

    public static function transport(string $message): static
    {
        return (new static($message))->asFatal();
    }

    /**
     * @param string $message
     * @return string
     */
    public static function sanitize(string $message): string
    {
        $message = (string)preg_replace('/-----BEGIN[\s\S]*?(-----END[^-]*-----|$)/', '[redacted]', $message);
        $message = (string)preg_replace('/Bearer\s+\S+/i', 'Bearer [redacted]', $message);
        $message = (string)preg_replace('/\S+@\S+\.iam\.gserviceaccount\.com/i', '[redacted]', $message);
        $message = (string)preg_replace('/[A-Za-z0-9_\-\.\/+=]{32,}/', '[redacted]', $message);
        $message = trim((string)preg_replace('/\s+/', ' ', $message));
        return mb_substr($message, 0, 200);
    }

    /**
     * Builds the exception from an API error body (Google: error.message / error_description; Cloudflare: errors[0].message).
     *
     * @param int $status
     * @param string $body
     * @return static
     */
    public static function fromResponse(int $status, string $body): static
    {
        $data = json_decode($body, true);
        $text = '';
        if (is_array($data)) {
            $err = $data['error'] ?? null;
            $text = (string)($data['error_description'] ?? (is_array($err) ? ($err['message'] ?? '') : (is_string($err) ? $err : ''))
                ?: ($data['errors'][0]['message'] ?? ''));
        }
        $e = new static(sprintf('HTTP %d%s', $status, $text !== '' ? ': ' . self::sanitize($text) : ''));
        return $status === 401 || $status === 403 ? $e->asFatal() : $e;
    }
}
