<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Tests\Feature;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use RichardParnabyKing\LaravelShopify\Events\AdminTokenIssued;
use RichardParnabyKing\LaravelShopify\Events\AuthenticationComplete;
use RichardParnabyKing\LaravelShopify\Events\AuthenticationFailed;
use RichardParnabyKing\LaravelShopify\Events\InstallationStarted;
use RichardParnabyKing\LaravelShopify\Models\Shop;
use RichardParnabyKing\LaravelShopify\Support\ShopifyTopic;
use RichardParnabyKing\LaravelShopify\Tests\Fixtures\RecordingHandler;
use RichardParnabyKing\LaravelShopify\Tests\TestCase;

final class InstallFlowTest extends TestCase
{
    private const TOKEN_RESPONSE = [
        'access_token' => 'shpat_new',
        'scope' => 'read_products,write_orders',
        'expires_in' => 3600,
        'refresh_token' => 'shprt_new',
        'refresh_token_expires_in' => 7776000,
    ];

    private function fakeShopify(): void
    {
        Http::fake([
            'acme.myshopify.com/admin/oauth/access_token' => Http::response(self::TOKEN_RESPONSE),
            'acme.myshopify.com/admin/api/*/graphql.json' => Http::response([
                'data' => ['webhookSubscriptionCreate' => ['userErrors' => []]],
            ]),
        ]);
    }

    /** Runs step 1 and returns the state nonce Shopify would echo back. */
    private function beginInstall(): string
    {
        $location = $this->get('/shopify/install?'.http_build_query($this->signed(['shop' => 'acme.myshopify.com'])))
            ->assertRedirect()
            ->headers->get('Location');

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return $query['state'];
    }

    private function callbackUrl(array $overrides = []): string
    {
        return '/shopify/callback?'.http_build_query($this->signed($overrides + [
            'shop' => 'acme.myshopify.com',
            'code' => 'auth-code',
            'state' => $this->beginInstall(),
            'host' => 'YWRtaW4',
        ]));
    }

    #[Test]
    public function install_redirects_to_shopify_with_state_scopes_and_callback(): void
    {
        Event::fake([InstallationStarted::class]);

        $location = $this->get('/shopify/install?shop=acme.myshopify.com')->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://acme.myshopify.com/admin/oauth/authorize?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('test-key', $query['client_id']);
        $this->assertSame('read_products,write_orders', $query['scope']);
        $this->assertSame('https://app.test/shopify/callback', $query['redirect_uri']);
        $this->assertSame(40, strlen($query['state']));

        Event::assertDispatched(InstallationStarted::class, fn ($e) => $e->shopDomain === 'acme.myshopify.com');
    }

    #[Test]
    public function install_rejects_non_shopify_hosts_and_reports_failure(): void
    {
        Event::fake([AuthenticationFailed::class]);

        $this->get('/shopify/install?shop=evil.com')->assertStatus(400);

        Event::assertDispatched(AuthenticationFailed::class, fn ($e) => $e->shopDomain === null);
    }

    #[Test]
    public function install_rejects_a_present_but_invalid_hmac(): void
    {
        $query = $this->signed(['shop' => 'acme.myshopify.com']);
        $query['hmac'] = str_repeat('0', 64);

        $this->get('/shopify/install?'.http_build_query($query))->assertStatus(400);
    }

    #[Test]
    public function install_can_be_restricted_to_shopify_originated_requests(): void
    {
        config(['shopify.oauth.require_hmac_on_install' => true]);

        $this->get('/shopify/install?shop=acme.myshopify.com')->assertStatus(400);
    }

    #[Test]
    public function callback_stores_the_expiring_token_and_fires_authentication_complete(): void
    {
        $this->fakeShopify();
        Event::fake([AuthenticationComplete::class, AdminTokenIssued::class]);

        $response = $this->get($this->callbackUrl());

        $response->assertRedirect('/');
        $this->assertNotNull($response->getCookie('shopify_admin_token', false));

        $shop = Shop::where('domain', 'acme.myshopify.com')->firstOrFail();
        $this->assertSame('shpat_new', $shop->access_token);
        $this->assertSame('shprt_new', $shop->refresh_token);
        $this->assertNotNull($shop->access_token_expires_at);
        $this->assertNotNull($shop->installed_at);
        $this->assertTrue($shop->isInstalled());

        // Tokens are encrypted at rest.
        $raw = DB::table('shopify_shops')->where('domain', 'acme.myshopify.com')->value('access_token');
        $this->assertNotSame('shpat_new', $raw);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/admin/oauth/access_token')
            && $r->data()['code'] === 'auth-code'
            && $r->data()['client_secret'] === self::SECRET
            && (string) $r->data()['expiring'] === '1');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/graphql.json')
            && $r->hasHeader('X-Shopify-Access-Token', 'shpat_new')
            && $r->data()['variables']['topic'] === 'APP_UNINSTALLED'
            && $r->data()['variables']['subscription']['uri'] === 'https://app.test/shopify/webhooks');

        Event::assertDispatched(AuthenticationComplete::class, fn ($e) => $e->isReinstall === false
            && $e->shop->is($shop)
            && $e->grantedScopes === ['read_products', 'write_orders']);
        Event::assertDispatched(AdminTokenIssued::class);
    }

    private function graphqlTopics(): array
    {
        return Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/graphql.json'))
            ->map(fn (array $pair) => $pair[0]->data()['variables']['topic'])
            ->sort()
            ->values()
            ->all();
    }

    #[Test]
    public function install_subscribes_to_every_handled_topic_except_compliance_ones(): void
    {
        $this->fakeShopify();
        config(['shopify.webhooks.handlers' => [
            ShopifyTopic::ORDERS_CREATE => RecordingHandler::class,
            'products/update' => RecordingHandler::class,
            ShopifyTopic::SHOP_REDACT => RecordingHandler::class,
        ]]);

        $this->get($this->callbackUrl())->assertRedirect('/');

        // app/uninstalled is always subscribed; GDPR topics never are.
        $this->assertSame(['APP_UNINSTALLED', 'ORDERS_CREATE', 'PRODUCTS_UPDATE'], $this->graphqlTopics());
    }

    #[Test]
    public function an_already_subscribed_topic_is_not_treated_as_a_failure(): void
    {
        Http::fake([
            'acme.myshopify.com/admin/oauth/access_token' => Http::response(self::TOKEN_RESPONSE),
            'acme.myshopify.com/admin/api/*/graphql.json' => Http::response([
                'data' => ['webhookSubscriptionCreate' => ['userErrors' => [
                    ['field' => ['webhookSubscription', 'callbackUrl'], 'message' => 'Address for this topic has already been taken'],
                ]]],
            ]),
        ]);

        Log::spy();

        $this->get($this->callbackUrl())->assertRedirect('/');

        Log::shouldNotHaveReceived('warning');
    }

    #[Test]
    public function subscription_on_install_can_be_disabled(): void
    {
        $this->fakeShopify();
        config(['shopify.webhooks.register_on_install' => false]);

        $this->get($this->callbackUrl())->assertRedirect('/');

        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/graphql.json'));
    }

    #[Test]
    public function a_failed_webhook_registration_does_not_fail_the_install(): void
    {
        Http::fake([
            'acme.myshopify.com/admin/oauth/access_token' => Http::response(self::TOKEN_RESPONSE),
            'acme.myshopify.com/admin/api/*/graphql.json' => Http::response('boom', 500),
        ]);

        $this->get($this->callbackUrl())->assertRedirect('/');
        $this->assertTrue(Shop::where('domain', 'acme.myshopify.com')->firstOrFail()->isInstalled());
    }

    #[Test]
    public function reinstalling_after_uninstall_reactivates_the_shop(): void
    {
        $this->fakeShopify();
        $this->makeShop(['access_token' => null, 'refresh_token' => null, 'uninstalled_at' => now()->subDay()]);
        Event::fake([AuthenticationComplete::class]);

        $this->get($this->callbackUrl())->assertRedirect('/');

        $this->assertSame(1, Shop::count());
        $this->assertTrue(Shop::first()->isInstalled());
        Event::assertDispatched(AuthenticationComplete::class, fn ($e) => $e->isReinstall === true);
    }

    #[Test]
    public function callback_rejects_an_invalid_hmac(): void
    {
        $this->fakeShopify();
        Event::fake([AuthenticationFailed::class]);

        $query = $this->signed(['shop' => 'acme.myshopify.com', 'code' => 'c', 'state' => $this->beginInstall()]);
        $query['code'] = 'tampered';

        $this->get('/shopify/callback?'.http_build_query($query))->assertForbidden();

        Event::assertDispatched(AuthenticationFailed::class);
        $this->assertSame(0, Shop::count());
        Http::assertNothingSent();
    }

    #[Test]
    public function callback_rejects_an_unknown_state(): void
    {
        $this->fakeShopify();

        $this->get('/shopify/callback?'.http_build_query($this->signed([
            'shop' => 'acme.myshopify.com', 'code' => 'c', 'state' => 'never-issued',
        ])))->assertForbidden();

        $this->assertSame(0, Shop::count());
    }

    #[Test]
    public function callback_state_is_single_use(): void
    {
        $this->fakeShopify();
        $url = $this->callbackUrl();

        $this->get($url)->assertRedirect('/');
        $this->get($url)->assertForbidden();
    }

    #[Test]
    public function callback_rejects_a_state_issued_for_another_shop(): void
    {
        $this->fakeShopify();
        $state = $this->beginInstall(); // issued for acme

        $this->get('/shopify/callback?'.http_build_query($this->signed([
            'shop' => 'other.myshopify.com', 'code' => 'c', 'state' => $state,
        ])))->assertForbidden();
    }

    #[Test]
    public function callback_rejects_a_stale_timestamp(): void
    {
        $this->fakeShopify();

        $this->get($this->callbackUrl(['timestamp' => time() - 3600]))->assertForbidden();
        $this->assertSame(0, Shop::count());
    }

    #[Test]
    public function callback_fails_cleanly_when_shopify_rejects_the_code(): void
    {
        Http::fake(['acme.myshopify.com/admin/oauth/access_token' => Http::response(['error' => 'invalid_request'], 400)]);
        Event::fake([AuthenticationFailed::class, AuthenticationComplete::class]);

        $this->get($this->callbackUrl())->assertForbidden();

        $this->assertSame(0, Shop::count());
        Event::assertDispatched(AuthenticationFailed::class, fn ($e) => $e->shopDomain === 'acme.myshopify.com');
        Event::assertNotDispatched(AuthenticationComplete::class);
    }
}
