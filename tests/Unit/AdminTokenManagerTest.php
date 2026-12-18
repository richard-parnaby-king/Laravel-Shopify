<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RichardParnabyKing\LaravelShopify\Support\AdminTokenManager;

final class AdminTokenManagerTest extends TestCase
{
    #[Test]
    public function it_round_trips_claims(): void
    {
        $manager = new AdminTokenManager('key', 900);
        $claims = $manager->verify($manager->issue('acme.myshopify.com', 3, 1000), 1100);

        $this->assertNotNull($claims);
        $this->assertSame('acme.myshopify.com', $claims->shop);
        $this->assertSame(3, $claims->version);
        $this->assertSame(1000, $claims->issuedAt);
        $this->assertSame(1900, $claims->expiresAt);
    }

    #[Test]
    public function it_expires_exactly_at_the_ttl(): void
    {
        $manager = new AdminTokenManager('key', 60);
        $token = $manager->issue('acme.myshopify.com', 1, 1000);

        $this->assertNotNull($manager->verify($token, 1059));
        $this->assertNull($manager->verify($token, 1060));
        $this->assertNull($manager->verify($token, 5000));
    }

    #[Test]
    public function it_rejects_tampered_and_foreign_tokens(): void
    {
        $manager = new AdminTokenManager('key', 900);
        $token = $manager->issue('acme.myshopify.com', 1, 1000);
        [$prefix, $payload, $signature] = explode('.', $token);

        $forgedPayload = rtrim(strtr(base64_encode(json_encode([
            'sub' => 'evil.myshopify.com', 'iat' => 1000, 'exp' => 9999, 'jti' => 'x', 'ver' => 1,
        ])), '+/', '-_'), '=');

        $this->assertNull($manager->verify("$prefix.$forgedPayload.$signature", 1100));
        $this->assertNull($manager->verify("$prefix.$payload.".strrev($signature), 1100));
        $this->assertNull($manager->verify("v2.$payload.$signature", 1100));
        $this->assertNull($manager->verify("$payload.$signature", 1100));
        $this->assertNull($manager->verify('', 1100));
        $this->assertNull($manager->verify('garbage', 1100));
        $this->assertNull((new AdminTokenManager('other-key', 900))->verify($token, 1100));
    }

    #[Test]
    public function it_rejects_tokens_issued_in_the_future(): void
    {
        $manager = new AdminTokenManager('key', 900);

        $this->assertNull($manager->verify($manager->issue('acme.myshopify.com', 1, 10_000), 1000));
    }

    #[Test]
    public function it_issues_unique_tokens(): void
    {
        $manager = new AdminTokenManager('key');

        $this->assertNotSame($manager->issue('a.myshopify.com', 1, 1), $manager->issue('a.myshopify.com', 1, 1));
    }

    #[Test]
    public function it_refuses_an_empty_key_or_non_positive_ttl(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AdminTokenManager('');
    }
}
