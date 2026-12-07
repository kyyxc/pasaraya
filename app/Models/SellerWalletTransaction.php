<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SellerWalletTransaction extends Model
{
    protected $fillable = ['seller_id', 'order_id', 'payout_id', 'transaction_type', 'amount', 'balance_type', 'description', 'reference_id'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(PayoutRequest::class, 'payout_id');
    }
}
