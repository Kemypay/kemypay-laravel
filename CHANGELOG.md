# Changelog

## 0.1.0 (unreleased)

First version.

- Service provider (auto-discovered), publishable `config/kemypay.php`, keys from the environment.
- `KemyPay` facade and `KemyPay\KemyPayClient` in the container: payment sessions, crypto assets and payments, mobile
  money collections and payment links (through `kemypay/kemypay-php` ^0.1).
- Webhook route `POST /kemypay/webhook` with the `kemypay.webhook` middleware: HMAC-SHA256 signature, 5 minute window,
  additional secrets, deduplication by event id, `WebhookReceived` and `kemypay.<type>` Laravel events.
- `@kemypayJs` Blade directive (kemypay.js + publishable key, secret keys refused).
- `php artisan kemypay:webhook-test`.
- Laravel 11 and 12, PHP 8.2+.
