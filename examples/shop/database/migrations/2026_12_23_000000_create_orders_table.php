<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();          // sent to KemyPay as `reference`: one session per order
            $table->string('product');
            $table->decimal('amount', 20, 8);               // stored as a decimal, always handled as a string
            $table->string('currency', 10);
            $table->string('status')->default('pending');   // pending → paid | expired | cancelled
            $table->string('payment_session_id')->nullable()->index();
            $table->string('payment_method')->nullable();   // crypto | mobile_money
            $table->string('crypto_status')->nullable();    // paid, paid_over, wrong_amount, paid_late
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
