<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Http\Controllers;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RichardParnabyKing\LaravelShopify\Events\CustomerDataRequested;
use RichardParnabyKing\LaravelShopify\Events\CustomerRedactRequested;
use RichardParnabyKing\LaravelShopify\Events\ShopRedactRequested;
use RichardParnabyKing\LaravelShopify\Exceptions\InvalidShopException;
use RichardParnabyKing\LaravelShopify\Services\UninstallService;
use RichardParnabyKing\LaravelShopify\ShopStore;
use RichardParnabyKing\LaravelShopify\Support\ShopDomain;

/**
 * Single endpoint for app/uninstalled and the three mandatory GDPR topics.
 * The HMAC has already been verified by the shopify.webhook middleware.
 */
class WebhookController
{
    public function __invoke(
        Request $request,
        UninstallService $uninstall,
        ShopStore $shops,
        Dispatcher $events,
        Config $config,
    ): JsonResponse {
        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload)) {
            return response()->json(['error' => 'Invalid JSON body.'], 400);
        }

        try {
            $domain = ShopDomain::normalize($request->header('X-Shopify-Shop-Domain') ?? ($payload['shop_domain'] ?? null));
        } catch (InvalidShopException) {
            return response()->json(['error' => 'Invalid shop domain.'], 400);
        }

        switch ((string) $request->header('X-Shopify-Topic')) {
            case 'app/uninstalled':
                $uninstall->uninstall($domain, 'webhook');
                break;

            case 'customers/data_request':
                $events->dispatch(new CustomerDataRequested($domain, $payload));
                break;

            case 'customers/redact':
                $events->dispatch(new CustomerRedactRequested($domain, $payload));
                break;

            case 'shop/redact':
                $events->dispatch(new ShopRedactRequested($domain, $payload));

                if ($config->get('shopify.webhooks.delete_shop_on_redact', true)) {
                    $shops->delete($domain);
                }
                break;

            default:
                return response()->json(['status' => 'ignored']);
        }

        return response()->json(['status' => 'ok']);
    }
}
