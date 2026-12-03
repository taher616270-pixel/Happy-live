<?php

namespace App\Console\Commands;

use App\Support\FeatureSwitchModules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * One-off for a base install that was seeded with the legacy app_features rows of features that are not installed: lists (or with
 * --apply deletes) the rows whose slug belongs to a module that is off (FeatureSwitchModules). A row of an installed feature, and
 * every slug the map does not know (any slug of a feature that is not installed), is never touched. Not run by a deploy.
 */
class AppFeaturesPruneToInstalled extends Command
{
    protected $signature = 'appgo:app-features-prune-to-installed {--apply : delete the rows instead of only listing them}';

    protected $description = 'List (or with --apply delete) the app_features rows of legacy features whose module is not installed';

    public function handle(): int
    {
        $slugs = array_values(array_filter(
            array_keys(FeatureSwitchModules::moduleOf()),
            fn (string $slug) => ! FeatureSwitchModules::moduleInstalled($slug)
        ));
        $rows = DB::table('app_features')->whereIn('slug', $slugs)->get(['id', 'slug', 'status']);
        foreach ($rows as $r) {
            $this->line(sprintf('  %4d  %-14s status=%d', $r->id, $r->slug, $r->status));
        }
        $this->line($rows->count() . ' row(s) belong to a feature that is not installed');
        if (! $this->option('apply') || $rows->isEmpty()) {
            return 0;
        }

        DB::table('app_features')->whereIn('id', $rows->pluck('id'))->delete();
        foreach ($rows as $r) {
            Cache::forget("app_feature_status_{$r->slug}");
        }
        $this->line($rows->count() . ' row(s) deleted');

        return 0;
    }
}
