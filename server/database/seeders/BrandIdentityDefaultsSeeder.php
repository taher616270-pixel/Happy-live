<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Brand identity DEFAULTS seeder (the name). The app's colours are not here: they are PanelColors' own rows, planted by the
 * 2026_11_11_000000_reduce_panel_colors_to_six migration.
 *
 * ROOT PROBLEM this fixes: on a fresh install the `settings` table carried ZERO
 * identity/colour rows. The mobile API still rendered fine (its ColorController
 * and RefreshThemeConfig middleware fall back to hard-coded defaults with `??`),
 * but the ADMIN panel's brand page reads the raw DB rows — so every field showed
 * blank. A buyer of the source then had to retype the whole identity by hand.
 *
 * The requirement: when the source is sold, the buyer must find name,
 * logo and colours ALREADY populated with sensible brand defaults; they edit or
 * clear them later if they wish, but must never rebuild everything from scratch.
 *
 * So we seed the identity keys as REAL rows using firstOrCreate:
 *   - A fresh clone gets branded, panel-visible defaults out of the box.
 *   - firstOrCreate (never updateOrCreate) means re-running NEVER overwrites a
 *     value an admin already entered in the panel — safe to run on a live install and
 *     on every future migrate+seed.
 *
 * Logo/favicon are intentionally NOT seeded to a file path here: the image is an
 * asset an admin uploads from the panel (a seeded path to a non-existent file
 * would render broken). The name is the safe, file-free defaults.
 */
class BrandIdentityDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        // The base carries no product name: the title is the install's own APP_NAME (Laravel's stock 'Laravel' counts as unset).
        // Read from the env, never from config('app.name'): the boot overwrites that one with the stored title (or a stale cached one),
        // so a reinstall on a warm cache seeded the old "Default" back.
        $name = '';
        foreach ([config('app.name_en_from_env'), config('app.name_from_env')] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '' && $candidate !== 'Laravel') {
                $name = $candidate;
                break;
            }
        }
        if ($name === '') {
            $name = 'App Go';
        }

        $defaults = [
            // ── Identity (name / title) ──────────────────────────────────────
            'app_title_en' => $name,
            'app_title_ar' => $name,
        ];

        foreach ($defaults as $key => $value) {
            $row = Setting::firstOrCreate(['key' => $key], ['value' => $value]);
            // a title that was left empty or holds the placeholder "Default" is not a name the buyer chose
            if (in_array($key, ['app_title_en', 'app_title_ar'], true) && in_array(trim((string) $row->value), ['', 'Default'], true)) {
                $row->update(['value' => $value]);
            }
        }
    }
}