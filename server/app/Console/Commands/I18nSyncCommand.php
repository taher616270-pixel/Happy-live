<?php

namespace App\Console\Commands;

use App\Support\I18n\TranslationImporter;
use App\Support\I18n\TranslationStats;
use Illuminate\Console\Command;

/**
 * I18N-2: run after every deploy. New keys come in; a value still marked "file" follows its file when the file changed (a
 * value an admin, the AI or a sheet wrote is never touched); a key that left the code is retired, not deleted.
 */
class I18nSyncCommand extends Command
{
    protected $signature = 'i18n:sync {--dry-run : count what would change and write nothing} {--force : retire keys even if that is more than a fifth of the active ones}';

    protected $description = 'Bring the translation tables up to date with the language files after a deploy';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $report = TranslationImporter::forApp()->importFiles($dry, refresh: true, force: (bool) $this->option('force'));

        if (! $dry) {
            \App\Support\I18n\TranslatableRegistry::backfill();
            TranslationStats::recompute();
        }

        $code = I18nReport::print($this, $report, $dry);

        return $report['retire_blocked'] === null ? $code : Command::FAILURE;
    }
}
