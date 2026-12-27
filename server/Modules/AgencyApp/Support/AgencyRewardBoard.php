<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

use App\Support\Boundaries;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;
use Modules\AgencyApp\Entities\Agency;
use Modules\Ranking\Repositories\RankingRepository;

/**
 * The agency board of the ranking prizes: the points the agency board of the ranking holds for the finished period (RankingRepository::rewardBoard, the
 * same answer and the same tie order the live board shows), an agency that is deleted (or not a host agency) left out as the board leaves it out. The
 * prize of an agency goes to its owner's bag, and what the owner does with it is his (owner decision 2026-11-24): a row names the owner as `user_id` and
 * nothing else (a row carrying `agency_id` would be paid to the user whose id is that number: the payout reads `<type>_id` first). An agency with no
 * owner, or whose owner is gone, keeps its place with nobody to pay, so the agency below it is not moved up to a place the board does not show it at.
 * Registered with RewardBoards by AgencyAppServiceProvider; with no period it answers yesterday.
 */
final class AgencyRewardBoard
{
    /** @return Collection<int, Fluent> rows of Fluent(user_id, exp), user_id null for a place nobody is paid for */
    public function __invoke(?CarbonInterface $start = null, ?CarbonInterface $end = null): Collection
    {
        $start ??= Boundaries::range(Boundaries::DAY, now()->subDay())[0];
        $end ??= Boundaries::window(Boundaries::DAY, now()->subDay())[1];

        $scores = app(RankingRepository::class)->rewardBoard('agency', $start, $end);
        if ($scores === []) {
            return collect();
        }

        $owners = Agency::query()->whereIn('id', array_map('intval', array_keys($scores)))->pluck('app_owner_id', 'id');
        $alive = User::query()->whereIn('id', $owners->filter()->values()->all())->pluck('id')->flip();

        return collect($scores)
            ->filter(fn ($exp, $agencyId) => $owners->has((int) $agencyId))
            ->map(function ($exp, $agencyId) use ($owners, $alive) {
                $owner = (int) $owners[(int) $agencyId];

                return new Fluent(['user_id' => $owner !== 0 && $alive->has($owner) ? $owner : null, 'exp' => (float) $exp]);
            })
            ->values();
    }
}
