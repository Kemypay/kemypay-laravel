<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Tests\Feature;

use Illuminate\Support\Facades\Event;
use KemyPay\Laravel\Events\WebhookReceived;
use KemyPay\Laravel\Tests\TestCase;
use KemyPay\Laravel\Webhooks\SampleEvents;

final class WebhookTestCommandTest extends TestCase
{
    public function testSendsASignedTestEventToTheRoute(): void
    {
        $captured = [];
        Event::listen('kemypay.payment_session.completed', function (WebhookReceived $webhook) use (&$captured): void {
            $captured[] = $webhook;
        });

        $this->artisan('kemypay:webhook-test')
            ->expectsOutputToContain('HTTP 200')
            ->expectsOutputToContain('Delivered')
            ->assertSuccessful();

        self::assertCount(1, $captured);
        self::assertFalse($captured[0]->isLive());
        self::assertSame('order-1042', $captured[0]->paymentSession()?->reference);
        self::assertSame('paid', $captured[0]->paymentSession()?->payment?->cryptoStatus);
    }

    public function testCryptoAndMobileMoneyTypesWithYourReference(): void
    {
        $crypto = null;
        $mobile = null;
        Event::listen('kemypay.crypto.payment.paid', function (WebhookReceived $w) use (&$crypto): void {
            $crypto = $w->cryptoPayment();
        });
        Event::listen('kemypay.mobile_money.collection.completed', function (WebhookReceived $w) use (&$mobile): void {
            $mobile = $w->mobileMoneyCollection();
        });

        $this->artisan('kemypay:webhook-test', ['type' => 'crypto.payment.paid', '--reference' => 'order-7'])->assertSuccessful();
        $this->artisan('kemypay:webhook-test', ['type' => 'mobile_money.collection.completed', '--reference' => 'order-8'])->assertSuccessful();

        self::assertSame('order-7', $crypto?->orderId);
        self::assertSame('paid', $crypto?->status);
        self::assertSame('26.000000', $crypto?->amountReceived);
        self::assertSame('order-8', $mobile?->reference);
        self::assertSame('completed', $mobile?->status);
    }

    public function testEachRunIsANewEvent(): void
    {
        $count = 0;
        Event::listen(function (WebhookReceived $w) use (&$count): void {
            ++$count;
        });

        $this->artisan('kemypay:webhook-test')->assertSuccessful();
        $this->artisan('kemypay:webhook-test')->assertSuccessful();

        self::assertSame(2, $count);
    }

    public function testAmountAndCurrencyOfTheSession(): void
    {
        $session = null;
        Event::listen('kemypay.payment_session.completed', function (WebhookReceived $w) use (&$session): void {
            $session = $w->paymentSession();
        });

        $this->artisan('kemypay:webhook-test', ['--amount' => '5000', '--currency' => 'xaf'])->assertSuccessful();

        self::assertSame('5000', $session?->amount);
        self::assertSame('XAF', $session?->currency);
    }

    public function testRefusesABadAmountOrAnAmountOnAnotherFamily(): void
    {
        $this->artisan('kemypay:webhook-test', ['--amount' => '9,00'])->expectsOutputToContain('decimal string')->assertExitCode(2);
        $this->artisan('kemypay:webhook-test', ['type' => 'crypto.payment.paid', '--amount' => '9.00'])->expectsOutputToContain('payment_session')->assertExitCode(2);
    }

    public function testListsTheTypes(): void
    {
        $this->artisan('kemypay:webhook-test', ['--list' => true])
            ->expectsOutput('payment_session.completed')
            ->expectsOutput('crypto.payment.paid')
            ->expectsOutput('mobile_money.collection.completed')
            ->assertSuccessful();
    }

    public function testRefusesAnUnknownType(): void
    {
        $this->artisan('kemypay:webhook-test', ['type' => 'card.created'])
            ->expectsOutputToContain('No sample')
            ->assertExitCode(2);
    }

    public function testNeedsAWebhookSecret(): void
    {
        config(['kemypay.webhook.secret' => null]);

        $this->artisan('kemypay:webhook-test')->expectsOutputToContain('KEMYPAY_WEBHOOK_SECRET')->assertFailed();
    }

    public function testReportsAFailingListener(): void
    {
        Event::listen('kemypay.payment_session.completed', function (): void {
            throw new \RuntimeException('Database down');
        });

        $this->artisan('kemypay:webhook-test')->expectsOutputToContain('HTTP 500')->assertFailed();
    }

    public function testReportsAMissingRoute(): void
    {
        $this->artisan('kemypay:webhook-test', ['--path' => 'nowhere'])->expectsOutputToContain('No webhook route')->assertFailed();
    }

    public function testEverySampleIsAValidTestEvent(): void
    {
        foreach (SampleEvents::types() as $type) {
            $event = SampleEvents::make($type);
            self::assertNotNull($event, $type);
            self::assertSame($type, $event['type']);
            self::assertSame('test', $event['mode']);
            self::assertStringStartsWith('evt_test_', $event['id']);
        }
        self::assertNull(SampleEvents::make('crypto.payment.reversed'));
    }
}
