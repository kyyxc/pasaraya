<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayoutRequest extends Model
{
    protected $hidden = ['account_number_snapshot'];

    protected $fillable = ['store_id', 'bank_account_id', 'amount', 'status', 'account_name', 'bank_name', 'account_number', 'account_number_snapshot', 'fee_amount', 'reference_id', 'provider_reference', 'failure_reason', 'transferred_at', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'fee_amount' => 'integer', 'account_number_snapshot' => 'encrypted', 'reviewed_at' => 'datetime', 'transferred_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(SellerBankAccount::class, 'bank_account_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(PayoutLog::class, 'payout_id');
    }
}
