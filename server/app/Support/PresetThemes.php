<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The seven ready-made themes of the Themes package (classic, naqi, asri,
 * zujaji, mico, Naddy Star, V-One), planted as theme rows exactly as their
 * preset files declare them.
 *
 * The presets only ever made a theme when the admin pressed "from
 * template" in the panel, and on this host nobody had: the themes table
 * was empty, app-check answered theme id 0 with no looks, and the owner
 * saw none of his themes installed or shown. Planting is insert-if-missing
 * by name (a theme the owner made or edited in the panel is never
 * touched), looks are filtered to what the features declare right now
 * exactly as the panel's from-template does, and classic is activated
 * only when no theme is active yet. Runs in the base; the signed Themes
 * module is not edited.
 */
final class PresetThemes
{
    public static function plant(): void
    {
        try {
            if (! is_dir(base_path('Modules/Themes'))
                || ! Schema::hasTable('f_themes__themes')
                || ! Schema::hasTable('f_themes__theme_looks')
                || ! class_exists(\Modules\Themes\Services\ThemeTemplates::class)) {
                return;
            }
            $existing = DB::table('f_themes__themes')->pluck('id', 'name')->all();
            $declared = \Modules\Themes\Services\DeclaredLooks::all();
            $classicId = null;
            foreach (\Modules\Themes\Services\ThemeTemplates::all() as $template) {
                if (isset($existing[$template['name']])) {
                    if ($template['key'] === 'classic') {
                        $classicId = (int) $existing[$template['name']];
                    }
                    continue;
                }
                $looks = array_filter(
                    $template['looks'],
                    static fn (string $look, string $point): bool => isset($declared[$point]['looks'][$look]),
                    ARRAY_FILTER_USE_BOTH
                );
                $theme = \Modules\Themes\Services\ThemeBook::save(null, $template['name'], $looks, fromTemplate: true);
                if ($template['key'] === 'classic') {
                    $classicId = (int) $theme->id;
                }
            }
            $active = Schema::hasTable('settings')
                ? (int) (DB::table('settings')->where('key', 'active_theme_id')->value('value') ?? 0)
                : 0;
            if ($active <= 0 && $classicId !== null) {
                \Modules\Themes\Services\ThemeBook::activate($classicId);
            }
        } catch (\Throwable) {
            // tables not ready yet must not break boot; the next request plants
        }
    }
}
