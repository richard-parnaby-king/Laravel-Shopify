# Laravel Shopify

A small utility package for Laravel apps that you host yourself and distribute through Shopify. It handles the plumbing every such app needs, and fires an event at every step so you can plug in your own behaviour:

- OAuth install (authorization code grant) with state, HMAC and timestamp checks
- Expiring offline access tokens, stored encrypted, with locked refresh
- Short-lived signed tokens that guard your own admin pages
- Uninstall handling (`app/uninstalled`)
- The three mandatory GDPR webhooks (`customers/data_request`, `customers/redact`, `shop/redact`)

It is not a full app: no UI, no Admin API client, no billing. Requires PHP 8.3+ and a Laravel 13 application. The package depends on the individual `illuminate/*` components it uses rather than on `laravel/framework`; the global helpers it calls (`abort()`, `route()`, `redirect()` and friends) come from the host application's Foundation layer.

## Install

```bash
composer require richard-parnaby-king/laravel-shopify
php artisan migrate                                   # migrations load automatically
php artisan vendor:publish --tag=shopify-config       # optional
```

```dotenv
SHOPIFY_API_KEY=...
SHOPIFY_API_SECRET=...
SHOPIFY_SCOPES=read_products,write_orders
SHOPIFY_ADMIN_TOKEN_KEY=...   # random 32+ chars; falls back to SHOPIFY_API_SECRET
```

## Shopify app configuration

Point your app at these routes (default prefix `shopify`, change it in the config):

| Setting | URL |
|---|---|
| App URL | `https://your-app.example.com/shopify/launch` |
| Allowed redirection URL | `https://your-app.example.com/shopify/callback` |
| Install entry point (your own landing page / forms) | `https://your-app.example.com/shopify/install?shop=store.myshopify.com` |

The mandatory compliance webhooks cannot be subscribed through the API, so declare them in `shopify.app.toml` (or the Partner Dashboard):

```toml
[webhooks]
api_version = "2026-10"

  [[webhooks.subscriptions]]
  compliance_topics = ["customers/data_request", "customers/redact", "shop/redact"]
  uri = "https://your-app.example.com/shopify/webhooks"
```

Every other topic you handle (including `app/uninstalled`) is subscribed automatically after each install through the Admin GraphQL API (disable with `shopify.webhooks.register_on_install`). Compliance topics are never subscribed that way.

## How it works

**Install.** `GET /shopify/install` validates the shop (strict `*.myshopify.com` match) and the HMAC if Shopify sent one, stores a single-use `state` nonce in the cache, and redirects to Shopify. `GET /shopify/callback` verifies HMAC, timestamp and state, exchanges the code with `expiring=1`, stores the tokens (encrypted), subscribes to `app/uninstalled`, fires `AuthenticationComplete`, then redirects to `shopify.oauth.redirect_after_install` with an admin token cookie.

**Expiring tokens.** Shopify's offline access tokens last one hour and come with a 90 day refresh token that rotates on every use. Use them like this:

```php
use RichardParnabyKing\LaravelShopify\Services\OAuthService;

$token = app(OAuthService::class)->validAccessToken($shop);   // refreshes first if needed
```

Refreshes are serialised with a cache lock (your cache driver must support locks: Redis, database, file, array...). If the refresh token has expired, a `TokenException` is thrown and the merchant must re-authorise; `GET /shopify/launch` does that automatically.

**Admin page tokens.** Separate from the Shopify token. `GET /shopify/launch` (the signed URL Shopify opens from the merchant's admin) issues a short-lived (`shopify.admin_token.ttl`, default 15 min) HMAC-signed token in a cookie. Protect your pages with the middleware:

```php
Route::middleware('shopify.admin')->group(function () {
    Route::get('/dashboard', function (Request $request) {
        $shop = $request->attributes->get('shopify.shop');   // RichardParnabyKing\LaravelShopify\Models\Shop
        // ...
    });
});
```

The token is also accepted as `Authorization: Bearer <token>`. Expired, forged, unknown-shop and post-uninstall tokens get a `401`; uninstalling bumps `token_version`, which kills every outstanding token.

**Webhook handlers.** Every topic is routed through one config map, `shopify.webhooks.handlers`, in the form `ShopifyTopic::TOPIC => HandlerClass::class`. Uninstall and the GDPR topics are ordinary entries in that map (see below), so you customise them the same way as your own topics. Run `php artisan vendor:publish --tag=shopify-config` to get the file.

**Uninstall.** `app/uninstalled` fires `PreUninstall`, then wipes the tokens and sets `uninstalled_at`, then fires `PostUninstall`. It is idempotent: redelivered webhooks and unknown shops are no-ops. Note that by the time Shopify sends this webhook the access token is already revoked, so use `PreUninstall` for local cleanup, not API calls.

**GDPR.** Every webhook is authenticated by the HMAC of the raw body (`401` otherwise, as Shopify requires). Valid requests fire `CustomerDataRequested`, `CustomerRedactRequested` or `ShopRedactRequested` and return `200`. The package stores no customer data, so **you must listen to these events** and do the actual export/erasure. `shop/redact` also deletes the package's `Shop` row after the event (disable with `shopify.webhooks.delete_shop_on_redact`).

## Custom webhook handlers

```php
// config/shopify.php
use RichardParnabyKing\LaravelShopify\Support\ShopifyTopic;

'webhooks' => [
    'handlers' => [
        // built-ins (keep these, or replace them to take over a topic)
        ShopifyTopic::APP_UNINSTALLED        => AppUninstalledHandler::class,
        ShopifyTopic::CUSTOMERS_DATA_REQUEST => CustomerDataRequestHandler::class,
        ShopifyTopic::CUSTOMERS_REDACT       => CustomerRedactHandler::class,
        ShopifyTopic::SHOP_REDACT            => ShopRedactHandler::class,

        // yours
        ShopifyTopic::ORDERS_CREATE   => \App\Shopify\OrderCreatedHandler::class,
        ShopifyTopic::PRODUCTS_UPDATE => [\App\Shopify\SyncProduct::class, \App\Shopify\BustCache::class],
    ],
],
```

```php
namespace App\Shopify;

use RichardParnabyKing\LaravelShopify\Contracts\WebhookHandler;
use RichardParnabyKing\LaravelShopify\Webhooks\Webhook;

class OrderCreatedHandler implements WebhookHandler
{
    public function __construct(private OrderImporter $importer) {}   // resolved from the container

    public function handle(Webhook $webhook): void
    {
        // $webhook->topic ('ORDERS_CREATE'), ->rawTopic ('orders/create'), ->shopDomain,
        // ->payload, ->webhookId, ->apiVersion
        ImportOrder::dispatch($webhook->shopDomain, $webhook->payload);   // keep this fast: queue the work
    }
}
```

- **Topics:** `ShopifyTopic` holds a constant for every topic in Shopify's Admin GraphQL topic list plus the three compliance topics. They are plain constants, not an enum, because enum cases cannot be array keys. Any spelling works as a key (`ShopifyTopic::ORDERS_CREATE`, `'orders/create'`, `'orders_create'`), so a topic Shopify adds tomorrow works as a string before the constants catch up.
- **Replace or add:** a handler listed for a built-in topic replaces the built-in behaviour. To keep it, list the built-in class first: `[AppUninstalledHandler::class, MyCleanup::class]`.
- **Safety net:** delete a built-in entry (or leave its list empty) and the package falls back to the built-in handler, so uninstall and the mandatory GDPR topics are never left unhandled.
- **Failures:** handlers run in order. A thrown exception, or a class that does not implement `WebhookHandler`, gives a `500` so Shopify retries.
- **Subscriptions:** after install, the shop is subscribed to every handled topic except the compliance ones. Declare new topics you add in `shopify.app.toml` too if you manage subscriptions there.

## Events

All in `RichardParnabyKing\LaravelShopify\Events`:

| Event | When |
|---|---|
| `InstallationStarted(shopDomain, authorizationUrl)` | Merchant is redirected to Shopify's consent screen |
| `AuthenticationComplete(shop, isReinstall, grantedScopes)` | Callback validated, tokens stored |
| `AuthenticationFailed(shopDomain, reason, exception)` | Install/callback validation or token exchange failed |
| `AccessTokenRefreshed(shop)` | Expiring offline token was refreshed |
| `AdminTokenIssued(shop, expiresAt)` | An admin page token was issued |
| `WebhookReceived(webhook)` | A verified webhook that has a handler, before the handlers run |
| `PreUninstall(shop, source)` | Before credentials are wiped |
| `PostUninstall(shop, source)` | After credentials are wiped |
| `CustomerDataRequested(shopDomain, payload)` | GDPR `customers/data_request` |
| `CustomerRedactRequested(shopDomain, payload)` | GDPR `customers/redact` |
| `ShopRedactRequested(shopDomain, payload)` | GDPR `shop/redact` |

Listeners that throw during a webhook cause a `500`, so Shopify retries; queue long-running work from inside the listener (`ShouldQueue`) and respond quickly.

## Design notes

- **No Shopify SDK dependency.** `shopify/shopify-api` is abandoned and `shopify/shopify-app-php` does not cover the OAuth install, topic routing or GDPR handling this package provides, so signing, token and webhook code lives here (about 200 lines, covered by tests).
- **Services are not singletons** and the HTTP client and dispatcher are resolved per use, so `Http::fake()` and `Event::fake()` always apply.
- **State lives in the cache, not the session**, so the flow works in embedded/iframe contexts where session cookies are unreliable.
- **Token requests are never retried**: authorization codes are single use and refresh tokens rotate.
- **Models**: swap `shopify.models.shop` for your own subclass of `Models\Shop`. Tokens are encrypted with your `APP_KEY`; rotating it invalidates stored tokens.
- **Not covered**: Shopify managed installation (scopes declared in `shopify.app.toml`, no OAuth redirect), online (per-user) access tokens, App Bridge session tokens, and webhook de-duplication by `X-Shopify-Webhook-Id`.

## Testing

```bash
composer install
composer test      # PHPUnit
composer analyse   # PHPStan / Larastan
composer lint      # Pint, check only
composer format    # Pint, apply fixes
```

The suite uses Orchestra Testbench; unit tests for the signing code have no framework dependency. CI runs the same commands, plus a weekly `composer audit`, and tagging `v*` publishes a GitHub release once the tests pass.

## License

MIT
