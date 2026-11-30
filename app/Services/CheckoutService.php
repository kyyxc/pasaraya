<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public const DELIVERY_FEE = 25000;

    public const DISCOUNT_THRESHOLD = 300000;

    public const DISCOUNT_AMOUNT = 30000;

    /**
     * @param  array<int, array{product_id: int, qty: int}>  $items
     * @param  array{recipient_name: string, recipient_phone: string, delivery_address: string, buyer_note?: string|null}  $details
     * @return Collection<int, Order>
     */
    public function create(User $buyer, array $items, array $details): Collection
    {
        $quantities = collect($items)
            ->groupBy(fn (array $item): int => (int) $item['product_id'])
            ->map(fn (Collection $group): int => $group->sum(fn (array $item): int => (int) $item['qty']));

        $products = Product::query()
            ->whereIn('id', $quantities->keys()->all())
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

            if ($quantity > $product->stock) {
                throw ValidationException::withMessages([
                    'items' => "Stok {$product->name} tidak mencukupi.",
                ]);
            }
        }

        $groups = $quantities
            ->map(fn (int $quantity, int $productId): array => [
                'product' => $products->get($productId),
                'quantity' => $quantity,
            ])
            ->groupBy(fn (array $line): int => $line['product']->store_id);

        return DB::transaction(function () use ($buyer, $groups, $details): Collection {
            $orders = collect();

            foreach ($groups as $lines) {
                $subtotal = (float) $lines->sum(fn (array $line): float => (float) $line['product']->price * $line['quantity']);
                $deliveryFee = self::DELIVERY_FEE;
                $discount = $subtotal >= self::DISCOUNT_THRESHOLD ? self::DISCOUNT_AMOUNT : 0;
                $total = max(0, $subtotal + $deliveryFee - $discount);

                $order = Order::query()->create([
                    'order_number' => $this->generateOrderNumber(),
                    'buyer_id' => $buyer->id,
                    'store_id' => $lines->first()['product']->store_id,
                    'status' => Order::STATUS_PENDING_PAYMENT,
                    'subtotal' => $subtotal,
                    'delivery_fee' => $deliveryFee,
                    'discount_amount' => $discount,
                    'total' => $total,
                    'recipient_name' => $details['recipient_name'],
                    'recipient_phone' => $details['recipient_phone'],
                    'delivery_address' => $details['delivery_address'],
                    'buyer_note' => $details['buyer_note'] ?? null,
                ]);

                foreach ($lines as $line) {
                    /** @var Product $product */
                    $product = $line['product'];

                    $order->items()->create([
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'unit_price' => $product->price,
                        'quantity' => $line['quantity'],
                        'subtotal' => (float) $product->price * $line['quantity'],
                    ]);
                }

                $order->payment()->create([
                    'method' => Payment::METHOD_BANK_TRANSFER,
                    'provider' => Payment::PROVIDER_MANUAL,
                    'reference' => $this->generatePaymentReference(),
                    'amount' => $total,
                    'status' => Payment::STATUS_PENDING,
                ]);

                $orders->push($order);
            }

            return $orders;
        });
    }

    private function generateOrderNumber(): string
    {
        do {
            $number = 'PSR-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Order::query()->where('order_number', $number)->exists());

        return $number;
    }

    private function generatePaymentReference(): string
    {
        do {
            $reference = 'PAY-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));
        } while (Payment::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
