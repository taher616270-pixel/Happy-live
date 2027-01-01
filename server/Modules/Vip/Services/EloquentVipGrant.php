<?php

declare(strict_types=1);

namespace Modules\Vip\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Support\VipGrant;
use Modules\Vip\Helpers\VipCommon;

/**
 * The real VipGrant: what the store's PackGrant carried for VIP (moved here, #1276). Wares and packs stay in the store's PackGrant; this is
 * the VIP level itself. The WRITE is the VIP kind's ({@see VipKind::give()}, the one way a level is given as a reward); this port only keeps
 * what its callers were promised: a failed write is rolled back to where it began, logged, and answered false (#656).
 */
final class EloquentVipGrant implements VipGrant
{
    public function addVipToUser(User $user, object $vip, $expire, $sender = null, $receiveType = '', $isUsed = null, $sendNotification = 1, $vip_gift_message = null, $vip_img = null): bool
    {
        // inside a caller's transaction (level above 0) a deadlock or a lock wait timeout (1213 / 1205) has ended that WHOLE transaction: the caller
        // has to see it (its own retry), answering false would let it go on over a dead transaction. With no transaction around (level 0) nothing
        // else is lost and the promise stands: logged, answered false, so the callers in the middle of a loop are not cut.
        $caller = DB::transactionLevel();
        try {
            return VipKind::give($user, $vip, $expire === null ? null : (int) $expire, (string) $receiveType, $isUsed === null ? null : (bool) $isUsed, (int) $sendNotification, $vip_gift_message, $vip_img);
        } catch (\Throwable $e) {
            if ($caller > 0 && ($e instanceof \Illuminate\Database\DeadlockException
                || ($e instanceof \Illuminate\Database\QueryException && in_array((int) ($e->errorInfo[1] ?? 0), [1213, 1205], true)))) {
                throw $e;
            }
            \Log::error('UserCommon::addVipToUser: grant not written', ['user_id' => $user->id, 'vip_id' => $vip->id, 'class' => get_class($e), 'error' => $e->getMessage()]);

            return false;
        }
    }

    public function removeVipFromUser(User $user, $id, $receiveType)
    {
        VipCommon::removeVipFromUser($user, $id, $receiveType);
    }
}
