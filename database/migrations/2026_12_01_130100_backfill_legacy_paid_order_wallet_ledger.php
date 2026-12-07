<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->join('stores', 'stores.id', '=', 'orders.store_id')
            ->where('payments.status', 'paid')
            ->select([
                'payments.id as payment_id',
                'payments.seller_amount',
                'orders.id as order_id',
                'orders.order_number',
                'orders.status as order_status',
                'stores.owner_id as seller_id',
            ])
            ->orderBy('payments.id')
            ->chunk(100, function ($payments): void {
                foreach ($payments as $payment) {
                    DB::transaction(function () use ($payment): void {
                        $sellerAmount = (int) round((float) $payment->seller_amount);
                        $balanceType = $payment->order_status === 'completed' ? 'available' : 'pending';
                        $reference = 'migration:payment:'.$payment->payment_id;
                        $now = now();

                        DB::table('seller_wallets')->insertOrIgnore([
                            'seller_id' => $payment->seller_id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);

                        if (DB::table('seller_wallet_transactions')->where('reference_id', $reference)->exists()) {
                            return;
                        }

                        DB::table('seller_wallet_transactions')->insert([
                            'seller_id' => $payment->seller_id,
                            'order_id' => $payment->order_id,
                            'transaction_type' => 'earning_migrated',
                            'amount' => $sellerAmount,
                            'balance_type' => $balanceType,
                            'description' => 'Saldo hasil migrasi pembayaran '.$payment->order_number,
                            'reference_id' => $reference,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);

                        DB::table('seller_wallets')->where('seller_id', $payment->seller_id)->update([
                            'pending_balance' => DB::raw('pending_balance + '.($balanceType === 'pending' ? $sellerAmount : 0)),
                            'available_balance' => DB::raw('available_balance + '.($balanceType === 'available' ? $sellerAmount : 0)),
                            'total_earnings' => DB::raw('total_earnings + '.$sellerAmount),
                            'updated_at' => $now,
                        ]);
                    });
                }
            });

        DB::table('payout_requests')->orderBy('id')->chunk(100, function ($payouts): void {
            foreach ($payouts as $payout) {
                DB::transaction(function () use ($payout): void {
                    $now = now();
                    $originalStatus = (string) $payout->status;
                    $reference = $payout->reference_id ?: 'LEGACY-PO-'.$payout->id;
                    $number = (string) $payout->account_number;
                    $snapshot = $payout->account_number_snapshot;
                    if ($snapshot === null && $number !== '') {
                        $snapshot = Crypt::encryptString($number);
                    }
                    $masked = $number === '' ? '' : str_repeat('*', max(0, strlen($number) - 4)).substr($number, -4);
                    $status = in_array($originalStatus, ['approved'], true) ? 'pending' : (in_array($originalStatus, ['paid', 'completed'], true) ? 'processing' : $originalStatus);
                    $reason = in_array($originalStatus, ['paid', 'completed'], true)
                        ? 'Status pembayaran payout lama perlu rekonsiliasi provider.'
                        : $payout->failure_reason;

                    DB::table('payout_requests')->where('id', $payout->id)->update([
                        'reference_id' => $reference,
                        'account_number' => $masked,
                        'account_number_snapshot' => $snapshot,
                        'status' => $status,
                        'failure_reason' => $reason,
                        'updated_at' => $now,
                    ]);

                    if (in_array($status, ['pending', 'processing'], true) && (int) $payout->store_id > 0) {
                        $sellerId = DB::table('stores')->where('id', $payout->store_id)->value('owner_id');
                        if ($sellerId) {
                            DB::table('seller_wallets')->insertOrIgnore([
                                'seller_id' => $sellerId,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                            $wallet = DB::table('seller_wallets')->where('seller_id', $sellerId)->lockForUpdate()->first();
                            $amount = (int) round((float) $payout->amount) + (int) ($payout->fee_amount ?? 0);
                            $available = (int) DB::table('seller_wallet_transactions')->where('seller_id', $sellerId)->where('balance_type', 'available')->sum('amount');
                            $reserveReference = 'payout:'.$payout->id.':reserve';

                            if ($amount <= $available && ! DB::table('seller_wallet_transactions')->where('reference_id', $reserveReference)->exists()) {
                                DB::table('seller_wallet_transactions')->insert([
                                    'seller_id' => $sellerId,
                                    'payout_id' => $payout->id,
                                    'transaction_type' => 'payout_reserved',
                                    'amount' => -$amount,
                                    'balance_type' => 'available',
                                    'description' => 'Saldo ditahan untuk payout lama yang perlu direkonsiliasi',
                                    'reference_id' => $reserveReference,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ]);
                                DB::table('seller_wallets')->where('id', $wallet->id)->update([
                                    'available_balance' => $available - $amount,
                                    'updated_at' => $now,
                                ]);
                            } elseif ($amount > $available) {
                                $status = 'failed';
                                $reason = 'Saldo tidak cukup untuk menahan payout lama; perlu rekonsiliasi admin.';
                                DB::table('payout_requests')->where('id', $payout->id)->update(['status' => $status, 'failure_reason' => $reason, 'updated_at' => $now]);
                            }
                        }
                    }

                    DB::table('payout_logs')->insert([
                        'payout_id' => $payout->id,
                        'from_status' => $originalStatus,
                        'to_status' => $status,
                        'reference_id' => $reference,
                        'event_key' => 'legacy:migration:'.$payout->id,
                        'message' => $reason ?? 'Payout lama dipindahkan ke sistem ledger.',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                });
            }
        });
    }

    public function down(): void
    {
        DB::table('payout_logs')->where('event_key', 'like', 'legacy:migration:%')->orderBy('id')->get()->each(function ($log): void {
            $payout = DB::table('payout_requests')->where('id', $log->payout_id)->first();
            if (! $payout) {
                return;
            }

            $walletTransaction = DB::table('seller_wallet_transactions')->where('reference_id', 'payout:'.$payout->id.':reserve')->first();
            if ($walletTransaction) {
                DB::table('seller_wallets')->where('seller_id', $walletTransaction->seller_id)->update([
                    'available_balance' => DB::raw('available_balance - '.(int) $walletTransaction->amount),
                    'updated_at' => now(),
                ]);
                DB::table('seller_wallet_transactions')->where('id', $walletTransaction->id)->delete();
            }

            $accountNumber = $payout->account_number_snapshot
                ? Crypt::decryptString($payout->account_number_snapshot)
                : $payout->account_number;
            DB::table('payout_requests')->where('id', $payout->id)->update([
                'status' => $log->from_status,
                'account_number' => $accountNumber,
                'reference_id' => null,
                'account_number_snapshot' => null,
                'failure_reason' => null,
                'updated_at' => now(),
            ]);
            DB::table('payout_logs')->where('id', $log->id)->delete();
        });

        DB::table('seller_wallet_transactions')->where('transaction_type', 'earning_migrated')->orderBy('id')->get()->each(function ($transaction): void {
            $balanceColumn = $transaction->balance_type === 'available' ? 'available_balance' : 'pending_balance';
            DB::table('seller_wallets')->where('seller_id', $transaction->seller_id)->update([
                $balanceColumn => DB::raw($balanceColumn.' - '.(int) $transaction->amount),
                'total_earnings' => DB::raw('total_earnings - '.(int) $transaction->amount),
            ]);
            DB::table('seller_wallet_transactions')->where('id', $transaction->id)->delete();
        });
    }
};
