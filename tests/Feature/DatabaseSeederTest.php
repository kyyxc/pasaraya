<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PayoutRequest;
use App\Models\Product;
use App\Models\Review;
use App\Models\SellerBankAccount;
use App\Models\SellerWallet;
use App\Models\SellerWalletTransaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_accounts_can_authenticate_with_their_assigned_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $accounts = [
            'admin@pasaraya.local' => User::ROLE_ADMIN,
            'buyer@pasaraya.local' => User::ROLE_BUYER,
            'buyer2@pasaraya.local' => User::ROLE_BUYER,
            'buyer3@pasaraya.local' => User::ROLE_BUYER,
            'buyer4@pasaraya.local' => User::ROLE_BUYER,
            'seller@pasaraya.local' => User::ROLE_SELLER,
            'seller.batik@pasaraya.local' => User::ROLE_SELLER,
            'seller.kopi@pasaraya.local' => User::ROLE_SELLER,
            'seller.pending@pasaraya.local' => User::ROLE_SELLER,
        ];

        foreach ($accounts as $email => $role) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertSame($role, $user->role);
            $this->assertTrue(Hash::check('password123', $user->password));

            $this->post(route('login.store'), [
                'email' => $email,
                'password' => 'password123',
            ])->assertRedirect(route(match ($role) {
                User::ROLE_ADMIN => 'admin.dashboard',
                User::ROLE_SELLER => 'seller.dashboard',
                default => 'home',
            }));

            Auth::logout();
        }
    }

    public function test_demo_workflows_are_consistent_and_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 9);
        $this->assertDatabaseCount('stores', 4);
        $this->assertDatabaseCount('categories', 6);
        $this->assertDatabaseCount('products', 13);
        $this->assertDatabaseCount('addresses', 4);
        $this->assertDatabaseCount('favorites', 8);
        $this->assertDatabaseCount('orders', 8);
        $this->assertDatabaseCount('order_items', 10);
        $this->assertDatabaseCount('payments', 8);
        $this->assertDatabaseCount('deliveries', 8);
        $this->assertDatabaseCount('reviews', 3);
        $this->assertDatabaseCount('conversations', 2);
        $this->assertDatabaseCount('messages', 6);
        $this->assertDatabaseCount('notifications', 17);
        $this->assertDatabaseCount('seller_wallets', 4);
        $this->assertDatabaseCount('seller_wallet_transactions', 11);
        $this->assertDatabaseCount('seller_bank_accounts', 1);
        $this->assertDatabaseCount('payout_requests', 1);
        $this->assertDatabaseCount('payout_logs', 1);
        $this->assertDatabaseCount('payment_events', 0);

        $order = Order::query()
            ->with(['items', 'payment', 'delivery'])
            ->where('order_number', 'PSR-DEMO-007')
            ->firstOrFail();
        $itemSubtotal = (int) $order->items->sum(fn (OrderItem $item): float => (float) $item->subtotal);
        $sellerEarnings = (int) $order->items->sum('seller_amount');
        $platformFees = (int) $order->items->sum('platform_fee_amount');

        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame(Payment::STATUS_PAID, $order->payment->status);
        $this->assertSame(Payment::PROVIDER_MANUAL, $order->payment->provider);
        $this->assertSame(0.0, (float) $order->delivery_fee);
        $this->assertSame(0.0, (float) $order->delivery->delivery_fee);
        $this->assertSame((int) $order->subtotal, $itemSubtotal);
        $this->assertSame(
            (int) $order->total,
            (int) $order->subtotal + (int) $order->delivery_fee - (int) $order->discount_amount,
        );
        $this->assertSame(
            (int) $order->payment->seller_amount,
            $sellerEarnings,
        );
        $this->assertSame(
            (int) $order->payment->platform_fee_amount,
            $platformFees,
        );
        $this->assertSame('pickup', $order->delivery->method);

        $seller = User::query()->where('email', 'seller@pasaraya.local')->firstOrFail();
        $bankAccount = SellerBankAccount::query()->where('seller_id', $seller->id)->firstOrFail();
        $payout = PayoutRequest::query()->where('reference_id', 'PO-DEMO-SEED-001')->firstOrFail();
        $wallet = SellerWallet::query()->where('seller_id', $seller->id)->firstOrFail();

        $this->assertSame('verified', $bankAccount->verification_status);
        $this->assertSame('pending', $payout->status);
        $this->assertSame(10000, (int) $payout->amount);
        $this->assertSame($bankAccount->id, $payout->bank_account_id);
        $this->assertGreaterThanOrEqual(0, (int) $wallet->available_balance);
        $this->assertSame(
            (int) SellerWalletTransaction::query()
                ->where('seller_id', $seller->id)
                ->where('balance_type', 'available')
                ->sum('amount'),
            (int) $wallet->available_balance,
        );
        $this->assertDatabaseHas('seller_wallet_transactions', [
            'payout_id' => $payout->id,
            'transaction_type' => 'payout_reserved',
            'amount' => -10000 - (int) $payout->fee_amount,
        ]);

        $this->assertFalse(
            Review::query()
                ->whereHas('orderItem.order', fn ($query) => $query->where('status', '!=', Order::STATUS_COMPLETED))
                ->exists(),
        );

        foreach ([
            'keripik-tempe-bandung' => 30,
            'sambal-roa-rumahan' => 30,
            'sale-pisang-cijerah' => 30,
            'kain-batik-cap' => 30,
            'tas-anyaman-bambu' => 30,
            'kopi-arabika-puntang' => 30,
        ] as $slug => $initialStock) {
            $product = Product::query()->where('slug', $slug)->firstOrFail();
            $reservedOrSold = OrderItem::query()
                ->where('product_id', $product->id)
                ->whereHas('order', fn ($query) => $query->where('status', '!=', Order::STATUS_CANCELLED))
                ->sum('quantity');

            $this->assertSame($initialStock, $product->stock + (int) $reservedOrSold);
        }
    }
}
