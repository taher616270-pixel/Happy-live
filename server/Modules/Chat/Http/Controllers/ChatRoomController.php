<?php

namespace Modules\Chat\Http\Controllers;

use App\Helpers\Common;
use App\helper\UserDataHelper;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\ChatRoomMember;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\Chat\Http\Services\ChatRoomService;
use Modules\Chat\Support\PinLimit;

class ChatRoomController extends Controller
{

    public function __construct(public ChatRoomService $chatRoomService)
    {
    }

    public function inviteRoom(Request $request)
    {
        $request->validate([
            'users'      => ['nullable', 'string', 'regex:/^[0-9,\s]*$/'],
            'except_ids' => ['nullable', 'string', 'regex:/^[0-9,\s]*$/'],
            'type'       => ['nullable', 'string'],
            'message'    => ['nullable', 'string', new \Modules\Chat\Support\MessageLength()],
            'image_url'  => ['nullable', 'string'],
        ]);

        $userId = auth()->id();

        $data = [
            'message' => $request->message,
            'url'     => $request->image_url,
        ];

        $type = $request->type;
        $userIds = $request->users ? explode(',', $request->users) : [];
        $exceptIds = $request->except_ids ? explode(',', $request->except_ids) : [];

        $this->chatRoomService->handleInvite($data, $userId, $type, $userIds, $exceptIds);

        return Common::apiResponse(true, __('success'));
    }

    public function close_Chat(Request $request)
    {
        $user = User::find($request->user()->id);
        $user->current_room_chat  = null;
        $user->save();

        return Common::apiResponse(true, __('success'));
    }

    public function userStatus($id)
    {
        $user = User::findOrFail($id);

        return response()->json(UserDataHelper::presence($user));
    }

    public function ensure(Request $request): JsonResponse
    {
        $request->validate(['user_id' => ['required', 'exists:users,id']]);

        $user = $request->user();
        $chatRoom = $this->chatRoomService->getOrCreateChatRoom($user, $request->user_id);

        return Common::apiResponse(1, __('successfully'), [
            'chat_room_id' => (int) $chatRoom->id,
        ], 200);
    }

    public function destroy(Request $request, $id)
    {
        $user = $request->user();

        $response = $this->chatRoomService->deleteChatRoom($user, $id);



        return response()->json($response, (int) ($response['status'] ?? 200));
    }

    public function pin(Request $request, $id): JsonResponse
    {
        $data = $request->validate(['pinned' => ['required', 'boolean']]);
        $user = $request->user();

        $conversation = $this->chatOf($user->id, (int) $id);
        if ($conversation && ! \Modules\Chat\Support\RoomKinds::isDirect($conversation)) {
            $conversation = null;
        }
        $conversation ??= $this->chatOfMember($user->id, (int) $id);
        if (! $conversation) {
            return Common::apiResponse(false, __('permission denied'), null, 403);
        }

        $member = $this->memberOf($conversation, $user->id);

        if ($data['pinned'] && $member->pinned_at === null) {
            $limit = PinLimit::for($user);
            $pinned = ChatRoomMember::where('user_id', $user->id)->whereNotNull('pinned_at')->whereIn('status', ['active', 'muted'])->count();
            if ($pinned >= $limit) {
                return Common::apiResponse(false, __('You can pin up to :count chats', ['count' => $limit]), ['limit' => $limit], 422);
            }
        }

        $member->update(['pinned_at' => $data['pinned'] ? ($member->pinned_at ?? now()) : null]);

        return Common::apiResponse(true, __('success'), ['pinned_at' => optional($member->pinned_at)->toIso8601String()], 200);
    }

    public function clear(Request $request, $id): JsonResponse
    {
        $user = $request->user();

        $conversation = $this->chatOf($user->id, (int) $id);
        if (! $conversation) {
            return Common::apiResponse(false, __('permission denied'), null, 403);
        }

        $upTo = max((int) $conversation->last_seq, (int) ChatMessage::where('chat_room_id', $conversation->id)->max('server_seq'));
        $member = $this->memberOf($conversation, $user->id);
        $member->update([
            'cleared_seq' => max((int) $member->cleared_seq, $upTo),
            'last_read_seq' => max((int) $member->last_read_seq, $upTo),
        ]);


        return Common::apiResponse(true, __('success'), ['cleared_seq' => (int) $member->cleared_seq], 200);
    }

    private function chatOf(int $userId, int $chatId): ?ChatRoom
    {
        return ChatRoom::where('id', $chatId)
            ->where(fn ($query) => $query->where('user_id', $userId)->orWhere('user_id2', $userId))
            ->first();
    }

    private function chatOfMember(int $userId, int $chatId): ?ChatRoom
    {
        return ChatRoom::where('id', $chatId)
            ->whereIn('id', ChatRoomMember::where('user_id', $userId)->whereIn('status', ['active', 'muted'])->select('chat_room_id'))
            ->first();
    }

    private function memberOf(ChatRoom $conversation, int $userId): ChatRoomMember
    {
        return ChatRoomMember::firstOrCreate(
            ['chat_room_id' => $conversation->id, 'user_id' => $userId],
            ['status' => 'active', 'last_read_seq' => 0]
        );
    }

    public function markRead(Request $request, $id): JsonResponse
    {
        $data = $request->validate([
            'last_read_seq' => ['nullable', 'integer', 'min:0'],
        ]);

        $userId = $request->user()->id;

        $conversation = $this->chatOf($userId, (int) $id);

        if (!$conversation) {
            return Common::apiResponse(false, __('permission denied'), null, 403);
        }

        $seq = (int) ($data['last_read_seq'] ?? 0);

        if ($seq <= 0) {
            $seq = (int) ChatMessage::where('chat_room_id', $conversation->id)->max('server_seq');
        }

        $this->memberOf($conversation, $userId);

        DB::update(
            'UPDATE chat_room_members
                SET last_read_seq = GREATEST(CAST(last_read_seq AS SIGNED), ?),
                    updated_at = ?
              WHERE chat_room_id = ? AND user_id = ?',
            [$seq, now(), $conversation->id, $userId]
        );

        $current = (int) ChatRoomMember::where('chat_room_id', $conversation->id)
            ->where('user_id', $userId)
            ->value('last_read_seq');

        $this->chatRoomService->markMessagesAsSeen($conversation, $request->user());

        return Common::apiResponse(true, __('success'), ['last_read_seq' => max($current, $seq)], 200);
    }
}
