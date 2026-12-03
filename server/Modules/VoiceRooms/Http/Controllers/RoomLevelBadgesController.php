<?php

namespace Modules\VoiceRooms\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Exception;
use App\Support\FeatureCache;
use Modules\VoiceRooms\Entities\RoomLevelTier;

/**
 * GET rooms/level-badges: the room's level ladder (level, badge, exp). The room level belongs to the rooms, not to the user levels;
 * it was answered by the VIP controller and then the levels module only because the rows sit in the same ladder table (type 4).
 */
class RoomLevelBadgesController extends Controller
{
    public function index()
    {
        try {
            $groups = FeatureCache::for('rooms')->remember(RoomLevelTier::CACHE_KEY, 3600, function () {
                return [
                    'room_level' => RoomLevelTier::query()->orderBy('level')->get()->map(fn ($tier) => [
                        'level' => $tier->level,
                        'badge' => $tier->img,
                        'exp' => $tier->exp ?? 0,
                    ])->all(),
                ];
            });

            return Common::apiResponse(true, 'success', $groups);
        } catch (Exception $e) {
            \Log::error('RoomLevelBadgesController failed', ['class' => get_class($e), 'error' => $e->getMessage()]);

            return Common::apiResponse(false, __('api_responses.something_went_wrong'), null, 400);
        }
    }
}
