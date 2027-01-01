<?php

declare(strict_types=1);

namespace Modules\Vip\Support;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Modules\Vip\Support\VipGrant;

/** A base without the VIP feature: nothing is given and nothing is taken back, and it is SAID in the log, never silently. */
final class NullVipGrant implements VipGrant
{
    public function addVipToUser(User $user, object $vip, $expire, $sender = null, $receiveType = '', $isUsed = null, $sendNotification = 1, $vip_gift_message = null, $vip_img = null): bool
    {
        Log::error('VipGrant: no VIP feature installed, the vip level was not given', ['user_id' => $user->id, 'vip_id' => $vip->id ?? null, 'receive_type' => $receiveType]);

        return false;
    }

    public function removeVipFromUser(User $user, $id, $receiveType)
    {
        Log::error('VipGrant: no VIP feature installed, the vip level was not taken back', ['user_id' => $user->id, 'vip_id' => $id, 'receive_type' => $receiveType]);

        return null;
    }
}
