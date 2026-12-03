<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Gifts\Support;

use App\Support\FeatureCalls;
use Modules\Gifts\Enums\GiftSourceType;
use Modules\Gifts\Services\GiftContext;

/**
 * A room (audio) or a live as a place a gift is sent at. The rooms own what that means in the gift ledger: the id and owner columns, the
 * batch key column of a retried lucky payout, the ranking section and the receivers' agency/family attribution. {@see register()} tells the
 * gifts, from the rooms' own provider, which kinds the rooms own; the two builders give the send its context.
 */
final class RoomGiftContext
{
    public const KIND_AUDIO = 'room_audio';

    public const KIND_LIVE = 'room_live';

    /** one feature call per kind, read by the gifts at send time */
    public static function register(): void
    {
        foreach ([self::KIND_AUDIO, self::KIND_LIVE] as $kind) {
            FeatureCalls::register('gift_place.' . $kind, 'rooms', static fn (): array => [
                'id_column' => 'room_id',
                'attribution' => true,
                'bucket' => $kind,
                'batch_key_column' => 'room_boom_key',
                'ranking_section' => 'room',
                'ranking_column' => 'roomowner_id',
            ]);
        }
        \Modules\VoiceRooms\Gifts\Lucky\RoomLuckyRegistration::register();
    }

    /**
     * A normal gift inside an audio room or a live. `$room` is anything that has an id, a uid (its owner) and a type: the GiftRoom of the
     * GiftRooms port in the send, a Room model in a seeder or a test.
     *
     * feedsRankings is false in exactly one place: the demo economy seeder, which writes real rows on purpose but must not move the live
     * leaderboard.
     */
    public static function room(
        object $room,
        ?GiftSourceType $coinSource = null,
        bool $isPk = false,
        array $cpIds = [],
        bool $isPlay = false,
        bool $feedsRankings = true,
    ): GiftContext {
        return GiftContext::at(
            self::kindOf($room),
            (int) $room->id,
            ['roomowner_id' => (int) $room->uid],
            $coinSource ?? GiftSourceType::COINS,
            $isPlay,
            $isPk,
            $cpIds,
            true,
            $feedsRankings,
            null,
        );
    }

    /** The lucky-gift engine paying out a host share: the total is not clamped to the list price and the normal leaderboards are not fed. */
    public static function luckyRoom(
        object $room,
        string $batchKey,
        bool $isPk = false,
        array $cpIds = [],
    ): GiftContext {
        return GiftContext::at(
            self::kindOf($room),
            (int) $room->id,
            ['roomowner_id' => (int) $room->uid],
            GiftSourceType::COINS,
            false,
            $isPk,
            $cpIds,
            false,
            false,
            $batchKey !== '' ? $batchKey : null,
        );
    }

    private static function kindOf(object $room): string
    {
        return $room->type === 'audio' ? self::KIND_AUDIO : self::KIND_LIVE;
    }
}
