<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use LogicException;
use RichardParnabyKing\LaravelShopify\Http\Middleware\VerifyAdminToken;
use RichardParnabyKing\LaravelShopify\Http\Middleware\VerifyWebhookHmac;
use RichardParnabyKing\LaravelShopify\Support\AdminTokenManager;

class ShopifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/shopify.php', 'shopify');

        // Services are resolved per use (not singletons) so test fakes for events
        // and the HTTP client are always honoured.
        $this->app->bind(AdminTokenManager::class, static function ($app): AdminTokenManager {
            /** @var Config $config */
            $config = $app->make(Config::class);
            $key = $config->get('shopify.admin_token.key') ?: $config->get('shopify.api_secret');

            if (! is_string($key) || $key === '') {
                throw new LogicException('Set SHOPIFY_ADMIN_TOKEN_KEY (or SHOPIFY_API_SECRET) to sign admin tokens.');
            }

            return new AdminTokenManager($key, (int) $config->get('shopify.admin_token.ttl', 900));
        });
    }

    public function boot(): void
    {
        /** @var Router $router */
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('shopify.admin', VerifyAdminToken::class);
        $router->aliasMiddleware('shopify.webhook', VerifyWebhookHmac::class);

        // The token is signed and HttpOnly; leaving it unencrypted keeps it readable
        // from route groups that do not run EncryptCookies (e.g. `api`).
        EncryptCookies::except([(string) config('shopify.admin_token.cookie.name', 'shopify_admin_token')]);

        if (config('shopify.routes.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/shopify.php');
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            // Migrations are loaded from the package (table name comes from config),
            // so they are intentionally not publishable: a published copy would run twice.
            $this->publishes([__DIR__.'/../config/shopify.php' => config_path('shopify.php')], 'shopify-config');
        }
    }
}
