<?php

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;

class LanguageSeeder extends Seeder
{
    /**
     * The languages the base ships: English, the language the texts are written in, and Arabic, complete. Any other language is
     * the customer's own: they add it from the Languages screen and translate it by hand.
     *
     * `is_default` is set on exactly one row; App\Models\Language::saving() demotes any other row, so re-running this seeder cannot produce two
     * defaults. `native_name` labels the language inside the admin panel (the Languages grid/form and the per-language tabs built from
     * Language::nativeNames()). The mobile app does NOT build its picker from this table: that list is hard-coded in AppLanguage.supported
     * (app repo, lib/src/core/language/app_language.dart), so adding a row here enables a language server-side only -- the app also needs an
     * entry there plus assets/translations/<code>.json.
     *
     * An install that already has other languages keeps them: this seeder only adds the two rows below and never touches an existing one.
     */
    public function run(): void
    {
        $languages = [
            ['code' => 'en',  'name' => 'English',    'native_name' => 'English',   'direction' => 'LTR', 'is_enabled' => true,  'is_default' => true],
            ['code' => 'ar',  'name' => 'Arabic',     'native_name' => 'العربية',   'direction' => 'RTL', 'is_enabled' => true,  'is_default' => false],
        ];

        foreach ($languages as $language) {
            $existing = Language::withTrashed()->where('code', $language['code'])->first();

            // A language an admin deleted stays deleted: re-seeding must neither resurrect it nor collide with its unique code.
            if ($existing?->trashed()) {
                continue;
            }

            if ($existing) {
                // Never re-enable or re-default a language an admin switched
                // off from the panel; only fill in the descriptive columns.
                $existing->fill([
                    'name' => $existing->name ?: $language['name'],
                    'native_name' => $existing->getAttribute('native_name') ?: $language['native_name'],
                    'direction' => $language['direction'],
                ])->save();

                continue;
            }

            Language::create($language);
        }

        Language::flushRegistry();
    }
}
