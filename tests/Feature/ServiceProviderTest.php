<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Tests\Feature;

use KemyPay\Exception\InvalidArgumentException;
use KemyPay\KemyPayClient;
use KemyPay\Laravel\Facades\KemyPay;
use KemyPay\Laravel\KemyPayManager;
use KemyPay\Laravel\KemyPayServiceProvider;
use KemyPay\Laravel\Tests\TestCase;

final class ServiceProviderTest extends TestCase
{
    public function testConfigIsMergedWithSafeDefaults(): void
    {
        self::assertSame('https://api.kemypay.com/v1', config('kemypay.api_base'));
        self::assertSame('kemypay/webhook', config('kemypay.webhook.path'));
        self::assertSame(300, config('kemypay.webhook.tolerance'));
        self::assertTrue(config('kemypay.webhook.deduplicate'));
        self::assertSame([], config('kemypay.webhook.additional_secrets'));
        self::assertStringStartsWith('https://', config('kemypay.js.url'));
    }

    public function testTheClientIsASingletonBuiltFromTheConfig(): void
    {
        $client = $this->app->make(KemyPayClient::class);

        self::assertSame($client, $this->app->make(KemyPayClient::class));
        self::assertSame('test', $client->mode);
        self::assertSame('https://api.kemypay.com/v1', $client->apiBase);
        self::assertSame($this->app->make(KemyPayManager::class), $this->app->make('kemypay'));
    }

    public function testTheFacadeExposesEveryCollectionService(): void
    {
        self::assertSame(KemyPay::client()->paymentSessions, KemyPay::paymentSessions());
        self::assertSame(KemyPay::client()->cryptoAssets, KemyPay::cryptoAssets());
        self::assertSame(KemyPay::client()->cryptoPayments, KemyPay::cryptoPayments());
        self::assertSame(KemyPay::client()->mobileMoneyCollections, KemyPay::mobileMoneyCollections());
        self::assertSame(KemyPay::client()->mobileMoneyPaymentLinks, KemyPay::mobileMoneyPaymentLinks());
        self::assertSame('test', KemyPay::mode());
        self::assertFalse(KemyPay::isLive());
    }

    public function testALiveKeyGivesLiveMode(): void
    {
        config(['kemypay.secret_key' => 'sk_live_fake_51FakeKeyForTestsOnly0000']);
        $this->app->forgetInstance(KemyPayClient::class);

        self::assertTrue(KemyPay::isLive());
    }

    public function testAMissingSecretKeyGivesAClearErrorOnlyWhenUsed(): void
    {
        config(['kemypay.secret_key' => null]);
        $this->app->forgetInstance(KemyPayClient::class);

        // Resolving the manager (the facade) does not need the key...
        self::assertInstanceOf(KemyPayManager::class, $this->app->make(KemyPayManager::class));

        // ...using it does.
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('KEMYPAY_SECRET_KEY');
        KemyPay::paymentSessions();
    }

    public function testAPublishableKeyIsRefusedAsTheSecretKey(): void
    {
        config(['kemypay.secret_key' => self::PUBLISHABLE_KEY]);
        $this->app->forgetInstance(KemyPayClient::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('publishable key');
        KemyPay::client();
    }

    public function testTheApiBaseAndRetriesComeFromTheConfig(): void
    {
        config(['kemypay.api_base' => 'http://localhost:8080/v1', 'kemypay.max_retries' => 11]);
        $this->app->forgetInstance(KemyPayClient::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('max_retries');
        KemyPay::client();
    }

    public function testTheHttpClientBindingMustBePsr18(): void
    {
        $this->app->instance(KemyPayServiceProvider::HTTP_CLIENT, new \stdClass());
        $this->app->forgetInstance(KemyPayClient::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('PSR-18');
        KemyPay::client();
    }

    public function testTheConfigCanBePublished(): void
    {
        $this->artisan('vendor:publish', ['--tag' => 'kemypay-config', '--force' => true])->assertSuccessful();

        $published = config_path('kemypay.php');
        self::assertFileExists($published);
        self::assertFileEquals(__DIR__ . '/../../config/kemypay.php', $published);
        @unlink($published);
    }

    public function testTheWebhookMiddlewareAliasIsRegistered(): void
    {
        self::assertArrayHasKey('kemypay.webhook', $this->app->make('router')->getMiddleware());
    }
}
