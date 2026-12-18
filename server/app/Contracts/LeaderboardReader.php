<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * The read function of a board whose source is `reader` (a board filtered by a member, like "who sent gifts to X"). The feature that owns the board
 * implements it over its own records; the base only names it. The feature does its own ordering and totals: nothing here ranks anything.
 *
 * top(): the highest members of $period, best first, at most $limit rows, each ['member_id' => int, 'score' => int|float|string].
 * $memberId is the member the board is filtered by (the receiver of a `receiver` board); a `global` board is called with null.
 */
interface LeaderboardReader
{
    /** @return list<array{member_id:int,score:int|float|string}> */
    public function top(string $period, int $limit, ?int $memberId = null): array;
}
