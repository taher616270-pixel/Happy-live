<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Gifts\Lucky;

use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Support\Facades\Log;
use Modules\Gifts\Entities\Gift;
use Modules\LuckyGifts\Contracts\LuckyPlace;
use Modules\LuckyGifts\Contracts\TellsLuckyResult;
use Modules\LuckyGifts\Support\LuckyHistory;
use Modules\LuckyGifts\Support\LuckySettled;
use Modules\LuckyGifts\Support\LuckyTarget;
use Modules\VoiceRooms\Support\RoomData;
use Modules\VoiceRooms\Gifts\Events\RoomCharismaCredited;
use Modules\VoiceRooms\Gifts\Events\RoomGiftCounted;
use Modules\VoiceRooms\Gifts\Support\GiftRoom;
use Modules\VoiceRooms\Gifts\Support\GiftRooms;
use Modules\VoiceRooms\Gifts\Support\RoomGiftContext;

/**
 * An audio room or a live as a place a lucky gift is sent at: everything the lucky gifts used to do for a room by name is done here, for the
 * lucky gifts, which now know a place only as a kind and an id ({@see LuckyPlace}).
 *
 * The table the room is looked up in (the rooms' or the lives') is the one the sender named when he sent ($tableKind of the instance
 * registered under the kind he named); the kind the gift is BOOKED under is the room's own type (an audio room: room_audio, anything else:
 * room_live), exactly as a normal gift in the room books it. The two can differ, so the table travels in the snapshot ('table').
 */
final class RoomLuckyPlace implements LuckyPlace, TellsLuckyResult
{
    public function __construct(private readonly string $tableKind)
    {
    }

    public function find(?int $ownerId, ?int $id, array $receiverIds): ?LuckyTarget
    {
        $rooms = app(GiftRooms::class);
        $room = $ownerId !== null
            ? $rooms->findWithMics($ownerId, null, $this->tableKind)
            : $rooms->findWithMics(null, $id, $this->tableKind);
        if (! $room) {
            return null;
        }

        return new LuckyTarget(
            id: $room->id,
            ownerId: $room->uid,
            positions: $room->micPositions,
            total: $room->sessionString(),
            audience: 'الغرفة',
            handle: $room,
            kind: $room->type === 'audio' ? RoomGiftContext::KIND_AUDIO : RoomGiftContext::KIND_LIVE,
        );
    }

    public function capture(LuckyTarget $target): array
    {
        /** @var GiftRoom $room */
        $room = $target->handle;
        // The PK battle at the moment of the send. ProcessLuckyGiftPostJob retries for up to a day, so a battle active AT SEND may have ended
        // and a new one started by the time the job runs: freezing the id here lets the job refuse to score a gift into a battle it was never
        // part of. null is a real answer (no battle at send), not "not captured": the key's presence is what tells a snapshot taken after
        // this fix from one taken before it. pk_battle_evidence (a battle exists at all) and pk_battle_id (a send-time-fresh id worth trusting
        // outright) are captured separately: a null id does not mean "no battle".
        [$hasBattle, $battleId] = UserPayload::value(null, 'pk_battle_for_gift', $room->id, [false, null]);

        return [
            'table' => $room->kind,
            'type' => $room->type,
            'charisma' => $room->charismaOn,
            'last_pk' => $room->lastPk(),
            'pk_battle_id' => $battleId,
            'pk_battle_evidence' => $hasBattle,
        ];
    }

    public function history(int $id, array $snapshot): ?LuckyHistory
    {
        $room = app(GiftRooms::class)->findForHistory($id, $this->tableOf($snapshot));
        if (! $room) {
            return null;
        }

        // The battle check reads the send-time snapshot, not a live lookup: the history job runs behind a job that retries for a day, so the
        // battle active AT SEND may have ended (it still counts as "sent during a PK") or a different one may have started (it must not).
        // A snapshot without the key is a payload from before the capture existed: it keeps the old live lookup.
        $captured = array_key_exists('pk_battle_id', $snapshot);
        $hadBattleAtSend = $captured
            ? (bool) ($snapshot['pk_battle_evidence'] ?? (($snapshot['pk_battle_id'] ?? null) !== null))
            : UserPayload::value(null, 'pk_active_battle', (int) $room->id, null) !== null;

        return new LuckyHistory(['roomowner_id' => (int) $room->uid], $room->inPk() || $hadBattleAtSend);
    }

    public function hostCut(int $id, array $snapshot, int $senderId, float $coins): void
    {
        app(GiftRooms::class)->creditTopUser($id, $senderId, $coins, $this->tableOf($snapshot));
    }

    public function settled(LuckySettled $facts): void
    {
        $p = $facts->payload;
        $snapshot = (array) ($p['place_snapshot'] ?? []);
        $table = $this->tableOf($snapshot);
        $roomId = $facts->placeId;
        $userId = $facts->senderId;
        $receiversIds = $facts->receiverIds;
        $receiverCutMap = (array) ($p['receiver_cut_map'] ?? []);
        $coinsForReceiver = (int) ($p['coins_for_receiver'] ?? 0);
        $totalPrice = (float) ($p['total_price'] ?? 0);
        $hostPercentage = (float) ($p['host_percentage'] ?? 0);
        $session = $p['place_session'] ?? 0;

        if ($session > 0) {
            try {
                app(GiftRooms::class)->incrementSession($roomId, $session, $table);
            } catch (\Throwable $e) {
                Log::warning('Failed to update room session', ['room_id' => $roomId, 'error' => $e->getMessage()]);
            }
        }

        try {
            // PK attribution PER AMOUNT GROUP: each receiver's meter is incremented by THEIR OWN cut, never the aggregate of the whole send.
            // PK keeps the legacy integer map + >1 gate and rides dispatchRoomsRedis.
            if (! empty($snapshot['last_pk']) && $userId) {
                foreach (self::groupReceiverCuts($receiverCutMap, $receiversIds, $coinsForReceiver) as $amount => $ids) {
                    if ($amount <= 1) {
                        continue;
                    }
                    dispatchRoomsRedis($roomId, $userId, $amount, $ids, 'pk');
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch rooms redis broadcast', ['room_id' => $roomId, 'error' => $e->getMessage()]);
        }

        // Stream-battle PK score (host-vs-host). Points = coinsForReceiver, what actually reached the host: a lucky gift's PK score is the
        // receiver's payout, not the sender's list price (owner decision 2026-09-29).
        try {
            if ($userId && $coinsForReceiver > 0) {
                [$shouldDispatch, $battleId] = $this->sendTimeBattleDecision($roomId, $snapshot);
                if ($shouldDispatch) {
                    $sender = User::with('profile')->find($userId);

                    UserPayload::value(null, 'pk_dispatch_score', [
                        $roomId,
                        $coinsForReceiver,
                        $facts->jobIdentifier,
                        $sender ? (string) $sender->id : null,
                        $sender?->name ?: null,
                        \App\Support\Avatar::of($sender) ? getImagePath(\App\Support\Avatar::of($sender)) : null,
                        // Null here (stale send-time evidence with no trustworthy id, or an id that has since aged out) is deliberate: the
                        // queued job resolves/recovers the id itself instead of silently dropping a battle this gift really was sent during.
                        $battleId,
                        // when $battleId is null the job resolves WHATEVER battle runs in this room at execution time, up to a day later:
                        // sent_at lets it reject a battle that started AFTER this gift was sent.
                        (int) ($p['sent_at'] ?? time()),
                        // score the side the receiver actually stands on if that receiver owns the OTHER battle room outright
                        array_map('strval', $receiversIds),
                    ], null);
                }
            }
        } catch (\Throwable $e) {
            Log::error('Failed to dispatch lucky gift PK battle score', ['room_id' => $roomId, 'error' => $e->getMessage()]);
        }

        // SERVER-AUTHORITATIVE CHARISMA: the backend owns the per-room, per-receiver cumulative total and ships the resulting TOTAL inside the
        // in-room frame; the client only renders. The increment is the EVAL-realized integer cut of each receiver.
        if (! empty($snapshot['charisma']) && ! empty($receiverCutMap)) {
            try {
                $byReceiver = [];
                foreach ($receiverCutMap as $rid => $cut) {
                    $cut = (int) $cut;
                    if ($cut > 0) {
                        $byReceiver[(int) $rid] = $cut;
                    }
                }
                if (! empty($byReceiver)) {
                    event($charisma = new RoomCharismaCredited($roomId, $byReceiver));
                    $totalsOut = [];
                    foreach ($charisma->totals as $rid => $total) {
                        $totalsOut[(string) $rid] = $total;
                    }
                    if (! empty($totalsOut)) {
                        RoomData::sendToStream('SendCustomCommand', $roomId, $userId, json_encode([
                            'messageContent' => [
                                'message' => 'showGifts',
                                'send_id' => $userId,
                                'receiver_charisma_totals' => $totalsOut,
                            ],
                        ], JSON_UNESCAPED_UNICODE));
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('lucky server-authoritative charisma frame publish failed (best-effort)', ['room_id' => $roomId, 'error' => $e->getMessage()]);
            }
        }

        // Room boom is a voice-room feature (owner decision #7, 2026-09-29): gated on the room's own type so a lucky gift sent during a stream
        // never opens a room-boom transaction at all.
        if (($snapshot['type'] ?? null) === 'audio' && $totalPrice > 0) {
            try {
                // the room-boom add-on listens: with the boom on the host cut feeds the boom cycle, with it off the plain daily total
                event(new RoomGiftCounted($roomId, 'audio', $userId, $coinsForReceiver > 0 ? $coinsForReceiver : (int) round($totalPrice * $hostPercentage)));
            } catch (\Throwable $e) {
                Log::warning('Failed to process room boom in the lucky aftermath', ['error' => $e->getMessage(), 'room_id' => $roomId]);
            }
            try {
                // total_price is the FULL standing deduction of the combo: multiplying it by count again would over-credit room XP.
                app(GiftRooms::class)->levelUp($roomId, $totalPrice, $table);
            } catch (\Throwable $e) {
                Log::warning('Failed to upgrade room level in the lucky aftermath', ['error' => $e->getMessage(), 'room_id' => $roomId]);
            }
        }
    }

    public function announce(LuckyTarget $target, User $sender, array $win): void
    {
        /** @var GiftRoom $room */
        $room = $target->handle;
        /** @var Gift $gift */
        $gift = $win['gift'];
        $coins = (int) ceil((float) $win['coins']);

        $banner = [
            'messageContent' => [
                'msg' => 'SHBL',
                'event' => 'win.lucky.gift.event',
                'uid' => $sender->id,
                'uImg' => \App\Support\Avatar::of($sender) ?? '',
                'gImg' => @$gift->img ?? '',
                'ownerId' => $room->uid ?: 0,
                'uName' => $sender->name ?? '',
                'per' => $coins,
                'isPass' => $room->passwordSet,
                'gNum' => $win['percentage'],
                'gift_price' => $gift->price,
                'place_id' => $room->id,
                'room_name' => $room->name ?: '',
                'room_cover' => $room->cover,
                'room_background' => $room->background(),
                'room_mode' => $room->mode,
                'room_uid' => $room->ownerUid() ?: 0,
                'room_owner_id' => $room->uid ?: 0,
                'is_password' => $room->hasPassword,
                'room_type' => $room->type,
                // Unique per-win id so the client keys each banner distinctly and never merges two separate wins (inside + outside).
                'win_id' => $win['win_id'],
            ],
        ];
        // Banner/sound trigger = COIN win value >= the admin threshold (lucky_gift_coins), NOT the multiplier band: the panel threshold is the
        // single source of truth for what is "big enough" to broadcast.
        $threshold = (int) (\App\Helpers\Common::getSettingsValue('lucky_gift_coins') ?: 2000);
        if ($coins < $threshold) {
            return;
        }
        // Global (outside-room) banner -> Ticker, fired DIRECTLY (ShouldBroadcastNow): the same reliability class as the gift banner.
        // the ticker is readable by everybody: a public room only (the in-room banner below reaches the people inside either way)
        if (\Modules\VoiceRooms\Support\PublicRoomAnnouncement::allowsGiftRoom($room)) {
            event(new \App\Events\Ticker($banner));
        }

        // In-room banner for everyone in the room, through the same stream shim the win animation uses.
        $inRoom = $banner;
        $inRoom['messageContent']['message'] = 'win.lucky.gift.event';
        RoomData::sendToStream('SendCustomCommand', $room->id, (int) $sender->id, json_encode($inRoom));
    }

    /**
     * The result of a send, told to the people IN the room through the stream (the same shim as the in-room win banner). Not a public
     * broadcast: nothing here goes to the app-wide ticker, so {@see \Modules\VoiceRooms\Support\PublicRoomAnnouncement} has nothing to decide.
     * The numbers are the engine's (the sender's phone does not speak for them). `senderId` stays on the frame because the clients key their
     * win line by it.
     */
    public function tellResult(LuckyTarget $target, User $sender, array $result): void
    {
        /** @var GiftRoom $room */
        $room = $target->handle;
        /** @var Gift $gift */
        $gift = $result['gift'];
        // `rejectClientFrames` is the panel switch: an app that reads it stops listening to a member who publishes the same result
        $common = ['senderId' => (string) $sender->id, 'win_id' => $result['win_id'], 'rejectClientFrames' => (bool) ($result['reject_client_frames'] ?? false)];

        $image = \App\Support\Avatar::of($sender) ?? '';
        $numbers = ['winTimes' => (int) $result['win_times'], 'winCoins' => (int) $result['win_coins']];
        $names = ['senderName' => $sender->name ?? '', 'giftName' => \App\Support\LocalizedText::of($gift, 'name')];

        // The result of every win: the apps read the receiver's banner total and the win line of the chat from it. The two frames after it
        // are the ones an older app already understands (the winner banner of a win of 50 times or more, and the win sound).
        $frames = [[
            'message' => 'lucky_gift_result',
            'senderImage' => $image,
            'giftImage' => (string) ($gift->img ?? ''),
            'receiverName' => (string) ($result['receiver_name'] ?? ''),
            'receiversId' => array_values(array_map('strval', (array) ($result['receivers_ids'] ?? []))),
        ] + $numbers + $names + $common];
        if ((int) $result['win_times'] >= 50) {
            $frames[] = ['message' => 'lucky_gift_winner', 'winnerImage' => $image] + $numbers + $names + $common;
        }
        if (! empty($result['sound'])) {
            $frames[] = ['message' => 'play_lucky_gift_winner_sound'] + $common;
        }

        foreach ($frames as $content) {
            RoomData::sendToStream('SendCustomCommand', $room->id, (int) $sender->id, json_encode(['messageContent' => $content], JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * Whether to dispatch the PK score job at all, and with which known battle id, decided from the send-time snapshot.
     * pk_battle_evidence (a battle exists, even a stale-local-row one with no trustworthy id yet) and pk_battle_id (a SPECIFIC, send-time-fresh
     * id) are different signals:
     *   - the id was null AT SEND (stale-row-only evidence): dispatch WITHOUT an id; the job falls through to its own lookup/recovery.
     *   - the id was a real id AT SEND but is gone now (ended, or aged out): do NOT dispatch; falling back to a live lookup would score whatever
     *     NEW battle now occupies the room.
     * A snapshot with no `pk_battle_id` key at all keeps the old live-lookup behaviour.
     *
     * @return array{0: bool, 1: ?int} [shouldDispatch, battleId]
     */
    private function sendTimeBattleDecision(int $roomId, array $snapshot): array
    {
        if (! array_key_exists('pk_battle_id', $snapshot)) {
            $battleId = UserPayload::value(null, 'pk_active_battle', $roomId, null);

            return [$battleId !== null, $battleId];
        }
        $captured = $snapshot['pk_battle_id'];
        if ($captured === null) {
            return [(bool) ($snapshot['pk_battle_evidence'] ?? false), null];
        }
        $battleId = UserPayload::value(null, 'pk_battle_by_id', (int) $captured, null);

        return [$battleId !== null, $battleId];
    }

    /**
     * Group receivers by their own accumulated cut. Pure. Falls back to an EQUAL split of the aggregate when no map exists.
     *
     * @return array<int, int[]> [amount => receiverIds]
     */
    public static function groupReceiverCuts(array $receiverCutMap, array $receiversIds, int $aggregate): array
    {
        if (! empty($receiverCutMap)) {
            $byAmount = [];
            foreach ($receiverCutMap as $rid => $amount) {
                $amount = (int) $amount;
                if ($amount > 0) {
                    $byAmount[$amount][] = (int) $rid;
                }
            }
            ksort($byAmount);

            return $byAmount;
        }

        $n = count($receiversIds);
        if ($n === 0 || $aggregate <= 0) {
            return [];
        }
        $each = intdiv($aggregate, $n);

        return $each > 0 ? [$each => array_map('intval', $receiversIds)] : [];
    }

    private function tableOf(array $snapshot): string
    {
        return (string) ($snapshot['table'] ?? $this->tableKind);
    }
}
