<?php

namespace Modules\Mall\Services\Packs;

use Modules\Mall\Models\Pack;

/**
 * Extracted from App\Helpers\Common.
 * Moved verbatim.
 * Common::hasInPack/hasColorInPack/hasColorInPackV2/hasInPackV2/
 * hasProfileFramePack/checkPackPrev/checkUserPacks are now one-line
 * delegators to this class.
 *
 * checkPack/checkPackV2/getUserDress/pack_get are the store's own questions about what a user wears.
 */
class PackAccessService
{
    public static function hasInPack($user_id, $type, $use_status = false)
    {
        if (in_array((int) $type, \Modules\Mall\Enums\WareType::behaviourTypes(), true)) {
            return \App\Support\FeatureCalls::call('vip.privilege_has', false, $user_id, (int) $type);
        }

        $ch =  self::checkPack($user_id, $type);
        if ($use_status) {
            $ch = $ch->where('is_used', 1);
        }

        return $ch->exists();
    }
    public static function hasColorInPack($user_id, $type, $use_status = false)
    {
        $query = Pack::query()
            ->with('ware')
            ->where('user_id', $user_id)
            ->where('type', $type)
            ->where(function ($q) {
                $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp);
            });

        if ($use_status) {
            $query->where('is_used', 1);
        }

        $pack = $query->first();

        return $pack?->ware?->color ?? '';
    }

    public static function hasColorInPackV2($userPacks, $type, $use_status = false)
    {
        $ch = self::checkPackV2($userPacks, $type);

        if ($use_status) {
            $ch = $ch->where('is_used', 1);
        }

        $pack = $ch->first();

        return $pack?->ware?->color ?? '';
    }

    public static function hasInPackV2($userPacks, $type, $use_status = false)
    {
        $ch =  self::checkPackV2($userPacks, $type);
        if ($use_status) {
            $ch = $ch->where('is_used', 1);
        }

        return $ch->isNotEmpty();
    }

    public static function hasProfileFramePack($user_id, $type, $use_status = false)
    {
        $ch =  self::checkPack($user_id, $type);
        if ($use_status) {
            $ch = $ch->where('is_used', 1);
        }
        $ch = $ch->first();
        return $ch->ware->img2 ?? '';
    }

    /*
      * 19 vip package
      * */
    public static function checkPackPrev($user_id, $type)
    {
        if (in_array((int) $type, \Modules\Mall\Enums\WareType::behaviourTypes(), true)) {
            return \App\Support\FeatureCalls::call('vip.privilege_has', false, $user_id, (int) $type);
        }

        return Pack::query()->where('user_id', $user_id)->where('type', $type)->where(function ($q) {
            $q->where('expire', 0)->orWhere('expire', '>=', time());
        })->where('is_used', 1)->exists();
    }

    public static function checkUserPacks($packs, $type)
    {
        return $packs->where('type', $type)
            ->where('is_used', 1)
            ->filter(function ($item) {
                return $item->expire == 0 || $item->expire >= time();
            });
    }

    public static function checkPack($userId, $type, $dress = null)
    {
        // the store owns the packs: its query (a Pack builder) is the answer; a base without it has no pack: the same
        // chain (->where()/->exists()/->first()) ends empty
        $pack = \App\Support\UserPayload::value(null, 'pack_query', $userId, null, ['type' => $type]);
        $pack ??= new \Modules\Mall\Support\NoPacksQuery();
        if ($dress != null) $pack->where('target_id', $dress);
        return $pack;
    }

    public static function checkPackV2($userPacks, $type, $dress = null)
    {
        $userPacks = collect($userPacks);

        return $userPacks->filter(function ($item) use ($type, $dress) {
            if ($item->type !== $type) return false;
            if ($dress !== null && $item->target_id !== $dress) return false;
            return $item->expire == 0 || $item->expire >= time();
        });
    }

    public static function getUserDress($user_id, $dress, $type, $item = 'img1', bool $isUsed = false)
    {

        $dr = '';
        if (!$dress) {
            return $dr;
        }
        $pack = self::checkPack($user_id, $type, $dress);

        if ($isUsed) {
            $pack->where('is_used', 1);
        }
        $pack = $pack->exists();
        if ($pack) {
            // the catalogue is the bag's: with no store installed nobody answers 'ware_field', and the worn image is read from the ware itself
            $dr = \App\Support\UserPayload::value(null, 'ware_field', $dress, null, ['type' => $type, 'field' => $item])
                ?? \Modules\Mall\Models\Ware::query()->where('id', $dress)->where('type', $type)->value($item);
        }

        return $dr ?: '';
    }

    public static function pack_get($key, $user_id)
    {
        // the store answers (#735: a behaviour privilege is asked of the one gate, not of a pack); no store, no pack
        return (bool) \App\Support\UserPayload::value(null, 'pack_worn', $user_id, false, ['key' => $key]);
    }
}
