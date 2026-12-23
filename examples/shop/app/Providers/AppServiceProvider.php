<?php

namespace App\Providers;

use App\Listeners\MarkOrderPaid;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Every verified KemyPay webhook is dispatched as `kemypay.<type>`, with a KemyPay\Laravel\Events\WebhookReceived.
        // Listen only to the types you need:
        Event::listen('kemypay.payment_session.completed', [MarkOrderPaid::class, 'completed']);
        Event::listen(['kemypay.payment_session.expired', 'kemypay.payment_session.cancelled'], [MarkOrderPaid::class, 'closed']);

        // Direct crypto payments (without a session) would be:
        // Event::listen('kemypay.crypto.payment.paid', ...);  and mobile money: 'kemypay.mobile_money.collection.completed'
    }
}
