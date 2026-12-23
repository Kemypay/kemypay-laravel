<?php

use App\Http\Controllers\CheckoutController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CheckoutController::class, 'show'])->name('shop');
Route::post('/checkout', [CheckoutController::class, 'create'])->name('checkout');            // JSON, for kemypay.js
Route::post('/checkout/hosted', [CheckoutController::class, 'hosted'])->name('checkout.hosted'); // redirect to the hosted page
Route::get('/orders/{order}', [CheckoutController::class, 'thanks'])->name('orders.thanks');
Route::get('/orders/{order}/status', [CheckoutController::class, 'status'])->name('orders.status');

// The webhook route comes with the package: POST /kemypay/webhook (no CSRF token, signature verified).
