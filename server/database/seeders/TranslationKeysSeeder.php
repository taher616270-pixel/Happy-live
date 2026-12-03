<?php

namespace Database\Seeders;

use App\Support\I18n\TranslationImporter;
use App\Support\I18n\TranslationStats;
use Illuminate\Database\Seeder;

/**
 * The first load of the texts into the translation tables, so the Translations screen lists every text of the base from the first day:
 * the panel's and the server's texts from resources/lang (and the lang folders of the installed features), and the app's own texts from
 * database/i18n/app (owned by this repository: keys.json plus one <code>.json per language, and each feature's own Resources/i18n/app).
 *
 * Insert-only, like i18n:import-files: a text an admin edited is never touched, so it is safe on every db:seed. Runs after the languages
 * and after the installed features' seeders, so every language and every installed feature is in.
 */
class TranslationKeysSeeder extends Seeder
{
    public function run(): void
    {
        $importer = TranslationImporter::forApp();
        $importer->importFiles(false, refresh: false);

        $importer->importOwnedAppAssets(false, refresh: false);

        TranslationStats::recompute();
    }
}
