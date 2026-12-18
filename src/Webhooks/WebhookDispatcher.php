<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Webhooks;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use InvalidArgumentException;
use RichardParnabyKing\LaravelShopify\Contracts\WebhookHandler;
use RichardParnabyKing\LaravelShopify\Events\WebhookReceived;
use RichardParnabyKing\LaravelShopify\Support\ShopifyTopic;

/**
 * Routes a verified webhook to the handlers configured for its topic.
 */
class WebhookDispatcher
{
    public function __construct(
        private readonly Container $container,
        private readonly Config $config,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Handler classes for a topic, in order. Config wins; the built-in handler
     * is the fallback when a built-in topic has no configured handlers.
     *
     * @return list<class-string<WebhookHandler>>
     */
    public function handlersFor(string $topic): array
    {
        $topic = ShopifyTopic::normalize($topic);
        $handlers = $this->configured()[$topic] ?? [];

        if ($handlers === [] && isset(BuiltInHandlers::MAP[$topic])) {
            $handlers = [BuiltInHandlers::MAP[$topic]];
        }

        return $handlers;
    }

    /**
     * Every topic this app handles (configured plus built-in), canonical form.
     *
     * @return list<string>
     */
    public function topics(): array
    {
        return array_values(array_unique([
            ...array_keys($this->configured()),
            ...array_keys(BuiltInHandlers::MAP),
        ]));
    }

    /**
     * @return bool false when no handler is registered for the topic (webhook ignored)
     */
    public function dispatch(Webhook $webhook): bool
    {
        $handlers = $this->handlersFor($webhook->topic);

        if ($handlers === []) {
            return false;
        }

        $this->events->dispatch(new WebhookReceived($webhook));

        foreach ($handlers as $class) {
            $handler = $this->container->make($class);

            if (! $handler instanceof WebhookHandler) {
                throw new InvalidArgumentException(
                    "Webhook handler [{$class}] for topic [{$webhook->topic}] must implement ".WebhookHandler::class.'.'
                );
            }

            $handler->handle($webhook);
        }

        return true;
    }

    /**
     * @return array<string, list<class-string<WebhookHandler>>> keyed by canonical topic
     */
    private function configured(): array
    {
        $normalised = [];

        foreach ((array) $this->config->get('shopify.webhooks.handlers', []) as $topic => $handlers) {
            $key = ShopifyTopic::normalize((string) $topic);
            $normalised[$key] = [...($normalised[$key] ?? []), ...array_values((array) $handlers)];
        }

        return $normalised;
    }
}
