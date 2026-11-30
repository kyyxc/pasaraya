<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCheckoutRequest;
use App\Services\CheckoutService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Checkout', [
            'deliveryFee' => CheckoutService::DELIVERY_FEE,
            'discountThreshold' => CheckoutService::DISCOUNT_THRESHOLD,
            'discountAmount' => CheckoutService::DISCOUNT_AMOUNT,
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
                'delivery_address' => $validated['delivery_address'],
                'buyer_note' => $validated['buyer_note'] ?? null,
            ],
        );

        return redirect()->route('orders.index')
            ->with('success', 'Pesanan berhasil dibuat. Pembayaran akan segera tersedia.');
    }
}
