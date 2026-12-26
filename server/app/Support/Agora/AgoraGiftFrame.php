<?php

namespace App\Support\Agora;

use App\Events\AgoraRoomEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The paid gift's in-room frame on the Agora layer. On the UTD layer the
 * signed module publishes `showGifts` through the stream engine after the
 * debit commits; the same committed send fires the gifts' GiftSent event,
 * which the base hears here and mirrors onto the room's Agora channel with
 * the same fields the clients already render. Nothing is charged or
 * credited here — the ledger already happened — and a member can never
 * forge this frame (the data endpoint refuses showGifts/showBanner).
 */
final class AgoraGiftFrame
{
    public static function onGiftSent(object $sent): void
    {
        try {
            if (($sent->kind ?? null) !== 'room_audio') {
                return;
            }
            if (!config('agora.app_id') || !config('agora.app_certificate')) {
                return;
            }
            $roomId = (int) $sent->placeId;
            $senderId = (int) $sent->senderId;
            $gift = Schema::hasTable('gifts')
                ? DB::table('gifts')->where('id', (int) $sent->giftId)->first()
                : null;
            if ($gift === null) {
                return;
            }
            $sender = DB::table('users')->where('id', $senderId)->first(['id', 'coin_balance']);
            $room = DB::table('rooms')->where('id', $roomId)->first();
            $session = $room !== null && isset($room->session) ? $room->session : 0;
            $total = $sent->total;
            // Normalize the animation type the way the app's player reads
            // it: lower-case, and from the file extension when the row's
            // type is missing or unknown (an SVGA typed null drew still).
            $showGift = ($gift->show_img ?? null) ?: ($gift->show_img2 ?? null);
            $giftType = strtolower(trim((string) ($gift->image_type ?? '')));
            if (! in_array($giftType, ['mp4', 'svga', 'zz', 'zzz', 'vap', 'alpha'], true)) {
                $ext = strtolower(pathinfo(parse_url((string) $showGift, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
                $giftType = in_array($ext, ['svga', 'zz', 'zzz', 'mp4'], true) ? $ext : $giftType;
            }
            $frame = [
                'messageContent' => [
                    'message' => 'showGifts',
                    'frame_id' => (string) Str::uuid(),
                    // the send's own key, so the sender does not draw twice
                    'client_nonce' => is_string($sent->batchKey ?? null) ? $sent->batchKey : null,
                    'send_id' => $senderId,
                    'receiver_id' => array_values(array_map('strval', $sent->receiverIds ?? [])),
                    'coins' => (string) ($sender->coin_balance ?? ''),
                    'type' => $giftType !== '' ? $giftType : null,
                    'showGift' => $showGift,
                    'gift_price' => function_exists('numToString') ? numToString($session) : (string) $session,
                    'room_rank' => function_exists('numToString') ? numToString($session) : (string) $session,
                    'userGiftTP' => (int) $total,
                    'giftImg' => $gift->img ?? null,
                    'gift_id' => (int) $gift->id,
                    'num_gift' => (int) ($sent->number ?? 1),
                    'plural' => count($sent->receiverIds ?? []) > 1,
                ],
            ];
            event(new AgoraRoomEvent($roomId, [
                'kind' => 'data',
                'server' => true,
                'sender_id' => (string) $senderId,
                'target_user_id' => null,
                'frame' => $frame,
            ]));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('agora gift frame failed: ' . $e->getMessage());
        }
    }
}
