<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Notification;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuyerManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_can_save_and_remove_a_favorite_product(): void
    {
        $buyer = User::factory()->buyer()->create();
        $product = Product::factory()->create();

        $this->actingAs($buyer)->post(route('favorites.store', $product))->assertRedirect();
        $this->assertDatabaseHas('favorites', ['user_id' => $buyer->id, 'product_id' => $product->id]);

        $this->actingAs($buyer)->get(route('favorites.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('User/Favorites', false)->where('favorites.total', 1));

        $this->actingAs($buyer)->delete(route('favorites.destroy', $product))->assertRedirect();
        $this->assertDatabaseMissing('favorites', ['user_id' => $buyer->id, 'product_id' => $product->id]);
    }

    public function test_buyer_addresses_have_one_default_and_cannot_be_changed_by_another_buyer(): void
    {
        $buyer = User::factory()->buyer()->create();
        $otherBuyer = User::factory()->buyer()->create();
        $firstPayload = $this->addressPayload('Rumah');
        $this->actingAs($buyer)->post(route('addresses.store'), $firstPayload)->assertRedirect();
        $first = Address::query()->where('user_id', $buyer->id)->firstOrFail();
        $this->assertTrue($first->is_default);

        $this->actingAs($buyer)->post(route('addresses.store'), $this->addressPayload('Kantor') + ['is_default' => true])->assertRedirect();
        $this->assertFalse($first->fresh()->is_default);
        $second = Address::query()->where('user_id', $buyer->id)->where('label', 'Kantor')->firstOrFail();
        $this->assertTrue($second->is_default);

        $this->actingAs($otherBuyer)->put(route('addresses.update', $second), $this->addressPayload('Alamat lain'))
            ->assertNotFound();
        $this->assertSame('Kantor', $second->fresh()->label);
    }

    public function test_buyer_can_mark_owned_notification_read_but_not_another_users_notification(): void
    {
        $buyer = User::factory()->buyer()->create();
        $otherBuyer = User::factory()->buyer()->create();
        $notification = Notification::query()->create([
            'user_id' => $buyer->id,
            'type' => 'order',
            'title' => 'Status pesanan',
            'message' => 'Pesanan diproses.',
            'reference_type' => 'order',
            'reference_id' => 1,
            'is_read' => false,
            'created_at' => now(),
        ]);

        $this->actingAs($otherBuyer)->patch(route('notifications.read', $notification))->assertNotFound();
        $this->actingAs($buyer)->patch(route('notifications.read', $notification))->assertRedirect();
        $this->assertTrue($notification->fresh()->is_read);
        $this->assertNotNull($notification->fresh()->read_at);
    }

    /** @return array<string, mixed> */
    private function addressPayload(string $label): array
    {
        return [
            'label' => $label,
            'recipient_name' => 'Penerima Test',
            'phone' => '+6281234567890',
            'address_line' => 'Jalan Mawar No. 10',
            'district' => 'Coblong',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'postal_code' => '40132',
        ];
    }
}
