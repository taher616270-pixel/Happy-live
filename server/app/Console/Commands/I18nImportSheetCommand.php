<?php

namespace App\Console\Commands;

use App\Support\I18n\Sheet\SheetRejected;
use App\Support\I18n\Sheet\TranslationSheet;
use Illuminate\Console\Command;

/** I18N-6: a translated sheet back in. A preview unless --apply. */
class I18nImportSheetCommand extends Command
{
    protected $signature = 'i18n:import-sheet {file} {language} {scope : app, panel or content} {--apply}';

    protected $description = 'Import a translated sheet (preview unless --apply)';

    public function handle(): int
    {
        try {
            $r = TranslationSheet::import((string) $this->argument('file'), (string) $this->argument('language'), (string) $this->argument('scope'), ! $this->option('apply'));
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

        $this->line($r['dry_run'] ? 'PREVIEW - nothing was written. Add --apply to write.' : 'Applied.');
        $this->line(sprintf('rows %d: %d to write, %d unchanged, %d empty, %d unknown ref, %d out of scope, %d refused', $r['rows'], $r['applied'], $r['unchanged'], $r['empty'], $r['unknown_ref'], $r['out_of_scope'], $r['rejected']));
        if ($r['rejected_by'] !== []) {
            $this->line('refused by: ' . json_encode($r['rejected_by']));
        }
        foreach ($r['samples'] as $s) {
            $this->line("  row {$s['row']}: {$s['why']}");
        }

        return self::SUCCESS;
    }
}
