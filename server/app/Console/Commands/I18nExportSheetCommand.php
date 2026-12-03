<?php

namespace App\Console\Commands;

use App\Support\I18n\Sheet\SheetRejected;
use App\Support\I18n\Sheet\TranslationSheet;
use Illuminate\Console\Command;

/** I18N-6: one language, one scope, as a sheet to translate. */
class I18nExportSheetCommand extends Command
{
    protected $signature = 'i18n:export-sheet {language} {scope : app, panel or content} {file : where to write it} {--format=xlsx : xlsx or csv}';

    protected $description = 'Export the texts of one language and scope as a spreadsheet';

    public function handle(): int
    {
        $format = (string) $this->option('format');
        if (! in_array($format, ['xlsx', 'csv'], true)) {
            $this->error('--format must be xlsx or csv.');

            return self::FAILURE;
        }

        try {
            $count = TranslationSheet::export((string) $this->argument('language'), (string) $this->argument('scope'), $format, (string) $this->argument('file'));
        } catch (\Throwable $e) {
            // only our own refusals have a message written to be read; anything else is logged and answered generically
            if (get_class($e) !== SheetRejected::class) {
                report($e);
                $this->error('The sheet could not be processed.');

                return self::FAILURE;
            }
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Wrote {$count} rows to " . $this->argument('file'));

        return self::SUCCESS;
    }
}
