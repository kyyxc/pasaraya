<?php

namespace App\Http\Middleware;

use App\Models\Favorite;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            'navigation_badges' => fn () => $this->navigationBadges($request),
            'favorite_product_ids' => fn () => $request->user()?->role === User::ROLE_BUYER
                ? Favorite::query()->where('user_id', $request->user()->id)->pluck('product_id')->map(fn ($id): int => (int) $id)->all()
                : [],
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
            ],
        ];
    }

    /**
     * @return array{unpaid_orders: int, unread_messages: int, unread_notifications: int}
     */
    private function navigationBadges(Request $request): array
    {
        $user = $request->user();

        if (! $user) {
            return ['unpaid_orders' => 0, 'unread_messages' => 0, 'unread_notifications' => 0];
        }

        $unpaidOrders = $user->role === User::ROLE_BUYER
            ? Order::query()
                ->where('buyer_id', $user->id)
                ->where('status', Order::STATUS_PENDING_PAYMENT)
                ->whereHas('payment', fn ($query) => $query->where('status', Payment::STATUS_PENDING))
                ->count()
            : 0;

        $unreadMessages = 0;

        if (in_array($user->role, [User::ROLE_BUYER, User::ROLE_SELLER], true)) {
            $unreadMessages = Message::query()
                ->where('is_read', false)
                ->where('sender_id', '!=', $user->id)
                ->whereHas('conversation', function ($query) use ($user) {
                    if ($user->role === User::ROLE_BUYER) {
                        $query->where('buyer_id', $user->id);
                    } else {
                        $query->whereHas('store', fn ($store) => $store->where('owner_id', $user->id));
                    }
                })
                ->count();
        }

        return [
            'unpaid_orders' => $unpaidOrders,
            'unread_messages' => $unreadMessages,
            'unread_notifications' => Notification::query()->where('user_id', $user->id)->where('is_read', false)->count(),
        ];
    }
}
