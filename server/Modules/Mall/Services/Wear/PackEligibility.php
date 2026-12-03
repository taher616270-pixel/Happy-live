<?php

namespace Modules\Mall\Services\Wear;

use Modules\Mall\Models\Pack;
use App\Support\FeatureCalls;

/**
 * The one answer to "does this pack still hold its item", for every wear, refresh, read and
 * clean-up (#607). Three things end a pack and the older code checked a different one each time:
 * the row is deleted, its time is over, or it came with a VIP and that VIP is gone or over
 * (VIP's findByIdWithPack never looked at the parent).
 *
 * Two questions, not one:
 *  - holdsItem(allowUnstarted: true)  a user may put it on: a bought pack not yet opened
 *    (expire NULL, days > 0) counts, and wearing it starts its clock.
 *  - holdsItem(allowUnstarted: false) it is worn: the clock is running or the pack is permanent.
 *    Readers, refresh and the clean-up use this one and never open a clock themselves.
 */
final class PackEligibility
{
    /**
     * @param  array<int, true>|null  $validVips  ids of the user's VIPs that are still on, when the caller
     *                                            already has them (one query for a whole set of packs)
     */
    public static function holdsItem(Pack $pack, bool $allowUnstarted, ?array $validVips = null): bool
    {
        if ($pack->deleted_at !== null) {
            return false;
        }

        if ($pack->expire === null) {
            // never opened: a user may put it on (wear() starts its clock, or leaves a legacy pack with days 0 permanent,
            // as Pack::scopeStillHeld and the bag always treated it); it is not WORN until it is opened.
            if (! $allowUnstarted) {
                return false;
            }
        } elseif ((int) $pack->expire !== 0 && (int) $pack->expire < time()) {
            return false;
        }

        if ($pack->vip_user_id !== null) {
            $validVips ??= self::validVips((int) $pack->user_id);

            return isset($validVips[(int) $pack->vip_user_id]);
        }

        return true;
    }

    /**
     * The same, for many users in ONE query.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<int, true>>  userId => [vipId => true]
     */
    public static function validVipsForUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        // the VIP feature answers (vip.valid_ids); without it nobody has a VIP that is on
        $answer = FeatureCalls::call('vip.valid_ids', [], array_values($userIds));

        return is_array($answer) ? $answer : [];
    }

    /**
     * The user's VIPs that are on: not deleted, not past their end, and switched ON with the main VIP button (#651): a VIP
     * that is off holds none of its items. The VIP feature decides (vip.valid_ids); without it there is none.
     *
     * @return array<int, true>
     */
    public static function validVips(int $userId): array
    {
        return self::validVipsForUsers([$userId])[$userId] ?? [];
    }
}
