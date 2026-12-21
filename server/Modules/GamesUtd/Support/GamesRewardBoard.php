<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;
use App\Models\User;

/**
 * The games board of the ranking prizes: the coins each player won in the finished period, best first, ties by member
 * id as text, descending. Deleted players are left out. Without a period it answers yesterday.
 */
final class GamesRewardBoard
{
    /** @return Collection<int, Fluent> rows of Fluent(user_id, exp) */
    public function __invoke(?CarbonInterface $start = null, ?CarbonInterface $end = null): Collection
    {
        $start ??= Carbon::yesterday()->startOfDay();
        $end ??= Carbon::yesterday()->endOfDay();

        $scores = array_filter(
            (new GamesScoreHistory())->scores('games', $start, $end),
            fn ($score, $member) => (float) $score != 0.0 && (string) $member !== '' && (string) $member !== '0',
            ARRAY_FILTER_USE_BOTH
        );
        if ($scores === []) {
            return collect();
        }

        uksort($scores, function ($a, $b) use ($scores) {
            $byScore = (float) $scores[$b] <=> (float) $scores[$a];

            return $byScore !== 0 ? $byScore : strcmp((string) $b, (string) $a);
        });

        $alive = User::query()->whereIn('id', array_keys($scores))->pluck('id')->flip();

        return collect($scores)
            ->filter(fn ($exp, $member) => $alive->has((int) $member))
            ->map(fn ($exp, $member) => new Fluent(['user_id' => (int) $member, 'exp' => (float) $exp]))
            ->values();
    }
}
