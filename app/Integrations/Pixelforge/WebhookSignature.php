<?php

declare(strict_types=1);

namespace App\Integrations\Pixelforge;

/**
 * Verifies `Pixelforge-Signature: t=<unix>,v1=<hex>`: hex HMAC-SHA256 of "<t>.<raw body>"
 * with the key's signing secret, compared in constant time, within a replay window.
 */
final readonly class WebhookSignature
{
    public function __construct(
        private ?string $secret,
        private int $toleranceSeconds,
    ) {}

    public function verify(string $rawBody, ?string $header, int $now): bool
    {
        if ($this->secret === null || $this->secret === '' || $header === null) {
            return false; // Fail closed when misconfigured.
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === [] || abs($now - $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $this->secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
