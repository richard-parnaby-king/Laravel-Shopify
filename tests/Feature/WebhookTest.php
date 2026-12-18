<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Tests\Feature;

use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RichardParnabyKing\LaravelShopify\Events\CustomerDataRequested;
use RichardParnabyKing\LaravelShopify\Events\CustomerRedactRequested;
use RichardParnabyKing\LaravelShopify\Events\PostUninstall;
use RichardParnabyKing\LaravelShopify\Events\PreUninstall;
use RichardParnabyKing\LaravelShopify\Events\ShopRedactRequested;
use RichardParnabyKing\LaravelShopify\Models\Shop;
use RichardParnabyKing\LaravelShopify\Tests\TestCase;

final class WebhookTest extends TestCase
{
    #[Test]
    public function uninstall_fires_pre_then_post_and_wipes_credentials(): void
    {
        $shop = $this->makeShop();
        $log = [];

        Event::listen(PreUninstall::class, function (PreUninstall $e) use (&$log): void {
            // Credentials must still be present while PreUninstall listeners run.
            $log[] = ['pre', Shop::first()->access_token, $e->source];
        });
        Event::listen(PostUninstall::class, function (PostUninstall $e) use (&$log): void {
            $log[] = ['post', Shop::first()->access_token, $e->shop->isInstalled()];
        });

        $this->postWebhook('app/uninstalled', ['id' => 1, 'domain' => 'acme.myshopify.com'])
            ->assertOk()->assertJson(['status' => 'ok']);

        $this->assertSame([['pre', 'shpat_live', 'webhook'], ['post', null, false]], $log);

        $fresh = $shop->fresh();
        $this->assertNull($fresh->refresh_token);
        $this->assertNotNull($fresh->uninstalled_at);
        $this->assertSame(2, $fresh->token_version);
    }

    #[Test]
    public function uninstall_is_idempotent_for_redelivered_and_unknown_shops(): void
    {
        $this->makeShop();
        $this->postWebhook('app/uninstalled', [])->assertOk();

        Event::fake([PreUninstall::class, PostUninstall::class]);

        $this->postWebhook('app/uninstalled', [])->assertOk();
        $this->postWebhook('app/uninstalled', [], 'ghost.myshopify.com')->assertOk();

        Event::assertNotDispatched(PreUninstall::class);
        Event::assertNotDispatched(PostUninstall::class);
    }

    #[Test]
    #[DataProvider('complianceTopics')]
    public function gdpr_topics_dispatch_their_event_with_the_payload(string $topic, string $event): void
    {
        Event::fake([$event]);
        $payload = ['shop_id' => 1, 'shop_domain' => 'acme.myshopify.com', 'customer' => ['id' => 9]];

        $this->postWebhook($topic, $payload)->assertOk();

        Event::assertDispatched($event, fn ($e) => $e->shopDomain === 'acme.myshopify.com' && $e->payload === $payload);
    }

    #[Test]
    public function shop_redact_fires_first_then_deletes_the_shop_record(): void
    {
        $this->makeShop(['access_token' => null, 'uninstalled_at' => now()->subDays(2)]);
        $seen = null;
        Event::listen(ShopRedactRequested::class, function () use (&$seen): void {
            $seen = Shop::where('domain', 'acme.myshopify.com')->exists();
        });

        $this->postWebhook('shop/redact', ['shop_domain' => 'acme.myshopify.com'])->assertOk();

        $this->assertTrue($seen, 'Listeners must run before the record is deleted.');
        $this->assertSame(0, Shop::count());
    }

    #[Test]
    public function shop_redact_can_keep_the_record_when_configured(): void
    {
        config(['shopify.webhooks.delete_shop_on_redact' => false]);
        $this->makeShop();

        $this->postWebhook('shop/redact', ['shop_domain' => 'acme.myshopify.com'])->assertOk();

        $this->assertSame(1, Shop::count());
    }

    #[Test]
    public function customer_redact_does_not_touch_the_shop(): void
    {
        $this->makeShop();

        $this->postWebhook('customers/redact', ['shop_domain' => 'acme.myshopify.com'])->assertOk();

        $this->assertTrue(Shop::first()->isInstalled());
    }

    #[Test]
    public function an_invalid_or_missing_signature_gets_401_and_does_nothing(): void
    {
        $this->makeShop();
        Event::fake([PreUninstall::class, ShopRedactRequested::class]);

        $this->postWebhook('app/uninstalled', [], hmac: base64_encode('forged'))->assertUnauthorized();
        $this->postWebhook('shop/redact', ['shop_domain' => 'acme.myshopify.com'], hmac: base64_encode('x'))->assertUnauthorized();
        $this->call('POST', '/shopify/webhooks', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertUnauthorized();

        Event::assertNotDispatched(PreUninstall::class);
        Event::assertNotDispatched(ShopRedactRequested::class);
        $this->assertTrue(Shop::first()->isInstalled());
    }

    #[Test]
    public function the_signature_covers_the_exact_raw_body(): void
    {
        $signed = '{"shop_domain":"acme.myshopify.com"}';
        $hmac = base64_encode(hash_hmac('sha256', $signed, self::SECRET, true));

        $this->postWebhook('customers/redact', [], hmac: $hmac, rawBody: $signed)->assertOk();
        $this->postWebhook('customers/redact', [], hmac: $hmac, rawBody: '{"shop_domain":"acme.myshopify.com"} ')->assertUnauthorized();
    }

    #[Test]
    public function bad_json_and_bad_shop_domains_get_400(): void
    {
        $this->postWebhook('customers/redact', [], rawBody: 'not json')->assertStatus(400);
        $this->postWebhook('customers/redact', [], shop: 'evil.com')->assertStatus(400);
        $this->postWebhook('customers/redact', [], shop: null)->assertStatus(400);
    }

    #[Test]
    public function the_shop_domain_falls_back_to_the_payload(): void
    {
        Event::fake([CustomerRedactRequested::class]);

        $this->postWebhook('customers/redact', ['shop_domain' => 'acme.myshopify.com'], shop: null)->assertOk();

        Event::assertDispatched(CustomerRedactRequested::class);
    }

    #[Test]
    public function unknown_topics_are_acknowledged_and_ignored(): void
    {
        $this->postWebhook('orders/create', ['id' => 1])->assertOk()->assertJson(['status' => 'ignored']);
    }

    public static function complianceTopics(): array
    {
        return [
            'data request' => ['customers/data_request', CustomerDataRequested::class],
            'customer redact' => ['customers/redact', CustomerRedactRequested::class],
            'shop redact' => ['shop/redact', ShopRedactRequested::class],
        ];
    }
}
