<?php

namespace Modules\Chat\Tests\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Contracts\RoomKind;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Entities\ChatRoomMember;

/**
 * A kind of shared room that belongs to no add-on, so the chat's own tests can run a room of a kind the chat has never heard of
 * (the chat is tested alone, without the groups or the channels). Its content channel is named after its type and the room.
 */
final class StubRoomKind implements RoomKind
{
    public function __construct(private string $type = 'stubroom', private int $editWindow = 0)
    {
    }

    public function type(): string
    {
        return $this->type;
    }

    public function relation(): string
    {
        return $this->type;
    }

    public function reportTarget(): string
    {
        return $this->type;
    }

    public function assertCanPost(User $sender, ChatRoom $room): void
    {
    }

    public function fanOut(ChatRoom $room, User $sender, array $messagePayload): void
    {
    }

    public function fanOutReaction(ChatRoom $room, array $messagePayload): void
    {
    }

    public function contentChannel(ChatRoom $room): string
    {
        return 'private-encrypted-' . $this->type . '.msg.' . $room->id;
    }

    public function editWindowMinutes(ChatRoom $room): int
    {
        return $this->editWindow;
    }

    public function allowsReactions(ChatRoom $room): bool
    {
        return true;
    }

    public function liveRoomIds(): Builder
    {
        return DB::table('chat_rooms')->where('type', $this->type)->select('id');
    }

    public function syncPayload(Model $entity, ?ChatRoomMember $viewer = null): array
    {
        return [];
    }

    public function ownerOfReportable(int $reporterId, int $id): ?int
    {
        return null;
    }

    public function memberMaySeeRoom(int $userId, int $roomId): bool
    {
        return true;
    }
}
