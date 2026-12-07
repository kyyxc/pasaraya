<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\InAppNotificationService;
use App\Services\InventoryReservationService;
use App\Services\MidtransPaymentService;
use App\Services\OrderFulfillmentService;
use App\Services\SellerWalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BuyerOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $orders = Order::query()
            ->where('buyer_id', $request->user()->id)
            ->with(['items.product.images', 'store', 'payment', 'delivery'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->through(fn (Order $order): array => $this->serializeOrder($order));

        return Inertia::render('Orders', [
            'orders' => $orders,
        ]);
    }

    public function show(Request $request, Order $order): Response
    {
        abort_unless($order->buyer_id === $request->user()->id, 404);

        $order->load(['items.product.images', 'store', 'payment', 'delivery']);

        return Inertia::render('User/OrderDetail', [
            'order' => $this->serializeOrder($order),
        ]);
    }

    public function confirmReceived(Request $request, Order $order, OrderFulfillmentService $fulfillment, SellerWalletService $wallets): RedirectResponse
    {
        $fulfillment->confirmReceivedByBuyer($order, (int) $request->user()->id, $wallets);

        return back()->with('success', 'Pesanan dikonfirmasi diterima.');
    }

    public function cancel(
        Request $request,
        Order $order,
        MidtransPaymentService $payments,
        InventoryReservationService $inventory,
        InAppNotificationService $notifications,
    ): RedirectResponse {
        abort_unless($order->buyer_id === $request->user()->id, 404);

        DB::transaction(function () use ($order, $payments, $inventory, $notifications): void {
            $payment = Payment::query()->where('order_id', $order->id)->lockForUpdate()->first();
            $lockedOrder = Order::query()->with('store.owner')->lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->status === Order::STATUS_CANCELLED) {
                return;
            }

            if (! $payment || $payment->status !== Payment::STATUS_PENDING || $lockedOrder->status !== Order::STATUS_PENDING_PAYMENT) {
                throw ValidationException::withMessages(['order' => 'Pesanan hanya dapat dibatalkan sebelum pembayaran berhasil.']);
            }

            $payments->cancelPendingPayment($payment);

            $payment->forceFill(['status' => Payment::STATUS_FAILED])->save();
            PaymentEvent::query()->firstOrCreate(
                ['event_key' => hash('sha256', 'buyer-cancel|'.$payment->id)],
                [
                    'payment_id' => $payment->id,
                    'status' => Payment::STATUS_FAILED,
                    'payload' => ['source' => 'buyer', 'order_id' => $lockedOrder->order_number],
                ],
            );

            $lockedOrder->status = Order::STATUS_CANCELLED;
            $lockedOrder->save();
            $inventory->releaseForCancelledOrder($lockedOrder);

            $notifications->buyerOrderStatusChanged($lockedOrder, Order::STATUS_CANCELLED);

            if ($lockedOrder->store?->owner) {
                $notifications->send(
                    $lockedOrder->store->owner,
                    'order',
                    'Pesanan dibatalkan',
                    "Pembeli membatalkan pesanan {$lockedOrder->order_number} sebelum pembayaran.",
                    'order',
                    $lockedOrder->id,
                );
            }
        });

        return back()->with('success', 'Pesanan berhasil dibatalkan dan stok dikembalikan.');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeOrder(Order $order): array
    {
        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'subtotal' => (float) $order->subtotal,
            'delivery_fee' => (float) $order->delivery_fee,
            'discount_amount' => (float) $order->discount_amount,
            'total' => (float) $order->total,
            'buyer_note' => $order->buyer_note,
            'recipient_name' => $order->recipient_name,
            'recipient_phone' => $order->recipient_phone,
            'delivery_address' => $order->delivery_address,
            'delivery' => $order->delivery ? [
                'method' => $order->delivery->method,
                'status' => $order->delivery->status,
                'pickup_location' => $order->delivery->pickup_location,
                'carrier' => $order->delivery->carrier,
                'tracking_number' => $order->delivery->tracking_number,
                'tracking_url' => $order->delivery->tracking_url,
                'shipped_at' => $order->delivery->shipped_at?->toISOString(),
            ] : null,
            'created_at' => $order->created_at?->toISOString(),
            'store' => [
                'id' => $order->store?->id,
                'name' => $order->store?->name ?? 'Toko Pasaraya',
                'slug' => $order->store?->slug,
            ],
            'items' => $order->items->map(fn (OrderItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'unit_price' => (float) $item->unit_price,
                'quantity' => (int) $item->quantity,
                'subtotal' => (float) $item->subtotal,
                'image' => $this->itemImage($item),
            ])->all(),
            'payment' => $order->payment ? [
                'id' => $order->payment->id,
                'reference' => $order->payment->reference,
                'transaction_reference' => $order->payment->transaction_reference,
                'method' => $order->payment->method,
                'provider' => $order->payment->provider,
                'amount' => (float) $order->payment->amount,
                'status' => $order->payment->status,
                'paid_at' => $order->payment->paid_at?->toISOString(),
                'payment_type' => $order->payment->payment_type,
                'can_pay' => $order->payment->status === Payment::STATUS_PENDING && $order->status === Order::STATUS_PENDING_PAYMENT,
            ] : null,
            'can_cancel' => $order->payment?->status === Payment::STATUS_PENDING && $order->status === Order::STATUS_PENDING_PAYMENT,
            'can_confirm_received' => in_array($order->payment?->status, [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED], true)
                && in_array($order->status, [Order::STATUS_READY_FOR_PICKUP, Order::STATUS_OUT_FOR_DELIVERY], true),
        ];
    }

    private function itemImage(OrderItem $item): string
    {
        $image = $item->product?->images->first()?->image;

        if (blank($image)) {
            return '/images/producs/image_1.webp';
        }

        if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://') || str_starts_with($image, '/')) {
            return $image;
        }

        return Storage::disk('public')->url($image);
    }
}
