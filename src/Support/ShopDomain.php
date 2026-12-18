<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Support;

use RichardParnabyKing\LaravelShopify\Exceptions\InvalidShopException;

/**
 * Strict validation of *.myshopify.com hostnames.
 *
 * Every outbound request is built from this value, so it must never be
 * attacker-controlled beyond a Shopify subdomain (SSRF / open redirect guard).
 */
final class ShopDomain
{
    // \z (not $) so a trailing newline cannot slip through.
    private const PATTERN = '/^[a-z0-9][a-z0-9\-]{0,60}\.myshopify\.com\z/';

    public static function isValid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    /**
     * @throws InvalidShopException
     */
    public static function normalize(mixed $value): string
    {
        if (! is_string($value)) {
            throw new InvalidShopException('Shop domain is missing.');
        }

        $domain = strtolower(trim($value));

        if (! self::isValid($domain)) {
            throw new InvalidShopException('Shop domain is not a valid myshopify.com hostname.');
        }

        return $domain;
    }
}
