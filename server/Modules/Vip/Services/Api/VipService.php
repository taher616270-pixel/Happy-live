<?php

namespace Modules\Vip\Services\Api;

use Exception;
use App\Exceptions\CValidationException;
use Modules\Vip\Support\VipPayment;
use Modules\Vip\Support\ShortOfCoins;
use Modules\Vip\Helpers\VipCommon;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Traits\HandlesApiExceptions;
use App\Domain\Repositories\UserRepository;
use Modules\Vip\Repositories\{
    OvipRepository,
    VipPrivilegeRepository
    ,UserVipRepository
};

class VipService
{
    use HandlesApiExceptions;

    public function __construct(
        private readonly OvipRepository $ovipRepository,
        private readonly VipPrivilegeRepository $vipPrivilegeRepository,
        private readonly UserRepository $userRepository,
        private readonly UserVipRepository $userVipRepository,
        private readonly \Modules\Vip\Contracts\VipBag $bag,
        private readonly \Modules\Vip\Contracts\VipWares $wareCatalog,
    ) {}

    public function backgroundImage()
    {
        return $this->ovipRepository->getOvip();
    }

    public function vipList()
    {
        $privileges = $this->vipPrivilegeRepository->all();
        $oVips = $this->ovipRepository->getBySortLevel();

        $wares = $this->wareCatalog->itemsOf($oVips->pluck('level'), $privileges->pluck('type'));

        $oVips = $oVips->map(fn($vip) => $vip->setRelation('wares', $wares->where('level', $vip->level)));

        return [
            'all_privileges' => $privileges,
            'o_vips'         => $oVips,
        ];
    }

    /** A banned account receives nothing while the ban stands (the coin gifts refuse it the same way): refused before any coin or row moves. */
    public static function refuseBanned(\App\Models\User $to): void
    {
        if (app(\App\Services\BanGuard::class)->accountBanned($to)) {
            throw new CValidationException(__('vip::api_responses.receiver_banned'), 422);
        }
    }

    public function buyVip($request)
    {
        if (! VipPayment::open()) throw new CValidationException(__('vip::api_responses.sale_closed'), 422);

        $vip = $this->ovipRepository->findById($request->vip_id);
        if (!$vip) throw new Exception(__('api_responses.not_found'));
        // a level with no price is not for sale: sold at 0 it is free, at a negative price it would pay the buyer exp
        if ((float) $vip->price < 1) throw new CValidationException(__('vip::api_responses.not_for_sale'), 422);

        $qty = $request->qty ?: 1;
        $total = $vip->price * $qty;
        $user = $request->user();

        if ($request->type == 1) {
            // the person is picked by the number that never changes (users.id); the shown ids are for searching only, and a value that is
            // not exactly a positive whole number ("12abc", "1.5", "1e3") is not an id
            $toUserId = \App\Support\Ids::one($request->to_user_id);
            if ($toUserId === null) throw new Exception(__('api_responses.missing_params'));
            $targetUser = $this->userRepository->searchUserById($toUserId);
            if (!$targetUser) throw new Exception(__('api_responses.not_found'));

            if ($targetUser->id == $user->id) throw new Exception(__('vip::api_responses.notSend'));
            self::refuseBanned($targetUser);
            if (($have = VipPayment::balance($user)) < $total) throw new ShortOfCoins((int) $total, $have);

            $user_id = $targetUser->id;
            $sender_id = $user->id;
            $from = $user;
            $recipient = $targetUser;
        } else {
            if (($have = VipPayment::balance($user)) < $total) throw new ShortOfCoins((int) $total, $have);
            $user_id = $user->id;
            $sender_id = 0;
            $from = $user;
            $recipient = $user;
        }
        // One transaction.
        //
        // buyVipWithActive() used to be a second caller of this same pattern -
        // deleted (#284): unrouted (no route ever called it), and buggy on
        // both its branches - a present-but-unactivated row's `expire` starts
        // null, and `null == 0` is true in PHP, so its "already own one, stack
        // the qty" branch could hand back a PERMANENT vip for a timed
        // purchase; its "grant a new one" branch never captured
        // createUserVip()'s row into $userVip before passing that same
        // (still-null) variable to handleVipActivation().
        //
        // These were four statements in a row: write the coin log, take the
        // coins, sweep expired packs, grant the VIP. Anything that killed the
        // request in between - a lock-wait timeout on the buyer's users row, a
        // deadlock, a fatal, a worker killed - kept everything already done. The
        // buyer paid and no UserVip row existed, and nothing in the product
        // could tell: createUserVip() swallows every throwable and returns
        // false, and this caller never read the return value.
        //
        // The other two buy methods on this class have always run the identical
        // sequence inside a transaction. This is the third one, which was not.
        //
        // LOCK ORDER: the buyer's users row FIRST, then packs, then users_vips -
        // the same direction every other money transaction here takes users in,
        // so a VIP purchase can never sit across from a gift send holding the
        // rows in the opposite order. attempts: 3 is the retry the other money paths
        // uses for the deadlock that ordering alone cannot rule out.
        //
        // The ledger's "before" comes back from the charge, not from
        // $from->coin_balance. That attribute is the balance the auth middleware read at
        // the top of the request, and the `$user->coin_balance < $total` gate above
        // reads the same stale number - which is why the charge itself is now
        // conditional and the row it read back is the only honest source for
        // this line. A retried attempt re-reads it too.
        DB::transaction(function () use ($from, $recipient, $vip, $total, $qty, $sender_id) {
            // the wallet takes the coins and writes the ledger line in this transaction; a fresh key per attempt (a retried attempt re-charges after the rollback)
            $paid = VipPayment::charge($from, (int) $total, (string) $vip->name, 'vip:' . $from->id . ':' . \Illuminate\Support\Str::uuid());
            if ($paid === null) throw new ShortOfCoins((int) $total, VipPayment::balance($from));

            $this->bag->sweepExpired();

            // Re-throws inside a transaction now instead of returning false, so
            // a grant that did not happen takes the charge back with it.
            if (! VipCommon::createUserVip($vip ,$recipient , $vip->expire  , null ,'',$qty ,$sender_id,$total,'buy-vip')) {
                // Nothing granted: the charge above rolls back with it (#425).
                throw new \App\Exceptions\InvalidDurationException('vip not granted');
            }

            // #806: the exp of what was PAID (price x qty). It is asked AFTER the commit and guarded: a failure of the exp never undoes a
            // paid purchase. The key is the row the purchase just wrote (the buyer's users row is locked, so the newest buy-vip row of
            // this buyer for this recipient is it); a rolled-back attempt discards the callback, so one purchase never counts twice.
            $orderId = (int) \Modules\Vip\Entities\UserVip::query()
                ->where('user_id', $recipient->id)->where('sender_id', $sender_id)->where('receive_type', 'buy-vip')
                ->max('id');
            // a VIP bought for somebody else is a gift: the history line is written with it, so it rolls back with it
            if ($sender_id > 0 && $orderId > 0 && ($giftRow = \Modules\Vip\Entities\UserVip::query()->find($orderId))) {
                \Modules\Vip\Support\VipGiftLog::record($giftRow, (int) $sender_id, (int) $recipient->id, \Modules\Vip\Support\VipGiftLog::BUY);
            }
            \App\Support\AfterCommit::guarded(
                fn () => \App\Support\FeatureCalls::call('levels.award_exp', 0, $from->id, 'wealth', 'vip.purchase', (int) $total, 'vip:' . $orderId),
                'vip purchase exp not awarded',
                ['user_id' => $from->id, 'vip_order' => $orderId],
            );
        }, attempts: 3);

        $countWares = $this->wareCatalog->itemCount($vip->level);

        return [$recipient, $countWares, $request->user(), $vip->price];
    }

    public function userVip($request)
    {
        $user = $request->user();

        // #284 HIGH (IDOR): findByIdWithOVip() is scoped to the caller, so a
        // vip_id that exists but belongs to someone else reads back null here
        // - the same 404 an id that does not exist at all gets - rather than
        // handing VipCommon::deactivateVip()/handleVipActivation() a row that
        // is not the caller's to activate or deactivate.
        $userVip = $this->userVipRepository->findByIdWithOVip($request->vip_id, $user->id);
        if (!$userVip) throw new CValidationException(__('vip::api_responses.vip_not_found'), 404);

        $isUsed = (bool) $request->type;

        if ($isUsed) {
            // an ended subscription is not switched on again (it used to be given its items for 30 more days and no privileges)
            if ($userVip->expire !== null && (int) $userVip->expire > 0 && (int) $userVip->expire < time()) {
                throw new CValidationException(__('vip::api_responses.vip_expired'), 422);
            }

            VipCommon::handleVipActivation($userVip);
        } else {
            VipCommon::deactivateVip($userVip);
        }

        return ['target_id' => $userVip->id];
    }

    public function sendVip($request)
    {
        $from = $request->user();
        $userVip = $this->userVipRepository->findById($request->vip_id);

        if (
            !$userVip || $userVip->user_id != $from->id ||
            $userVip->is_used || $userVip->num_used >= 1 || $userVip->using
        ) {
            throw new Exception(__('vip::api_responses.vip_already_used'));
        }

        $toUserId = \App\Support\Ids::one($request->to_user_id);
        $toUser = $toUserId === null ? null : $this->userRepository->searchUserById($toUserId);
        if (!$toUser) throw new Exception(__('vip::api_responses.notFound'));
        if ($toUser->id == $from->id) throw new Exception(__('vip::api_responses.notSend'));
        self::refuseBanned($toUser);

        DB::transaction(function () use (&$userVip, $from, $toUser) {
            // The check above read without a lock: a wear / "use" of this VIP (or of one of its items) in the same moment could
            // switch it on between that read and this write, and the subscription would be handed over running (or the items
            // split from it). So: both users' rows (id order - the order every two-user writer takes), then the subscription
            // and its items, and the same check again on what is really there.
            foreach (collect([(int) $from->id, (int) $toUser->id])->sort()->all() as $uid) {
                DB::table('users')->where('id', $uid)->lockForUpdate()->first(['id']);
            }
            $locked = \Modules\Vip\Entities\UserVip::query()->lockForUpdate()->find($userVip->id);
            if (! $locked || (int) $locked->user_id !== (int) $from->id || $locked->is_used || $locked->num_used >= 1 || $locked->using) {
                throw new Exception(__('vip::api_responses.vip_already_used'));
            }
            $this->bag->lockItems((int) $locked->id);
            $locked->update([
                'sender_id' => $from->id,
                'user_id'   => $toUser->id,
                'receive_type'=>'send-vip'
            ]);
            // #700: the items staged for this subscription go with it
            $this->bag->moveItems((int) $locked->id, (int) $toUser->id);
            \Modules\Vip\Support\VipGiftLog::record($locked->refresh(), (int) $from->id, (int) $toUser->id, \Modules\Vip\Support\VipGiftLog::SEND);
            $userVip = $locked;
        });

        return $userVip;
    }

    public function vipUserList($userId): array
    {
        $userVips = $this->userVipRepository->getAllByUserId($userId);
        // the kinds the installed features registered; none registered = an empty list
        $vipPrivileges = \Modules\Vip\Support\Privileges\PrivilegeKinds::query()->get();
    
        $oVips = $userVips->pluck('OVip')->filter();
        $levels = $oVips->pluck('level')->unique();
        $types = $vipPrivileges->pluck('type')->unique();
    
        $wares = $this->wareCatalog->itemsOf($levels, $types);
    
        $userVips->each(function ($userVip) use ($wares) {
            if ($oVip = $userVip->OVip) {
                $filteredWares = $wares->where('level', $oVip->level);
                $oVip->setRelation('wares', $filteredWares);
            }
        });
    
        return [
            'all_privileges' => $vipPrivileges,
            'o_vips'         => $userVips,
        ];
    }

}
