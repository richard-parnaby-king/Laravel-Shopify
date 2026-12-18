<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Services;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Psr\Log\LoggerInterface;
use RichardParnabyKing\LaravelShopify\Models\Shop;
use RichardParnabyKing\LaravelShopify\Support\ShopifyTopic;
use RichardParnabyKing\LaravelShopify\Webhooks\WebhookDispatcher;

/**
 * After install, subscribes the shop to every topic that has a handler in
 * config('shopify.webhooks.handlers') (app/uninstalled always included). Failures are
 * logged, never thrown: a webhook hiccup must not abort an otherwise successful install.
 *
 * The mandatory GDPR topics cannot be subscribed through the API; they are
 * declared in shopify.app.toml (see README) and skipped here.
 */
class WebhookRegistrar
{
    private const MUTATION = <<<'GQL'
    mutation($topic: WebhookSubscriptionTopic!, $subscription: WebhookSubscriptionInput!) {
      webhookSubscriptionCreate(topic: $topic, webhookSubscription: $subscription) {
        webhookSubscription { id }
        userErrors { field message }
      }
    }
    GQL;

    public function __construct(
        private readonly Config $config,
        private readonly LoggerInterface $logger,
        private readonly WebhookDispatcher $dispatcher,
    ) {}

    /**
     * @return array<string, bool> topic => whether the subscription exists afterwards
     */
    public function registerConfigured(Shop $shop): array
    {
        if (! $this->config->get('shopify.webhooks.register_on_install', true)) {
            return [];
        }

        $results = [];

        foreach ($this->dispatcher->topics() as $topic) {
            if (ShopifyTopic::isSubscribable($topic)) {
                $results[$topic] = $this->subscribe($shop, $topic);
            }
        }

        return $results;
    }

    private function subscribe(Shop $shop, string $topic): bool
    {
        $version = $this->config->get('shopify.api_version');

        try {
            $response = Http::withHeaders(['X-Shopify-Access-Token' => (string) $shop->access_token])
                ->acceptJson()
                ->asJson()
                ->timeout((int) $this->config->get('shopify.http.timeout', 15))
                ->retry((int) $this->config->get('shopify.http.retries', 2), 200, throw: false)
                ->post("https://{$shop->domain}/admin/api/{$version}/graphql.json", [
                    'query' => self::MUTATION,
                    'variables' => [
                        'topic' => $topic,
                        'subscription' => ['uri' => route('shopify.webhooks'), 'format' => 'JSON'],
                    ],
                ]);
        } catch (ConnectionException $e) {
            $this->logger->warning('Shopify webhook registration failed to connect.', [
                'shop' => $shop->domain,
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        $errors = (array) $response->json('data.webhookSubscriptionCreate.userErrors', []);

        // Re-running the install for a shop that is already subscribed is fine.
        $errors = array_filter($errors, static fn ($e): bool => ! str_contains(strtolower((string) ($e['message'] ?? '')), 'already been taken'));

        if ($response->failed() || $response->json('errors') !== null || $errors !== []) {
            $this->logger->warning('Shopify webhook registration was rejected.', [
                'shop' => $shop->domain,
                'topic' => $topic,
                'status' => $response->status(),
                'user_errors' => array_values($errors),
            ]);

            return false;
        }

        return true;
    }
}
