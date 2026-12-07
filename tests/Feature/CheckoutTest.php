<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_checkout_or_view_orders(): void
    {
        $product = Product::factory()->create();

        $this->post('/checkout', $this->payload([$this->item($product->id)]))
            ->assertRedirect(route('login'));
        $this->get('/orders')->assertRedirect(route('login'));

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_seller_is_redirected_away_from_checkout_pages(): void
    {
        $seller = User::factory()->seller()->create();

        $this->actingAs($seller)->get('/checkout')
            ->assertRedirect(route('seller.dashboard'));
        $this->actingAs($seller)->get('/orders')
            ->assertRedirect(route('seller.dashboard'));
    }

    public function test_buyer_can_open_checkout_page(): void
    {
        $buyer = User::factory()->buyer()->create();

        $this->actingAs($buyer)->get('/checkout')
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Checkout', false)
                ->where('deliveryFee', 25000)
                ->where('discountThreshold', 300000)
                ->where('discountAmount', 30000));
    }

    public function test_empty_cart_is_rejected(): void
    {
        $buyer = User::factory()->buyer()->create();

        $this->actingAs($buyer)->post('/checkout', $this->payload([]))
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_recipient_fields_are_required(): void
    {
        $buyer = User::factory()->buyer()->create();
        $product = Product::factory()->create();

        $this->actingAs($buyer)->post('/checkout', $this->payload(
            [$this->item($product->id)],
            ['recipient_name' => '', 'recipient_phone' => '', 'delivery_address' => ''],
        ))->assertSessionHasErrors(['recipient_name', 'recipient_phone']);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_delivery_checkout_requires_a_delivery_address(): void
    {
        $buyer = User::factory()->buyer()->create();
        $product = Product::factory()->create(['stock' => 5]);

        $this->actingAs($buyer)->post('/checkout', $this->payload(
            [$this->item($product->id)],
            ['delivery_address' => null],
        ))->assertSessionHasErrors('delivery_address');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_out_of_stock_product_is_rejected_without_creating_orders(): void
    {
        $buyer = User::factory()->buyer()->create();
        $product = Product::factory()->create([
            'name' => 'Produk Langka',
            'price' => 50000,
            'stock' => 2,
        ]);

        $this->actingAs($buyer)->post('/checkout', $this->payload([
            $this->item($product->id, 3),
        ]))->assertSessionHasErrors([
            'items' => 'Stok Produk Langka tidak mencukupi.',
        ]);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_checkout_rejects_products_from_a_suspended_store(): void
    {
        $buyer = User::factory()->buyer()->create();
        $store = Store::factory()->create(['status' => Store::STATUS_SUSPENDED]);
        $product = Product::factory()->for($store)->create(['stock' => 3]);

        $this->actingAs($buyer)->post('/checkout', $this->payload([
            $this->item($product->id),
        ]))->assertSessionHasErrors([
            'items' => "Toko produk {$product->name} sedang tidak tersedia.",
        ]);

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(3, $product->fresh()->stock);
    }

    public function test_prices_are_recalculated_from_database_and_discount_is_applied(): void
    {
        $buyer = User::factory()->buyer()->create();
        $product = Product::factory()->create(['price' => 300000, 'stock' => 5]);

        $this->actingAs($buyer)->post('/checkout', $this->payload([
            $this->item($product->id, 1) + ['price' => 1],
        ]))->assertRedirect(route('orders.index'));

        $order = Order::query()->firstOrFail();

        $this->assertSame(300000.0, (float) $order->subtotal);
        $this->assertSame(25000.0, (float) $order->delivery_fee);
        $this->assertSame(30000.0, (float) $order->discount_amount);
        $this->assertSame(295000.0, (float) $order->total);
        $this->assertSame(295000.0, (float) $order->payment->amount);
        $this->assertSame(4, $product->fresh()->stock);
        $this->assertNotNull($order->inventory_reserved_at);
    }

    public function test_checkout_creates_one_pending_order_and_payment_per_store(): void
    {
        $buyer = User::factory()->buyer()->create();
        $firstStore = Store::factory()->create();
        $secondStore = Store::factory()->create();
        $firstProduct = Product::factory()->for($firstStore)->create(['price' => 100000, 'stock' => 5]);
        $secondProduct = Product::factory()->for($secondStore)->create(['price' => 75000, 'stock' => 5]);

        $this->actingAs($buyer)->post('/checkout', $this->payload([
            $this->item($firstProduct->id),
            $this->item($secondProduct->id, 2),
        ]))->assertRedirect(route('orders.index'));

        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseCount('order_items', 2);
        $this->assertDatabaseCount('payments', 2);

        $orders = Order::query()->orderBy('id')->get();
        $this->assertSame(125000.0, (float) $orders[0]->total);
        $this->assertSame(175000.0, (float) $orders[1]->total);
        $this->assertSame(300000.0, (float) $orders->sum('total'));

        foreach ($orders as $order) {
            $this->assertSame($buyer->id, $order->buyer_id);
            $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->status);
            $this->assertSame(Payment::STATUS_PENDING, $order->payment->status);
            $this->assertNotNull($order->payment->reference);
            $this->assertSame((float) $order->total, (float) $order->payment->amount);
        }

        $this->assertTrue($orders->pluck('store_id')->contains($firstStore->id));
        $this->assertTrue($orders->pluck('store_id')->contains($secondStore->id));
        $this->assertSame(4, $firstProduct->fresh()->stock);
        $this->assertSame(3, $secondProduct->fresh()->stock);
    }

    public function test_buyer_can_choose_pickup_for_one_store_and_delivery_for_another(): void
    {
        $buyer = User::factory()->buyer()->create();
        $pickupStore = Store::factory()->create(['address' => 'Jl. Pickup No. 1, Bandung']);
        $deliveryStore = Store::factory()->create();
        $pickupProduct = Product::factory()->for($pickupStore)->create(['price' => 100000, 'stock' => 5]);
        $deliveryProduct = Product::factory()->for($deliveryStore)->create(['price' => 75000, 'stock' => 5]);

        $this->actingAs($buyer)->post('/checkout', $this->payload([
            $this->item($pickupProduct->id),
            $this->item($deliveryProduct->id),
        ], [
            'fulfillment' => [
                $pickupProduct->id => Delivery::METHOD_PICKUP,
                $deliveryProduct->id => Delivery::METHOD_SELLER_DELIVERY,
            ],
        ]))->assertRedirect(route('orders.index'));

        $pickupOrder = Order::query()->where('store_id', $pickupStore->id)->firstOrFail();
        $deliveryOrder = Order::query()->where('store_id', $deliveryStore->id)->firstOrFail();

        $this->assertSame(0.0, (float) $pickupOrder->delivery_fee);
        $this->assertSame(100000.0, (float) $pickupOrder->total);
        $this->assertSame(Delivery::METHOD_PICKUP, $pickupOrder->delivery->method);
        $this->assertSame($pickupStore->address, $pickupOrder->delivery->pickup_location);
        $this->assertNull($pickupOrder->delivery_address);
        $this->actingAs($buyer)->get("/orders/{$pickupOrder->id}")
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->where('order.delivery.method', Delivery::METHOD_PICKUP)
                ->where('order.delivery.pickup_location', $pickupStore->address));

        $this->assertSame(25000.0, (float) $deliveryOrder->delivery_fee);
        $this->assertSame(100000.0, (float) $deliveryOrder->total);
        $this->assertSame(Delivery::METHOD_SELLER_DELIVERY, $deliveryOrder->delivery->method);
        $this->assertSame('Jl. Mawar No. 12, Bandung', $deliveryOrder->delivery_address);
    }

    public function test_pickup_checkout_does_not_require_a_delivery_address(): void
    {
        $buyer = User::factory()->buyer()->create();
        $product = Product::factory()->create(['price' => 50000, 'stock' => 5]);

        $this->actingAs($buyer)->post('/checkout', $this->payload(
            [$this->item($product->id)],
            [
                'fulfillment' => [$product->id => Delivery::METHOD_PICKUP],
                'delivery_address' => null,
            ],
        ))->assertRedirect(route('orders.index'));

        $order = Order::query()->firstOrFail();

        $this->assertSame(0.0, (float) $order->delivery_fee);
        $this->assertSame(50000.0, (float) $order->total);
        $this->assertNull($order->delivery_address);
        $this->assertSame(Delivery::METHOD_PICKUP, $order->delivery->method);
        $this->assertNull($order->delivery->delivery_address);
    }

    public function test_checkout_rejects_different_fulfillment_choices_for_products_from_the_same_store(): void
    {
        $buyer = User::factory()->buyer()->create();
        $store = Store::factory()->create();
        $firstProduct = Product::factory()->for($store)->create(['stock' => 5]);
        $secondProduct = Product::factory()->for($store)->create(['stock' => 5]);

        $this->actingAs($buyer)->post('/checkout', $this->payload([
            $this->item($firstProduct->id),
            $this->item($secondProduct->id),
        ], [
            'fulfillment' => [
                $firstProduct->id => Delivery::METHOD_PICKUP,
                $secondProduct->id => Delivery::METHOD_SELLER_DELIVERY,
            ],
        ]))->assertSessionHasErrors('fulfillment');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('deliveries', 0);
    }

    public function test_checkout_rejects_a_missing_fulfillment_choice_for_a_cart_product(): void
    {
        $buyer = User::factory()->buyer()->create();
        $firstProduct = Product::factory()->create(['stock' => 5]);
        $secondProduct = Product::factory()->create(['stock' => 5]);

        $this->actingAs($buyer)->post('/checkout', $this->payload([
            $this->item($firstProduct->id),
            $this->item($secondProduct->id),
        ], [
            'fulfillment' => [$firstProduct->id => Delivery::METHOD_PICKUP],
        ]))->assertSessionHasErrors('fulfillment');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('deliveries', 0);
    }

    public function test_buyer_can_view_own_order_but_not_another_buyers_order(): void
    {
        $buyer = User::factory()->buyer()->create();
        $otherBuyer = User::factory()->buyer()->create();
        $product = Product::factory()->create(['price' => 50000, 'stock' => 5]);

        $this->actingAs($buyer)->post('/checkout', $this->payload([
            $this->item($product->id, 2),
        ]))->assertRedirect(route('orders.index'));

        $order = Order::query()->firstOrFail();

        $this->actingAs($buyer)->get("/orders/{$order->id}")
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('User/OrderDetail', false)
                ->where('order.id', $order->id)
                ->where('order.total', 125000)
                ->has('order.items', 1));

        $this->actingAs($otherBuyer)->get("/orders/{$order->id}")
            ->assertNotFound();
    }

    public function test_duplicate_items_are_combined_before_stock_validation(): void
    {
        $buyer = User::factory()->buyer()->create();
        $product = Product::factory()->create(['price' => 50000, 'stock' => 3]);

        $this->actingAs($buyer)->post('/checkout', $this->payload([
            $this->item($product->id, 2),
            $this->item($product->id, 2),
        ]))->assertSessionHasErrors('items');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_buyer_only_sees_own_orders_in_list(): void
    {
        $buyer = User::factory()->buyer()->create();
        $otherBuyer = User::factory()->buyer()->create();
        $product = Product::factory()->create(['price' => 50000, 'stock' => 5]);

        $this->actingAs($buyer)->post('/checkout', $this->payload([
            $this->item($product->id),
        ]))->assertRedirect(route('orders.index'));

        $buyerOrder = Order::query()->where('buyer_id', $buyer->id)->firstOrFail();

        $this->actingAs($otherBuyer)->post('/checkout', $this->payload([
            $this->item($product->id),
        ]))->assertRedirect(route('orders.index'));

        $this->actingAs($buyer)->get('/orders')
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Orders', false)
                ->has('orders.data', 1)
                ->where('orders.data.0.order_number', $buyerOrder->order_number));
    }

    /**
     * @param  array<int, array{product_id: int, qty: int}>  $items
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $items, array $overrides = []): array
    {
        return array_merge([
            'items' => $items,
            'fulfillment' => collect($items)
                ->mapWithKeys(fn (array $item): array => [$item['product_id'] => Delivery::METHOD_SELLER_DELIVERY])
                ->all(),
            'recipient_name' => 'Budi Santoso',
            'recipient_phone' => '081234567890',
            'delivery_address' => 'Jl. Mawar No. 12, Bandung',
            'buyer_note' => null,
        ], $overrides);
    }

    /**
     * @return array{product_id: int, qty: int}
     */
    private function item(int $productId, int $quantity = 1): array
    {
        return ['product_id' => $productId, 'qty' => $quantity];
    }
}
