<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Support;

/**
 * HMAC verification for Shopify query strings (OAuth / app launch) and webhooks.
 * All comparisons are constant time.
 */
final class HmacValidator
{
    /**
     * Verify the `hmac` parameter of a signed Shopify query string.
     *
     * @param  array<string, mixed>  $query
     */
    public static function validQuery(array $query, string $secret): bool
    {
        if ($secret === '') {
            return false;
        }

        $provided = $query['hmac'] ?? null;

        if (! is_string($provided) || $provided === '') {
            return false;
        }

        unset($query['hmac'], $query['signature']);
        ksort($query);

        $pairs = [];

        foreach ($query as $key => $value) {
            if (! is_scalar($value)) {
                return false;
            }

            $pairs[] = self::escape((string) $key, true).'='.self::escape((string) $value, false);
        }

        $expected = hash_hmac('sha256', implode('&', $pairs), $secret);

        return hash_equals($expected, strtolower($provided));
    }

    /**
     * Verify the X-Shopify-Hmac-Sha256 header against the RAW request body.
     */
    public static function validWebhook(string $rawBody, ?string $headerValue, string $secret): bool
    {
        if ($secret === '' || $headerValue === null || $headerValue === '') {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));

        return hash_equals($expected, $headerValue);
    }

    private static function escape(string $value, bool $isKey): string
    {
        $value = str_replace(['%', '&'], ['%25', '%26'], $value);

        return $isKey ? str_replace('=', '%3D', $value) : $value;
    }
}
