<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Services;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Psr\Log\LoggerInterface;
use RichardParnabyKing\LaravelShopify\Models\Shop;

/**
 * Subscribes to app/uninstalled after install. Failure is logged, never thrown:
 * a webhook hiccup must not abort an otherwise successful install.
 *
 * The mandatory GDPR topics cannot be subscribed through the API; they are
 * declared in shopify.app.toml (see README).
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
    ) {
    }

    public function registerAppUninstalled(Shop $shop): bool
    {
        if (! $this->config->get('shopify.webhooks.register_app_uninstalled', true)) {
            return false;
        }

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
                        'topic' => 'APP_UNINSTALLED',
                        'subscription' => ['uri' => route('shopify.webhooks'), 'format' => 'JSON'],
                    ],
                ]);
        } catch (ConnectionException $e) {
            $this->logger->warning('Shopify app/uninstalled webhook registration failed to connect.', [
                'shop' => $shop->domain,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        $errors = $response->json('data.webhookSubscriptionCreate.userErrors', []);

        if ($response->failed() || $response->json('errors') !== null || ! empty($errors)) {
            $this->logger->warning('Shopify app/uninstalled webhook registration was rejected.', [
                'shop' => $shop->domain,
                'status' => $response->status(),
                'user_errors' => $errors,
            ]);

            return false;
        }

        return true;
    }
}
