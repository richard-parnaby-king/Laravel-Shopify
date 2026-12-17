<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Events;


/**
 * Dispatched when install/callback validation or the token exchange fails.
 * $shopDomain is null when the shop parameter itself was invalid.
 */
final readonly class AuthenticationFailed
{
    public function __construct(
        public ?string $shopDomain,
        public string $reason,
        public ?\Throwable $exception = null,
    ) {
    }
}
