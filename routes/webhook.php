<?php

use Illuminate\Support\Facades\Route;
use KemyPay\Laravel\Http\Controllers\WebhookController;
use KemyPay\Laravel\Http\Middleware\VerifyWebhookSignature;

// Outside the "web" group on purpose: no session, no CSRF token (KemyPay signs the request instead).
Route::post((string) config('kemypay.webhook.path', 'kemypay/webhook'), WebhookController::class)
    ->middleware(array_merge((array) config('kemypay.webhook.middleware', []), [VerifyWebhookSignature::class]))
    ->name('kemypay.webhook');
