<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefundRequest extends Model
{
    protected $fillable = [
        'order_id', 'payment_id', 'requested_by', 'reviewed_by', 'amount', 'seller_amount', 'reason',
        'status', 'processing_mode', 'balance_type', 'reference_id', 'provider_reference', 'failure_reason', 'reviewed_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'seller_amount' => 'integer', 'reviewed_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
