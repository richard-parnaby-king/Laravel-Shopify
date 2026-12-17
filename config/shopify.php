<?php

declare(strict_types=1);

use RichardParnabyKing\LaravelShopify\Models\Shop;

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
        // Subscribe to app/uninstalled through the Admin API after install.
        // (Compliance topics cannot be subscribed via the API; declare them in
        // shopify.app.toml - see the README.)
        'register_app_uninstalled' => true,

        // Delete the shop record when shop/redact arrives. The ShopRedactRequested
        // event fires first so listeners can purge their own data.
        'delete_shop_on_redact' => true,
    ],

    'http' => [
        'timeout' => 15,
        'retries' => 2,
    ],
];
