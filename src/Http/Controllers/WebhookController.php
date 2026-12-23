<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Http\Controllers;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use KemyPay\Laravel\Events\WebhookReceived;
use KemyPay\Laravel\Http\Middleware\VerifyWebhookSignature;
use KemyPay\Resource\Event;

/**
 * Receives KemyPay webhooks (behind {@see VerifyWebhookSignature}) and dispatches them as Laravel events:
 * {@see WebhookReceived}, then `kemypay.<type>` with the same object.
 *
 * Answers 200 once every listener ran. If a listener throws, the answer is 500 and KemyPay delivers the event again
 * later (immediately, then after 1 min, 5 min, 30 min, 2 h, 8 h and 24 h): keep listeners fast, queue the slow work.
 */
final class WebhookController
{
    private const CACHE_PREFIX = 'kemypay:webhook:';

    public function __construct(
        private readonly Dispatcher $events,
        private readonly Config $config,
        private readonly CacheFactory $cache,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $event = $request->attributes->get(VerifyWebhookSignature::ATTRIBUTE);
        if (!$event instanceof Event) {
            throw new \LogicException('The KemyPay webhook controller must run behind the kemypay.webhook middleware.');
        }

        $deduplicate = (bool) $this->config->get('kemypay.webhook.deduplicate', true);
        $store = $deduplicate ? $this->cache->store($this->stringOrNull($this->config->get('kemypay.webhook.cache_store'))) : null;
        $key = self::CACHE_PREFIX . hash('sha256', $event->id);

        // add() is atomic: two deliveries of the same event at the same moment are never both dispatched.
        if ($store !== null && !$store->add($key, true, max(60, (int) $this->config->get('kemypay.webhook.deduplicate_ttl', 172800)))) {
            return new JsonResponse(['received' => true, 'duplicate' => true]);
        }

        $webhook = new WebhookReceived($event);
        try {
            $this->events->dispatch($webhook);
            $this->events->dispatch(WebhookReceived::eventName($event->type), [$webhook]);
        } catch (\Throwable $e) {
            // Not handled: forget it, so that the next delivery of this event runs the listeners again.
            $store?->forget($key);
            throw $e;
        }

        return new JsonResponse(['received' => true]);
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
