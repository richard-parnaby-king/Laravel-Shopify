<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Events;


/**
 * GDPR customers/redact webhook. Listeners must erase the customer's data.
 */
final readonly class CustomerRedactRequested
{
    public function __construct(
        public string $shopDomain,
        /** @var array<string, mixed> */
        public array $payload,
    ) {
    }
}
