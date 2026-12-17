<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Events;

use RichardParnabyKing\LaravelShopify\Models\Shop;

/**
 * Dispatched when a short-lived admin page token is issued for a shop.
 */
final readonly class AdminTokenIssued
{
    public function __construct(
        public Shop $shop,
        public int $expiresAt,
    ) {
    }
}
