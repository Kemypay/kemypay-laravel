<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Tests\Feature;

use Illuminate\Support\Facades\Event;
use KemyPay\Laravel\Events\WebhookReceived;
use KemyPay\Laravel\Tests\TestCase;

final class WebhookRouteTest extends TestCase
{
    private function completedSession(string $id = 'evt_ps_6f1c0c3e8f0a4a579a0e1f4c3b2a9d10_completed', string $mode = 'test'): array
    {
        return self::event('payment_session.completed', self::sessionData([
            'status' => 'completed',
            'client_secret' => null,
            'url' => null,
            'payment' => ['method' => 'crypto', 'mobile_money_payment' => null, 'crypto_status' => 'paid'],
            'completed_at' => '2026-12-22T10:07:40+00:00',
        ]), $mode, $id);
    }

    public function testAValidDeliveryDispatchesWebhookReceivedThenTheEventOfItsType(): void
    {
        $received = [];
        Event::listen(function (WebhookReceived $webhook) use (&$received): void {
            $received[] = 'all:' . $webhook->type();
        });
        Event::listen('kemypay.payment_session.completed', function (WebhookReceived $webhook) use (&$received): void {
            $session = $webhook->paymentSession();
            $received[] = 'typed:' . $session?->reference . ':' . $session?->payment?->cryptoStatus;
        });
        Event::listen('kemypay.crypto.payment.paid', function () use (&$received): void {
            $received[] = 'wrong listener';
        });

        $this->postWebhook($this->completedSession())->assertOk()->assertExactJson(['received' => true]);

        self::assertSame(['all:payment_session.completed', 'typed:order-1042:paid'], $received);
    }

    public function testWildcardListenersReceiveAFamilyOfEvents(): void
    {
        $types = [];
        Event::listen('kemypay.crypto.payment.*', function (string $name, array $payload) use (&$types): void {
            $types[] = $name . '|' . $payload[0]->cryptoPayment()?->status;
        });

        $this->postWebhook(self::event('crypto.payment.paid', self::cryptoPayment(['status' => 'paid', 'object_version' => 18342]), 'test', 'evt_1'))->assertOk();
        $this->postWebhook(self::event('crypto.payment.seen', self::cryptoPayment(['status' => 'seen']), 'test', 'evt_2'))->assertOk();
        $this->postWebhook(self::event('mobile_money.collection.completed', self::collection(['status' => 'completed']), 'test', 'evt_3'))->assertOk();

        self::assertSame(['kemypay.crypto.payment.paid|paid', 'kemypay.crypto.payment.seen|seen'], $types);
    }

    public function testTypedHelpersOfTheEvent(): void
    {
        $captured = null;
        Event::listen(function (WebhookReceived $webhook) use (&$captured): void {
            $captured = $webhook;
        });

        $this->postWebhook(self::event('crypto.payment.paid', self::cryptoPayment(['status' => 'paid', 'object_version' => 18342]), 'live', 'evt_crypto_1'))->assertOk();

        self::assertInstanceOf(WebhookReceived::class, $captured);
        self::assertSame('evt_crypto_1', $captured->id());
        self::assertTrue($captured->isLive());
        self::assertSame(18342, $captured->objectVersion());
        self::assertSame('26.000000', $captured->cryptoPayment()?->amountToPay);
        self::assertNull($captured->paymentSession());
        self::assertNull($captured->mobileMoneyCollection());
    }

    public function testAWrongSignatureIsRefusedWith401AndNothingIsDispatched(): void
    {
        Event::fake();

        $this->postWebhook($this->completedSession(), 'whsec_someone_else')->assertStatus(401)->assertExactJson(['error' => 'Invalid signature']);

        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function testAMissingOrMalformedHeaderIsRefused(): void
    {
        Event::fake();

        $this->postWebhook($this->completedSession(), null)->assertStatus(401);
        $this->postWebhook($this->completedSession(), null, null, '/kemypay/webhook', 'v1=abc')->assertStatus(401);
        $this->postWebhook($this->completedSession(), null, null, '/kemypay/webhook', 't=abc,v1=' . str_repeat('0', 64))->assertStatus(401);

        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function testAChangedBodyIsRefused(): void
    {
        Event::fake();
        $payload = (string) json_encode($this->completedSession());
        $header = \KemyPay\Webhook::generateTestHeader($payload, self::WEBHOOK_SECRET);
        $tampered = str_replace('"49.00"', '"0.01"', $payload);

        $this->postWebhook($tampered, null, null, '/kemypay/webhook', $header)->assertStatus(401);

        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function testADeliveryOlderThanFiveMinutesIsRefused(): void
    {
        Event::fake();

        $this->postWebhook($this->completedSession(), self::WEBHOOK_SECRET, time() - 301)->assertStatus(401);
        $this->postWebhook($this->completedSession(), self::WEBHOOK_SECRET, time() + 301)->assertStatus(401);
        $this->postWebhook($this->completedSession('evt_recent'), self::WEBHOOK_SECRET, time() - 290)->assertOk();

        Event::assertDispatchedTimes(WebhookReceived::class, 1);
    }

    public function testTheToleranceComesFromTheConfig(): void
    {
        config(['kemypay.webhook.tolerance' => 30]);

        $this->postWebhook($this->completedSession(), self::WEBHOOK_SECRET, time() - 60)->assertStatus(401);
    }

    public function testASignedBodyThatIsNotAnEventIsRefusedWith400(): void
    {
        Event::fake();

        $this->postWebhook('{"hello":"world"}')->assertStatus(400)->assertExactJson(['error' => 'Invalid payload']);
        $this->postWebhook('not json')->assertStatus(400);

        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function testAnAdditionalSecretIsAccepted(): void
    {
        config(['kemypay.webhook.additional_secrets' => ['whsec_mobile_money_service']]);
        Event::fake();

        $this->postWebhook(self::event('mobile_money.collection.completed', self::collection(['status' => 'completed']), 'test', 'evt_mm'), 'whsec_mobile_money_service')->assertOk();

        Event::assertDispatched(WebhookReceived::class, fn (WebhookReceived $w): bool => $w->mobileMoneyCollection()?->status === 'completed');
    }

    public function testWithoutAnySecretTheDeliveryFailsWith500SoKemyPayRetriesLater(): void
    {
        config(['kemypay.webhook.secret' => null]);

        $this->postWebhook($this->completedSession())->assertStatus(500);
    }

    public function testTheSameEventIsDispatchedOnlyOnce(): void
    {
        $count = 0;
        Event::listen(function (WebhookReceived $webhook) use (&$count): void {
            ++$count;
        });

        $this->postWebhook($this->completedSession())->assertOk()->assertExactJson(['received' => true]);
        $this->postWebhook($this->completedSession())->assertOk()->assertExactJson(['received' => true, 'duplicate' => true]);
        $this->postWebhook($this->completedSession('evt_other'))->assertOk()->assertExactJson(['received' => true]);

        self::assertSame(2, $count);
    }

    public function testDeduplicationCanBeTurnedOff(): void
    {
        config(['kemypay.webhook.deduplicate' => false]);
        $count = 0;
        Event::listen(function (WebhookReceived $webhook) use (&$count): void {
            ++$count;
        });

        $this->postWebhook($this->completedSession())->assertOk();
        $this->postWebhook($this->completedSession())->assertOk();

        self::assertSame(2, $count);
    }

    public function testAFailingListenerGives500AndTheNextDeliveryRunsAgain(): void
    {
        $attempts = 0;
        Event::listen('kemypay.payment_session.completed', function () use (&$attempts): void {
            ++$attempts;
            if ($attempts === 1) {
                throw new \RuntimeException('Database down');
            }
        });

        $this->postWebhook($this->completedSession())->assertStatus(500);
        $this->postWebhook($this->completedSession())->assertOk()->assertExactJson(['received' => true]);

        self::assertSame(2, $attempts);
    }

    public function testOnlyPostIsAccepted(): void
    {
        $this->get('/kemypay/webhook')->assertStatus(405);
    }

    public function testTheRouteIsNamedAndNeedsNoCsrfToken(): void
    {
        self::assertSame(url('/kemypay/webhook'), route('kemypay.webhook'));
        $route = app('router')->getRoutes()->getByName('kemypay.webhook');
        self::assertNotContains('web', $route?->gatherMiddleware() ?? ['web']);
    }

    public function testTheEventCanBeSerializedForQueuedListeners(): void
    {
        $captured = null;
        Event::listen(function (WebhookReceived $webhook) use (&$captured): void {
            $captured = $webhook;
        });
        $this->postWebhook($this->completedSession())->assertOk();

        $copy = unserialize(serialize($captured));

        self::assertInstanceOf(WebhookReceived::class, $copy);
        self::assertSame('order-1042', $copy->paymentSession()?->reference);
    }
}
