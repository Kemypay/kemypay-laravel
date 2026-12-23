<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use KemyPay\Laravel\Webhooks\SampleEvents;
use KemyPay\Webhook;

/**
 * Sends a signed sample test event to your own webhook route, inside the application (no network call), so you can
 * check your listeners without paying. Real test events come from KemyPay with your sk_test_ key.
 */
final class WebhookTestCommand extends Command
{
    protected $signature = 'kemypay:webhook-test
        {type=payment_session.completed : The event type, for example crypto.payment.paid or mobile_money.collection.completed}
        {--reference= : Your order reference to put in the sample (reference of the session or the mobile money payment, order_id of the crypto payment)}
        {--amount= : Amount of the payment session in the sample, as a decimal string (payment_session.* only, default 49.00)}
        {--currency= : Currency of the payment session in the sample (payment_session.* only, default USD)}
        {--path= : The webhook path, if you declared your own route (default: kemypay.webhook.path)}
        {--list : List the event types this command can send}';

    protected $description = 'Send a signed KemyPay test event to your webhook route, without any network call';

    public function handle(HttpKernel $kernel): int
    {
        if ((bool) $this->option('list')) {
            foreach (SampleEvents::types() as $type) {
                $this->line($type);
            }

            return self::SUCCESS;
        }

        $type = (string) $this->argument('type');
        $reference = $this->stringOption('reference');
        $amount = $this->stringOption('amount');
        $currency = $this->stringOption('currency');
        if ($amount !== null && preg_match('/^\d+(\.\d+)?$/', $amount) !== 1) {
            $this->error('--amount must be a decimal string, for example 9.00 or 5000.');

            return self::INVALID;
        }
        if (($amount !== null || $currency !== null) && !str_starts_with($type, 'payment_session.')) {
            $this->error('--amount and --currency apply to payment_session.* events only.');

            return self::INVALID;
        }
        $event = SampleEvents::make($type, $reference, [], null, $amount, $currency !== null ? strtoupper($currency) : null);
        if ($event === null) {
            $this->error(sprintf('No sample for "%s". Run "php artisan kemypay:webhook-test --list" for the types this command can send.', $type));

            return self::INVALID;
        }

        $secrets = array_merge([config('kemypay.webhook.secret')], (array) config('kemypay.webhook.additional_secrets', []));
        $secret = null;
        foreach ($secrets as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                $secret = trim($candidate);
                break;
            }
        }
        if ($secret === null) {
            $this->error('Set KEMYPAY_WEBHOOK_SECRET in your .env first (Developers → Webhooks of your KemyPay space).');

            return self::FAILURE;
        }

        $path = $this->stringOption('path');
        $path = '/' . ltrim($path ?? (string) config('kemypay.webhook.path', 'kemypay/webhook'), '/');
        $payload = (string) json_encode($event, JSON_UNESCAPED_SLASHES);

        $request = Request::create($path, 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_KEMYPAY_SIGNATURE' => Webhook::generateTestHeader($payload, $secret),
            'HTTP_X_KEMYPAY_EVENT' => $type,
        ], $payload);

        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        $status = $response->getStatusCode();

        $this->line(sprintf('POST %s  %s (%s, mode test)', $path, $type, $event['id']));
        $this->line(sprintf('→ HTTP %d %s', $status, (string) $response->getContent()));

        if ($status >= 200 && $status < 300) {
            $this->info('Delivered: your listeners ran.');

            return self::SUCCESS;
        }
        $this->error(match (true) {
            $status === 401 => 'Refused: the signature did not match. Is the route using the same KEMYPAY_WEBHOOK_SECRET?',
            $status === 404 || $status === 405 => 'No webhook route at this path. Check kemypay.webhook.enabled / path, or pass --path.',
            default => 'Your application did not answer 2xx: KemyPay would deliver this event again later. Check your logs.',
        });

        return self::FAILURE;
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
