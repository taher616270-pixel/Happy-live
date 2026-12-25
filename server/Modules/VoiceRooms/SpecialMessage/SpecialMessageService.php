<?php

namespace Modules\VoiceRooms\SpecialMessage;

use App\Helpers\Common;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Jobs\AllOpeningRoomsZegoRequest;
use Modules\VoiceRooms\Jobs\SendRoomDataJob;
use Modules\VoiceRooms\Support\PublicRoomAnnouncement;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinDebit;

/**
 * The paid special message of a room: a part of the rooms, the broadcast has its own.
 *
 * Charged BEFORE anything is broadcast, through the wallet's one debit (CoinDebit: a conditional UPDATE ... WHERE coin_balance >= ?, the ledger
 * line claimed first under a per-send key). A refused spend throws NotInfMoneyException before any job is dispatched, so a refused message never
 * goes out and a message that goes out was always paid. The broadcast jobs are queued only AFTER the charge commits (afterCommit), so a charge
 * that rolls back never flies a message.
 *
 * The send key: an app that sends `Idempotency-Key` gets one charge and one broadcast for one key, however often the same request is repeated
 * (a retry after a timeout). The key is made of the client's key, the room and the text, so the same client key with another text or room is
 * another message. A request without the header keeps one key per request (older apps).
 *
 * Delivery: it flies in every room, every broadcast and every other screen of the app, through the app-wide public Pusher channel
 * (`ticker`), not through the engine. The message of a room with a password or a room its owner hides never leaves that room: no
 * ticker at all, only the room's own frame on the engine, to the people inside it.
 */
class SpecialMessageService
{
    public const DEFAULT_PRICE = 50;

    public static function price(): int
    {
        return (int) (Common::getConf('special_message_coin') ?? self::DEFAULT_PRICE);
    }

    /**
     * @throws \Modules\Wallet\Exceptions\NotInfMoneyException
     */
    public function send(User $user, array $data, ?string $clientKey = null): void
    {
        $price = self::price();
        $key = 'special_message:' . $user->id . ':'
            . ($clientKey === null ? (string) Str::uuid() : sha1($data['room_id'] . '|' . $data['message'] . '|' . $clientKey));

        DB::transaction(function () use ($user, $data, $price, $key) {
            // A free message (special_message_coin = 0) is a configuration, not a refusal: CoinDebit refuses a charge below one coin.
            if ($price >= 1) {
                $debit = CoinDebit::charge($user, $price, UserCoinLogType::SPECIAL_MESSAGE, $key, 'Special Message');
                if ($debit->replayed) {
                    // the same send was already paid and already went out: nothing is charged and nothing flies again
                    return;
                }
            }

            $this->broadcast($user, $data);
        });
    }

    /** the payload: the sender and his text, and the room's card (the ticker carries only a room that may be announced) */
    public static function payload(User $user, string $message, ?Room $room): array
    {
        $content = [
            'msg' => 'specialMessage',
            'event' => 'room.comment.event',
            'uId' => $user->id,
            'umsg' => $message,
            // the sender's public name and picture travel with it: every open app gets it at once, and none of them asks the server who sent it
            'sender' => [
                'name' => (string) ($user->name ?? ''),
                'image' => ($avatar = \App\Support\Avatar::of($user)) !== null ? (string) getImagePath($avatar) : '',
            ],
        ];
        if ($room !== null) {
            $content += [
                'oid' => $room->uid,
                'ps' => (bool) $room->room_pass,
                'room' => [
                    'id' => $room->id,
                    'name' => $room->room_name ?? '',
                    'cover' => $room->room_cover ?? '',
                    'background' => $room->final_room_image ?? '',
                    'mode' => $room->mode ?? 0,
                    'stream_type' => $room->is_live ?? false,
                    // the room's rank: what was sent in the room this month, the figure beside the cup (the voice rooms' RoomRank)
                    'gift_price' => (float) \Modules\VoiceRooms\Gifts\Support\RoomRank::value((int) $room->id),
                    'owner' => [
                        'id' => $room->owner->id ?? 0,
                        'uid' => $room->owner->uid ?? 0,
                    ],
                    'room_type' => $room->type,
                ],
            ];
        }

        return ['messageContent' => $content];
    }

    private function broadcast(User $user, array $data): void
    {
        $room = Room::query()->find($data['room_id']);
        $payload = self::payload($user, (string) $data['message'], $room);

        if (PublicRoomAnnouncement::allowsRoom($room)) {
            dispatchJobToQueue((new AllOpeningRoomsZegoRequest(json_encode($payload), $user->id, $data['room_id']))->afterCommit(), 'heavyProcessing');

            return;
        }

        // a password or a hidden room: inside that room only, on its own frame
        $payload['messageContent']['message'] = 'specialMessage';
        dispatchRoomFrame((new SendRoomDataJob((int) $data['room_id'], (int) $user->id, [json_encode($payload)]))->afterCommit());
    }
}
