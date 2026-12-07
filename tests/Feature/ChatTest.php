<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_and_seller_can_exchange_persisted_messages(): void
    {
        $buyer = User::factory()->buyer()->create();
        $seller = User::factory()->seller()->create();
        $store = Store::factory()->create(['owner_id' => $seller->id]);
        $product = Product::factory()->for($store)->create();

        $this->actingAs($buyer)->post(route('products.chat', $product))
            ->assertRedirect(route('chat'));

        $conversation = Conversation::query()->firstOrFail();

        $this->actingAs($buyer)->post(route('chat.messages.store', $conversation), [
            'content' => 'Apakah produk ini tersedia?',
        ])->assertRedirect();

        $buyerMessage = Message::query()->firstOrFail();
        $this->assertSame($buyer->id, $buyerMessage->sender_id);
        $this->assertSame('Apakah produk ini tersedia?', $buyerMessage->content);
        $this->assertNotNull($conversation->fresh()->last_message_at);

        $this->actingAs($seller)->get(route('seller.chat'))->assertOk();
        $this->assertNotNull($buyerMessage->fresh()->read_at);

        $this->actingAs($seller)->post(route('chat.messages.store', $conversation), [
            'content' => 'Ya, masih tersedia.',
        ])->assertRedirect();

        $this->actingAs($buyer)->get(route('chat'))->assertOk();

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_id' => $seller->id,
            'content' => 'Ya, masih tersedia.',
            'is_read' => true,
        ]);
    }

    public function test_buyer_cannot_send_message_to_another_buyers_conversation(): void
    {
        $buyer = User::factory()->buyer()->create();
        $otherBuyer = User::factory()->buyer()->create();
        $seller = User::factory()->seller()->create();
        $store = Store::factory()->create(['owner_id' => $seller->id]);
        $product = Product::factory()->for($store)->create();
        $conversation = Conversation::query()->create([
            'buyer_id' => $otherBuyer->id,
            'store_id' => $store->id,
            'product_id' => $product->id,
        ]);

        $this->actingAs($buyer)->post(route('chat.messages.store', $conversation), [
            'content' => 'Pesan yang tidak seharusnya terkirim.',
        ])->assertNotFound();

        $this->assertDatabaseCount('messages', 0);
    }
}
