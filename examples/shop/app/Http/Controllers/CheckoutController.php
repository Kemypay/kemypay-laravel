<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use KemyPay\Exception\ApiException;
use KemyPay\Laravel\Facades\KemyPay;

/**
 * A one-product shop. The server sets the price and creates the payment session with the SECRET key; the page only
 * gets the session's client_secret and the PUBLISHABLE key (through @kemypayJs).
 */
class CheckoutController
{
    /**
     * What we sell. The PRICE IS SET HERE, ON THE SERVER: the browser picks a currency, never an amount.
     * Amounts are strings, in the unit of the currency. Both currencies offer crypto (worldwide) and mobile money.
     */
    private const PRODUCT = 'Premium T-shirt';
    private const PRICES = ['USD' => '9.00', 'XAF' => '5000'];

    public function show(): View
    {
        return view('checkout', ['product' => self::PRODUCT, 'prices' => self::PRICES]);
    }

    /** Creates the order and its payment session, for the payment screen built with kemypay.js. */
    public function create(Request $request): JsonResponse
    {
        $order = $this->newOrder($request);

        try {
            $session = $this->createSession($order);
        } catch (ApiException $e) {
            return $this->apiError($e);
        }

        // Only the client_secret goes to the browser. Never the secret key.
        return response()->json([
            'order' => $order->reference,
            'client_secret' => $session->clientSecret,
            'thanks_url' => route('orders.thanks', $order),
        ]);
    }

    /** Same order, paid on the KemyPay hosted page instead (nothing to build, 38 languages). */
    public function hosted(Request $request): RedirectResponse
    {
        $order = $this->newOrder($request);

        try {
            $session = $this->createSession($order);
        } catch (ApiException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()->away((string) $session->url);
    }

    public function thanks(Order $order): View
    {
        return view('thanks', ['order' => $this->refresh($order)]);
    }

    /** Polled by the thank-you page. The answer comes from our database (webhook) and the API, never from the browser. */
    public function status(Order $order): JsonResponse
    {
        $order = $this->refresh($order);

        return response()->json(['order' => $order->reference, 'status' => $order->status, 'method' => $order->payment_method]);
    }

    private function newOrder(Request $request): Order
    {
        $data = $request->validate(['currency' => ['required', 'in:' . implode(',', array_keys(self::PRICES))]]);

        return Order::create([
            'reference' => 'order-' . now()->format('YmdHis') . '-' . Str::lower(Str::random(6)),
            'product' => self::PRODUCT,
            'amount' => self::PRICES[$data['currency']],
            'currency' => $data['currency'],
            'status' => 'pending',
        ]);
    }

    private function createSession(Order $order): \KemyPay\Resource\PaymentSession
    {
        $session = KemyPay::paymentSessions()->create([
            'amount' => self::PRICES[$order->currency], // a string, from the server
            'currency' => $order->currency,
            'reference' => $order->reference,           // idempotent: a retry with the same body returns the same session
            'description' => $order->product,
            'return_url' => route('orders.thanks', $order),
            'cancel_url' => route('shop'),
            'metadata' => ['order_id' => (string) $order->id],
            // No `methods`: the customer can pay by crypto AND mobile money. ['crypto'] would offer crypto only.
        ]);

        $order->update(['payment_session_id' => $session->id]);

        return $session;
    }

    /**
     * Safety net next to the webhook: while the order is pending, read the session with the secret key. If the webhook
     * is late (or your endpoint was down), the order is still confirmed, by the API and never by the browser.
     */
    private function refresh(Order $order): Order
    {
        if ($order->status !== 'pending' || $order->payment_session_id === null) {
            return $order;
        }

        try {
            $session = KemyPay::paymentSessions()->retrieve($order->payment_session_id);
        } catch (ApiException $e) {
            Log::warning('KemyPay: could not read the session', ['code' => $e->getErrorCode(), 'request_id' => $e->getRequestId()]);

            return $order;
        }

        if ($session->isCompleted() && $order->status === 'pending') {
            $order->forceFill([
                'status' => 'paid',
                'paid_at' => now(),
                'payment_method' => $session->payment?->method,
                'crypto_status' => $session->payment?->cryptoStatus,
            ])->save();
        } elseif (in_array($session->status, ['expired', 'cancelled'], true)) {
            $order->update(['status' => $session->status]);
        }

        return $order;
    }

    private function apiError(ApiException $e): JsonResponse
    {
        // Every error has a stable code and a request id (quote it to support). Never a key.
        Log::error('KemyPay error', ['code' => $e->getErrorCode(), 'http' => $e->getHttpStatus(), 'request_id' => $e->getRequestId()]);

        return response()->json(['error' => $e->getMessage(), 'code' => $e->getErrorCode()], $e->getHttpStatus() >= 500 || $e->getHttpStatus() === 0 ? 502 : 400);
    }
}
