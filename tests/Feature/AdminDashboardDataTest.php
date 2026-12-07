<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class AdminDashboardDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_uses_database_values_for_stats_and_changes(): void
    {
        $admin = User::factory()->admin()->create();
        $buyer = User::factory()->buyer()->create();
        $store = Store::factory()->create();
        $product = Product::factory()->for($store)->create([
            'name' => 'Produk Uji Admin',
            'price' => 100000,
            'stock' => 4,
        ]);

        $now = now();
        $order = $this->createOrder($buyer, $store, 200000, $now);
        $item = $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => $product->price,
            'quantity' => 2,
            'subtotal' => 200000,
        ]);

        $order->payment()->create([
            'method' => Payment::METHOD_BANK_TRANSFER,
            'provider' => Payment::PROVIDER_MANUAL,
            'reference' => 'PAY-ADMIN-TEST-1',
            'amount' => 200000,
            'platform_fee_amount' => 10000,
            'seller_amount' => 190000,
            'status' => Payment::STATUS_PAID,
            'paid_at' => $now,
        ]);

        Review::query()->create([
            'user_id' => $buyer->id,
            'order_item_id' => $item->id,
            'rating' => 2,
            'comment' => 'Kualitas perlu diperbaiki.',
        ]);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Admin/AdminDashboard', false)
                ->where('stats.total_products', 1)
                ->where('stats.total_transactions', 1)
                ->where('stats.total_revenue', 10000)
                ->where('stats.total_gmv', 200000)
                ->where('stats.total_commission', 10000)
                ->where('statChanges.total_users', '+100%')
                ->where('statChanges.total_gmv', '+100%')
                ->where('recentActivity.4.detail', '1 ulasan rating rendah; terbaru: Produk Uji Admin.'));
    }

    public function test_revenue_uses_commission_rate_from_settings(): void
    {
        $admin = User::factory()->admin()->create();
        $buyer = User::factory()->buyer()->create();
        $store = Store::factory()->create();
        $now = now();

        Setting::query()->where('key', 'commission_rate')->update(['value' => '10']);

        $order = $this->createOrder($buyer, $store, 200000, $now);
        $order->payment()->create([
            'method' => Payment::METHOD_BANK_TRANSFER,
            'provider' => Payment::PROVIDER_MANUAL,
            'reference' => 'PAY-ADMIN-TEST-2',
            'amount' => 200000,
            'platform_fee_amount' => 8000,
            'seller_amount' => 192000,
            'status' => Payment::STATUS_PAID,
            'paid_at' => $now,
        ]);

        $this->actingAs($admin)->get(route('admin.revenue'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Admin/AdminRevenue', false)
                ->where('totals.gmv', 200000)
                ->where('totals.marketplace_revenue', 8000)
                ->where('totals.platform_commission', 20000)
                ->where('totals.seller_revenue', 180000)
                ->where('commissionRules.0.value', '10,0%')
                ->where('commissionRules.1.value', '3,0%'));
    }

    public function test_reports_use_database_growth_and_priority_data(): void
    {
        $admin = User::factory()->admin()->create();
        $buyer = User::factory()->buyer()->create();
        $store = Store::factory()->create();
        Product::factory()->for($store)->create(['stock' => 3]);
        $now = now();

        $order = $this->createOrder($buyer, $store, 150000, $now);
        $order->payment()->create([
            'method' => Payment::METHOD_BANK_TRANSFER,
            'provider' => Payment::PROVIDER_MANUAL,
            'reference' => 'PAY-ADMIN-TEST-3',
            'amount' => 150000,
            'platform_fee_amount' => 7500,
            'seller_amount' => 142500,
            'status' => Payment::STATUS_PAID,
            'paid_at' => $now,
        ]);

        $this->actingAs($admin)->get(route('admin.reports'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Admin/AdminReports', false)
                ->where('summary.sales', 150000)
                ->where('summary.revenue', 7500)
                ->where('summary.stat_changes.sales', '+100%')
                ->where('summary.stat_changes.new_users', '+100%')
                ->where('priorities.0.detail', '1 produk memiliki stok rendah.'));
    }

    public function test_settings_are_loaded_from_database(): void
    {
        $admin = User::factory()->admin()->create();

        Setting::query()->where('key', 'marketplace_name')->update(['value' => 'Pasaraya Uji']);
        Setting::query()->where('key', 'commission_rate')->update(['value' => '7.5']);
        Setting::query()->where('key', 'marketplace_logo')->update(['value' => '/images/logo.png']);
        Setting::query()->where('key', 'two_factor')->update(['value' => '0']);

        $this->actingAs($admin)->get(route('admin.settings'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Admin/AdminSettings', false)
                ->where('marketplace.name', 'Pasaraya Uji')
                ->where('marketplace.commission', '7,5%')
                ->where('sections.1.value', 'Terupload')
                ->where('security.0.value', 'Dinonaktifkan'));
    }

    public function test_admin_settings_show_three_percent_as_the_global_commission(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.settings'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Admin/AdminSettings', false)
                ->where('marketplace.commission_rate', 3)
                ->where('marketplace.commission', '3,0%'));
    }

    public function test_admin_cannot_set_an_order_status_that_conflicts_with_the_buyers_fulfillment_choice(): void
    {
        $admin = User::factory()->admin()->create();
        $buyer = User::factory()->buyer()->create();
        $store = Store::factory()->create();
        $order = $this->createOrder($buyer, $store, 100000, now());
        $order->update(['status' => Order::STATUS_PROCESSING]);
        $order->payment()->create([
            'method' => Payment::METHOD_BANK_TRANSFER,
            'provider' => Payment::PROVIDER_MANUAL,
            'reference' => 'PAY-ADMIN-FULFILLMENT',
            'amount' => 100000,
            'seller_amount' => 97000,
            'status' => Payment::STATUS_PAID,
            'paid_at' => now(),
        ]);
        $delivery = Delivery::query()->create([
            'order_id' => $order->id,
            'method' => Delivery::METHOD_PICKUP,
            'status' => Delivery::STATUS_PREPARING,
            'delivery_fee' => 0,
            'pickup_location' => $store->address,
            'recipient_name' => $order->recipient_name,
            'recipient_phone' => $order->recipient_phone,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.orders.updateStatus', $order), ['status' => Order::STATUS_OUT_FOR_DELIVERY])
            ->assertSessionHasErrors('status');

        $this->assertSame(Order::STATUS_PROCESSING, $order->fresh()->status);
        $this->assertSame(Delivery::STATUS_PREPARING, $delivery->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.orders.updateStatus', $order), ['status' => Order::STATUS_READY_FOR_PICKUP])
            ->assertRedirect();

        $this->assertSame(Order::STATUS_READY_FOR_PICKUP, $order->fresh()->status);
        $this->assertSame(Delivery::STATUS_READY_FOR_PICKUP, $delivery->fresh()->status);
    }

    public function test_notifications_have_no_fake_empty_row(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.notifications'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Admin/AdminNotifications', false)
                ->where('notifications', []));

        Notification::query()->create([
            'user_id' => $admin->id,
            'type' => 'announcement',
            'title' => 'Notifikasi Uji',
            'message' => 'Isi notifikasi dari database.',
            'reference_type' => 'all',
            'is_read' => false,
            'created_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('admin.notifications'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->has('notifications', 1)
                ->where('notifications.0.title', 'Notifikasi Uji'));
    }

    private function createOrder(User $buyer, Store $store, float $total, Carbon $createdAt): Order
    {
        $orderId = DB::table('orders')->insertGetId([
            'order_number' => 'ADM-'.Str::upper(Str::random(10)),
            'buyer_id' => $buyer->id,
            'store_id' => $store->id,
            'status' => Order::STATUS_CONFIRMED,
            'subtotal' => $total,
            'delivery_fee' => 0,
            'discount_amount' => 0,
            'total' => $total,
            'recipient_name' => 'Penerima Uji',
            'recipient_phone' => '081234567890',
            'delivery_address' => 'Jl. Uji No. 1',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return Order::query()->findOrFail($orderId);
    }
}
