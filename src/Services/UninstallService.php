<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Services;

use Illuminate\Contracts\Events\Dispatcher;
use RichardParnabyKing\LaravelShopify\Events\PostUninstall;
use RichardParnabyKing\LaravelShopify\Events\PreUninstall;
use RichardParnabyKing\LaravelShopify\Models\Shop;
use RichardParnabyKing\LaravelShopify\ShopStore;

class UninstallService
{
    public function __construct(
        private readonly ShopStore $shops,
        private readonly Dispatcher $events,
    ) {
    }

    /**
     * Idempotent: Shopify can redeliver app/uninstalled, and an unknown or
     * already-uninstalled shop is a no-op that returns null.
     *
     * Events: PreUninstall -> credentials wiped + admin tokens invalidated -> PostUninstall.
     *
     * @param  string  $source  'webhook' or 'manual'
     */
    public function uninstall(string $shopDomain, string $source = 'webhook'): ?Shop
    {
        $shop = $this->shops->findInstalled($shopDomain);

        if ($shop === null) {
            return null;
        }

        $this->events->dispatch(new PreUninstall($shop, $source));

        $shop = $this->shops->markUninstalled($shop);

        $this->events->dispatch(new PostUninstall($shop, $source));

        return $shop;
    }
}
