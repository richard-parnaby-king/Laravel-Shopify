<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Events;

use RichardParnabyKing\LaravelShopify\Models\Shop;

/**
 * Dispatched AFTER the shop was marked uninstalled and its credentials wiped.
 */
final readonly class PostUninstall
{
    public function __construct(
        public Shop $shop,
        public string $source,
    ) {
    }
}
