<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Services;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use RichardParnabyKing\LaravelShopify\Events\AdminTokenIssued;
use RichardParnabyKing\LaravelShopify\Models\Shop;
use RichardParnabyKing\LaravelShopify\Support\AdminTokenManager;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Issues the short-lived tokens that guard your admin pages.
 */
class AdminAccess
{
    public function __construct(
        private readonly AdminTokenManager $tokens,
        private readonly Dispatcher $events,
        private readonly Config $config,
    ) {
    }

    /**
     * @return array{token: string, expires_at: int}
     */
    public function issue(Shop $shop): array
    {
        $now = time();
        $token = $this->tokens->issue($shop->domain, $shop->token_version, $now);
        $expiresAt = $now + $this->tokens->ttl();

        $this->events->dispatch(new AdminTokenIssued($shop, $expiresAt));

        return ['token' => $token, 'expires_at' => $expiresAt];
    }

    public function cookie(string $token, int $expiresAt): Cookie
    {
        $options = (array) $this->config->get('shopify.admin_token.cookie', []);

        return new Cookie(
            name: $options['name'] ?? 'shopify_admin_token',
            value: $token,
            expire: $expiresAt,
            path: '/',
            domain: null,
            secure: (bool) ($options['secure'] ?? true),
            httpOnly: (bool) ($options['http_only'] ?? true),
            raw: false,
            sameSite: $options['same_site'] ?? 'none',
        );
    }

    public function cookieName(): string
    {
        return (string) $this->config->get('shopify.admin_token.cookie.name', 'shopify_admin_token');
    }
}
