<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Tests;

use KemyPay\Laravel\Facades\KemyPay;
use KemyPay\Laravel\KemyPayServiceProvider;
use KemyPay\Laravel\Tests\Fixtures\MockHttpClient;
use KemyPay\Webhook;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Fake keys for tests only: no real key is ever used, no network call is ever made. */
    protected const SECRET_KEY = 'sk_test_fake_51FakeKeyForTestsOnly0000';
    protected const PUBLISHABLE_KEY = 'pk_test_fake_51FakeKeyForTestsOnly0000';
    protected const WEBHOOK_SECRET = 'whsec_fake_secret_for_tests_only';

    protected MockHttpClient $http;

    protected function setUp(): void
    {
        parent::setUp();
        $this->http = new MockHttpClient();
        $this->app->instance(KemyPayServiceProvider::HTTP_CLIENT, $this->http);
    }

    protected function getPackageProviders($app): array
    {
        return [KemyPayServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['KemyPay' => KemyPay::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('kemypay.secret_key', self::SECRET_KEY);
        $app['config']->set('kemypay.publishable_key', self::PUBLISHABLE_KEY);
        $app['config']->set('kemypay.webhook.secret', self::WEBHOOK_SECRET);
        $app['config']->set('kemypay.max_retry_delay', 0);
        $app['config']->set('cache.default', 'array');
    }

    /**
     * Posts a webhook to the package route, signed like KemyPay does.
     *
     * @param array<string, mixed>|string $event
     */
    protected function postWebhook(array|string $event, ?string $secret = self::WEBHOOK_SECRET, ?int $timestamp = null, string $path = '/kemypay/webhook', ?string $header = null): \Illuminate\Testing\TestResponse
    {
        $payload = is_string($event) ? $event : (string) json_encode($event, JSON_UNESCAPED_SLASHES);
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        $signature = $header ?? ($secret !== null ? Webhook::generateTestHeader($payload, $secret, $timestamp) : null);
        if ($signature !== null) {
            $server['HTTP_X_KEMYPAY_SIGNATURE'] = $signature;
        }

        return $this->call('POST', $path, [], [], [], $server, $payload);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected static function event(string $type, array $data, string $mode = 'test', string $id = 'evt_ps_6f1c0c3e8f0a4a579a0e1f4c3b2a9d10_completed'): array
    {
        return ['id' => $id, 'type' => $type, 'created_at' => '2026-12-22T10:07:41+00:00', 'data' => $data, 'mode' => $mode];
    }

    /**
     * A payment session as returned by the API (openapi.yaml, PaymentSession).
     *
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    protected static function sessionData(array $override = []): array
    {
        return $override + [
            'id' => '6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10',
            'object' => 'payment_session',
            'status' => 'open',
            'amount' => '49.00',
            'currency' => 'USD',
            'description' => 'Acme Pro, 1 year',
            'methods' => ['crypto', 'mobile_money'],
            'service_code' => null,
            'reference' => 'order-1042',
            'customer_email' => null,
            'metadata' => ['order_id' => '1042'],
            'return_url' => 'https://shop.example.com/orders/1042/thanks',
            'cancel_url' => 'https://shop.example.com/cart',
            'client_secret' => '6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10_secret_1766398800_Xk3pQabcdefghijklmnopqrstuvwxyz0123456789AB',
            'url' => 'https://kemypay.com/pay/session/6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10?t=abc',
            'payment' => null,
            'mode' => 'test',
            'created_at' => '2026-12-22T10:05:00+00:00',
            'expires_at' => '2026-12-22T10:20:00+00:00',
            'completed_at' => null,
            'cancelled_at' => null,
            'expired_at' => null,
        ];
    }

    /**
     * A crypto payment as returned by the API (openapi.yaml, CryptoPayment).
     *
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    protected static function cryptoPayment(array $override = []): array
    {
        return $override + [
            'id' => '019b3c2e-7a41-7d10-9c3e-5f2a8b6d1e40',
            'order_id' => 'order-2026-12-20-0001',
            'service_code' => null,
            'link_id' => null,
            'status' => 'created',
            'is_final' => false,
            'currency' => 'USDT',
            'network' => 'TRON',
            'address' => 'TQx8sV3mKp2nR7wYc4bJ6dF9eH1gL5aZt',
            'amount' => '25.000000',
            'network_fee' => '1.000000',
            'amount_to_pay' => '26.000000',
            'amount_received' => '0.000000',
            'fee' => '0.000000',
            'network_fee_charged' => '0.000000',
            'underpaid_tolerance_percent' => '0.50',
            'expires_at' => '2026-12-20T10:30:00+00:00',
            'paid_at' => null,
            'created_at' => '2026-12-20T10:00:00+00:00',
            'checkout_url' => 'https://pay.kemypay.com/pay/crypto/019b3c2e-7a41-7d10-9c3e-5f2a8b6d1e40',
        ];
    }

    /**
     * A mobile money payment as returned by the API (openapi.yaml, Collection).
     *
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    protected static function collection(array $override = []): array
    {
        return $override + [
            'code' => '019a9c41-7e2d-4b8f-a1c3-5d6e7f8a9b0c',
            'reference' => 'order-2026-10-29-0001',
            'service_code' => '019a8f2e-4c1b-7d3a-9e55-2b6f0c1d8a47',
            'status' => 'processing',
            'country' => 'CMR',
            'operator' => 'MTN_CMR',
            'phone_number' => '237670000000',
            'currency' => 'XAF',
            'value' => '1000.00',
            'amount' => '1033.00',
            'fee' => '33.00',
            'fee_bearer' => 'customer',
            'net_amount' => '1000.00',
            'description' => 'Acme Shop Premium',
            'metadata' => ['user_id' => '42'],
            'failure_code' => null,
            'failure_message' => null,
            'operator_transaction_id' => null,
            'callback_url' => 'https://acmeshop.example/payment/done',
            'payment_link' => null,
            'created_at' => '2026-10-29T10:00:00+00:00',
            'completed_at' => null,
        ];
    }
}
