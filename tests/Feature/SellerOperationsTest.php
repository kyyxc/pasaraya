<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\Review;
use App\Models\SellerWallet;
use App\Models\SellerWalletTransaction;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellerOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_can_update_own_store_and_account(): void
    {
        $seller = User::factory()->seller()->create();
        $store = Store::factory()->create(['owner_id' => $seller->id]);

        $this->actingAs($seller)->put(route('seller.store.profile.update'), [
            'name' => 'Toko Baru', 'description' => 'Produk lokal', 'phone' => '081234567890', 'address' => 'Bandung',
        ])->assertRedirect();
        $this->actingAs($seller)->put(route('seller.account.update'), [
            'first_name' => 'Nama Baru', 'last_name' => 'Seller', 'email' => $seller->email, 'phone' => '081234567890',
        ])->assertRedirect();

        $this->assertSame('Toko Baru', $store->fresh()->name);
        $this->assertSame('Nama Baru', $seller->fresh()->first_name);
    }

    public function test_seller_can_reply_to_review_only_for_their_store(): void
    {
        [$seller, $store, $order, $item] = $this->orderWithProduct();
        $review = Review::query()->create(['user_id' => $order->buyer_id, 'order_item_id' => $item->id, 'rating' => 5, 'comment' => 'Bagus']);

        $this->actingAs($seller)->put(route('seller.reviews.reply', $review), ['seller_reply' => 'Terima kasih'])->assertRedirect();
        $this->assertSame('Terima kasih', $review->fresh()->seller_reply);

        $otherSeller = User::factory()->seller()->create();
        Store::factory()->create(['owner_id' => $otherSeller->id]);
        $this->actingAs($otherSeller)->put(route('seller.reviews.reply', $review), ['seller_reply' => 'Bukan toko saya'])->assertNotFound();
    }

    public function test_seller_can_save_tracking_and_other_seller_cannot(): void
    {
        [$seller, $store, $order] = $this->orderWithProduct(Order::STATUS_OUT_FOR_DELIVERY);
        Delivery::query()->create([
            'order_id' => $order->id, 'method' => Delivery::METHOD_SELLER_DELIVERY,
            'status' => Delivery::STATUS_OUT_FOR_DELIVERY, 'delivery_fee' => 0,
            'recipient_name' => $order->recipient_name, 'recipient_phone' => $order->recipient_phone,
        ]);

        $this->actingAs($seller)->put(route('seller.orders.delivery.update', $order), [
            'carrier' => 'Kurir Lokal', 'tracking_number' => 'TRK-12345', 'tracking_url' => 'https://tracking.example/TRK-12345',
        ])->assertRedirect();
        $this->assertDatabaseHas('deliveries', ['order_id' => $order->id, 'tracking_number' => 'TRK-12345']);

        $otherSeller = User::factory()->seller()->create();
        Store::factory()->create(['owner_id' => $otherSeller->id]);
        $this->actingAs($otherSeller)->put(route('seller.orders.delivery.update', $order), [
            'carrier' => 'Kurir Lain', 'tracking_number' => 'TRK-OTHER',
        ])->assertNotFound();
    }

    public function test_seller_cannot_change_the_buyers_selected_fulfillment_method(): void
    {
        [$seller, $store, $order] = $this->orderWithProduct(Order::STATUS_CONFIRMED, true);
        Delivery::query()->create([
            'order_id' => $order->id,
            'method' => Delivery::METHOD_PICKUP,
            'status' => Delivery::STATUS_PENDING,
            'delivery_fee' => 0,
            'pickup_location' => $store->address,
            'recipient_name' => $order->recipient_name,
            'recipient_phone' => $order->recipient_phone,
        ]);

        $this->actingAs($seller)
            ->patch(route('seller.orders.updateStatus', $order), ['status' => Order::STATUS_PROCESSING])
            ->assertRedirect();

        $this->assertSame(Delivery::STATUS_PREPARING, $order->delivery->fresh()->status);

        $this->actingAs($seller)
            ->patch(route('seller.orders.updateStatus', $order), ['status' => Order::STATUS_OUT_FOR_DELIVERY])
            ->assertSessionHasErrors('status');

        $this->assertSame(Order::STATUS_PROCESSING, $order->fresh()->status);
        $this->assertSame(Delivery::STATUS_PREPARING, $order->delivery->fresh()->status);

        $this->actingAs($seller)
            ->patch(route('seller.orders.updateStatus', $order), ['status' => Order::STATUS_READY_FOR_PICKUP])
            ->assertRedirect();

        $this->assertSame(Order::STATUS_READY_FOR_PICKUP, $order->fresh()->status);
        $this->assertSame(Delivery::STATUS_READY_FOR_PICKUP, $order->delivery->fresh()->status);
        $this->assertSame(Delivery::METHOD_PICKUP, $order->delivery->fresh()->method);
    }

    public function test_refund_requires_admin_review_and_provider_reference_to_complete_manual_refund(): void
    {
        [$seller, $store, $order, $item, $payment] = $this->orderWithProduct(Order::STATUS_COMPLETED, true);
        SellerWallet::query()->create(['seller_id' => $seller->id, 'available_balance' => 100000]);
        SellerWalletTransaction::query()->create([
            'seller_id' => $seller->id, 'order_id' => $order->id, 'transaction_type' => 'earning_migrated',
            'amount' => 100000, 'balance_type' => 'available', 'description' => 'Fixture saldo', 'reference_id' => 'fixture:refund:'.$seller->id,
        ]);

        $this->actingAs($seller)->post(route('seller.orders.refund-requests.store', $order), [
            'amount' => 50000, 'reason' => 'Barang rusak saat diterima',
        ])->assertRedirect();
        $refund = RefundRequest::query()->firstOrFail();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('admin.refunds.approve', $refund), ['mode' => 'manual'])->assertRedirect();
        $refund->refresh();
        $this->assertSame('processing', $refund->status);
        $this->assertSame(47500, $refund->seller_amount);

        $this->actingAs($admin)->post(route('admin.refunds.complete', $refund), ['provider_reference' => 'MANUAL-RFND-123'])->assertRedirect();
        $this->assertSame('completed', $refund->fresh()->status);
        $this->assertSame(52500, (int) SellerWallet::query()->where('seller_id', $seller->id)->value('available_balance'));
    }

    public function test_full_refund_marks_an_uncompleted_delivery_as_failed(): void
    {
        [$seller, $store, $order] = $this->orderWithProduct(Order::STATUS_PROCESSING, true);
        $delivery = Delivery::query()->create([
            'order_id' => $order->id,
            'method' => Delivery::METHOD_SELLER_DELIVERY,
            'status' => Delivery::STATUS_PREPARING,
            'delivery_fee' => $order->delivery_fee,
            'recipient_name' => $order->recipient_name,
            'recipient_phone' => $order->recipient_phone,
        ]);
        SellerWallet::query()->create(['seller_id' => $seller->id, 'available_balance' => 100000]);
        SellerWalletTransaction::query()->create([
            'seller_id' => $seller->id,
            'order_id' => $order->id,
            'transaction_type' => 'earning_migrated',
            'amount' => 100000,
            'balance_type' => 'available',
            'description' => 'Fixture saldo untuk refund penuh',
            'reference_id' => 'fixture:full-refund:'.$seller->id,
        ]);

        $this->actingAs($seller)->post(route('seller.orders.refund-requests.store', $order), [
            'amount' => 100000,
            'reason' => 'Pesanan dibatalkan sebelum diterima',
        ])->assertRedirect();
        $refund = RefundRequest::query()->firstOrFail();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->post(route('admin.refunds.approve', $refund), ['mode' => 'manual'])
            ->assertRedirect();
        $this->actingAs($admin)
            ->post(route('admin.refunds.complete', $refund), ['provider_reference' => 'MANUAL-RFND-FULL'])
            ->assertRedirect();

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(Delivery::STATUS_FAILED, $delivery->fresh()->status);
    }

    /** @return array{User, Store, Order, OrderItem, Payment} */
    private function orderWithProduct(string $status = Order::STATUS_COMPLETED, bool $paid = false): array
    {
        $seller = User::factory()->seller()->create();
        $buyer = User::factory()->buyer()->create();
        $store = Store::factory()->create(['owner_id' => $seller->id]);
        $product = Product::factory()->for($store)->create();
        $order = Order::query()->create([
            'order_number' => 'ORD-'.uniqid(), 'buyer_id' => $buyer->id, 'store_id' => $store->id,
            'status' => $status, 'subtotal' => 100000, 'delivery_fee' => 0, 'discount_amount' => 0,
            'total' => 100000, 'recipient_name' => 'Pembeli', 'recipient_phone' => '08123456789', 'delivery_address' => 'Alamat test',
        ]);
        $item = OrderItem::query()->create([
            'order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name,
            'unit_price' => 100000, 'quantity' => 1, 'subtotal' => 100000,
            'commission_base_amount' => 100000, 'commission_rate_basis_points' => 500,
            'platform_fee_amount' => 5000, 'seller_amount' => 95000,
        ]);
        $payment = Payment::query()->create([
            'order_id' => $order->id, 'method' => Payment::METHOD_BANK_TRANSFER, 'provider' => $paid ? Payment::PROVIDER_MANUAL : null,
            'amount' => 100000, 'seller_amount' => 95000, 'status' => $paid ? Payment::STATUS_PAID : Payment::STATUS_PENDING,
            'paid_at' => $paid ? now() : null,
        ]);

        return [$seller, $store, $order, $item, $payment];
    }
}
