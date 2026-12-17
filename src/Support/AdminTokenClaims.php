<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Support;

final readonly class AdminTokenClaims
{
    public function __construct(
        public string $shop,
        public int $issuedAt,
        public int $expiresAt,
        public string $id,
        public int $version,
    ) {
    }
}
