<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RichardParnabyKing\LaravelShopify\Support\ShopifyTopic;

final class ShopifyTopicTest extends TestCase
{
    #[Test]
    #[DataProvider('spellings')]
    public function it_normalizes_every_spelling_to_the_constant_value(string $input, string $expected): void
    {
        $this->assertSame($expected, ShopifyTopic::normalize($input));
    }

    #[Test]
    public function every_constant_is_already_canonical(): void
    {
        $constants = (new ReflectionClass(ShopifyTopic::class))->getConstants();
        unset($constants['COMPLIANCE']);

        $this->assertGreaterThan(200, count($constants));

        foreach ($constants as $name => $value) {
            $this->assertSame($name, $value, "Constant $name must equal its own name.");
            $this->assertSame($value, ShopifyTopic::normalize($value));
        }
    }

    #[Test]
    public function compliance_topics_are_not_subscribable(): void
    {
        foreach (['customers/data_request', 'CUSTOMERS_REDACT', 'shop/redact'] as $topic) {
            $this->assertTrue(ShopifyTopic::isCompliance($topic));
            $this->assertFalse(ShopifyTopic::isSubscribable($topic));
        }

        $this->assertFalse(ShopifyTopic::isCompliance('app/uninstalled'));
        $this->assertTrue(ShopifyTopic::isSubscribable('app/uninstalled'));
        $this->assertTrue(ShopifyTopic::isSubscribable(ShopifyTopic::ORDERS_CREATE));
    }

    public static function spellings(): array
    {
        return [
            ['orders/create', ShopifyTopic::ORDERS_CREATE],
            ['orders_create', ShopifyTopic::ORDERS_CREATE],
            ['ORDERS_CREATE', ShopifyTopic::ORDERS_CREATE],
            ['  Orders/Create ', ShopifyTopic::ORDERS_CREATE],
            ['app/uninstalled', ShopifyTopic::APP_UNINSTALLED],
            ['customers/data_request', ShopifyTopic::CUSTOMERS_DATA_REQUEST],
            ['customers/redact', ShopifyTopic::CUSTOMERS_REDACT],
            ['shop/redact', ShopifyTopic::SHOP_REDACT],
            ['fulfillment_orders/cancellation_request_accepted', ShopifyTopic::FULFILLMENT_ORDERS_CANCELLATION_REQUEST_ACCEPTED],
            ['app_purchases_one_time/update', ShopifyTopic::APP_PURCHASES_ONE_TIME_UPDATE],
            ['', ''],
        ];
    }
}
