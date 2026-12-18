<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Webhooks;

use RichardParnabyKing\LaravelShopify\Support\ShopifyTopic;
use RichardParnabyKing\LaravelShopify\Webhooks\Handlers\AppUninstalledHandler;
use RichardParnabyKing\LaravelShopify\Webhooks\Handlers\CustomerDataRequestHandler;
use RichardParnabyKing\LaravelShopify\Webhooks\Handlers\CustomerRedactHandler;
use RichardParnabyKing\LaravelShopify\Webhooks\Handlers\ShopRedactHandler;

/**
 * Handlers the package guarantees for the topics Shopify requires. They are the
 * fallback when config('shopify.webhooks.handlers') has no (or an empty) entry for
 * one of them, so a trimmed config can never silently stop uninstall or GDPR handling.
 */
final class BuiltInHandlers
{
    /** @var array<string, class-string<\RichardParnabyKing\LaravelShopify\Contracts\WebhookHandler>> */
    public const MAP = [
        ShopifyTopic::APP_UNINSTALLED => AppUninstalledHandler::class,
        ShopifyTopic::CUSTOMERS_DATA_REQUEST => CustomerDataRequestHandler::class,
        ShopifyTopic::CUSTOMERS_REDACT => CustomerRedactHandler::class,
        ShopifyTopic::SHOP_REDACT => ShopRedactHandler::class,
    ];
}
