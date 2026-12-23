<?php

namespace App\Listeners;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use KemyPay\Laravel\Events\WebhookReceived;
use KemyPay\Laravel\Facades\KemyPay;

/**
 * Marks orders paid from the payment_session.* webhooks. The signature, the 5 minute window and duplicate deliveries
 * are already handled by the package: this class only deals with the order.
 *
 * Keep it fast (KemyPay waits at most 15 seconds for the answer). For slow work (emails, shipping), dispatch a job
 * here, or implement Illuminate\Contracts\Queue\ShouldQueue on this class.
 */
class MarkOrderPaid
{
    /** payment_session.completed: the money is in. Crypto (worldwide) or mobile money. */
    public function completed(WebhookReceived $webhook): void
    {
        if (!$this->sameMode($webhook)) {
            return;
        }
        $session = $webhook->paymentSession();
        if ($session === null || $session->reference === null) {
            return;
        }

        DB::transaction(function () use ($session) {
            /** @var Order|null $order */
            $order = Order::where('reference', $session->reference)->lockForUpdate()->first();
            if ($order === null || $order->isPaid()) {
                return; // unknown order, or already paid: never ship twice
            }

            // Check the amount and currency against YOUR order, never against what the browser said.
            if ($session->currency !== $order->currency || !self::sameAmount($session->amount, (string) $order->amount)) {
                Log::error('KemyPay: amount mismatch, order not marked paid', ['order' => $order->reference]);

                return;
            }

            $order->status = 'paid';
            $order->paid_at = now();
            $order->payment_method = $session->payment?->method;     // "crypto" or "mobile_money"
            $order->crypto_status = $session->payment?->cryptoStatus; // crypto only
            $order->save();

            // Crypto: `paid` / `paid_over` = the full amount arrived. `wrong_amount` (less than asked) and `paid_late`
            // also complete the session: the money is on your balance, decide what you deliver.
            if ($session->payment !== null && !$session->payment->isFullyPaid()) {
                Log::warning('KemyPay: order paid with crypto status ' . $session->payment->cryptoStatus . ', check before shipping', ['order' => $order->reference]);
            }

            Log::info('KemyPay: order paid, ship it', ['order' => $order->reference, 'method' => $order->payment_method]);
            // ShipOrder::dispatch($order)->afterCommit();
        });
    }

    /** payment_session.expired / payment_session.cancelled: free the stock, let the customer start again. */
    public function closed(WebhookReceived $webhook): void
    {
        if (!$this->sameMode($webhook)) {
            return;
        }
        $session = $webhook->paymentSession();
        if ($session === null || $session->reference === null) {
            return;
        }

        Order::where('reference', $session->reference)
            ->where('status', 'pending')
            ->update(['status' => $session->status]); // "expired" or "cancelled"
    }

    /** "9.00" and "9.00000000" are the same amount. Amounts stay strings: no float, no rounding. */
    private static function sameAmount(string $a, string $b): bool
    {
        $normalize = static fn (string $v): string => str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;

        return $normalize(trim($a)) === $normalize(trim($b));
    }

    /**
     * A test event (from a sk_test_ key) must never deliver a real order, and a live event must not reach a test
     * environment: accept only the events of the mode of our own secret key.
     */
    private function sameMode(WebhookReceived $webhook): bool
    {
        return $webhook->isLive() === KemyPay::isLive();
    }
}
