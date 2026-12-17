<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Support;

use InvalidArgumentException;

/**
 * Short-lived, signed, stateless tokens that gate your app's admin pages.
 *
 * Format: v1.<base64url(json claims)>.<base64url(hmac-sha256)>
 *
 * The `ver` claim is compared with Shop::$token_version by the middleware, so an
 * uninstall (which bumps the version) invalidates every outstanding token.
 */
final class AdminTokenManager
{
    private const PREFIX = 'v1';

    public function __construct(
        private readonly string $key,
        private readonly int $ttl = 900,
    ) {
        if ($key === '') {
            throw new InvalidArgumentException('Admin token signing key must not be empty.');
        }

        if ($ttl < 1) {
            throw new InvalidArgumentException('Admin token TTL must be at least 1 second.');
        }
    }

    public function issue(string $shopDomain, int $version, ?int $now = null): string
    {
        $now ??= time();

        $payload = json_encode([
            'sub' => $shopDomain,
            'iat' => $now,
            'exp' => $now + $this->ttl,
            'jti' => bin2hex(random_bytes(16)),
            'ver' => $version,
        ], JSON_THROW_ON_ERROR);

        $encoded = self::b64Encode($payload);

        return self::PREFIX.'.'.$encoded.'.'.self::b64Encode($this->sign($encoded));
    }

    /**
     * @return AdminTokenClaims|null null when malformed, forged or expired
     */
    public function verify(string $token, ?int $now = null): ?AdminTokenClaims
    {
        $now ??= time();
        $parts = explode('.', $token);

        if (count($parts) !== 3 || $parts[0] !== self::PREFIX) {
            return null;
        }

        [, $encoded, $signature] = $parts;

        $given = self::b64Decode($signature);

        if ($given === null || ! hash_equals($this->sign($encoded), $given)) {
            return null;
        }

        $json = self::b64Decode($encoded);
        $data = $json === null ? null : json_decode($json, true);

        if (! is_array($data)
            || ! is_string($data['sub'] ?? null)
            || ! is_int($data['iat'] ?? null)
            || ! is_int($data['exp'] ?? null)
            || ! is_string($data['jti'] ?? null)
            || ! is_int($data['ver'] ?? null)
        ) {
            return null;
        }

        if ($data['exp'] <= $now || $data['iat'] > $now + 60) {
            return null;
        }

        return new AdminTokenClaims($data['sub'], $data['iat'], $data['exp'], $data['jti'], $data['ver']);
    }

    public function ttl(): int
    {
        return $this->ttl;
    }

    private function sign(string $encodedPayload): string
    {
        return hash_hmac('sha256', self::PREFIX.'.'.$encodedPayload, $this->key, true);
    }

    private static function b64Encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function b64Decode(string $value): ?string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
