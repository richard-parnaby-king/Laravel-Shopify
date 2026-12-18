<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Webhooks\Handlers;

use Illuminate\Contracts\Events\Dispatcher;
use RichardParnabyKing\LaravelShopify\Contracts\WebhookHandler;
use RichardParnabyKing\LaravelShopify\Events\CustomerRedactRequested;
use RichardParnabyKing\LaravelShopify\Webhooks\Webhook;

class CustomerRedactHandler implements WebhookHandler
{
    public function __construct(private readonly Dispatcher $events) {}

    public function handle(Webhook $webhook): void
    {
        $this->events->dispatch(new CustomerRedactRequested($webhook->shopDomain, $webhook->payload));
    }
}
