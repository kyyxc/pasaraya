<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Delivery;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PayoutRequest;
use App\Models\PlatformCommission;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Review;
use App\Models\SellerBankAccount;
use App\Models\SellerWalletTransaction;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\DemoPayoutTransferProvider;
use App\Services\InAppNotificationService;
use App\Services\InventoryReservationService;
use App\Services\MidtransPaymentService;
use App\Services\PayoutTransferProvider;
use App\Services\PlatformCommissionService;
use App\Services\SellerWalletService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AdminController extends Controller
{
    public function dashboard()
    {
        $now = now();
        $startOfMonth = $now->copy()->startOfMonth();
        $previousMonthStart = $startOfMonth->copy()->subMonth();
        $previousMonthEnd = $startOfMonth->copy()->subSecond();
        $monthsBack = [];

        for ($i = 5; $i >= 0; $i--) {
            $month = $now->copy()->subMonths($i)->startOfMonth();
            $monthsBack[] = $month;
        }

        $revenueChart = [];
        $transactionChart = [];
        $userGrowth = [];
        $sellerGrowth = [];

        foreach ($monthsBack as $month) {
            $monthStart = $month->copy()->startOfMonth();
            $monthEnd = $month->copy()->endOfMonth();

            $monthlyRevenue = (float) Order::query()->whereBetween('created_at', [$monthStart, $monthEnd])->sum('total');
            $monthlyOrders = Order::query()->whereBetween('created_at', [$monthStart, $monthEnd])->count();

            $revenueChart[] = [
                'label' => $month->translatedFormat('M'),
                'value' => $monthlyRevenue,
            ];

            $transactionChart[] = [
                'label' => $month->translatedFormat('M'),
                'value' => $monthlyOrders,
            ];

            $buyerCount = User::query()->where('role', User::ROLE_BUYER)->whereBetween('date_joined', [$monthStart, $monthEnd])->count();
            $sellerCount = User::query()->where('role', User::ROLE_SELLER)->whereBetween('date_joined', [$monthStart, $monthEnd])->count();

            $userGrowth[] = [
                'month' => $month->translatedFormat('M'),
                'buyers' => $buyerCount,
                'sellers' => $sellerCount,
            ];

            $sellerGrowth[] = [
                'month' => $month->translatedFormat('M'),
                'value' => $sellerCount,
            ];
        }

        $orderStatus = [
            ['label' => 'Menunggu Pembayaran', 'value' => Order::query()->where('status', Order::STATUS_PENDING_PAYMENT)->count(), 'color' => '#f59e0b'],
            ['label' => 'Diproses', 'value' => Order::query()->where('status', Order::STATUS_PROCESSING)->count(), 'color' => '#8b5cf6'],
            ['label' => 'Dalam Pengiriman', 'value' => Order::query()->where('status', Order::STATUS_OUT_FOR_DELIVERY)->count(), 'color' => '#38bdf8'],
            ['label' => 'Selesai', 'value' => Order::query()->where('status', Order::STATUS_COMPLETED)->count(), 'color' => '#10b981'],
            ['label' => 'Dibatalkan', 'value' => Order::query()->where('status', Order::STATUS_CANCELLED)->count(), 'color' => '#ef4444'],
        ];

        $bestProducts = OrderItem::query()
            ->select('product_id', DB::raw('SUM(quantity) as sales'), DB::raw('SUM(subtotal) as revenue'))
            ->groupBy('product_id')
            ->orderByDesc('sales')
            ->limit(4)
            ->get()
            ->map(function ($row) {
                $product = Product::query()->find($row->product_id);

                return [
                    'name' => $product?->name ?? 'Produk tidak ditemukan',
                    'sales' => (int) ($row->sales ?? 0),
                    'revenue' => (float) ($row->revenue ?? 0),
                ];
            })
            ->values()
            ->all();

        $topStores = Order::query()
            ->select('store_id', DB::raw('SUM(total) as gmv'), DB::raw('COUNT(*) as orders'))
            ->groupBy('store_id')
            ->orderByDesc('gmv')
            ->limit(4)
            ->get()
            ->map(function ($row) {
                $store = Store::query()->find($row->store_id);

                return [
                    'name' => $store?->name ?? 'Toko tidak ditemukan',
                    'gmv' => (float) ($row->gmv ?? 0),
                    'orders' => (int) ($row->orders ?? 0),
                ];
            })
            ->values()
            ->all();

        $recentSeller = User::query()->where('role', User::ROLE_SELLER)->latest('date_joined')->first();
        $recentProduct = Product::query()->latest('created_at')->first();
        $latestOrder = Order::query()->latest('created_at')->first();
        $pendingStore = Store::query()->where('status', Store::STATUS_PENDING)->latest('created_at')->first();
        $lowRatedReviewCount = Review::query()->where('rating', '<=', 2)->count();
        $lowRatedReview = Review::query()
            ->with('orderItem.product')
            ->where('rating', '<=', 2)
            ->latest('created_at')
            ->first();
        $lowRatedProduct = $lowRatedReview?->orderItem?->product?->name;

        $recentActivity = [
            [
                'type' => 'seller_new',
                'title' => 'Seller baru mendaftar',
                'detail' => $recentSeller ? $recentSeller->first_name.' '.$recentSeller->last_name.' berhasil mendaftar.' : 'Belum ada seller baru.',
                'time' => $recentSeller ? $recentSeller->date_joined?->diffForHumans() : '-',
            ],
            [
                'type' => 'product_new',
                'title' => 'Produk baru ditambahkan',
                'detail' => $recentProduct ? $recentProduct->name.' dipublikasikan ke marketplace.' : 'Belum ada produk baru.',
                'time' => $recentProduct ? $recentProduct->created_at?->diffForHumans() : '-',
            ],
            [
                'type' => 'transaction',
                'title' => 'Transaksi terbaru',
                'detail' => $latestOrder ? 'Order '.$latestOrder->order_number.' berhasil diproses.' : 'Belum ada transaksi.',
                'time' => $latestOrder ? $latestOrder->created_at?->diffForHumans() : '-',
            ],
            [
                'type' => 'verification',
                'title' => 'Pengajuan verifikasi toko',
                'detail' => $pendingStore ? $pendingStore->name.' menunggu review admin.' : 'Tidak ada toko menunggu verifikasi.',
                'time' => $pendingStore ? $pendingStore->created_at?->diffForHumans() : '-',
            ],
            [
                'type' => 'report',
                'title' => 'Ulasan perlu ditinjau',
                'detail' => $lowRatedReviewCount > 0
                    ? $lowRatedReviewCount.' ulasan rating rendah; terbaru: '.($lowRatedProduct ?? 'Produk tidak tersedia').'.'
                    : 'Belum ada ulasan rating rendah.',
                'time' => $lowRatedReview?->created_at?->diffForHumans() ?? '-',
            ],
        ];

        $users = User::query()->latest('date_joined')->limit(5)->get()->map(function (User $user) {
            return [
                'name' => trim($user->first_name.' '.$user->last_name),
                'email' => $user->email,
                'phone' => $user->phone ?? '-',
                'role' => ucfirst($user->role),
                'status' => $user->is_active ? 'Active' : 'Inactive',
                'joined' => $user->date_joined?->format('Y-m-d'),
                'orders' => Order::query()->where('buyer_id', $user->id)->count(),
            ];
        })->values()->all();

        $pendingVerifications = Store::query()->where('status', Store::STATUS_PENDING)->latest('created_at')->limit(2)->get()->map(function (Store $store) {
            return [
                'store' => $store->name,
                'owner' => trim(($store->owner?->first_name ?? '').' '.($store->owner?->last_name ?? '')) ?: 'Owner',
                'date' => $store->created_at?->format('Y-m-d'),
            ];
        })->values()->all();

        $financials = $this->financialSummary();
        $currentMonthFinancials = $this->financialSummary($startOfMonth, $now);
        $previousMonthFinancials = $this->financialSummary($previousMonthStart, $previousMonthEnd);
        $activeStatuses = [
            Order::STATUS_PENDING_PAYMENT,
            Order::STATUS_CONFIRMED,
            Order::STATUS_PROCESSING,
            Order::STATUS_READY_FOR_PICKUP,
            Order::STATUS_OUT_FOR_DELIVERY,
        ];

        $stats = [
            'total_users' => User::query()->count(),
            'total_stores' => Store::query()->count(),
            'total_products' => Product::query()->count(),
            'total_transactions' => Order::query()->count(),
            'total_revenue' => $financials['platform_revenue'],
            'total_gmv' => $financials['gmv'],
            'total_commission' => $financials['projected_commission'],
            'active_transactions' => Order::query()->whereIn('status', $activeStatuses)->count(),
        ];

        $statChanges = [
            'total_users' => $this->growthPercentage(
                User::query()->whereBetween('date_joined', [$startOfMonth, $now])->count(),
                User::query()->whereBetween('date_joined', [$previousMonthStart, $previousMonthEnd])->count(),
            ),
            'total_stores' => $this->growthPercentage(
                Store::query()->whereBetween('created_at', [$startOfMonth, $now])->count(),
                Store::query()->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd])->count(),
            ),
            'total_products' => $this->growthPercentage(
                Product::query()->whereBetween('created_at', [$startOfMonth, $now])->count(),
                Product::query()->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd])->count(),
            ),
            'total_transactions' => $this->growthPercentage(
                Order::query()->whereBetween('created_at', [$startOfMonth, $now])->count(),
                Order::query()->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd])->count(),
            ),
            'total_revenue' => $this->growthPercentage(
                $currentMonthFinancials['platform_revenue'],
                $previousMonthFinancials['platform_revenue'],
            ),
            'total_gmv' => $this->growthPercentage(
                $currentMonthFinancials['gmv'],
                $previousMonthFinancials['gmv'],
            ),
            'total_commission' => $this->growthPercentage(
                $currentMonthFinancials['projected_commission'],
                $previousMonthFinancials['projected_commission'],
            ),
            'active_transactions' => $this->growthPercentage(
                Order::query()->whereIn('status', $activeStatuses)->whereBetween('created_at', [$startOfMonth, $now])->count(),
                Order::query()->whereIn('status', $activeStatuses)->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd])->count(),
            ),
        ];

        return Inertia::render('Admin/AdminDashboard', [
            'stats' => $stats,
            'statChanges' => $statChanges,
            'revenueChart' => $revenueChart,
            'transactionChart' => $transactionChart,
            'userGrowth' => $userGrowth,
            'sellerGrowth' => $sellerGrowth,
            'orderStatus' => $orderStatus,
            'bestProducts' => $bestProducts,
            'topStores' => $topStores,
            'recentActivity' => $recentActivity,
            'users' => $users,
            'pendingVerifications' => $pendingVerifications,
        ]);
    }

    public function storeProduct(Request $request)
    {
        $validated = $request->validate([
            'store_id' => ['required', 'exists:stores,id'],
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'weight_grams' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', Rule::in([Product::STATUS_DRAFT, Product::STATUS_ACTIVE, Product::STATUS_INACTIVE, Product::STATUS_OUT_OF_STOCK])],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        $store = Store::query()->findOrFail($validated['store_id']);
        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $validated['category_id'],
            'name' => $validated['name'],
            'slug' => $this->makeUniqueSlug($store->id, $validated['name']),
            'description' => $validated['description'] ?? null,
            'price' => $validated['price'],
            'stock' => $validated['stock'],
            'weight_grams' => $validated['weight_grams'] ?? null,
            'status' => $validated['status'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($request->hasFile('image')) {
            $this->savePrimaryImage($product, $request->file('image'));
        }

        return redirect()->route('admin.products')->with('success', 'Produk berhasil ditambahkan.');
    }

    public function updateProduct(Request $request, Product $product)
    {
        $validated = $request->validate([
            'store_id' => ['nullable', 'exists:stores,id'],
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'weight_grams' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', Rule::in([Product::STATUS_DRAFT, Product::STATUS_ACTIVE, Product::STATUS_INACTIVE, Product::STATUS_OUT_OF_STOCK])],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        $storeId = $validated['store_id'] ?? $product->store_id;
        $product->update([
            'store_id' => $storeId,
            'category_id' => $validated['category_id'],
            'name' => $validated['name'],
            'slug' => $this->makeUniqueSlug($storeId, $validated['name'], $product->id),
            'description' => $validated['description'] ?? null,
            'price' => $validated['price'],
            'stock' => $validated['stock'],
            'weight_grams' => $validated['weight_grams'] ?? null,
            'status' => $validated['status'],
            'updated_at' => now(),
        ]);

        if ($request->hasFile('image')) {
            $this->savePrimaryImage($product, $request->file('image'));
        }

        return redirect()->route('admin.products')->with('success', 'Produk berhasil diperbarui.');
    }

    public function destroyProduct(Product $product)
    {
        $product->delete();

        return redirect()->route('admin.products')->with('success', 'Produk berhasil dihapus.');
    }

    public function products(Request $request)
    {
        $query = Product::query()->with(['store', 'category', 'images']);

        if ($request->filled('q')) {
            $term = trim((string) $request->input('q'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('slug', 'like', "%{$term}%")
                    ->orWhereHas('store', function ($storeQuery) use ($term) {
                        $storeQuery->where('name', 'like', "%{$term}%");
                    });
            });
        }

        if ($request->filled('category') && $request->input('category') !== 'all') {
            $categoryName = trim((string) $request->input('category'));
            $category = Category::query()->where('name', $categoryName)->first();

            if ($category) {
                $query->where('category_id', $category->id);
            }
        }

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $status = (string) $request->input('status');

            if ($status === 'low_stock') {
                $query->where('stock', '>', 0)->where('stock', '<=', 5);
            } elseif ($status === 'out_of_stock') {
                $query->where(function ($stockQuery) {
                    $stockQuery->where('stock', '<=', 0)
                        ->orWhere('status', Product::STATUS_OUT_OF_STOCK);
                });
            } else {
                $query->where('status', $status);
            }
        }

        $query->orderByDesc('created_at');

        $categories = Category::query()->orderBy('name')->pluck('name')->all();
        array_unshift($categories, 'Semua Kategori');

        $categoryOptions = Category::query()->orderBy('name')->get()->map(fn (Category $category) => [
            'id' => $category->id,
            'name' => $category->name,
        ])->values()->all();

        $stores = Store::query()->orderBy('name')->get()->map(fn (Store $store) => [
            'id' => $store->id,
            'name' => $store->name,
        ])->values()->all();

        $products = $query->get()->map(function (Product $product) {
            $images = $product->images
                ->map(fn ($image) => $this->normalizeProductImage($image->image))
                ->filter()
                ->values()
                ->all();

            return [
                'id' => $product->id,
                'store_id' => $product->store_id,
                'category_id' => $product->category_id,
                'name' => $product->name,
                'description' => $product->description,
                'category' => $product->category?->name ?? 'Uncategorized',
                'seller' => $product->store?->name ?? 'Unknown Seller',
                'stock' => (int) $product->stock,
                'price' => (float) $product->price,
                'weight_grams' => $product->weight_grams,
                'status' => $this->productStatusLabel($product),
                'status_value' => $product->status,
                'rating' => $this->productRating($product),
                'image' => $images[0] ?? null,
                'images' => $images,
                'created_at' => $product->created_at?->toISOString(),
            ];
        })->values()->all();

        $filters = [
            'q' => (string) $request->input('q', ''),
            'category' => (string) $request->input('category', 'Semua Kategori'),
            'status' => (string) $request->input('status', 'all'),
        ];

        return Inertia::render('Admin/AdminProducts', [
            'stats' => [
                'total_products' => Product::query()->count(),
                'active_products' => Product::query()->where('status', Product::STATUS_ACTIVE)->count(),
                'out_of_stock' => Product::query()->where(function ($q) {
                    $q->where('stock', '<=', 0)->orWhere('status', Product::STATUS_OUT_OF_STOCK);
                })->count(),
                'low_stock' => Product::query()->where('stock', '>', 0)->where('stock', '<=', 5)->count(),
                'rejected_products' => Product::query()->where('status', Product::STATUS_INACTIVE)->count(),
            ],
            'categories' => $categories,
            'categoryOptions' => $categoryOptions,
            'stores' => $stores,
            'filters' => $filters,
            'products' => $products,
        ]);
    }

    public function updateStoreStatus(Request $request, Store $store)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(Store::statuses())],
        ]);

        $store->update([
            'status' => $validated['status'],
            'updated_at' => now(),
        ]);

        return redirect()->route('admin.stores')->with('success', 'Status toko berhasil diperbarui.');
    }

    public function destroyStore(Store $store)
    {
        $store->delete();

        return redirect()->route('admin.stores')->with('success', 'Toko berhasil dihapus.');
    }

    public function stores(Request $request)
    {
        $query = Store::query()->with(['owner', 'products']);

        if ($request->filled('q')) {
            $term = trim((string) $request->input('q'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhereHas('owner', function ($ownerQuery) use ($term) {
                        $ownerQuery->where('first_name', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%");
                    });
            });
        }

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $status = (string) $request->input('status');
            $query->where('status', $this->mapStoreStatusValue($status));
        }

        $stores = $query->orderByDesc('created_at')->get()->map(function (Store $store) {
            return [
                'id' => $store->id,
                'name' => $store->name,
                'owner' => trim(($store->owner?->first_name ?? '').' '.($store->owner?->last_name ?? '')) ?: 'Owner',
                'owner_id' => $store->owner_id,
                'description' => $store->description ?: 'Tidak ada deskripsi toko.',
                'address' => $store->address ?: 'Alamat belum diisi',
                'phone' => $store->phone ?: '-',
                'status' => $this->storeStatusLabel($store->status),
                'status_value' => $store->status,
                'products' => $store->products()->count(),
                'sales' => $this->formatShortCurrency((float) Order::query()->where('store_id', $store->id)->sum('total')),
                'rating' => $this->storeRating($store).' / 5',
                'verification' => $this->storeVerificationLabel($store->status),
            ];
        })->values()->all();

        $summary = [
            'total_stores' => Store::query()->count(),
            'active_stores' => Store::query()->where('status', Store::STATUS_ACTIVE)->count(),
            'pending_stores' => Store::query()->where('status', Store::STATUS_PENDING)->count(),
            'total_sales' => (float) Order::query()->sum('total'),
        ];

        return Inertia::render('Admin/AdminStores', [
            'summary' => $summary,
            'stores' => $stores,
        ]);
    }

    private function normalizeProductImage(?string $image): ?string
    {
        if (blank($image)) {
            return null;
        }

        if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://') || str_starts_with($image, '/')) {
            return $image;
        }

        return Storage::disk('public')->url($image);
    }

    private function savePrimaryImage(Product $product, UploadedFile $file): void
    {
        $path = $file->storePubliclyAs('products', uniqid().'.'.$file->extension(), 'public');
        $imageUrl = Storage::disk('public')->url($path);

        $product->images()->delete();
        $product->images()->create([
            'image' => $imageUrl,
            'alt_text' => $product->name,
            'is_primary' => true,
            'sort_order' => 0,
            'created_at' => now(),
        ]);
    }

    private function makeUniqueSlug(int $storeId, string $name, ?int $excludeId = null): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $suffix = 1;

        while (Product::query()
            ->where('store_id', $storeId)
            ->where('slug', $slug)
            ->when($excludeId !== null, fn ($query) => $query->whereKeyNot($excludeId))
            ->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function makeCategorySlug(string $name, ?int $excludeId = null): string
    {
        $base = Str::slug($name) ?: 'kategori';
        $slug = $base;
        $suffix = 1;

        while (Category::query()
            ->where('slug', $slug)
            ->when($excludeId !== null, fn ($query) => $query->whereKeyNot($excludeId))
            ->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function productStatusLabel(Product $product): string
    {
        if ($product->stock <= 0 || $product->status === Product::STATUS_OUT_OF_STOCK) {
            return 'Out of Stock';
        }

        if ($product->stock > 0 && $product->stock <= 5) {
            return 'Low Stock';
        }

        if ($product->status === Product::STATUS_INACTIVE) {
            return 'Inactive';
        }

        return 'Active';
    }

    private function productRating(Product $product): float
    {
        return (float) DB::table('reviews')
            ->join('order_items', 'order_items.id', '=', 'reviews.order_item_id')
            ->where('order_items.product_id', $product->id)
            ->avg('reviews.rating') ?? 0;
    }

    private function storeStatusLabel(string $status): string
    {
        return match ($status) {
            Store::STATUS_ACTIVE => 'Active',
            Store::STATUS_SUSPENDED => 'Suspended',
            Store::STATUS_PENDING => 'Pending',
            default => ucfirst((string) $status),
        };
    }

    private function mapStoreStatusValue(string $status): string
    {
        return match ($status) {
            'active' => Store::STATUS_ACTIVE,
            'pending' => Store::STATUS_PENDING,
            'suspended' => Store::STATUS_SUSPENDED,
            default => Store::STATUS_PENDING,
        };
    }

    private function storeVerificationLabel(string $status): string
    {
        return match ($status) {
            Store::STATUS_ACTIVE => 'Verified',
            Store::STATUS_PENDING => 'Review',
            Store::STATUS_SUSPENDED => 'Hold',
            default => 'Review',
        };
    }

    private function storeRating(Store $store): float
    {
        return (float) DB::table('reviews')
            ->join('order_items', 'order_items.id', '=', 'reviews.order_item_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('products.store_id', $store->id)
            ->avg('reviews.rating') ?? 0;
    }

    private function notificationTargetLabel(string $target): string
    {
        return match ($target) {
            'all' => 'Semua',
            'buyer' => 'Buyer',
            'seller' => 'Seller',
            'admin' => 'Admin',
            default => ucfirst($target),
        };
    }

    private function promotionStatusLabel(string $status): string
    {
        return match ($status) {
            Promotion::STATUS_ACTIVE => 'Active',
            Promotion::STATUS_SCHEDULED => 'Scheduled',
            Promotion::STATUS_DRAFT => 'Draft',
            default => 'Inactive',
        };
    }

    private function promotionPeriodLabel(Promotion $promotion): string
    {
        $start = $promotion->starts_at ? $promotion->starts_at->translatedFormat('d M Y') : 'Segera';
        $end = $promotion->ends_at ? $promotion->ends_at->translatedFormat('d M Y') : 'Tidak dibatasi';

        return $start.' - '.$end;
    }

    private function formatShortCurrency(float $amount): string
    {
        if ($amount >= 1000000) {
            return 'Rp '.number_format($amount / 1000000, 1, ',', '.').'M';
        }

        if ($amount >= 1000) {
            return 'Rp '.number_format($amount / 1000, 1, ',', '.').'K';
        }

        return 'Rp '.number_format((int) $amount, 0, ',', '.');
    }

    private function orderStatusLabel(Order $order, ?Payment $payment = null): string
    {
        if ($payment && $payment->status === Payment::STATUS_REFUNDED) {
            return 'Refunded';
        }

        return match ($order->status) {
            Order::STATUS_PENDING_PAYMENT => 'Pending',
            Order::STATUS_CONFIRMED => 'Paid',
            Order::STATUS_PROCESSING => 'Processing',
            Order::STATUS_READY_FOR_PICKUP => 'Ready for Pickup',
            Order::STATUS_OUT_FOR_DELIVERY => 'Shipped',
            Order::STATUS_COMPLETED => 'Completed',
            Order::STATUS_CANCELLED => 'Cancelled',
            default => 'Pending',
        };
    }

    private function paymentStatusLabel(string $status): string
    {
        return match ($status) {
            Payment::STATUS_PAID => 'Success',
            Payment::STATUS_PENDING => 'Pending',
            Payment::STATUS_REFUNDED, Payment::STATUS_PARTIALLY_REFUNDED => 'Refunded',
            Payment::STATUS_FAILED => 'Failed',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    private function paymentMethodLabel(?string $method): string
    {
        return match ($method) {
            Payment::METHOD_BANK_TRANSFER => 'Transfer Bank',
            Payment::METHOD_E_WALLET => 'E-Wallet',
            Payment::METHOD_CASH_PICKUP => 'Cash Pickup',
            Payment::METHOD_CASH_ON_DELIVERY => 'Cash on Delivery',
            default => 'Belum ditentukan',
        };
    }

    private function deliveryModeLabel(Order $order): string
    {
        return in_array($order->status, [Order::STATUS_READY_FOR_PICKUP, Order::STATUS_OUT_FOR_DELIVERY], true)
            ? 'Pickup'
            : 'Delivery';
    }

    public function orders(Request $request)
    {
        $query = Order::query()->with(['buyer', 'store', 'items.product']);

        if ($request->filled('q')) {
            $term = trim((string) $request->input('q'));
            $query->where(function ($orderQuery) use ($term) {
                $orderQuery->where('order_number', 'like', "%{$term}%")
                    ->orWhereHas('buyer', function ($buyerQuery) use ($term) {
                        $buyerQuery->where('first_name', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%")
                            ->orWhere('email', 'like', "%{$term}%");
                    })
                    ->orWhereHas('store', function ($storeQuery) use ($term) {
                        $storeQuery->where('name', 'like', "%{$term}%");
                    });
            });
        }

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', (string) $request->input('status'));
        }

        $statuses = [
            'all',
            Order::STATUS_PENDING_PAYMENT,
            Order::STATUS_CONFIRMED,
            Order::STATUS_PROCESSING,
            Order::STATUS_READY_FOR_PICKUP,
            Order::STATUS_OUT_FOR_DELIVERY,
            Order::STATUS_COMPLETED,
            Order::STATUS_CANCELLED,
        ];

        $orders = $query->latest('created_at')->get()->map(function (Order $order) {
            $payment = Payment::query()->where('order_id', $order->id)->latest('paid_at')->first();
            $buyerName = trim(($order->buyer?->first_name ?? '').' '.($order->buyer?->last_name ?? '')) ?: 'Pembeli';
            $sellerName = $order->store?->name ?? 'Toko';
            $itemCount = $order->items()->sum('quantity');

            return [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'buyer' => $buyerName,
                'seller' => $sellerName,
                'status' => $this->orderStatusLabel($order, $payment),
                'status_value' => $order->status,
                'date' => $order->created_at?->translatedFormat('d M Y') ?? '-',
                'payment' => $payment ? $this->paymentStatusLabel($payment->status) : 'Belum bayar',
                'delivery' => $this->deliveryModeLabel($order),
                'total' => 'Rp '.number_format((float) $order->total, 0, ',', '.'),
                'pickup' => in_array($order->status, [Order::STATUS_READY_FOR_PICKUP, Order::STATUS_OUT_FOR_DELIVERY], true),
                'paymentMethod' => $this->paymentMethodLabel($payment?->method),
                'address' => $order->delivery_address ?: 'Alamat belum diisi',
                'items' => $itemCount.' item',
                'recipient_name' => $order->recipient_name ?: $buyerName,
                'recipient_phone' => $order->recipient_phone ?? '-',
                'subtotal' => (float) $order->subtotal,
                'delivery_fee' => (float) $order->delivery_fee,
                'discount_amount' => (float) $order->discount_amount,
            ];
        })->values()->all();

        $summary = [
            'total_orders' => Order::query()->count(),
            'paid_orders' => Order::query()->whereIn('status', [
                Order::STATUS_CONFIRMED,
                Order::STATUS_PROCESSING,
                Order::STATUS_READY_FOR_PICKUP,
                Order::STATUS_OUT_FOR_DELIVERY,
                Order::STATUS_COMPLETED,
            ])->count(),
            'processing_orders' => Order::query()->where('status', Order::STATUS_PROCESSING)->count(),
            'shipped_orders' => Order::query()->where('status', Order::STATUS_OUT_FOR_DELIVERY)->count(),
            'completed_orders' => Order::query()->where('status', Order::STATUS_COMPLETED)->count(),
        ];

        return Inertia::render('Admin/AdminOrders', [
            'summary' => $summary,
            'orders' => $orders,
            'filters' => [
                'q' => (string) $request->input('q', ''),
                'status' => (string) $request->input('status', 'all'),
            ],
            'statuses' => $statuses,
        ]);
    }

    public function users()
    {
        $users = User::query()->latest('date_joined')->get()->map(function (User $user) {
            return [
                'name' => trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: 'User',
                'email' => $user->email,
                'phone' => $user->phone ?? '-',
                'role' => ucfirst($user->role),
                'status' => $user->is_active ? 'Active' : 'Suspended',
                'joined' => $user->date_joined?->format('Y-m-d') ?? '-',
                'orders' => Order::query()->where('buyer_id', $user->id)->count(),
            ];
        })->values()->all();

        return Inertia::render('Admin/AdminUsers', [
            'users' => $users,
        ]);
    }

    public function revenue(Request $request, PayoutTransferProvider $payoutProvider)
    {
        $financials = $this->financialSummary();
        $gmv = $financials['gmv'];
        $platformCommission = $financials['projected_commission'];
        $sellerRevenue = $gmv - $platformCommission;
        $ledgerBalances = SellerWalletTransaction::query()->selectRaw('balance_type, SUM(amount) as total')->groupBy('balance_type')->pluck('total', 'balance_type');
        $walletTotals = [
            'pending_balance' => (int) ($ledgerBalances['pending'] ?? 0),
            'available_balance' => (int) ($ledgerBalances['available'] ?? 0),
            'total_earnings' => (int) SellerWalletTransaction::query()->whereIn('transaction_type', ['earning_pending', 'earning_migrated', 'refund_completed'])->sum('amount'),
            'total_withdrawn' => (int) ($ledgerBalances['withdrawn'] ?? 0),
        ];

        $payments = Payment::query()
            ->with(['order.buyer', 'events' => fn ($query) => $query->latest()])
            ->latest('created_at')
            ->get()
            ->map(function (Payment $payment) {
                $buyerName = trim(($payment->order?->buyer?->first_name ?? '').' '.($payment->order?->buyer?->last_name ?? '')) ?: 'Pembeli';

                return [
                    'id' => 'PAY-'.$payment->id,
                    'order' => $payment->order?->order_number ?? '- ',
                    'buyer' => $buyerName,
                    'amount' => 'Rp '.number_format((float) $payment->amount, 0, ',', '.'),
                    'status' => $this->paymentStatusLabel($payment->status),
                    'method' => $this->paymentMethodLabel($payment->method),
                    'provider' => $payment->provider,
                    'payment_type' => $payment->payment_type,
                    'history' => $payment->events->map(fn ($event) => [
                        'status' => $this->paymentStatusLabel($event->status),
                        'created_at' => $event->created_at?->format('d M Y H:i'),
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();

        $walletTransactions = SellerWalletTransaction::query()->with(['seller', 'order', 'payout'])->latest()->paginate(50)->withQueryString()
            ->through(fn (SellerWalletTransaction $transaction) => [
                'id' => $transaction->id,
                'seller' => $transaction->seller?->email,
                'type' => $transaction->transaction_type,
                'amount' => (int) $transaction->amount,
                'balance_type' => $transaction->balance_type,
                'description' => $transaction->description,
                'reference_id' => $transaction->reference_id,
                'created_at' => $transaction->created_at?->format('d M Y H:i'),
            ]);

        return Inertia::render('Admin/AdminRevenue', [
            'totals' => [
                'gmv' => $gmv,
                'marketplace_revenue' => $financials['platform_revenue'],
                'platform_commission' => $platformCommission,
                'seller_revenue' => $sellerRevenue,
                'refund' => $financials['refund'],
                'pending_payout' => $walletTotals['pending_balance'],
                ...$walletTotals,
                'total_payouts' => (int) PayoutRequest::query()->where('status', 'completed')->sum('amount'),
            ],
            'payments' => $payments,
            'payoutRequests' => PayoutRequest::query()->with('store')->latest()->get()->map(function (PayoutRequest $payout): array {
                $number = (string) $payout->account_number;
                $maskedNumber = str_repeat('*', max(0, strlen($number) - 4)).substr($number, -4);

                return [
                    'id' => $payout->id,
                    'reference_id' => $payout->reference_id,
                    'store' => $payout->store?->name,
                    'amount' => (int) $payout->amount,
                    'bank' => $payout->bank_name,
                    'account' => $payout->account_name.' · '.$maskedNumber,
                    'status' => $payout->status,
                    'is_simulated' => str_starts_with($payout->provider_reference ?? '', 'DEMO-'),
                ];
            })->all(),
            'bankAccountsToVerify' => SellerBankAccount::query()->with('seller')->whereIn('verification_status', ['unverified', 'pending'])->latest()->get()->map(fn (SellerBankAccount $account) => [
                'id' => $account->id,
                'seller' => $account->seller?->email,
                'bank' => $account->bank_name,
                'holder' => $account->account_holder_name,
                'masked_number' => str_repeat('*', max(0, strlen($account->account_number) - 4)).substr($account->account_number, -4),
                'status' => $account->verification_status,
            ])->all(),
            'walletTransactions' => $walletTransactions,
            'payoutDemoMode' => $payoutProvider instanceof DemoPayoutTransferProvider && $payoutProvider->isConfigured(),
            'commissionRules' => [
                ['label' => 'Komisi Pasaraya', 'value' => $this->formatPercentage($this->commissionRate()), 'note' => 'Tarif standar dari pengaturan sistem.'],
                ['label' => 'Komisi UMKM', 'value' => $this->formatPercentage($this->umkmCommissionRate()), 'note' => 'Tarif toko prioritas dari pengaturan sistem.'],
            ],
        ]);
    }

    public function updateCommissionRate(Request $request, PlatformCommissionService $commissions)
    {
        $validated = $request->validate(['commission_rate' => ['required', 'numeric', 'min:0', 'max:100']]);
        $rate = (string) $validated['commission_rate'];
        DB::transaction(function () use ($commissions, $rate, $request): void {
            Setting::query()->updateOrCreate(['key' => 'commission_rate'], ['value' => $rate]);
            $commissions->snapshotGlobalRate((float) $rate, $request->user()->id);
        });

        return back()->with('success', 'Tarif komisi baru disimpan untuk checkout berikutnya.');
    }

    public function updateCommissionRule(Request $request)
    {
        $validated = $request->validate([
            'scope_type' => ['required', Rule::in(['seller', 'category'])],
            'scope_id' => ['required', 'integer', 'min:1'],
            'commission_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $scopeExists = $validated['scope_type'] === 'seller'
            ? User::query()->whereKey($validated['scope_id'])->where('role', User::ROLE_SELLER)->exists()
            : Category::query()->whereKey($validated['scope_id'])->exists();
        if (! $scopeExists) {
            return back()->withErrors(['scope_id' => 'Seller atau kategori tidak ditemukan.']);
        }

        PlatformCommission::query()->create([
            'scope_type' => $validated['scope_type'],
            'scope_id' => $validated['scope_id'],
            'rate_basis_points' => (int) round((float) $validated['commission_rate'] * 100),
            'effective_from' => now(),
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Override komisi berlaku untuk checkout berikutnya.');
    }

    public function updateOrderStatus(
        Request $request,
        Order $order,
        SellerWalletService $wallets,
        MidtransPaymentService $payments,
        InventoryReservationService $inventory,
        InAppNotificationService $notifications,
    ) {
        $validated = $request->validate([
            'status' => ['required', Rule::in([
                Order::STATUS_PENDING_PAYMENT,
                Order::STATUS_CONFIRMED,
                Order::STATUS_PROCESSING,
                Order::STATUS_READY_FOR_PICKUP,
                Order::STATUS_OUT_FOR_DELIVERY,
                Order::STATUS_COMPLETED,
                Order::STATUS_CANCELLED,
            ])],
        ]);

        $statusChanged = $order->status !== $validated['status'];

        DB::transaction(function () use ($order, $validated, $wallets, $payments, $inventory): void {
            $payment = Payment::query()->where('order_id', $order->id)->lockForUpdate()->first();
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $delivery = Delivery::query()->where('order_id', $locked->id)->lockForUpdate()->first();
            if ($locked->status === Order::STATUS_CANCELLED && $validated['status'] !== Order::STATUS_CANCELLED) {
                abort(409, 'Pesanan yang dibatalkan tidak dapat dibuka kembali.');
            }
            if ($locked->status === Order::STATUS_COMPLETED && $validated['status'] !== Order::STATUS_COMPLETED) {
                abort(409, 'Pesanan selesai tidak dapat dibuka kembali.');
            }
            if ($validated['status'] === Order::STATUS_COMPLETED && $locked->payment()->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED])->doesntExist()) {
                abort(422, 'Pesanan harus sudah dibayar sebelum diselesaikan.');
            }
            if ($validated['status'] === Order::STATUS_CANCELLED && $locked->payment()->where('status', Payment::STATUS_PAID)->exists()) {
                abort(422, 'Pesanan yang sudah dibayar memerlukan alur refund, bukan pembatalan biasa.');
            }

            $requiredMethod = match ($validated['status']) {
                Order::STATUS_READY_FOR_PICKUP => Delivery::METHOD_PICKUP,
                Order::STATUS_OUT_FOR_DELIVERY => Delivery::METHOD_SELLER_DELIVERY,
                default => null,
            };
            if ($delivery && $requiredMethod !== null && $delivery->method !== $requiredMethod) {
                throw ValidationException::withMessages([
                    'status' => 'Tahapan yang dipilih tidak sesuai dengan cara pemenuhan yang dipilih pembeli.',
                ]);
            }

            if ($validated['status'] === Order::STATUS_CANCELLED && $locked->status !== Order::STATUS_CANCELLED) {
                if ($payment?->status === Payment::STATUS_PENDING) {
                    $payments->cancelPendingPayment($payment);
                    $payment->forceFill(['status' => Payment::STATUS_FAILED])->save();
                    PaymentEvent::query()->firstOrCreate(
                        ['event_key' => hash('sha256', 'admin-cancel|'.$payment->id)],
                        [
                            'payment_id' => $payment->id,
                            'status' => Payment::STATUS_FAILED,
                            'payload' => ['source' => 'admin', 'order_id' => $locked->order_number],
                        ],
                    );
                }

                $inventory->releaseForCancelledOrder($locked);
            }

            $locked->update([
                'status' => $validated['status'],
                'completed_at' => $validated['status'] === Order::STATUS_COMPLETED ? ($locked->completed_at ?? now()) : null,
            ]);
            if ($delivery) {
                $delivery->status = match ($validated['status']) {
                    Order::STATUS_PENDING_PAYMENT, Order::STATUS_CONFIRMED => Delivery::STATUS_PENDING,
                    Order::STATUS_PROCESSING => Delivery::STATUS_PREPARING,
                    Order::STATUS_READY_FOR_PICKUP, Order::STATUS_OUT_FOR_DELIVERY => $validated['status'],
                    Order::STATUS_COMPLETED => Delivery::STATUS_COMPLETED,
                    Order::STATUS_CANCELLED => Delivery::STATUS_FAILED,
                    default => $delivery->status,
                };
                if ($validated['status'] === Order::STATUS_COMPLETED) {
                    $delivery->handed_over_at ??= now();
                }
                $delivery->save();
            }
            if ($validated['status'] === Order::STATUS_COMPLETED) {
                $wallets->releaseCompletedOrder($locked);
            }
        });

        if ($statusChanged) {
            $notifications->buyerOrderStatusChanged($order->fresh('buyer'), $validated['status']);
        }

        return redirect()->route('admin.orders')->with('success', 'Status pesanan berhasil diperbarui.');
    }

    public function categories(Request $request)
    {
        $query = Category::query()->withCount('products');

        if ($request->filled('q')) {
            $term = trim((string) $request->input('q'));
            $query->where(function ($categoryQuery) use ($term) {
                $categoryQuery->where('name', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%");
            });
        }

        $categories = $query->orderBy('name')->get()->map(function (Category $category) {
            return [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description ?: 'Tidak ada deskripsi.',
                'status' => $category->is_active ? 'Active' : 'Inactive',
                'status_value' => $category->is_active ? 'active' : 'inactive',
                'products_count' => (int) $category->products_count,
            ];
        })->values()->all();

        return Inertia::render('Admin/AdminCategories', [
            'categories' => $categories,
            'filters' => [
                'q' => (string) $request->input('q', ''),
            ],
        ]);
    }

    public function storeCategory(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:categories,name'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ]);

        Category::query()->create([
            'name' => trim($validated['name']),
            'slug' => $this->makeCategorySlug(trim($validated['name'])),
            'description' => $validated['description'] ?? null,
            'is_active' => (bool) $validated['is_active'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('admin.categories')->with('success', 'Kategori berhasil ditambahkan.');
    }

    public function updateCategory(Request $request, Category $category)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ]);

        $category->update([
            'name' => trim($validated['name']),
            'slug' => $this->makeCategorySlug(trim($validated['name']), $category->id),
            'description' => $validated['description'] ?? null,
            'is_active' => (bool) $validated['is_active'],
            'updated_at' => now(),
        ]);

        return redirect()->route('admin.categories')->with('success', 'Kategori berhasil diperbarui.');
    }

    public function destroyCategory(Category $category)
    {
        if ($category->products()->exists()) {
            return redirect()->route('admin.categories')->withErrors([
                'category' => 'Kategori tidak dapat dihapus karena masih memiliki produk terkait.',
            ]);
        }

        $category->delete();

        return redirect()->route('admin.categories')->with('success', 'Kategori berhasil dihapus.');
    }

    public function reviews()
    {
        $reviews = Review::query()
            ->with(['user', 'orderItem.product.store'])
            ->latest('created_at')
            ->get()
            ->map(function (Review $review) {
                $product = $review->orderItem?->product;
                $store = $product?->store;
                $rating = (int) $review->rating;

                return [
                    'id' => $review->id,
                    'product' => $product?->name ?? 'Produk tidak tersedia',
                    'store' => $store?->name ?? 'Toko tidak tersedia',
                    'rating' => $rating,
                    'review' => $review->comment ?: 'Tidak ada komentar dari pembeli.',
                    'status' => match (true) {
                        $rating >= 4 => 'Approved',
                        $rating >= 2 => 'Needs Review',
                        default => 'Reported',
                    },
                    'user' => trim(($review->user?->first_name ?? '').' '.($review->user?->last_name ?? '')) ?: 'Pembeli',
                    'date' => $review->created_at?->translatedFormat('d M Y') ?? '-',
                ];
            })
            ->values()
            ->all();

        $reports = [
            ['label' => 'Approved', 'count' => Review::query()->where('rating', '>=', 4)->count()],
            ['label' => 'Needs Review', 'count' => Review::query()->whereBetween('rating', [2, 3])->count()],
            ['label' => 'Reported', 'count' => Review::query()->where('rating', '<=', 1)->count()],
        ];

        return Inertia::render('Admin/AdminReviews', [
            'reviews' => $reviews,
            'reports' => $reports,
        ]);
    }

    public function promotions()
    {
        $banners = Promotion::query()
            ->orderBy('sort_order')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (Promotion $promotion) {
                return [
                    'id' => $promotion->id,
                    'title' => $promotion->title,
                    'subtitle' => $promotion->subtitle,
                    'description' => $promotion->description,
                    'image_url' => $promotion->image_url,
                    'button_text' => $promotion->button_text,
                    'button_link' => $promotion->button_link,
                    'status' => $this->promotionStatusLabel($promotion->status),
                    'status_value' => $promotion->status,
                    'period' => $this->promotionPeriodLabel($promotion),
                    'starts_at' => $promotion->starts_at?->toISOString(),
                    'ends_at' => $promotion->ends_at?->toISOString(),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Admin/AdminPromotions', [
            'banners' => $banners,
            'featured' => [
                ['name' => 'Toko Terpopuler', 'count' => Store::query()->where('status', Store::STATUS_ACTIVE)->count()],
                ['name' => 'Rekomendasi Produk Lokal', 'count' => Product::query()->where('status', Product::STATUS_ACTIVE)->count()],
            ],
        ]);
    }

    public function storePromotion(Request $request)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'button_text' => ['nullable', 'string', 'max:80'],
            'button_link' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(Promotion::statuses())],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        Promotion::query()->create([
            'title' => trim($validated['title']),
            'subtitle' => $validated['subtitle'] ?? null,
            'description' => $validated['description'] ?? null,
            'image_url' => $validated['image_url'] ?? null,
            'button_text' => $validated['button_text'] ?? 'Lihat detail',
            'button_link' => $validated['button_link'] ?? '/',
            'status' => $validated['status'],
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'sort_order' => $validated['sort_order'] ?? 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('admin.promotions')->with('success', 'Banner promosi berhasil ditambahkan.');
    }

    public function updatePromotion(Request $request, Promotion $promotion)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'button_text' => ['nullable', 'string', 'max:80'],
            'button_link' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(Promotion::statuses())],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $promotion->update([
            'title' => trim($validated['title']),
            'subtitle' => $validated['subtitle'] ?? null,
            'description' => $validated['description'] ?? null,
            'image_url' => $validated['image_url'] ?? null,
            'button_text' => $validated['button_text'] ?? 'Lihat detail',
            'button_link' => $validated['button_link'] ?? '/',
            'status' => $validated['status'],
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'sort_order' => $validated['sort_order'] ?? 0,
            'updated_at' => now(),
        ]);

        return redirect()->route('admin.promotions')->with('success', 'Banner promosi berhasil diperbarui.');
    }

    public function destroyPromotion(Promotion $promotion)
    {
        $promotion->delete();

        return redirect()->route('admin.promotions')->with('success', 'Banner promosi berhasil dihapus.');
    }

    public function notifications()
    {
        $notifications = Notification::query()
            ->with('user')
            ->latest('created_at')
            ->get()
            ->map(function (Notification $notification) {
                return [
                    'id' => $notification->id,
                    'title' => $notification->title,
                    'message' => $notification->message,
                    'target' => $this->notificationTargetLabel($notification->reference_type ?? $notification->type),
                    'type' => $notification->type,
                    'status' => $notification->is_read ? 'Read' : 'Sent',
                    'created_at' => $notification->created_at?->format('d M Y H:i'),
                ];
            })
            ->unique(fn (array $notification) => $notification['title'].'|'.$notification['message'].'|'.$notification['target'].'|'.$notification['type'])
            ->values()
            ->all();

        return Inertia::render('Admin/AdminNotifications', [
            'notifications' => $notifications,
        ]);
    }

    public function storeNotification(Request $request)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:2000'],
            'type' => ['required', 'string', 'max:50'],
            'target' => ['required', Rule::in(['all', 'buyer', 'seller', 'admin'])],
        ]);

        $userIds = match ($validated['target']) {
            'all' => User::query()->pluck('id'),
            'buyer' => User::query()->where('role', User::ROLE_BUYER)->pluck('id'),
            'seller' => User::query()->where('role', User::ROLE_SELLER)->pluck('id'),
            'admin' => User::query()->where('role', User::ROLE_ADMIN)->pluck('id'),
        };

        $createdCount = 0;

        foreach ($userIds as $userId) {
            Notification::query()->create([
                'user_id' => $userId,
                'type' => $validated['type'],
                'title' => trim($validated['title']),
                'message' => trim($validated['message']),
                'reference_type' => $validated['target'],
                'reference_id' => null,
                'is_read' => false,
                'created_at' => now(),
            ]);

            $createdCount++;
        }

        if ($createdCount === 0) {
            return back()->withErrors([
                'target' => 'Tidak ada penerima untuk target notifikasi yang dipilih.',
            ]);
        }

        return redirect()->route('admin.notifications')->with('success', 'Notifikasi berhasil dikirim ke '.$createdCount.' penerima.');
    }

    public function reports()
    {
        $now = now();
        $startOfMonth = $now->copy()->startOfMonth();
        $previousMonthStart = $startOfMonth->copy()->subMonth();
        $previousMonthEnd = $startOfMonth->copy()->subSecond();

        $financials = $this->financialSummary();
        $currentMonthFinancials = $this->financialSummary($startOfMonth, $now);
        $previousMonthFinancials = $this->financialSummary($previousMonthStart, $previousMonthEnd);
        $newUsersThisMonth = User::query()->whereBetween('date_joined', [$startOfMonth, $now])->count();
        $previousMonthUsers = User::query()->whereBetween('date_joined', [$previousMonthStart, $previousMonthEnd])->count();

        $statChanges = [
            'sales' => $this->growthPercentage($currentMonthFinancials['gmv'], $previousMonthFinancials['gmv']),
            'revenue' => $this->growthPercentage($currentMonthFinancials['platform_revenue'], $previousMonthFinancials['platform_revenue']),
            'commission' => $this->growthPercentage($currentMonthFinancials['projected_commission'], $previousMonthFinancials['projected_commission']),
            'new_users' => $this->growthPercentage($newUsersThisMonth, $previousMonthUsers),
        ];

        $performance = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthStart = $now->copy()->subMonths($i)->startOfMonth();
            $monthEnd = $now->copy()->subMonths($i)->endOfMonth();
            $monthFinancials = $this->financialSummary($monthStart, $monthEnd);

            $performance[] = [
                'label' => $monthStart->translatedFormat('M'),
                'sales' => $monthFinancials['gmv'],
                'revenue' => $monthFinancials['platform_revenue'],
                'users' => User::query()->whereBetween('date_joined', [$monthStart, $monthEnd])->count(),
            ];
        }

        $topProducts = OrderItem::query()
            ->select('product_id', DB::raw('SUM(quantity) as sales'), DB::raw('SUM(subtotal) as revenue'))
            ->groupBy('product_id')
            ->orderByDesc('sales')
            ->limit(3)
            ->get()
            ->map(function ($row) {
                $product = Product::query()->find($row->product_id);

                return [
                    'name' => $product?->name ?? 'Produk tidak ditemukan',
                    'sales' => (int) ($row->sales ?? 0),
                    'revenue' => (float) ($row->revenue ?? 0),
                ];
            })
            ->values()
            ->all();

        $lowStockWarning = Product::query()->where('stock', '<=', 10)->count();
        $shippingIssues = Order::query()->whereIn('status', [
            Order::STATUS_OUT_FOR_DELIVERY,
            Order::STATUS_READY_FOR_PICKUP,
        ])->count();
        $pendingCommissions = Order::query()->whereIn('status', [
            Order::STATUS_PENDING_PAYMENT,
            Order::STATUS_CONFIRMED,
            Order::STATUS_PROCESSING,
        ])->count();

        return Inertia::render('Admin/AdminReports', [
            'summary' => [
                'sales' => $financials['gmv'],
                'revenue' => $financials['platform_revenue'],
                'commission' => $financials['projected_commission'],
                'new_users' => $newUsersThisMonth,
                'stat_changes' => $statChanges,
            ],
            'periods' => ['Harian', 'Mingguan', 'Bulanan', 'Tahunan', 'Custom'],
            'filters' => [
                ['label' => 'Penjualan', 'value' => $this->formatShortCurrency($financials['gmv'])],
                ['label' => 'Pendapatan marketplace', 'value' => $this->formatShortCurrency($financials['platform_revenue'])],
                ['label' => 'Komisi', 'value' => $this->formatShortCurrency($financials['projected_commission'])],
                ['label' => 'Pertumbuhan pengguna', 'value' => $statChanges['new_users']],
            ],
            'performance' => $performance,
            'topProducts' => $topProducts,
            'alerts' => [
                ['title' => 'Produk stok rendah', 'count' => $lowStockWarning],
                ['title' => 'Pengiriman perlu dipantau', 'count' => $shippingIssues],
                ['title' => 'Pembayaran tertunda', 'count' => $pendingCommissions],
            ],
            'priorities' => [
                ['title' => 'Stok perlu ditinjau', 'detail' => $lowStockWarning.' produk memiliki stok rendah.'],
                ['title' => 'Pengiriman aktif', 'detail' => $shippingIssues.' pesanan sedang diproses atau dikirim.'],
                ['title' => 'Pembayaran belum selesai', 'detail' => $pendingCommissions.' pesanan masih menunggu pembayaran atau diproses.'],
            ],
        ]);
    }

    public function settings()
    {
        $values = Setting::values([
            'marketplace_name',
            'marketplace_email',
            'marketplace_phone',
            'marketplace_logo',
            'commission_rate',
            'umkm_commission_rate',
            'tax_rate',
            'currency',
            'payment_methods',
            'delivery_methods',
            'session_lifetime',
            'two_factor',
            'role_permission',
        ]);

        $name = $values['marketplace_name'] ?? '';
        $email = $values['marketplace_email'] ?? '';
        $phone = $values['marketplace_phone'] ?? '';
        $logo = $values['marketplace_logo'] ?? '';
        $paymentMethods = $values['payment_methods'] ?? '';
        $deliveryMethods = $values['delivery_methods'] ?? '';
        $sessionLifetime = $values['session_lifetime'] ?? '';
        $roles = $values['role_permission'] ?? '';
        $twoFactorEnabled = filter_var($values['two_factor'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return Inertia::render('Admin/AdminSettings', [
            'marketplace' => [
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'commission' => $this->formatPercentage($this->commissionRate()),
                'commission_rate' => (float) Setting::value('commission_rate', '3'),
                'tax' => $this->formatPercentage($this->settingRate('tax_rate', 0)),
                'currency' => $values['currency'] ?? '',
            ],
            'commissionOverrides' => PlatformCommission::query()->whereIn('scope_type', ['seller', 'category'])->latest('effective_from')->limit(100)->get()->map(function (PlatformCommission $commission): array {
                $name = $commission->scope_type === 'seller'
                    ? User::query()->whereKey($commission->scope_id)->value('email')
                    : Category::query()->whereKey($commission->scope_id)->value('name');

                return [
                    'id' => $commission->id,
                    'scope_type' => $commission->scope_type,
                    'scope_id' => $commission->scope_id,
                    'name' => $name ?? 'Tidak tersedia',
                    'rate' => $commission->rate_basis_points / 100,
                    'effective_from' => $commission->effective_from?->format('d M Y H:i'),
                ];
            })->all(),
            'commissionSellers' => User::query()->where('role', User::ROLE_SELLER)->orderBy('email')->get(['id', 'email'])->map(fn (User $seller) => ['id' => $seller->id, 'name' => $seller->email])->all(),
            'commissionCategories' => Category::query()->orderBy('name')->get(['id', 'name'])->map(fn (Category $category) => ['id' => $category->id, 'name' => $category->name])->all(),
            'sections' => [
                ['title' => 'Nama Marketplace', 'value' => $name ?: 'Belum diisi', 'status' => filled($name) ? 'Aktif' : 'Belum diisi'],
                ['title' => 'Logo & Favicon', 'value' => filled($logo) ? 'Terupload' : 'Belum diupload', 'status' => filled($logo) ? 'Lengkap' : 'Belum diisi'],
                ['title' => 'Kontak & Informasi', 'value' => trim($email.' '.$phone) ?: 'Belum diisi', 'status' => filled($email.$phone) ? 'Tersedia' : 'Belum diisi'],
                ['title' => 'Komisi Marketplace', 'value' => $this->formatPercentage($this->commissionRate()), 'status' => 'Dari pengaturan'],
                ['title' => 'Metode Pembayaran', 'value' => $paymentMethods ?: 'Belum diisi', 'status' => filled($paymentMethods) ? 'Aktif' : 'Belum diisi'],
                ['title' => 'Metode Pengiriman', 'value' => $deliveryMethods ?: 'Belum diisi', 'status' => filled($deliveryMethods) ? 'Aktif' : 'Belum diisi'],
            ],
            'security' => [
                ['label' => '2FA Admin', 'value' => $twoFactorEnabled ? 'Diaktifkan' : 'Dinonaktifkan'],
                ['label' => 'Login Session', 'value' => filled($sessionLifetime) ? $sessionLifetime.' menit' : '-'],
                ['label' => 'Role & Permission', 'value' => $roles ?: '-'],
            ],
            'errors' => session('errors')?->getBag('default')->getMessages() ?? [],
            'flash' => ['success' => session('success')],
        ]);
    }

    private function settingRate(string $key, float $defaultPercentage): float
    {
        return max(0, (float) Setting::value($key, (string) $defaultPercentage)) / 100;
    }

    private function commissionRate(): float
    {
        return $this->settingRate('commission_rate', 3);
    }

    private function umkmCommissionRate(): float
    {
        return $this->settingRate('umkm_commission_rate', 3);
    }

    private function formatPercentage(float $rate): string
    {
        return number_format($rate * 100, 1, ',', '.').'%';
    }

    private function growthPercentage(float|int $current, float|int $previous): string
    {
        $current = (float) $current;
        $previous = (float) $previous;

        if ($previous == 0) {
            return $current == 0 ? '0%' : '+100%';
        }

        $change = (($current - $previous) / abs($previous)) * 100;

        return ($change >= 0 ? '+' : '-').number_format(abs($change), 1, ',', '.').'%';
    }

    /**
     * @return array{gmv: float, paid_gmv: float, platform_revenue: float, projected_commission: float, refund: float}
     */
    private function financialSummary(?Carbon $start = null, ?Carbon $end = null): array
    {
        $orderQuery = Order::query();
        $paymentQuery = Payment::query();

        if ($start !== null && $end !== null) {
            $orderQuery->whereBetween('created_at', [$start, $end]);
            $paymentQuery->whereBetween('paid_at', [$start, $end]);
        }

        $gmv = (float) (clone $orderQuery)->sum('total');
        $paidGmv = (float) (clone $paymentQuery)->where('status', Payment::STATUS_PAID)->sum('amount');
        $platformRevenue = (float) (clone $paymentQuery)->where('status', Payment::STATUS_PAID)->sum('platform_fee_amount');
        $refund = (float) (clone $paymentQuery)
            ->whereIn('status', [Payment::STATUS_REFUNDED, Payment::STATUS_PARTIALLY_REFUNDED])
            ->sum('amount');

        return [
            'gmv' => $gmv,
            'paid_gmv' => $paidGmv,
            'platform_revenue' => $platformRevenue,
            'projected_commission' => $gmv * $this->commissionRate(),
            'refund' => $refund,
        ];
    }
}
