<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutLog extends Model
{
    protected $fillable = ['payout_id', 'actor_id', 'from_status', 'to_status', 'reference_id', 'event_key', 'message', 'metadata'];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(PayoutRequest::class, 'payout_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
