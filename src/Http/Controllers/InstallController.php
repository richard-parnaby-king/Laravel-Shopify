<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RichardParnabyKing\LaravelShopify\Exceptions\ShopifyException;
use RichardParnabyKing\LaravelShopify\Services\OAuthService;

class InstallController
{
    public function __invoke(Request $request, OAuthService $oauth): RedirectResponse
    {
        try {
            return redirect()->away($oauth->beginInstall($request->query()));
        } catch (ShopifyException) {
            // Details travel in the AuthenticationFailed event, not to the client.
            abort(400, 'Invalid install request.');
        }
    }
}
