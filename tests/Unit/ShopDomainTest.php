<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RichardParnabyKing\LaravelShopify\Exceptions\InvalidShopException;
use RichardParnabyKing\LaravelShopify\Support\ShopDomain;

final class ShopDomainTest extends TestCase
{
    #[Test]
    #[DataProvider('valid')]
    public function it_accepts_myshopify_hosts(string $domain): void
    {
        $this->assertTrue(ShopDomain::isValid($domain));
    }

    #[Test]
    #[DataProvider('invalid')]
    public function it_rejects_everything_else(mixed $domain): void
    {
        $this->assertFalse(ShopDomain::isValid($domain));
    }

    #[Test]
    public function it_normalizes_case_and_whitespace(): void
    {
        $this->assertSame('acme.myshopify.com', ShopDomain::normalize("  ACME.myshopify.com "));
    }

    #[Test]
    public function it_throws_on_invalid_input(): void
    {
        $this->expectException(InvalidShopException::class);
        ShopDomain::normalize('evil.com');
    }

    public static function valid(): array
    {
        return [['acme.myshopify.com'], ['a.myshopify.com'], ['my-store-2.myshopify.com']];
    }

    public static function invalid(): array
    {
        return [
            [null], [123], [''],
            ['evil.com'],
            ['acme.myshopify.com.evil.com'],
            ['evil.com/acme.myshopify.com'],
            ['acme.myshopify.com/path'],
            ['https://acme.myshopify.com'],
            ['acme.myshopify.com:8080'],
            ['user@acme.myshopify.com'],
            ["acme.myshopify.com\n"],
            ['-acme.myshopify.com'],
            ['.myshopify.com'],
            ['acme.myshopify.co'],
        ];
    }
}
