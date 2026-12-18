<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Http\Controllers;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RichardParnabyKing\LaravelShopify\Exceptions\ShopifyException;
use RichardParnabyKing\LaravelShopify\Exceptions\TokenException;
use RichardParnabyKing\LaravelShopify\Services\AdminAccess;
use RichardParnabyKing\LaravelShopify\Services\OAuthService;
use RichardParnabyKing\LaravelShopify\ShopStore;
use RichardParnabyKing\LaravelShopify\Support\ShopDomain;

/**
 * The app URL Shopify opens from the merchant's admin. It arrives signed by
 * Shopify, which is what lets us hand out a fresh short-lived admin token.
 */
class LaunchController
{
    public function __invoke(
        Request $request,
        OAuthService $oauth,
        ShopStore $shops,
        AdminAccess $admin,
        Config $config,
    ): RedirectResponse {
        $query = $request->query();

        try {
            $oauth->assertSignedQuery($query);
            $domain = ShopDomain::normalize($query['shop'] ?? null);
        } catch (ShopifyException) {
            abort(403, 'Invalid launch request.');
        }

        $shop = $shops->findInstalled($domain);

        if ($shop !== null) {
            try {
                // Proactively refresh an expiring Admin API token while we have the merchant here.
                $oauth->validAccessToken($shop);
            } catch (TokenException) {
                $shop = null;
            }
        }

        if ($shop === null) {
            // Not installed, or the refresh token is gone: (re)authorise. The signed
            // query is forwarded so installs restricted to Shopify-originated requests still work.
            return redirect()->route('shopify.install', $query);
        }

        $issued = $admin->issue($shop);

        return redirect($config->get('shopify.admin_token.redirect', '/'))
            ->withCookie($admin->cookie($issued['token'], $issued['expires_at']));
    }
}
