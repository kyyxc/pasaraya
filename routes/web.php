<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminPayoutController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BuyerAddressController;
use App\Http\Controllers\BuyerNotificationController;
use App\Http\Controllers\BuyerOrderController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\MidtransController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SellerBankAccountController;
use App\Http\Controllers\SellerController;
use App\Http\Controllers\SellerRefundController;
use App\Http\Controllers\SellerReviewController;
use App\Http\Controllers\SellerWalletController;
use App\Models\Notification;
use App\Services\CheckoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('redirect.non.buyer')->group(function () {
    Route::get('/', [MarketplaceController::class, 'home'])->name('home');
    Route::get('/products', [MarketplaceController::class, 'index'])->name('products');
    Route::get('/products/{product}', [MarketplaceController::class, 'show'])->name('products.show');
    Route::get('/stores/{store:slug}', [MarketplaceController::class, 'store'])->name('stores.show');
    Route::get('/categories', [MarketplaceController::class, 'categories'])->name('categories');
    Route::get('/sell', function () {
        return Inertia::render('Sell', [
            'message' => 'Mulai jualan',
        ]);
    })->name('sell');

    Route::get('/deals', [MarketplaceController::class, 'deals'])->name('deals');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
    Route::get('/register/seller', [AuthController::class, 'showSellerRegister'])->name('register.seller');
    Route::post('/register/seller', [AuthController::class, 'registerSeller'])->name('register.seller.store');
    Route::get('/seller/register', [AuthController::class, 'showSellerRegister']);
    Route::post('/seller/register', [AuthController::class, 'registerSeller']);
    Route::get('/auth/google/redirect', [AuthController::class, 'redirectToGoogle'])->name('auth.google.redirect');
    Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');
});

Route::post('/midtrans/notification', [MidtransController::class, 'notification'])
    ->name('midtrans.notification')
    ->middleware('throttle:60,1');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/chat/conversations/{conversation}/messages', [ChatController::class, 'storeMessage'])
        ->name('chat.messages.store')
        ->middleware('throttle:30,1');
});

Route::middleware(['auth', 'role:seller'])->prefix('seller')->name('seller.')->group(function () {
    Route::get('/dashboard', [SellerController::class, 'dashboard'])->name('dashboard');
    Route::get('/products', [SellerController::class, 'products'])->name('products');
    Route::post('/products', [SellerController::class, 'storeProduct'])->name('products.store');
    Route::put('/products/{product}', [SellerController::class, 'updateProduct'])->name('products.update');
    Route::delete('/products/{product}', [SellerController::class, 'destroyProduct'])->name('products.destroy');
    Route::get('/orders', [SellerController::class, 'orders'])->name('orders');
    Route::patch('/orders/{order}/status', [SellerController::class, 'updateOrderStatus'])->name('orders.updateStatus');
    Route::get('/chat', [SellerController::class, 'chat'])->name('chat');
    Route::get('/statistics', [SellerController::class, 'statistics'])->name('statistics');
    Route::get('/statistics/export', [SellerController::class, 'exportStatistics'])->name('statistics.export');
    Route::get('/store-profile', [SellerController::class, 'storeProfile'])->name('store.profile');
    Route::put('/store-profile', [SellerController::class, 'updateStoreProfile'])->name('store.profile.update');
    Route::get('/account', [SellerController::class, 'account'])->name('account');
    Route::put('/account', [SellerController::class, 'updateAccount'])->name('account.update');
    Route::get('/reviews', [SellerReviewController::class, 'index'])->name('reviews');
    Route::put('/reviews/{review}/reply', [SellerReviewController::class, 'reply'])->name('reviews.reply');
    Route::put('/orders/{order}/delivery', [SellerController::class, 'updateDelivery'])->name('orders.delivery.update');
    Route::post('/orders/{order}/refund-requests', [SellerRefundController::class, 'store'])->name('orders.refund-requests.store');
    Route::patch('/notifications/{notification}/read', [BuyerNotificationController::class, 'markRead'])->name('notifications.read');
    Route::get('/wallet', [SellerWalletController::class, 'index'])->name('wallet');
    Route::post('/wallet/payouts', [SellerWalletController::class, 'requestPayout'])->name('wallet.payouts.store');
    Route::post('/wallet/payouts/{payout}/cancel', [SellerWalletController::class, 'cancelPayout'])->name('wallet.payouts.cancel');
    Route::post('/bank-accounts', [SellerBankAccountController::class, 'store'])->name('bank-accounts.store');
    Route::put('/bank-accounts/{bankAccount}', [SellerBankAccountController::class, 'update'])->name('bank-accounts.update');
    Route::delete('/bank-accounts/{bankAccount}', [SellerBankAccountController::class, 'destroy'])->name('bank-accounts.destroy');
    Route::post('/bank-accounts/{bankAccount}/primary', [SellerBankAccountController::class, 'primary'])->name('bank-accounts.primary');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/products', [AdminController::class, 'products'])->name('products');
    Route::post('/products', [AdminController::class, 'storeProduct'])->name('products.store');
    Route::put('/products/{product}', [AdminController::class, 'updateProduct'])->name('products.update');
    Route::delete('/products/{product}', [AdminController::class, 'destroyProduct'])->name('products.destroy');
    Route::get('/stores', [AdminController::class, 'stores'])->name('stores');
    Route::patch('/stores/{store}/status', [AdminController::class, 'updateStoreStatus'])->name('stores.updateStatus');
    Route::delete('/stores/{store}', [AdminController::class, 'destroyStore'])->name('stores.destroy');
    Route::get('/orders', [AdminController::class, 'orders'])->name('orders');
    Route::patch('/orders/{order}/status', [AdminController::class, 'updateOrderStatus'])->name('orders.updateStatus');
    Route::get('/users', [AdminController::class, 'users'])->name('users');
    Route::get('/revenue', [AdminController::class, 'revenue'])->name('revenue');
    Route::get('/payouts/{payout}', [AdminPayoutController::class, 'show'])->name('payouts.show');
    Route::get('/refunds', [SellerRefundController::class, 'adminIndex'])->name('refunds.index');
    Route::post('/refunds/{refundRequest}/approve', [SellerRefundController::class, 'approve'])->name('refunds.approve');
    Route::post('/refunds/{refundRequest}/complete', [SellerRefundController::class, 'complete'])->name('refunds.complete');
    Route::post('/refunds/{refundRequest}/reject', [SellerRefundController::class, 'reject'])->name('refunds.reject');
    Route::get('/bank-accounts/{bankAccount}', [AdminPayoutController::class, 'showBankAccount'])->name('bank-accounts.show');
    Route::post('/payouts/{payout}/process', [AdminPayoutController::class, 'process'])->name('payouts.process');
    Route::post('/payouts/{payout}/reject', [AdminPayoutController::class, 'reject'])->name('payouts.reject');
    Route::patch('/bank-accounts/{bankAccount}/verification', [AdminPayoutController::class, 'verifyBankAccount'])->name('bank-accounts.verify');
    Route::put('/commission-rate', [AdminController::class, 'updateCommissionRate'])->name('commission-rate.update');
    Route::put('/commission-rules', [AdminController::class, 'updateCommissionRule'])->name('commission-rules.update');
    Route::get('/categories', [AdminController::class, 'categories'])->name('categories');
    Route::post('/categories', [AdminController::class, 'storeCategory'])->name('categories.store');
    Route::put('/categories/{category}', [AdminController::class, 'updateCategory'])->name('categories.update');
    Route::delete('/categories/{category}', [AdminController::class, 'destroyCategory'])->name('categories.destroy');
    Route::get('/reviews', [AdminController::class, 'reviews'])->name('reviews');
    Route::get('/promotions', [AdminController::class, 'promotions'])->name('promotions');
    Route::post('/promotions', [AdminController::class, 'storePromotion'])->name('promotions.store');
    Route::put('/promotions/{promotion}', [AdminController::class, 'updatePromotion'])->name('promotions.update');
    Route::delete('/promotions/{promotion}', [AdminController::class, 'destroyPromotion'])->name('promotions.destroy');
    Route::get('/notifications', [AdminController::class, 'notifications'])->name('notifications');
    Route::post('/notifications', [AdminController::class, 'storeNotification'])->name('notifications.store');
    Route::get('/reports', [AdminController::class, 'reports'])->name('reports');
    Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
});

Route::middleware(['auth', 'redirect.non.buyer'])->group(function () {
    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
    Route::post('/orders/{order}/payment/token', [MidtransController::class, 'token'])->name('orders.payment.token');
    Route::post('/products/{product}/reviews', [ReviewController::class, 'store'])->name('products.reviews.store');
    Route::post('/products/{product}/chat', [ChatController::class, 'start'])->name('products.chat');
    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
    Route::post('/favorites/{product}', [FavoriteController::class, 'store'])->name('favorites.store');
    Route::delete('/favorites/{product}', [FavoriteController::class, 'destroy'])->name('favorites.destroy');
    Route::get('/addresses', [BuyerAddressController::class, 'index'])->name('addresses.index');
    Route::post('/addresses', [BuyerAddressController::class, 'store'])->name('addresses.store');
    Route::put('/addresses/{address}', [BuyerAddressController::class, 'update'])->name('addresses.update');
    Route::delete('/addresses/{address}', [BuyerAddressController::class, 'destroy'])->name('addresses.destroy');
    Route::post('/addresses/{address}/default', [BuyerAddressController::class, 'setDefault'])->name('addresses.default');
    Route::patch('/notifications/{notification}/read', [BuyerNotificationController::class, 'markRead'])->name('notifications.read');
    Route::get('/orders', [BuyerOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [BuyerOrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/cancel', [BuyerOrderController::class, 'cancel'])->name('orders.cancel');
    Route::patch('/orders/{order}/received', [BuyerOrderController::class, 'confirmReceived'])->name('orders.received');

    Route::get('/cart', function () {
        return Inertia::render('Cart', [
            'message' => 'Keranjang Anda',
            'deliveryFee' => CheckoutService::DELIVERY_FEE,
            'discountThreshold' => CheckoutService::DISCOUNT_THRESHOLD,
            'discountAmount' => CheckoutService::DISCOUNT_AMOUNT,
        ]);
    })->name('cart');

    Route::get('/chat', [MarketplaceController::class, 'chat'])->name('chat');

    Route::get('/profile', function (Request $request) {
        $user = $request->user();

        if (! $user) {
            abort(403);
        }

        $notifications = Notification::forUser($user)
            ->map(fn (Notification $notification) => [
                'id' => $notification->id,
                'title' => $notification->title,
                'message' => $notification->message,
                'type' => $notification->type,
                'target' => $notification->reference_type ?? 'all',
                'is_read' => (bool) $notification->is_read,
                'can_mark_read' => (int) $notification->user_id === (int) $user->id,
                'created_at' => $notification->created_at?->format('d M Y H:i'),
            ])
            ->values()
            ->all();

        return Inertia::render('User/Profile', [
            'message' => 'Selamat datang di profil Anda',
            'user' => $user ? [
                'id' => $user->id,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'is_active' => (bool) $user->is_active,
                'is_staff' => (bool) $user->is_staff,
                'date_joined' => $user->date_joined?->toISOString(),
            ] : null,
            'notifications' => $notifications,
        ]);
    })->name('profile');

    Route::put('/profile', function (Request $request) {
        $user = $request->user();

        if (! $user) {
            abort(403);
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:150'],
            'last_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $user->fill([
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'] ?? '',
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'],
        ]);

        if (! empty($validated['password'])) {
            $user->password = $validated['password'];
        }

        $user->save();

        return redirect()->route('profile')->with('success', 'Profil berhasil diperbarui.');
    })->name('profile.update');
});
