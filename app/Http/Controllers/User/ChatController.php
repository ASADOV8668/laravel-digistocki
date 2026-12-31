<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendChatMessageRequest;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Listing;
use App\Models\StoreChannelGroupMembership;
use App\Services\ImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->user()->id;
        $term = trim((string) $request->query('q'));
        $conversations = ChatConversation::query()
            ->where(fn ($query) => $query->where('buyer_id', $userId)->orWhere('seller_id', $userId))
            ->withCount(['messages as unread_count' => fn ($messages) => $messages->whereNull('read_at')->where('user_id', '!=', $userId)])
            ->with([
                'listing.primaryImage',
                'listing.images',
                'listing.user.storefront',
                'buyer.storefront',
                'seller.storefront',
                'latestMessage',
            ])
            ->when($term !== '', fn ($query) => $query->where(function ($search) use ($term): void {
                $like = '%'.$term.'%';
                $search->whereHas('listing', fn ($listing) => $listing->where('title', 'like', $like))
                    ->orWhereHas('buyer', fn ($buyer) => $buyer->where('name', 'like', $like)->orWhereHas('storefront', fn ($store) => $store->where('name', 'like', $like)))
                    ->orWhereHas('seller', fn ($seller) => $seller->where('name', 'like', $like)->orWhereHas('storefront', fn ($store) => $store->where('name', 'like', $like)))
                    ->orWhereHas('messages', fn ($message) => $message->where('body', 'like', $like));
            }))
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $joinedChannels = config('store_channels.enabled')
            ? $request->user()->storeChannels()->with('storefront')->withCount('members')
                ->withCount(['posts as unread_posts_count' => fn ($posts) => $posts->whereNotNull('published_at')
                    ->where(fn ($unread) => $unread->whereColumn('published_at', '>', 'store_channel_memberships.last_read_at')
                        ->orWhereNull('store_channel_memberships.last_read_at'))])
                ->latest('store_channels.updated_at')->limit(8)->get()
            : collect();
        $joinedGroups = config('store_channels.enabled')
            ? StoreChannelGroupMembership::query()->where('user_id', $userId)
                ->whereHas('group', fn ($query) => $query->where('is_active', true))
                ->with(['group.channel.storefront'])->latest('updated_at')->limit(8)->get()
                ->each(function (StoreChannelGroupMembership $membership) use ($userId): void {
                    $messages = $membership->group->messages()->where('user_id', '!=', $userId);
                    if ($membership->last_read_at) {
                        $messages->where('created_at', '>', $membership->last_read_at);
                    }
                    $membership->setAttribute('unread_messages_count', $messages->count());
                })
            : collect();
        $unreadCount = ChatMessage::unreadCountForUser($userId);

        return view('chats.index', compact('conversations', 'joinedChannels', 'joinedGroups', 'unreadCount', 'term'));
    }

    public function fromListing(Request $request, Listing $listing): RedirectResponse
    {
        abort_unless($request->user()->can('view', $listing), 403);
        abort_if($listing->isOwnedBy($request->user()), 422, 'برای آگهی خودتان امکان شروع چت وجود ندارد.');

        $conversation = ChatConversation::firstOrCreate([
            'listing_id' => $listing->id,
            'buyer_id' => $request->user()->id,
            'seller_id' => $listing->user_id,
        ]);

        return redirect()->route('chats.show', $conversation);
    }

    public function show(Request $request, ChatConversation $conversation)
    {
        $this->authorize('view', $conversation);
        $conversation->load([
            'listing.primaryImage',
            'listing.images',
            'listing.user.storefront',
            'buyer.storefront',
            'seller.storefront',
        ]);
        $this->markIncomingMessagesAsRead($conversation, $request->user()->id);
        $messages = $conversation->messages()->with('user')->get();
        $conversationList = ChatConversation::query()
            ->where(fn ($query) => $query->where('buyer_id', $request->user()->id)->orWhere('seller_id', $request->user()->id))
            ->withCount(['messages as unread_count' => fn ($query) => $query->whereNull('read_at')->where('user_id', '!=', $request->user()->id)])
            ->with(['listing.primaryImage', 'listing.images', 'buyer.storefront', 'seller.storefront', 'latestMessage'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return view('chats.show', [
            'conversation' => $conversation,
            'messages' => $messages,
            'conversationList' => $conversationList,
            'currentUserId' => $request->user()->id,
        ]);
    }

    public function messages(Request $request, ChatConversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);
        $this->markIncomingMessagesAsRead($conversation, $request->user()->id);
        $afterId = max(0, $request->integer('after_id'));
        $messages = $conversation->messages()
            ->when($afterId > 0, fn ($query) => $query->where('id', '>', $afterId))
            ->with('user')
            ->limit(200)
            ->get();
        $html = $messages->isEmpty() ? '' : view('chats.partials.messages', [
            'messages' => $messages,
            'currentUserId' => $request->user()->id,
        ])->render();

        return response()->json([
            'html' => $html,
            'last_message_id' => $messages->last()?->id ?? $afterId,
            'unread_count' => ChatMessage::unreadCountForUser($request->user()->id),
            'read_through_id' => $this->readThroughMessageId($conversation, $request->user()->id),
        ]);
    }

    public function send(SendChatMessageRequest $request, ChatConversation $conversation, ImageService $imageService): JsonResponse|RedirectResponse
    {
        $this->authorize('send', $conversation);
        $path = null;

        if ($request->hasFile('image')) {
            $path = $imageService->store($request->file('image'), 'chat-messages/'.$conversation->id, false)['path'];
        }

        $message = $conversation->messages()->create([
            'user_id' => $request->user()->id,
            'body' => trim((string) $request->input('body')) ?: null,
            'image_path' => $path,
        ]);
        $conversation->forceFill(['last_message_at' => now()])->save();

        if (! $request->expectsJson()) {
            return back()->with('status', 'پیام ارسال شد.');
        }

        $messages = $conversation->messages()->with('user')->get();

        return response()->json([
            'html' => view('chats.partials.messages', [
                'messages' => $messages,
                'currentUserId' => $request->user()->id,
            ])->render(),
            'last_message_id' => $message->id,
            'read_through_id' => $this->readThroughMessageId($conversation, $request->user()->id),
        ]);
    }

    private function readThroughMessageId(ChatConversation $conversation, int $userId): ?int
    {
        $messageId = $conversation->messages()
            ->where('user_id', $userId)
            ->whereNotNull('read_at')
            ->max('id');

        return $messageId === null ? null : (int) $messageId;
    }

    private function markIncomingMessagesAsRead(ChatConversation $conversation, int $userId): void
    {
        $conversation->messages()
            ->whereNull('read_at')
            ->where('user_id', '!=', $userId)
            ->update(['read_at' => now()]);
    }
}
