# Example: a Laravel shop paid in crypto and mobile money

A one-product shop that shows the full KemyPay integration in Laravel, with `kemypay/kemypay-laravel`:

1. **Checkout controller**: the server sets the price, creates the order and a payment session with your secret key.
2. **Blade view with kemypay.js**: `@kemypayJs` loads kemypay.js with your publishable key. The customer pays **in
   crypto from anywhere** (network, exact amount, address, QR code) **or by mobile money** (approval on the phone).
   Or one click sends them to the KemyPay hosted page.
3. **Webhook listener**: `payment_session.completed` marks the order paid, once, after checking the amount and the
   mode. The thank-you page also reads the session with the API, in case the webhook is late.

<p align="center"><img src="../../docs/screenshots/example-crypto.png" alt="Acme Shop: crypto payment with exact amount, address and QR code" width="720"></p>
<p align="center"><sub>Crypto first: the customer picks a network and a crypto, and gets the exact amount, the address and a QR code.</sub></p>

<p align="center"><img src="../../docs/screenshots/example-mobile-money.png" alt="Acme Shop: mobile money with country, operator and phone number" width="720"></p>
<p align="center"><sub>Mobile money (here in XAF): country, operator, phone number, approval on the phone.</sub></p>

This folder holds only the application code (no Laravel skeleton). Every file is exercised by the test suite of the
package (`tests/Feature/ExampleShopTest.php`), with a fake API.

```
examples/shop
├── app/Http/Controllers/CheckoutController.php   create the order + the payment session, thank-you page, safety net
├── app/Listeners/MarkOrderPaid.php               payment_session.completed / expired / cancelled
├── app/Models/Order.php
├── app/Providers/AppServiceProvider.php          Event::listen('kemypay.payment_session.completed', …)
├── database/migrations/…_create_orders_table.php
├── resources/views/checkout.blade.php            @kemypayJs, crypto first, then mobile money
├── resources/views/layouts/shop.blade.php        page layout and styles (plain CSS)
├── resources/views/thanks.blade.php
├── routes/web.php
└── .env.example
```

## Run it

You need PHP 8.2+, Composer, and a KemyPay account (test mode works right away).

```bash
composer create-project laravel/laravel kemypay-shop
cd kemypay-shop
composer require kemypay/kemypay-laravel

# Copy the example into the new application (it replaces routes/web.php and AppServiceProvider.php)
cp -R /path/to/kemypay-laravel/examples/shop/{app,database,resources,routes} .

php artisan migrate
```

Add your **test** keys to `.env` (see [`.env.example`](.env.example)):

```dotenv
KEMYPAY_SECRET_KEY=sk_test_...
KEMYPAY_PUBLISHABLE_KEY=pk_test_...
KEMYPAY_WEBHOOK_SECRET=...
```

Then:

```bash
php artisan serve
```

Open http://localhost:8000. In test mode, `localhost` is always allowed for the publishable key.

### Webhooks on your machine

KemyPay must reach `POST /kemypay/webhook` from the internet. Expose your local server with any tunnel, then in
**Developers → Webhooks** add the endpoint `https://<your tunnel>/kemypay/webhook`, tick the `payment_session.*`
events and copy the signing secret into `KEMYPAY_WEBHOOK_SECRET`.

Without a tunnel, check your listener with a signed test event sent inside the application:

```bash
php artisan kemypay:webhook-test payment_session.completed --reference=order-20261223101500-ab12cd --amount=9.00 --currency=USD
```

Use the reference of an order created on the page, with its amount and currency: the listener checks both against
the order and refuses a mismatch. The command prints what your application answered.

### Test payments

- **Crypto**: pick a network, send test coins from a test-network wallet (Tron Nile, Base Sepolia…) to the address
  shown. The page follows the payment by itself, then opens the thank-you page.
- **Mobile money** (choose `XAF`): the last 3 digits of the phone number choose the result, for example `789` paid,
  `049` insufficient balance. See [Test mode](https://docs.kemypay.com/test-mode).

## What to look at

- `CheckoutController::createSession()`: the amount is a **string set by the server**, `reference` is your order
  reference (a retry returns the same session), no `methods` = crypto **and** mobile money.
- `checkout.blade.php`: only the `client_secret` reaches the browser, never the secret key. A secret key in
  `KEMYPAY_PUBLISHABLE_KEY` makes `@kemypayJs` throw instead of rendering.
- `MarkOrderPaid`: the signature, the 5 minute window and duplicate deliveries are handled by the package. The
  listener ignores events of the other mode (a test event never ships a real order), checks the amount against the
  order, and locks the row so an order is never shipped twice.
- `CheckoutController::refresh()`: the thank-you page trusts only the database and the API, never the browser.

Questions: [hi@kemypay.com](mailto:hi@kemypay.com) · Docs: [docs.kemypay.com](https://docs.kemypay.com)
