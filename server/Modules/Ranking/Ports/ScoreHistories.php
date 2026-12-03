<?php

declare(strict_types=1);

namespace Modules\Ranking\Ports;

use Carbon\CarbonInterface;

/**
 * The registry of the features that can tell the ranking their points of the past (see {@see ScoreHistory}). The entries live in the
 * class (static), so every instance sees them whether or not the container shares one; registering the same class again (a provider
 * booting twice in one process) replaces it quietly; flush() is for tests. With nothing registered every section is empty.
 */
final class ScoreHistories
{
    /** @var array<class-string<ScoreHistory>, ScoreHistory> */
    private static array $histories = [];

    public function register(ScoreHistory $history): void
    {
        self::$histories[$history::class] = $history;
    }

    public static function flush(): void
    {
        self::$histories = [];
    }

    /** is any registered feature able to answer for this section */
    public function serves(string $section): bool
    {
        foreach (self::$histories as $history) {
            if (in_array($section, $history->sections(), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The points of $section in the window, summed member by member over every feature that serves it.
     *
     * @return array<int|string, float>
     */
    public function scores(string $section, CarbonInterface $from, ?CarbonInterface $to, bool $fromExclusive = false): array
    {
        $sum = [];
        foreach (self::$histories as $history) {
            if (! in_array($section, $history->sections(), true)) {
                continue;
            }
            foreach ($history->scores($section, $from, $to, $fromExclusive) as $member => $points) {
                $sum[$member] = ($sum[$member] ?? 0.0) + (float) $points;
            }
        }

        return $sum;
    }
}
