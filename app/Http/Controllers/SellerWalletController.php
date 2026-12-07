<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PayoutRequest;
use App\Models\SellerBankAccount;
use App\Models\SellerWallet;
use App\Models\SellerWalletTransaction;
use App\Services\DemoPayoutTransferProvider;
use App\Services\PayoutTransferProvider;
use App\Services\SellerPayoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SellerWalletController extends Controller
{
    public function index(Request $request, PayoutTransferProvider $payoutProvider): Response
    {
        $request->validate([
            'type' => ['nullable', 'in:earning_pending,earning_migrated,order_released,payout_reserved,payout_return,payout_completed,payout_fee'],
            'payout_status' => ['nullable', 'in:pending,processing,completed,failed,rejected,cancelled'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);
        $seller = $request->user();
        $wallet = SellerWallet::query()->firstOrCreate(['seller_id' => $seller->id]);
        $storeId = $seller->store()->value('id');
        $ledger = SellerWalletTransaction::query()->where('seller_id', $seller->id);
        $ledgerByBalance = (clone $ledger)->selectRaw('balance_type, SUM(amount) as total')->groupBy('balance_type')->pluck('total', 'balance_type');
        $transactions = SellerWalletTransaction::query()->where('seller_id', $seller->id)
            ->when($request->filled('type'), fn ($query) => $query->where('transaction_type', $request->string('type')->toString()))
            ->when($request->filled('start_date'), fn ($query) => $query->whereDate('created_at', '>=', $request->date('start_date')))
            ->when($request->filled('end_date'), fn ($query) => $query->whereDate('created_at', '<=', $request->date('end_date')))
            ->with(['order:id,order_number', 'payout:id,reference_id,status'])
            ->latest()->paginate(20)->withQueryString();

        return Inertia::render('Seller/SellerWallet', [
            'balances' => [
                'pending' => (int) ($ledgerByBalance['pending'] ?? 0),
                'available' => (int) ($ledgerByBalance['available'] ?? 0),
                'earnings' => (int) (clone $ledger)->whereIn('transaction_type', ['earning_pending', 'earning_migrated', 'refund_completed'])->sum('amount'),
                'withdrawn' => (int) ($ledgerByBalance['withdrawn'] ?? 0),
            ],
            'transactions' => $transactions->through(fn (SellerWalletTransaction $transaction) => [
                'id' => $transaction->id,
                'type' => $transaction->transaction_type,
                'amount' => (int) $transaction->amount,
                'balance_type' => $transaction->balance_type,
                'description' => $transaction->description,
                'reference_id' => $transaction->reference_id,
                'order_number' => $transaction->order?->order_number,
                'created_at' => $transaction->created_at?->toISOString(),
            ]),
            'payouts' => PayoutRequest::query()->where('store_id', $storeId)
                ->when($request->filled('payout_status'), fn ($query) => $query->where('status', $request->string('payout_status')->toString()))
                ->latest()->get()->map(fn (PayoutRequest $payout) => [
                    'id' => $payout->id,
                    'amount' => (int) $payout->amount,
                    'fee' => (int) $payout->fee_amount,
                    'status' => $payout->status,
                    'reference_id' => $payout->reference_id,
                    'is_simulated' => str_starts_with($payout->provider_reference ?? '', 'DEMO-'),
                    'created_at' => $payout->created_at?->toISOString(),
                ])->all(),
            'payoutDemoMode' => $payoutProvider instanceof DemoPayoutTransferProvider && $payoutProvider->isConfigured(),
            'bankAccounts' => SellerBankAccount::query()->where('seller_id', $seller->id)->orderByDesc('is_primary')->get()->map(fn (SellerBankAccount $account) => [
                'id' => $account->id,
                'bank_name' => $account->bank_name,
                'account_holder_name' => $account->account_holder_name,
                'masked_account_number' => $this->mask($account->account_number),
                'verification_status' => $account->verification_status,
                'is_primary' => $account->is_primary,
            ])->all(),
            'commissionDetails' => $storeId ? OrderItem::query()->whereHas('order', fn ($query) => $query->where('store_id', $storeId)->whereHas('payment', fn ($payment) => $payment->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED])))
                ->with('order:id,order_number')
                ->latest('order_id')->limit(50)->get()->map(fn (OrderItem $item) => [
                    'id' => $item->id,
                    'order_number' => $item->order?->order_number,
                    'product_name' => $item->product_name,
                    'base' => (int) $item->commission_base_amount,
                    'rate' => number_format((int) $item->commission_rate_basis_points / 100, 2, '.', ''),
                    'fee' => (int) $item->platform_fee_amount,
                    'net' => (int) $item->seller_amount,
                ])->all() : [],
            'filters' => $request->only(['type', 'start_date', 'end_date', 'payout_status']),
            'errors' => session('errors')?->getBag('default')->getMessages() ?? [],
        ]);
    }

    public function requestPayout(Request $request, SellerPayoutService $payouts): RedirectResponse
    {
        $validated = $request->validate([
            'bank_account_id' => ['required', 'integer', 'exists:seller_bank_accounts,id'],
            'amount' => ['required', 'integer', 'min:'.SellerPayoutService::MINIMUM_RUPIAH],
        ]);
        $payouts->request($request->user(), (int) $validated['bank_account_id'], (int) $validated['amount']);

        return back()->with('success', 'Pengajuan payout berhasil dibuat; saldo tersedia telah ditahan.');
    }

    public function cancelPayout(Request $request, PayoutRequest $payout, SellerPayoutService $payouts): RedirectResponse
    {
        $payouts->cancelBySeller($payout, $request->user());

        return back()->with('success', 'Payout dibatalkan dan saldo dikembalikan.');
    }

    private function mask(string $number): string
    {
        return str_repeat('*', max(0, strlen($number) - 4)).substr($number, -4);
    }
}
