<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    public static function value(string $key, ?string $default = null): ?string
    {
        return static::query()->where('key', $key)->value('value') ?? $default;
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<string, string>
     */
    public static function values(array $keys = []): array
    {
        $query = static::query();

        if ($keys !== []) {
            $query->whereIn('key', $keys);
        }

        return $query->pluck('value', 'key')->all();
    }
}
