<?php

namespace Modules\Chat\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use App\Helpers\Common;
use App\Models\User;
use Encore\Admin\Layout\Content;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\MessageAlbum;

class ChatConversationAdminController extends MainController
{
    public $permission_name = 'chat-conversations';

    public const PERMISSION = 'chat.browse-conversations';

    public const SEARCH_LIMIT = 20;

    public const ROOMS_PER_PAGE = 20;

    public const MESSAGES_PER_PAGE = 50;

    public function index(Content $content)
    {
        $this->allow();
        $filters = request()->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'user' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = trim((string) ($filters['q'] ?? ''));
        $found = $query === '' ? collect() : $this->search($query);
        $user = isset($filters['user']) ? $this->inScope(User::query())->find((int) $filters['user']) : null;
        abort_if(isset($filters['user']) && $user === null && Common::filteredAreaIds() !== [], 404);

        $rooms = null;
        $peers = collect();
        $counts = [];
        if ($user !== null) {
            $rooms = ChatRoom::query()
                ->whereNotNull('user_id2')
                ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('user_id2', $user->id))
                ->orderByRaw('last_message_at IS NULL')
                ->orderByDesc('last_message_at')
                ->orderByDesc('id')
                ->paginate(self::ROOMS_PER_PAGE)
                ->withQueryString();

            $ids = $rooms->getCollection()->pluck('id');
            $counts = ChatMessage::query()->whereIn('chat_room_id', $ids)->groupBy('chat_room_id')->selectRaw('chat_room_id, COUNT(*) as total')->pluck('total', 'chat_room_id')->all();
            $peerIds = $rooms->getCollection()->map(fn ($room) => (int) $room->user_id === $user->id ? $room->user_id2 : $room->user_id)->filter()->unique();
            $peers = User::query()->whereIn('id', $peerIds)->get()->keyBy('id');
        }

        return $content
            ->title(__('Conversations'))
            ->description(__('Read the conversations between users (read only)'))
            ->view('chat::chat_conversations', compact('query', 'found', 'user', 'rooms', 'peers', 'counts'));
    }

    private function allow(): void
    {
        if (! \Encore\Admin\Facades\Admin::user()->can('*')) {
            \Encore\Admin\Auth\Permission::check(self::PERMISSION);
        }
    }

    public function room(Content $content)
    {
        $this->allow();
        $filters = request()->validate(['room' => ['required', 'integer', 'min:1']]);
        $room = ChatRoom::query()->whereNotNull('user_id2')->findOrFail((int) $filters['room']);
        abort_unless($this->inScope(User::query())->whereIn('id', array_filter([$room->user_id, $room->user_id2]))->exists(), 404);

        $people = User::query()->whereIn('id', array_filter([$room->user_id, $room->user_id2]))->get()->keyBy('id');

        $messages = ChatMessage::query()
            ->where('chat_room_id', $room->id)
            ->orderByDesc('id')
            ->paginate(self::MESSAGES_PER_PAGE)
            ->withQueryString();

        $albums = MessageAlbum::query()->whereIn('chat_message_id', $messages->getCollection()->pluck('id'))->orderBy('id')->get()->groupBy('chat_message_id');

        return $content
            ->title(__('Conversations'))
            ->description(__('Read the conversations between users (read only)'))
            ->view('chat::chat_conversation', compact('room', 'people', 'messages', 'albums'));
    }

    private function inScope($query)
    {
        return app(\App\Contracts\AdminRecordScope::class)->constrainUsers($query);
    }

    private function search(string $text)
    {
        return $this->inScope(User::query())
            ->where(fn ($q) => $q->searchByUid($text)->orWhere('name', 'like', \App\Support\IdSearch::containsText($text)))
            ->orderBy('id')
            ->limit(self::SEARCH_LIMIT)
            ->get();
    }
}
