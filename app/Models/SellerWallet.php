<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SellerWallet extends Model
{
    protected $fillable = ['seller_id', 'pending_balance', 'available_balance', 'total_earnings', 'total_withdrawn'];

    protected function casts(): array
    {
        return ['pending_balance' => 'integer', 'available_balance' => 'integer', 'total_earnings' => 'integer', 'total_withdrawn' => 'integer'];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(SellerWalletTransaction::class, 'seller_id', 'seller_id');
    }
}
