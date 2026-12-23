# KemyPay for Laravel

**Get paid in crypto by customers anywhere in the world, and by mobile money where that is how they pay. From your
Laravel app: one facade, a webhook route that is already secure, and a Blade directive for kemypay.js.**

`kemypay/kemypay-laravel` is the official Laravel package of [KemyPay](https://kemypay.com). It wraps the official
PHP library [`kemypay/kemypay-php`](https://packagist.org/packages/kemypay/kemypay-php) and adds what a Laravel app
needs:

- **Facade and container binding**: `KemyPay::paymentSessions()->create([...])`, configured from your `.env`.
- **Webhook route, ready**: signature verified (HMAC-SHA256, constant time, 5 minute window), duplicates dropped,
  each event dispatched as a Laravel event you can listen to **by type**.
- **`@kemypayJs`**: kemypay.js and your publishable key in one line. A secret key there throws instead of rendering.
- **`php artisan kemypay:webhook-test`**: a signed test event to your own route, no network, no payment needed.
- Laravel 11 and 12, PHP 8.2+. Auto-discovered.

```php
use KemyPay\Laravel\Facades\KemyPay;

// One payment, crypto (worldwide) and mobile money: send the customer to the hosted page
$session = KemyPay::paymentSessions()->create([
    'amount'    => '49.00',        // always a string
    'currency'  => 'USD',
    'reference' => $order->reference, // idempotent: a retry never creates a second payment
]);

return redirect()->away($session->url);
```

```php
// app/Providers/AppServiceProvider.php
Event::listen('kemypay.payment_session.completed', function (WebhookReceived $webhook) {
    Order::where('reference', $webhook->paymentSession()->reference)->update(['status' => 'paid']);
});
```

> **See it running first:** the [shop example](#the-shop-example) (checkout controller, Blade view with kemypay.js,
> webhook listener that marks the order paid) is covered by the test suite of this package.
>
> **Full documentation:** [docs.kemypay.com](https://docs.kemypay.com).

<p align="center"><img src="docs/screenshots/hosted-page-choice.png" alt="KemyPay hosted page: the customer chooses crypto or mobile money" width="720"></p>
<p align="center"><sub>One payment session, two ways to pay: crypto from anywhere, or mobile money. Hosted by KemyPay, in 38 languages.</sub></p>

---

## Contents

- [What you can collect](#what-you-can-collect)
- [Requirements](#requirements)
- [Install](#install)
- [Quick start](#quick-start)
  - [1. Payment sessions (crypto and mobile money)](#1-payment-sessions-crypto-and-mobile-money)
  - [2. Your own payment page with kemypay.js](#2-your-own-payment-page-with-kemypayjs)
  - [3. Crypto payments](#3-crypto-payments)
  - [4. Mobile money](#4-mobile-money)
- [The shop example](#the-shop-example)
- [Webhooks](#webhooks)
- [Testing your webhook listeners](#testing-your-webhook-listeners)
- [Errors](#errors)
- [Retries and idempotency](#retries-and-idempotency)
- [Configuration](#configuration)
- [Testing your application](#testing-your-application)
- [Test mode](#test-mode)
- [Going live](#going-live)
- [Security](#security)
- [Development](#development)
- [Support](#support)

## What you can collect

You price in **your** currency (USD by default, EUR or another one), and the customer pays the way they already pay.

### Crypto, from customers anywhere in the world

Stablecoins and major coins, on the networks people already use. KemyPay converts your price, gives the exact amount
to send (network fee included), the address and a QR code, watches the network and tells you when the money is in.

| Network | Cryptos |
|---|---|
| Tron | USDT, TRX |
| Ethereum | USDC, ETH, USDT |
| Base | USDC, ETH |
| Arbitrum | USDC, ETH, USDT |
| Optimism | USDC, ETH, USDT |
| BNB Chain | BNB, USDT, USDC |
| Polygon | USDC, POL, USDT |
| Solana | USDC, SOL, USDT |
| TON | TON, USDT |
| Bitcoin, Litecoin, Dogecoin | BTC, LTC, DOGE |

This is the catalog: pairs are opened one by one. The pairs open for your key right now come from
`KemyPay::cryptoAssets()->list()` (and, inside a session, from kemypay.js): never hard-code them. Crypto is offered for amounts worth at
least 1 USD, in any currency with a daily exchange rate. Details:
[Crypto payments](https://docs.kemypay.com/guides/crypto/overview).

### Mobile money, where that is how people pay

The customer types their phone number and approves the payment on their phone. **12 countries, 24 operators**:

| Country | Operators | Currency |
|---|---|---|
| Benin | MTN, Moov | XOF |
| Cameroon | MTN, Orange | XAF |
| Congo - Brazzaville | MTN, Airtel | XAF |
| Congo - Kinshasa | Vodacom M-Pesa, Orange, Airtel | CDF, USD |
| Côte d'Ivoire | MTN, Orange | XOF |
| Gabon | Airtel, Moov | XAF |
| Kenya | M-Pesa (Safaricom) | KES |
| Rwanda | MTN, Airtel | RWF |
| Senegal | Orange, Free | XOF |
| Sierra Leone | Orange | SLE |
| Uganda | MTN, Airtel | UGX |
| Zambia | MTN, Airtel, Zamtel | ZMW |

Operators open, close and change their limits: the live list, with limits and decimals per operator, is in
[Supported countries](https://docs.kemypay.com/supported-countries/mobile-money) and
`GET /v1/mobile-money/countries`.

## Requirements

- PHP 8.2 or newer, Laravel 11 or 12.
- `ext-curl` for the built-in HTTP client, or any PSR-18 client.
- A KemyPay business account. Test mode works right away; live payments need a business verified by our team.

## Install

```bash
composer require kemypay/kemypay-laravel
```

The service provider and the `KemyPay` facade are auto-discovered. Add your keys to `.env` (**Developers → API keys**
and **Developers → Webhooks** of your KemyPay space):

```dotenv
KEMYPAY_SECRET_KEY=sk_test_...        # server only
KEMYPAY_PUBLISHABLE_KEY=pk_test_...   # web pages, through @kemypayJs
KEMYPAY_WEBHOOK_SECRET=...            # signing secret of your webhook endpoint
```

| Key | Where | Used by |
|---|---|---|
| `sk_test_…` / `sk_live_…` | **Your server only** | the facade, the client |
| `pk_test_…` / `pk_live_…` | Web page, mobile app | `@kemypayJs` (kemypay.js) |

Test keys (`sk_test_…`) work from any IP address. With the IP allowlist turned on, your live secret key works only from
the public IP addresses of your servers. To change other settings, publish the config:

```bash
php artisan vendor:publish --tag=kemypay-config
```

## Quick start

```php
use KemyPay\Laravel\Facades\KemyPay;
```

Or inject the client anywhere: `public function __construct(private KemyPay\KemyPayClient $kemypay) {}`.
The key is read only when you first use it, so pages that take no payment never need it.

### 1. Payment sessions (crypto and mobile money)

A payment session fixes the amount, the currency and your reference, then lets the customer pay **in crypto from
anywhere, or by mobile money**, for 15 minutes. By default it offers both; send `methods` to offer only one.

```php
$session = KemyPay::paymentSessions()->create([
    'amount'      => '49.00',                          // a string in the unit of the currency, never a number
    'currency'    => 'USD',
    'reference'   => $order->reference,                // your order id: makes the call idempotent
    'description' => 'Acme Pro, 1 year',               // shown to the customer
    'return_url'  => route('orders.thanks', $order),
    'cancel_url'  => route('cart'),
    'metadata'    => ['order_id' => (string) $order->id], // returned in the API and the webhooks, never shown
    // 'methods'  => ['crypto'],                       // leave out for crypto AND mobile money
]);

return redirect()->away($session->url); // the KemyPay hosted page, in 38 languages (add &lang=fr for one)
```

Read it back with your secret key (never trust the browser alone):

```php
$session = KemyPay::paymentSessions()->retrieve($order->payment_session_id);

if ($session->isCompleted() && $session->payment?->isFullyPaid()) {
    // deliver the order (once)
}

KemyPay::paymentSessions()->cancel($sessionId); // only an open session
```

`payment->method` is `crypto` or `mobile_money`. For crypto, `payment->cryptoStatus` is `paid` or `paid_over` when
the full amount arrived; `wrong_amount` (less than asked) and `paid_late` also complete the session, and
`isFullyPaid()` returns `false` for them: decide yourself what to deliver.

Guide: [Accept a payment](https://docs.kemypay.com/guides/checkout/accept-a-payment).

### 2. Your own payment page with kemypay.js

Send **only** the session's `client_secret` to the page. `@kemypayJs` loads kemypay.js and creates a client with your
publishable key in `window.kemypay`:

```php
// Controller
return view('checkout', ['clientSecret' => $session->clientSecret]);
```

```blade
{{-- resources/views/checkout.blade.php --}}
<head>
    @kemypayJs(['locale' => app()->getLocale()])
</head>
<body>
    <img id="qr" alt="QR code"> <p id="amount"></p> <code id="address"></code>

    <script>
        const clientSecret = @json($clientSecret);

        // Crypto, from anywhere: exact amount, address and QR code
        kemypay.payWithCrypto(clientSecret, { currency: 'USDT', network: 'TRON' }).then((payment) => {
            document.getElementById('qr').src = payment.qr;
            document.getElementById('amount').textContent = `${payment.amount} ${payment.currency}`;
            document.getElementById('address').textContent = payment.address;
            return kemypay.pollSession(clientSecret);           // resolves when paid, expired or cancelled
        });

        // Or mobile money: the customer approves on their phone
        // await kemypay.payWithMobileMoney(clientSecret, { country: 'CMR', operator: 'MTN_CMR', phone: '677000000' });
    </script>
</body>
```

Rendered HTML:

```html
<script src="https://unpkg.com/kemypay@0.1.1/dist/kemypay.min.js"></script>
<script>window.kemypay = KemyPay("pk_test_…", {"locale":"fr"});</script>
```

| Option | Default | |
|---|---|---|
| `locale` | browser language | One of the 38 languages of kemypay.js (`en`, `fr`, `es`, `zh`, `ar`…) |
| `nonce` | none | Your CSP nonce, for example `Vite::cspNonce()` |
| `global` | `kemypay` | Name of the `window` variable |
| `init` | `true` | `false` renders only the script tag: call `KemyPay(…)` yourself |

The script URL and an optional [SRI](https://developer.mozilla.org/docs/Web/Security/Subresource_Integrity) hash come
from `kemypay.js.url` and `kemypay.js.integrity` in the config. For live payments, add your domains to the allowed
domains of the publishable key ([Publishable keys](https://docs.kemypay.com/guides/publishable-keys)); in test mode,
`localhost` always works. Full browser API: [kemypay.js](https://docs.kemypay.com/guides/kemypay-js).

### 3. Crypto payments

Direct crypto payments, without a session: you choose the crypto and the network, you get the address and the exact
amount.

```php
// The pairs open for your key right now: the only source of truth
foreach (KemyPay::cryptoAssets()->list() as $asset) {
    echo $asset->pair(); // "USDT:TRON"
}

$payment = KemyPay::cryptoPayments()->create([
    'amount'             => '25.00',   // in the crypto, as a string: never wei / sun / satoshi
    'currency'           => 'USDT',
    'network'            => 'TRON',
    'order_id'           => $order->reference, // idempotent, used forever
    'expires_in_minutes' => 30,
]);

$payment->address;      // where the customer sends the money
$payment->amountToPay;  // "26.000000" = amount + network fee (paid by the customer)
$payment->memo;         // TON only: ALWAYS show it
$payment->checkoutUrl;  // or send the customer to the hosted page

KemyPay::cryptoPayments()->retrieve($payment->id)->isPaid(); // true for "paid" and "paid_over"
```

Guides: [Create a crypto payment](https://docs.kemypay.com/guides/crypto/create-payment),
[statuses](https://docs.kemypay.com/guides/crypto/statuses).

### 4. Mobile money

```php
// Ask the customer to pay from their phone; the result arrives by webhook
$collection = KemyPay::mobileMoneyCollections()->create([
    'service'      => '019a8f2e-4c1b-7d3a-9e55-2b6f0c1d8a47', // your service code
    'amount'       => '1000',                                  // a string
    'currency'     => 'XAF',
    'phone_number' => '237670000789',                          // with the country code
    'reference'    => $order->reference,                       // the same request again returns the same payment
]);

// A payment page to share (WhatsApp, SMS, email): fixed amount, paid once, valid 24 hours
$link = KemyPay::mobileMoneyPaymentLinks()->create([
    'service'     => '019a8f2e-4c1b-7d3a-9e55-2b6f0c1d8a47',
    'amount'      => '5000',
    'currency'    => 'XAF',
    'description' => 'Order 1042: 2 pairs of shoes',
]);
```

Guides: [Collections](https://docs.kemypay.com/guides/collections),
[Payment links](https://docs.kemypay.com/guides/payment-links).

Every object and method is described in the [kemypay-php README](https://packagist.org/packages/kemypay/kemypay-php):
the facade returns the same services.

## The shop example

[`examples/shop`](examples/shop) is a complete one-product shop, **Acme Shop**, written as a Laravel application:
a checkout controller, a Blade view with `@kemypayJs`, an `Order` model and a webhook listener. Every file runs in the
test suite of this package (`tests/Feature/ExampleShopTest.php`).

**What it does**

1. `CheckoutController` sets the price **on the server** (`9.00 USD`, or `5000 XAF` as a second example), creates the
   order and its payment session with your secret key.
2. `checkout.blade.php` gets only the session's `client_secret` and lets the customer pay with kemypay.js: **crypto
   first** (network, exact amount, address, QR code, live status), or **mobile money** (country, operator, phone
   number, approval on the phone). A second button sends the customer to the KemyPay hosted page instead.
3. `MarkOrderPaid` listens to `kemypay.payment_session.completed`, checks the mode and the amount, and marks the order
   paid **once**. The thank-you page asks the database and the API, never the browser.

**Run it** (in a new Laravel application):

```bash
composer create-project laravel/laravel kemypay-shop && cd kemypay-shop
composer require kemypay/kemypay-laravel
cp -R /path/to/kemypay-laravel/examples/shop/{app,database,resources,routes} .
php artisan migrate
# .env: KEMYPAY_SECRET_KEY=sk_test_…, KEMYPAY_PUBLISHABLE_KEY=pk_test_…, KEMYPAY_WEBHOOK_SECRET=whsec_…
php artisan serve
```

Open [http://localhost:8000](http://localhost:8000), click **Pay now**, then **Show the address**. Step by step, with
test phone numbers and webhooks: [examples/shop/README.md](examples/shop/README.md).

**Your page, built with `@kemypayJs`** (desktop and phone):

<p align="center"><img src="docs/screenshots/example-crypto.png" alt="Acme Shop example: USDT on Tron, exact amount, address and QR code" width="720"></p>
<p align="center"><sub>Crypto: the customer picks a network and a crypto, and gets the exact amount, the address and a QR code. The page follows the payment by itself.</sub></p>

<p align="center"><img src="docs/screenshots/example-crypto-mobile.png" alt="The same crypto step on a phone" width="300"></p>
<p align="center"><sub>The same step on a phone (390 px).</sub></p>

<p align="center"><img src="docs/screenshots/example-mobile-money.png" alt="Acme Shop example: mobile money with country, operator and phone number" width="720"></p>
<p align="center"><sub>Mobile money, here in XAF: country, operator, phone number. The customer approves on their phone.</sub></p>

<p align="center"><img src="docs/screenshots/example-thanks.png" alt="Thank-you page: payment received" width="720"></p>
<p align="center"><sub>The thank-you page: the order is confirmed by the webhook listener (and the API as a safety net), never by the browser.</sub></p>

**Or the KemyPay hosted page** (`redirect()->away($session->url)`), with nothing to build:

<p align="center"><img src="docs/screenshots/hosted-page-crypto.png" alt="Hosted page, crypto step: USDT on Tron, QR code and countdown" width="720"></p>
<p align="center"><sub>Crypto on the hosted page: exact amount, address, QR code, countdown and live status.</sub></p>

<p align="center"><img src="docs/screenshots/hosted-page-mobile-money.png" alt="Hosted page, mobile money step: choose your country" width="720"></p>
<p align="center"><sub>Mobile money on the hosted page: the customer picks their country and operator, then approves on their phone.</sub></p>

<sub>Screenshots taken in test mode. The example screenshots use a local stand-in for the API; the address shown is not a real one.</sub>

## Webhooks

The package registers **`POST /kemypay/webhook`** (route name `kemypay.webhook`), outside the `web` group: no session,
no CSRF token, KemyPay signs the request instead.

1. In **Developers → Webhooks**, add the endpoint `https://your-app.example/kemypay/webhook` and tick the events you
   need: `payment_session.*`, `crypto.payment.*`. For mobile money collections, the `webhook_url` of your service can
   point to the same route: add the `webhook_secret` of the service to `KEMYPAY_WEBHOOK_ADDITIONAL_SECRETS`.
2. Copy the signing secret into `KEMYPAY_WEBHOOK_SECRET`.
3. Listen to the events.

Every delivery whose signature is valid is dispatched twice, with the same `KemyPay\Laravel\Events\WebhookReceived`:

| Laravel event | Use it for |
|---|---|
| `KemyPay\Laravel\Events\WebhookReceived` | Every webhook (logging, auditing) |
| `kemypay.<type>`, e.g. `kemypay.payment_session.completed` | One type. Wildcards work: `kemypay.crypto.payment.*` |

```php
use Illuminate\Support\Facades\Event;
use KemyPay\Laravel\Events\WebhookReceived;

public function boot(): void
{
    // Payment sessions: crypto (worldwide) and mobile money
    Event::listen('kemypay.payment_session.completed', [MarkOrderPaid::class, 'completed']);

    // Direct crypto payments
    Event::listen(['kemypay.crypto.payment.paid', 'kemypay.crypto.payment.paid_over'], function (WebhookReceived $webhook) {
        $payment = $webhook->cryptoPayment();   // ->orderId, ->amountReceived, ->network…
    });

    // Mobile money
    Event::listen('kemypay.mobile_money.collection.completed', function (WebhookReceived $webhook) {
        $collection = $webhook->mobileMoneyCollection(); // ->reference, ->netAmount…
    });
}
```

A wildcard listener gets the event name first: `function (string $name, array $payload) { $webhook = $payload[0]; }`.

`WebhookReceived` gives you:

| | |
|---|---|
| `$webhook->event` | The verified `KemyPay\Resource\Event` (`id`, `type`, `createdAt`, `mode`, `data`) |
| `id()`, `type()` | `evt_…` (the same on every retry), `payment_session.completed`… |
| `isLive()` | `false` for a test event. **Never deliver a real order on a test event** |
| `paymentSession()`, `cryptoPayment()`, `mobileMoneyCollection()` | The typed object, or `null` for another family |
| `objectVersion()` | Crypto: grows with every event of a payment. Ignore an event lower than the last one you processed |

What the route does for you:

- **Signature**: HMAC-SHA256 of `"<timestamp>.<raw body>"`, constant-time comparison, deliveries older (or newer)
  than 5 minutes refused. Wrong or missing signature: `401`. Signed but not a KemyPay event: `400`.
- **Duplicates**: an event already handled (same `id`) is answered `200` without being dispatched again. Atomic, in
  your cache (use a shared store such as Redis when you run several servers).
- **Failures**: if a listener throws, the answer is `500`, the event is not marked as handled, and KemyPay delivers
  it again (immediately, then after 1 min, 5 min, 30 min, 2 h, 8 h and 24 h).
- **Speed**: KemyPay waits at most 10 to 15 seconds. Keep listeners short, or make them `ShouldQueue`
  (`WebhookReceived` is serializable).

Your own route instead? Set `KEMYPAY_WEBHOOK_ROUTE=false` and use the middleware:

```php
Route::post('/payments/kemypay', MyWebhookController::class)->middleware('kemypay.webhook');
// in the controller: $event = $request->attributes->get('kemypay_event'); // KemyPay\Resource\Event
```

Outside a request (replaying a stored delivery): `KemyPay::constructWebhookEvent($rawBody, $signatureHeader)`.

Guides: [Webhooks](https://docs.kemypay.com/guides/webhooks), [Crypto webhooks](https://docs.kemypay.com/guides/crypto/webhooks).

## Testing your webhook listeners

Send a signed **test** event to your own route, inside the application (no network call, no tunnel):

```bash
php artisan kemypay:webhook-test                                  # payment_session.completed
php artisan kemypay:webhook-test crypto.payment.paid --reference=order-1042
php artisan kemypay:webhook-test mobile_money.collection.completed
php artisan kemypay:webhook-test payment_session.completed --reference=order-1042 --amount=9.00 --currency=USD
php artisan kemypay:webhook-test --list                           # every type it can send
```

```
POST /kemypay/webhook  payment_session.completed (evt_test_3f…, mode test)
→ HTTP 200 {"received":true}
Delivered: your listeners ran.
```

The samples come from the documentation and are always `mode: test`. Real test events come from KemyPay when you pay
with your `sk_test_` key.

In your feature tests, sign a body with the helper of kemypay-php:

```php
use KemyPay\Webhook;

$payload = json_encode($event);
$this->call('POST', '/kemypay/webhook', [], [], [], [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_X_KEMYPAY_SIGNATURE' => Webhook::generateTestHeader($payload, config('kemypay.webhook.secret')),
], $payload)->assertOk();
```

## Errors

Every failed call throws a `KemyPay\Exception\ApiException` with a **stable code** (match on it, never on the message):

```php
use KemyPay\Exception\ApiConnectionException;
use KemyPay\Exception\ApiException;
use KemyPay\Exception\InvalidRequestException;

try {
    $session = KemyPay::paymentSessions()->create($params);
} catch (InvalidRequestException $e) {
    return back()->withErrors($e->getFieldErrors()); // VALIDATION_ERROR: field => message
} catch (ApiConnectionException $e) {
    // no answer: send the same request again, with the same reference
} catch (ApiException $e) {
    Log::error('KemyPay', ['code' => $e->getErrorCode(), 'http' => $e->getHttpStatus(), 'request_id' => $e->getRequestId()]);
}
```

| Exception | HTTP | Typical codes | What to do |
|---|---|---|---|
| `AuthenticationException` | 401 | `AUTHENTICATION_REQUIRED`, `AUTHENTICATION_FAILED`, `PUBLISHABLE_KEY_NOT_ALLOWED` | Check the key and its mode (test or live) |
| `PermissionException` | 403 | `IP_NOT_ALLOWED`, `BUSINESS_ACCOUNT_REQUIRED`, `BUSINESS_NOT_VERIFIED`, `FORBIDDEN`, `ACCOUNT_RESTRICTED` | Add your server IP, use your business keys, wait for the review |
| `NotFoundException` | 404 | `RESOURCE_NOT_FOUND` | Check the id and the key mode |
| `IdempotencyException` | 409 | `IDEMPOTENCY_CONFLICT` | Same body to get the first result, or a new reference |
| `InvalidRequestException` | 400, 409, 422 | `VALIDATION_ERROR`, `PAYMENT_SESSION_CLOSED`, `COUNTRY_NOT_SUPPORTED` | Read `getFieldErrors()` / `getDetails()` |
| `RateLimitException` | 429 | `RATE_LIMIT_EXCEEDED` | Wait `getRetryAfter()` seconds |
| `ApiConnectionException` | 0 | `NETWORK_ERROR`, `TIMEOUT` | Retry; for a create, with the same reference |
| `ApiException` | 5xx | `OPERATION_FAILED`, `PRICE_UNAVAILABLE`, `INTERNAL_ERROR`, `API_ERROR` | Try again later |

Every exception gives `getErrorCode()`, `getMessage()`, `getDetails()`, `getHttpStatus()` and `getRequestId()` (quote
it when you write to [hi@kemypay.com](mailto:hi@kemypay.com)). No key ever appears in a message. Wrong arguments
(a float amount, a missing key, a publishable key used as the secret key) throw
`KemyPay\Exception\InvalidArgumentException` before any call.

All codes: [Errors](https://docs.kemypay.com/guides/errors).

## Retries and idempotency

- **Reads (GET) are retried for you** after a network error, a timeout, a 5xx answer or a 429, up to
  `KEMYPAY_MAX_RETRIES` times (default 2), waiting 0.5 s, 1 s, 2 s… capped by `KEMYPAY_MAX_RETRY_DELAY` (default 8 s).
- **Writes (POST) are never retried automatically**, so nothing is sent twice behind your back. They are safe to retry
  yourself: `reference` (payment sessions, mobile money) and `order_id` (crypto) make creation idempotent; the same
  request again returns the same object (`$session->lastResponse()->isReplay()` is `true`).

## Configuration

`config/kemypay.php` (publish it with `php artisan vendor:publish --tag=kemypay-config`):

| Key | Env | Default |
|---|---|---|
| `secret_key` | `KEMYPAY_SECRET_KEY` | — |
| `publishable_key` | `KEMYPAY_PUBLISHABLE_KEY` | — |
| `api_base` | `KEMYPAY_API_BASE` | `https://api.kemypay.com/v1` |
| `timeout` / `connect_timeout` | `KEMYPAY_TIMEOUT` / `KEMYPAY_CONNECT_TIMEOUT` | `30` / `10` seconds |
| `max_retries` / `max_retry_delay` | `KEMYPAY_MAX_RETRIES` / `KEMYPAY_MAX_RETRY_DELAY` | `2` / `8` seconds |
| `webhook.secret` | `KEMYPAY_WEBHOOK_SECRET` | — |
| `webhook.additional_secrets` | `KEMYPAY_WEBHOOK_ADDITIONAL_SECRETS` (comma separated) | none. A mobile money service secret, or the old secret during a rotation |
| `webhook.tolerance` | `KEMYPAY_WEBHOOK_TOLERANCE` | `300` seconds |
| `webhook.enabled` / `webhook.path` | `KEMYPAY_WEBHOOK_ROUTE` / `KEMYPAY_WEBHOOK_PATH` | `true` / `kemypay/webhook` |
| `webhook.middleware` | — | `[]` (extra middleware for the route) |
| `webhook.deduplicate` / `cache_store` / `deduplicate_ttl` | `KEMYPAY_WEBHOOK_DEDUPLICATE` / `KEMYPAY_WEBHOOK_CACHE_STORE` / `KEMYPAY_WEBHOOK_DEDUPLICATE_TTL` | `true` / default store / `172800` seconds |
| `js.url` / `js.integrity` | `KEMYPAY_JS_URL` / `KEMYPAY_JS_INTEGRITY` | kemypay.js 0.1.1 on unpkg / none |

Your own PSR-18 HTTP client (Guzzle with a proxy, Symfony HttpClient…):

```php
$this->app->bind(KemyPay\Laravel\KemyPayServiceProvider::HTTP_CLIENT, fn () => new GuzzleHttp\Client(['timeout' => 30]));
```

## Testing your application

Bind a fake PSR-18 client in your tests: no call reaches KemyPay.

```php
use KemyPay\Laravel\KemyPayServiceProvider;

$this->app->instance(KemyPayServiceProvider::HTTP_CLIENT, $fakeClient); // any Psr\Http\Client\ClientInterface
```

Or swap the whole client: `$this->app->instance(KemyPay\KemyPayClient::class, $client);`.

## Test mode

Use your `sk_test_` key (and `pk_test_` in the page): payments, sessions and webhooks behave like live, **without real
money**, and the hosted page shows a "Test mode" banner.

- **Crypto** test payments run on public test networks (Tron Nile, Base Sepolia…) with free test coins: real delays,
  real events.
- **Mobile money** is simulated: the last 3 digits of the phone number choose the result (`789` paid, `049`
  insufficient balance, `129` pending about 60 seconds then paid…). See [Test mode](https://docs.kemypay.com/test-mode).
- **Webhooks without paying**: `POST /v1/webhooks/{code}/test-event` with `{"event": "payment_session.completed"}`
  sends a signed test event to your endpoint.

## Going live

1. Your business is verified by our team; live crypto is opened for your account on request
   ([hi@kemypay.com](mailto:hi@kemypay.com)).
2. Live keys: `sk_live_…` on your server (turn on the IP allowlist with your servers' IP addresses), `pk_live_…` in
   your page.
3. Your `https://` domains in the allowed domains of the live publishable key (if you use kemypay.js).
4. A live webhook endpoint (`payment_session.*`, and `crypto.payment.*` or `mobile_money.collection.*` if you use them)
   and its `whsec_…` in `KEMYPAY_WEBHOOK_SECRET`. Ignore events of the other mode before delivering.
5. Orders fulfilled from the webhook, once per event `id`, never from a redirect alone.

Full checklist: [Go live](https://docs.kemypay.com/guides/checkout/go-live).

## Security

- **The secret key stays on your server.** The client refuses a publishable key (`pk_…`); `@kemypayJs` and
  `KemyPay::publishableKey()` refuse a secret key (`sk_…`), so it can never reach a page by mistake. If a secret key
  was ever published, revoke it in **Developers → API keys**.
- **Webhooks**: verified on the raw body before any listener runs; replayed deliveries older than 5 minutes refused.
- **Amounts are strings** from end to end: no float, no lost decimal.
- **Never trust the browser** to confirm a payment: use the webhook, and read the session with your secret key as a
  safety net.
- **Check `isLive()`** before delivering: a test event must never ship a real order.

Found a vulnerability? Write to [hi@kemypay.com](mailto:hi@kemypay.com).

## Development

```bash
composer install
composer test   # PHPUnit + Orchestra Testbench, a fake HTTP client, no network call, no real key
```

## Support

- Documentation: [docs.kemypay.com](https://docs.kemypay.com)
- Email: [hi@kemypay.com](mailto:hi@kemypay.com) (quote the request id of the error)

## License

MIT © Kemite Group, LLC. See [LICENSE](LICENSE).
