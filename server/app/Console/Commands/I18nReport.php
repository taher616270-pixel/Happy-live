<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** I18N-2: the one-screen summary the import and sync commands print. */
final class I18nReport
{
    public static function print(Command $command, array $report, bool $dryRun): int
    {
        $command->line($dryRun ? 'DRY RUN - nothing was written.' : 'Done.');
        $command->line(sprintf('keys: %d seen, %d new, %d existing, %d updated, %d reactivated, %d retired (orphan)', $report['keys_total'], $report['keys_new'], $report['keys_existing'], $report['keys_updated'], $report['keys_reactivated'], $report['keys_orphaned']));
        $command->line(sprintf('values: %d new, %d rewritten from a changed file, %d left as they were, %d refused by the content rule (a text that carries markup, links or placeholders its source does not)', $report['values_new'], $report['values_updated'], $report['values_kept'], $report['values_rejected']));
        foreach ($report['rejected'] ?? [] as $r) {
            $command->warn(sprintf('REFUSED text: feature %s, language %s, key %s (%s)', $r['feature'], $r['language'], $r['key'], implode(', ', $r['reasons'])));
        }
        $command->line(sprintf('scope: %d panel only, %d app/API only, %d both, %d unclassified (shown in the panel with its own filter)', $report['scope_panel_only'], $report['scope_app_only'], $report['scope_both'], $report['unclassified']));
        if ($report['retire_blocked'] !== null) {
            $command->error(sprintf('REFUSED to retire %d of %d active keys: the lang files look empty or truncated. Nothing was retired. Fix the files, or pass --force if this is really what you want.', $report['retire_blocked']['would_retire'], $report['retire_blocked']['active']));
        }
        if ($report['skipped_languages'] !== []) {
            $command->line('skipped (not in the languages table, or deleted): ' . implode(', ', $report['skipped_languages']));
        }
        if ($report['languages_changed'] !== []) {
            $command->line(($dryRun ? 'would change bundles of: ' : 'bundles republished: ') . implode(', ', $report['languages_changed']));
        }

        return Command::SUCCESS;
    }
}
