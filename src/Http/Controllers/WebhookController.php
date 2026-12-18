<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RichardParnabyKing\LaravelShopify\Exceptions\InvalidShopException;
use RichardParnabyKing\LaravelShopify\Support\ShopDomain;
use RichardParnabyKing\LaravelShopify\Support\ShopifyTopic;
use RichardParnabyKing\LaravelShopify\Webhooks\Webhook;
use RichardParnabyKing\LaravelShopify\Webhooks\WebhookDispatcher;

/**
 * Single endpoint for every webhook topic. The HMAC has already been verified by the
 * shopify.webhook middleware; which handler runs is decided by config('shopify.webhooks.handlers').
 */
class WebhookController
{
    public function __invoke(Request $request, WebhookDispatcher $dispatcher): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload)) {
            return response()->json(['error' => 'Invalid JSON body.'], 400);
        }

        try {
            $domain = ShopDomain::normalize($request->header('X-Shopify-Shop-Domain') ?? ($payload['shop_domain'] ?? null));
        } catch (InvalidShopException) {
            return response()->json(['error' => 'Invalid shop domain.'], 400);
        }

        $rawTopic = (string) $request->header('X-Shopify-Topic');

        $handled = $dispatcher->dispatch(new Webhook(
            topic: ShopifyTopic::normalize($rawTopic),
            rawTopic: $rawTopic,
            shopDomain: $domain,
            payload: $payload,
            webhookId: $request->header('X-Shopify-Webhook-Id'),
            apiVersion: $request->header('X-Shopify-API-Version'),
        ));

        return response()->json(['status' => $handled ? 'ok' : 'ignored']);
    }
}
