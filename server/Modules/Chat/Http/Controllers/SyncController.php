<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\ChatRoomMember;
use Modules\Chat\Http\Resources\SyncMessageResource;
use Modules\Chat\Http\Resources\SyncRoomResource;

class SyncController extends Controller
{
    private const MAX_MESSAGE_LIMIT = 100;

    private const DEFAULT_MESSAGE_LIMIT = 30;

    public function rooms(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'limit'          => ['sometimes', 'integer', 'min:1', 'max:100'],
            'before_room_id' => ['sometimes', 'integer', 'min:1'],
        ]);

        $user  = $request->user();
        $limit = (int) ($validated['limit'] ?? 30);

        $memberships = ChatRoomMember::query()
            ->where('user_id', $user->id)
            ->whereIn('status', self::READ_ALLOWED_STATUSES)
            ->get()
            ->keyBy('chat_room_id');

        $memberRoomIds = $memberships->keys()->all();

        $excludedRoomIds = ChatRoomMember::query()
            ->where('user_id', $user->id)
            ->whereNotIn('status', self::READ_ALLOWED_STATUSES)
            ->pluck('chat_room_id')
            ->all();

        $query = ChatRoom::query()
            ->where(function ($q) use ($user, $memberRoomIds) {
                $q->where('user_id', $user->id)
                    ->orWhere('user_id2', $user->id);
                if (!empty($memberRoomIds)) {
                    $q->orWhereIn('id', $memberRoomIds);
                }
            })
            ->when(!empty($excludedRoomIds), fn ($q) => $q->whereNotIn('id', $excludedRoomIds))
            ->whereNotExists(function ($hidden) use ($user) {
                $hidden->from('chat_room_members as hm')
                    ->whereColumn('hm.chat_room_id', 'chat_rooms.id')
                    ->where('hm.user_id', $user->id)
                    ->whereNotNull('hm.hidden_at')
                    ->where(fn ($w) => $w->whereNull('chat_rooms.last_message_at')->orWhereColumn('chat_rooms.last_message_at', '<=', 'hm.hidden_at'));
            })
            ->tap(fn ($q) => app(\Modules\Chat\Support\RoomKinds::class)->constrainLiveRooms($q))
            ->with(array_merge(['lastMessage.user', 'userOne' => fn ($u) => $u->withTrashed()->with('profile'), 'userTwo' => fn ($u) => $u->withTrashed()->with('profile')], app(\Modules\Chat\Support\RoomKinds::class)->roomRelations()))
            ->orderByDesc('id');

        $totalRooms = empty($validated['before_room_id']) ? (clone $query)->toBase()->count() : null;

        if (!empty($validated['before_room_id'])) {
            $query->where('id', '<', (int) $validated['before_room_id']);
        }

        $rooms = $query->limit($limit + 1)->get();

        $hasMore = $rooms->count() > $limit;
        $rooms   = $rooms->take($limit);

        $rooms->each(function (ChatRoom $room) use ($memberships, $user) {
            $room->setAttribute(
                'my_membership',
                $memberships->get($room->id) ?? $this->legacyMembershipFallback($room, $user->id)
            );
        });

        $nextCursor = $hasMore ? (int) $rooms->last()->id : null;

        return response()->json([
            'success' => true,
            'data'    => SyncRoomResource::collection($rooms),
            'paginates' => [
                'has_more'         => $hasMore,
                'next_before_room_id' => $nextCursor,
                'per_page'         => $limit,
                'total_rooms'      => $totalRooms,
            ],
        ]);
    }

    public function messages(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'since_seq'  => ['sometimes', 'integer', 'min:0'],
            'before_seq' => ['sometimes', 'integer', 'min:1'],
            'limit'      => ['sometimes', 'integer', 'min:1', 'max:100'],
            'edited_since' => ['sometimes', 'integer', 'min:0'],
            'edited_after_id' => ['sometimes', 'integer', 'min:0'],
        ]);

        $user = $request->user();
        $askedAt = now()->timestamp;
        $room = ChatRoom::find($id);

        if (!$room) {
            return response()->json([
                'success' => false,
                'message' => __('Room not found'),
            ], 404);
        }

        $membership = $this->resolveActiveMembership($room, $user->id);

        if (!$membership) {
            return response()->json([
                'success' => false,
                'message' => __('Forbidden'),
            ], 403);
        }

        $limit = min(
            (int) $request->integer('limit', self::DEFAULT_MESSAGE_LIMIT),
            self::MAX_MESSAGE_LIMIT
        );

        $base = ChatMessage::query()
            ->where('chat_room_id', $room->id)
            ->where('server_seq', '>', (int) $membership->cleared_seq)
            ->with(['reacts', 'albums', 'user']);

        if ($request->filled('since_seq')) {
            $messages = $base
                ->where('server_seq', '>', (int) $request->integer('since_seq'))
                ->orderBy('server_seq', 'asc')
                ->limit($limit)
                ->get();

            $mode = 'since';
        } else {
            $query = $base->orderBy('server_seq', 'desc')->limit($limit);

            if ($request->filled('before_seq')) {
                $query->where('server_seq', '<', (int) $request->integer('before_seq'));
            }

            $messages = $query->get();
            $mode = 'before';
        }

        $hasMore = $messages->count() === $limit;

        $edits = $mode === 'since' && $request->filled('edited_since')
            ? $this->editedSince($room, (int) $membership->cleared_seq, (int) $request->integer('since_seq'), (int) $request->integer('edited_since'), $request->filled('edited_after_id') ? (int) $request->integer('edited_after_id') : null)
            : collect();
        $editsHasMore = $edits->count() > self::MAX_EDITS;
        $edits = $edits->take(self::MAX_EDITS)->values();
        $lastEdit = $edits->last();

        return response()->json([
            'success' => true,
            'data'    => SyncMessageResource::collection($messages),
            'edits'   => SyncMessageResource::collection($edits),
            'paginates' => [
                'server_time' => $askedAt,
                'mode'     => $mode,
                'limit'    => $limit,
                'has_more' => $hasMore,
                'edits_has_more' => $editsHasMore,
                'edits_cursor' => $lastEdit ? ['edited_at' => $lastEdit->edited_at->timestamp, 'id' => (int) $lastEdit->id] : null,
                'room_last_seq' => (int) $room->last_seq,
                'my_last_read_seq' => (int) $membership->last_read_seq,
                'edit_window_minutes' => \Modules\Chat\Support\RoomKinds::editWindowOf($room),
            ],
        ]);
    }

    private const MAX_EDITS = 100;

    private function editedSince(ChatRoom $room, int $clearedSeq, int $sinceSeq, int $editedSince, ?int $afterId)
    {
        $from = \Illuminate\Support\Carbon::createFromTimestamp($editedSince);

        return ChatMessage::query()
            ->where('chat_room_id', $room->id)
            ->where('server_seq', '>', $clearedSeq)
            ->where('server_seq', '<=', $sinceSeq)
            ->when(
                $afterId === null,
                fn ($q) => $q->where('edited_at', '>=', $from),
                fn ($q) => $q->where(fn ($w) => $w->where('edited_at', '>', $from)->orWhere(fn ($t) => $t->where('edited_at', '=', $from)->where('id', '>', $afterId))),
            )
            ->with(['reacts', 'albums', 'user'])
            ->orderBy('edited_at')
            ->orderBy('id')
            ->limit(self::MAX_EDITS + 1)
            ->get();
    }

    private const READ_ALLOWED_STATUSES = ['active', 'muted'];

    private function resolveActiveMembership(ChatRoom $room, int $userId): ?ChatRoomMember
    {
        $membership = ChatRoomMember::query()
            ->where('chat_room_id', $room->id)
            ->where('user_id', $userId)
            ->first();

        if ($membership) {
            return in_array($membership->status, self::READ_ALLOWED_STATUSES, true)
                ? $membership
                : null;
        }

        return $this->legacyMembershipFallback($room, $userId);
    }

    private function legacyMembershipFallback(ChatRoom $room, int $userId): ?ChatRoomMember
    {
        if ((int) $room->user_id !== $userId && (int) $room->user_id2 !== $userId) {
            return null;
        }

        $member = new ChatRoomMember([
            'chat_room_id'  => $room->id,
            'user_id'       => $userId,
            'role'          => 'member',
            'status'        => 'active',
            'last_read_seq' => 0,
        ]);
        $member->exists = false;

        return $member;
    }
}
