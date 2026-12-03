<?php

namespace Modules\Ranking\Console;

use Modules\Ranking\Repositories\RankingRepository;
use Modules\Ranking\Services\RankingScoreService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Rebuild the CURRENT bucket of the unified Redis ranking from the producers'
 * source-of-truth. Safety-net for the real-time RankingScoreService::add() path:
 * runs once on launch and every 15 min (Kernel) so the sorted sets self-heal
 * after a Redis flush/deploy and never drift for long.
 *
 * Each (section, period) is rebuilt atomically (temp key + RENAME via
 * RankingScoreService::replaceBucket) so a re-run never double-counts. ONLY the
 * current bucket is rebuilt — past buckets self-expire by TTL.
 *
 * Sources (each mirrors the live write path of the feature that produces it):
 *   wealth → the gifts' giftPrice per sender (a lucky gift's host cut left out) + the lucky box's turnover per user
 *   charm  → the gifts' giftPrice per receiver
 *   agency → the gifts' giftPrice per agency
 *   lucky  → the lucky box's turnover per user (SPENDING)
 *   games  → the coins won, per user
 *
 * Every source is asked of the feature that produces it through the ScoreHistory port (RankingRepository::sectionScores): the
 * ranking reads no table that is not its own, and a server without a producer simply has an empty section.
 */
class RankingBackfillCommand extends Command
{
    protected $signature = 'ranking:backfill {section?} {period?}';

    protected $description = 'Rebuild the current-bucket unified Redis ranking sets from the DB (safety-net for RankingScoreService).';

    public function handle(
        RankingRepository $repo,
        RankingScoreService $scores
    ): int {
        $sections = $this->argument('section')
            ? [$this->argument('section')]
            : RankingScoreService::SECTIONS;

        $periods = $this->argument('period')
            ? [$this->argument('period')]
            : RankingScoreService::PERIODS;

        $total = 0;
        foreach ($sections as $section) {
            if (!in_array($section, RankingScoreService::SECTIONS, true)) {
                $this->warn("Unknown section: {$section}");
                continue;
            }

            foreach ($periods as $period) {
                if (!in_array($period, RankingScoreService::PERIODS, true)) {
                    $this->warn("Unknown period: {$period}");
                    continue;
                }

                try {
                    $count = $this->backfillOne($repo, $scores, $section, $period);
                    $total += $count;
                    $this->info("ranking:backfill {$section}/{$period} → {$count} members");
                } catch (\Throwable $e) {
                    // One bad (section, period) must not abort the whole safety-net run.
                    Log::error('ranking:backfill failed', [
                        'section' => $section,
                        'period'  => $period,
                        'error'   => $e->getMessage(),
                    ]);
                    $this->warn("ranking:backfill {$section}/{$period} FAILED: {$e->getMessage()}");
                }
            }
        }

        $this->info("ranking:backfill done — {$total} total members across rebuilt buckets.");

        return self::SUCCESS;
    }

    private function backfillOne(
        RankingRepository $repo,
        RankingScoreService $scores,
        string $section,
        string $period
    ): int {
        // Watermark/tail rebuild — gap-safe against concurrent live ZINCRBYs.
        //
        // The atomic build-then-RENAME in replaceBucket() overwrites the live key,
        // so every gift/lucky write that lands during the DB read→build→rename gap
        // would be silently dropped. To recover them:
        //   1. capture a watermark BEFORE the base read,
        //   2. build the base from [windowStart, watermark] (inclusive) and RENAME,
        //   3. re-read the DB tail created_at > watermark — exactly the rows that
        //      wrote to the live key during the gap — and ZINCRBY them back.
        // The tail is read AFTER the RENAME so it sees the full gap; the strict ">"
        // vs the base's inclusive "<=" makes the two windows disjoint (no double-count).
        [$windowStart] = $repo->rankingPeriodWindow($period);
        $watermark = \Carbon\Carbon::now();

        // The section's sources, as the producing features report them: base = [from, to] inclusive; delta = (from, to];
        // tailAfter = everything after the watermark. The wealth board's two parts (gifts' giftPrice, lucky turnover) are summed by
        // the port's registry, so the incremental delta is by construction the SAME composition as the full base and can never
        // drift from the full-scan value.
        $base = fn ($from, $to) => $repo->sectionScores($section, $from, $to);
        $delta = fn ($from, $to) => $repo->sectionScores($section, $from, $to, true);
        $tailAfter = fn ($from) => $repo->sectionScores($section, $from, null, true);

        // INCREMENTAL MONTHLY PATH (the 3024-timeout fix).
        //
        // The monthly window spans ~30 days (~11.5M fair_luck_transactions rows), so
        // re-SUMming the full month every 15 min is what produces the MySQL 3024
        // timeouts. The hourly/daily/weekly windows are small, so they keep the proven
        // full base+tail rebuild each cycle (cheap, self-heals instantly).
        //
        // For monthly we keep the SAME overwrite-correctness (replaceBucket RENAME
        // zeroes any concurrent live-ZINCRBY drift) but feed it a DB-authoritative
        // [member => score] ACCUMULATOR instead of a fresh full-month SUM:
        //
        //   snapshot(t-1)  = DB SUM of [month-start, prevWatermark]  (stored in Redis)
        //   delta          = DB SUM of (prevWatermark, watermark]     (~1 cycle of rows)
        //   snapshot(t)    = snapshot(t-1) + delta                    (== full-month SUM
        //                                                              up to watermark)
        //   replaceBucket(snapshot(t)); mergeTail(gap > watermark); save snapshot(t)
        //
        // Because snapshot(t) is provably the full-scan SUM [month-start, watermark]
        // (the base case is the full SUM; each step adds a disjoint (prev, wm] delta),
        // the RENAME writes EXACTLY what the old full-month replaceBucket wrote — only
        // the DB read shrank from 30 days to ~15 min. The gap tail + RENAME-overwrite
        // semantics are untouched, so concurrent live writes behave identically.
        //
        // A full base rebuild happens ONCE per bucket: month rollover (new Y-m token →
        // no snapshot), Redis flush (snapshot/watermark gone), or a >24h-stale
        // watermark (cron gap → re-base rather than trust a huge missed delta).
        if ($period === 'monthly') {
            $prev = $scores->loadWatermark($section, $period);
            $snapshot = $scores->loadSnapshot($section, $period);

            $usable = $prev !== null
                && !empty($snapshot)
                && $prev->gte($windowStart)                       // not from a previous month
                && $prev->gte($watermark->copy()->subDay());      // not >24h behind

            if ($usable) {
                // Incremental: accumulate only the (prevWatermark, watermark] delta.
                $snapshot = $repo->mergeScoreMaps($snapshot, $delta($prev, $watermark));
            } else {
                // One-time full base rebuild for this bucket (rollover / flush / stale).
                $snapshot = $base($windowStart, $watermark);
            }

            // Overwrite the live bucket with the authoritative accumulator (drops any
            // concurrent live-ZINCRBY drift), then restore the post-watermark gap.
            $count = $scores->replaceBucket($section, $period, $snapshot);
            $scores->mergeTail($section, $period, $tailAfter($watermark));

            // Persist the accumulator + watermark AFTER the overwrite commits. A crash
            // before this just leaves the prior snapshot/watermark → next cycle redoes
            // the same disjoint delta (mergeScoreMaps is idempotent on the stored base,
            // never additive across runs), so no double-count.
            $scores->saveSnapshot($section, $period, $snapshot);
            $scores->saveWatermark($section, $period, $watermark);

            return $count;
        }

        // hourly/daily/weekly: full base + gap tail every cycle (small windows).
        $count = $scores->replaceBucket($section, $period, $base($windowStart, $watermark));

        $scores->mergeTail($section, $period, $tailAfter($watermark));

        return $count;
    }
}
