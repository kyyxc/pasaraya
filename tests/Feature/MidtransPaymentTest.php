<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.midtrans.server_key' => 'server-test', 'services.midtrans.client_key' => 'client-test', 'services.midtrans.signature_key' => 'signature-test']);
    }

    public function test_buyer_gets_snap_token_created_from_server_order_total(): void
    {
        Http::fake(['https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response(['token' => 'snap-token-1'], 201)]);
        [$buyer, $order] = $this->createOrder();

        $this->actingAs($buyer)->postJson(route('orders.payment.token', $order))
            ->assertOk()
            ->assertJsonPath('token', 'snap-token-1')
            ->assertJsonPath('client_key', 'client-test')
            ->assertJsonMissingPath('server_key');

        Http::assertSent(fn ($request) => (int) $request['transaction_details']['gross_amount'] === (int) $order->total);
        $this->assertSame('snap-token-1', $order->fresh()->payment->snap_token);
    }

    public function test_settlement_pending_failure_and_duplicate_webhooks_are_handled_idempotently(): void
    {
        [$buyer, $order] = $this->createOrder();
        $payment = $order->payment;

        $this->notify($payment, 'pending', 'tx-pending')->assertOk();
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);

        $this->notify($payment, 'settlement', 'tx-settled')->assertOk();
        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
        $this->assertSame(Order::STATUS_CONFIRMED, $order->fresh()->status);
        $this->assertSame(100000, (int) $payment->fresh()->commission_base_amount);
        $this->assertSame(5000.0, (float) $payment->fresh()->platform_fee_amount);
        $this->assertSame(95000.0, (float) $payment->fresh()->seller_amount);
        $this->assertDatabaseHas('seller_wallet_transactions', [
            'order_id' => $order->id,
            'transaction_type' => 'earning_pending',
            'balance_type' => 'pending',
            'amount' => 95000,
        ]);

        $this->notify($payment, 'settlement', 'tx-settled')->assertOk();
        $this->assertDatabaseCount('payment_events', 2);
        $this->assertDatabaseCount('seller_wallet_transactions', 1);

        [$failedBuyer, $failedOrder] = $this->createOrder();
        $this->notify($failedOrder->payment, 'deny', 'tx-denied')->assertOk();
        $this->assertSame(Payment::STATUS_FAILED, $failedOrder->payment->fresh()->status);
        $this->assertSame(Order::STATUS_CANCELLED, $failedOrder->fresh()->status);
        $this->assertSame(3, $failedOrder->items()->firstOrFail()->product->fresh()->stock);

        [$expiredBuyer, $expiredOrder] = $this->createOrder();
        $this->notify($expiredOrder->payment, 'expire', 'tx-expired')->assertOk();
        $this->assertSame(Payment::STATUS_EXPIRED, $expiredOrder->payment->fresh()->status);
    }

    public function test_notification_rejects_invalid_signature(): void
    {
        [$buyer, $order] = $this->createOrder();

        $this->postJson(route('midtrans.notification'), [
            'order_id' => $order->payment->reference,
            'status_code' => '200',
            'gross_amount' => number_format((float) $order->total, 2, '.', ''),
            'signature_key' => str_repeat('0', 128),
            'transaction_status' => 'settlement',
        ])->assertForbidden();

        $this->assertSame(Payment::STATUS_PENDING, $order->payment->fresh()->status);
    }

    public function test_buyer_can_cancel_an_unpaid_order_after_midtrans_confirms_cancellation(): void
    {
        [$buyer, $order] = $this->createOrder();
        $order->payment->forceFill(['provider' => Payment::PROVIDER_MIDTRANS, 'snap_token' => 'snap-token-cancel'])->save();
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/*/cancel' => Http::response(['transaction_status' => 'cancel'], 200),
        ]);

        $this->actingAs($buyer)->post(route('orders.cancel', $order))
            ->assertRedirect();

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(Payment::STATUS_FAILED, $order->payment->fresh()->status);
        $this->assertSame(Delivery::STATUS_FAILED, $order->delivery->fresh()->status);
        $this->assertSame(3, $order->items()->firstOrFail()->product->fresh()->stock);
        $this->assertNotNull($order->fresh()->inventory_released_at);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/cancel'));
    }

    private function notify(Payment $payment, string $status, string $transactionId)
    {
        $payload = [
            'order_id' => $payment->reference,
            'status_code' => $status === 'settlement' ? '200' : '201',
            'gross_amount' => number_format((float) $payment->amount, 2, '.', ''),
            'transaction_status' => $status,
            'transaction_id' => $transactionId,
            'payment_type' => 'bank_transfer',
            'fraud_status' => 'accept',
        ];
        $payload['signature_key'] = hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'signature-test');

        return $this->postJson(route('midtrans.notification'), $payload);
    }

    /** @return array{User, Order} */
    private function createOrder(): array
    {
        $buyer = User::factory()->buyer()->create();
        $product = Product::factory()->for(Store::factory()->create())->create(['price' => 100000, 'stock' => 3]);
        $this->actingAs($buyer)->post('/checkout', [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'fulfillment' => [$product->id => Delivery::METHOD_SELLER_DELIVERY],
            'recipient_name' => 'Pembeli Test',
            'recipient_phone' => '081234567890',
            'delivery_address' => 'Alamat test',
        ]);

        return [$buyer, Order::query()->where('buyer_id', $buyer->id)->firstOrFail()];
    }
}
