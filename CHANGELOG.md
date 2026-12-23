# Changelog

## 0.1.1 — 2026-12-23

Documentation only, no code change in the package.

- README: what you can collect (crypto networks and cryptos first, then mobile money countries and operators), a
  section on the shop example with real screenshots, "Test mode" and "Going live" sections.
- Screenshots in `docs/screenshots/` (excluded from the Composer package): the example shop (crypto, mobile money,
  phone, thank-you page) and the KemyPay hosted page (choice, crypto, mobile money).
- Shop example: a cleaner page (shared layout `layouts/shop.blade.php`, product on the left, checkout on the right,
  stacked on phones), network fee shown next to each crypto, crypto amounts without useless zeros.
- Test secret keys (`sk_test_…`) work from any IP address; the IP allowlist applies to live keys.

## 0.1.0 — 2026-12-23
First version.

- Service provider (auto-discovered), publishable `config/kemypay.php`, keys from the environment.
- `KemyPay` facade and `KemyPay\KemyPayClient` in the container: payment sessions, crypto assets and payments, mobile
  money collections and payment links (through `kemypay/kemypay-php` ^0.1).
- Webhook route `POST /kemypay/webhook` with the `kemypay.webhook` middleware: HMAC-SHA256 signature, 5 minute window,
  additional secrets, deduplication by event id, `WebhookReceived` and `kemypay.<type>` Laravel events.
- `@kemypayJs` Blade directive (kemypay.js + publishable key, secret keys refused).
- `php artisan kemypay:webhook-test`.
- Laravel 11 and 12, PHP 8.2+.
