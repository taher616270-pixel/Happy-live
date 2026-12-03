<?php

namespace App\Console\Commands;

use App\Support\I18n\TranslationImporter;
use Illuminate\Console\Command;

/**
 * I18N-2: the app's own keys are the source of the "app" tab and of the bundle the app downloads. The directory holds
 * `<code>.json` (key => text) per language and, optionally, `keys.json` (a list of every key, for languages the app has no file for).
 */
class I18nImportAppAssetsCommand extends Command
{
    protected $signature = 'i18n:import-app-assets {dir : directory with <code>.json files and an optional keys.json} {--dry-run} {--refresh : rewrite values still marked "file" when the app file changed, and retire the app keys keys.json no longer lists} {--force : retire even when that is more than a fifth of the app keys}';

    protected $description = 'Import the app translation keys and their shipped texts';

    public function handle(): int
    {
        $dir = (string) $this->argument('dir');
        if (! is_dir($dir)) {
            $this->error("Not a directory: {$dir}");

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $report = TranslationImporter::forApp()->importAppAssets($dir, $dry, (bool) $this->option('refresh'), (bool) $this->option('force'));

        return I18nReport::print($this, $report, $dry);
    }
}
