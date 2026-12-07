<?php

namespace App\Http\Controllers;

use App\Exceptions\MidtransRefundUncertainException;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\RefundRequest;
use App\Models\SellerWallet;
use App\Models\SellerWalletTransaction;
use App\Models\Store;
use App\Services\InAppNotificationService;
use App\Services\MidtransPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SellerRefundController extends Controller
{
    public function store(Request $request, Order $order, InAppNotificationService $notifications): RedirectResponse
    {
        $store = Store::query()->where('owner_id', $request->user()->id)->firstOrFail();
        abort_unless((int) $order->store_id === (int) $store->id, 404);
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:'.(int) round((float) $order->total)],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $refundRequest = DB::transaction(function () use ($request, $order, $validated): RefundRequest {
            $payment = Payment::query()->where('order_id', $order->id)->lockForUpdate()->first();
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! $payment || $payment->status !== Payment::STATUS_PAID || $lockedOrder->status === Order::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['refund' => 'Refund hanya dapat diminta untuk pesanan yang sudah dibayar dan belum dibatalkan.']);
            }

            $hasOpen = RefundRequest::query()->where('order_id', $lockedOrder->id)->whereIn('status', ['requested', 'processing'])->exists();
            if ($hasOpen) {
                throw ValidationException::withMessages(['refund' => 'Masih ada permintaan refund aktif untuk pesanan ini.']);
            }
            $alreadyRequested = (int) RefundRequest::query()->where('order_id', $lockedOrder->id)->whereIn('status', ['processing', 'completed'])->sum('amount');
            if ($alreadyRequested + (int) $validated['amount'] > (int) round((float) $lockedOrder->total)) {
                throw ValidationException::withMessages(['amount' => 'Total permintaan refund melebihi nilai pesanan yang belum dikembalikan.']);
            }

            return RefundRequest::query()->create([
                'order_id' => $lockedOrder->id,
                'payment_id' => $payment->id,
                'requested_by' => $request->user()->id,
                'amount' => (int) $validated['amount'],
                'reason' => trim($validated['reason']),
                'status' => 'requested',
                'reference_id' => 'RFND-'.Str::upper(Str::random(24)),
            ]);
        });
        $refundRequest->load('order.buyer');
        if ($refundRequest->order?->buyer) {
            $notifications->send($refundRequest->order->buyer, 'payment', 'Permintaan refund diajukan', "Seller mengajukan refund untuk pesanan {$refundRequest->order->order_number}. Admin akan meninjau permintaan ini.", 'order', $refundRequest->order_id);
        }

        return back()->with('success', 'Permintaan refund dikirim ke admin untuk ditinjau.');
    }

    public function adminIndex(): Response
    {
        $requests = RefundRequest::query()->with(['order:id,order_number,total,store_id,buyer_id', 'order.store:id,name', 'order.buyer:id,first_name,last_name,email', 'payment:id,order_id,payment_type,provider,status', 'requester:id,first_name,last_name'])
            ->latest()->paginate(20)->withQueryString();

        return Inertia::render('Admin/AdminRefunds', [
            'refundRequests' => $requests->through(fn (RefundRequest $refund) => [
                'id' => $refund->id,
                'order_id' => $refund->order_id,
                'order_number' => $refund->order?->order_number,
                'order_total' => (int) round((float) $refund->order?->total),
                'seller_name' => $refund->order?->store?->name,
                'buyer_name' => trim(($refund->order?->buyer?->first_name ?? '').' '.($refund->order?->buyer?->last_name ?? '')),
                'buyer_email' => $refund->order?->buyer?->email,
                'requested_by' => trim(($refund->requester?->first_name ?? '').' '.($refund->requester?->last_name ?? '')),
                'payment_type' => $refund->payment?->payment_type,
                'payment_provider' => $refund->payment?->provider,
                'amount' => $refund->amount,
                'seller_amount' => $refund->seller_amount,
                'reason' => $refund->reason,
                'status' => $refund->status,
                'processing_mode' => $refund->processing_mode,
                'reference_id' => $refund->reference_id,
                'provider_reference' => $refund->provider_reference,
                'failure_reason' => $refund->failure_reason,
                'created_at' => $refund->created_at?->toISOString(),
            ]),
        ]);
    }

    public function approve(Request $request, RefundRequest $refundRequest, MidtransPaymentService $midtrans): RedirectResponse
    {
        $validated = $request->validate(['mode' => ['required', 'in:midtrans,manual']]);
        DB::transaction(function () use ($request, $refundRequest, $validated): void {
            Payment::query()->whereKey($refundRequest->payment_id)->lockForUpdate()->firstOrFail();
            $order = Order::query()->with('items')->lockForUpdate()->findOrFail($refundRequest->order_id);
            $refund = RefundRequest::query()->lockForUpdate()->findOrFail($refundRequest->id);
            if ($refund->status !== 'requested') {
                throw ValidationException::withMessages(['refund' => 'Permintaan ini sudah ditinjau.']);
            }

            $sellerId = (int) Store::query()->whereKey($order->store_id)->value('owner_id');
            $orderEarnings = (int) $order->items->sum('seller_amount');
            if ($orderEarnings < 1) {
                throw ValidationException::withMessages(['refund' => 'Snapshot pendapatan seller pada pesanan ini tidak tersedia. Refund perlu ditinjau manual oleh finance sebelum diproses.']);
            }
            $sellerShare = (int) round($orderEarnings * $refund->amount / max(1, (int) round((float) $order->total)));
            $wallet = SellerWallet::query()->where('seller_id', $sellerId)->lockForUpdate()->first();
            $balanceType = $order->status === Order::STATUS_COMPLETED ? 'available' : 'pending';
            $balance = $balanceType === 'available' ? (int) ($wallet?->available_balance ?? 0) : (int) ($wallet?->pending_balance ?? 0);
            if (! $wallet || $balance < $sellerShare) {
                throw ValidationException::withMessages(['refund' => 'Saldo seller pada order ini tidak mencukupi untuk menahan bagian refund. Tinjau payout dan status penyelesaian pesanan terlebih dahulu.']);
            }

            if ($balanceType === 'available') {
                $wallet->available_balance -= $sellerShare;
            } else {
                $wallet->pending_balance -= $sellerShare;
            }
            $wallet->save();
            SellerWalletTransaction::query()->create([
                'seller_id' => $sellerId,
                'order_id' => $order->id,
                'transaction_type' => 'refund_reserved',
                'amount' => -$sellerShare,
                'balance_type' => $balanceType,
                'description' => 'Penahanan pendapatan untuk refund '.$order->order_number,
                'reference_id' => 'refund:'.$refund->id.':reserved',
            ]);

            $refund->seller_amount = $sellerShare;
            $refund->balance_type = $balanceType;
            $refund->status = 'processing';
            $refund->processing_mode = $validated['mode'];
            $refund->reviewed_by = $request->user()->id;
            $refund->reviewed_at = now();
            $refund->save();

        });

        $refund = $refundRequest->fresh(['payment', 'order.buyer']);
        if ($validated['mode'] === 'midtrans') {
            try {
                $midtrans->requestRefund($refund->payment, $refund);
            } catch (MidtransRefundUncertainException $exception) {
                $refund->update(['failure_reason' => $exception->getMessage()]);

                return back()->withErrors(['refund' => $exception->getMessage()]);
            } catch (\Throwable $exception) {
                report($exception);
                $this->returnReservedFunds($refund, 'Gagal mengirim refund ke Midtrans.');
                throw ValidationException::withMessages(['refund' => $exception instanceof ValidationException ? $exception->errors()['refund'][0] : 'Permintaan refund gagal dikirim. Saldo seller sudah dilepas kembali.']);
            }

            return back()->with('success', 'Refund diterima Midtrans dan menunggu notifikasi konfirmasi.');
        }

        return back()->with('success', 'Refund disetujui dan saldo seller ditahan. Proses pengembalian melalui provider, lalu catat reference provider setelah dikonfirmasi.');
    }

    public function complete(Request $request, RefundRequest $refundRequest, InAppNotificationService $notifications): RedirectResponse
    {
        $validated = $request->validate(['provider_reference' => ['required', 'string', 'max:150']]);
        DB::transaction(function () use ($request, $refundRequest, $validated, $notifications): void {
            $refundSnapshot = RefundRequest::query()->findOrFail($refundRequest->id);
            $payment = Payment::query()->whereKey($refundSnapshot->payment_id)->lockForUpdate()->firstOrFail();
            $order = Order::query()->with('buyer')->lockForUpdate()->findOrFail($refundSnapshot->order_id);
            $refund = RefundRequest::query()->lockForUpdate()->findOrFail($refundRequest->id);
            if ($refund->status !== 'processing' || $refund->processing_mode !== 'manual') {
                throw ValidationException::withMessages(['refund' => 'Hanya refund yang sedang diproses dapat diselesaikan.']);
            }
            $refund->update([
                'status' => 'completed', 'provider_reference' => trim($validated['provider_reference']),
                'reviewed_by' => $request->user()->id, 'completed_at' => now(), 'failure_reason' => null,
            ]);
            $fullRefund = $refund->amount >= (int) round((float) $order->total);
            $payment->status = $fullRefund ? Payment::STATUS_REFUNDED : Payment::STATUS_PARTIALLY_REFUNDED;
            $payment->save();
            PaymentEvent::query()->firstOrCreate(
                ['event_key' => hash('sha256', 'manual-refund:'.$refund->id)],
                ['payment_id' => $payment->id, 'status' => $payment->status, 'payload' => ['refund_reference' => $validated['provider_reference'], 'refund_request_id' => $refund->id]],
            );
            if ($fullRefund) {
                $order->update(['status' => Order::STATUS_CANCELLED]);
                Delivery::query()
                    ->where('order_id', $order->id)
                    ->where('status', '!=', Delivery::STATUS_COMPLETED)
                    ->update(['status' => Delivery::STATUS_FAILED, 'updated_at' => now()]);
            }
            $sellerId = (int) Store::query()->whereKey($order->store_id)->value('owner_id');
            SellerWalletTransaction::query()->create([
                'seller_id' => $sellerId,
                'order_id' => $refund->order_id,
                'transaction_type' => 'refund_completed',
                'amount' => -$refund->seller_amount,
                'balance_type' => 'earnings_adjustment',
                'description' => 'Refund dikonfirmasi provider: '.$refund->reference_id,
                'reference_id' => 'refund:'.$refund->id.':completed',
            ]);
            $wallet = SellerWallet::query()->where('seller_id', $sellerId)->lockForUpdate()->firstOrFail();
            $wallet->total_earnings = (int) SellerWalletTransaction::query()->where('seller_id', $sellerId)->whereIn('transaction_type', ['earning_pending', 'earning_migrated', 'refund_completed'])->sum('amount');
            $wallet->save();
            $notifications->send($order->buyer, 'payment', 'Refund terkonfirmasi', "Refund pesanan {$order->order_number} telah dikonfirmasi admin berdasarkan reference provider.", 'order', $order->id);
        });

        return back()->with('success', 'Refund ditandai selesai dengan reference provider yang dicatat.');
    }

    public function reject(Request $request, RefundRequest $refundRequest): RedirectResponse
    {
        $validated = $request->validate(['failure_reason' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $refundRequest, $validated): void {
            $refund = RefundRequest::query()->lockForUpdate()->findOrFail($refundRequest->id);
            if (! in_array($refund->status, ['requested', 'processing'], true)) {
                throw ValidationException::withMessages(['refund' => 'Refund ini tidak dapat ditolak pada status sekarang.']);
            }
            if ($refund->status === 'processing') {
                throw ValidationException::withMessages(['refund' => 'Refund yang sudah dikirim ke provider tidak dapat ditolak dari aplikasi. Verifikasi hasil provider terlebih dahulu.']);
            }
            $refund->update([
                'status' => 'rejected', 'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(), 'failure_reason' => trim($validated['failure_reason']),
            ]);
        });

        return back()->with('success', 'Permintaan refund ditolak.');
    }

    private function returnReservedFunds(RefundRequest $refund, string $reason): void
    {
        DB::transaction(function () use ($refund, $reason): void {
            $snapshot = RefundRequest::query()->findOrFail($refund->id);
            Payment::query()->whereKey($snapshot->payment_id)->lockForUpdate()->firstOrFail();
            $order = Order::query()->lockForUpdate()->findOrFail($snapshot->order_id);
            $locked = RefundRequest::query()->lockForUpdate()->findOrFail($refund->id);
            if ($locked->status !== 'processing') {
                return;
            }
            $sellerId = (int) Store::query()->whereKey($order->store_id)->value('owner_id');
            $wallet = SellerWallet::query()->where('seller_id', $sellerId)->lockForUpdate()->firstOrFail();
            $balanceType = $locked->balance_type ?? 'available';
            if ($balanceType === 'pending') {
                $wallet->pending_balance += $locked->seller_amount;
            } else {
                $wallet->available_balance += $locked->seller_amount;
            }
            $wallet->save();
            SellerWalletTransaction::query()->create([
                'seller_id' => $sellerId, 'order_id' => $order->id,
                'transaction_type' => 'refund_return', 'amount' => $locked->seller_amount,
                'balance_type' => $balanceType, 'description' => $reason,
                'reference_id' => 'refund:'.$locked->id.':return',
            ]);
            $locked->update(['status' => 'failed', 'failure_reason' => $reason]);
        });
    }
}
