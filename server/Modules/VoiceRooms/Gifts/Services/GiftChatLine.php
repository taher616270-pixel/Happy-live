<?php

namespace Modules\VoiceRooms\Gifts\Services;

use Modules\Gifts\Services\LevelImageByAmount;

use App\Helpers\Common;
use App\Support\UserPayload;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * The gift announcement as it travels on the room chat wire.
 *
 * The sentence is a PROTOCOL, not display text: the client parses it
 * (`gift_chat_line.dart`, GiftChatLine._arabic) and localizes it on the way to
 * the screen. Wording, order and separators are frozen; only the numbers and
 * the recipient slot change. It is deliberately NOT built with __() — the
 * translation is done by the READER, in the reader's language. Building it in
 * the SENDER's locale (what api.sendGift/api.value/api.to did) put Turkish or
 * Indonesian words on a wire that only knows Arabic and English, and every
 * reader then saw the raw untranslatable sentence.
 *
 * It is also the ONLY thing that makes a paid gift show up in the comments, so
 * it is published by the server on the same after-commit frame job as the
 * animation: a client that dies right after the debit no longer swallows it,
 * and a client that never paid can no longer author one.
 */
final class GiftChatLine
{
    /**
     * What the recipient slot carries when a gift went to everyone on the
     * stage/mics. The client renders it as "all seats" in the reader's
     * language (`GiftChatLine.wholeRoomSentinel`); it is a sentinel, not a name.
     */
    public const WHOLE_ROOM = 'الغرفة';

    /** 5 minutes: chrome only changes when the sender equips a ware or a VIP. */
    private const CHROME_TTL_SECONDS = 300;

    /**
     * @param  int  $count       units x receivers — what the sender actually paid for
     * @param  int  $totalPrice  price x count — what actually left the wallet
     */
    public static function text(int $count, int $totalPrice, string $to): string
    {
        $to = trim($to);
        if ($to === '') {
            $to = self::WHOLE_ROOM;
        }

        return "{$count} x ارسل هدية قيمتها {$totalPrice} الى {$to}";
    }

    /**
     * Who the line says it went to: the single receiver's name, the names of
     * the receivers a live sender picked, or the whole-room sentinel.
     *
     * @param  \Illuminate\Support\Collection|\Illuminate\Database\Eloquent\Collection  $receivedUsers
     */
    public static function recipientSlot(?string $roomType, array $receiversIds, $receivedUsers): string
    {
        if (count($receiversIds) <= 1) {
            return (string) ($receivedUsers->first()->name ?? '');
        }

        // An audio room's multi-receiver send is a "to the room" send and has
        // always read that way; a live sender picks named guests off the stage
        // and the line has always listed them.
        if ($roomType === 'audio') {
            return self::WHOLE_ROOM;
        }

        return $receivedUsers->pluck('name')->filter()->implode(' , ');
    }

    /**
     * The `roomChat` data frame — the ONLY shape the chat kits render
     * (UTDChatController reads data['roomChat']); a `messageContent` envelope
     * never reaches chat.
     */
    public static function frame(string $messageId, User $sender, string $text, array $userData): string
    {
        return json_encode(['roomChat' => [
            'message'      => 'chatMessage',
            'senderUserId' => (string) $sender->id,
            'senderName'   => (string) ($sender->name ?? ''),
            'text'         => $text,
            'timestamp'    => now()->getTimestampMs(),
            'messageID'    => $messageId,
            'userData'     => $userData,
        ]], JSON_UNESCAPED_UNICODE);
    }

    /**
     * The chat row's decoration for the sender — the exact keys the message
     * renderers read (messages_view.dart / live_messages_view.dart). The client
     * used to fill these from its own MyDataModel; the server now has to ship
     * them, because it is the one writing the line.
     *
     * Cached per sender: resolving them costs a packs+ware read and two level
     * lookups, and this runs on the gift hot path.
     */
    public static function senderChrome(User $sender, Gift $gift): array
    {
        $chrome = Cache::remember(
            "gift_chat_chrome_{$sender->id}",
            self::CHROME_TTL_SECONDS,
            static function () use ($sender): array {
                // what the sender wears in the chat (bubble, VIP icon, coloured name): the bag answers through the user payload;
                // without the bag the line is drawn plain
                $worn = UserPayload::value($sender, 'chat_decor', $sender, []);

                return [
                    'img'  => (string) (\App\Support\Avatar::of($sender) ?? ''),
                    'bu'   => (string) ($worn['bu'] ?? ''),
                    'buId' => (string) ($worn['buId'] ?? ''),
                    'sL'   => (string) (LevelImageByAmount::find($sender->total_sender_level)->img ?? ''),
                    'rL'   => (string) (LevelImageByAmount::find($sender->total_received_level)->img ?? ''),
                    'v'    => (string) ($worn['v'] ?? ''),
                    'c'    => (string) ($worn['c'] ?? ''),
                ];
            },
        );

        // Not cached: they belong to this send, not to the sender. The tabbed
        // views classify a line into the هدية tab on them.
        return $chrome + [
            'giftImage' => (string) ($gift->img ?? ''),
            'giftName'  => (string) ($gift->name ?? ''),
            'type'      => 'gift',
        ];
    }
}
