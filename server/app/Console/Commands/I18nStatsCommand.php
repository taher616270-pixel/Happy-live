<?php

namespace App\Console\Commands;

use App\Support\I18n\TranslationStats;
use Illuminate\Console\Command;

/** I18N-2: recompute the completeness counters (nightly, and after a big import). */
class I18nStatsCommand extends Command
{
    protected $signature = 'i18n:stats';

    protected $description = 'Recompute translation completeness per language and scope';

    public function handle(): int
    {
        $labels = [1 => 'app', 2 => 'panel', 3 => 'content'];
        foreach (TranslationStats::recompute() as $row) {
            $this->line(sprintf('%-8s %-8s %6d / %-6d stale %d', $row['language_code'], $labels[$row['scope']], $row['translated'], $row['total'], $row['stale']));
        }

        return self::SUCCESS;
    }
}
