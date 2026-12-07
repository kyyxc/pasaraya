<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    public function store(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'order_item_id' => ['required', 'integer', 'exists:order_items,id'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $product, $validated): void {
            $item = OrderItem::query()
                ->whereKey($validated['order_item_id'])
                ->where('product_id', $product->id)
                ->whereHas('order', function ($query) use ($request) {
                    $query->where('buyer_id', $request->user()->id)
                        ->where('status', Order::STATUS_COMPLETED)
                        ->whereHas('payment', fn ($payment) => $payment->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED]));
                })
                ->lockForUpdate()
                ->first();

            if (! $item) {
                throw ValidationException::withMessages([
                    'order_item_id' => 'Ulasan hanya dapat diberikan untuk produk dari pesanan Anda yang sudah selesai dan dibayar.',
                ]);
            }

            if ($item->review()->exists()) {
                throw ValidationException::withMessages([
                    'order_item_id' => 'Produk dari pesanan ini sudah Anda ulas.',
                ]);
            }

            Review::query()->create([
                'user_id' => $request->user()->id,
                'order_item_id' => $item->id,
                'rating' => $validated['rating'],
                'comment' => $validated['comment'] ?? null,
            ]);
        });

        return back()->with('success', 'Terima kasih, ulasan Anda berhasil dikirim.');
    }
}
