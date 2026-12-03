<?php

namespace Modules\Levels\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Levels\Contracts\LevelTierCatalog;
use Modules\Levels\Services\UserLevelsAnswer;
use Modules\Levels\Support\LevelCenter;

class UserLevelsController extends Controller
{
    public function __construct(private readonly UserLevelsAnswer $answer) {}

    public function userLevels(Request $request)
    {
        $user = $request->user()->fresh();
        event('user.levels_viewed', [$user]);

        $data = $this->answer->userChargeLevel($user);

        return Common::apiResponse(true, 'success', $data);
    }

    public function userLevelDetails(Request $request)
    {
        $user = $request->user()->fresh();
        event('user.levels_viewed', [$user]);
        $user = $user->fresh();

        $catalog = app(LevelTierCatalog::class);
        $current = $user->senderLevel;
        $next = $current ? $catalog->nextAfter(2, (int) $current->level) : ($catalog->byType(2)[0] ?? null);
        $remaining = $next ? max(0, $next->exp - $user->total_sender_diamonds) : 0;

        return Common::apiResponse(true, 'success', [
            'receiver_img' => $user->receiverLevel?->img ?? '',
            'sender_img' => $user->senderLevel?->img ?? '',
            'sender_level' => intval($user->senderLevel?->level),
            'next_sender_level' => intval($next?->level ?? $current?->level ?? 0),
            'remaining_to_next_level' => $remaining,
            'sender_per' => round(LevelCenter::per($user), 6),
        ]);
    }
}
