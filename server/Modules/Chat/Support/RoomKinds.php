<?php

namespace Modules\Chat\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Chat\Contracts\RoomKind;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Exceptions\GroupException;

final class RoomKinds
{
    private const DIRECT_TYPES = ['friends', 'guest'];

    private static array $kinds = [];

    public static function add(RoomKind $kind): void
    {
        self::$kinds[$kind->type()] = $kind;
    }

    public static function forget(string $type): void
    {
        unset(self::$kinds[$type]);
    }

    public static function of(?string $type): ?RoomKind
    {
        return $type === null ? null : (self::$kinds[$type] ?? null);
    }

    public static function isDirect(ChatRoom $room): bool
    {
        return $room->user_id2 !== null || in_array($room->type, self::DIRECT_TYPES, true);
    }

    public static function contentChannelOf(ChatRoom $room): string
    {
        if (self::isDirect($room)) {
            return ChatRealtime::name(ChatChannels::forRoom($room));
        }

        return self::of($room->type)?->contentChannel($room) ?? '';
    }

    public static function editWindowOf(ChatRoom $room): int
    {
        if (self::isDirect($room)) {
            return MessageEdit::windowMinutes();
        }

        return self::of($room->type)?->editWindowMinutes($room) ?? 0;
    }

    public static function reportTargets(): array
    {
        return array_values(array_map(fn (RoomKind $k) => $k->reportTarget(), self::$kinds));
    }

    public function assertCanPost(User $sender, ChatRoom $room): void
    {
        if (self::isDirect($room)) {
            return;
        }

        $kind = self::of($room->type);
        if (! $kind) {
            throw GroupException::forbidden();
        }

        $kind->assertCanPost($sender, $room);
    }

    public function fanOut(ChatRoom $room, User $sender, array $messagePayload): bool
    {
        $kind = self::isDirect($room) ? null : self::of($room->type);
        $kind?->fanOut($room, $sender, $messagePayload);

        return $kind !== null;
    }

    public function fanOutReaction(ChatRoom $room, array $messagePayload): bool
    {
        $kind = self::isDirect($room) ? null : self::of($room->type);
        $kind?->fanOutReaction($room, $messagePayload);

        return $kind !== null;
    }

    public function allowsReactions(ChatRoom $room): bool
    {
        $kind = self::isDirect($room) ? null : self::of($room->type);

        return $kind === null || $kind->allowsReactions($room);
    }

    public function constrainLiveRooms(Builder $rooms): void
    {
        $rooms->where(function ($q) {
            $q->where(fn ($direct) => $direct
                ->where(fn ($d) => $d->whereNotNull('user_id2')->orWhereIn('type', self::DIRECT_TYPES))
                ->where(fn ($written) => $written->whereNotNull('last_message_at')
                    ->orWhereExists(fn ($m) => $m->selectRaw('1')->from('chat_messages')->whereColumn('chat_messages.chat_room_id', 'chat_rooms.id'))));
            foreach (self::$kinds as $kind) {
                $q->orWhere(fn ($w) => $w->where('type', $kind->type())->whereIn('id', $kind->liveRoomIds()));
            }
        });
    }

    public function roomRelations(): array
    {
        return array_values(array_map(fn (RoomKind $k) => $k->relation(), self::$kinds));
    }

    public function syncBlock(ChatRoom $room): ?array
    {
        $kind = self::isDirect($room) ? null : self::of($room->type);
        if (! $kind || ! $room->relationLoaded($kind->relation()) || ! $room->getRelation($kind->relation()) instanceof Model) {
            return null;
        }

        return [$kind->type(), $kind->relation(), $kind->syncPayload($room->getRelation($kind->relation()), $room->my_membership ?? null)];
    }

    public function ownerOfReportable(string $reportTarget, int $reporterId, int $id): ?int
    {
        foreach (self::$kinds as $kind) {
            if ($kind->reportTarget() === $reportTarget) {
                return $kind->ownerOfReportable($reporterId, $id);
            }
        }

        return null;
    }

    public function memberMaySeeRoom(int $userId, int $roomId): ?bool
    {
        $room = ChatRoom::query()->select(['id', 'type', 'user_id2'])->find($roomId);
        if ($room === null || self::isDirect($room)) {
            return null;
        }

        $kind = self::of($room->type);

        return $kind ? $kind->memberMaySeeRoom($userId, $roomId) : false;
    }
}
