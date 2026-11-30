<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class BuyerOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $orders = Order::query()
            ->where('buyer_id', $request->user()->id)
            ->with(['items.product.images', 'store', 'payment'])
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

        $order->load(['items.product.images', 'store', 'payment']);

        return Inertia::render('User/OrderDetail', [
            'order' => $this->serializeOrder($order),
        ]);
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
            ] : null,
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
