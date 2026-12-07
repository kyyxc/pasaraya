<?php

namespace App\Services;

use App\Models\PayoutLog;
use App\Models\PayoutRequest;
use App\Models\SellerBankAccount;
use App\Models\SellerWallet;
use App\Models\SellerWalletTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SellerPayoutService
{
    public const MINIMUM_RUPIAH = 10000;

    public function __construct(private readonly PayoutTransferProvider $provider) {}

    public function request(User $seller, int $bankAccountId, int $amount, ?string $referenceId = null): PayoutRequest
    {
        return DB::transaction(function () use ($seller, $bankAccountId, $amount, $referenceId): PayoutRequest {
            $account = SellerBankAccount::query()->where('seller_id', $seller->id)->lockForUpdate()->findOrFail($bankAccountId);

            if ($account->verification_status !== 'verified') {
                throw ValidationException::withMessages(['bank_account_id' => 'Pilih rekening yang sudah diverifikasi.']);
            }

            $wallet = SellerWallet::query()->firstOrCreate(['seller_id' => $seller->id]);
            $wallet = SellerWallet::query()->lockForUpdate()->findOrFail($wallet->id);
            $fee = max(0, (int) config('services.payout.fee_rupiah', 0));
            $reserved = $amount + $fee;
            $available = (int) SellerWalletTransaction::query()->where('seller_id', $seller->id)->where('balance_type', 'available')->sum('amount');

            if ($amount < self::MINIMUM_RUPIAH) {
                throw ValidationException::withMessages(['amount' => 'Minimum pencairan Rp10.000.']);
            }

            if ($available < $reserved) {
                throw ValidationException::withMessages(['amount' => 'Saldo tersedia tidak mencukupi.']);
            }

            $storeId = $seller->store()->value('id');
            if (! $storeId) {
                throw ValidationException::withMessages(['payout' => 'Seller belum memiliki toko.']);
            }

            $payout = PayoutRequest::query()->create([
                'store_id' => $storeId,
                'bank_account_id' => $account->id,
                'amount' => $amount,
                'fee_amount' => $fee,
                'status' => 'pending',
                'account_name' => $account->account_holder_name,
                'bank_name' => $account->bank_name,
                'account_number' => $this->mask($account->account_number),
                'account_number_snapshot' => $account->account_number,
                'reference_id' => $referenceId ?? 'PO-'.Str::upper(Str::random(24)),
            ]);

            $wallet->available_balance = $available - $reserved;
            $wallet->save();
            SellerWalletTransaction::query()->create([
                'seller_id' => $seller->id,
                'payout_id' => $payout->id,
                'transaction_type' => 'payout_reserved',
                'amount' => -$reserved,
                'balance_type' => 'available',
                'description' => 'Saldo ditahan untuk pengajuan payout '.$payout->reference_id,
                'reference_id' => 'payout:'.$payout->id.':reserve',
            ]);
            PayoutLog::query()->create(['payout_id' => $payout->id, 'from_status' => null, 'to_status' => 'pending', 'reference_id' => $payout->reference_id, 'event_key' => 'request:'.$payout->id, 'message' => 'Pengajuan dibuat.']);

            return $payout;
        });
    }

    public function cancelBySeller(PayoutRequest $payout, User $seller): void
    {
        abort_unless($payout->store()->where('owner_id', $seller->id)->exists(), 404);
        $this->returnReservedBalance($payout, 'cancelled', $seller->id, 'Dibatalkan oleh seller.');
    }

    public function reject(PayoutRequest $payout, User $admin, string $reason): void
    {
        $this->returnReservedBalance($payout, 'rejected', $admin->id, $reason);
    }

    public function process(PayoutRequest $payout, User $admin): PayoutRequest
    {
        if (! $this->provider->isConfigured()) {
            throw ValidationException::withMessages(['payout' => 'Provider disbursement belum dikonfigurasi; saldo tetap ditahan dan payout tidak ditandai berhasil.']);
        }

        $payout = DB::transaction(function () use ($payout, $admin): PayoutRequest {
            $locked = PayoutRequest::query()->lockForUpdate()->findOrFail($payout->id);
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['payout' => 'Hanya payout pending yang dapat diproses.']);
            }
            $from = $locked->status;
            $locked->status = 'processing';
            $locked->reviewed_by = $admin->id;
            $locked->reviewed_at = now();
            $locked->save();
            PayoutLog::query()->create([
                'payout_id' => $locked->id,
                'actor_id' => $admin->id,
                'from_status' => $from,
                'to_status' => 'processing',
                'reference_id' => $locked->reference_id,
                'event_key' => 'process:'.$locked->id.':'.Str::uuid(),
                'message' => $this->provider instanceof DemoPayoutTransferProvider
                    ? 'Simulasi payout dimulai; tidak ada transfer dana nyata.'
                    : 'Instruksi dikirim ke provider.',
            ]);

            return $locked;
        });

        $result = $this->provider->initiate($payout);
        if (! in_array($result->status, ['processing', 'completed', 'failed'], true)) {
            throw new \UnexpectedValueException('Payout provider returned an unsupported status.');
        }
        if ($result->status === 'completed' && blank($result->providerReference)) {
            throw new \UnexpectedValueException('A completed payout must include the provider reference.');
        }

        return $this->applyProviderResult($payout, $result, $admin->id);
    }

    public function applyProviderResult(PayoutRequest $payout, PayoutTransferResult $result, ?int $actorId = null): PayoutRequest
    {
        return DB::transaction(function () use ($payout, $result, $actorId): PayoutRequest {
            $locked = PayoutRequest::query()->lockForUpdate()->findOrFail($payout->id);
            if ($locked->status !== 'processing') {
                return $locked;
            }

            $eventKey = hash('sha256', implode('|', [$locked->id, $result->status, $result->providerReference ?? '', $result->failureReason ?? '']));
            if (PayoutLog::query()->where('event_key', $eventKey)->exists()) {
                return $locked;
            }

            $from = $locked->status;
            $locked->provider_reference = $result->providerReference ?? $locked->provider_reference;
            $locked->status = $result->status;
            $locked->failure_reason = $result->status === 'failed' ? $result->failureReason : null;

            $wallet = SellerWallet::query()->where('seller_id', $locked->store()->value('owner_id'))->lockForUpdate()->firstOrFail();
            if ($result->status === 'completed') {
                $locked->transferred_at = now();
                $wallet->total_withdrawn = (int) SellerWalletTransaction::query()->where('seller_id', $wallet->seller_id)->where('balance_type', 'withdrawn')->sum('amount') + (int) $locked->amount;
                $wallet->save();
                SellerWalletTransaction::query()->firstOrCreate(
                    ['reference_id' => 'payout:'.$locked->id.':completed'],
                    [
                        'seller_id' => $wallet->seller_id,
                        'payout_id' => $locked->id,
                        'transaction_type' => 'payout_completed',
                        'amount' => (int) $locked->amount,
                        'balance_type' => 'withdrawn',
                        'description' => $result->message ?? 'Payout terkonfirmasi provider '.$locked->reference_id,
                    ],
                );
                if ((int) $locked->fee_amount > 0) {
                    SellerWalletTransaction::query()->firstOrCreate(
                        ['reference_id' => 'payout:'.$locked->id.':fee'],
                        ['seller_id' => $wallet->seller_id, 'payout_id' => $locked->id, 'transaction_type' => 'payout_fee', 'amount' => (int) $locked->fee_amount, 'balance_type' => 'fee', 'description' => 'Biaya payout '.$locked->reference_id],
                    );
                }
            } elseif ($result->status === 'failed') {
                $this->restoreReserved($locked, $wallet, $actorId, $result->failureReason ?? 'Provider menolak transfer.');
            }

            $locked->save();
            PayoutLog::query()->create([
                'payout_id' => $locked->id,
                'actor_id' => $actorId,
                'from_status' => $from,
                'to_status' => $result->status,
                'reference_id' => $result->providerReference,
                'event_key' => $eventKey,
                'message' => $result->message ?? $result->failureReason,
            ]);

            return $locked;
        });
    }

    private function returnReservedBalance(PayoutRequest $payout, string $status, int $actorId, string $reason): void
    {
        DB::transaction(function () use ($payout, $status, $actorId, $reason): void {
            $locked = PayoutRequest::query()->lockForUpdate()->findOrFail($payout->id);
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['payout' => 'Hanya payout pending yang dapat dibatalkan atau ditolak.']);
            }

            $wallet = SellerWallet::query()->where('seller_id', $locked->store()->value('owner_id'))->lockForUpdate()->firstOrFail();
            $this->restoreReserved($locked, $wallet, $actorId, $reason);
            $from = $locked->status;
            $locked->status = $status;
            $locked->failure_reason = $reason;
            $locked->reviewed_by = $status === 'rejected' ? $actorId : $locked->reviewed_by;
            $locked->reviewed_at = $status === 'rejected' ? now() : $locked->reviewed_at;
            $locked->save();
            PayoutLog::query()->create(['payout_id' => $locked->id, 'actor_id' => $actorId, 'from_status' => $from, 'to_status' => $status, 'reference_id' => $locked->reference_id, 'event_key' => 'close:'.$locked->id, 'message' => $reason]);
        });
    }

    private function restoreReserved(PayoutRequest $payout, SellerWallet $wallet, ?int $actorId, string $reason): void
    {
        $reference = 'payout:'.$payout->id.':return';
        if (SellerWalletTransaction::query()->where('reference_id', $reference)->exists()) {
            return;
        }

        $amount = (int) $payout->amount + (int) $payout->fee_amount;
        $available = (int) SellerWalletTransaction::query()->where('seller_id', $wallet->seller_id)->where('balance_type', 'available')->sum('amount');
        $wallet->available_balance = $available + $amount;
        $wallet->save();
        SellerWalletTransaction::query()->create([
            'seller_id' => $wallet->seller_id, 'payout_id' => $payout->id, 'transaction_type' => 'payout_return',
            'amount' => $amount, 'balance_type' => 'available', 'description' => $reason, 'reference_id' => $reference,
        ]);
    }

    private function mask(string $number): string
    {
        return str_repeat('*', max(0, strlen($number) - 4)).substr($number, -4);
    }
}
