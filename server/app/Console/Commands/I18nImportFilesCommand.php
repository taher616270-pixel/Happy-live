<?php

namespace App\Console\Commands;

use App\Support\I18n\TranslationImporter;
use Illuminate\Console\Command;

/** I18N-2: first load of the language files into the translation tables. Insert-only: safe to run twice. */
class I18nImportFilesCommand extends Command
{
    protected $signature = 'i18n:import-files {--dry-run : count what would be written and write nothing}';

    protected $description = 'Import resources/lang (JSON, PHP groups, module files) into translation_keys/translation_values';

    public function handle(): int
    {
        $report = TranslationImporter::forApp()->importFiles((bool) $this->option('dry-run'), refresh: false);

        return I18nReport::print($this, $report, (bool) $this->option('dry-run'));
    }
}
