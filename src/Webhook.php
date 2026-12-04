<?php

declare(strict_types=1);

namespace TryItOn;

/**
 * Verifies webhook requests from TryItOn: Standard Webhooks signatures (webhook-id, webhook-timestamp,
 * webhook-signature), HMAC-SHA256 with your whsec_ signing secret.
 */
final class Webhook
{
    /** errorName of the TryItOnException that verify() throws. */
    public const VERIFICATION_FAILED = 'WebhookVerificationFailed';

    public const DEFAULT_TOLERANCE_SECONDS = 300;

    private const SECRET_PREFIX = 'whsec_';

    /**
     * Checks that a webhook request came from TryItOn and returns its event as an array. Pass the raw body exactly as
     * it arrived (file_get_contents('php://input')): decoding the JSON and encoding it again changes the bytes and
     * breaks the signature. During a secret rotation the request carries one signature per secret; any match passes.
     *
     * @param array<mixed> $headers getallheaders(), $_SERVER, or a PSR-7 getHeaders() array; any key case
     *
     * @return array<mixed> the event: id, type, created_at, data
     *
     * @throws TryItOnException errorName "WebhookVerificationFailed" when the headers are missing, the timestamp is
     *                          more than $toleranceSeconds from now, no signature matches, or the body isn't JSON.
     *                          Answer such a request with 400.
     */
    public static function verify(
        string $payload,
        array $headers,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?\DateTimeInterface $now = null
    ): array {
        $id = self::header($headers, 'webhook-id');
        $timestamp = self::header($headers, 'webhook-timestamp');
        $signatures = self::header($headers, 'webhook-signature');
        if ($id === '' || $timestamp === '' || $signatures === '') {
            throw self::failure('Missing webhook-id, webhook-timestamp or webhook-signature header.');
        }
        if (!ctype_digit($timestamp)) {
            throw self::failure('webhook-timestamp is not a Unix time in seconds.');
        }
        $current = ($now ?? new \DateTimeImmutable())->getTimestamp();
        if (abs($current - (int) $timestamp) > $toleranceSeconds) {
            throw self::failure('webhook-timestamp is too far from the current time.');
        }

        $encodedKey = strpos($secret, self::SECRET_PREFIX) === 0 ? substr($secret, strlen(self::SECRET_PREFIX)) : $secret;
        $key = base64_decode($encodedKey, true);
        if ($key === false || $key === '') {
            throw self::failure('The signing secret is not a valid whsec_ secret.');
        }

        $expected = hash_hmac('sha256', $id . '.' . $timestamp . '.' . $payload, $key, true);
        $isSigned = false;
        foreach (explode(' ', $signatures) as $entry) {
            $parts = explode(',', $entry, 2);
            if (count($parts) !== 2 || $parts[0] !== 'v1') {
                continue;
            }
            $given = base64_decode($parts[1], true);
            // hash_equals compares in constant time.
            if ($given !== false && hash_equals($expected, $given)) {
                $isSigned = true;
                break;
            }
        }
        if (!$isSigned) {
            throw self::failure('No webhook signature matches the signing secret.');
        }

        $event = json_decode($payload, true);
        if (!is_array($event)) {
            throw self::failure('The webhook body is not valid JSON.');
        }

        return $event;
    }

    /**
     * A header's value, or '' when it's missing. Matches any key case and the $_SERVER spelling (HTTP_WEBHOOK_ID).
     *
     * @param array<mixed> $headers
     */
    private static function header(array $headers, string $name): string
    {
        foreach ($headers as $key => $value) {
            $normalized = strtolower((string) $key);
            if (strpos($normalized, 'http_') === 0) {
                // substr() returns false on PHP 7 when nothing follows the prefix.
                $normalized = str_replace('_', '-', (string) substr($normalized, 5));
            }
            if ($normalized !== $name) {
                continue;
            }
            if (is_array($value)) {
                return implode(' ', array_filter($value, 'is_string'));
            }

            return is_string($value) ? $value : '';
        }

        return '';
    }

    private static function failure(string $message): TryItOnException
    {
        return new TryItOnException($message, null, self::VERIFICATION_FAILED);
    }
}
