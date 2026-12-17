<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Events;


/**
 * Dispatched when a merchant is redirected to Shopify to approve the install.
 */
final readonly class InstallationStarted
{
    public function __construct(
        public string $shopDomain,
        public string $authorizationUrl,
    ) {
    }
}
