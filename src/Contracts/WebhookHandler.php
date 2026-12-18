<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Contracts;

use RichardParnabyKing\LaravelShopify\Webhooks\Webhook;

/**
 * Handles one webhook topic. Register implementations in
 * config('shopify.webhooks.handlers'). Handlers are resolved from the container,
 * so constructor dependencies are injected.
 *
 * The HMAC has already been verified when handle() is called. Throwing makes the
 * endpoint answer 500 so Shopify retries; do slow work on a queue.
 */
interface WebhookHandler
{
    public function handle(Webhook $webhook): void;
}
