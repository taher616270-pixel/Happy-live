<?php

namespace Modules\Vip\Helpers;

use App\Helpers\Common;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Contracts\VipBag;
use App\Models\User;
use Modules\Vip\Entities\UserVip;

class VipCommon
{

    public static function createUserVip(OVip $vip, User $user, int $expire = 0, $dashUserId = 0, $typeSend = '', $qty = 1, $senderId = 0, $total = 0, $receiveType = 'not-sending', $isUsed = null, $sendNotification = 1 , $vip_gift_message = null, $vip_img = null): bool
    {
        // #425/#424: a VIP always has a duration, whoever grants it (shop, gift, admin,
        // event). Nothing is written and the caller is told; the purchase paths treat
        // `false` as "roll the charge back", the reward distributors as "skip".
        if (! \App\Support\DayCount::isValidDays($expire)) {
            \Log::error('VipCommon::createUserVip refused: no valid duration', ['vip_id' => $vip->id, 'user_id' => $user->id, 'days' => $expire]);

            return false;
        }

        try {
            DB::transaction(function () use ($vip, $user, $expire, $dashUserId, $typeSend, $senderId, $qty, $total, $receiveType, $isUsed) {
                // A subscription is never written "on" with no clock (#1301): the owner's rule is that the length starts at the first use. So a
                // grant is born UNOPENED (is_used 0, using 0, expire NULL: the staged state), and a caller that means "start it now" has it opened
                // by the one activation path below, which sets the end. The row used to be written is_used=1, using=1, expire=NULL: the activation
                // never ran, the end was never set, and the subscription held nothing (95 of them on one client, all from the Milestones reward).
                if ($isUsed) {
                    // the activation locks the user's row; the order every writer takes is the user's row FIRST, then the subscription
                    DB::table('users')->where('id', $user->id)->lockForUpdate()->first(['id']);
                }

                $vipp = UserVip::create([
                    'type'      => 1,
                    'sender_id' => $senderId,
                    'user_id'   => $user->id,
                    'vip_id'    => $vip->id,
                    'level'     => $vip->level,
                    'expire'    => null,
                    'days'      => $expire,
                    'qty'       => $qty,
                    'price'     => $vip?->price,
                    'total'     => $total,
                    'is_used'   => 0,
                    'using'   => 0,
                    'num_used'   => 0,
                    'dash_user_id'   => $dashUserId ?? 0,
                    'type_send' => $typeSend,
                    'receive_type' => $receiveType

                ]);

                // #700: a VIP that is not switched on yet already has its worn items in the bag, unopened (no end): putting any of them
                // on starts the whole subscription (WearService::wear -> activateOnFirstWear).
                if ($isUsed) {
                    // "start it now": the same path as the VIP's own use button (one end for the subscription and its items, any other VIP off)
                    self::handleVipActivation($vipp);
                } else {
                    self::stageItems($vipp, $vip, $user);
                }
            });

            if ($sendNotification) {
                // The grant is announced only once it has committed. This block
                // writes an official message and makes a Firebase HTTP call, and
                // a push cannot be rolled back: a caller that wraps the purchase
                // in a transaction (buyVip / buyVips) would
                // otherwise tell the user his VIP arrived and then roll the row
                // away. It also keeps an HTTP round trip out of a transaction
                // that is holding the buyer's users row.
                //
                // Outside a transaction afterCommit() runs the callback
                // immediately, so the un-wrapped callers behave exactly as before.
                DB::afterCommit(function () use ($vip, $user, $vip_gift_message, $vip_img) {
                    // The VIP row is already committed by the time this callback
                    // runs. A throw here has nowhere safe to go: it happens
                    // outside the try/catch below (afterCommit callbacks fire
                    // from inside the framework's commit(), not from this
                    // method's body), so it would escape as if the purchase
                    // itself had failed - telling the buyer "no" over a charge
                    // and a grant that both already stand. Measured 2026-09-24
                    // via RemainingAbsoluteWritesTest::
                    // test_a_paid_vip_is_granted_and_its_ledger_line_is_the_row_it_left,
                    // which throws this exact way with no Http::fake in place.
                    try {
                        $vip_gift_message = $vip_gift_message ?? __('vip_gift_message');
                        $data['image'] = $vip_img ?? $vip->img;

                        Common::sendOfficialMessage(
                            $user->id,
                            __('congratulations'),
                            $vip_gift_message
                        );

                        $tokens_notification = [
                            DB::table('users')->where('id', $user->id)->value('notification_id')
                        ];

                        Common::send_firebase_notification(
                            $tokens_notification,
                            \App\Helpers\CustomNotification::appNameOrBrand($user->lan),
                          $vip_gift_message .' : '. $user->name,
                            '',
                            $data
                        );
                    } catch (\Throwable $e) {
                        \Log::error('VipCommon::createUserVip notification failed after a committed grant', [
                            'user_id'   => $user->id,
                            'vip_id'    => $vip->id,
                            'exception' => $e,
                        ]);
                    }
                });
            }

            return true;
        } catch (\Throwable $e) {
            // This catch is why a paid-for VIP could vanish without a trace. It
            // swallows EVERYTHING and returns false, and not one of the three
            // callers reads the return value - so a failed grant looked exactly
            // like a successful one while the coins had already been taken.
            //
            // Inside a caller's transaction that is now actively dangerous, not
            // merely quiet: a QueryException here (deadlock 1213, lock-wait 1205,
            // server gone) may already have rolled the WHOLE transaction back
            // server-side. Swallowing it lets the caller keep issuing statements
            // in autocommit and then die on commit() - after the charge has
            // moved. Re-throw so DB::transaction rolls back cleanly and retries.
            //
            // The re-throw is not narrowed to QueryException the way the gift
            // path narrows it: there the swallowed step was a side effect, here
            // it IS the thing the buyer paid for. Any throwable at all means no
            // UserVip row exists, and a charge for it must not stand.
            if (DB::transactionLevel() > 0) {
                throw $e;
            }

            //  \Log::error($e->getMessage());
            return false;
        }
    }


    /** A subscription nobody has switched on yet: never used, no end set (its clock starts at the first use OR the first wear of one of its items). */
    public static function isNeverActivated(UserVip $userVip): bool
    {
        return $userVip->deleted_at === null && (int) $userVip->using === 0 && (int) $userVip->is_used === 0 && $userVip->expire === null;
    }

    /**
     * #700 (owner 10-08): putting on ANY item of a VIP that was never switched on switches the WHOLE VIP on - the same path as the
     * VIP's "use" button (one expire for the subscription and all its items from this moment, any other VIP off, the behavioural
     * privileges on). Called by WearService::wear() - the one entry - inside its transaction, after the user row is locked. A VIP
     * that was already switched on once (and turned off, or ended) is NOT reopened by an item: that is the main button's business (#651).
     */
    public static function activateOnFirstWear(User $user, int $userVipId): void
    {
        $userVip = UserVip::query()->lockForUpdate()->find($userVipId);
        if ($userVip === null || (int) $userVip->user_id !== (int) $user->id || ! self::isNeverActivated($userVip)) {
            return;
        }

        self::handleVipActivation($userVip);
    }

    /**
     * #700: the items of the VIP's level a user can wear (frame, entrance, wabble, bubble ...), written as unopened packs of this
     * subscription: days = its whole length, expire NULL (the clock starts when the VIP does). Same pick as the activation
     * (one ware per privilege type of the level); privileges with no slot still appear at activation.
     */
    public static function stageItems(UserVip $userVip, OVip $vip, User $user): void
    {
        $days = min((int) $userVip->days * max(1, (int) $userVip->qty), \App\Support\DayCount::maxDays());
        $types = $vip->privilegeTypes();
        app(VipBag::class)->stage($user, (int) $userVip->id, (int) $vip->level, $types, $days, $userVip->receive_type . '-' . $userVip->level);
    }

    public static function handleVipActivation(UserVip $userVip): void
    {
        $userVip->loadMissing(['user', 'OVip.privilegs']);

        // #607: one transaction, the user's row locked FIRST (the order every writer of what a user wears takes: users,
        // then packs), so the VIP's start, what it takes off and what it puts on cannot interleave with a purchase or a
        // grant of the same user.
        DB::transaction(function () use ($userVip) {
            DB::table('users')->where('id', $userVip->user_id)->lockForUpdate()->first(['id']);

            // read AFTER the lock: `using` and the counters of a model read before it may be one activation old
            $userVip->refresh()->load(['user', 'OVip.privilegs']);

            match ($userVip->using) {
                0 => self::handleInitialActivation($userVip),
                1 => self::handleReactivation($userVip),
                default => throw new \InvalidArgumentException('Invalid is_using value'),
            };
        });
    }

    protected static function handleInitialActivation(UserVip $userVip): void
    {
        $user = $userVip->user;
        $vip  = $userVip->OVip;

        self::updateVipUsage($userVip);
        self::deactivateOtherUserVips($user, $userVip);
        self::deactivateOldUserPacks($userVip, $vip, $user);
        self::activateVipWares($vip);
        self::assignWaresToUser($vip, $userVip, $user);
        self::putOnAllOf($userVip, $user);
        self::updateUserCurrentVip($user);
    }

    protected static function handleReactivation(UserVip $userVip): void
    {
        $user = $userVip->user;
        $vip  = $userVip->OVip;

        self::updateVipUsage($userVip);
        self::deactivateOtherUserVips($user, $userVip);
        self::deactivateOldUserPacks($userVip, $vip, $user);
        self::assignWaresToUser($vip, $userVip, $user);
        self::putOnAllOf($userVip, $user);
        self::updateUserCurrentVip($user);
    }

    /**
     * #651: the main button ON puts ALL of the VIP's items on, not only the ones the level's ware list happens to grant again.
     * Each wearable type goes through the one writer (so "the last put on wins" against the bag, per type); a privilege with
     * no slot is switched on. A pack that no longer holds its item (ended, deleted) is left as it is.
     */
    private static function putOnAllOf(UserVip $userVip, User $user): void
    {
        app(VipBag::class)->putOnAll($user, (int) $userVip->id);
    }

    public static function deactivateVip(UserVip $vip): void
    {
        if ($vip) {
            // #607: users first, then the packs; and what the user wears is brought in line with the packs afterwards
            // (this used to switch the packs off and leave users.dress_N pointing at the ended VIP's items).
            DB::transaction(function () use ($vip) {
                DB::table('users')->where('id', $vip->user_id)->lockForUpdate()->first(['id']);

                // #651: the main button OFF takes ALL of the VIP's items off. The VIP row goes off first (the reader and WearService
                // read a pack of an off VIP as not held), then every worn item is taken off through the one writer, so users.dress_N
                // and special_id follow; a privilege with no slot (icon, colour ...) is just switched off.
                // re-read under the lock: a model read before a concurrent activation committed has is_used 0 in memory and 1 in the table,
                // so update(['is_used' => 0]) on it writes nothing and the VIP stays ON while its items are taken off (#651 race)
                UserVip::query()->whereKey($vip->getKey())->update(['is_used' => 0]);
                \App\Support\IdentityAttributes::changed((int) $vip->user_id);
                $vip->refresh();
                app(VipBag::class)->takeOffAll((int) $vip->id, (int) $vip->user_id);
            });
        }
    }
    private static function updateVipUsage(UserVip $userVip): void
    {
        $userVip->num_used++;
        $update = [
            'num_used' => $userVip->num_used,
            'is_used'  => 1,
            'using'    => 1,
        ];

        if ($userVip->using == 0 && $userVip->days > 0) {
            // #420: days x qty can pass what the unsigned expire column holds
            // (3650 x 12): the activation threw after the VIP was paid for.
            $update['expire'] = min(now()->addDays($userVip->days * $userVip->qty)->timestamp, \App\Support\DayCount::horizon());
        }

        $userVip->update($update);
    }

    private static function deactivateOtherUserVips(User $user, UserVip $current): void
    {
        $vip = UserVip::where('user_id', $user->id)
            ->where('id', '!=', $current->id)
            ->where('is_used', 1)
            ->where(function ($q) {
                $q->where('expire', 0)
                    ->orWhere('expire', '>=', now()->timestamp);
            })->first();

        if ($vip) {
            self::deactivateVip($vip);
        }
    }

    private static function deactivateOldUserPacks(UserVip $userVip, OVip $vip, User $user): void
    {
        if (!$userVip->is_used) return;

        $types = $vip->privilegeTypes();

        // #630: what an earlier VIP still has on goes off through the one writer, so users.dress_N follows
        app(VipBag::class)->takeOffOthers($user, (int) $userVip->id, array_values(array_map('intval', $types)));
    }

    private static function activateVipWares(OVip $vip): void
    {
        foreach ($vip->privilegeTypes() as $type) {
            // get_type 1 = an exclusive VIP-only ware; 4/6 = a store item this
            // level points to instead of a duplicate copy (owner decision,
            // voice-room/meow-live-backend#329). `enable` is the admin's switch on the
            // catalogue and a user pressing "use" never touches it (it used to be forced
            // to 1 here, switching back on a product the admin had turned off).
            $ware = app(\Modules\Vip\Contracts\VipWares::class)->vipItem((int) $vip->level, $type, [1, 4, 6]);

            if ($ware) {
                $ware->update(['is_active_for_vip' => 1]);
            }
        }
    }

    private static function assignWaresToUser(OVip $vip, UserVip $userVip, User $user): void
    {
        $types = $vip->privilegeTypes();

        $expireTimestamp = $userVip->expire;
        if (!$expireTimestamp || $expireTimestamp < now()->timestamp) {
            $expireTimestamp = now()->addDays($userVip->days * $userVip->qty)->timestamp;
        }

        app(VipBag::class)->give($user, (int) $userVip->id, (int) $vip->level, array_values(array_map('intval', $types)), $userVip->receive_type . '-' . $userVip->level, (int) $expireTimestamp, (bool) $userVip->is_used);
    }

    private static function updateUserCurrentVip(User $user): void
    {
        $activeVip = UserVip::where('user_id', $user->id)
            ->where('is_used', 1)
            ->where(function ($q) {
                $q->where('expire', 0)
                    ->orWhere('expire', '>=', now()->timestamp);
            })
            ->orderByDesc('level')
            ->first();

        if ($activeVip) {
            $user->update(['vip' => $activeVip->id]);
        }
    }

    /**
     * The panel's two "delete this VIP grant" paths: the grant, its items and the user's current-VIP pointer, in the caller's transaction.
     * The user's row is locked first (the order every writer of what a user wears takes); the VIP goes off and what the user wears of it is
     * taken off through the bag BEFORE its items are deleted, so users.dress_N never points at an item that is gone.
     */
    public static function removeUserVip(UserVip $userVip, bool $onlyGranted = false): void
    {
        DB::table('users')->where('id', $userVip->user_id)->lockForUpdate()->first(['id']);

        UserVip::query()->whereKey($userVip->getKey())->update(['is_used' => 0]);
        app(VipBag::class)->takeOffAll((int) $userVip->id, (int) $userVip->user_id);
        app(VipBag::class)->discardAll((int) $userVip->id, $onlyGranted);

        $user = User::query()->find($userVip->user_id);
        if ($user && $user->vip == $userVip->id) {
            $next = UserVip::query()->where('user_id', $user->id)->where('id', '!=', $userVip->id)->orderByDesc('level')->first();
            if ($next) {
                $user->vip = $next->id;
                $user->save();
            }
        }

        $userVip->delete();
    }

    public static function  removeVipFromUser($user, $id, $receive_type)
    {
        $vip = UserVip::where('receive_type', $receive_type)
            ->where('user_id', $user->id)
            ->where('vip_id', $id)
            ->first();
        if (!$vip) {
            return;
        }


        $vipReceiveType = $receive_type . '-' . $vip->level;
        app(VipBag::class)->discardOf((int) $vip->id, (int) $user->id, $vipReceiveType);

        $vip->delete();
    }
}
