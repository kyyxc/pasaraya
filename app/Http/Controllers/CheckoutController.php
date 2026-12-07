<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCheckoutRequest;
use App\Models\Address;
use App\Models\Store;
use App\Services\CheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Checkout', [
            'deliveryFee' => CheckoutService::DELIVERY_FEE,
            'discountThreshold' => CheckoutService::DISCOUNT_THRESHOLD,
            'discountAmount' => CheckoutService::DISCOUNT_AMOUNT,
            'stores' => Store::query()
                ->where('status', Store::STATUS_ACTIVE)
                ->get(['id', 'address'])
                ->mapWithKeys(fn (Store $store): array => [$store->id => ['address' => $store->address]]),
            'addresses' => Address::query()
                ->where('user_id', $request->user()->id)
                ->orderByDesc('is_default')
                ->latest()
                ->get()
                ->map(fn (Address $address): array => [
                    'id' => $address->id,
                    'label' => $address->label,
                    'recipient_name' => $address->recipient_name,
                    'phone' => $address->phone,
                    'address_line' => $address->address_line,
                    'district' => $address->district,
                    'city' => $address->city,
                    'province' => $address->province,
                    'postal_code' => $address->postal_code,
                    'is_default' => $address->is_default,
                ]),
        ]);
    }

    public function store(StoreCheckoutRequest $request, CheckoutService $service): RedirectResponse
    {
        $validated = $request->validated();

        $service->create(
            $request->user(),
            $validated['items'],
            [
                'recipient_name' => $validated['recipient_name'],
                'recipient_phone' => $validated['recipient_phone'],
                'delivery_address' => $validated['delivery_address'] ?? null,
                'buyer_note' => $validated['buyer_note'] ?? null,
                'fulfillment' => $validated['fulfillment'],
            ],
        );

        return redirect()->route('orders.index')
            ->with('success', 'Pesanan berhasil dibuat. Lanjutkan pembayaran melalui Snap di riwayat pesanan.');
    }
}
