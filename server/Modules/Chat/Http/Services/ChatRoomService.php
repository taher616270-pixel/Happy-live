<?php

namespace Modules\Chat\Http\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\ChatRoomMember;
use Modules\Chat\Entities\MessageAlbum;
use Modules\Chat\Entities\React;
use Modules\Chat\Jobs\SendMessageToAllUsers;

class ChatRoomService
{
    public function __construct(protected NextServerSeqService $seq)
    {
    }

    public function handleInvite(array $data, int $userId, string $type, array $userIds = [], array $exceptIds = [])
    {
        if ($type === 'all') {
            $this->inviteToAll($userId, $data, $exceptIds);
        } else {
            $this->inviteToSpecificUsers($userId, $data, $userIds);
        }

        $this->announceShare($data, $type, $userId, $userIds);
    }

    public function announceShare($data,  $type, $userId, $userIds)
    {
        $share = \Modules\Chat\Support\ShareWire::parse((string) ($data['message'] ?? ''));
        if ($share === null) return true;
        $user = User::find($userId);
        $count = 0;
        if ($type == 'all' && $userIds == null) {
            $count = $this->friendsCount($userId);
        } elseif ($type == 'not' && $userIds != null) {
            $count = max(0, $this->friendsCount($userId) - count($userIds));
        } elseif ($type == 'one') {
            $count = count($userIds);
        }
        \App\Support\AfterCommit::guarded(fn () => event(new \Modules\Chat\Events\SharedToChats($share['type'], $share['id'], $count, $userId)), 'SharedToChats failed after a committed share', ['type' => $share['type'], 'target_id' => $share['id'], 'user_id' => $userId]);
        return true;
    }

    private function friendsCount(int $userId): int
    {
        $friends = \App\Support\FeatureCalls::call('social.friends_of', null, $userId);

        return $friends === null ? 0 : (int) $friends->reorder()->count();
    }

    private function inviteToAll(int $userId, array $data, array $exceptIds)
    {
        $friends = \App\Support\FeatureCalls::call('social.friends_of', null, $userId);
        if ($friends === null) {
            return;
        }

        $friends
            ->select('users.id')
            ->reorder()
            ->whereNotIn('users.id', $exceptIds)
            ->chunk(400, function ($users) use ($userId, $data) {
                $userIds = $users->pluck('id')->toArray();
                $this->sendMessageToUsers($userId, $userIds, $data);
            });
    }

    private function inviteToSpecificUsers(int $userId, array $data, array $userIds)
    {
        if (!empty($userIds)) {
            $this->sendMessageToUsers($userId, $userIds, $data);
        }
    }

    public function sendMessageToUsers(int|string|null $userId, mixed $userIds, array $message): void
    {
        $timeZone = request()->hasHeader('tz') ? request()->header()['tz'][0] : 'UTC';
        dispatchJobToQueue(new SendMessageToAllUsers($userId, $userIds, $message, timezone: $timeZone), 'heavyProcessing');
    }

    public function getOrCreateChatRoom($user, $userId2)
    {
        $chatRoom = ChatRoom::where(function ($query) use ($user, $userId2) {
            $query->where(function ($q) use ($user, $userId2) {
                $q->where('user_id', $user->id)
                    ->where('user_id2', $userId2);
            })
                ->orWhere(function ($q) use ($user, $userId2) {
                    $q->where('user_id', $userId2)
                        ->where('user_id2', $user->id);
                });
        })->first();

        if (!$chatRoom) {
            $user2 = User::find($userId2);
            $type = 'guest';
            if ((int) $userId2 === (int) $user->id || \App\Support\FeatureCalls::call('social.is_friend', false, (int) $user2->id, (int) $user->id)) {
                $type = 'friends';
            }

            $chatRoom = ChatRoom::betweenOrCreate((int) $user->id, (int) $userId2, ['type' => $type]);

            foreach ([$user->id, $userId2] as $memberId) {
                ChatRoomMember::firstOrCreate(
                    ['chat_room_id' => $chatRoom->id, 'user_id' => $memberId],
                    ['status' => 'active', 'last_read_seq' => 0]
                );
            }
        }

        if ($chatRoom) {
            ChatRoomMember::where('chat_room_id', $chatRoom->id)->whereNotNull('hidden_at')->update(['hidden_at' => null]);
        }

        return $chatRoom;
    }

    public function markMessagesAsSeen($checkRoom, $user)
    {
        $unread = ChatMessage::where('chat_room_id', $checkRoom->id)
            ->where('user_id', '!=', $user->id)
            ->where('status', '!=', 'seen')
            ->get(['user_id', 'server_seq']);

        $hidden = \Modules\Chat\Support\ChatPrivacy::hidesRead($user);

        ChatMessage::where('chat_room_id', $checkRoom->id)
            ->where('user_id', '!=', $user->id)
            ->where('status', '!=', 'seen')
            ->update($hidden ? ['status' => 'seen', 'read_hidden' => true] : ['status' => 'seen']);

        if ($unread->isEmpty() || $hidden) {
            return;
        }

        $upToSeq = (int) $unread->max('server_seq');

        $fromSeq = (int) $unread->min('server_seq');

        try {
            \Modules\Chat\Support\ChatRealtime::batch([[
                \Modules\Chat\Support\ChatRealtime::name(\Modules\Chat\Support\ChatChannels::forRoom($checkRoom)),
                'status_update',
                [
                    'type'         => 'status_update',
                    'chat_room_id' => (int) $checkRoom->id,
                    'status'       => 'seen',
                    'up_to_seq'    => $upToSeq,
                    'from_seq'     => $fromSeq,
                    'reader_id'    => (int) $user->id,
                ],
                request()->header('X-Socket-ID'),
            ]]);
        } catch (\Throwable $e) {
            Log::warning('markMessagesAsSeen broadcast failed', [
                'chat_room_id' => $checkRoom->id,
                'reader_id'    => $user->id,
                'error'        => $e->getMessage(),
            ]);
        }
    }

    public function deleteChatRoom($user, $userId2)
    {

        $checkRoom = ChatRoom::where(function ($query) use ($user, $userId2) {
            $query->where(function ($q) use ($user, $userId2) {
                $q->where('user_id', $user->id)
                    ->where('user_id2', $userId2);
            })->orWhere(function ($q) use ($user, $userId2) {
                $q->where('user_id', $userId2)
                    ->where('user_id2', $user->id);
            });
        })->first();

        if (!$checkRoom) {
            return [
                'status' => 404,
                'message' => __('Chat not Found')
            ];
        }

        $member = ChatRoomMember::firstOrCreate(
            ['chat_room_id' => $checkRoom->id, 'user_id' => $user->id],
            ['status' => 'active', 'last_read_seq' => 0]
        );
        $upTo = max((int) $checkRoom->last_seq, (int) ChatMessage::where('chat_room_id', $checkRoom->id)->max('server_seq'));
        $member->update([
            'hidden_at' => now(),
            'cleared_seq' => max((int) $member->cleared_seq, $upTo),
            'last_read_seq' => max((int) $member->last_read_seq, $upTo),
        ]);

        $bothHid = ChatRoomMember::where('chat_room_id', $checkRoom->id)
            ->whereIn('user_id', array_filter([(int) $checkRoom->user_id, (int) $checkRoom->user_id2]))
            ->whereNotNull('hidden_at')
            ->count() === count(array_unique(array_filter([(int) $checkRoom->user_id, (int) $checkRoom->user_id2])));

        if ($bothHid) {
            try {
                Storage::disk('public')->deleteDirectory(ChatRoom::mediaDir($checkRoom->id));
            } catch (\Throwable $th) {
                Log::error('Error deleting chat room storage: ' . $th->getMessage());
            }

            MessageAlbum::where('chat_room_id', $checkRoom->id)->delete();
            ChatMessage::where('chat_room_id', $checkRoom->id)->delete();
            React::where('chat_room_id', $checkRoom->id)->delete();

            $checkRoom->delete();
        }

        return [
            'status' => 200,
            'message' => __('Chat Deleted'),
        ];
    }
}
