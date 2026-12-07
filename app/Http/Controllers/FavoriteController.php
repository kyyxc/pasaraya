<?php

namespace App\Http\Controllers;

use App\Models\Favorite;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class FavoriteController extends Controller
{
    public function index(Request $request): Response
    {
        $favorites = Favorite::query()
            ->where('user_id', $request->user()->id)
            ->with(['product.category', 'product.store', 'product.images'])
            ->latest()
            ->paginate(12)
            ->through(fn (Favorite $favorite): array => $this->serializeFavorite($favorite));

        return Inertia::render('User/Favorites', ['favorites' => $favorites]);
    }

    public function store(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->status === Product::STATUS_ACTIVE, 404);

        Favorite::query()->firstOrCreate([
            'user_id' => $request->user()->id,
            'product_id' => $product->id,
        ]);

        return back()->with('success', 'Produk ditambahkan ke favorit.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        Favorite::query()
            ->where('user_id', $request->user()->id)
            ->where('product_id', $product->id)
            ->delete();

        return back()->with('success', 'Produk dihapus dari favorit.');
    }

    /** @return array<string, mixed> */
    private function serializeFavorite(Favorite $favorite): array
    {
        $product = $favorite->product;
        $image = $product->images->first()?->image;
        if ($image && ! str_starts_with($image, 'http://') && ! str_starts_with($image, 'https://') && ! str_starts_with($image, '/')) {
            $image = Storage::disk('public')->url($image);
        }

        return [
            'id' => $favorite->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'description' => $product->description,
            'price' => (float) $product->price,
            'stock' => (int) $product->stock,
            'image' => $image ?: '/images/producs/image_1.webp',
            'category_name' => $product->category?->name,
            'store_name' => $product->store?->name,
            'store_slug' => $product->store?->slug,
        ];
    }
}
