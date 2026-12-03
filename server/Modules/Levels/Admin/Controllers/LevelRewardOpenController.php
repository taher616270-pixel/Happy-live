<?php

namespace Modules\Levels\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Facades\Admin;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Modules\Levels\Entities\LevelInterval;
use Modules\Levels\Entities\LevelTier;

/**
 * The «Rewards» button of a level row: opens the reward editor of that one level. A level's rewards are the rewards of the interval that starts and
 * ends at it (the jobs that pay a level up pick the narrowest interval that covers the level). An interval that exists is opened by a plain link (GET,
 * browse permission); the first press on a level that has none is a POST (create permission) that makes it once, under one lock per ladder and level.
 */
class LevelRewardOpenController extends MainController
{
    /** the two ladders a level reward can sit on (the charge ladder has no rewards by owner decision) */
    public const TYPES = [1, 2];

    public static function mayOpen(): bool
    {
        $user = Admin::user();

        return $user !== null && ($user->can('*') || $user->can('browse-reward-level-interval'));
    }

    public static function mayCreate(): bool
    {
        $user = Admin::user();

        return self::mayOpen() && ($user->can('*') || $user->can('create-level-interval'));
    }

    /** the interval that starts and ends at this level of this ladder (the oldest if there are several), or null */
    public static function exactInterval(int $type, int $level): ?LevelInterval
    {
        return LevelInterval::query()->where('type', $type)->where('min', $level)->where('max', $level)->orderBy('id')->first();
    }

    public function open(int $tier): RedirectResponse
    {
        $row = LevelTier::query()->findOrFail($tier);
        abort_unless(in_array((int) $row->type, self::TYPES, true), 404);
        abort_unless(self::mayOpen(), 403);

        $interval = self::exactInterval((int) $row->type, (int) $row->level);
        if ($interval === null) {
            abort_unless(self::mayCreate(), 403);
            try {
                // two presses at once: the second waits, then finds the interval the first made
                $interval = Cache::lock('level-reward-open:' . $row->type . ':' . $row->level, 10)->block(3, function () use ($row) {
                    return self::exactInterval((int) $row->type, (int) $row->level)
                        ?? LevelInterval::query()->create(['type' => $row->type, 'min' => $row->level, 'max' => $row->level, 'name' => __('Level') . ' ' . $row->level]);
                });
            } catch (LockTimeoutException) {
                abort(409);
            }
        }

        return redirect(admin_url('reward_level_interval/' . $interval->id));
    }

    /** the old address of the charge ladder page: the Charge tab of the level list */
    public function chargeAddress(): RedirectResponse
    {
        return redirect(admin_url('vips?tab=Appcharge'));
    }
}
