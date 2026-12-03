<?php

namespace Tests\Support;

/**
 * The rule behind `php tests/Support/panel_ui_baseline.php`: the ratchet file only moves DOWN. A count that
 * would go up, or a file that would appear in it, is refused unless the caller passes --allow-raise on purpose.
 */
final class PanelUiBaseline
{
    /**
     * @param  array<string, array<string, int>>  $old       metric => file => ceiling (what is committed)
     * @param  array<string, array<string, int>>  $measured  metric => file => count now
     * @return list<string> one line per refused increase / new file
     */
    public static function raises(array $old, array $measured): array
    {
        $problems = [];
        foreach ($measured as $metric => $files) {
            foreach ($files as $file => $count) {
                if (!isset($old[$metric][$file])) {
                    $problems[] = "{$metric}: {$file} is not in the baseline (a new file starts at zero, not at {$count})";
                } elseif ($count > $old[$metric][$file]) {
                    $problems[] = "{$metric}: {$file} would go from {$old[$metric][$file]} up to {$count}";
                }
            }
        }

        return $problems;
    }
}
