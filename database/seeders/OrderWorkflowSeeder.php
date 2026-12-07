<?php

namespace Database\Seeders;

use App\Models\Address;
use App\Models\Conversation;
use App\Models\Delivery;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Review;
use App\Models\SellerWallet;
use App\Models\Store;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\PlatformCommissionService;
use App\Services\SellerWalletService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

class OrderWorkflowSeeder extends Seeder
{
    public function run(PlatformCommissionService $commissions, SellerWalletService $wallets): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Demo seeders must not be run in production.');
        }

        DB::transaction(function () use ($commissions, $wallets): void {
            foreach ($this->sellerEmails() as $email) {
                $seller = User::query()->where('email', $email)->firstOrFail();
                SellerWallet::query()->firstOrCreate(['seller_id' => $seller->id]);
            }

            foreach ($this->orders() as $definition) {
                $this->seedOrder($definition, $commissions, $wallets);
            }

            $this->seedConversations();
            $this->seedAdminVerificationNotification();
        });
    }

    /**
     * @param  array{number: string, buyer: string, seller: string, status: string, payment_status: string, fulfillment: string, days_ago: int, elapsed_minutes: int, buyer_note: string|null, items: array<int, array{product: string, quantity: int, rating?: int, comment?: string, reply?: string}>}  $definition
     */
    private function seedOrder(array $definition, PlatformCommissionService $commissions, SellerWalletService $wallets): void
    {
        $buyer = User::query()->where('email', $definition['buyer'])->firstOrFail();
        $seller = User::query()->where('email', $definition['seller'])->firstOrFail();
        $store = $seller->store()->firstOrFail();
        $address = Address::query()
            ->where('user_id', $buyer->id)
            ->where('label', 'Alamat demo')
            ->firstOrFail();
        $createdAt = now()->subDays($definition['days_ago'])->setTime(10, 0);
        $updatedAt = $createdAt->copy()->addMinutes($definition['elapsed_minutes']);
        $lines = [];

        foreach ($definition['items'] as $itemData) {
            $product = Product::query()
                ->with('store')
                ->where('store_id', $store->id)
                ->where('slug', $itemData['product'])
                ->where('status', Product::STATUS_ACTIVE)
                ->firstOrFail();
            $quantity = $itemData['quantity'];
            $unitPrice = (int) round((float) $product->price);

            $lines[] = [
                ...$itemData,
                'product' => $product,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => $unitPrice * $quantity,
            ];
        }

        $subtotal = array_sum(array_column($lines, 'subtotal'));
        $deliveryFee = $definition['fulfillment'] === Delivery::METHOD_PICKUP
            ? 0
            : CheckoutService::DELIVERY_FEE;
        $discount = $subtotal >= CheckoutService::DISCOUNT_THRESHOLD
            ? CheckoutService::DISCOUNT_AMOUNT
            : 0;
        $total = max(0, $subtotal + $deliveryFee - $discount);
        $completedAt = $definition['status'] === Order::STATUS_COMPLETED ? $updatedAt : null;
        $releasedAt = $definition['status'] === Order::STATUS_CANCELLED ? $updatedAt : null;
        $deliveryAddress = collect([
            $address->address_line,
            $address->district,
            $address->city,
            $address->province,
            $address->postal_code,
        ])->filter()->implode(', ');

        $order = Order::query()->firstOrCreate(
            ['order_number' => $definition['number']],
            [
                'buyer_id' => $buyer->id,
                'store_id' => $store->id,
                'status' => $definition['status'],
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'discount_amount' => $discount,
                'total' => $total,
                'buyer_note' => $definition['buyer_note'],
                'recipient_name' => trim($buyer->first_name.' '.$buyer->last_name),
                'recipient_phone' => $address->phone,
                'delivery_address' => $definition['fulfillment'] === Delivery::METHOD_PICKUP ? null : $deliveryAddress,
                'inventory_reserved_at' => $createdAt,
                'inventory_released_at' => $releasedAt,
                'completed_at' => $completedAt,
            ],
        );
        $this->setTimestamps($order, $createdAt, $updatedAt);

        if (! $order->wasRecentlyCreated) {
            $order->delivery_fee = $deliveryFee;
            $order->total = max(0, (int) round((float) $order->subtotal) + $deliveryFee - (int) round((float) $order->discount_amount));
            $order->delivery_address = $definition['fulfillment'] === Delivery::METHOD_PICKUP ? null : $deliveryAddress;
            $order->save();
        }

        if ((int) $order->buyer_id !== (int) $buyer->id || (int) $order->store_id !== (int) $store->id) {
            throw new LogicException("Seed order {$definition['number']} conflicts with existing ownership.");
        }

        $remainingDiscount = $discount;
        foreach ($lines as $index => $line) {
            $lineDiscount = $index === count($lines) - 1
                ? $remainingDiscount
                : ($subtotal > 0 ? intdiv($discount * $line['subtotal'], $subtotal) : 0);
            $remainingDiscount -= $lineDiscount;
            $commissionBase = max(0, $line['subtotal'] - $lineDiscount);
            $rate = min(10000, max(0, $commissions->rateFor($line['product'])));
            $platformFee = intdiv(($commissionBase * $rate) + 5000, 10000);
            $sellerAmount = $commissionBase - $platformFee;

            $orderItem = $order->items()->firstOrCreate(
                ['product_id' => $line['product']->id],
                [
                    'product_name' => $line['product']->name,
                    'unit_price' => $line['unit_price'],
                    'quantity' => $line['quantity'],
                    'subtotal' => $line['subtotal'],
                    'commission_base_amount' => $commissionBase,
                    'commission_rate_basis_points' => $rate,
                    'platform_fee_amount' => $platformFee,
                    'seller_amount' => $sellerAmount,
                ],
            );
            $this->setTimestamps($orderItem, $createdAt, $updatedAt);
        }

        $commissionBaseTotal = (int) $order->items()->sum('commission_base_amount');
        $platformFeeTotal = (int) $order->items()->sum('platform_fee_amount');
        $sellerAmountTotal = (int) $order->items()->sum('seller_amount');
        $payment = Payment::query()->firstOrCreate(
            ['order_id' => $order->id],
            [
                'method' => Payment::METHOD_BANK_TRANSFER,
                'provider' => Payment::PROVIDER_MANUAL,
                'reference' => 'DEMO-PAY-'.$definition['number'],
                'amount' => $order->total,
                'platform_fee_amount' => $platformFeeTotal,
                'seller_amount' => $sellerAmountTotal,
                'commission_base_amount' => $commissionBaseTotal,
                'commission_rate_basis_points' => $commissionBaseTotal > 0
                    ? (int) round($platformFeeTotal * 10000 / $commissionBaseTotal)
                    : 0,
                'status' => $definition['payment_status'],
                'paid_at' => $definition['payment_status'] === Payment::STATUS_PAID
                    ? $createdAt->copy()->addMinutes(10)
                    : null,
            ],
        );
        if ($payment->provider === Payment::PROVIDER_MANUAL && $payment->reference === 'DEMO-PAY-'.$definition['number']) {
            $payment->amount = $order->total;
            $payment->save();
        }
        $this->setTimestamps($payment, $createdAt, $updatedAt);

        if (in_array($payment->status, [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED], true)) {
            $wallets->creditPending($order);
        }

        if ($order->status === Order::STATUS_COMPLETED) {
            $wallets->releaseCompletedOrder($order);
            $this->seedReviews($order, $definition['items'], $updatedAt);
        }

        $this->seedDelivery($order, $store, $definition['fulfillment'], $updatedAt);
        $this->seedOrderNotifications($order, $seller, $updatedAt);
    }

    /**
     * @param  array<int, array{product: string, quantity: int, rating?: int, comment?: string, reply?: string}>  $itemData
     */
    private function seedReviews(Order $order, array $itemData, CarbonInterface $completedAt): void
    {
        foreach ($itemData as $data) {
            if (! isset($data['rating'], $data['comment'])) {
                continue;
            }

            $item = $order->items()->whereHas('product', fn ($query) => $query->where('slug', $data['product']))->firstOrFail();
            $review = Review::query()->firstOrCreate(
                ['order_item_id' => $item->id],
                [
                    'user_id' => $order->buyer_id,
                    'rating' => $data['rating'],
                    'comment' => $data['comment'],
                    'seller_reply' => $data['reply'] ?? null,
                    'seller_replied_at' => isset($data['reply']) ? $completedAt->copy()->addHours(4) : null,
                ],
            );
            $this->setTimestamps($review, $completedAt->copy()->addHour(), $completedAt->copy()->addHours(4));
        }
    }

    private function seedDelivery(Order $order, Store $store, string $fulfillment, CarbonInterface $updatedAt): void
    {
        $status = match ($order->status) {
            Order::STATUS_PENDING_PAYMENT, Order::STATUS_CONFIRMED => Delivery::STATUS_PENDING,
            Order::STATUS_PROCESSING => Delivery::STATUS_PREPARING,
            Order::STATUS_READY_FOR_PICKUP => Delivery::STATUS_READY_FOR_PICKUP,
            Order::STATUS_OUT_FOR_DELIVERY => Delivery::STATUS_OUT_FOR_DELIVERY,
            Order::STATUS_COMPLETED => Delivery::STATUS_COMPLETED,
            Order::STATUS_CANCELLED => Delivery::STATUS_FAILED,
            default => throw new LogicException("Order {$order->order_number} has an invalid fulfillment state."),
        };
        $isPickup = $fulfillment === Delivery::METHOD_PICKUP;

        $delivery = Delivery::query()->firstOrNew(['order_id' => $order->id]);
        $isNew = ! $delivery->exists;
        $delivery->fill([
            'method' => $fulfillment,
            'status' => $status,
            'delivery_fee' => $order->delivery_fee,
            'pickup_location' => $isPickup ? $store->address : null,
            'delivery_address' => $isPickup ? null : $order->delivery_address,
            'recipient_name' => $order->recipient_name,
            'recipient_phone' => $order->recipient_phone,
            'delivery_notes' => $order->buyer_note,
        ]);
        if ($isNew) {
            $delivery->scheduled_at = $isPickup && $status === Delivery::STATUS_READY_FOR_PICKUP
                ? $updatedAt->copy()->addDay()
                : null;
            $delivery->handed_over_at = $status === Delivery::STATUS_COMPLETED ? $updatedAt : null;
            $delivery->shipped_at = $status === Delivery::STATUS_OUT_FOR_DELIVERY ? $updatedAt : null;
        }
        $delivery->save();
        $this->setTimestamps($delivery, $updatedAt, $updatedAt);
    }

    private function seedConversations(): void
    {
        $conversations = [
            [
                'buyer' => 'buyer@pasaraya.local',
                'seller' => 'seller@pasaraya.local',
                'product' => 'keripik-tempe-bandung',
                'messages' => [
                    ['sender' => 'buyer', 'content' => 'Apakah keripik tempe ini masih tersedia?', 'hours_ago' => 48, 'is_read' => true],
                    ['sender' => 'seller', 'content' => 'Masih tersedia. Produk dikemas setelah pesanan diterima.', 'hours_ago' => 24, 'is_read' => true],
                    ['sender' => 'buyer', 'content' => 'Terima kasih, apakah bisa dikirim ke alamat rumah?', 'hours_ago' => 4, 'is_read' => false],
                ],
            ],
            [
                'buyer' => 'buyer2@pasaraya.local',
                'seller' => 'seller.batik@pasaraya.local',
                'product' => 'kain-batik-cap',
                'messages' => [
                    ['sender' => 'buyer', 'content' => 'Boleh minta informasi ukuran kain batiknya?', 'hours_ago' => 72, 'is_read' => true],
                    ['sender' => 'seller', 'content' => 'Kain berukuran sekitar 2,4 meter dan lebarnya 1,1 meter.', 'hours_ago' => 36, 'is_read' => true],
                    ['sender' => 'buyer', 'content' => 'Baik, saya akan melihat pilihan motif lainnya juga.', 'hours_ago' => 5, 'is_read' => false],
                ],
            ],
        ];

        foreach ($conversations as $data) {
            $buyer = User::query()->where('email', $data['buyer'])->firstOrFail();
            $seller = User::query()->where('email', $data['seller'])->firstOrFail();
            $store = $seller->store()->firstOrFail();
            $product = Product::query()->where('store_id', $store->id)->where('slug', $data['product'])->firstOrFail();
            $referenceTime = now();
            $latestAt = $referenceTime->copy()->subHours($data['messages'][array_key_last($data['messages'])]['hours_ago']);
            $firstMessageAt = $referenceTime->copy()->subHours($data['messages'][0]['hours_ago']);
            $conversation = Conversation::query()->firstOrCreate(
                ['buyer_id' => $buyer->id, 'store_id' => $store->id],
                ['product_id' => $product->id, 'last_message_at' => $latestAt],
            );
            $this->setTimestamps($conversation, $firstMessageAt, $latestAt);

            foreach ($data['messages'] as $messageData) {
                $sender = $messageData['sender'] === 'buyer' ? $buyer : $seller;
                $createdAt = $referenceTime->copy()->subHours($messageData['hours_ago']);
                $message = Message::query()->firstOrCreate(
                    [
                        'conversation_id' => $conversation->id,
                        'sender_id' => $sender->id,
                        'content' => $messageData['content'],
                    ],
                    [
                        'message_type' => 'text',
                        'is_read' => $messageData['is_read'],
                        'read_at' => $messageData['is_read'] ? $createdAt->copy()->addMinutes(10) : null,
                    ],
                );
                $this->setTimestamps($message, $createdAt, $createdAt);
            }
        }
    }

    private function seedOrderNotifications(Order $order, User $seller, CarbonInterface $createdAt): void
    {
        $read = in_array($order->status, [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED], true);
        $readAt = $read ? $createdAt->copy()->addHour() : null;
        $statusLabel = str_replace('_', ' ', $order->status);

        foreach ([
            [
                'user_id' => $order->buyer_id,
                'title' => 'Pembaruan pesanan',
                'message' => "Pesanan {$order->order_number} {$statusLabel}.",
            ],
            [
                'user_id' => $seller->id,
                'title' => 'Aktivitas pesanan',
                'message' => "Pesanan {$order->order_number} berstatus {$statusLabel}.",
            ],
        ] as $notificationData) {
            Notification::query()->firstOrCreate(
                [
                    'user_id' => $notificationData['user_id'],
                    'type' => 'order',
                    'reference_type' => 'order',
                    'reference_id' => $order->id,
                ],
                [
                    'title' => $notificationData['title'],
                    'message' => $notificationData['message'],
                    'is_read' => $read,
                    'read_at' => $readAt,
                    'created_at' => $createdAt,
                ],
            );
        }
    }

    private function seedAdminVerificationNotification(): void
    {
        $admin = User::query()->where('email', 'admin@pasaraya.local')->firstOrFail();
        $store = Store::query()->where('slug', 'anyaman-rancaekek')->firstOrFail();

        Notification::query()->firstOrCreate(
            [
                'user_id' => $admin->id,
                'type' => 'verification',
                'reference_type' => 'store',
                'reference_id' => $store->id,
            ],
            [
                'title' => 'Toko menunggu verifikasi',
                'message' => "{$store->name} menunggu pemeriksaan admin.",
                'is_read' => false,
                'read_at' => null,
                'created_at' => now()->subDay(),
            ],
        );
    }

    /**
     * @return array<int, string>
     */
    private function sellerEmails(): array
    {
        return [
            'seller@pasaraya.local',
            'seller.batik@pasaraya.local',
            'seller.kopi@pasaraya.local',
            'seller.pending@pasaraya.local',
        ];
    }

    /**
     * @return array<int, array{number: string, buyer: string, seller: string, status: string, payment_status: string, fulfillment: string, days_ago: int, elapsed_minutes: int, buyer_note: string|null, items: array<int, array{product: string, quantity: int, rating?: int, comment?: string, reply?: string}>}>
     */
    private function orders(): array
    {
        return [
            [
                'number' => 'PSR-DEMO-001',
                'buyer' => 'buyer@pasaraya.local',
                'seller' => 'seller@pasaraya.local',
                'status' => Order::STATUS_PENDING_PAYMENT,
                'payment_status' => Payment::STATUS_PENDING,
                'fulfillment' => Delivery::METHOD_SELLER_DELIVERY,
                'days_ago' => 1,
                'elapsed_minutes' => 0,
                'buyer_note' => 'Mohon dikemas dengan rapi.',
                'items' => [['product' => 'keripik-tempe-bandung', 'quantity' => 2]],
            ],
            [
                'number' => 'PSR-DEMO-002',
                'buyer' => 'buyer2@pasaraya.local',
                'seller' => 'seller.batik@pasaraya.local',
                'status' => Order::STATUS_CONFIRMED,
                'payment_status' => Payment::STATUS_PAID,
                'fulfillment' => Delivery::METHOD_PICKUP,
                'days_ago' => 2,
                'elapsed_minutes' => 30,
                'buyer_note' => null,
                'items' => [['product' => 'kain-batik-cap', 'quantity' => 1]],
            ],
            [
                'number' => 'PSR-DEMO-003',
                'buyer' => 'buyer3@pasaraya.local',
                'seller' => 'seller.kopi@pasaraya.local',
                'status' => Order::STATUS_PROCESSING,
                'payment_status' => Payment::STATUS_PAID,
                'fulfillment' => Delivery::METHOD_SELLER_DELIVERY,
                'days_ago' => 4,
                'elapsed_minutes' => 120,
                'buyer_note' => 'Mohon gunakan kemasan yang aman.',
                'items' => [['product' => 'kopi-arabika-puntang', 'quantity' => 2]],
            ],
            [
                'number' => 'PSR-DEMO-004',
                'buyer' => 'buyer4@pasaraya.local',
                'seller' => 'seller@pasaraya.local',
                'status' => Order::STATUS_READY_FOR_PICKUP,
                'payment_status' => Payment::STATUS_PAID,
                'fulfillment' => Delivery::METHOD_PICKUP,
                'days_ago' => 6,
                'elapsed_minutes' => 240,
                'buyer_note' => 'Saya akan mengambil pesanan di toko.',
                'items' => [['product' => 'sambal-roa-rumahan', 'quantity' => 2]],
            ],
            [
                'number' => 'PSR-DEMO-005',
                'buyer' => 'buyer@pasaraya.local',
                'seller' => 'seller.batik@pasaraya.local',
                'status' => Order::STATUS_OUT_FOR_DELIVERY,
                'payment_status' => Payment::STATUS_PAID,
                'fulfillment' => Delivery::METHOD_SELLER_DELIVERY,
                'days_ago' => 8,
                'elapsed_minutes' => 180,
                'buyer_note' => null,
                'items' => [['product' => 'tas-anyaman-bambu', 'quantity' => 1]],
            ],
            [
                'number' => 'PSR-DEMO-006',
                'buyer' => 'buyer2@pasaraya.local',
                'seller' => 'seller.kopi@pasaraya.local',
                'status' => Order::STATUS_COMPLETED,
                'payment_status' => Payment::STATUS_PAID,
                'fulfillment' => Delivery::METHOD_SELLER_DELIVERY,
                'days_ago' => 18,
                'elapsed_minutes' => 2880,
                'buyer_note' => null,
                'items' => [[
                    'product' => 'kopi-arabika-puntang',
                    'quantity' => 2,
                    'rating' => 5,
                    'comment' => 'Aroma kopinya harum dan kemasannya rapi.',
                    'reply' => 'Terima kasih sudah berbelanja. Semoga kopinya cocok.',
                ]],
            ],
            [
                'number' => 'PSR-DEMO-007',
                'buyer' => 'buyer3@pasaraya.local',
                'seller' => 'seller@pasaraya.local',
                'status' => Order::STATUS_COMPLETED,
                'payment_status' => Payment::STATUS_PAID,
                'fulfillment' => Delivery::METHOD_PICKUP,
                'days_ago' => 34,
                'elapsed_minutes' => 2880,
                'buyer_note' => null,
                'items' => [
                    ['product' => 'sale-pisang-cijerah', 'quantity' => 3, 'rating' => 4, 'comment' => 'Rasanya enak dan tidak terlalu manis.'],
                    ['product' => 'keripik-tempe-bandung', 'quantity' => 1, 'rating' => 5, 'comment' => 'Camilannya renyah dan sampai dalam kondisi baik.'],
                ],
            ],
            [
                'number' => 'PSR-DEMO-008',
                'buyer' => 'buyer4@pasaraya.local',
                'seller' => 'seller.batik@pasaraya.local',
                'status' => Order::STATUS_CANCELLED,
                'payment_status' => Payment::STATUS_FAILED,
                'fulfillment' => Delivery::METHOD_SELLER_DELIVERY,
                'days_ago' => 15,
                'elapsed_minutes' => 45,
                'buyer_note' => 'Pembayaran tidak diselesaikan.',
                'items' => [
                    ['product' => 'kain-batik-cap', 'quantity' => 2],
                    ['product' => 'tas-anyaman-bambu', 'quantity' => 1],
                ],
            ],
        ];
    }

    private function setTimestamps(EloquentModel $model, CarbonInterface $createdAt, CarbonInterface $updatedAt): void
    {
        if (! $model->wasRecentlyCreated) {
            return;
        }

        $model->forceFill([
            $model->getCreatedAtColumn() => $createdAt,
            $model->getUpdatedAtColumn() => $updatedAt,
        ])->save();
    }
}
