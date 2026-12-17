<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Events;

use RichardParnabyKing\LaravelShopify\Models\Shop;

/**
 * Dispatched after an expiring offline access token was refreshed.
 */
final readonly class AccessTokenRefreshed
{
    public function __construct(
        public Shop $shop,
    ) {
    }
}
