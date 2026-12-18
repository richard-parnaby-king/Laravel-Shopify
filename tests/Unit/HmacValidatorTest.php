<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RichardParnabyKing\LaravelShopify\Support\HmacValidator;

final class HmacValidatorTest extends TestCase
{
    private const SECRET = 'hush';

    #[Test]
    public function it_validates_a_signed_query_regardless_of_parameter_order(): void
    {
        $hmac = hash_hmac('sha256', 'code=abc&shop=acme.myshopify.com&state=xyz&timestamp=1700000000', self::SECRET);

        $this->assertTrue(HmacValidator::validQuery([
            'timestamp' => '1700000000',
            'state' => 'xyz',
            'shop' => 'acme.myshopify.com',
            'code' => 'abc',
            'hmac' => $hmac,
        ], self::SECRET));
    }

    #[Test]
    public function it_rejects_tampered_wrong_secret_and_missing_hmac(): void
    {
        $query = ['shop' => 'acme.myshopify.com', 'timestamp' => '1'];
        $query['hmac'] = hash_hmac('sha256', 'shop=acme.myshopify.com&timestamp=1', self::SECRET);

        $this->assertTrue(HmacValidator::validQuery($query, self::SECRET));
        $this->assertFalse(HmacValidator::validQuery([...$query, 'shop' => 'evil.myshopify.com'], self::SECRET));
        $this->assertFalse(HmacValidator::validQuery($query, 'other'));
        $this->assertFalse(HmacValidator::validQuery($query, ''));
        $this->assertFalse(HmacValidator::validQuery(['shop' => 'acme.myshopify.com'], self::SECRET));
        $this->assertFalse(HmacValidator::validQuery([...$query, 'extra' => ['a']], self::SECRET));
    }

    #[Test]
    public function it_escapes_ampersands_so_parameters_cannot_be_smuggled(): void
    {
        // a=1&b=2 as ONE value must not collide with two separate parameters.
        $smuggled = hash_hmac('sha256', 'a=1&b=2', self::SECRET);

        $this->assertFalse(HmacValidator::validQuery(['a' => '1&b=2', 'hmac' => $smuggled], self::SECRET));
    }

    #[Test]
    public function it_validates_webhooks_against_the_raw_body(): void
    {
        $body = '{"shop_domain":"acme.myshopify.com"}';
        $header = base64_encode(hash_hmac('sha256', $body, self::SECRET, true));

        $this->assertTrue(HmacValidator::validWebhook($body, $header, self::SECRET));
        $this->assertFalse(HmacValidator::validWebhook($body.' ', $header, self::SECRET));
        $this->assertFalse(HmacValidator::validWebhook($body, null, self::SECRET));
        $this->assertFalse(HmacValidator::validWebhook($body, '', self::SECRET));
        $this->assertFalse(HmacValidator::validWebhook($body, $header, ''));
    }
}
