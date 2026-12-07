<?php

namespace App\Services;

use App\Models\PlatformCommission;
use App\Models\Product;
use App\Models\Setting;

class PlatformCommissionService
{
    public function rateFor(Product $product): int
    {
        $specific = PlatformCommission::query()
            ->where('effective_from', '<=', now())
            ->where(function ($query) use ($product): void {
                $query->where(function ($scope) use ($product): void {
                    $scope->where('scope_type', 'category')->where('scope_id', $product->category_id);
                })->orWhere(function ($scope) use ($product): void {
                    $scope->where('scope_type', 'seller')->where('scope_id', $product->store?->owner_id);
                });
            })
            ->orderByRaw("CASE scope_type WHEN 'category' THEN 0 ELSE 1 END")
            ->latest('effective_from')
            ->orderByDesc('id')
            ->value('rate_basis_points');

        if ($specific !== null) {
            return (int) $specific;
        }

        $global = PlatformCommission::query()->where('scope_type', 'global')->whereNull('scope_id')
            ->where('effective_from', '<=', now())->latest('effective_from')->orderByDesc('id')->value('rate_basis_points');

        return $global !== null ? min(10000, max(0, (int) $global)) : min(10000, max(0, (int) round((float) Setting::value('commission_rate', '3') * 100)));
    }

    public function snapshotGlobalRate(float $percent, ?int $adminId): PlatformCommission
    {
        return PlatformCommission::query()->create([
            'scope_type' => 'global',
            'scope_id' => null,
            'rate_basis_points' => (int) round($percent * 100),
            'effective_from' => now(),
            'created_by' => $adminId,
        ]);
    }
}
