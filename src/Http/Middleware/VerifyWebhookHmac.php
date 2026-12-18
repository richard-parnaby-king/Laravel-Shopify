<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use RichardParnabyKing\LaravelShopify\Support\HmacValidator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates a webhook by the HMAC of the raw body. Shopify requires a 401
 * for an invalid signature on the mandatory compliance webhooks.
 */
class VerifyWebhookHmac
{
    public function handle(Request $request, Closure $next): Response
    {
        $valid = HmacValidator::validWebhook(
            $request->getContent(),
            $request->header('X-Shopify-Hmac-Sha256'),
            (string) config('shopify.api_secret'),
        );

        if (! $valid) {
            abort(401, 'Invalid webhook signature.');
        }

        return $next($request);
    }
}
