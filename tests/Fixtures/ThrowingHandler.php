<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Tests\Fixtures;

use RichardParnabyKing\LaravelShopify\Contracts\WebhookHandler;
use RichardParnabyKing\LaravelShopify\Webhooks\Webhook;
use RuntimeException;

class ThrowingHandler implements WebhookHandler
{
    public function handle(Webhook $webhook): void
    {
        throw new RuntimeException('boom');
    }
}
