<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Events;

use RichardParnabyKing\LaravelShopify\Models\Shop;

/**
 * Dispatched BEFORE the shop's credentials are wiped.
 * Note: when triggered by Shopify's app/uninstalled webhook the access token has
 * already been revoked on Shopify's side; use this to clean up local state.
 * $source is 'webhook' or 'manual'.
 */
final readonly class PreUninstall
{
    public function __construct(
        public Shop $shop,
        public string $source,
    ) {
    }
}
