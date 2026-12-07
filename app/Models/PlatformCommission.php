<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformCommission extends Model
{
    protected $fillable = ['scope_type', 'scope_id', 'rate_basis_points', 'effective_from', 'created_by'];

    protected function casts(): array
    {
        return ['rate_basis_points' => 'integer', 'effective_from' => 'datetime'];
    }
}
