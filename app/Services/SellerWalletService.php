<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\SellerWallet;
use App\Models\SellerWalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SellerWalletService
{
    public function creditPending(Order $order): void
    {
        $sellerId = (int) $order->store()->value('owner_id');
        $amount = $this->orderEarnings($order);

        if ($sellerId < 1 || $amount < 0) {
            throw new \LogicException('Order wallet snapshot is invalid.');
        }

        $wallet = SellerWallet::query()->firstOrCreate(['seller_id' => $sellerId]);
        $wallet = SellerWallet::query()->lockForUpdate()->findOrFail($wallet->id);
        $reference = 'order:'.$order->id.':pending-credit';

        if (SellerWalletTransaction::query()->where('reference_id', $reference)->exists()) {
            return;
        }

        $pendingBalance = (int) SellerWalletTransaction::query()->where('seller_id', $sellerId)->where('balance_type', 'pending')->sum('amount');
        $totalEarnings = (int) SellerWalletTransaction::query()->whereIn('transaction_type', ['earning_pending', 'earning_migrated', 'refund_completed'])->where('seller_id', $sellerId)->sum('amount');
        $wallet->pending_balance = $pendingBalance + $amount;
        $wallet->total_earnings = $totalEarnings + $amount;
        $wallet->save();
        SellerWalletTransaction::query()->create([
            'seller_id' => $sellerId,
            'order_id' => $order->id,
            'transaction_type' => 'earning_pending',
            'amount' => $amount,
            'balance_type' => 'pending',
            'description' => 'Pendapatan bersih pesanan '.$order->order_number,
            'reference_id' => $reference,
        ]);
    }

    public function releaseCompletedOrder(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $order = Order::query()->lockForUpdate()->with('payment')->findOrFail($order->id);
            if ($order->status !== Order::STATUS_COMPLETED || ! in_array($order->payment?->status, [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED], true)) {
                throw ValidationException::withMessages(['status' => 'Saldo hanya tersedia untuk pesanan selesai dan sudah dibayar.']);
            }

            $sellerId = (int) $order->store()->value('owner_id');
            $wallet = SellerWallet::query()->where('seller_id', $sellerId)->lockForUpdate()->firstOrFail();
            $amount = $this->orderEarnings($order);
            $pendingReference = 'order:'.$order->id.':release-pending';
            $availableReference = 'order:'.$order->id.':release-available';

            if (SellerWalletTransaction::query()->where('reference_id', $availableReference)->exists()) {
                return;
            }

            $pendingBalance = (int) SellerWalletTransaction::query()->where('seller_id', $sellerId)->where('balance_type', 'pending')->sum('amount');
            $availableBalance = (int) SellerWalletTransaction::query()->where('seller_id', $sellerId)->where('balance_type', 'available')->sum('amount');
            if ($pendingBalance < $amount) {
                throw new \LogicException('Pending wallet balance is inconsistent with order earnings.');
            }

            $wallet->pending_balance = $pendingBalance - $amount;
            $wallet->available_balance = $availableBalance + $amount;
            $wallet->save();

            SellerWalletTransaction::query()->create([
                'seller_id' => $sellerId,
                'order_id' => $order->id,
                'transaction_type' => 'order_released',
                'amount' => -$amount,
                'balance_type' => 'pending',
                'description' => 'Pemindahan pendapatan pesanan ke saldo tersedia',
                'reference_id' => $pendingReference,
            ]);
            SellerWalletTransaction::query()->create([
                'seller_id' => $sellerId,
                'order_id' => $order->id,
                'transaction_type' => 'order_released',
                'amount' => $amount,
                'balance_type' => 'available',
                'description' => 'Pendapatan pesanan tersedia untuk payout',
                'reference_id' => $availableReference,
            ]);
        });
    }

    private function orderEarnings(Order $order): int
    {
        $snapshot = (int) $order->items()->sum('seller_amount');
        if ($snapshot === 0) {
            $snapshot = (int) round((float) $order->payment?->seller_amount);
        }

        $refunds = (int) $order->refundRequests()->whereIn('status', ['processing', 'completed'])->sum('seller_amount');

        return max(0, $snapshot - $refunds);
    }
}
