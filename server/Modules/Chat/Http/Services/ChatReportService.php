<?php

namespace Modules\Chat\Http\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Entities\ChatReportMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\ChatRoomMember;
use Modules\Chat\Support\DeletedMessages;
use Modules\Chat\Support\RoomKinds;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatReport;
use Modules\Chat\Exceptions\GroupException;

class ChatReportService
{
    public function __construct(private RoomKinds $groups)
    {
    }

    public const SNAPSHOT_MESSAGES = 5;

    public const SNAPSHOT_MAX_PAGES = 10;

    public function report(User $reporter, string $targetType, int $targetId, ?string $reason, ?string $details, ?int $chatRoomId = null): ChatReport
    {
        if ($chatRoomId !== null && ! in_array($targetType, ['user', 'message'], true)) {
            throw GroupException::invalid(__('unsupported report target type'));
        }

        $reportedUserId = $this->reportedUserIdFor($reporter, $targetType, $targetId);

        if ($chatRoomId !== null) {
            if (! $this->personMaySeeRoom((int) $reporter->id, $chatRoomId)) {
                throw GroupException::notFound(__('conversation not found'));
            }
            if ($targetType === 'message' && (int) ChatMessage::query()->whereKey($targetId)->value('chat_room_id') !== $chatRoomId) {
                throw GroupException::invalid(__('the message is not in this conversation'));
            }
            if (! $this->personIsInRoom($reportedUserId, $chatRoomId)) {
                throw GroupException::invalid(__('this person is not in the conversation'));
            }
        }

        if ($reportedUserId === (int) $reporter->id) {
            throw GroupException::invalid(__('you cannot report yourself'));
        }

        $alreadyReported = ChatReport::query()
            ->where('reporter_id', $reporter->id)
            ->where('target_type', $targetType)
            ->where('target_id', $targetId)
            ->exists();

        if ($alreadyReported) {
            throw GroupException::conflict(__('you already reported this'));
        }

        return DB::transaction(function () use ($reporter, $targetType, $targetId, $reportedUserId, $chatRoomId, $reason, $details) {
            $report = ChatReport::create([
                'reporter_id' => $reporter->id,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'reported_user_id' => $reportedUserId,
                'chat_room_id' => $chatRoomId,
                'reason' => $reason,
                'details' => $details,
            ]);

            if ($chatRoomId !== null) {
                $this->copyLastMessages($report, (int) $reporter->id, $chatRoomId);
            }

            return $report;
        });
    }

    private function copyLastMessages(ChatReport $report, int $reporterId, int $chatRoomId): void
    {
        $cleared = (int) ChatRoomMember::query()->where('chat_room_id', $chatRoomId)->where('user_id', $reporterId)->value('cleared_seq');

        $rows = collect();
        $before = null;
        $pages = 0;
        while ($rows->count() < self::SNAPSHOT_MESSAGES && $pages++ < self::SNAPSHOT_MAX_PAGES) {
            $page = ChatMessage::query()
                ->where('chat_room_id', $chatRoomId)
                ->when($cleared > 0, fn ($q) => $q->where(fn ($w) => $w->whereNull('server_seq')->orWhere('server_seq', '>', $cleared)))
                ->when($before !== null, fn ($q) => $q->where('id', '<', $before))
                ->orderByDesc('id')
                ->limit(self::SNAPSHOT_MESSAGES * 3)
                ->get();
            if ($page->isEmpty()) {
                break;
            }
            $before = $page->last()->id;
            $rows = $rows->concat($page->reject(fn ($m) => DeletedMessages::goneFor($m, $reporterId)));
        }
        $rows = $rows->take(self::SNAPSHOT_MESSAGES)->reverse()->values();

        foreach ($rows as $m) {
            ChatReportMessage::create([
                'chat_report_id' => $report->id,
                'chat_message_id' => $m->id,
                'sender_id' => $m->user_id,
                'type' => $m->type,
                'body' => $m->message,
                'file' => is_string($m->file) ? $m->file : null,
                'sent_at' => $m->created_at,
            ]);
        }
    }

    private function personMaySeeRoom(int $userId, int $chatRoomId): bool
    {
        $room = ChatRoom::query()->select(['id', 'type', 'user_id', 'user_id2'])->find($chatRoomId);
        if ($room === null) {
            return false;
        }
        if (RoomKinds::isDirect($room)) {
            return (int) $room->user_id === $userId || (int) $room->user_id2 === $userId;
        }

        return $this->groups->memberMaySeeRoom($userId, $chatRoomId) === true;
    }

    private function personIsInRoom(int $userId, int $chatRoomId): bool
    {
        $room = ChatRoom::query()->select(['id', 'user_id', 'user_id2'])->find($chatRoomId);
        if ($room === null) {
            return false;
        }
        if ((int) $room->user_id === $userId || (int) $room->user_id2 === $userId) {
            return true;
        }

        return ChatRoomMember::query()->where('chat_room_id', $chatRoomId)->where('user_id', $userId)->exists();
    }

    private function reportedUserIdFor(User $reporter, string $targetType, int $targetId): int
    {
        switch ($targetType) {
            case 'message':
                $message = ChatMessage::find($targetId);
                if (!$message || !$message->user_id) {
                    throw GroupException::notFound(__('message not found'));
                }
                if (!$this->reporterCanSeeRoom($reporter, (int) $message->chat_room_id)) {
                    throw GroupException::notFound(__('message not found'));
                }

                return (int) $message->user_id;

            case 'user':
                $user = User::find($targetId);
                if (!$user) {
                    throw GroupException::notFound(__('user not found'));
                }

                return (int) $user->id;

            default:
                if (! in_array($targetType, RoomKinds::reportTargets(), true)) {
                    throw GroupException::invalid(__('unsupported report target type'));
                }
                $owner = $this->groups->ownerOfReportable($targetType, (int) $reporter->id, $targetId);
                if ($owner === null) {
                    throw GroupException::notFound(__('target not found'));
                }

                return $owner;
        }
    }

    private function reporterCanSeeRoom(User $reporter, int $chatRoomId): bool
    {
        $asGroupMember = $this->groups->memberMaySeeRoom((int) $reporter->id, $chatRoomId);

        if ($asGroupMember !== null) {
            return $asGroupMember;
        }

        return ChatRoom::query()
            ->where('id', $chatRoomId)
            ->where(fn ($q) => $q->where('user_id', $reporter->id)->orWhere('user_id2', $reporter->id))
            ->exists();
    }
}
