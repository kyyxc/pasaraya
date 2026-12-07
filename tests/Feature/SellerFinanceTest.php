<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\PayoutRequest;
use App\Models\PlatformCommission;
use App\Models\Product;
use App\Models\SellerBankAccount;
use App\Models\SellerWallet;
use App\Models\SellerWalletTransaction;
use App\Models\Store;
use App\Models\User;
use App\Services\PayoutTransferProvider;
use App\Services\PayoutTransferResult;
use App\Services\UnavailablePayoutTransferProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class SellerFinanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_bank_accounts_are_encrypted_masked_and_scoped(): void
    {
        $seller = User::factory()->seller()->create();
        $otherSeller = User::factory()->seller()->create();

        $this->actingAs($seller)->post(route('seller.bank-accounts.store'), [
            'bank_name' => 'Bank Test', 'account_number' => '0123456789', 'account_holder_name' => 'Nama Seller', 'is_primary' => '1',
        ])->assertRedirect();

        $account = SellerBankAccount::query()->firstOrFail();
        $this->assertSame('unverified', $account->verification_status);
        $this->assertTrue($account->is_primary);
        $this->assertNotSame('0123456789', DB::table('seller_bank_accounts')->where('id', $account->id)->value('account_number'));

        $this->actingAs($otherSeller)->put(route('seller.bank-accounts.update', $account), [
            'bank_name' => 'Bank Lain', 'account_number' => '9876543210', 'account_holder_name' => 'Bukan Pemilik',
        ])->assertNotFound();

        $this->actingAs($seller)->get(route('seller.wallet'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Seller/SellerWallet', false)
                ->where('bankAccounts.0.masked_account_number', '******6789')
                ->where('bankAccounts.0.verification_status', 'unverified'));
    }

    public function test_checkout_snapshots_commission_and_paid_order_completion_releases_wallet_balance(): void
    {
        $admin = User::factory()->admin()->create();
        $buyer = User::factory()->buyer()->create();
        $seller = User::factory()->seller()->create();
        $store = Store::factory()->create(['owner_id' => $seller->id]);
        $product = Product::factory()->for($store)->create(['price' => 100000, 'stock' => 5]);

        $order = $this->checkout($buyer, $product);
        $item = $order->items()->firstOrFail();
        $this->assertSame(300, (int) $item->commission_rate_basis_points);
        $this->assertSame(3000, (int) $item->platform_fee_amount);
        $this->assertSame(97000, (int) $item->seller_amount);

        $this->actingAs($admin)->put(route('admin.commission-rate.update'), ['commission_rate' => 10])->assertRedirect();
        $nextProduct = Product::factory()->for($store)->create(['price' => 100000, 'stock' => 5]);
        $nextOrder = $this->checkout($buyer, $nextProduct);
        $this->assertSame(300, (int) $order->items()->firstOrFail()->commission_rate_basis_points);
        $this->assertSame(1000, (int) $nextOrder->items()->firstOrFail()->commission_rate_basis_points);

        $this->notifySettlement($order);
        $wallet = SellerWallet::query()->where('seller_id', $seller->id)->firstOrFail();
        $this->assertSame(97000, (int) $wallet->pending_balance);
        $this->actingAs($admin)->patch(route('admin.orders.updateStatus', $order), ['status' => Order::STATUS_COMPLETED])->assertRedirect();
        $wallet->refresh();
        $this->assertSame(0, (int) $wallet->pending_balance);
        $this->assertSame(97000, (int) $wallet->available_balance);
        $this->assertDatabaseCount('seller_wallet_transactions', 3);
    }

    public function test_seller_commission_override_remains_effective_with_global_three_percent_rate(): void
    {
        $buyer = User::factory()->buyer()->create();
        $seller = User::factory()->seller()->create();
        $store = Store::factory()->create(['owner_id' => $seller->id]);
        $product = Product::factory()->for($store)->create(['price' => 100000, 'stock' => 5]);
        PlatformCommission::query()->create([
            'scope_type' => 'seller',
            'scope_id' => $seller->id,
            'rate_basis_points' => 750,
            'effective_from' => now(),
        ]);

        $order = $this->checkout($buyer, $product);
        $item = $order->items()->firstOrFail();

        $this->assertSame(750, (int) $item->commission_rate_basis_points);
        $this->assertSame(7500, (int) $item->platform_fee_amount);
    }

    public function test_payout_holds_balance_and_rejects_withdrawal_above_available_balance(): void
    {
        [$seller, $account] = $this->sellerWithVerifiedBankAndBalance(30000);

        $this->actingAs($seller)->post(route('seller.wallet.payouts.store'), ['bank_account_id' => $account->id, 'amount' => 20000])->assertRedirect();
        $payout = PayoutRequest::query()->firstOrFail();
        $otherSeller = User::factory()->seller()->create();
        $this->actingAs($otherSeller)->post(route('seller.wallet.payouts.cancel', $payout))->assertNotFound();
        $this->assertSame(10000, (int) SellerWallet::query()->where('seller_id', $seller->id)->value('available_balance'));
        $this->assertDatabaseHas('seller_wallet_transactions', ['seller_id' => $seller->id, 'transaction_type' => 'payout_reserved', 'amount' => -20000]);

        $this->actingAs($seller)->post(route('seller.wallet.payouts.store'), ['bank_account_id' => $account->id, 'amount' => 20000])->assertSessionHasErrors('amount');
        $this->assertSame(10000, (int) SellerWallet::query()->where('seller_id', $seller->id)->value('available_balance'));
    }

    public function test_failed_provider_transfer_returns_reserved_balance_and_completed_transfer_records_withdrawal(): void
    {
        $provider = new FinanceTestPayoutProvider;
        $this->app->instance(PayoutTransferProvider::class, $provider);
        [$seller, $account] = $this->sellerWithVerifiedBankAndBalance(60000);

        $this->actingAs($seller)->post(route('seller.wallet.payouts.store'), ['bank_account_id' => $account->id, 'amount' => 20000])->assertRedirect();
        $payout = PayoutRequest::query()->firstOrFail();
        $admin = User::factory()->admin()->create();
        $provider->result = new PayoutTransferResult('failed', 'provider-failed-1', 'Rekening tujuan menolak transfer');
        $this->actingAs($admin)->post(route('admin.payouts.process', $payout))->assertRedirect();
        $this->assertSame('failed', $payout->fresh()->status);
        $this->assertSame(60000, (int) SellerWallet::query()->where('seller_id', $seller->id)->value('available_balance'));

        $this->actingAs($seller)->post(route('seller.wallet.payouts.store'), ['bank_account_id' => $account->id, 'amount' => 20000])->assertRedirect();
        $secondPayout = PayoutRequest::query()->latest('id')->firstOrFail();
        $provider->result = new PayoutTransferResult('completed', 'provider-complete-1');
        $this->actingAs($admin)->post(route('admin.payouts.process', $secondPayout))->assertRedirect();
        $this->assertSame('completed', $secondPayout->fresh()->status);
        $this->assertSame(20000, (int) SellerWallet::query()->where('seller_id', $seller->id)->value('total_withdrawn'));
        $this->assertDatabaseHas('seller_wallet_transactions', ['payout_id' => $secondPayout->id, 'transaction_type' => 'payout_completed', 'balance_type' => 'withdrawn']);
    }

    public function test_admin_cannot_manually_mark_payout_complete_without_provider(): void
    {
        $this->app->instance(PayoutTransferProvider::class, new UnavailablePayoutTransferProvider);
        [$seller, $account] = $this->sellerWithVerifiedBankAndBalance(30000);
        $this->actingAs($seller)->post(route('seller.wallet.payouts.store'), ['bank_account_id' => $account->id, 'amount' => 20000])->assertRedirect();
        $payout = PayoutRequest::query()->firstOrFail();

        $this->actingAs(User::factory()->admin()->create())->post(route('admin.payouts.process', $payout))->assertSessionHasErrors('payout');
        $this->assertSame('pending', $payout->fresh()->status);
    }

    public function test_demo_provider_cannot_process_payout_in_production(): void
    {
        [$seller, $account] = $this->sellerWithVerifiedBankAndBalance(30000);
        $this->actingAs($seller)->post(route('seller.wallet.payouts.store'), ['bank_account_id' => $account->id, 'amount' => 20000])->assertRedirect();
        $payout = PayoutRequest::query()->firstOrFail();
        $admin = User::factory()->admin()->create();
        $this->app['env'] = 'production';

        $this->actingAs($admin)
            ->post(route('admin.payouts.process', $payout))
            ->assertSessionHasErrors('payout');

        $this->assertSame('pending', $payout->fresh()->status);
        $this->assertDatabaseMissing('seller_wallet_transactions', [
            'payout_id' => $payout->id,
            'transaction_type' => 'payout_completed',
        ]);
    }

    public function test_admin_can_complete_a_demo_payout_without_sending_real_money(): void
    {
        [$seller, $account] = $this->sellerWithVerifiedBankAndBalance(30000);
        $this->actingAs($seller)->post(route('seller.wallet.payouts.store'), ['bank_account_id' => $account->id, 'amount' => 20000])->assertRedirect();
        $payout = PayoutRequest::query()->firstOrFail();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.payouts.show', $payout))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Admin/AdminPayoutDetail', false)
                ->where('payoutDemoMode', true));
        $this->actingAs($admin)->get(route('admin.revenue'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Admin/AdminRevenue', false)
                ->where('payoutDemoMode', true));

        $this->actingAs($admin)
            ->post(route('admin.payouts.process', $payout))
            ->assertRedirect()
            ->assertSessionHas('success', 'Payout berhasil disimulasikan; tidak ada uang yang dikirim ke rekening.');

        $payout->refresh();

        $this->assertSame('completed', $payout->status);
        $this->assertSame('DEMO-'.$payout->reference_id, $payout->provider_reference);
        $this->assertNotNull($payout->transferred_at);
        $this->assertSame(10000, (int) SellerWallet::query()->where('seller_id', $seller->id)->value('available_balance'));
        $this->assertSame(20000, (int) SellerWallet::query()->where('seller_id', $seller->id)->value('total_withdrawn'));
        $this->actingAs($admin)->get(route('admin.payouts.show', $payout))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->where('payout.is_simulated', true));
        $this->actingAs($admin)->get(route('admin.revenue'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->where('payoutRequests.0.is_simulated', true));
        $this->actingAs($seller)->get(route('seller.wallet'))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Seller/SellerWallet', false)
                ->where('payoutDemoMode', true)
                ->where('payouts.0.is_simulated', true));
        $this->assertDatabaseHas('seller_wallet_transactions', [
            'payout_id' => $payout->id,
            'transaction_type' => 'payout_completed',
            'description' => 'Simulasi payout berhasil; tidak ada dana yang ditransfer.',
        ]);
    }

    /** @return array{User, SellerBankAccount} */
    private function sellerWithVerifiedBankAndBalance(int $balance): array
    {
        $seller = User::factory()->seller()->create();
        Store::factory()->create(['owner_id' => $seller->id]);
        $account = SellerBankAccount::query()->create([
            'seller_id' => $seller->id, 'bank_name' => 'Bank Test', 'account_number' => '1234567890',
            'account_holder_name' => 'Pemilik Rekening', 'verification_status' => 'verified', 'is_primary' => true, 'verified_at' => now(),
        ]);
        SellerWallet::query()->create(['seller_id' => $seller->id, 'available_balance' => $balance]);
        SellerWalletTransaction::query()->create([
            'seller_id' => $seller->id,
            'transaction_type' => 'test_opening_credit',
            'amount' => $balance,
            'balance_type' => 'available',
            'description' => 'Fixture saldo wallet',
            'reference_id' => 'test:wallet-opening:'.$seller->id,
        ]);

        return [$seller, $account];
    }

    private function checkout(User $buyer, Product $product): Order
    {
        $this->actingAs($buyer)->post(route('checkout.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'fulfillment' => [$product->id => Delivery::METHOD_SELLER_DELIVERY],
            'recipient_name' => 'Pembeli Test', 'recipient_phone' => '081234567890', 'delivery_address' => 'Alamat Test',
        ])->assertRedirect(route('orders.index'));

        return Order::query()->where('buyer_id', $buyer->id)->latest('id')->firstOrFail();
    }

    private function notifySettlement(Order $order): void
    {
        config(['services.midtrans.signature_key' => 'finance-test-secret']);
        $payment = $order->payment;
        $grossAmount = number_format((float) $payment->amount, 2, '.', '');
        $payload = [
            'order_id' => $payment->reference,
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'transaction_status' => 'settlement',
            'transaction_id' => 'finance-tx-'.$order->id,
            'payment_type' => 'bank_transfer',
            'fraud_status' => 'accept',
        ];
        $payload['signature_key'] = hash('sha512', $payload['order_id'].$payload['status_code'].$grossAmount.'finance-test-secret');
        $this->postJson(route('midtrans.notification'), $payload)->assertOk();
    }
}

class FinanceTestPayoutProvider implements PayoutTransferProvider
{
    public PayoutTransferResult $result;

    public function isConfigured(): bool
    {
        return true;
    }

    public function initiate(PayoutRequest $payout): PayoutTransferResult
    {
        return $this->result;
    }
}
