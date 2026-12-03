<?php

declare(strict_types=1);

namespace Modules\Ranking\Ports;

use Carbon\CarbonInterface;

/**
 * PORT (ranking, read side): what a feature that produces ranking points can tell the ranking about the past, so the ranking
 * rebuilds a board from it (the 15-minute safety net, the on-read fallback, a prize payout) without naming the feature's tables.
 * The live side is {@see RankingFeed}: the producer says "points were earned" when it happens; this is the producer answering
 * "how many, between these two moments" when the ranking has to rebuild.
 *
 * A feature registers its history from its provider in {@see ScoreHistories}. A section nobody registered is an empty board, which is
 * what a base without that feature shows. One section may be served by several features (the wealth board is the gifts' giftPrice
 * plus the lucky box's turnover): the ranking adds their answers member by member.
 *
 * An implementation keeps no state (a worker lives for thousands of requests) and answers with the SAME composition as the live
 * RankingFeed calls of its feature, or the rebuilt board would differ from the live one.
 */
interface ScoreHistory
{
    /**
     * The board sections this history answers, from: wealth, charm, agency, lucky, games.
     *
     * @return list<string>
     */
    public function sections(): array;

    /**
     * The points of $section earned in a window, per member: the sum of the rows whose created_at is inside it.
     *
     * $from and $to are given in config('app.timezone') (the zone created_at is stored in). $to null = no upper bound. $from is
     * inclusive, or exclusive when $fromExclusive (the ranking asks for (watermark, now] and the rows after a watermark so two
     * windows never count a row twice). $to is always inclusive.
     *
     * A member with no points in the window is absent. Zero and null members are the ranking's to drop.
     *
     * @return array<int|string, float> member => points
     */
    public function scores(string $section, CarbonInterface $from, ?CarbonInterface $to, bool $fromExclusive = false): array;
}
