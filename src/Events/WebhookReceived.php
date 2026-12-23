<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Events;

use KemyPay\Resource\CryptoPayment;
use KemyPay\Resource\Event;
use KemyPay\Resource\MobileMoneyCollection;
use KemyPay\Resource\PaymentSession;

/**
 * Dispatched for every KemyPay webhook whose signature is valid, before the event of its type.
 *
 * Listen to all of them:
 *
 * ```php
 * Event::listen(function (WebhookReceived $webhook) { … });
 * ```
 *
 * Or to one type only, with the event name `kemypay.<type>` (wildcards work):
 *
 * ```php
 * Event::listen('kemypay.payment_session.completed', function (WebhookReceived $webhook) {
 *     $session = $webhook->paymentSession();
 * });
 * ```
 *
 * The object can be serialized, so your listeners can implement `ShouldQueue`.
 */
final class WebhookReceived
{
    /** Prefix of the per-type event names: `kemypay.payment_session.completed`, `kemypay.crypto.payment.paid`… */
    public const PREFIX = 'kemypay.';

    public function __construct(
        /** The verified event (kemypay-php). */
        public readonly Event $event,
    ) {
    }

    /** The per-type event name of this webhook, for example `kemypay.crypto.payment.paid`. */
    public static function eventName(string $type): string
    {
        return self::PREFIX . $type;
    }

    /** Stable event id (`evt_…`): the same on every retry. */
    public function id(): string
    {
        return $this->event->id;
    }

    /** For example `payment_session.completed`, `crypto.payment.paid`, `mobile_money.collection.completed`. */
    public function type(): string
    {
        return $this->event->type;
    }

    /** True for a `live` event. Never deliver a real order on a `test` event. */
    public function isLive(): bool
    {
        return $this->event->isLive();
    }

    /** The payment session of a `payment_session.*` event, else null. */
    public function paymentSession(): ?PaymentSession
    {
        return $this->event->paymentSession();
    }

    /** The crypto payment of a `crypto.payment.*` event, else null. */
    public function cryptoPayment(): ?CryptoPayment
    {
        return $this->event->cryptoPayment();
    }

    /** The mobile money payment of a `mobile_money.collection.*` event, else null. */
    public function mobileMoneyCollection(): ?MobileMoneyCollection
    {
        return $this->event->mobileMoneyCollection();
    }

    /**
     * `data.object_version` of a crypto event: it grows with every event of a payment. Keep the highest one you
     * processed and ignore a lower one (retries can arrive out of order). Null when the event has none.
     */
    public function objectVersion(): ?int
    {
        $version = $this->event->data['object_version'] ?? null;

        return is_int($version) ? $version : null;
    }
}
