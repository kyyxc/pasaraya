<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Store;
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

    public function __construct(
        private readonly PlatformCommissionService $commissions,
        private readonly InventoryReservationService $inventory,
    ) {}

    /**
     * @param  array<int, array{product_id: int, qty: int}>  $items
     * @param  array{recipient_name: string, recipient_phone: string, delivery_address?: string|null, buyer_note?: string|null, fulfillment: array<int, string>}  $details
     * @return Collection<int, Order>
     */
    public function create(User $buyer, array $items, array $details): Collection
    {
        $quantities = $this->inventory->quantitiesByProduct($items);

        return DB::transaction(function () use ($buyer, $quantities, $details): Collection {
            $products = $this->inventory->lockAndValidate($quantities);
            $groups = collect($quantities)
                ->map(fn (int $quantity, int $productId): array => [
                    'product' => $products->get($productId),
                    'quantity' => $quantity,
                ])
                ->groupBy(fn (array $line): int => $line['product']->store_id);
            $requestedProductIds = array_map('intval', array_keys($details['fulfillment']));
            $expectedProductIds = array_map('intval', array_keys($quantities));
            sort($requestedProductIds);
            sort($expectedProductIds);

            if ($requestedProductIds !== $expectedProductIds) {
                throw ValidationException::withMessages([
                    'fulfillment' => 'Pilih cara pemenuhan untuk setiap produk di keranjang.',
                ]);
            }

            $storeAddresses = Store::query()
                ->whereIn('id', $groups->keys())
                ->pluck('address', 'id');
            $orders = collect();

            foreach ($groups as $lines) {
                $fulfillmentMethods = $lines
                    ->map(fn (array $line): ?string => $details['fulfillment'][$line['product']->id] ?? null)
                    ->unique();

                if ($fulfillmentMethods->count() !== 1) {
                    throw ValidationException::withMessages([
                        'fulfillment' => 'Pilih satu cara pemenuhan untuk semua produk dari toko yang sama.',
                    ]);
                }

                $fulfillmentMethod = $fulfillmentMethods->first();
                if (! in_array($fulfillmentMethod, [Delivery::METHOD_PICKUP, Delivery::METHOD_SELLER_DELIVERY], true)) {
                    throw ValidationException::withMessages([
                        'fulfillment' => 'Cara pemenuhan pesanan tidak valid.',
                    ]);
                }

                $storeId = (int) $lines->first()['product']->store_id;
                $pickupLocation = $storeAddresses->get($storeId);
                if ($fulfillmentMethod === Delivery::METHOD_PICKUP && blank($pickupLocation)) {
                    throw ValidationException::withMessages([
                        'fulfillment' => 'Toko ini belum mencantumkan alamat untuk pengambilan.',
                    ]);
                }

                $deliveryAddress = $fulfillmentMethod === Delivery::METHOD_SELLER_DELIVERY
                    ? ($details['delivery_address'] ?? null)
                    : null;
                if ($fulfillmentMethod === Delivery::METHOD_SELLER_DELIVERY && blank($deliveryAddress)) {
                    throw ValidationException::withMessages([
                        'delivery_address' => 'Alamat pengiriman wajib diisi untuk pesanan yang diantar.',
                    ]);
                }

                $subtotal = (int) $lines->sum(fn (array $line): int => (int) round((float) $line['product']->price) * $line['quantity']);
                $deliveryFee = $fulfillmentMethod === Delivery::METHOD_PICKUP ? 0 : self::DELIVERY_FEE;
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
                    'delivery_address' => $deliveryAddress,
                    'buyer_note' => $details['buyer_note'] ?? null,
                    'inventory_reserved_at' => now(),
                ]);

                $order->delivery()->create([
                    'method' => $fulfillmentMethod,
                    'status' => Delivery::STATUS_PENDING,
                    'delivery_fee' => $deliveryFee,
                    'pickup_location' => $fulfillmentMethod === Delivery::METHOD_PICKUP ? $pickupLocation : null,
                    'delivery_address' => $deliveryAddress,
                    'recipient_name' => $details['recipient_name'],
                    'recipient_phone' => $details['recipient_phone'],
                    'delivery_notes' => $details['buyer_note'] ?? null,
                ]);

                $remainingDiscount = $discount;
                $commissionBaseTotal = 0;
                $platformFeeTotal = 0;
                $sellerAmountTotal = 0;

                foreach ($lines->values() as $index => $line) {
                    /** @var Product $product */
                    $product = $line['product'];
                    $lineSubtotal = (int) round((float) $product->price) * $line['quantity'];
                    $lineDiscount = $index === $lines->count() - 1
                        ? $remainingDiscount
                        : ($subtotal > 0 ? intdiv($discount * $lineSubtotal, $subtotal) : 0);
                    $remainingDiscount -= $lineDiscount;
                    $commissionBase = max(0, $lineSubtotal - $lineDiscount);
                    $rateBasisPoints = min(10000, max(0, $this->commissions->rateFor($product)));
                    $platformFee = intdiv(($commissionBase * $rateBasisPoints) + 5000, 10000);
                    $sellerAmount = $commissionBase - $platformFee;
                    $commissionBaseTotal += $commissionBase;
                    $platformFeeTotal += $platformFee;
                    $sellerAmountTotal += $sellerAmount;

                    $order->items()->create([
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'unit_price' => $product->price,
                        'quantity' => $line['quantity'],
                        'subtotal' => $lineSubtotal,
                        'commission_base_amount' => $commissionBase,
                        'commission_rate_basis_points' => $rateBasisPoints,
                        'platform_fee_amount' => $platformFee,
                        'seller_amount' => $sellerAmount,
                    ]);

                    $product->forceFill(['stock' => $product->stock - $line['quantity']])->save();
                }

                $order->payment()->create([
                    'method' => Payment::METHOD_BANK_TRANSFER,
                    'provider' => Payment::PROVIDER_MANUAL,
                    'reference' => $this->generatePaymentReference(),
                    'amount' => $total,
                    'commission_base_amount' => $commissionBaseTotal,
                    'commission_rate_basis_points' => $commissionBaseTotal > 0 ? (int) round($platformFeeTotal * 10000 / $commissionBaseTotal) : 0,
                    'platform_fee_amount' => $platformFeeTotal,
                    'seller_amount' => $sellerAmountTotal,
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
