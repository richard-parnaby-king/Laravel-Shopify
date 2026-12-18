<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Tests\Feature;

use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use RichardParnabyKing\LaravelShopify\Events\CustomerRedactRequested;
use RichardParnabyKing\LaravelShopify\Events\PostUninstall;
use RichardParnabyKing\LaravelShopify\Events\WebhookReceived;
use RichardParnabyKing\LaravelShopify\Models\Shop;
use RichardParnabyKing\LaravelShopify\Support\ShopifyTopic;
use RichardParnabyKing\LaravelShopify\Tests\Fixtures\NotAHandler;
use RichardParnabyKing\LaravelShopify\Tests\Fixtures\RecordingHandler;
use RichardParnabyKing\LaravelShopify\Tests\Fixtures\SecondHandler;
use RichardParnabyKing\LaravelShopify\Tests\Fixtures\ThrowingHandler;
use RichardParnabyKing\LaravelShopify\Tests\TestCase;
use RichardParnabyKing\LaravelShopify\Webhooks\Handlers\AppUninstalledHandler;
use RichardParnabyKing\LaravelShopify\Webhooks\Webhook;

final class WebhookHandlerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RecordingHandler::$calls = [];
    }

    private function handlers(array $map): void
    {
        config(['shopify.webhooks.handlers' => $map]);
    }

    #[Test]
    public function a_configured_handler_receives_the_webhook(): void
    {
        $this->handlers([ShopifyTopic::ORDERS_CREATE => RecordingHandler::class]);

        $this->postWebhook('orders/create', ['id' => 42], headers: [
            'X-Shopify-Webhook-Id' => 'wh-1',
            'X-Shopify-API-Version' => '2026-10',
        ])->assertOk()->assertJson(['status' => 'ok']);

        $this->assertCount(1, RecordingHandler::$calls);
        /** @var Webhook $webhook */
        [, $webhook] = RecordingHandler::$calls[0];

        $this->assertSame(ShopifyTopic::ORDERS_CREATE, $webhook->topic);
        $this->assertSame('orders/create', $webhook->rawTopic);
        $this->assertSame('acme.myshopify.com', $webhook->shopDomain);
        $this->assertSame(['id' => 42], $webhook->payload);
        $this->assertSame('wh-1', $webhook->webhookId);
        $this->assertSame('2026-10', $webhook->apiVersion);
    }

    #[Test]
    public function config_keys_may_be_written_in_any_topic_spelling(): void
    {
        $this->handlers(['orders/create' => RecordingHandler::class, 'products_update' => SecondHandler::class]);

        $this->postWebhook('orders/create', [])->assertOk();
        $this->postWebhook('products/update', [])->assertOk();

        $this->assertSame([RecordingHandler::class, SecondHandler::class], array_column(RecordingHandler::$calls, 0));
    }

    #[Test]
    public function multiple_handlers_run_in_order(): void
    {
        $this->handlers([ShopifyTopic::PRODUCTS_UPDATE => [SecondHandler::class, RecordingHandler::class]]);

        $this->postWebhook('products/update', [])->assertOk();

        $this->assertSame([SecondHandler::class, RecordingHandler::class], array_column(RecordingHandler::$calls, 0));
    }

    #[Test]
    public function webhook_received_fires_before_handlers_and_only_for_handled_topics(): void
    {
        Event::fake([WebhookReceived::class]);
        $this->handlers([ShopifyTopic::ORDERS_CREATE => RecordingHandler::class]);

        $this->postWebhook('orders/create', [])->assertOk();
        $this->postWebhook('orders/paid', [])->assertOk()->assertJson(['status' => 'ignored']);

        Event::assertDispatchedTimes(WebhookReceived::class, 1);
        Event::assertDispatched(WebhookReceived::class, fn ($e) => $e->webhook->topic === ShopifyTopic::ORDERS_CREATE);
    }

    #[Test]
    public function a_configured_handler_replaces_the_built_in_one(): void
    {
        $this->makeShop();
        $this->handlers([ShopifyTopic::APP_UNINSTALLED => RecordingHandler::class]);

        $this->postWebhook('app/uninstalled', [])->assertOk();

        $this->assertCount(1, RecordingHandler::$calls);
        $this->assertTrue(Shop::first()->isInstalled(), 'The built-in uninstall must not run when replaced.');
    }

    #[Test]
    public function a_handler_can_be_added_alongside_the_built_in_one(): void
    {
        $this->makeShop();
        Event::fake([PostUninstall::class]);
        $this->handlers([ShopifyTopic::APP_UNINSTALLED => [AppUninstalledHandler::class, RecordingHandler::class]]);

        $this->postWebhook('app/uninstalled', [])->assertOk();

        Event::assertDispatched(PostUninstall::class);
        $this->assertCount(1, RecordingHandler::$calls);
        $this->assertFalse(Shop::first()->isInstalled());
    }

    #[Test]
    public function removing_built_in_entries_from_config_falls_back_to_the_built_in_handlers(): void
    {
        $this->makeShop();
        Event::fake([CustomerRedactRequested::class]);
        $this->handlers([]);

        $this->postWebhook('customers/redact', ['shop_domain' => 'acme.myshopify.com'])->assertOk();
        $this->postWebhook('app/uninstalled', [])->assertOk();

        Event::assertDispatched(CustomerRedactRequested::class);
        $this->assertFalse(Shop::first()->isInstalled());
    }

    #[Test]
    public function an_empty_handler_list_for_a_built_in_topic_also_falls_back(): void
    {
        $this->makeShop();
        $this->handlers([ShopifyTopic::APP_UNINSTALLED => []]);

        $this->postWebhook('app/uninstalled', [])->assertOk();

        $this->assertFalse(Shop::first()->isInstalled());
    }

    #[Test]
    public function a_class_that_is_not_a_handler_fails_loudly_so_shopify_retries(): void
    {
        $this->handlers([ShopifyTopic::ORDERS_CREATE => NotAHandler::class]);

        $this->postWebhook('orders/create', [])->assertStatus(500);
    }

    #[Test]
    public function a_throwing_handler_returns_500(): void
    {
        $this->handlers([ShopifyTopic::ORDERS_CREATE => ThrowingHandler::class]);

        $this->postWebhook('orders/create', [])->assertStatus(500);
    }
}
