<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderFulfillmentService
{
    public function advanceForSeller(Order $order, Store $store, string $nextStatus): Order
    {
        return DB::transaction(function () use ($order, $store, $nextStatus): Order {
            $locked = Order::query()->lockForUpdate()->with('payment')->findOrFail($order->id);

            if ($locked->store_id !== $store->id) {
                abort(404);
            }

            if (! in_array($locked->payment?->status, [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED], true)) {
                throw ValidationException::withMessages(['status' => 'Pesanan hanya dapat diproses setelah pembayaran terkonfirmasi.']);
            }

            if ($locked->status === $nextStatus) {
                return $locked;
            }

            $allowedTransitions = [
                Order::STATUS_CONFIRMED => [Order::STATUS_PROCESSING],
                Order::STATUS_PROCESSING => [Order::STATUS_READY_FOR_PICKUP, Order::STATUS_OUT_FOR_DELIVERY],
            ];

            if (! in_array($nextStatus, $allowedTransitions[$locked->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'Tahapan pesanan tidak dapat dilewati atau diubah kembali.']);
            }

            $delivery = null;
            if (in_array($nextStatus, [
                Order::STATUS_PROCESSING,
                Order::STATUS_READY_FOR_PICKUP,
                Order::STATUS_OUT_FOR_DELIVERY,
            ], true)) {
                $delivery = Delivery::query()
                    ->where('order_id', $locked->id)
                    ->lockForUpdate()
                    ->first();

                $requiredMethod = match ($nextStatus) {
                    Order::STATUS_READY_FOR_PICKUP => Delivery::METHOD_PICKUP,
                    Order::STATUS_OUT_FOR_DELIVERY => Delivery::METHOD_SELLER_DELIVERY,
                    default => null,
                };
                if ($delivery && $requiredMethod !== null && $delivery->method !== $requiredMethod) {
                    throw ValidationException::withMessages([
                        'status' => 'Tahapan yang dipilih tidak sesuai dengan cara pemenuhan yang dipilih pembeli.',
                    ]);
                }
            }

            $locked->status = $nextStatus;
            $locked->save();

            if ($delivery) {
                $delivery->status = $nextStatus === Order::STATUS_PROCESSING
                    ? Delivery::STATUS_PREPARING
                    : $nextStatus;
                $delivery->save();
            } elseif (in_array($nextStatus, [Order::STATUS_READY_FOR_PICKUP, Order::STATUS_OUT_FOR_DELIVERY], true)) {
                $method = $nextStatus === Order::STATUS_READY_FOR_PICKUP
                    ? Delivery::METHOD_PICKUP
                    : Delivery::METHOD_SELLER_DELIVERY;

                $locked->delivery()->create([
                    'method' => $method,
                    'status' => $nextStatus,
                    'delivery_fee' => $locked->delivery_fee,
                    'pickup_location' => $method === Delivery::METHOD_PICKUP ? $store->address : null,
                    'delivery_address' => $locked->delivery_address,
                    'recipient_name' => $locked->recipient_name,
                    'recipient_phone' => $locked->recipient_phone,
                    'delivery_notes' => $locked->buyer_note,
                ]);
            }

            return $locked;
        });
    }

    public function confirmReceivedByBuyer(Order $order, int $buyerId, SellerWalletService $wallets): Order
    {
        return DB::transaction(function () use ($order, $buyerId, $wallets): Order {
            $locked = Order::query()->lockForUpdate()->with('payment')->findOrFail($order->id);

            if ($locked->buyer_id !== $buyerId) {
                abort(404);
            }

            if ($locked->status === Order::STATUS_COMPLETED) {
                return $locked;
            }

            if (! in_array($locked->payment?->status, [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED], true) || ! in_array($locked->status, [Order::STATUS_READY_FOR_PICKUP, Order::STATUS_OUT_FOR_DELIVERY], true)) {
                throw ValidationException::withMessages(['order' => 'Pesanan belum siap dikonfirmasi diterima.']);
            }

            $locked->status = Order::STATUS_COMPLETED;
            $locked->completed_at = now();
            $locked->save();

            Delivery::query()->where('order_id', $locked->id)->update([
                'status' => Delivery::STATUS_COMPLETED,
                'handed_over_at' => now(),
                'updated_at' => now(),
            ]);

            $wallets->releaseCompletedOrder($locked);

            return $locked;
        });
    }
}
