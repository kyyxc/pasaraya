<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class ProductReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_can_review_a_paid_completed_purchase_and_see_aggregate_rating(): void
    {
        [$buyer, $product, $orderItem] = $this->completedPurchase();

        $this->actingAs($buyer)->post(route('products.reviews.store', $product), [
            'order_item_id' => $orderItem->id,
            'rating' => 4,
            'comment' => 'Produk sesuai deskripsi dan dikemas dengan baik.',
        ])->assertRedirect();

        $this->assertDatabaseHas('reviews', [
            'user_id' => $buyer->id,
            'order_item_id' => $orderItem->id,
            'rating' => 4,
            'comment' => 'Produk sesuai deskripsi dan dikemas dengan baik.',
        ]);

        $this->actingAs($buyer)->get(route('products.show', $product))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('ProductDetail', false)
                ->where('product.rating', 4)
                ->where('product.review_count', 1)
                ->has('product.reviews', 1)
                ->has('reviewable_items', 0));
    }

    public function test_buyer_cannot_review_another_buyers_purchase(): void
    {
        [$owner, $product, $orderItem] = $this->completedPurchase();
        $otherBuyer = User::factory()->buyer()->create();

        $this->actingAs($otherBuyer)->post(route('products.reviews.store', $product), [
            'order_item_id' => $orderItem->id,
            'rating' => 5,
            'comment' => 'Ulasan tidak berhak.',
        ])->assertSessionHasErrors('order_item_id');

        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_buyer_can_only_review_a_purchase_once(): void
    {
        [$buyer, $product, $orderItem] = $this->completedPurchase();
        Review::query()->create([
            'user_id' => $buyer->id,
            'order_item_id' => $orderItem->id,
            'rating' => 5,
            'comment' => 'Ulasan pertama.',
        ]);

        $this->actingAs($buyer)->post(route('products.reviews.store', $product), [
            'order_item_id' => $orderItem->id,
            'rating' => 1,
            'comment' => 'Ulasan duplikat.',
        ])->assertSessionHasErrors('order_item_id');

        $this->assertDatabaseCount('reviews', 1);
    }

    public function test_invalid_rating_is_rejected(): void
    {
        [$buyer, $product, $orderItem] = $this->completedPurchase();

        $this->actingAs($buyer)->post(route('products.reviews.store', $product), [
            'order_item_id' => $orderItem->id,
            'rating' => 6,
            'comment' => 'Rating di luar rentang.',
        ])->assertSessionHasErrors('rating');

        $this->assertDatabaseCount('reviews', 0);
    }

    /** @return array{User, Product, OrderItem} */
    private function completedPurchase(): array
    {
        $buyer = User::factory()->buyer()->create();
        $product = Product::factory()->create();
        $order = Order::query()->create([
            'order_number' => 'ORD-'.fake()->unique()->numerify('########'),
            'buyer_id' => $buyer->id,
            'store_id' => $product->store_id,
            'status' => Order::STATUS_COMPLETED,
            'subtotal' => 25000,
            'delivery_fee' => 0,
            'discount_amount' => 0,
            'total' => 25000,
            'recipient_name' => 'Pembeli Test',
            'recipient_phone' => '081234567890',
            'delivery_address' => 'Alamat test',
            'completed_at' => now(),
        ]);
        Payment::query()->create([
            'order_id' => $order->id,
            'method' => 'bank_transfer',
            'provider' => 'midtrans',
            'amount' => 25000,
            'status' => Payment::STATUS_PAID,
            'paid_at' => now(),
        ]);
        $orderItem = OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 25000,
            'quantity' => 1,
            'subtotal' => 25000,
        ]);

        return [$buyer, $product, $orderItem];
    }
}
