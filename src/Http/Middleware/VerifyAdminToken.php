<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use RichardParnabyKing\LaravelShopify\ShopStore;
use RichardParnabyKing\LaravelShopify\Support\AdminTokenManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards admin pages. Accepts the token as `Authorization: Bearer <token>` or
 * from the cookie set by the callback/launch routes, rejects expired, forged
 * or revoked (uninstalled) tokens with 401, and exposes the shop as
 * $request->attributes->get('shopify.shop').
 */
class VerifyAdminToken
{
    public function __construct(
        private readonly AdminTokenManager $tokens,
        private readonly ShopStore $shops,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken() ?? $request->cookie((string) config('shopify.admin_token.cookie.name', 'shopify_admin_token'));
        $claims = is_string($token) && $token !== '' ? $this->tokens->verify($token) : null;

        if ($claims === null) {
            abort(401, 'Admin token is missing, invalid or expired.');
        }

        $shop = $this->shops->findInstalled($claims->shop);

        // Version mismatch => the shop was uninstalled since the token was issued.
        if ($shop === null || $shop->token_version !== $claims->version) {
            abort(401, 'Admin token is no longer valid.');
        }

        $request->attributes->set('shopify.shop', $shop);
        $request->attributes->set('shopify.admin_token', $claims);

        return $next($request);
    }
}
