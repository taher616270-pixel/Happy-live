<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Contracts;

/**
 * PORT (gifts -> live PK): "is there a stream PK battle in this room, and which one?" for the paths that send a gift, and the
 * score hand-off after it. The gifts never name the PK add-on of the live feature: they ask this port. The add-on binds its
 * implementation; a base without it gets NullStreamPkBattles (no battle anywhere, nothing is scored).
 *
 * One decision feeds both the gift_logs.pk flag and the score dispatch, so a path asks resolveForGift() once and acts on that answer.
 */
interface StreamPkBattles
{
    /**
     * @return array{0: bool, 1: ?int} [hasBattle, battleId]: hasBattle is the pk flag of the gift log; battleId is non-null
     *                                 only when a fresh row can be trusted outright. Local only: never touches the network, never spends the recovery token.
     */
    public function resolveForGift(int $roomId): array;

    /** true when a caller that will dispatch a recovery-capable score job on a true answer should do so (spends the shared recovery token) */
    public function shouldSpeculativelyRecover(int $roomId): bool;

    /** the id of the fresh active battle of the room, or null (no battle, or only a stale row) */
    public function activeBattleId(int $roomId): ?int;

    /** the id of battle $battleId when it is still active and fresh, else null */
    public function activeBattleById(int $battleId): ?int;

    /**
     * Hands a gift's score to the battle (queued; the engine call happens in the job).
     *
     * @param  list<string>  $receiverIds
     */
    public function dispatchScore(int $roomId, int $points, string $uid, ?string $senderId, ?string $senderName, ?string $senderAvatar, ?int $battleId, int $sentAt, array $receiverIds): void;
}
