<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Webhooks;

/**
 * Sample test events for `php artisan kemypay:webhook-test`, built from the examples of the KemyPay documentation.
 * Always `mode: test`, with a new event id on every call. Only for your local tests: real events come from KemyPay.
 */
final class SampleEvents
{
    /** Session events and the session status each one carries. */
    private const SESSION_TYPES = [
        'payment_session.completed' => 'completed',
        'payment_session.expired' => 'expired',
        'payment_session.cancelled' => 'cancelled',
        'payment_session.payment_failed' => 'open',
    ];

    /** Crypto payment events whose name is the status of the payment. */
    private const CRYPTO_STATUSES = ['created', 'seen', 'accepted', 'wrong_amount_waiting', 'paid', 'paid_over', 'wrong_amount', 'paid_late', 'expired', 'cancelled', 'under_review'];

    private const COLLECTION_TYPES = [
        'mobile_money.collection.completed' => 'completed',
        'mobile_money.collection.failed' => 'failed',
    ];

    private function __construct()
    {
    }

    /** @return list<string> */
    public static function types(): array
    {
        return array_merge(
            array_keys(self::SESSION_TYPES),
            array_map(static fn (string $s): string => 'crypto.payment.' . $s, self::CRYPTO_STATUSES),
            array_keys(self::COLLECTION_TYPES),
        );
    }

    /**
     * @param array<string, string> $metadata metadata (session and mobile money) to put in the sample
     * @param string|null           $amount   amount of the payment session (a decimal string), session events only
     * @param string|null           $currency currency of the payment session, session events only
     *
     * @return array<string, mixed>|null null for a type without a sample
     */
    public static function make(string $type, ?string $reference = null, array $metadata = [], ?int $now = null, ?string $amount = null, ?string $currency = null): ?array
    {
        $data = match (true) {
            isset(self::SESSION_TYPES[$type]) => self::session(self::SESSION_TYPES[$type], $reference, $metadata, $amount, $currency),
            str_starts_with($type, 'crypto.payment.') && in_array(substr($type, 15), self::CRYPTO_STATUSES, true) => self::cryptoPayment(substr($type, 15), $reference),
            isset(self::COLLECTION_TYPES[$type]) => self::collection(self::COLLECTION_TYPES[$type], $reference, $metadata),
            default => null,
        };
        if ($data === null) {
            return null;
        }

        return [
            'id' => 'evt_test_' . bin2hex(random_bytes(12)),
            'type' => $type,
            'created_at' => gmdate('Y-m-d\TH:i:sP', $now ?? time()),
            'data' => $data,
            'mode' => 'test',
        ];
    }

    /**
     * @param array<string, string> $metadata
     *
     * @return array<string, mixed>
     */
    private static function session(string $status, ?string $reference, array $metadata, ?string $amount, ?string $currency): array
    {
        $completed = $status === 'completed';

        return [
            'id' => '6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10',
            'object' => 'payment_session',
            'status' => $status,
            'amount' => $amount ?? '49.00',
            'currency' => $currency ?? 'USD',
            'description' => 'Order #1042',
            'methods' => ['crypto', 'mobile_money'],
            'service_code' => null,
            'reference' => $reference ?? 'order-1042',
            'customer_email' => null,
            'metadata' => $metadata !== [] ? $metadata : ['order_id' => '1042'],
            'return_url' => 'https://shop.example.com/orders/1042/thanks',
            'cancel_url' => 'https://shop.example.com/cart',
            'client_secret' => null,
            'url' => null,
            'payment' => $completed ? ['method' => 'crypto', 'mobile_money_payment' => null, 'crypto_status' => 'paid'] : null,
            'mode' => 'test',
            'created_at' => '2026-12-22T10:05:00+00:00',
            'expires_at' => '2026-12-22T10:20:00+00:00',
            'completed_at' => $completed ? '2026-12-22T10:07:40+00:00' : null,
            'cancelled_at' => $status === 'cancelled' ? '2026-12-22T10:10:00+00:00' : null,
            'expired_at' => $status === 'expired' ? '2026-12-22T10:20:00+00:00' : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function cryptoPayment(string $status, ?string $reference): array
    {
        $received = in_array($status, ['paid', 'paid_over', 'paid_late'], true);

        return [
            'object' => 'crypto_payment',
            'object_version' => 18342,
            'id' => '019b3c2e-7a41-7d10-9c3e-5f2a8b6d1e40',
            'order_id' => $reference ?? 'order-2026-12-20-0001',
            'service_code' => null,
            'link_id' => null,
            'status' => $status,
            'is_final' => in_array($status, ['paid', 'paid_over', 'wrong_amount', 'paid_late', 'expired', 'cancelled'], true),
            'currency' => 'USDT',
            'network' => 'TRON',
            'address' => 'TQx8sV3mKp2nR7wYc4bJ6dF9eH1gL5aZt',
            'amount' => '25.000000',
            'network_fee' => '1.000000',
            'amount_to_pay' => '26.000000',
            'amount_received' => $received ? '26.000000' : '0.000000',
            'fee' => $received ? '1.000000' : '0.000000',
            'network_fee_charged' => $received ? '1.000000' : '0.000000',
            'underpaid_tolerance_percent' => '0.50',
            'expires_at' => '2026-12-20T10:30:00+00:00',
            'created_at' => '2026-12-20T10:00:00+00:00',
            'checkout_url' => 'https://pay.kemypay.com/pay/crypto/019b3c2e-7a41-7d10-9c3e-5f2a8b6d1e40',
        ];
    }

    /**
     * @param array<string, string> $metadata
     *
     * @return array<string, mixed>
     */
    private static function collection(string $status, ?string $reference, array $metadata): array
    {
        $completed = $status === 'completed';

        return [
            'code' => '019a9c41-7e2d-4b8f-a1c3-5d6e7f8a9b0c',
            'reference' => $reference ?? 'order-2026-10-29-0001',
            'service_code' => '019a8f2e-4c1b-7d3a-9e55-2b6f0c1d8a47',
            'status' => $status,
            'currency' => 'XAF',
            'value' => '1000.00',
            'amount' => '1000.00',
            'fee' => '33.00',
            'net_amount' => '967.00',
            'metadata' => $metadata !== [] ? $metadata : ['user_id' => '42'],
            'failure_code' => $completed ? null : 'payment_not_approved',
            'operator_transaction_id' => $completed ? 'MP261029.1001.A12345' : null,
        ];
    }
}
