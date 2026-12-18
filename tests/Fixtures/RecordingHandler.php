<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Tests\Fixtures;

use RichardParnabyKing\LaravelShopify\Contracts\WebhookHandler;
use RichardParnabyKing\LaravelShopify\Webhooks\Webhook;

class RecordingHandler implements WebhookHandler
{
    /** @var list<array{0: string, 1: Webhook}> */
    public static array $calls = [];

    public function handle(Webhook $webhook): void
    {
        self::$calls[] = [static::class, $webhook];
    }
}
