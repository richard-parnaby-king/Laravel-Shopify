<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Builder;
use RichardParnabyKing\LaravelShopify\Models\Shop;

/**
 * The only place that touches the Shop model, so apps can swap the model class
 * via config('shopify.models.shop') without the services caring.
 */
class ShopStore
{
    public function __construct(private readonly Config $config) {}

    public function find(string $domain): ?Shop
    {
        return $this->query()->where('domain', $domain)->first();
    }

    public function findInstalled(string $domain): ?Shop
    {
        $shop = $this->find($domain);

        return $shop?->isInstalled() ? $shop : null;
    }

    /**
     * Persist a freshly granted token set (install, reinstall or refresh).
     *
     * @param  array<string, mixed>  $grant  decoded /admin/oauth/access_token response
     */
    public function storeGrant(string $domain, array $grant, bool $isInstall): Shop
    {
        $now = now();
        $shop = $this->find($domain) ?? $this->newModel(['domain' => $domain, 'token_version' => 1]);

        $shop->access_token = $grant['access_token'];
        $shop->access_token_expires_at = isset($grant['expires_in']) ? $now->copy()->addSeconds((int) $grant['expires_in']) : null;
        $shop->refresh_token = $grant['refresh_token'] ?? null;
        $shop->refresh_token_expires_at = isset($grant['refresh_token_expires_in'])
            ? $now->copy()->addSeconds((int) $grant['refresh_token_expires_in'])
            : null;

        if (isset($grant['scope']) && is_string($grant['scope'])) {
            $shop->scopes = $grant['scope'];
        }

        if ($isInstall) {
            $shop->installed_at = $now;
            $shop->uninstalled_at = null;
        }

        $shop->save();

        return $shop;
    }

    /**
     * Wipe credentials and invalidate every admin token issued so far.
     */
    public function markUninstalled(Shop $shop): Shop
    {
        $shop->forceFill([
            'access_token' => null,
            'refresh_token' => null,
            'access_token_expires_at' => null,
            'refresh_token_expires_at' => null,
            'uninstalled_at' => now(),
            'token_version' => $shop->token_version + 1,
        ])->save();

        return $shop;
    }

    public function delete(string $domain): void
    {
        $this->query()->where('domain', $domain)->delete();
    }

    /** @return class-string<Shop> */
    private function modelClass(): string
    {
        return $this->config->get('shopify.models.shop', Shop::class);
    }

    /** @return Builder<Shop> */
    private function query(): Builder
    {
        return $this->modelClass()::query();
    }

    /** @param array<string, mixed> $attributes */
    private function newModel(array $attributes): Shop
    {
        $class = $this->modelClass();

        return new $class($attributes);
    }
}
