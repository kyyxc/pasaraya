<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\InAppNotificationService;
use App\Services\InventoryReservationService;
use App\Services\MidtransPaymentService;
use App\Services\SellerWalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransController extends Controller
{
    public function token(Request $request, Order $order, MidtransPaymentService $service): JsonResponse
    {
        abort_unless($order->buyer_id === $request->user()->id, 404);

        return response()->json($service->createSnapToken($order));
    }

    public function notification(
        Request $request,
        MidtransPaymentService $service,
        SellerWalletService $wallets,
        InventoryReservationService $inventory,
        InAppNotificationService $notifications,
    ): JsonResponse {
        $payload = $request->validate([
            'order_id' => ['required', 'string', 'max:100'],
            'status_code' => ['required', 'string'],
            'gross_amount' => ['required', 'numeric', 'min:0'],
            'signature_key' => ['required', 'string', 'size:128'],
            'transaction_status' => ['required', 'string'],
            'transaction_id' => ['nullable', 'string', 'max:100'],
            'payment_type' => ['nullable', 'string', 'max:80'],
            'fraud_status' => ['nullable', 'string'],
            'refund_key' => ['nullable', 'string', 'max:100'],
            'refund_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $service->handleNotification($payload, $wallets, $inventory, $notifications);

        return response()->json(['message' => 'Notification processed.']);
    }
}
