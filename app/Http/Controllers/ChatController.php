<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChatController extends Controller
{
    public function start(Request $request, Product $product): RedirectResponse
    {
        $buyer = $request->user();
        abort_unless($buyer instanceof User && $buyer->role === User::ROLE_BUYER, 403);
        abort_unless(
            $product->status === Product::STATUS_ACTIVE
                && $product->store()->where('status', Store::STATUS_ACTIVE)->exists(),
            404,
        );

        $conversation = Conversation::query()->firstOrCreate(
            [
                'buyer_id' => $buyer->id,
                'store_id' => $product->store_id,
            ],
            ['product_id' => $product->id],
        );

        if ($conversation->product_id !== $product->id) {
            $conversation->update(['product_id' => $product->id]);
        }

        return redirect()->route('chat')->with('success', 'Percakapan dengan toko berhasil dibuka.');
    }

    public function storeMessage(Request $request, Conversation $conversation): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless($user->is_active, 403);

        $isBuyer = $user->role === User::ROLE_BUYER && (int) $conversation->buyer_id === (int) $user->id;
        $isSeller = $user->role === User::ROLE_SELLER
            && $conversation->store()->where('owner_id', $user->id)->exists();
        abort_unless($isBuyer || $isSeller, 404);

        $validated = $request->validate([
            'content' => ['required', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($conversation, $user, $validated): void {
            $lockedConversation = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $message = $lockedConversation->messages()->create([
                'sender_id' => $user->id,
                'message_type' => 'text',
                'content' => trim($validated['content']),
                'is_read' => false,
            ]);

            $lockedConversation->last_message_at = $message->created_at;
            $lockedConversation->save();
        });

        return back()->with('success', 'Pesan berhasil dikirim.');
    }
}
