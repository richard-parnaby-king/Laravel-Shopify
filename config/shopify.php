<?php

declare(strict_types=1);

use RichardParnabyKing\LaravelShopify\Models\Shop;
use RichardParnabyKing\LaravelShopify\Support\ShopifyTopic;
use RichardParnabyKing\LaravelShopify\Webhooks\Handlers\AppUninstalledHandler;
use RichardParnabyKing\LaravelShopify\Webhooks\Handlers\CustomerDataRequestHandler;
use RichardParnabyKing\LaravelShopify\Webhooks\Handlers\CustomerRedactHandler;
use RichardParnabyKing\LaravelShopify\Webhooks\Handlers\ShopRedactHandler;

return [

    /*
    |--------------------------------------------------------------------------
    | App credentials
    |--------------------------------------------------------------------------
    */
    'api_key' => env('SHOPIFY_API_KEY'),
    'api_secret' => env('SHOPIFY_API_SECRET'),

    // Comma separated list in the env var, e.g. "read_products,write_orders".
    'scopes' => array_values(array_filter(array_map('trim', explode(',', (string) env('SHOPIFY_SCOPES', ''))))),

    'api_version' => env('SHOPIFY_API_VERSION', '2026-10'),

    /*
    |--------------------------------------------------------------------------
    | Persistence
    |--------------------------------------------------------------------------
    */
    'table' => 'shopify_shops',
    'models' => [
        'shop' => Shop::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    | OAuth routes (install, callback, launch) run inside `middleware`. The
    | webhook route must NOT use the `web` group (no CSRF / session): it is
    | authenticated by the HMAC signature on the raw request body instead.
    */
    'routes' => [
        'enabled' => true,
        'prefix' => 'shopify',
        'middleware' => ['web'],
        'webhook_middleware' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | OAuth install flow
    |--------------------------------------------------------------------------
    */
    'oauth' => [
        // Defaults to route('shopify.callback'). Must match the allowed redirect
        // URLs configured for the app in Shopify.
        'redirect_uri' => null,

        // Seconds the anti-CSRF `state` nonce stays valid.
        'state_ttl' => 600,

        // Max age (seconds) of the `timestamp` Shopify signs into callback/launch URLs.
        'timestamp_tolerance' => 300,

        // Reject install requests that arrive without a valid Shopify HMAC
        // (i.e. only allow installs that start from Shopify itself).
        'require_hmac_on_install' => false,

        // Request expiring offline tokens (expiring=1). Required for new apps and
        // for all public apps from 1 Jan 2027. Leave enabled.
        'expiring_offline_tokens' => true,

        // Where to send the merchant once authentication has completed.
        'redirect_after_install' => '/',
    ],

    /*
    |--------------------------------------------------------------------------
    | Shopify access token handling
    |--------------------------------------------------------------------------
    */
    'access_token' => [
        // Refresh the offline access token when it expires within this many seconds.
        'refresh_leeway' => 300,
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin page tokens (issued by this package, short-lived)
    |--------------------------------------------------------------------------
    */
    'admin_token' => [
        // Signing key. Falls back to the app secret when null. Use a dedicated
        // random value in production so rotating one does not affect the other.
        'key' => env('SHOPIFY_ADMIN_TOKEN_KEY'),

        // Lifetime in seconds.
        'ttl' => 900,

        // Where `shopify.launch` sends the merchant after issuing a token.
        'redirect' => '/',

        'cookie' => [
            'name' => 'shopify_admin_token',
            'secure' => true,
            'http_only' => true,
            // Embedded (iframe) apps need `none`; standalone apps can use `lax`.
            'same_site' => 'none',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    */
    'webhooks' => [
        /*
        | Topic => handler class (or list of classes, run in order). Handlers implement
        | RichardParnabyKing\LaravelShopify\Contracts\WebhookHandler and are resolved from
        | the container. Use ShopifyTopic constants, or plain strings such as 'orders/create'.
        |
        | The four entries below are the package's own uninstall and GDPR handling. Replace
        | one to take over that topic, or list your class after the built-in one to add to it:
        |
        |     ShopifyTopic::APP_UNINSTALLED => [AppUninstalledHandler::class, MyCleanup::class],
        |
        | If you delete a built-in entry the package falls back to its built-in handler, so
        | the mandatory topics are never left unhandled.
        */
        'handlers' => [
            ShopifyTopic::APP_UNINSTALLED => AppUninstalledHandler::class,
            ShopifyTopic::CUSTOMERS_DATA_REQUEST => CustomerDataRequestHandler::class,
            ShopifyTopic::CUSTOMERS_REDACT => CustomerRedactHandler::class,
            ShopifyTopic::SHOP_REDACT => ShopRedactHandler::class,

            // ShopifyTopic::ORDERS_CREATE => \App\Shopify\OrderCreatedHandler::class,
            // ShopifyTopic::PRODUCTS_UPDATE => [\App\Shopify\SyncProduct::class, \App\Shopify\BustCache::class],
        ],

        // After install, subscribe the shop (Admin GraphQL API) to every handled topic except
        // the compliance ones, which cannot be subscribed through the API: declare those in
        // shopify.app.toml (see the README).
        'register_on_install' => true,

        // Delete the shop record when shop/redact arrives (ShopRedactHandler). The
        // ShopRedactRequested event fires first so listeners can purge their own data.
        'delete_shop_on_redact' => true,
    ],

    'http' => [
        'timeout' => 15,
        'retries' => 2,
    ],
];
