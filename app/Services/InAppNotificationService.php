<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Order;
use App\Models\User;

class InAppNotificationService
{
    public function send(User $user, string $type, string $title, string $message, ?string $referenceType = null, ?int $referenceId = null): Notification
    {
        return Notification::query()->create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'is_read' => false,
            'created_at' => now(),
        ]);
    }

    public function buyerOrderStatusChanged(Order $order, string $status): void
    {
        $labels = [
            Order::STATUS_CONFIRMED => 'pembayaran dikonfirmasi',
            Order::STATUS_PROCESSING => 'sedang diproses penjual',
            Order::STATUS_READY_FOR_PICKUP => 'siap diambil',
            Order::STATUS_OUT_FOR_DELIVERY => 'sedang dikirim',
            Order::STATUS_COMPLETED => 'selesai',
            Order::STATUS_CANCELLED => 'dibatalkan',
        ];
        $buyer = $order->buyer;
        if (! $buyer) {
            return;
        }
        $statusLabel = $labels[$status] ?? str_replace('_', ' ', $status);

        $this->send(
            $buyer,
            'order',
            'Pembaruan pesanan',
            "Pesanan {$order->order_number} {$statusLabel}.",
            'order',
            $order->id,
        );
    }
}
