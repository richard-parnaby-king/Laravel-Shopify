<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase as Orchestra;
use RichardParnabyKing\LaravelShopify\Models\Shop;
use RichardParnabyKing\LaravelShopify\ShopifyServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected const SECRET = 'test-secret';

    protected function setUp(): void
    {
        parent::setUp();

        URL::forceRootUrl('https://app.test');
        URL::forceScheme('https');
    }

    protected function getPackageProviders($app): array
    {
        return [ShopifyServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('app.url', 'https://app.test');
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('shopify.api_key', 'test-key');
        $app['config']->set('shopify.api_secret', self::SECRET);
        $app['config']->set('shopify.scopes', ['read_products', 'write_orders']);
    }

    /**
     * Independent re-implementation of Shopify's signing, so tests do not just
     * mirror the production code.
     *
     * @param  array<string, string|int>  $params
     * @return array<string, string|int>
     */
    protected function signed(array $params): array
    {
        $params += ['timestamp' => time()];
        ksort($params);

        $message = implode('&', array_map(fn ($k, $v) => "$k=$v", array_keys($params), $params));
        $params['hmac'] = hash_hmac('sha256', $message, self::SECRET);

        return $params;
    }

    protected function makeShop(array $attributes = []): Shop
    {
        return Shop::create($attributes + [
            'domain' => 'acme.myshopify.com',
            'access_token' => 'shpat_live',
            'refresh_token' => 'shprt_live',
            'access_token_expires_at' => now()->addHour(),
            'refresh_token_expires_at' => now()->addDays(90),
            'scopes' => 'read_products,write_orders',
            'installed_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function postWebhook(string $topic, array $payload, ?string $shop = 'acme.myshopify.com', ?string $hmac = null, ?string $rawBody = null, array $headers = []): TestResponse
    {
        $body = $rawBody ?? json_encode($payload, JSON_THROW_ON_ERROR);
        $hmac ??= base64_encode(hash_hmac('sha256', $body, self::SECRET, true));

        $server = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SHOPIFY_TOPIC' => $topic,
            'HTTP_X_SHOPIFY_HMAC_SHA256' => $hmac,
        ];

        if ($shop !== null) {
            $server['HTTP_X_SHOPIFY_SHOP_DOMAIN'] = $shop;
        }

        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return $this->call('POST', '/shopify/webhooks', [], [], [], $server, $body);
    }
}
