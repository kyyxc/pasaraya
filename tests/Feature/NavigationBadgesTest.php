<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class NavigationBadgesTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_sees_unpaid_order_and_unread_message_counts(): void
    {
        $buyer = User::factory()->buyer()->create();
        $store = Store::factory()->create();
        $product = Product::factory()->for($store)->create();
        $order = Order::query()->create([
            'order_number' => 'ORD-'.fake()->unique()->numerify('########'),
            'buyer_id' => $buyer->id,
            'store_id' => $store->id,
            'status' => Order::STATUS_PENDING_PAYMENT,
            'subtotal' => 10000,
            'delivery_fee' => 0,
            'discount_amount' => 0,
            'total' => 10000,
            'recipient_name' => 'Pembeli',
            'recipient_phone' => '081234567890',
            'delivery_address' => 'Alamat test',
        ]);
        Payment::query()->create([
            'order_id' => $order->id,
            'method' => Payment::METHOD_BANK_TRANSFER,
            'provider' => Payment::PROVIDER_MIDTRANS,
            'amount' => 10000,
            'status' => Payment::STATUS_PENDING,
        ]);
        $conversation = Conversation::query()->create([
            'buyer_id' => $buyer->id,
            'store_id' => $store->id,
            'product_id' => $product->id,
        ]);
        Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_id' => $store->owner_id,
            'message_type' => 'text',
            'content' => 'Pesan baru',
            'is_read' => false,
        ]);

        $this->actingAs($buyer)->get('/products')
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->where('navigation_badges.unpaid_orders', 1)
                ->where('navigation_badges.unread_messages', 1));
    }

    public function test_seller_sees_unread_message_count_without_buyer_order_count(): void
    {
        $seller = User::factory()->seller()->create();
        $store = Store::factory()->create(['owner_id' => $seller->id]);
        $buyer = User::factory()->buyer()->create();
        $conversation = Conversation::query()->create([
            'buyer_id' => $buyer->id,
            'store_id' => $store->id,
        ]);
        Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_id' => $buyer->id,
            'message_type' => 'text',
            'content' => 'Pertanyaan produk',
            'is_read' => false,
        ]);

        $this->actingAs($seller)->get('/seller/dashboard')
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->where('navigation_badges.unpaid_orders', 0)
                ->where('navigation_badges.unread_messages', 1));
    }
}
