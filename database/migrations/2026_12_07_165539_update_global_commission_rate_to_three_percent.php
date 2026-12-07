<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $setting = DB::table('settings')->where('key', 'commission_rate');

            if ($setting->exists()) {
                $setting->update(['value' => '3', 'updated_at' => now()]);
            } else {
                DB::table('settings')->insert([
                    'key' => 'commission_rate',
                    'value' => '3',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('platform_commissions')->insert([
                'scope_type' => 'global',
                'scope_id' => null,
                'rate_basis_points' => 300,
                'effective_from' => now(),
                'created_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $latestGlobalCommission = DB::table('platform_commissions')
                ->where('scope_type', 'global')
                ->whereNull('scope_id')
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first(['id']);

            $commissionId = DB::table('platform_commissions')
                ->where('scope_type', 'global')
                ->whereNull('scope_id')
                ->where('rate_basis_points', 300)
                ->whereNull('created_by')
                ->latest('id')
                ->value('id');

            if ($commissionId === null) {
                return;
            }

            $restorePreviousRate = (int) ($latestGlobalCommission?->id) === (int) $commissionId;
            DB::table('platform_commissions')->where('id', $commissionId)->delete();

            if (! $restorePreviousRate) {
                return;
            }

            $previousRateBasisPoints = DB::table('platform_commissions')
                ->where('scope_type', 'global')
                ->whereNull('scope_id')
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->value('rate_basis_points');
            $previousRate = $previousRateBasisPoints === null
                ? '5'
                : rtrim(rtrim(number_format((int) $previousRateBasisPoints / 100, 2, '.', ''), '0'), '.');

            DB::table('settings')
                ->where('key', 'commission_rate')
                ->where('value', '3')
                ->update(['value' => $previousRate, 'updated_at' => now()]);
        });
    }
};
