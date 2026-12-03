<?php

namespace Modules\Mall\Services;

use App\Helpers\Common;
use App\Helpers\StorageHelper;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Support\Packs\PackGrant;
use Illuminate\Support\Facades\DB;
use App\Services\UserCounterServices;

/**
 * The real PackGrant: the grant engine UserCommon used to carry, moved here unchanged (W6 U2). UserCommon::add*ToUser forwards to it.
 * DRAFT moved mechanically for the store's owner to take over: the bodies are the old ones; `grantPushData` (the FCM data of a grant
 * announcement) moved in with them.
 */
final class EloquentPackGrant implements PackGrant
{
    public function removeEventsWareFromUser(User $user, $id, $receiveType, $type)
    {
        // target_id is shared across ware/gift rows of different kinds
        // (see Ware::boot 'deleted' hook comment) - receive_type alone still
        // lets this match a purchased copy of the same item (receive_type
        // defaults to 'not-sending' there, not this event's tag, so that
        // guard already holds); `type` is the second guard so a target_id
        // collision with an unrelated kind of item is never touched either.
        $packs = Pack::where('receive_type', $receiveType)
            ->where('user_id', $user->id)
            ->where('target_id', $id)
            ->where('type', $type);
        \Modules\Mall\Support\IdentityLook::around($packs, fn () => $packs->delete());
    }

    public function addWareToUser(User $user, object $ware, $expire, $sender = null, $receiveType = null, $sendNotification = 1, array $packAttributes = [])
    {
        $receiveType = $receiveType ?? 'not-sending';
        $packAttributes = array_intersect_key($packAttributes, array_flip(['expire', 'is_used', 'using', 'dash_user_id']));

        // #420: a prize whose product has no duration is SKIPPED (and logged
        // by PackDuration), never thrown: the callers are distributors that
        // already paid coins / wrote a marker, and one bad product must not
        // stop the rest of the batch.
        $days = \Modules\Mall\Support\PackDuration::resolveOrNull($ware, $expire);
        if ($days === null) {
            return false;
        }

        // The CP couple-slots card: its couple slots are the product's own number, and it has to be running when it is
        // granted (nothing starts it later) - a card with a number that is not a tier is skipped, like a prize
        // with no duration.
        if (\Modules\Mall\Support\SeatsCard::is($ware) && \Modules\Mall\Support\SeatsCard::seatsOf($ware) === null) {
            \Log::error('reward skipped: seats card with an invalid seats number', ['user_id' => $user->id, 'ware_id' => $ware->id, 'num' => $ware->num]);

            return false;
        }

        $title = __('congratulations');
        $body = $user->name . ':' . __('You have received a gift: :ware', ['ware' => \Modules\Mall\Support\WareText::of($ware, 'name')]);

        $granted = false;
        $attempt = 0;
        do {
        $retry = false;
        $attempt++;
        DB::beginTransaction();
        try {
            $arr['user_id'] = $user->id;
            $arr['type'] = $ware->type;
            $arr['get_type'] = $ware->get_type;
            $arr['target_id'] = $ware->id;
            $arr['num'] = 1; //$qty;
            //            $arr['expire'] = $expir ? time() + ($expir * 86400) : ($ware->expire ? time() + ($ware->expire * 86400) : 0);
            $arr['is_read'] = 1;
            // #420: a reward's own day count when it is a real one, else the
            // product's duration; never null/0 (that read as "forever").
            $arr['days'] = $days;
            $arr['receive_type']      = $receiveType;
            $arr = array_merge($arr, $packAttributes);

            // #465: the same product given again ADDS to the pack the user holds, as a purchase does
            // (MallService::updatePack), from the row read under lock and with relative writes: an unstarted pack
            // gets more days (its clock still starts on first use), a running one a later end, a permanent one
            // already holds the item for good (nothing to add: skipped), an expired one is replaced.
            // The couple-slots card keeps its own rule (#425, the CP card).
            $pack = null;
            $putOn = false;   // #607: true only when THIS grant started the pack (a new row, or an unopened one it opened)
            $startsOn = false;    // #630: a NEW pack the caller asked to start on
            $opensHeld = false;   // #630: the pack was already the user's, unopened, and this grant opens it (put on after the write below)
            if (! \Modules\Mall\Support\SeatsCard::is($ware)) {
                // users first, packs second (the order every money transaction takes): two grants of the same product
                // at once - with no pack yet there is no row to lock - take turns on the user's row.
                DB::table('users')->where('id', $user->id)->lockForUpdate()->first(['id']);
                // A plain read first, then the lock by PRIMARY KEY only when the row exists: locking the search
                // (user_id, target_id) when the user has no pack takes a GAP lock, and two different users with no
                // pack then deadlock on their inserts into the same gap. With no pack the users lock above is all
                // that has to be held.
                $held = Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->whereNull('vip_user_id')->first();
                $held = $held ? Pack::query()->lockForUpdate()->find($held->id) : null;
                if ($held) {
                    $heldExpire = $held->expire === null ? null : (int) $held->expire;
                    if ($heldExpire === 0) {
                        DB::rollBack();
                        \Log::info('reward skipped: the user already holds this item permanently', ['user_id' => $user->id, 'ware_id' => $ware->id]);

                        return false;
                    }
                    if ($heldExpire === null) {
                        $total = (int) $held->days + $days;
                        if ($total > \App\Support\DayCount::maxDays()) {
                            DB::rollBack();
                            \Log::warning('reward skipped: it would pass the maximum duration', ['user_id' => $user->id, 'ware_id' => $ware->id]);

                            return false;
                        }
                        $change = ['days' => $total, 'num' => (int) $held->num + 1];
                        if ((int) ($packAttributes['is_used'] ?? 0) === 1 && isset($packAttributes['expire'])) {
                            $change += ['expire' => min(time() + $total * 86400, \App\Support\DayCount::horizon()), 'using' => (int) ($packAttributes['using'] ?? 1)];
                            $putOn = true;
                            $opensHeld = true;
                        }
                        $held->update($change);
                        $pack = $held;
                    } elseif ($heldExpire > time()) {
                        $end = $heldExpire + $days * 86400;
                        if ($end > \App\Support\DayCount::horizon()) {
                            DB::rollBack();
                            \Log::warning('reward skipped: it would pass the maximum duration', ['user_id' => $user->id, 'ware_id' => $ware->id]);

                            return false;
                        }
                        $held->update(['expire' => $end, 'num' => (int) $held->num + 1]);
                        $pack = $held;
                    } else {
                        $held->delete();   // expired: the new pack replaces it
                    }
                }
            }

            if (! $pack) {
                // #630: a new pack is written OFF and put on after, through the one writer (the caller's is_used = 1 is asked for, not written here)
                $startsOn = (int) ($arr['is_used'] ?? 0) === 1 && ! \Modules\Mall\Support\SeatsCard::is($ware);
                unset($arr['is_used']);
                $pack = \Modules\Mall\Support\SeatsCard::is($ware)
                    ? \Modules\Mall\Support\SeatsCard::grant((int) $user->id, $ware, (int) $days, $arr['receive_type'] ?? null)
                    : Pack::query()->create($arr);
                $pack->senderable()->associate($sender);
                $pack->save();
                $putOn = true;
            }
            // #607: a grant that opens the item puts it on, through the one writer: the pack, the others of its type and
            // users.dress_N change together (this path used to write is_used alone). A wear that cannot happen is logged
            // and the grant stands.
            if ($opensHeld) {
                // #630: the unopened pack the user held is put on through the one writer too (it used to be written is_used = 1 here).
                // A grant is not a use the user made: use_num stays. An item with no slot (icon, colour ...) is switched on.
                if (\Modules\Mall\Services\Wear\WearService::isWearable((int) $ware->type)) {
                    app(\Modules\Mall\Services\Wear\WearService::class)->wearQuietly($user, $pack, \Modules\Mall\Services\Wear\WearSource::fromReceiveType($receiveType), false);
                } else {
                    app(\Modules\Mall\Services\Wear\WearService::class)->switchPrivilege($user, $pack, true);
                }
            } elseif ($putOn && ($startsOn || (int) $pack->is_used === 1) && \Modules\Mall\Services\Wear\WearService::isWearable((int) $ware->type)) {
                app(\Modules\Mall\Services\Wear\WearService::class)->wearQuietly($user, $pack, \Modules\Mall\Services\Wear\WearSource::fromReceiveType($receiveType), false);
            } elseif ($startsOn) {
                app(\Modules\Mall\Services\Wear\WearService::class)->switchPrivilege($user, $pack, true);   // an item with no slot (icon, colour ...)
            }
            DB::commit();
            $granted = true;
            // Nothing that can fail runs after the commit inside this try: the announcement is below, outside it (#656).
            // A throw here used to land in the catch, which rolled back AFTER the commit: inside a caller's transaction that
            // rolled the CALLER's whole transaction back, logged "grant not written" for a grant that stood, and still
            // returned true.
        } catch (\Exception $exception) {
            DB::rollBack();
            // A deadlock or a lock wait timeout (1213 / 1205) means nothing was written: take the turns again
            // (a reward is a promise already made - losing it silently is the worst outcome).
            if (! $granted && $attempt < 3 && $exception instanceof \Illuminate\Database\QueryException
                && in_array((int) ($exception->errorInfo[1] ?? 0), [1213, 1205], true)) {
                $retry = true;
                usleep(random_int(20000, 80000));
                continue;
            }
            // #420: this catch has always swallowed the failure; a refused
            // grant (no duration anywhere) must at least be visible.
            \Log::error('UserCommon::addWareToUser: grant not written', [
                'user_id' => $user->id,
                'ware_id' => $ware->id,
                'class'   => get_class($exception),
                'error'   => $exception->getMessage(),
            ]);
        }
        } while ($retry);

        // The announcement (an official message, a counter, a Firebase HTTP call) goes out only once the grant has really
        // committed - the caller's transaction included - and a failure of it is logged and swallowed by AfterCommit::guarded:
        // it can neither undo the grant nor change what this returns. The model is captured by the closure (it runs in this process, nothing is serialized).
        if ($granted && $sendNotification) {
            $userId = (int) $user->id;
            $grantData = self::grantPushData($ware, $pack ?? null);
            \App\Support\AfterCommit::guarded(function () use ($user, $userId, $title, $body, $grantData) {
                Common::sendOfficialMessage($userId, $title, $body);
                (new UserCounterServices)->eventUser($user, 'official-messages');

                $token = DB::table('users')->where('id', $userId)->where('is_logout', 0)->value('notification_id');
                if ($token) {
                    Common::send_firebase_notification([$token], $title, $body, '', $grantData);
                }
            }, 'UserCommon::addWareToUser notification failed after a committed grant', ['user_id' => $userId, 'ware_id' => $ware->id]);
        }

        return $granted;
    }


    public function addEvintsWareToUser(User $user, object $ware, $expir, $sender = null, $receiveType = null, $isUsed = null, $feature = null, $message = null)
    {
        $title = __('congratulations');
        $body = $user->name . ':' . __('You have received a gift: :ware', [
            'ware' => \Modules\Mall\Support\WareText::of($ware, 'name')
        ]);
        $data = []; // Initialize $data array

        if ($feature) {
            $body = $user->name . ':' . __('wareGiftNotification', [
                'wareName' => \Modules\Mall\Support\WareText::of($ware, 'name'),
                'type'     => $feature->name
            ]);
        }

        if ($message) {
            $body = $message;
            $img = $ware->show_img;
            $data['image'] = StorageHelper::url($img);
        }

        // #420: a prize whose product has no duration is SKIPPED (and logged
        // by PackDuration), never thrown: the callers are distributors that
        // already paid coins / wrote a marker, and one bad product must not
        // stop the rest of the batch.
        $days = \Modules\Mall\Support\PackDuration::resolveOrNull($ware, $expir);
        if ($days === null) {
            return false;
        }

        // The CP couple-slots card: its couple slots are the product's own number, and it has to be running when it is
        // granted (nothing starts it later) - a card with a number that is not a tier is skipped, like a prize
        // with no duration.
        if (\Modules\Mall\Support\SeatsCard::is($ware) && \Modules\Mall\Support\SeatsCard::seatsOf($ware) === null) {
            \Log::error('reward skipped: seats card with an invalid seats number', ['user_id' => $user->id, 'ware_id' => $ware->id, 'num' => $ware->num]);

            return false;
        }

        DB::beginTransaction();
        try {
            $arr['user_id']   = $user->id;
            $arr['type']      = $ware->type;
            $arr['get_type']  = $ware->get_type;
            $arr['target_id'] = $ware->id;
            $arr['num']       = 1;
            $arr['is_read']   = 1;
            $arr['use_num']   = 0;
            $arr['using']     = 0;
            $arr['days']      = $days;
            $arr['expire']   =  null;

            $arr['receive_type']      = $receiveType;


            $pack = \Modules\Mall\Support\SeatsCard::is($ware)
                ? \Modules\Mall\Support\SeatsCard::grant((int) $user->id, $ware, (int) $days, $arr['receive_type'] ?? null)
                : Pack::query()->create($arr);

            if ($sender) {
                $pack->senderable()->associate($sender);
                $pack->save();
            }

            // Announced only once the caller's transaction commits (a milestone
            // grant, a reward job): a push cannot be rolled back. Outside a
            // transaction this runs immediately, as before.
            $data = array_merge($data, self::grantPushData($ware, $pack));
            \App\Support\AfterCommit::guarded(function () use ($user, $title, $body, $data) {
                Common::sendOfficialMessage($user->id, $title, $body);
                (new UserCounterServices)->eventUser($user, 'official-messages');

                $token = DB::table('users')
                    ->where('id', $user->id)
                    ->where('is_logout', 0)
                    ->value('notification_id');

                if ($token) {
                    Common::send_firebase_notification([$token], $title, $body, '', $data);
                }
            }, 'UserCommon::addEvintsWareToUser notification failed after a committed grant', ['user_id' => $user->id, 'ware_id' => $ware->id]);

            DB::commit();

            return true;
        } catch (\Exception $exception) {
            DB::rollBack();
            \Log::error("حدث خطأ أثناء منح مكافأة الوسام: " . $exception->getMessage(), [
                'user_id' => $user->id,
                'reward_id' => $reward->id ?? 'N/A',
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => $exception->getTraceAsString(),
            ]);
            throw $exception;
        }
    }

    /**
     * FCM `data` of a grant announcement (#678): kind=grant tells the app to refetch its bag / avatar. Short ids only, no PII.
     */
    private static function grantPushData($ware, $pack = null): array
    {
        $data = ['kind' => 'grant', 'ware_type' => (string) $ware->type];
        if ($pack && $pack->id) {
            $data['pack_id'] = (string) $pack->id;
        }

        return $data;
    }
}
