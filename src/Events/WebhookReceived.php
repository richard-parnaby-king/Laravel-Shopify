<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Events;

use RichardParnabyKing\LaravelShopify\Webhooks\Webhook;

/**
 * Dispatched for every verified webhook that has at least one handler, before the handlers run.
 */
final readonly class WebhookReceived
{
    public function __construct(
        public Webhook $webhook,
    ) {}
}
