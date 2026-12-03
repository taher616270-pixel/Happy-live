<?php

namespace Modules\Chat\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Modules\Chat\Entities\ChatRoom;

/**
 * SLOT (chat, for the add-ons that own a kind of shared room): the chat keeps rooms, members and messages; an add-on that
 * owns a room `type` registers one RoomKind for it (RoomKinds::add) and answers, for rooms of that type only, who may post,
 * how a message reaches the members, whether the room is still alive, and what a report on it points to. The chat never
 * learns the name of a kind. A room whose type has no registered kind (its add-on is not installed) is closed: it cannot be
 * posted to, listed, read or reported. Plain data in, plain data out.
 */
interface RoomKind
{
    /** The chat_rooms.type this kind owns. */
    public function type(): string;

    /** The ChatRoom relation (hasOne) that loads this kind's entity; it is also the key of its block in the sync payload. */
    public function relation(): string;

    /** The chat_reports.target_type that points at this kind's entity. */
    public function reportTarget(): string;

    /**
     * The posting gate of a message into $room (membership, ban, mute, who may write).
     *
     * @throws \Modules\Chat\Exceptions\GroupException when the sender may not post
     */
    public function assertCanPost(User $sender, ChatRoom $room): void;

    /**
     * Deliver an already stored message to the active members (sender excluded), queued.
     *
     * @param  array<string,mixed>  $messagePayload
     */
    public function fanOut(ChatRoom $room, User $sender, array $messagePayload): void;

    /**
     * Tell the readable members that a reaction on one of the room's messages changed (queued; `react-event`, the reactor included), once, on the
     * encrypted content channel of the room: who reacted with what is content, so it never goes out on the unencrypted own channel of a member.
     *
     * @param  array<string,mixed>  $messagePayload  the message as everyone sees it, with its reactions
     */
    public function fanOutReaction(ChatRoom $room, array $messagePayload): void;

    /**
     * The encrypted channel the content of $room travels on, as the broadcaster names it: the words of a message and of an edit, the card of a link.
     * The own channel of a member (`private-user.{id}`) is not encrypted, so it carries signals only (which room, which message, a sequence, a count), never a word or a card.
     */
    public function contentChannel(ChatRoom $room): string;

    /** How many minutes after sending the writer of a message of $room may change its words, as the panel sets them for this kind of room; 0 means no editing there. */
    public function editWindowMinutes(ChatRoom $room): int;

    /** Whether a member may react to the messages of $room at all (a kind with a switch for it answers from the switch). */
    public function allowsReactions(ChatRoom $room): bool;

    /** A query that selects `chat_room_id` of every entity of this kind that is alive (not deleted). */
    public function liveRoomIds(): Builder;

    /** The sync block of the entity of a listed room, for $viewer (the caller's own membership of it, already read by the sync; null when he has none). */
    public function syncPayload(Model $entity, ?\Modules\Chat\Entities\ChatRoomMember $viewer = null): array;

    /** The owner of entity $id when $reporterId may see it, else null (same answer as "no such entity"). */
    public function ownerOfReportable(int $reporterId, int $id): ?int;

    /** Whether $userId may see the content of room $roomId (a readable member). */
    public function memberMaySeeRoom(int $userId, int $roomId): bool;
}
