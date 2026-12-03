<?php

namespace Modules\Levels\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Exception;
use Modules\Levels\Repositories\LevelTierRepository;

/**
 * The level-badge list the app shows: the user ladders in chunks of ten (GET levels/badges). It answered from the VIP controller
 * before the levels were a feature of their own.
 */
class LevelBadgesController extends Controller
{
    public function __construct(private readonly LevelTierRepository $tiers) {}

    public function badges()
    {
        return $this->answer(fn () => $this->tiers->getLevelGroups());
    }

    private function answer(callable $groups)
    {
        try {
            return Common::apiResponse(true, 'success', $groups());
        } catch (Exception $e) {
            \Log::error('LevelBadgesController failed', ['class' => get_class($e), 'error' => $e->getMessage()]);

            return Common::apiResponse(false, __('api_responses.something_went_wrong'), null, 400);
        }
    }
}
