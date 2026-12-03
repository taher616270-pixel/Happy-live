<?php

namespace Modules\Levels\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Levels\Entities\LevelTier;

class LevelCurveService
{
    /** The most the generator's last level may ask for (exact in a JS number, so the preview never rounds it). */
    public const MAX_LAST_EXP = 100_000_000_000_000;

    /** What the work settings form offers before the admin types — PROPOSAL awaiting the owner. */
    public const DEFAULT_FIRST_EXP = 500;
    public const DEFAULT_LAST_EXP = 50_000_000;

    /**
     * Build a cumulative exp curve that starts at $firstExp and ends EXACTLY at $lastExp. What is rounded is the DIFFERENCE between one level and the next
     * (to three significant digits, so it reads easily and the climb stays even), and a difference never falls below the one before it: the climb only ever gets steeper, by an even
     * rate, like the exact geometric path it follows. The thresholds are the sums of those differences, so they rise strictly. The rounded differences are
     * scaled so that they add up to the largest total that does not pass the last level; the few points left over go to the last difference (which stays
     * the largest), so the last level is the number the admin typed.
     *
     * @return array<int,int> level => cumulative exp threshold
     */
    public function generateToTarget(int $levels, int $firstExp, int $lastExp): array
    {
        if ($levels === 1) {
            return [1 => $firstExp];
        }
        if ($lastExp < $firstExp + $levels - 1) {
            throw ValidationException::withMessages([
                'last_exp' => __('The last level must be higher than the first by at least one point per level (:min or more).', ['min' => number_format($firstExp + $levels - 1)]),
            ]);
        }

        $steps = $levels - 1;
        $total = $lastExp - $firstExp;
        $ratio = $lastExp / $firstExp;

        $raw = [];
        for ($i = 1; $i <= $steps; $i++) {
            $raw[$i] = $firstExp * (($ratio ** ($i / $steps)) - ($ratio ** (($i - 1) / $steps)));
        }

        // the rounded differences grow with the scale, so the largest scale whose sum does not pass the total is found by halving
        $low = 0.0;
        $high = 2.0;
        while (array_sum($this->roundedDifferences($raw, $high)) <= $total) {
            $high *= 2;
        }
        for ($round = 0; $round < 80; $round++) {
            $mid = ($low + $high) / 2;
            if (array_sum($this->roundedDifferences($raw, $mid)) <= $total) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }

        $differences = $this->roundedDifferences($raw, $low);
        $differences[$steps] += $total - array_sum($differences);

        $curve = [1 => $firstExp];
        for ($i = 1; $i <= $steps; $i++) {
            $curve[$i + 1] = $curve[$i] + $differences[$i];
        }

        return $curve;
    }

    /** @param array<int,float> $raw the exact differences, rising; @return array<int,int> three significant digits, never below the one before, never below 1 */
    private function roundedDifferences(array $raw, float $scale): array
    {
        $out = [];
        $previous = 1;
        foreach ($raw as $i => $difference) {
            $value = $difference * $scale;
            if ($value >= 1000) {
                $magnitude = 10 ** ((int) floor(log10($value)) - 2);
                $value = round($value / $magnitude) * $magnitude;
            }
            $previous = max((int) round($value), $previous);
            $out[$i] = $previous;
        }

        return $out;
    }

    /**
     * Write the generated curve into vips rows of one type.
     * Existing rows keep their images; missing levels are created with an empty image the admin uploads later.
     * Levels above the curve length are
     * left untouched but must stay consistent with the new curve.
     *
     * @return array{updated:int,created:int}
     */
    public function apply(int $type, array $curve): array
    {
        $result = DB::transaction(function () use ($type, $curve) {
            $existing = DB::table('level_tiers')->where('type', $type)->lockForUpdate()->orderBy('level')->get();

            $byLevel = [];
            foreach ($existing as $row) {
                if (isset($byLevel[$row->level])) {
                    throw ValidationException::withMessages([
                        'type' => __('Duplicate rows exist for level :level of this type — clean them from the levels grid first.', ['level' => $row->level]),
                    ]);
                }
                $byLevel[$row->level] = $row;
            }

            // Rows outside the curve range (a level-0 row, or levels above the
            // curve length) are kept as-is but must stay consistent with the
            // new thresholds.
            $merged = $curve;
            foreach ($byLevel as $level => $row) {
                if (! isset($curve[$level])) {
                    $merged[$level] = (int) $row->exp;
                }
            }
            ksort($merged);
            $this->assertStrictlyAscending($merged);

            // Phase 1: park the affected rows on collision-free negative values,
            // because (type, exp) is unique and the new thresholds can interleave
            // with the old ones mid-rewrite.
            $rewriteIds = array_map(
                fn ($level) => $byLevel[$level]->id,
                array_filter(array_keys($curve), fn ($level) => isset($byLevel[$level]))
            );
            if ($rewriteIds) {
                DB::table('level_tiers')->whereIn('id', $rewriteIds)->update(['exp' => DB::raw('-id')]);
            }

            $now = now();
            $updated = 0;
            $created = 0;

            foreach ($curve as $level => $exp) {
                if (isset($byLevel[$level])) {
                    DB::table('level_tiers')->where('id', $byLevel[$level]->id)
                        ->update(['exp' => $exp, 'updated_at' => $now]);
                    $updated++;
                } else {
                    DB::table('level_tiers')->insert([
                        'type'       => $type,
                        'level'      => $level,
                        'exp'        => $exp,
                        'img'        => '',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $created++;
                }
            }

            return ['updated' => $updated, 'created' => $created];
        });

        LevelTier::flushLevelCaches();
        \Modules\Levels\Observers\LevelTierObserver::recalculate($type);

        return $result;
    }

    /**
     * Guard shared by the generator: thresholds must be strictly ascending by
     * level within a type, otherwise level resolution becomes ambiguous.
     *
     * @param array<int,int> $expByLevel level => exp, ksorted
     */
    public function assertStrictlyAscending(array $expByLevel): void
    {
        $prevLevel = null;
        $prevExp = null;

        foreach ($expByLevel as $level => $exp) {
            if ($prevExp !== null && $exp <= $prevExp) {
                throw ValidationException::withMessages([
                    'exp' => __('Exp must be strictly ascending: level :b (:y) does not exceed level :a (:x). Regenerate with more levels or remove the conflicting rows.', [
                        'a' => $prevLevel,
                        'x' => number_format($prevExp),
                        'b' => $level,
                        'y' => number_format($exp),
                    ]),
                ]);
            }
            $prevLevel = $level;
            $prevExp = $exp;
        }
    }
}
