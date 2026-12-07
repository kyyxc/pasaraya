<?php

namespace Database\Seeders;

use App\Models\PayoutRequest;
use App\Models\SellerBankAccount;
use App\Models\User;
use App\Services\SellerPayoutService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

class SellerPayoutSeeder extends Seeder
{
    public function run(SellerPayoutService $payouts): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Demo seeders must not be run in production.');
        }

        DB::transaction(function () use ($payouts): void {
            $seller = User::query()->where('email', 'seller@pasaraya.local')->firstOrFail();
            $store = $seller->store()->firstOrFail();
            $account = SellerBankAccount::query()->firstOrCreate(
                [
                    'seller_id' => $seller->id,
                    'bank_name' => 'Bank Demo Pasaraya (Fiktif)',
                ],
                [
                    'account_number' => '0000000000000000',
                    'account_holder_name' => trim($seller->first_name.' '.$seller->last_name),
                    'verification_status' => 'verified',
                    'is_primary' => false,
                    'verified_at' => now()->subDays(7),
                ],
            );

            if ($account->verification_status !== 'verified') {
                throw new LogicException('The demo payout account must be verified before seeding its payout.');
            }

            $referenceId = 'PO-DEMO-SEED-001';
            $existingPayout = PayoutRequest::query()->where('reference_id', $referenceId)->first();

            if ($existingPayout) {
                if ((int) $existingPayout->store_id !== (int) $store->id || (int) $existingPayout->bank_account_id !== (int) $account->id) {
                    throw new LogicException('The seeded payout reference is already used by another account.');
                }

                return;
            }

            $payouts->request($seller, $account->id, 10000, $referenceId);
        });
    }
}
