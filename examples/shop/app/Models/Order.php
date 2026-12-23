<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int         $id
 * @property string      $reference
 * @property string      $product
 * @property string      $amount
 * @property string      $currency
 * @property string      $status
 * @property string|null $payment_session_id
 * @property string|null $payment_method
 * @property string|null $crypto_status
 * @property \Illuminate\Support\Carbon|null $paid_at
 */
class Order extends Model
{
    protected $fillable = ['reference', 'product', 'amount', 'currency', 'status', 'payment_session_id'];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }
}
