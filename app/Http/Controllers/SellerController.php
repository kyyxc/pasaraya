<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\Store;
use App\Models\User;
use App\Services\InAppNotificationService;
use App\Services\OrderFulfillmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SellerController extends Controller
{
    public function dashboard()
    {
        $user = auth()->user();

        if (! $user || $user->role !== User::ROLE_SELLER) {
            abort(403, 'Seller access required.');
        }

        $store = $this->getSellerStore();
        if (! $store) {
            return Inertia::render('Seller/SellerDashboard', [
                'store' => null,
                'stats' => [
                    'total_sales' => 0,
                    'total_orders' => 0,
                    'pending_orders' => 0,
                    'active_products' => 0,
                    'low_stock_products' => 0,
                    'monthly_revenue' => 0,
                ],
                'salesChart' => [],
                'recentOrders' => [],
                'topProducts' => [],
                'lowStockProducts' => [],
                'orderStatusSummary' => [],
            ]);
        }

        $now = now();
        $startOfMonth = $now->copy()->startOfMonth();
        $last30Days = $now->copy()->subDays(29)->startOfDay();

        $stats = [
            'total_sales' => max(0, (float) Order::query()->where('store_id', $store->id)
                ->whereHas('payment', fn ($query) => $query->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED]))
                ->where('status', '!=', Order::STATUS_CANCELLED)->sum('total') - (int) RefundRequest::query()->where('status', 'completed')->whereHas('order', fn ($query) => $query->where('store_id', $store->id))->sum('amount')),
            'total_orders' => Order::query()->where('store_id', $store->id)->count(),
            'pending_orders' => Order::query()
                ->where('store_id', $store->id)
                ->whereIn('status', [
                    Order::STATUS_PENDING_PAYMENT,
                    Order::STATUS_CONFIRMED,
                    Order::STATUS_PROCESSING,
                    Order::STATUS_READY_FOR_PICKUP,
                    Order::STATUS_OUT_FOR_DELIVERY,
                ])
                ->count(),
            'active_products' => Product::query()
                ->where('store_id', $store->id)
                ->where('status', Product::STATUS_ACTIVE)
                ->count(),
            'low_stock_products' => Product::query()
                ->where('store_id', $store->id)
                ->where('status', Product::STATUS_ACTIVE)
                ->where('stock', '<=', 5)
                ->count(),
            'monthly_revenue' => max(0, (float) Order::query()
                ->where('store_id', $store->id)
                ->whereHas('payment', fn ($query) => $query->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED]))
                ->where('status', '!=', Order::STATUS_CANCELLED)
                ->whereBetween('created_at', [$startOfMonth, $now])->sum('total') - (int) RefundRequest::query()->where('status', 'completed')->whereHas('order', fn ($query) => $query->where('store_id', $store->id)->whereBetween('created_at', [$startOfMonth, $now]))->sum('amount')),
        ];

        $salesChart = Order::query()
            ->selectRaw('DATE(created_at) as day, SUM(total) as total, COUNT(*) as orders')
            ->where('store_id', $store->id)
            ->whereHas('payment', fn ($query) => $query->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED]))
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->whereBetween('created_at', [$last30Days, $now])
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('day')
            ->get()
            ->map(function ($row) {
                return [
                    'label' => Carbon::parse($row->day)->translatedFormat('d M'),
                    'value' => (float) $row->total,
                    'orders' => (int) $row->orders,
                ];
            })
            ->values()
            ->all();

        $recentOrders = Order::query()
            ->with(['buyer', 'items'])
            ->where('store_id', $store->id)
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->map(fn (Order $order) => $this->serializeOrder($order))
            ->values()
            ->all();

        $productIds = Product::query()->where('store_id', $store->id)->pluck('id');

        $topProducts = OrderItem::query()
            ->select('product_id', DB::raw('SUM(quantity) as sold_quantity'), DB::raw('SUM(subtotal) as gross_revenue'))
            ->whereIn('product_id', $productIds)
            ->whereHas('order', fn ($query) => $query->whereHas('payment', fn ($payment) => $payment->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED]))->where('status', '!=', Order::STATUS_CANCELLED))
            ->groupBy('product_id')
            ->orderByDesc('sold_quantity')
            ->limit(5)
            ->get()
            ->map(function ($row) {
                $product = Product::query()->find($row->product_id);

                return [
                    'id' => $product?->id,
                    'name' => $product?->name ?? 'Unknown product',
                    'sold_quantity' => (int) $row->sold_quantity,
                    'stock' => (int) ($product?->stock ?? 0),
                    'price' => (float) ($product?->price ?? 0),
                ];
            })
            ->values()
            ->all();

        $lowStockProducts = Product::query()
            ->with('category')
            ->where('store_id', $store->id)
            ->where('status', Product::STATUS_ACTIVE)
            ->where('stock', '<=', 5)
            ->orderBy('stock')
            ->limit(5)
            ->get()
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'stock' => (int) $product->stock,
                'category' => $product->category?->name ?? 'Uncategorized',
                'price' => (float) $product->price,
            ])
            ->values()
            ->all();

        $orderStatusSummary = [
            'pending_payment' => Order::query()->where('store_id', $store->id)->where('status', Order::STATUS_PENDING_PAYMENT)->count(),
            'confirmed' => Order::query()->where('store_id', $store->id)->where('status', Order::STATUS_CONFIRMED)->count(),
            'processing' => Order::query()->where('store_id', $store->id)->where('status', Order::STATUS_PROCESSING)->count(),
            'ready_for_pickup' => Order::query()->where('store_id', $store->id)->where('status', Order::STATUS_READY_FOR_PICKUP)->count(),
            'out_for_delivery' => Order::query()->where('store_id', $store->id)->where('status', Order::STATUS_OUT_FOR_DELIVERY)->count(),
            'completed' => Order::query()->where('store_id', $store->id)->where('status', Order::STATUS_COMPLETED)->count(),
            'cancelled' => Order::query()->where('store_id', $store->id)->where('status', Order::STATUS_CANCELLED)->count(),
        ];

        return Inertia::render('Seller/SellerDashboard', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'status' => $store->status,
                'owner_name' => $store->owner?->first_name.' '.$store->owner?->last_name,
            ],
            'stats' => $stats,
            'salesChart' => $salesChart,
            'recentOrders' => $recentOrders,
            'topProducts' => $topProducts,
            'lowStockProducts' => $lowStockProducts,
            'orderStatusSummary' => $orderStatusSummary,
        ]);
    }

    public function products(Request $request)
    {
        $store = $this->getSellerStore();

        if (! $store) {
            return Inertia::render('Seller/SellerProducts', [
                'store' => null,
                'products' => [],
                'categories' => [],
                'filters' => ['q' => '', 'category' => 'all', 'status' => 'all'],
                'pagination' => ['current_page' => 1, 'last_page' => 1, 'total' => 0],
            ]);
        }

        $query = Product::query()->with(['category', 'images'])->where('store_id', $store->id);

        if ($request->filled('q')) {
            $term = trim((string) $request->input('q'));
            $query->where('name', 'like', "%{$term}%");
        }

        if ($request->filled('category') && $request->input('category') !== 'all') {
            $query->where('category_id', (int) $request->input('category'));
        }

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }

        $sort = (string) $request->input('sort', 'created_at_desc');
        switch ($sort) {
            case 'price_asc':
                $query->orderBy('price', 'asc');
                break;
            case 'price_desc':
                $query->orderBy('price', 'desc');
                break;
            case 'stock_desc':
                $query->orderBy('stock', 'desc');
                break;
            default:
                $query->latest('created_at');
                break;
        }

        $products = $query->paginate(10)->withQueryString();

        $categories = Category::query()->orderBy('name')->get()->map(fn (Category $category) => [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
        ])->values()->all();

        return Inertia::render('Seller/SellerProducts', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
            ],
            'products' => $products->items(),
            'categories' => $categories,
            'filters' => [
                'q' => (string) $request->input('q', ''),
                'category' => (string) $request->input('category', 'all'),
                'status' => (string) $request->input('status', 'all'),
                'sort' => (string) $request->input('sort', 'created_at_desc'),
            ],
            'pagination' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'total' => $products->total(),
                'per_page' => $products->perPage(),
            ],
        ]);
    }

    public function storeProduct(Request $request)
    {
        $store = $this->sellerStoreOrFail();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'category_id' => ['required', 'exists:categories,id'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'weight_grams' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', Rule::in([Product::STATUS_DRAFT, Product::STATUS_ACTIVE, Product::STATUS_INACTIVE, Product::STATUS_OUT_OF_STOCK])],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        $slug = $this->makeUniqueSlug($store->id, $validated['name']);

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $validated['category_id'],
            'name' => $validated['name'],
            'slug' => $slug,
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

        return redirect()->route('seller.products')->with('success', 'Produk berhasil ditambahkan.');
    }

    public function updateProduct(Request $request, Product $product)
    {
        $store = $this->sellerStoreOrFail();

        if ($product->store_id !== $store->id) {
            abort(403, 'You do not own this product.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'category_id' => ['required', 'exists:categories,id'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'weight_grams' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', Rule::in([Product::STATUS_DRAFT, Product::STATUS_ACTIVE, Product::STATUS_INACTIVE, Product::STATUS_OUT_OF_STOCK])],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        $product->update([
            'category_id' => $validated['category_id'],
            'name' => $validated['name'],
            'slug' => $this->makeUniqueSlug($store->id, $validated['name'], $product->id),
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

        return redirect()->route('seller.products')->with('success', 'Produk berhasil diperbarui.');
    }

    public function destroyProduct(Product $product)
    {
        $store = $this->sellerStoreOrFail();

        if ($product->store_id !== $store->id) {
            abort(403, 'You do not own this product.');
        }

        $product->delete();

        return redirect()->route('seller.products')->with('success', 'Produk berhasil dihapus.');
    }

    public function orders(Request $request)
    {
        $validatedFilters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', Order::STATUS_PENDING_PAYMENT, Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING, Order::STATUS_READY_FOR_PICKUP, Order::STATUS_OUT_FOR_DELIVERY, Order::STATUS_COMPLETED, Order::STATUS_CANCELLED])],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);
        $store = $this->getSellerStore();

        if (! $store) {
            return Inertia::render('Seller/SellerOrders', [
                'store' => null,
                'orders' => [],
                'filters' => ['q' => '', 'status' => 'all'],
                'pagination' => ['current_page' => 1, 'last_page' => 1, 'total' => 0],
            ]);
        }

        $query = Order::query()->with(['buyer', 'items', 'payment', 'delivery', 'refundRequests' => fn ($query) => $query->latest('id')])->where('store_id', $store->id);

        if (filled($validatedFilters['q'] ?? null)) {
            $term = trim((string) $validatedFilters['q']);
            $query->where(function ($builder) use ($term) {
                $builder->where('order_number', 'like', "%{$term}%")
                    ->orWhere('recipient_name', 'like', "%{$term}%")
                    ->orWhereHas('buyer', fn ($buyer) => $buyer->where('first_name', 'like', "%{$term}%")->orWhere('last_name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"));
            });
        }

        if (filled($validatedFilters['status'] ?? null) && $validatedFilters['status'] !== 'all') {
            $query->where('status', $validatedFilters['status']);
        }

        if (filled($validatedFilters['start_date'] ?? null)) {
            $query->whereDate('created_at', '>=', $validatedFilters['start_date']);
        }

        if (filled($validatedFilters['end_date'] ?? null)) {
            $query->whereDate('created_at', '<=', $validatedFilters['end_date']);
        }

        $orders = $query->latest('created_at')->paginate(10)->withQueryString();

        return Inertia::render('Seller/SellerOrders', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
            ],
            'orders' => $orders->through(fn (Order $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'payment_status' => $order->payment?->status,
                'refund_request' => $order->refundRequests->first() ? [
                    'status' => $order->refundRequests->first()->status,
                    'amount' => $order->refundRequests->first()->amount,
                    'reason' => $order->refundRequests->first()->reason,
                ] : null,
                'buyer_name' => trim(($order->buyer?->first_name ?? '').' '.($order->buyer?->last_name ?? '')),
                'buyer_email' => $order->buyer?->email,
                'total' => (float) $order->total,
                'items_count' => $order->items->sum('quantity'),
                'delivery' => $order->delivery ? [
                    'method' => $order->delivery->method,
                    'pickup_location' => $order->delivery->pickup_location,
                    'carrier' => $order->delivery->carrier,
                    'tracking_number' => $order->delivery->tracking_number,
                    'tracking_url' => $order->delivery->tracking_url,
                    'shipped_at' => $order->delivery->shipped_at?->toISOString(),
                ] : null,
                'created_at' => $order->created_at?->toISOString(),
            ])->items(),
            'filters' => [
                'q' => (string) ($validatedFilters['q'] ?? ''),
                'status' => (string) ($validatedFilters['status'] ?? 'all'),
                'start_date' => (string) ($validatedFilters['start_date'] ?? ''),
                'end_date' => (string) ($validatedFilters['end_date'] ?? ''),
            ],
            'pagination' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'total' => $orders->total(),
                'per_page' => $orders->perPage(),
            ],
            'statuses' => [
                Order::STATUS_PENDING_PAYMENT,
                Order::STATUS_CONFIRMED,
                Order::STATUS_PROCESSING,
                Order::STATUS_READY_FOR_PICKUP,
                Order::STATUS_OUT_FOR_DELIVERY,
                Order::STATUS_COMPLETED,
                Order::STATUS_CANCELLED,
            ],
        ]);
    }

    public function updateOrderStatus(Request $request, Order $order, OrderFulfillmentService $fulfillment, InAppNotificationService $notifications): RedirectResponse
    {
        $store = $this->sellerStoreOrFail();
        abort_unless($order->store_id === $store->id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                Order::STATUS_PROCESSING,
                Order::STATUS_READY_FOR_PICKUP,
                Order::STATUS_OUT_FOR_DELIVERY,
            ])],
        ]);

        $statusChanged = $order->status !== $validated['status'];
        $fulfillment->advanceForSeller($order, $store, $validated['status']);
        if ($statusChanged) {
            $notifications->buyerOrderStatusChanged($order->fresh('buyer'), $validated['status']);
        }

        return back()->with('success', 'Status pesanan berhasil diperbarui.');
    }

    public function chat()
    {
        $store = $this->getSellerStore();

        if (! $store) {
            return Inertia::render('Seller/SellerChat', [
                'store' => null,
                'conversations' => [],
                'selectedConversation' => null,
            ]);
        }

        Message::query()
            ->where('is_read', false)
            ->whereHas('conversation', fn ($query) => $query
                ->where('store_id', $store->id)
                ->whereColumn('conversations.buyer_id', 'messages.sender_id'))
            ->update(['is_read' => true, 'read_at' => now(), 'updated_at' => now()]);

        $conversations = Conversation::query()
            ->with(['buyer', 'product', 'messages.sender'])
            ->where('store_id', $store->id)
            ->latest('last_message_at')
            ->get()
            ->map(function (Conversation $conversation) {
                $messages = $conversation->messages
                    ->sortBy(fn (Message $message) => $message->created_at?->timestamp ?? 0)
                    ->values()
                    ->all();

                $lastMessage = $messages[count($messages) - 1] ?? null;
                $buyerName = trim(($conversation->buyer?->first_name ?? '').' '.($conversation->buyer?->last_name ?? '')) ?: ($conversation->buyer?->email ?? 'Pembeli');

                return [
                    'id' => $conversation->id,
                    'buyer_id' => $conversation->buyer_id,
                    'buyer_name' => $buyerName,
                    'buyer_email' => $conversation->buyer?->email,
                    'product_name' => $conversation->product?->name ?? 'Produk',
                    'last_message_at' => $lastMessage?->created_at?->toISOString(),
                    'last_message' => $lastMessage?->content ?? 'Belum ada pesan',
                    'unread_count' => $conversation->messages->where('sender_id', $conversation->buyer_id)->where('is_read', false)->count(),
                    'messages' => array_map(fn (Message $message) => [
                        'id' => $message->id,
                        'sender_id' => $message->sender_id,
                        'sender_name' => trim(($message->sender?->first_name ?? '').' '.($message->sender?->last_name ?? '')) ?: ($message->sender?->email ?? 'Pengguna'),
                        'is_from_buyer' => (int) $message->sender_id === (int) $conversation->buyer_id,
                        'content' => $message->content,
                        'created_at' => $message->created_at?->toISOString(),
                        'is_read' => (bool) $message->is_read,
                    ], $messages),
                ];
            })
            ->values()
            ->all();

        $selectedConversation = $conversations[0] ?? null;

        return Inertia::render('Seller/SellerChat', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
            ],
            'conversations' => $conversations,
            'selectedConversation' => $selectedConversation,
        ]);
    }

    public function statistics(Request $request)
    {
        $store = $this->getSellerStore();

        if (! $store) {
            return Inertia::render('Seller/SellerStatistics', [
                'store' => null,
                'metrics' => [],
                'salesChart' => [],
                'topProducts' => [],
            ]);
        }

        $validated = $request->validate(['days' => ['nullable', Rule::in([7, 30, 90])]]);
        $periodDays = (int) ($validated['days'] ?? 30);
        $startDate = now()->subDays($periodDays - 1)->startOfDay();

        $orders = Order::query()
            ->where('store_id', $store->id)
            ->whereHas('payment', fn ($query) => $query->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED]))
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->where('created_at', '>=', $startDate)
            ->get();

        $salesChart = Order::query()
            ->selectRaw('DATE(created_at) as day, SUM(total) as total, COUNT(*) as orders')
            ->where('store_id', $store->id)
            ->whereHas('payment', fn ($query) => $query->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED]))
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->whereBetween('created_at', [$startDate, now()])
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('day')
            ->get()
            ->map(function ($row) {
                return [
                    'label' => Carbon::parse($row->day)->translatedFormat('d M'),
                    'value' => (float) $row->total,
                    'orders' => (int) $row->orders,
                ];
            })
            ->values()
            ->all();

        $refundedAmount = (int) RefundRequest::query()->whereIn('order_id', $orders->pluck('id'))->where('status', 'completed')->sum('amount');
        $totalRevenue = max(0, (float) $orders->sum('total') - $refundedAmount);
        $totalOrders = $orders->count();
        $totalProductsSold = (int) OrderItem::query()->whereIn('order_id', $orders->pluck('id'))->sum('quantity');
        $averageOrderValue = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;

        $topProducts = OrderItem::query()
            ->select('product_id', DB::raw('SUM(quantity) as sold_quantity'), DB::raw('SUM(subtotal) as gross_revenue'))
            ->whereIn('order_id', $orders->pluck('id'))
            ->groupBy('product_id')
            ->orderByDesc('sold_quantity')
            ->limit(5)
            ->get()
            ->map(function ($row) {
                $product = Product::query()->find($row->product_id);

                return [
                    'id' => $product?->id,
                    'name' => $product?->name ?? 'Produk tidak tersedia',
                    'sold_quantity' => (int) $row->sold_quantity,
                    'revenue' => (float) $row->gross_revenue,
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Seller/SellerStatistics', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
            ],
            'metrics' => [
                'total_revenue' => $totalRevenue,
                'total_orders' => $totalOrders,
                'total_products_sold' => $totalProductsSold,
                'average_order_value' => $averageOrderValue,
            ],
            'salesChart' => $salesChart,
            'topProducts' => $topProducts,
            'period' => $periodDays,
        ]);
    }

    public function storeProfile()
    {
        $store = $this->getSellerStore();

        if (! $store) {
            return Inertia::render('Seller/SellerStoreProfile', [
                'store' => null,
                'products_count' => 0,
                'orders_count' => 0,
            ]);
        }

        $productsCount = Product::query()->where('store_id', $store->id)->count();
        $ordersCount = Order::query()->where('store_id', $store->id)->count();
        $grossRevenue = (float) Order::query()->where('store_id', $store->id)
            ->whereHas('payment', fn ($query) => $query->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED]))
            ->where('status', '!=', Order::STATUS_CANCELLED)->sum('total');
        $totalRevenue = max(0, $grossRevenue - (int) RefundRequest::query()->where('status', 'completed')->whereHas('order', fn ($query) => $query->where('store_id', $store->id))->sum('amount'));

        return Inertia::render('Seller/SellerStoreProfile', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'description' => $store->description,
                'logo' => $store->logo,
                'phone' => $store->phone,
                'address' => $store->address,
                'status' => $store->status,
                'owner_name' => trim(($store->owner?->first_name ?? '').' '.($store->owner?->last_name ?? '')) ?: $store->owner?->email,
                'created_at' => $store->created_at?->toISOString(),
            ],
            'products_count' => $productsCount,
            'orders_count' => $ordersCount,
            'total_revenue' => $totalRevenue,
        ]);
    }

    public function updateStoreProfile(Request $request): RedirectResponse
    {
        $store = $this->sellerStoreOrFail();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:3000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $store->fill(collect($validated)->except('logo')->all());
        if ($request->hasFile('logo')) {
            $oldPath = $store->logo;
            $path = $request->file('logo')->storePublicly('stores', 'public');
            $store->logo = Storage::disk('public')->url($path);
            if (is_string($oldPath) && str_starts_with($oldPath, '/storage/')) {
                Storage::disk('public')->delete(substr($oldPath, strlen('/storage/')));
            }
        }
        $store->save();

        return back()->with('success', 'Profil toko berhasil diperbarui.');
    }

    public function account()
    {
        $user = auth()->user();

        if (! $user || $user->role !== User::ROLE_SELLER) {
            abort(403, 'Seller access required.');
        }

        $store = $this->getSellerStore();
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

        return Inertia::render('Seller/SellerAccount', [
            'user' => [
                'id' => $user->id,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'is_active' => (bool) $user->is_active,
                'is_staff' => (bool) $user->is_staff,
                'date_joined' => $user->date_joined?->toISOString(),
            ],
            'store' => $store ? [
                'id' => $store->id,
                'name' => $store->name,
                'status' => $store->status,
                'slug' => $store->slug,
            ] : null,
            'notifications' => $notifications,
        ]);
    }

    public function updateAccount(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:150'],
            'last_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['required_with:password', 'current_password'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);
        $user->fill(collect($validated)->except('password')->all());
        if (filled($validated['password'] ?? null)) {
            $user->password = $validated['password'];
        }
        $user->save();

        return back()->with('success', 'Profil akun berhasil diperbarui.');
    }

    public function updateDelivery(Request $request, Order $order, InAppNotificationService $notifications): RedirectResponse
    {
        $store = $this->sellerStoreOrFail();
        abort_unless((int) $order->store_id === (int) $store->id, 404);
        abort_unless($order->status === Order::STATUS_OUT_FOR_DELIVERY, 422, 'Resi hanya dapat dicatat untuk pesanan yang sedang dikirim.');

        $validated = $request->validate([
            'carrier' => ['required', 'string', 'max:100'],
            'tracking_number' => ['required', 'string', 'max:120'],
            'tracking_url' => ['nullable', 'url', 'max:2048'],
        ]);
        $delivery = $order->delivery;
        abort_unless($delivery, 422, 'Data pengiriman belum tersedia.');
        $delivery->fill($validated);
        $delivery->shipped_at ??= now();
        $delivery->save();
        $order->loadMissing('buyer');
        if ($order->buyer) {
            $notifications->send($order->buyer, 'delivery', 'Informasi pelacakan diperbarui', "Resi pesanan {$order->order_number}: {$delivery->carrier} {$delivery->tracking_number}.", 'order', $order->id);
        }

        return back()->with('success', 'Informasi resi berhasil disimpan.');
    }

    public function exportStatistics(Request $request)
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);
        $store = $this->sellerStoreOrFail();
        $orders = Order::query()->where('store_id', $store->id)
            ->whereHas('payment', fn ($query) => $query->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_PARTIALLY_REFUNDED]))
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->when($validated['start_date'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($validated['end_date'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date))
            ->with(['items', 'payment', 'buyer', 'refundRequests' => fn ($query) => $query->where('status', 'completed')])
            ->orderBy('created_at')->get();

        return response()->streamDownload(function () use ($orders): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Tanggal', 'Nomor Pesanan', 'Status', 'Pembeli', 'Produk', 'Kuantitas', 'Harga Satuan', 'Subtotal', 'Komisi', 'Refund', 'Pendapatan Seller Bersih', 'Metode Pembayaran']);
            foreach ($orders as $order) {
                $orderRefund = (int) $order->refundRequests->sum('amount');
                $orderSellerEarnings = (int) $order->items->sum('seller_amount');
                $sellerRefund = (int) round($orderSellerEarnings * $orderRefund / max(1, (int) round((float) $order->total)));
                foreach ($order->items as $item) {
                    $itemRefund = (int) round($orderRefund * (float) $item->subtotal / max(1, (float) $order->subtotal));
                    $itemSellerRefund = (int) round($sellerRefund * $item->seller_amount / max(1, $orderSellerEarnings));
                    $row = [
                        $order->created_at?->toDateTimeString(), $order->order_number, $order->status,
                        trim(($order->buyer?->first_name ?? '').' '.($order->buyer?->last_name ?? '')),
                        $item->product_name, $item->quantity, $item->unit_price, $item->subtotal,
                        $item->platform_fee_amount, $itemRefund, max(0, $item->seller_amount - $itemSellerRefund), $order->payment?->payment_type,
                    ];
                    fputcsv($output, array_map(fn ($value) => is_string($value) && preg_match('/^[=+@\\-\\t\\r]/', $value) ? "'".$value : $value, $row));
                }
            }
            fclose($output);
        }, 'laporan-penjualan-'.$store->slug.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function getSellerStore(): ?Store
    {
        $user = auth()->user();

        if (! $user || $user->role !== User::ROLE_SELLER) {
            return null;
        }

        return Store::query()->where('owner_id', $user->id)->first();
    }

    private function sellerStoreOrFail(): Store
    {
        $store = $this->getSellerStore();

        if (! $store) {
            abort(403, 'Seller store not found.');
        }

        return $store;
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

    private function serializeOrder(Order $order): array
    {
        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'buyer_name' => $order->buyer?->first_name.' '.$order->buyer?->last_name,
            'buyer_email' => $order->buyer?->email,
            'total' => (float) $order->total,
            'subtotal' => (float) $order->subtotal,
            'items_count' => $order->items->sum('quantity'),
            'created_at' => $order->created_at?->toISOString(),
        ];
    }
}
