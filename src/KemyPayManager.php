<?php

declare(strict_types=1);

namespace KemyPay\Laravel;

use Illuminate\Contracts\Container\Container;
use KemyPay\KemyPayClient;
use KemyPay\Laravel\Webhooks\WebhookVerifier;
use KemyPay\PublishableKey;
use KemyPay\Resource\Event;
use KemyPay\Service\CryptoAssetService;
use KemyPay\Service\CryptoPaymentService;
use KemyPay\Service\MobileMoneyCollectionService;
use KemyPay\Service\MobileMoneyPaymentLinkService;
use KemyPay\Service\PaymentSessionService;

/**
 * What the KemyPay facade calls. Every method resolves the {@see KemyPayClient} from the container only when it is
 * used, so a missing key never breaks a page that does not take payments.
 *
 * ```php
 * use KemyPay\Laravel\Facades\KemyPay;
 *
 * $session = KemyPay::paymentSessions()->create(['amount' => '49.00', 'currency' => 'USD', 'reference' => 'order-1042']);
 * ```
 */
final class KemyPayManager
{
    public function __construct(private readonly Container $app)
    {
    }

    /** The kemypay-php client, configured from config/kemypay.php. */
    public function client(): KemyPayClient
    {
        return $this->app->make(KemyPayClient::class);
    }

    /** Payment sessions: one payment, crypto (worldwide) and mobile money, on your page or the hosted page. */
    public function paymentSessions(): PaymentSessionService
    {
        return $this->client()->paymentSessions;
    }

    /** The crypto / network pairs open for your key. */
    public function cryptoAssets(): CryptoAssetService
    {
        return $this->client()->cryptoAssets;
    }

    /** Direct crypto payments: address and exact amount for a crypto and a network you choose. */
    public function cryptoPayments(): CryptoPaymentService
    {
        return $this->client()->cryptoPayments;
    }

    /** Mobile money payments: the customer approves on their phone. */
    public function mobileMoneyCollections(): MobileMoneyCollectionService
    {
        return $this->client()->mobileMoneyCollections;
    }

    /** Mobile money payment links to share. */
    public function mobileMoneyPaymentLinks(): MobileMoneyPaymentLinkService
    {
        return $this->client()->mobileMoneyPaymentLinks;
    }

    /** `test` (sk_test_ key) or `live` (sk_live_ key). */
    public function mode(): string
    {
        return $this->client()->mode;
    }

    public function isLive(): bool
    {
        return $this->client()->isLive();
    }

    /**
     * The publishable key of config/kemypay.php, safe to send to a page or an app. Throws if it is missing, or if it
     * is a secret key (sk_…): a secret key must never reach a browser.
     *
     * @throws \KemyPay\Exception\InvalidArgumentException
     */
    public function publishableKey(): string
    {
        $key = $this->app->make('config')->get('kemypay.publishable_key');
        if (!is_string($key) || trim($key) === '') {
            throw new \KemyPay\Exception\InvalidArgumentException('KemyPay: set KEMYPAY_PUBLISHABLE_KEY (pk_test_… or pk_live_…) in your .env. Find it in Developers → API keys of your KemyPay space.');
        }

        return PublishableKey::check($key);
    }

    /**
     * Verifies a webhook delivery with the secrets of config/kemypay.php and returns the event. Only needed outside
     * the webhook route of the package (a queue job replaying a stored delivery, for example).
     *
     * @throws \KemyPay\Exception\SignatureVerificationException
     * @throws \KemyPay\Exception\UnexpectedValueException
     */
    public function constructWebhookEvent(string $payload, ?string $signatureHeader): Event
    {
        return $this->app->make(WebhookVerifier::class)->verify($payload, $signatureHeader);
    }
}
