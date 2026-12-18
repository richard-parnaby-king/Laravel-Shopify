<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Webhooks;

/**
 * A verified incoming webhook.
 */
final readonly class Webhook
{
    public function __construct(
        /** Canonical topic, comparable with ShopifyTopic constants (e.g. ORDERS_CREATE). */
        public string $topic,
        /** The topic exactly as Shopify sent it (e.g. orders/create). */
        public string $rawTopic,
        public string $shopDomain,
        /** @var array<string, mixed> */
        public array $payload,
        public ?string $webhookId = null,
        public ?string $apiVersion = null,
    ) {}
}
