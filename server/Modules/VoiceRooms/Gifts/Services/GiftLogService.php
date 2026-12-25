<?php

namespace Modules\VoiceRooms\Gifts\Services;

use Modules\VoiceRooms\Gifts\Support\RoomGiftContext;
use Modules\Gifts\Services\GiftContext;
use Modules\Gifts\Services\GiftPayment;
use Modules\Gifts\Services\SendGiftService;
use Modules\Gifts\Services\UpdateUserWhenSendGift;


use Modules\VoiceRooms\Gifts\Events\RoomCharismaCredited;
use Modules\VoiceRooms\Gifts\Events\RoomGiftCounted;
use Modules\VoiceRooms\Gifts\Events\RoomGiftSent;
use App\Models\User;
use App\Helpers\CacheHelper;
use Modules\VoiceRooms\Gifts\Support\GiftRoom;
use Modules\VoiceRooms\Gifts\Support\GiftRooms;
use Modules\VoiceRooms\Gifts\Events\GiftBannerEvent;
use Modules\VoiceRooms\Gifts\DTO\ReceiverGiftDTO;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Gifts\Repositories\GiftRepository;
use App\Domain\Repositories\UserRepository;
use Illuminate\Database\Eloquent\Collection;


class GiftLogService
{

    public function __construct(
        private readonly GiftRepository $giftRepository,
        private readonly GiftRooms $rooms,
        private readonly UserRepository $UserRepository,
    ) {}


    /**
     * @throws \Throwable
     */
    public function sendGift($request, UpdateUserWhenSendGift $updateUserWhenSendGift)
    {
        return DB::transaction(function () use ($request, $updateUserWhenSendGift) {
            // room_id 1
            // owner id 1
            $data = $request;
            $user = $request->user();
            // getAvatarAttribute() runs $this->profile()->first() — a fresh
            // SELECT on every access, not the loaded relation. Pre-loading
            // here means the PK sender-avatar read further down (this
            // service's hottest write path) reuses this one query instead of
            // firing its own inside the money transaction.
            $user->loadMissing('profile');
            $userId = $user->id;
            $ownerId = @$data['owner_id'];
            $roomId = @$data['place_id'];
            // the request carries it as text; every port the send calls (the couples') takes a number
            $giftId = (int) $data['id'];
            $number = $data['num'];
            $type = $data['type'];


            $gift = \Illuminate\Support\Facades\Cache::remember("gift_{$giftId}", 3600, function () use ($giftId) {
                return $this->giftRepository->findById($giftId);
            });
            if (!$gift)
                return throw new \Exception('Gift does not exist or has been removed');

            // Lucky gifts (type 6) must NEVER ride the normal gift path: this path
            // credits receivers with normal-gift percentage semantics (no draw, no
            // engine receiver cut) — a lucky id sent here pays receivers far more
            // than the configured cut. Lucky goes through the lucky engine only.
            if ((int) $gift->type === 6) {
                throw new \Exception(__('gifts::api_responses.giftNotFound'));
            }

            // receivers ids
            // each receiver once: "5,5" is ONE receiver, charged once (the count is the price multiplier below)
            $receiversIds = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $data['toUid'])))));
            $numberOfGift = $number * count($receiversIds);
            $totalPrice = $gift->price * $numberOfGift;
            $totalPriceForOnlyReceiver = $gift->price * $number;
            // if user didn't have inf coins throw exception
            $payment = new GiftPayment($updateUserWhenSendGift);
            $payment->assertAffordable($user, $gift, $type, $numberOfGift, $totalPrice);

            // Get Room Data
            // what the number names: an audio room (default) or a live stream - the sender says so, the number alone never decides
            $kind = (@$data['target'] ?? 'room') === 'stream' ? GiftRooms::KIND_LIVE : GiftRooms::KIND_ROOM;
            $room = isset($ownerId)
                ? $this->rooms->find((int) $ownerId, null, $kind)
                : $this->rooms->find(null, $roomId === null ? null : (int) $roomId, $kind);

            // Validation if no room
            if (!$room)
                throw new \Exception('room does not exist');

            // validation if this gift vip < user vip then throw Exception
            /** @var User $user*/
            $payment->assertVipAllowed($user, $gift, $type, $numberOfGift);

            // get received users data
            $receivedUsers = $this->UserRepository->getUsers($receiversIds);

            // every id of toUid must be a real user BEFORE the charge: an id that is nobody would be charged for and never receive the gift
            if ($receiversIds === [] || $receivedUsers->pluck('id')->map(fn ($id) => (int) $id)->unique()->count() !== count($receiversIds)) {
                throw new \Modules\Gifts\Exceptions\GiftNotSendableException(__('gifts::api.gift_no_receiver'));
            }

            // A banned account earns nothing while the ban stands (coins to a banned owner would still
            // accrue to the payout). Account-level, so it holds whatever phone the sender is on.
            $banGuard = app(\App\Services\BanGuard::class);
            foreach ($receivedUsers as $receiver) {
                if ($receiver->uid !== null && $banGuard->accountBanned((string) $receiver->uid)) {
                    throw new \Modules\Gifts\Exceptions\GiftNotSendableException(__('gifts::api.gift_receiver_banned'));
                }
            }

            //decrement the user coins
            $sourceType = $payment->charge($user, $gift, $type, $numberOfGift, $totalPrice);

            //increase room session
            $this->rooms->addSession($room, $totalPrice);

            if (is_array($receiversIds) && count($receiversIds) > 1) {
                $to = $room->type == "audio" ? 'الغرفة' : __('live');
            } else {
                $to = @$receivedUsers->first()->name;
            }

            $sendGiftServices = new SendGiftService();


            $cpIds = [];
            $level = DB::transactionLevel();
            try {
                // ONE savepoint for the whole call: the couples credit every receiver or none (the first receiver's credit used to stay written when the second threw)
                $cpIds = DB::transaction(fn () => \App\Support\FeatureCalls::call('couples.credit_sent_gift', [], $user, $receivedUsers, $giftId, $totalPriceForOnlyReceiver, false));
            } catch (\Throwable $e) {
                // the database may have killed the whole transaction (a deadlock victim, a lost connection): the debit went with it, so a send
                // that went on would credit and log in autocommit and never be charged. PDO::inTransaction() alone does not see it: after a
                // real deadlock (Laravel's DeadlockException) or a dead connection (the level drops to 0) it still answers true.
                if ($level > 0 && ($e instanceof \PDOException || DB::transactionLevel() < $level)) {
                    throw $e;
                }
                if (! DB::connection()->getPdo()->inTransaction()) {
                    throw $e;
                }
                // the couples are an add-on: a fault there never stops a paid gift (a TypeError is not an Exception: it used to leave as a 500 with nothing in the log).
                // Written down with who paid, who received and how much, so what the couples did not credit can be made good.
                \Log::warning('couples.credit_sent_gift failed during a room gift', [
                    'sender_id' => (int) $user->id,
                    'receiver_ids' => $receivedUsers->pluck('id')->map(fn ($id) => (int) $id)->all(),
                    'gift_id' => $giftId,
                    'price_per_receiver' => $totalPriceForOnlyReceiver,
                    'class' => get_class($e),
                    'error' => $e->getMessage(),
                ]);
            }

            // The room PK add-on scores the receivers' team when the room has a running PK: it listens to this event and queues its own
            // job after the commit (with an idempotency key fixed at dispatch time, see the listener).
            event(new RoomGiftSent($room, (int) $user->id, $receivedUsers->pluck('id')->toArray(), $gift->price * $number));

            // Charisma is SERVER-AUTHORITATIVE: the backend owns the per-room,
            // per-receiver cumulative total in Redis (the charisma add-on) and ships
            // the resulting TOTAL inside the gift frame + enter-room payload; the
            // client only renders. The increment is the RECEIVED value already
            // credited (gift->price * number per receiver — the same number used for
            // gift_logs giftPrice), so there is no parallel rate and no zero-share
            // drop. Gated by the room's charisma switch. PK still rides dispatchRoomsRedis
            // (block above), untouched.

            $realPrice = (int) ($number * $gift->price);

            $price = ceil($realPrice);

            // ONE decision — StreamPkBattles::resolveForGift() (the live PK add-on's
            // PkBattleService; Null without the add-on) — feeds BOTH the
            // pk flag below and the score dispatch after send().
            // This used to be two
            // independent active-battle calls (one here, one after
            // send()) that could resolve to different battles across the gap
            // between them, and neither one applied the engine-recovery/staleness
            // handling the OTHER kind of gift path (lucky) already had — see
            // resolveForGift()'s own doc comment for the full history.
            [$hasBattle, $activeBattleId] = \App\Support\UserPayload::value(null, 'pk_battle_for_gift', (int) $room->id, [false, null]);
            // shouldSpeculativelyRecover() is called ONLY here, where a true
            // answer is actually acted on below — see its own doc comment for
            // why a caller that would not dispatch on a true answer must
            // never call it (it would burn the shared 60s recovery token for
            // nothing).
            $shouldDispatchBattleScore = $hasBattle || \App\Support\UserPayload::value(null, 'pk_should_recover', (int) $room->id, false);

            // This flag covers BOTH kinds of PK this product has: the in-room
            // mic-team PK (Room::lastPk / lastPkSession) and a UTD-Stream
            // engine host-vs-host battle (pk_battles, a separate room-vs-room
            // feature — see PkBattleService). Every downstream reader (the
            // weekly PK event's leaderboard/reward command among them) treats
            // pk=1 as "sent during A battle", not "during this specific kind"
            // — a live stream battle was invisible here and silently starved
            // that leaderboard of every gift sent during one. If the two
            // kinds ever need telling apart, that needs its own column, not a
            // different meaning stuffed into this one.
            $pk = ($room->inPk() || $hasBattle) ? 1 : 0;
            $roomBoomKey = $sendGiftServices->send(
                RoomGiftContext::room($room, coinSource: $sourceType, isPk: (bool) $pk, cpIds: $cpIds),
                $gift,
                $number,
                $user,
                $receivedUsers,
                totalPrice: $price
            );

            // what the sender spent is the sender's wealth exp, once per send (the key is the send's batch key)
            $updateUserWhenSendGift->awardSent($user, (int) $totalPrice, $roomBoomKey);
            $updateUserWhenSendGift->recordSentMedal($user, (int) $totalPrice, (int) $gift->id);

            // PK battle scoring (UTD-Stream engine, host-vs-host — see
            // PkBattleService), kept off this transaction's critical path: the
            // resolution above is a handful of indexed queries at worst (same
            // cost class as the $room->lastPk lazy-load), the actual engine
            // POST always happens inside the queued job.
            // users.uid is NOT a display name — it is a random 7-digit
            // unsignedBigInteger drawn by UidGenerator::generate(),
            // so falling back to it is the exact "48 دعاك" id-as-name trap
            // this SendPkBattleScoreJob payload must never repeat. A nameless
            // sender is left out of the payload entirely (see
            // SendPkBattleScoreJob::handle / UtdStreamTrait::sendPkScore,
            // which drop null/empty fields), not substituted with a number.
            if ($shouldDispatchBattleScore) {
                $pkSenderId = (string) $user->id;
                $pkSenderName = $user->name ?: null;
                $pkSenderAvatar = \App\Support\Avatar::of($user) ? getImagePath(\App\Support\Avatar::of($user)) : null;
                $pkScoreSentAt = now()->getTimestamp();

                \App\Support\AfterCommit::guarded(function () use ($room, $totalPrice, $roomBoomKey, $pkSenderId, $pkSenderName, $pkSenderAvatar, $activeBattleId, $pkScoreSentAt, $receiversIds) {
                    \App\Support\UserPayload::value(null, 'pk_dispatch_score', [(int) $room->id, (int) $totalPrice, $roomBoomKey, $pkSenderId, $pkSenderName, $pkSenderAvatar, $activeBattleId, $pkScoreSentAt, $receiversIds], null);
                }, 'SendPkBattleScoreJob dispatch failed after a committed gift', ['room_id' => $room->id]);
            }

            // send() advanced the room's lifetime diamonds through the room-target add-on's own
            // UPDATE (the RoomGiftCredited event), so $room still carries the
            // total this request loaded. The gift frames below ship that figure
            // as the room's running total; without this re-read every viewer in
            // the room would watch a number that trails by one gift until they
            // re-enter.
            $this->rooms->refreshLifetime($room);
            // Room Rank counts a send after the commit that wrote it, so the counter does not hold this one yet: the frame carries what it will
            $room->lifetimeDiamonds += (int) round($price * $receivedUsers->count());

            $settings = CacheHelper::cacheSettings();
            /** @var Collection $rememberForever*/
            if (gettype($settings) !== 'array') {
                $settings = $settings->pluck('value', 'key')->toArray();
            }

            // The gift counts toward the room's daily gift total (the room boom is made of it). Room boom is a voice-room
            // feature: the room type travels with the event so the room-boom add-on
            // can skip a stream (single_live/multi_live) gift, which shares this exact sendGift() path, before it opens a transaction.
            event(new RoomGiftCounted((int) $room->id, (string) $room->type, (int) $userId, $totalPrice, $room));

            $updateUserWhenSendGift->updateUsers($price, $receiversIds, null, $roomBoomKey);

            // Invisible post-gift arithmetic: stays on heavyProcessing on purpose.
            // Nobody is watching these three land, so they must not share a pool
            // with the frame the sender IS watching (see dispatchRoomFrame below).
            // the families' part (their level and rank arithmetic); nothing happens without the families
            \App\Support\AfterCommit::guarded(function () use ($receivedUsers, $gift, $number) {
                \App\Support\FeatureCalls::call('family.gifts_received', null, $receivedUsers, $gift->price * $number);
            }, 'UpdateFamilyLevelJob dispatch failed after a committed gift');

            // the room's own jobs (its coins board, its level), queued after the commit by the rooms feature
            $this->rooms->giftSettled($room, (int) $userId, $totalPrice);
            $message = "  {$numberOfGift} x" . __('gifts::api.sendGift') . __("gifts::api.value") . "{$totalPrice} " . __('gifts::api.to') . "{$to}";



            $totalGiftPrice = $settings['total_gift_price'] ?? 2000;


            // ── In-room gift effects via UTD-Stream (restored after the legacy-provider removal
            // left the in-room send path commented out). Every gift plays its
            // animation for everyone in the room; gifts at/above the banner threshold
            // also show the in-room "expensive gift" banner. Published on a queue
            // worker (afterCommit) so the UTD-Stream HTTP call never sits on the gift
            // hot path, which is the busiest, most 504-sensitive endpoint. ──
            // Server-authoritative charisma: when charisma is ON, credit each
            // receiver's RECEIVED value (gift->price * number — the same number used
            // for gift_logs giftPrice) into the durable per-room Redis store and ship
            // the resulting per-receiver TOTAL inside the gift frame. The client
            // renders the carried total; it never accumulates. ALWAYS shipped when
            // charisma is on, even if a single increment is small.
            $receiverCharismaTotals = [];
            if ($room->charismaOn) {
                $receiverCharismaShare = (int) ($gift->price * $number);
                $byReceiver = [];
                foreach ($receiversIds as $rid) {
                    $byReceiver[(int) $rid] = $receiverCharismaShare;
                }
                event($charisma = new RoomCharismaCredited((int) $room->id, $byReceiver, ($nonce = self::clientNonce($request)) === null ? null : $userId . ':' . $nonce));
                foreach ($charisma->totals as $rid => $total) {
                    $receiverCharismaTotals[(string) $rid] = $total;
                }
            }

            // ---------------------------------------------------------------
            // THE gift frame. Not a copy of one the sender also publishes: since
            // the client stopped broadcasting its own `showGifts`, this is the
            // ONLY thing that makes a paid gift appear — for the receivers AND
            // for the sender, who now waits for it like everybody else. It is
            // built after charge() and published after commit, so nothing can be
            // drawn for a gift that was not paid for.
            //
            // Because the sender renders from THIS frame and no longer from its
            // own catalog row, the frame has to carry everything the client used
            // to fill in locally:
            //   frame_id     — the sender correlates its watchdog on it, every
            //                  client de-duplicates on it, and a lost render is
            //                  traceable from `failed_jobs` back to gift_logs.
            //                  It is also the only thing that tells this frame
            //                  apart from the charisma-only `showGifts` frames
            //                  (charisma reset, lucky credit), which carry no
            //                  gift and must never animate.
            //   receiver_id  — PK bars and the live per-guest counter.
            //   userGiftTP   — what each receiver is credited: price x number,
            //                  NOT x receivers. addGiftToPK/addGuestStageTouches
            //                  add this value once PER receiver.
            //   coins        — the sender's balance AFTER the debit, raw. Never
            //                  coins_string: the client parses this with
            //                  int.tryParse and an abbreviated "1.2K" reads as 0,
            //                  which locks the sender out of every next send.
            //   gift_price   — the room's authoritative running total
            //                  ($room->session, already incremented above), which
            //                  is the same value enter-room ships as giftPrice.
            //                  The client used to accumulate this locally and
            //                  drift.
            // `giftType` is deliberately gone: the client reads it as "render
            // full-screen", and the value here was the expensive-gift BANNER
            // threshold — two different questions. The banner rides its own
            // frame below.
            // ---------------------------------------------------------------
            $frameId = (string) \Illuminate\Support\Str::uuid();

            // The sender draws its own gift at the tap, under the Idempotency-Key of this send; the frame of this same send carries that
            // key back (client_nonce) so the sender does not draw it a second time. The key is random per request and scoped to its
            // sender, so echoing it tells the room nothing it can use; anything that is not a plain key is dropped.
            $clientNonce = self::clientNonce($request);

            // ---------------------------------------------------------------
            // THE gift line in the room comments, when the client has told us
            // it is no longer writing its own.
            //
            // It used to be written by the CLIENT on the ordinary chat wire —
            // the audio room echoed the text this service returns, the live
            // room composed its own — which made three things true at once:
            // any client could publish a gift line it never paid for, the live
            // room's own line announced `unitPrice x count` WITHOUT the
            // receiver multiplier (a 3-receiver send read a third of what was
            // charged), and a client that died after the debit dropped the line
            // entirely.
            //
            // `server_gift_line` is the client saying "I will not write it".
            // Old builds do not send it and keep writing their own, so a room
            // never shows two lines for one gift during the rollout; the flag
            // is per SEND, and one send has exactly one author.
            // ---------------------------------------------------------------
            $serverWritesGiftLine = filter_var($data['server_gift_line'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $chatLineText = $serverWritesGiftLine
                ? \Modules\VoiceRooms\Gifts\Services\GiftChatLine::text(
                    (int) $numberOfGift,
                    (int) $totalPrice,
                    \Modules\VoiceRooms\Gifts\Services\GiftChatLine::recipientSlot($room->type, $receiversIds, $receivedUsers),
                )
                : null;
            // The sender's own client drops a `roomChat` frame whose
            // senderUserId is itself (UTDChatController de-duplicates its
            // optimistic local echo on it), so the sender reads its line off
            // the gift frame instead — the frame it is already waiting for.
            // Both carry the same messageID, so a client that renders from one
            // can discard the other.
            $chatMessageId = 'gift-' . $frameId;

            $inRoomFrames = [];
            $inRoomFrames[] = json_encode([
                'messageContent' => [
                    'message'     => 'showGifts',
                    'frame_id'    => $frameId,
                    'client_nonce' => $clientNonce,
                    'send_id'     => (int) $user->id,
                    'receiver_id' => array_values(array_map('strval', $receiversIds)),
                    'coins'       => (string) $user->coin_balance,
                    'type'        => $gift->image_type,
                    'showGift'    => $gift->show_img ?: $gift->show_img2,
                    'gift_price'  => $room->sessionString(),
                    // Room Rank as a raw number: the header applies it on arrival, whether or not the gift animation plays
                    'room_rank'   => $room->sessionString(),
                    'userGiftTP'  => (int) $totalPriceForOnlyReceiver,
                    'giftImg'     => $gift->img,
                    'gift_id'     => $gift->id,
                    'num_gift'    => $number,
                    'plural'      => is_array($receiversIds) && count($receiversIds) > 1,
                    // Server-authoritative cumulative room charisma per receiver
                    // (floored coins) AFTER this credit — the client renders it.
                    'receiver_charisma_totals' => $receiverCharismaTotals,
                ] + ($chatLineText === null ? [] : [
                    'chat_line'       => $chatLineText,
                    'chat_message_id' => $chatMessageId,
                ]),
            ], JSON_UNESCAPED_UNICODE);

            if ($totalPrice >= $totalGiftPrice) {
                try {
                    $gift_data = $this->giftEvent($gift, $user, $totalPrice, $receivedUsers->first(), $receiversIds, $room, $number);
                    // the public ticker is readable by everybody: a public room only (the in-room frame below reaches the people inside either way)
                    if (\Modules\VoiceRooms\Support\PublicRoomAnnouncement::allowsGiftRoom($room)) {
                        event(new GiftBannerEvent($gift_data));
                    }
                    $inRoomFrames[] = $this->buildStreamBannerJson($gift_data);
                } catch (\Throwable $e) {
                    Log::error('gift banner dispatch failed: ' . $e->getMessage());
                }
            }

            // Written here, inside the transaction that took the coins: the frames exist for a gift if and only if it was paid, and a worker (or the
            // sweeper after a lost one) publishes them after the commit. The chat line is built by that worker from what is in the row.
            \Modules\VoiceRooms\Gifts\Services\GiftFrameOutbox::enqueue(
                $frameId,
                (int) $room->id,
                (int) $user->id,
                (string) $room->kind,
                $inRoomFrames,
                $chatLineText === null ? null : ['text' => $chatLineText, 'message_id' => $chatMessageId, 'gift_id' => (int) $gift->id],
            );

            // The sender needs the frame id to arm its "did my gift ever arrive?"
            // watchdog, and the room total so the watchdog's fallback draws the
            // same number the frame would have. gift_send_bloc.dart reads both.
            return [
                'message'         => $message,
                'frame_id'        => $frameId,
                'client_nonce'    => $clientNonce,
                'room_gift_price' => (string) $room->sessionString(),
            ];
        }, attempts: 3);
    }



    /** the stream's custom command takes a body under this many bytes (50012 above) */
    public const STREAM_BANNER_MAX_BYTES = 1024;

    /**
     * The send's own key, as the sender made it: the Idempotency-Key header, only when it is a plain key (letters, digits, dot, dash,
     * underscore, up to 64 of them). Null otherwise: an old build sends none, and the sender then draws from the frame as it always did.
     */
    public static function clientNonce($request): ?string
    {
        $key = trim((string) ($request->header('Idempotency-Key') ?: $request->header('X-Idempotency-Key')));

        return $key !== '' && preg_match('/^[A-Za-z0-9._-]{1,64}$/', $key) === 1 ? $key : null;
    }

    public function giftEvent($gift, $user, $totalPrice, $receivedUser, $receiversIds, GiftRoom $room, $number)
    {

        $receiverGiftDTO = (count($receiversIds) > 1) ? ReceiverGiftDTO::fromRoom($room) : ReceiverGiftDTO::fromUser($receivedUser);
        $gift_data = [
            'show_gift' => $gift->show_img ?: $gift->show_img2,
            'gift_img' => $gift->img,
            'gift_id' => $gift->id,
            'sender_id' => (int) $user->id,
            'receiver_id' => $receiverGiftDTO->id,
            'num_gift' => $totalPrice,
            "plural" => is_array($receiversIds) && count($receiversIds) > 1,
            'room_session' => $room->sessionString(),
            'is_password' => $room->hasPassword,
            'room_uid' => $room->ownerUid() ?: 0,
            'room_id' => (string) ($room->id ?: 0),
            'room_owner_id' => $room->uid ?: 0,
            'room_name' => $room->name ?: '',
            "room_mode" => $room->mode,
            "room_cover" => $room->cover,
            "room_background" => $room->background(),
            'from_name' => $user->name,
            'to_name' => $receiverGiftDTO->name,
            'gift_price' => $gift->price,
            'owner_id' => $room->uid,
            'number' => $number,
            'coins' => $user->coins_string,
            'gift_image_type' => $gift->image_type,
            's_vip_level' => @$user->userVip->level ?? 0,
            's_image' => \App\Support\Avatar::of($user) ?? '',
            's_name' => @$user->name ?? '',
            's_sender_level' => @$user->total_sender_level,
            's_receiver_level' => @$user->total_received_level,
            'r_vip_level' => $receiverGiftDTO->vipLevel,
            'r_name' => $receiverGiftDTO->name ?? '',
            'r_image' => $receiverGiftDTO->avatar ?? '',
            'r_sender_level' => $receiverGiftDTO->senderLevel,
            'r_receiver_level' => $receiverGiftDTO->receiverLevel,
            'room_type' => $room->type,
        ];

        // the strip this gift draws (the sender's VIP strip, the coin range, the default), from the gifts feature; none = the app draws the strip it carries and the payload is the old one
        $look = \App\Support\FeatureCalls::call('gifts.banner_look', null, $totalPrice, (int) $user->id);
        if (is_array($look) && ($look['img'] ?? '') !== '') {
            $gift_data['banner_img'] = (string) $look['img'];
            $gift_data['banner_type'] = (string) ($look['type'] ?? '');
        }

        return $gift_data;
    }

    /**
     * يبني رسالة UTD-Stream لبانر الهدية الغالية بعقد الفورمات الذي يتوقعه العميل:
     * تغليف تحت مفتاح "gift" + message = "showBanner".
     *
     * payload نحيف يحوي فقط الحقول الـ14 التي يستهلكها العميل فعلياً (الـ widget
     * في app.dart + الضغط _giftTap)، للبقاء تحت حد SendCustomCommand (1024 بايت).
     * gift_data الكاملة (34 حقلاً + روابط) تتجاوز الحد وتُرفض بـ error 50012.
     * JSON_UNESCAPED_UNICODE يُبقي العربية UTF-8 (2-3 بايت/حرف) بدل \uXXXX (6 بايت).
     */
    private function buildStreamBannerJson(array $giftData): string
    {
        $slim = [
            'num_gift'        => $giftData['num_gift'] ?? 0,
            's_image'         => $giftData['s_image'] ?? '',
            'r_image'         => $giftData['r_image'] ?? '',
            'gift_img'        => $giftData['gift_img'] ?? '',
            'is_password'     => $giftData['is_password'] ?? false,
            'place_id'        => $giftData['room_id'] ?? '',
            'room_owner_id'   => $giftData['room_owner_id'] ?? 0,
            'room_type'       => $giftData['room_type'] ?? '',
            'gift_price'      => $giftData['gift_price'] ?? 0,
            'room_name'       => $giftData['room_name'] ?? '',
            'room_cover'      => $giftData['room_cover'] ?? '',
            'room_background' => $giftData['room_background'] ?? '',
            'room_mode'       => $giftData['room_mode'] ?? '',
            'room_uid'       => $giftData['room_uid'] ?? '',
        ];

        $strip = array_filter([
            'banner_img'  => $giftData['banner_img'] ?? '',
            'banner_type' => $giftData['banner_type'] ?? '',
        ], fn ($v) => $v !== '');

        $encode = fn (array $gift): string => json_encode([
            'messageContent' => [
                'message' => 'showBanner',
                'gift'    => $gift,
            ],
        ], JSON_UNESCAPED_UNICODE);

        $json = $encode($slim + $strip);
        // SendCustomCommand refuses a body of 1024 bytes or more (50012) and the banner inside the room would be lost: past the limit the frame goes without the strip (the app draws the one it carries)
        if ($strip !== [] && strlen($json) >= self::STREAM_BANNER_MAX_BYTES) {
            Log::warning('gift banner frame too large with the strip, sent without it', ['bytes' => strlen($json)]);
            $json = $encode($slim);
        }

        return $json;
    }
}
