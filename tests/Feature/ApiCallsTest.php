<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Tests\Feature;

use KemyPay\Exception\ApiConnectionException;
use KemyPay\Exception\ApiException;
use KemyPay\Exception\AuthenticationException;
use KemyPay\Exception\IdempotencyException;
use KemyPay\Exception\InvalidArgumentException;
use KemyPay\Exception\InvalidRequestException;
use KemyPay\Exception\NotFoundException;
use KemyPay\Exception\RateLimitException;
use KemyPay\Laravel\Facades\KemyPay;
use KemyPay\Laravel\Tests\Fixtures\FakeNetworkException;
use KemyPay\Laravel\Tests\TestCase;
use Nyholm\Psr7\Request;

/**
 * Calls through the facade, answered by a fake HTTP client: no network, no real key.
 */
final class ApiCallsTest extends TestCase
{
    public function testCreatesAPaymentSessionWithTheSecretKey(): void
    {
        $this->http->ok(self::sessionData(), 201);

        $session = KemyPay::paymentSessions()->create([
            'amount' => '49.00',
            'currency' => 'USD',
            'reference' => 'order-1042',
            'metadata' => ['order_id' => '1042'],
        ]);

        $request = $this->http->last();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.kemypay.com/v1/payment-sessions', (string) $request->getUri());
        self::assertSame('Bearer ' . self::SECRET_KEY, $request->getHeaderLine('Authorization'));
        self::assertStringStartsWith('KemyPay-SDK/php/', $request->getHeaderLine('User-Agent'));
        self::assertSame(['amount' => '49.00', 'currency' => 'USD', 'reference' => 'order-1042', 'metadata' => ['order_id' => '1042']], $this->http->lastBody());
        self::assertSame('6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10', $session->id);
        self::assertSame(['crypto', 'mobile_money'], $session->methods);
        self::assertNotNull($session->clientSecret);
    }

    public function testAFloatAmountIsRefusedBeforeAnyCall(): void
    {
        try {
            KemyPay::paymentSessions()->create(['amount' => 49.0, 'currency' => 'USD']);
            self::fail('A float amount must be refused.');
        } catch (InvalidArgumentException) {
            self::assertSame([], $this->http->requests);
        }
    }

    public function testRetrievesAPaymentSession(): void
    {
        $this->http->ok(self::sessionData(['status' => 'completed', 'payment' => ['method' => 'crypto', 'mobile_money_payment' => null, 'crypto_status' => 'paid']]));

        $session = KemyPay::paymentSessions()->retrieve('6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10');

        self::assertSame('GET', $this->http->last()->getMethod());
        self::assertSame('https://api.kemypay.com/v1/payment-sessions/6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10', (string) $this->http->last()->getUri());
        self::assertTrue($session->isCompleted());
        self::assertTrue($session->payment?->isFullyPaid());
    }

    public function testCreatesACryptoPayment(): void
    {
        $this->http->ok(self::cryptoPayment(), 201);

        $payment = KemyPay::cryptoPayments()->create([
            'amount' => '25.00',
            'currency' => 'USDT',
            'network' => 'TRON',
            'order_id' => 'order-2026-12-20-0001',
        ]);

        self::assertSame('https://api.kemypay.com/v1/crypto/payments', (string) $this->http->last()->getUri());
        self::assertSame('26.000000', $payment->amountToPay);
        self::assertSame('TQx8sV3mKp2nR7wYc4bJ6dF9eH1gL5aZt', $payment->address);
    }

    public function testCreatesAMobileMoneyCollection(): void
    {
        $this->http->ok(self::collection(), 201);

        $collection = KemyPay::mobileMoneyCollections()->create([
            'service' => '019a8f2e-4c1b-7d3a-9e55-2b6f0c1d8a47',
            'amount' => '1000',
            'currency' => 'XAF',
            'phone_number' => '237670000789',
            'reference' => 'order-2026-10-29-0001',
        ]);

        self::assertSame('POST', $this->http->last()->getMethod());
        self::assertStringEndsWith('/mobile-money/collections', (string) $this->http->last()->getUri());
        self::assertSame('processing', $collection->status);
    }

    public function testAnApiErrorBecomesATypedExceptionWithCodeAndRequestId(): void
    {
        $this->http->error(404, 'RESOURCE_NOT_FOUND', 'Payment session not found.', [], 'req-404-abc');

        try {
            KemyPay::paymentSessions()->retrieve('missing');
            self::fail('A 404 must throw.');
        } catch (NotFoundException $e) {
            self::assertSame('RESOURCE_NOT_FOUND', $e->getErrorCode());
            self::assertSame(404, $e->getHttpStatus());
            self::assertSame('req-404-abc', $e->getRequestId());
            self::assertStringNotContainsString(self::SECRET_KEY, $e->getMessage());
        }
    }

    public function testValidationErrorsGiveFieldErrors(): void
    {
        $this->http->error(422, 'VALIDATION_ERROR', 'Invalid request.', ['fields' => ['amount' => 'The amount must be a decimal string.']]);

        try {
            KemyPay::paymentSessions()->create(['amount' => '0', 'currency' => 'USD']);
            self::fail('A 422 must throw.');
        } catch (InvalidRequestException $e) {
            self::assertSame('VALIDATION_ERROR', $e->getErrorCode());
            self::assertSame(422, $e->getHttpStatus());
        }
    }

    public function testIdempotencyConflictAndAuthenticationErrors(): void
    {
        $this->http->error(409, 'IDEMPOTENCY_CONFLICT', 'Reference already used.');
        $this->http->error(401, 'AUTHENTICATION_FAILED', 'Invalid key.');

        try {
            KemyPay::paymentSessions()->create(['amount' => '49.00', 'currency' => 'USD', 'reference' => 'order-1042']);
            self::fail('A 409 must throw.');
        } catch (IdempotencyException $e) {
            self::assertSame('IDEMPOTENCY_CONFLICT', $e->getErrorCode());
        }

        try {
            KemyPay::paymentSessions()->retrieve('6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10');
            self::fail('A 401 must throw.');
        } catch (AuthenticationException $e) {
            self::assertSame(401, $e->getHttpStatus());
        }
    }

    public function testReadsAreRetriedAfterA5xxThenSucceed(): void
    {
        $this->http->error(503, 'INTERNAL_ERROR', 'Try again.');
        $this->http->ok(self::sessionData());

        $session = KemyPay::paymentSessions()->retrieve('6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10');

        self::assertSame('open', $session->status);
        self::assertCount(2, $this->http->requests);
        // The same request id on every attempt
        self::assertSame($this->http->requests[0]->getHeaderLine('X-Request-ID'), $this->http->requests[1]->getHeaderLine('X-Request-ID'));
    }

    public function testReadsAreRetriedAfterANetworkErrorAndA429(): void
    {
        $this->http->fail(new FakeNetworkException(new Request('GET', 'https://api.kemypay.com/v1/crypto/payments/x')));
        $this->http->error(429, 'RATE_LIMIT_EXCEEDED', 'Slow down.', ['retry_after' => 0]);
        $this->http->ok(self::cryptoPayment(['status' => 'paid']));

        $payment = KemyPay::cryptoPayments()->retrieve('019b3c2e-7a41-7d10-9c3e-5f2a8b6d1e40');

        self::assertTrue($payment->isPaid());
        self::assertCount(3, $this->http->requests);
    }

    public function testRetriesStopAtMaxRetries(): void
    {
        config(['kemypay.max_retries' => 1]);
        $this->app->forgetInstance(\KemyPay\KemyPayClient::class);
        $this->http->error(500, 'INTERNAL_ERROR', 'Down.');
        $this->http->error(500, 'INTERNAL_ERROR', 'Still down.');

        try {
            KemyPay::paymentSessions()->retrieve('6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10');
            self::fail('Must throw after the last retry.');
        } catch (ApiException $e) {
            self::assertSame(500, $e->getHttpStatus());
            self::assertCount(2, $this->http->requests);
        }
    }

    public function testARateLimitOnAWriteIsNeverRetried(): void
    {
        $this->http->error(429, 'RATE_LIMIT_EXCEEDED', 'Slow down.', ['retry_after' => 0]);

        $this->expectException(RateLimitException::class);
        try {
            KemyPay::paymentSessions()->create(['amount' => '49.00', 'currency' => 'USD', 'reference' => 'order-1042']);
        } finally {
            self::assertCount(1, $this->http->requests);
        }
    }

    public function testWritesAreNeverRetriedAutomatically(): void
    {
        $this->http->fail(new FakeNetworkException(new Request('POST', 'https://api.kemypay.com/v1/payment-sessions')));

        try {
            KemyPay::paymentSessions()->create(['amount' => '49.00', 'currency' => 'USD', 'reference' => 'order-1042']);
            self::fail('A network error must throw.');
        } catch (ApiConnectionException) {
            self::assertCount(1, $this->http->requests);
        }
    }
}
