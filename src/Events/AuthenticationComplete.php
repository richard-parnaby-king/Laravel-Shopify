<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Events;

use RichardParnabyKing\LaravelShopify\Models\Shop;

/**
 * Dispatched after the OAuth callback validated and the access token was stored.
 * $isReinstall is true when the shop had installed the app before.
 */
final readonly class AuthenticationComplete
{
    public function __construct(
        public Shop $shop,
        public bool $isReinstall,
        /** @var list<string> */
        public array $grantedScopes,
    ) {
    }
}
