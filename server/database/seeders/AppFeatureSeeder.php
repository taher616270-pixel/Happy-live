<?php

namespace Database\Seeders;

use App\Models\AppFeature;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AppFeatureSeeder extends Seeder
{
    /**
     * Every slug the `appFeatureEnable:` middleware guards MUST have a row
     * here. AppFeatureService::isEnable() defaults a MISSING row to enabled,
     * so a slug without a row is a switch the admin cannot see and a gate that
     * never closes.
     * AppFeatureEnableContractTest fails the build if the two ever diverge again.
     *
     * Purged slugs must stay out of here so re-running the seeder can't
     * resurrect them.
     * name is ONE English text (never translated, never a key); name_ar
     * is written with the same text until that column is dropped.
     * image = packaged card art under public/images/app_features (the
     * panel serves these via asset(); admin uploads replace them per row).
     * The four event rows share events.svg — they render as ONE aggregate
     * card that takes the first member image.
     *
     * status is 1 on EVERY row on purpose: these features are live on
     * every running install. A row that lands with status = 0
     * would close a working feature the moment it is inserted, so a new row
     * is only ever created OPEN — an admin closes it from the panel, never
     * the seeder.
     */
    /**
     * The rows the installed features ask for ('app_feature.row' panel slot: name, name_ar, slug, image): each feature registers its own from
     * its provider, the seeder only plants them.
     *
     * @return list<array{name:string,name_ar:string,slug:string,image:?string}>
     */
    public static function rows(): array
    {
        return array_values(\App\Admin\Support\PanelSlots::all('app_feature.row'));
    }

    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        foreach (self::rows() as $feature) {
            if (! \App\Support\FeatureSwitchModules::moduleInstalled($feature['slug'])) {
                continue;   // a base without that feature plants no row for it
            }
            // a feature's name is ONE English text, like source code: never translated, never a key; name_ar carries the same text until that column goes
            $feature['name_ar'] = $feature['name'];
            $feature['image'] ??= null;

            $existing = AppFeature::query()->where('slug', $feature['slug'])->first();

            if ($existing === null) {
                DB::table('app_features')->insert($feature + [
                    // OPEN by default — see the class docblock. Never 0.
                    'status'     => 1,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);

                \App\Services\AppFeatureService::forgetStatus($feature['slug']);

                continue;
            }

            // Row already there: `status` is the admin's decision and is never
            // written here — re-running the seeder must not reopen a feature
            // an admin closed by hand. Only genuinely empty metadata columns
            // are backfilled, so panel edits survive too.
            $backfill = [];
            foreach (['name', 'name_ar', 'image'] as $column) {
                if ($feature[$column] !== null && ($existing->{$column} === null || trim((string) $existing->{$column}) === '')) {
                    $backfill[$column] = $feature[$column];
                }
            }

            if ($backfill !== []) {
                DB::table('app_features')->where('id', $existing->id)->update($backfill + ['updated_at' => Carbon::now()]);
                \App\Services\AppFeatureService::forgetStatus($feature['slug']);
            }
        }
    }
}
