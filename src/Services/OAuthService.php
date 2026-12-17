<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Services;

use Illuminate\Cache\Repository as Cache;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LogicException;
use RichardParnabyKing\LaravelShopify\Events\AccessTokenRefreshed;
use RichardParnabyKing\LaravelShopify\Events\AuthenticationComplete;
use RichardParnabyKing\LaravelShopify\Events\AuthenticationFailed;
use RichardParnabyKing\LaravelShopify\Events\InstallationStarted;
use RichardParnabyKing\LaravelShopify\Exceptions\InvalidRequestException;
use RichardParnabyKing\LaravelShopify\Exceptions\ShopifyException;
use RichardParnabyKing\LaravelShopify\Exceptions\TokenException;
use RichardParnabyKing\LaravelShopify\Models\Shop;
use RichardParnabyKing\LaravelShopify\ShopStore;
use RichardParnabyKing\LaravelShopify\Support\HmacValidator;
use RichardParnabyKing\LaravelShopify\Support\ShopDomain;

/**
 * OAuth authorization-code grant for self-hosted Shopify apps, plus refresh of
 * expiring offline access tokens.
 */
class OAuthService
{
    public function __construct(
        private readonly Config $config,
        private readonly Cache $cache,
        private readonly Dispatcher $events,
        private readonly ShopStore $shops,
        private readonly WebhookRegistrar $webhooks,
    ) {}

    /**
     * Step 1: validate the install request and build the Shopify consent URL.
     *
     * @param  array<string, mixed>  $query
     *
     * @throws ShopifyException
     */
    public function beginInstall(array $query): string
    {
        $domain = null;

        try {
            $domain = ShopDomain::normalize($query['shop'] ?? null);

            if (isset($query['hmac']) || $this->config->get('shopify.oauth.require_hmac_on_install', false)) {
                $this->assertSignedQuery($query);
            }

            $state = Str::random(40);
            $this->cache->put(
                $this->stateKey($state),
                $domain,
                (int) $this->config->get('shopify.oauth.state_ttl', 600),
            );

            $url = "https://{$domain}/admin/oauth/authorize?".http_build_query([
                'client_id' => $this->credential('api_key'),
                'scope' => implode(',', (array) $this->config->get('shopify.scopes', [])),
                'redirect_uri' => $this->redirectUri(),
                'state' => $state,
            ], '', '&', PHP_QUERY_RFC3986);

            $this->events->dispatch(new InstallationStarted($domain, $url));

            return $url;
        } catch (ShopifyException $e) {
            $this->fail($domain, $e);
        }
    }

    /**
     * Step 2: validate Shopify's callback, exchange the code, persist the token.
     *
     * @param  array<string, mixed>  $query
     *
     * @throws ShopifyException
     */
    public function completeInstall(array $query): Shop
    {
        $domain = null;

        try {
            $domain = ShopDomain::normalize($query['shop'] ?? null);
            $this->assertSignedQuery($query);

            $state = $query['state'] ?? null;

            if (! is_string($state) || $state === '') {
                throw new InvalidRequestException('State parameter is missing.');
            }

            // pull(): the nonce is single use.
            $expectedShop = $this->cache->pull($this->stateKey($state));

            if (! is_string($expectedShop) || ! hash_equals($expectedShop, $domain)) {
                throw new InvalidRequestException('State is unknown, expired or belongs to another shop.');
            }

            $code = $query['code'] ?? null;

            if (! is_string($code) || $code === '') {
                throw new InvalidRequestException('Authorization code is missing.');
            }

            $grant = $this->requestToken($domain, [
                'code' => $code,
                'expiring' => $this->config->get('shopify.oauth.expiring_offline_tokens', true) ? 1 : null,
            ]);

            $isReinstall = $this->shops->find($domain) !== null;
            $shop = $this->shops->storeGrant($domain, $grant, isInstall: true);

            $this->webhooks->registerAppUninstalled($shop);

            $this->events->dispatch(new AuthenticationComplete($shop, $isReinstall, $shop->scopeList()));

            return $shop;
        } catch (ShopifyException $e) {
            $this->fail($domain, $e);
        }
    }

    /**
     * Verify the HMAC and freshness of a Shopify-signed URL (callback, app launch).
     *
     * @param  array<string, mixed>  $query
     *
     * @throws InvalidRequestException
     */
    public function assertSignedQuery(array $query): void
    {
        if (! HmacValidator::validQuery($query, $this->credential('api_secret'))) {
            throw new InvalidRequestException('HMAC signature is invalid.');
        }

        $timestamp = $query['timestamp'] ?? null;
        $tolerance = (int) $this->config->get('shopify.oauth.timestamp_tolerance', 300);

        if (! is_numeric($timestamp) || abs(time() - (int) $timestamp) > $tolerance) {
            throw new InvalidRequestException('Request timestamp is missing or outside the allowed window.');
        }
    }

    /**
     * Return an access token that is valid now, refreshing it first when needed.
     *
     * @throws TokenException when the merchant has to re-authorise the app
     */
    public function validAccessToken(Shop $shop): string
    {
        $leeway = (int) $this->config->get('shopify.access_token.refresh_leeway', 300);

        if ($shop->accessTokenNeedsRefresh($leeway)) {
            $shop = $this->refreshAccessToken($shop);
        }

        return $shop->access_token ?? throw new TokenException('Shop has no access token.');
    }

    /**
     * Refresh an expiring offline token. Shopify rotates the refresh token on
     * every use, so concurrent refreshes would invalidate each other; a lock
     * serialises them and the loser simply re-reads the winner's result.
     *
     * @throws TokenException
     */
    public function refreshAccessToken(Shop $shop): Shop
    {
        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            throw new TokenException('The configured cache store does not support locks, which token refresh requires.');
        }

        $lock = $store->lock('shopify:refresh:'.$shop->domain, 30);

        try {
            $lock->block(10);
        } catch (LockTimeoutException $e) {
            throw new TokenException('Timed out waiting for a concurrent token refresh.', 0, $e);
        }

        try {
            $current = $this->shops->find($shop->domain);

            if ($current === null || ! $current->isInstalled()) {
                throw new TokenException('Shop is not installed.');
            }

            $leeway = (int) $this->config->get('shopify.access_token.refresh_leeway', 300);

            if (! $current->accessTokenNeedsRefresh($leeway)) {
                return $current;
            }

            if ($current->refreshTokenExpired()) {
                throw new TokenException('Refresh token is missing or expired; the merchant must re-authorise the app.');
            }

            $grant = $this->requestToken($current->domain, [
                'grant_type' => 'refresh_token',
                'refresh_token' => $current->refresh_token,
            ]);

            $updated = $this->shops->storeGrant($current->domain, $grant, isInstall: false);
            $this->events->dispatch(new AccessTokenRefreshed($updated));

            return $updated;
        } finally {
            $lock->release();
        }
    }

    /**
     * POST to /admin/oauth/access_token. Deliberately NOT retried: authorization
     * codes are single use and refresh tokens rotate on every use.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     *
     * @throws TokenException
     */
    private function requestToken(string $domain, array $params): array
    {
        $body = array_filter([
            'client_id' => $this->credential('api_key'),
            'client_secret' => $this->credential('api_secret'),
            ...$params,
        ], static fn ($value): bool => $value !== null);

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout((int) $this->config->get('shopify.http.timeout', 15))
                ->post("https://{$domain}/admin/oauth/access_token", $body);
        } catch (ConnectionException $e) {
            throw new TokenException('Could not reach Shopify to exchange the token.', 0, $e);
        }

        if ($response->failed()) {
            // Never include the response body: it may echo credentials.
            throw new TokenException('Shopify rejected the token request (HTTP '.$response->status().').');
        }

        $data = $response->json();

        if (! is_array($data) || ! is_string($data['access_token'] ?? null) || $data['access_token'] === '') {
            throw new TokenException('Shopify returned an unexpected token response.');
        }

        return $data;
    }

    private function fail(?string $domain, ShopifyException $e): never
    {
        $this->events->dispatch(new AuthenticationFailed($domain, $e->getMessage(), $e));

        throw $e;
    }

    private function stateKey(string $state): string
    {
        return 'shopify:oauth:state:'.hash('sha256', $state);
    }

    private function redirectUri(): string
    {
        return $this->config->get('shopify.oauth.redirect_uri') ?: route('shopify.callback');
    }

    private function credential(string $key): string
    {
        $value = $this->config->get("shopify.{$key}");

        if (! is_string($value) || $value === '') {
            throw new LogicException("shopify.{$key} is not configured (check SHOPIFY_".strtoupper($key).').');
        }

        return $value;
    }
}
