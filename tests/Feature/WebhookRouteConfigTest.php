<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use KemyPay\Laravel\Facades\KemyPay;
use KemyPay\Laravel\Http\Middleware\VerifyWebhookSignature;
use KemyPay\Laravel\Tests\TestCase;
use KemyPay\Resource\Event;
use KemyPay\Webhook;

final class WebhookRouteConfigTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('kemypay.webhook.path', 'hooks/payments');
    }

    protected function defineRoutes($router): void
    {
        // Your own route, with the middleware of the package
        $router->post('my/own/kemypay', function (Request $request) {
            $event = $request->attributes->get(VerifyWebhookSignature::ATTRIBUTE);

            return ['type' => $event instanceof Event ? $event->type : null];
        })->middleware('kemypay.webhook');
    }

    public function testTheWebhookPathComesFromTheConfig(): void
    {
        $event = self::event('crypto.payment.paid', self::cryptoPayment(['status' => 'paid']));

        $this->postWebhook($event, self::WEBHOOK_SECRET, null, '/hooks/payments')->assertOk();
        $this->postWebhook($event, self::WEBHOOK_SECRET, null, '/kemypay/webhook')->assertNotFound();
    }

    public function testTheMiddlewareProtectsYourOwnRoute(): void
    {
        $event = self::event('mobile_money.collection.failed', self::collection(['status' => 'failed']));

        $this->postWebhook($event, self::WEBHOOK_SECRET, null, '/my/own/kemypay')->assertOk()->assertExactJson(['type' => 'mobile_money.collection.failed']);
        $this->postWebhook($event, 'whsec_wrong', null, '/my/own/kemypay')->assertStatus(401);
    }

    public function testConstructWebhookEventVerifiesWithTheConfiguredSecret(): void
    {
        $payload = (string) json_encode(self::event('payment_session.expired', self::sessionData(['status' => 'expired'])));

        $event = KemyPay::constructWebhookEvent($payload, Webhook::generateTestHeader($payload, self::WEBHOOK_SECRET));
        self::assertSame('payment_session.expired', $event->type);

        $this->expectException(\KemyPay\Exception\SignatureVerificationException::class);
        KemyPay::constructWebhookEvent($payload, Webhook::generateTestHeader($payload, 'whsec_wrong'));
    }
}
