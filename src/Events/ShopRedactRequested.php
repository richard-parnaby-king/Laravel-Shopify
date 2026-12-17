<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Events;


/**
 * GDPR shop/redact webhook (48h after uninstall). Listeners must erase all data for the shop.
 * Dispatched before the package deletes its own Shop record.
 */
final readonly class ShopRedactRequested
{
    public function __construct(
        public string $shopDomain,
        /** @var array<string, mixed> */
        public array $payload,
    ) {
    }
}
