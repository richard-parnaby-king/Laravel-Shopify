<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Events;


/**
 * GDPR customers/data_request webhook. Listeners must supply the data to the merchant.
 */
final readonly class CustomerDataRequested
{
    public function __construct(
        public string $shopDomain,
        /** @var array<string, mixed> */
        public array $payload,
    ) {
    }
}
