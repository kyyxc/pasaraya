<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class MarketplaceAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_from_a_suspended_store_are_not_publicly_visible(): void
    {
        $store = Store::factory()->create(['status' => Store::STATUS_SUSPENDED]);
        $product = Product::factory()->for($store)->create(['name' => 'Produk Toko Suspended']);

        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page->has('products', 0));

        $this->get(route('products'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page->has('products', 0));

        $this->get(route('products.show', $product))->assertNotFound();
        $this->get(route('stores.show', $store->slug))->assertNotFound();

        $buyer = User::factory()->buyer()->create();
        $this->actingAs($buyer)->post(route('products.chat', $product))->assertNotFound();
    }
}
