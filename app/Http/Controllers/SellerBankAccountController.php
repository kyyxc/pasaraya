<?php

namespace App\Http\Controllers;

use App\Models\PayoutRequest;
use App\Models\SellerBankAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SellerBankAccountController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);
        $seller = $request->user();

        DB::transaction(function () use ($seller, $validated): void {
            $seller->newQuery()->lockForUpdate()->findOrFail($seller->id);
            $isPrimary = (bool) ($validated['is_primary'] ?? false) || ! $seller->bankAccounts()->exists();
            if ($isPrimary) {
                $seller->bankAccounts()->update(['is_primary' => false]);
            }
            $seller->bankAccounts()->create([
                ...$validated,
                'is_primary' => $isPrimary,
                'verification_status' => 'unverified',
            ]);
        });

        return back()->with('success', 'Rekening ditambahkan dan menunggu verifikasi admin.');
    }

    public function update(Request $request, SellerBankAccount $bankAccount): RedirectResponse
    {
        $this->authorizeOwner($request, $bankAccount);
        $validated = $this->validated($request);

        DB::transaction(function () use ($request, $bankAccount, $validated): void {
            $seller = $request->user();
            $seller->newQuery()->lockForUpdate()->findOrFail($seller->id);
            $account = SellerBankAccount::query()->where('seller_id', $seller->id)->lockForUpdate()->findOrFail($bankAccount->id);
            $isPrimary = (bool) ($validated['is_primary'] ?? false) || $account->is_primary;
            if ($isPrimary) {
                $seller->bankAccounts()->whereKeyNot($account->id)->update(['is_primary' => false]);
            }
            $account->fill([
                ...$validated,
                'is_primary' => $isPrimary,
                'verification_status' => 'pending',
                'verified_at' => null,
            ])->save();
        });

        return back()->with('success', 'Informasi rekening diperbarui dan perlu diverifikasi ulang.');
    }

    public function destroy(Request $request, SellerBankAccount $bankAccount): RedirectResponse
    {
        $this->authorizeOwner($request, $bankAccount);
        DB::transaction(function () use ($request, $bankAccount): void {
            $account = SellerBankAccount::query()->where('seller_id', $request->user()->id)->lockForUpdate()->findOrFail($bankAccount->id);
            if (PayoutRequest::query()->where('bank_account_id', $account->id)->whereIn('status', ['pending', 'processing'])->exists()) {
                throw ValidationException::withMessages(['bank_account' => 'Rekening digunakan oleh payout aktif dan tidak dapat dihapus.']);
            }

            $wasPrimary = $account->is_primary;
            $account->delete();
            if ($wasPrimary) {
                $next = $request->user()->bankAccounts()->oldest('id')->first();
                $next?->update(['is_primary' => true]);
            }
        });

        return back()->with('success', 'Rekening dihapus.');
    }

    public function primary(Request $request, SellerBankAccount $bankAccount): RedirectResponse
    {
        $this->authorizeOwner($request, $bankAccount);

        DB::transaction(function () use ($request, $bankAccount): void {
            $seller = $request->user();
            $seller->newQuery()->lockForUpdate()->findOrFail($seller->id);
            $seller->bankAccounts()->update(['is_primary' => false]);
            $seller->bankAccounts()->whereKey($bankAccount->id)->update(['is_primary' => true]);
        });

        return back()->with('success', 'Rekening utama diperbarui.');
    }

    /** @return array{bank_name: string, account_number: string, account_holder_name: string, is_primary?: bool} */
    private function validated(Request $request): array
    {
        return $request->validate([
            'bank_name' => ['required', 'string', 'max:100'],
            'account_number' => ['required', 'string', 'regex:/^[0-9]{5,30}$/'],
            'account_holder_name' => ['required', 'string', 'max:150'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);
    }

    private function authorizeOwner(Request $request, SellerBankAccount $bankAccount): void
    {
        abort_unless($bankAccount->seller_id === $request->user()->id, 404);
    }
}
