<?php

declare(strict_types=1);

namespace Modules\Ranking\Ports;

use Illuminate\Pagination\LengthAwarePaginator;

/**
 * A board section the base does not own (K1): the feature that owns the section turns the scores Redis holds into rows and says how
 * they are shown. Registered by the feature's provider in {@see RankingSources}.
 */
interface RankingSource
{
    /** the board section it serves, e.g. 'agency' */
    public function section(): string;

    /**
     * Turn the Redis top ($topN rows of member + score, biggest first) into the rows of the board.
     *
     * @param  array<int, array{member: string, score: float}>  $topN
     */
    public function hydrate(array $topN): LengthAwarePaginator;

    /** The response form of the hydrated rows (the section's own API resource). */
    public function present(mixed $rows): mixed;
}
