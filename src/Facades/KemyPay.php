<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use KemyPay\Laravel\KemyPayManager;

/**
 * KemyPay, in one line from anywhere in your Laravel application.
 *
 * ```php
 * use KemyPay\Laravel\Facades\KemyPay;
 *
 * $session = KemyPay::paymentSessions()->create([
 *     'amount'    => '49.00',
 *     'currency'  => 'USD',
 *     'reference' => 'order-1042',
 * ]);
 * return redirect()->away($session->url);
 * ```
 *
 * @method static \KemyPay\KemyPayClient client()
 * @method static \KemyPay\Service\PaymentSessionService paymentSessions()
 * @method static \KemyPay\Service\CryptoAssetService cryptoAssets()
 * @method static \KemyPay\Service\CryptoPaymentService cryptoPayments()
 * @method static \KemyPay\Service\MobileMoneyCollectionService mobileMoneyCollections()
 * @method static \KemyPay\Service\MobileMoneyPaymentLinkService mobileMoneyPaymentLinks()
 * @method static string mode()
 * @method static bool isLive()
 * @method static string publishableKey()
 * @method static \KemyPay\Resource\Event constructWebhookEvent(string $payload, ?string $signatureHeader)
 *
 * @see KemyPayManager
 */
final class KemyPay extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return KemyPayManager::class;
    }
}
