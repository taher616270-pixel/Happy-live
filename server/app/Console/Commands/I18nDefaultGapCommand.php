<?php

namespace App\Console\Commands;

use App\Models\Language;
use App\Support\I18n\DefaultLanguageGap;
use Illuminate\Console\Command;

/** The texts nobody has translated even after the default language filled in what it could, per language and scope (app, panel, content). */
class I18nDefaultGapCommand extends Command
{
    protected $signature = 'i18n:default-gap {--json : machine-readable output}';

    protected $description = 'Count the texts still untranslated after falling back to the default language, per language and scope';

    public function handle(): int
    {
        $rows = DefaultLanguageGap::compute();

        if ($this->option('json')) {
            $this->line(json_encode(['default' => Language::defaultCode(), 'rows' => $rows], JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $labels = [1 => 'app', 2 => 'panel', 3 => 'content'];
        $this->line('default language: ' . Language::defaultCode());
        foreach ($rows as $row) {
            $this->line(sprintf(
                '%-8s %-8s total %-6d missing %-6d filled by default %-6d default_language_gap %d',
                $row['language_code'], $labels[$row['scope']], $row['total'], $row['missing'], $row['filled_by_default'], $row['default_language_gap']
            ));
        }

        return self::SUCCESS;
    }
}
