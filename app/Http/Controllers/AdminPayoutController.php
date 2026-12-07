<?php

namespace App\Http\Controllers;

use App\Models\PayoutRequest;
use App\Models\SellerBankAccount;
use App\Services\DemoPayoutTransferProvider;
use App\Services\PayoutTransferProvider;
use App\Services\SellerPayoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminPayoutController extends Controller
{
    public function showBankAccount(SellerBankAccount $bankAccount): Response
    {
        $bankAccount->load('seller');

        return Inertia::render('Admin/AdminBankAccountDetail', [
            'account' => [
                'id' => $bankAccount->id,
                'seller' => $bankAccount->seller?->email,
                'bank_name' => $bankAccount->bank_name,
                'account_holder_name' => $bankAccount->account_holder_name,
                'account_number' => $bankAccount->account_number,
                'verification_status' => $bankAccount->verification_status,
                'is_primary' => $bankAccount->is_primary,
                'verified_at' => $bankAccount->verified_at?->toISOString(),
            ],
        ]);
    }

    public function show(PayoutRequest $payout, PayoutTransferProvider $provider): Response
    {
        $payout->load(['store.owner', 'logs.actor']);

        return Inertia::render('Admin/AdminPayoutDetail', [
            'payout' => [
                'id' => $payout->id,
                'reference_id' => $payout->reference_id,
                'provider_reference' => $payout->provider_reference,
                'status' => $payout->status,
                'amount' => (int) $payout->amount,
                'fee' => (int) $payout->fee_amount,
                'bank_name' => $payout->bank_name,
                'account_name' => $payout->account_name,
                'account_number' => $payout->account_number_snapshot,
                'seller' => $payout->store?->owner?->email,
                'store' => $payout->store?->name,
                'created_at' => $payout->created_at?->toISOString(),
                'transferred_at' => $payout->transferred_at?->toISOString(),
                'failure_reason' => $payout->failure_reason,
                'is_simulated' => str_starts_with($payout->provider_reference ?? '', 'DEMO-'),
                'logs' => $payout->logs->map(fn ($log) => [
                    'from' => $log->from_status,
                    'to' => $log->to_status,
                    'message' => $log->message,
                    'reference_id' => $log->reference_id,
                    'actor' => $log->actor?->email,
                    'at' => $log->created_at?->toISOString(),
                ])->all(),
            ],
            'payoutProviderConfigured' => $provider->isConfigured(),
            'payoutDemoMode' => $provider instanceof DemoPayoutTransferProvider && $provider->isConfigured(),
        ]);
    }

    public function process(
        Request $request,
        PayoutRequest $payout,
        SellerPayoutService $service,
        PayoutTransferProvider $provider,
    ): RedirectResponse {
        $service->process($payout, $request->user());
        $message = $provider instanceof DemoPayoutTransferProvider && $provider->isConfigured()
            ? 'Payout berhasil disimulasikan; tidak ada uang yang dikirim ke rekening.'
            : 'Instruksi payout dikirim ke provider.';

        return back()->with('success', $message);
    }

    public function reject(Request $request, PayoutRequest $payout, SellerPayoutService $service): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $service->reject($payout, $request->user(), $validated['reason']);

        return back()->with('success', 'Payout ditolak dan saldo dikembalikan.');
    }

    public function verifyBankAccount(Request $request, SellerBankAccount $bankAccount): RedirectResponse
    {
        $validated = $request->validate(['verification_status' => ['required', 'in:verified,rejected']]);

        DB::transaction(function () use ($bankAccount, $validated): void {
            $account = SellerBankAccount::query()->lockForUpdate()->findOrFail($bankAccount->id);
            $account->update([
                'verification_status' => $validated['verification_status'],
                'verified_at' => $validated['verification_status'] === 'verified' ? now() : null,
            ]);
        });

        return back()->with('success', 'Status verifikasi rekening diperbarui.');
    }
}
