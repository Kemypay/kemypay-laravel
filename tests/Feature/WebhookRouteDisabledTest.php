<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Tests\Feature;

use KemyPay\Laravel\Tests\TestCase;

final class WebhookRouteDisabledTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('kemypay.webhook.enabled', false);
    }

    public function testNoRouteIsRegisteredWhenDisabled(): void
    {
        self::assertNull(app('router')->getRoutes()->getByName('kemypay.webhook'));
        $this->postWebhook(self::event('crypto.payment.paid', self::cryptoPayment()))->assertNotFound();
    }
}
