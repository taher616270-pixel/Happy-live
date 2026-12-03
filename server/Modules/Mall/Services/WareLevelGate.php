<?php

namespace Modules\Mall\Services;

use Illuminate\Http\JsonResponse;

/**
 * The one answer to "may this user hold this ware?" for a level-locked product (#645, #292).
 *
 * `wares.level` locks a product to a VIP: the user needs an ACTIVE VIP (is_used = 1, not expired) of that level or
 * higher. Every route that charges for a ware asks here, before
 * any coin moves.
 */
final class WareLevelGate
{
    /** May $userId (the one who ends up holding the ware) hold $ware? */
    public static function allows(int $userId, \Illuminate\Database\Eloquent\Model $ware): bool
    {
        return ! $ware->level || (bool) \App\Support\UserPayload::value(null, 'membership_held', $userId, false, ['level' => $ware->level]);
    }

    /** The refusal to answer with, or null when the ware is open to $userId. */
    public static function refusal(int $userId, \Illuminate\Database\Eloquent\Model $ware): ?JsonResponse
    {
        if (self::allows($userId, $ware)) {
            return null;
        }

        return \App\Helpers\Common::apiResponse(0, __('mall::api.buyVip', ['level' => $ware->level]), null, 404);
    }
}
