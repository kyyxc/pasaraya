<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SellerReviewController extends Controller
{
    public function index(Request $request): Response
    {
        $store = Store::query()->where('owner_id', $request->user()->id)->first();
        $reviews = $store
            ? Review::query()->whereHas('orderItem.product', fn ($query) => $query->where('store_id', $store->id))
                ->with(['user:id,first_name,last_name', 'orderItem:id,order_id,product_id,product_name', 'orderItem.order:id,order_number'])
                ->latest()->paginate(15)->withQueryString()
            : null;

        return Inertia::render('Seller/SellerReviews', [
            'store' => $store ? ['id' => $store->id, 'name' => $store->name] : null,
            'reviews' => $reviews ? $reviews->through(fn (Review $review) => [
                'id' => $review->id,
                'rating' => $review->rating,
                'comment' => $review->comment,
                'seller_reply' => $review->seller_reply,
                'seller_replied_at' => $review->seller_replied_at?->toISOString(),
                'product_name' => $review->orderItem?->product_name,
                'order_number' => $review->orderItem?->order?->order_number,
                'buyer_name' => trim(($review->user?->first_name ?? '').' '.($review->user?->last_name ?? '')) ?: 'Pembeli',
                'created_at' => $review->created_at?->toISOString(),
            ]) : ['data' => [], 'links' => [], 'total' => 0],
        ]);
    }

    public function reply(Request $request, Review $review): RedirectResponse
    {
        $store = Store::query()->where('owner_id', $request->user()->id)->firstOrFail();
        abort_unless($review->orderItem?->product?->store_id === $store->id, 404);
        $validated = $request->validate(['seller_reply' => ['required', 'string', 'max:2000']]);

        DB::transaction(function () use ($review, $validated): void {
            $locked = Review::query()->lockForUpdate()->findOrFail($review->id);
            $locked->seller_reply = trim($validated['seller_reply']);
            $locked->seller_replied_at = now();
            $locked->save();
        });

        return back()->with('success', 'Balasan ulasan tersimpan.');
    }
}
