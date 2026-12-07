<?php

namespace App\Services;

use App\Exceptions\MidtransRefundUncertainException;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\RefundRequest;
use App\Models\SellerWallet;
use App\Models\SellerWalletTransaction;
use App\Models\Store;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MidtransPaymentService
{
    public function requestRefund(Payment $payment, RefundRequest $refund): void
    {
        if ($payment->provider !== Payment::PROVIDER_MIDTRANS || $payment->status !== Payment::STATUS_PAID) {
            throw ValidationException::withMessages(['refund' => 'Refund API hanya tersedia untuk pembayaran Midtrans yang sudah berhasil.']);
        }
        if (! in_array($payment->payment_type, ['credit_card', 'gopay', 'qris', 'shopeepay', 'akulaku'], true)) {
            throw ValidationException::withMessages(['refund' => 'Metode pembayaran ini tidak mendukung refund melalui Midtrans. Lakukan pengembalian manual melalui dashboard Midtrans/provider.']);
        }
        $serverKey = (string) config('services.midtrans.server_key');
        if ($serverKey === '') {
            throw ValidationException::withMessages(['refund' => 'Server Key Midtrans belum dikonfigurasi.']);
        }

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()->connectTimeout(3)->timeout(15)
                ->post(rtrim((string) config('services.midtrans.api_url'), '/').'/v2/'.rawurlencode((string) $payment->reference).'/refund', [
                    'refund_key' => $refund->reference_id,
                    'amount' => $refund->amount,
                    'reason' => Str::limit($refund->reason, 255, ''),
                ]);
        } catch (ConnectionException $exception) {
            report($exception);
            throw new MidtransRefundUncertainException('Koneksi terputus setelah permintaan dikirim. Refund dipertahankan dalam status diproses; periksa status transaksi di Midtrans sebelum tindakan berikutnya.', previous: $exception);
        }

        if (! $response->successful()) {
            throw ValidationException::withMessages(['refund' => 'Midtrans menolak permintaan refund: '.Str::limit((string) $response->json('status_message', 'respons provider tidak berhasil'), 180)]);
        }
    }

    /** @return array{token: string, client_key: string, snap_url: string} */
    public function createSnapToken(Order $order): array
    {
        return DB::transaction(function () use ($order): array {
            $payment = Payment::query()->where('order_id', $order->id)->lockForUpdate()->first();
            $lockedOrder = Order::query()->with('buyer')->findOrFail($order->id);

            if (! $payment || $payment->status !== Payment::STATUS_PENDING || $lockedOrder->status !== Order::STATUS_PENDING_PAYMENT) {
                throw ValidationException::withMessages(['payment' => 'Pesanan ini tidak dapat dibayar.']);
            }

            if (blank(config('services.midtrans.server_key')) || blank(config('services.midtrans.client_key'))) {
                throw ValidationException::withMessages(['payment' => 'Konfigurasi pembayaran belum tersedia.']);
            }

            if ($payment->snap_token) {
                return $this->clientResponse($payment->snap_token);
            }

            $amount = (float) $lockedOrder->total;
            if ($amount !== (float) (int) round($amount)) {
                throw ValidationException::withMessages(['payment' => 'Total pesanan harus berupa nominal rupiah bulat.']);
            }

            $reference = $payment->reference ?: 'PAY-'.Str::upper(Str::random(20));
            $response = Http::withBasicAuth(config('services.midtrans.server_key'), '')
                ->acceptJson()
                ->timeout(15)
                ->post(config('services.midtrans.snap_url'), [
                    'transaction_details' => ['order_id' => $reference, 'gross_amount' => (int) $amount],
                    'item_details' => [[
                        'id' => (string) $lockedOrder->id,
                        'price' => (int) $amount,
                        'quantity' => 1,
                        'name' => 'Pesanan '.$lockedOrder->order_number,
                    ]],
                    'customer_details' => [
                        'first_name' => $lockedOrder->recipient_name,
                        'email' => $lockedOrder->buyer->email,
                        'phone' => $lockedOrder->recipient_phone,
                        'shipping_address' => ['first_name' => $lockedOrder->recipient_name, 'phone' => $lockedOrder->recipient_phone, 'address' => $lockedOrder->delivery_address],
                    ],
                ]);

            if (! $response->successful() || blank($response->json('token'))) {
                report(new \RuntimeException('Midtrans Snap token request failed: '.$response->status()));
                throw ValidationException::withMessages(['payment' => 'Pembayaran belum dapat dimulai. Silakan coba kembali.']);
            }

            $payment->forceFill(['provider' => Payment::PROVIDER_MIDTRANS, 'reference' => $reference, 'snap_token' => $response->json('token')])->save();

            return $this->clientResponse($payment->snap_token);
        });
    }

    public function cancelPendingPayment(Payment $payment): void
    {
        if ($payment->provider !== Payment::PROVIDER_MIDTRANS || blank($payment->snap_token)) {
            return;
        }

        $serverKey = (string) config('services.midtrans.server_key');
        if ($serverKey === '') {
            throw ValidationException::withMessages(['order' => 'Pembatalan pembayaran belum dapat diverifikasi. Hubungi dukungan pelanggan.']);
        }

        $transactionId = $payment->transaction_reference ?: $payment->reference;
        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(15)
                ->post(rtrim((string) config('services.midtrans.api_url'), '/').'/v2/'.rawurlencode((string) $transactionId).'/cancel');
        } catch (ConnectionException $exception) {
            report($exception);
            throw ValidationException::withMessages(['order' => 'Status pembatalan belum dapat diverifikasi oleh Midtrans. Stok belum dikembalikan; silakan coba lagi.']);
        }

        if ($response->successful() && $response->json('transaction_status') === 'cancel') {
            return;
        }

        if ($response->status() === 404 || (string) $response->json('status_code') === '404') {
            try {
                $sessionResponse = Http::withHeaders(['Authorization' => $serverKey])
                    ->acceptJson()
                    ->timeout(15)
                    ->post(rtrim((string) config('services.midtrans.snap_session_url'), '/').'/'.rawurlencode((string) $payment->snap_token).'/cancel');
            } catch (ConnectionException $exception) {
                report($exception);
                throw ValidationException::withMessages(['order' => 'Status sesi pembayaran belum dapat diverifikasi. Stok belum dikembalikan; silakan coba lagi.']);
            }

            if ($sessionResponse->successful() && $sessionResponse->json('canceled_at')) {
                return;
            }

            if (collect($sessionResponse->json('error_messages', []))->contains(fn ($message) => $message === 'token already canceled')) {
                return;
            }
        }

        throw ValidationException::withMessages([
            'order' => 'Pembayaran sedang diproses atau sudah berhasil sehingga pesanan belum dapat dibatalkan. Coba lagi setelah status pembayaran diperbarui.',
        ]);
    }

    /** @param array<string, mixed> $payload */
    public function handleNotification(
        array $payload,
        SellerWalletService $wallets,
        InventoryReservationService $inventory,
        InAppNotificationService $notifications,
    ): void {
        // Midtrans uses a separate Signature Secret Key for notifications.
        // Fallback keeps compatibility with legacy accounts where both keys match.
        $secret = (string) config('services.midtrans.signature_key');
        $expected = hash('sha512', implode('', [
            (string) ($payload['order_id'] ?? ''),
            (string) ($payload['status_code'] ?? ''),
            (string) ($payload['gross_amount'] ?? ''),
            $secret,
        ]));

        abort_unless($secret !== '' && isset($payload['signature_key']) && hash_equals($expected, (string) $payload['signature_key']), 403, 'Invalid Midtrans signature.');

        $payment = Payment::query()->where('reference', $payload['order_id'] ?? '')->firstOrFail();
        abort_unless((int) round((float) $payment->amount) === (int) round((float) ($payload['gross_amount'] ?? -1)), 422, 'Payment amount mismatch.');

        $status = (string) ($payload['transaction_status'] ?? '');
        $fraud = strtolower((string) ($payload['fraud_status'] ?? 'accept'));
        $mapped = match ($status) {
            'settlement' => $fraud === 'accept' && (string) $payload['status_code'] === '200' ? Payment::STATUS_PAID : Payment::STATUS_PENDING,
            'capture' => $fraud === 'accept' && (string) $payload['status_code'] === '200' ? Payment::STATUS_PAID : ($fraud === 'challenge' ? Payment::STATUS_PENDING : Payment::STATUS_FAILED),
            'pending' => Payment::STATUS_PENDING,
            'expire' => Payment::STATUS_EXPIRED,
            'refund' => Payment::STATUS_REFUNDED,
            'partial_refund' => Payment::STATUS_PARTIALLY_REFUNDED,
            'cancel', 'deny' => Payment::STATUS_FAILED,
            default => null,
        };

        if ($mapped === null) {
            return;
        }

        DB::transaction(function () use ($payment, $payload, $mapped, $status, $wallets, $inventory, $notifications): void {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $eventKey = hash('sha256', implode('|', [(string) ($payload['transaction_id'] ?? ''), $status, (string) ($payload['status_code'] ?? '')]));

            if (PaymentEvent::query()->where('event_key', $eventKey)->exists()) {
                return;
            }

            PaymentEvent::query()->create([
                'payment_id' => $locked->id,
                'event_key' => $eventKey,
                'status' => $mapped,
                'payload' => $payload,
            ]);

            // A late, non-success notification must never downgrade a settled payment.
            if ($locked->status === Payment::STATUS_PAID && ! in_array($mapped, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED, Payment::STATUS_PARTIALLY_REFUNDED], true)) {
                return;
            }
            if (in_array($locked->status, [Payment::STATUS_REFUNDED, Payment::STATUS_PARTIALLY_REFUNDED], true)
                && ! in_array($mapped, [Payment::STATUS_REFUNDED, Payment::STATUS_PARTIALLY_REFUNDED], true)) {
                return;
            }

            $order = Order::query()->with(['items', 'buyer'])->lockForUpdate()->findOrFail($locked->order_id);
            $previousPaymentStatus = $locked->status;

            if (in_array($mapped, [Payment::STATUS_REFUNDED, Payment::STATUS_PARTIALLY_REFUNDED], true)) {
                $locked->status = $mapped;
                $locked->save();
                $refund = RefundRequest::query()
                    ->where('payment_id', $locked->id)
                    ->where('reference_id', $payload['refund_key'] ?? '')
                    ->where('status', 'processing')
                    ->lockForUpdate()
                    ->first();
                if ($refund) {
                    $reportedRefund = isset($payload['refund_amount']) ? (int) round((float) $payload['refund_amount']) : null;
                    if ($reportedRefund !== $refund->amount) {
                        $refund->failure_reason = 'Nominal refund pada notifikasi Midtrans tidak sesuai; perlu rekonsiliasi admin.';
                        $refund->save();

                        return;
                    }
                    $refund->status = 'completed';
                    $refund->provider_reference = $payload['refund_key'];
                    $refund->completed_at = now();
                    $refund->save();
                    $sellerId = (int) Store::query()->whereKey($order->store_id)->value('owner_id');
                    SellerWalletTransaction::query()->firstOrCreate(
                        ['reference_id' => 'refund:'.$refund->id.':completed'],
                        [
                            'seller_id' => $sellerId,
                            'order_id' => $order->id,
                            'transaction_type' => 'refund_completed',
                            'amount' => -$refund->seller_amount,
                            'balance_type' => 'earnings_adjustment',
                            'description' => 'Refund dikonfirmasi Midtrans: '.$refund->reference_id,
                        ],
                    );
                    $wallet = SellerWallet::query()->where('seller_id', $sellerId)->lockForUpdate()->first();
                    if ($wallet) {
                        $wallet->total_earnings = (int) SellerWalletTransaction::query()->where('seller_id', $sellerId)->whereIn('transaction_type', ['earning_pending', 'earning_migrated', 'refund_completed'])->sum('amount');
                        $wallet->save();
                    }
                    if ($refund->amount >= (int) round((float) $order->total)) {
                        $order->update(['status' => Order::STATUS_CANCELLED]);
                        Delivery::query()
                            ->where('order_id', $order->id)
                            ->where('status', '!=', Delivery::STATUS_COMPLETED)
                            ->update(['status' => Delivery::STATUS_FAILED, 'updated_at' => now()]);
                    }
                    $notifications->send($order->buyer, 'payment', 'Refund terkonfirmasi', "Refund pesanan {$order->order_number} telah dikonfirmasi provider.", 'order', $order->id);
                }

                return;
            }

            if ($mapped === Payment::STATUS_PAID && $order->status === Order::STATUS_CANCELLED) {
                $locked->status = Payment::STATUS_PAID;
                $locked->paid_at ??= now();
                $locked->transaction_reference = $payload['transaction_id'] ?? $locked->transaction_reference;
                $locked->payment_type = $payload['payment_type'] ?? $locked->payment_type;
                $locked->save();

                $notifications->send(
                    $order->buyer,
                    'payment',
                    'Pembayaran perlu ditinjau',
                    "Pembayaran pesanan {$order->order_number} terkonfirmasi setelah pesanan dibatalkan. Hubungi dukungan pelanggan untuk tindak lanjut.",
                    'order',
                    $order->id,
                );

                return;
            }

            $locked->status = $mapped;
            $locked->transaction_reference = $payload['transaction_id'] ?? $locked->transaction_reference;
            $locked->payment_type = $payload['payment_type'] ?? $locked->payment_type;

            if ($mapped === Payment::STATUS_PAID && $locked->paid_at === null) {
                $locked->paid_at = now();
                $locked->platform_fee_amount = $order->items->sum('platform_fee_amount');
                $locked->seller_amount = $order->items->sum('seller_amount');
                $locked->commission_base_amount = $order->items->sum('commission_base_amount');
                $order->update(['status' => Order::STATUS_CONFIRMED]);
                $wallets->creditPending($order);
                $notifications->buyerOrderStatusChanged($order, Order::STATUS_CONFIRMED);
            } elseif (in_array($mapped, [Payment::STATUS_EXPIRED, Payment::STATUS_FAILED], true)) {
                if ($order->status === Order::STATUS_PENDING_PAYMENT) {
                    $order->update(['status' => Order::STATUS_CANCELLED]);
                    $inventory->releaseForCancelledOrder($order);
                }

                if ($previousPaymentStatus === Payment::STATUS_PENDING) {
                    $notifications->send(
                        $order->buyer,
                        'payment',
                        $mapped === Payment::STATUS_EXPIRED ? 'Pembayaran kedaluwarsa' : 'Pembayaran gagal',
                        "Pembayaran pesanan {$order->order_number} ".($mapped === Payment::STATUS_EXPIRED ? 'telah kedaluwarsa' : 'gagal diproses').'.',
                        'order',
                        $order->id,
                    );
                }
            }

            $locked->save();
        });
    }

    /** @return array{token: string, client_key: string, snap_url: string} */
    private function clientResponse(string $token): array
    {
        return ['token' => $token, 'client_key' => (string) config('services.midtrans.client_key'), 'snap_url' => (string) config('services.midtrans.snap_js_url')];
    }
}
