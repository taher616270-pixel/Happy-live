<?php

declare(strict_types=1);

namespace Modules\Mall\Support\Packs;

use App\Models\User;
use Modules\Mall\Support\Packs\PackGrant;

/** A base without the store / VIP features: there is nothing to give. Every grant is "skipped" (false) and nothing is written. */
final class NullPackGrant implements PackGrant
{

    public function removeEventsWareFromUser(User $user, $id, $receiveType, $type)
    {
        return null;
    }

    public function addWareToUser(User $user, object $ware, $expire, $sender = null, $receiveType = null, $sendNotification = 1, array $packAttributes = [])
    {
        return false;
    }

    public function addEvintsWareToUser(User $user, object $ware, $expir, $sender = null, $receiveType = null, $isUsed = null, $feature = null, $message = null)
    {
        return false;
    }
}
