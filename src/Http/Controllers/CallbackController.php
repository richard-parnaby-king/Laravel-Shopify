<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Http\Controllers;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RichardParnabyKing\LaravelShopify\Exceptions\ShopifyException;
use RichardParnabyKing\LaravelShopify\Services\AdminAccess;
use RichardParnabyKing\LaravelShopify\Services\OAuthService;

class CallbackController
{
    public function __invoke(Request $request, OAuthService $oauth, AdminAccess $admin, Config $config): RedirectResponse
    {
        try {
            $shop = $oauth->completeInstall($request->query());
        } catch (ShopifyException) {
            abort(403, 'Authentication failed.');
        }

        $issued = $admin->issue($shop);

        return redirect($config->get('shopify.oauth.redirect_after_install', '/'))
            ->withCookie($admin->cookie($issued['token'], $issued['expires_at']));
    }
}
