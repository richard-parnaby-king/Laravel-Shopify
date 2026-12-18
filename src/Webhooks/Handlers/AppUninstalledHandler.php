<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Webhooks\Handlers;

use RichardParnabyKing\LaravelShopify\Contracts\WebhookHandler;
use RichardParnabyKing\LaravelShopify\Services\UninstallService;
use RichardParnabyKing\LaravelShopify\Webhooks\Webhook;

/** Fires PreUninstall, wipes credentials, fires PostUninstall. Idempotent. */
class AppUninstalledHandler implements WebhookHandler
{
    public function __construct(private readonly UninstallService $uninstall) {}

    public function handle(Webhook $webhook): void
    {
        $this->uninstall->uninstall($webhook->shopDomain, 'webhook');
    }
}
