<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Webhooks\Handlers;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use RichardParnabyKing\LaravelShopify\Contracts\WebhookHandler;
use RichardParnabyKing\LaravelShopify\Events\ShopRedactRequested;
use RichardParnabyKing\LaravelShopify\ShopStore;
use RichardParnabyKing\LaravelShopify\Webhooks\Webhook;

/** Fires ShopRedactRequested first so listeners can purge their data, then deletes the Shop row. */
class ShopRedactHandler implements WebhookHandler
{
    public function __construct(
        private readonly Dispatcher $events,
        private readonly ShopStore $shops,
        private readonly Config $config,
    ) {}

    public function handle(Webhook $webhook): void
    {
        $this->events->dispatch(new ShopRedactRequested($webhook->shopDomain, $webhook->payload));

        if ($this->config->get('shopify.webhooks.delete_shop_on_redact', true)) {
            $this->shops->delete($webhook->shopDomain);
        }
    }
}
