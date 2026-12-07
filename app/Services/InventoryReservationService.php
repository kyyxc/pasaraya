<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class InventoryReservationService
{
    /**
     * Release stock reserved by checkout once, and only once, for an order.
     */
    public function releaseForCancelledOrder(Order $order): void
    {
        $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

        if ($lockedOrder->inventory_reserved_at === null || $lockedOrder->inventory_released_at !== null) {
            return;
        }

        $quantities = $lockedOrder->items()
            ->whereNotNull('product_id')
            ->selectRaw('product_id, SUM(quantity) as quantity')
            ->groupBy('product_id')
            ->orderBy('product_id')
            ->get();

        $products = Product::query()
            ->whereIn('id', $quantities->pluck('product_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($quantities as $line) {
            $product = $products->get($line->product_id);

            if ($product) {
                $product->forceFill(['stock' => $product->stock + (int) $line->quantity])->save();
            }
        }

        $lockedOrder->inventory_released_at = now();
        $lockedOrder->save();

        Delivery::query()
            ->where('order_id', $lockedOrder->id)
            ->whereIn('status', [Delivery::STATUS_PENDING, Delivery::STATUS_PREPARING])
            ->update([
                'status' => Delivery::STATUS_FAILED,
                'updated_at' => now(),
            ]);
    }

    /**
     * @param  array<int, array{product_id: int, qty: int}>  $items
     * @return array<int, int>
     */
    public function quantitiesByProduct(array $items): array
    {
        return collect($items)
            ->groupBy(fn (array $item): int => (int) $item['product_id'])
            ->map(fn ($group): int => (int) $group->sum(fn (array $item): int => (int) $item['qty']))
            ->all();
    }

    /** @param array<int, int> $quantities */
    public function lockAndValidate(array $quantities): Collection
    {
        $products = Product::query()
            ->whereIn('id', array_keys($quantities))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $stores = Store::query()
            ->whereIn('id', $products->pluck('store_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($quantities as $productId => $quantity) {
            $product = $products->get($productId);

            if (! $product) {
                throw ValidationException::withMessages([
                    'items' => "Produk dengan ID {$productId} tidak ditemukan.",
                ]);
            }

            if ($product->status !== Product::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'items' => "Produk {$product->name} tidak tersedia untuk dipesan.",
                ]);
            }

            if ($stores->get($product->store_id)?->status !== Store::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'items' => "Toko produk {$product->name} sedang tidak tersedia.",
                ]);
            }

            if ($quantity > $product->stock) {
                throw ValidationException::withMessages([
                    'items' => "Stok {$product->name} tidak mencukupi.",
                ]);
            }
        }

        return $products;
    }
}
