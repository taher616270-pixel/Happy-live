<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Features\FeatureRegistry;
use App\Features\PanelScreensRegistrar;
use Illuminate\Console\Command;

/**
 * Freeze the feature registry to bootstrap/cache/features.php.
 */
class FeatureCacheCommand extends Command
{
    protected $signature = 'feature:cache {--strict : exit 1 when any feature failed to load}';

    protected $description = 'Read every enabled Modules/*/feature.json and freeze the registry to bootstrap/cache/features.php';

    public function handle(): int
    {
        $registry = FeatureRegistry::make();
        $count = $registry->cache();
        $failed = $registry->failed() + (new PanelScreensRegistrar($registry))->conflicts();
        // every medal kind a live feature registered has its row (idempotent; nothing answers the name without the medals feature)
        try {
            \App\Support\FeatureCalls::call('medals.sync_kinds', []);
        } catch (\Throwable $e) {
            $this->warn('  medal kinds not synced (no database yet?): ' . $e->getMessage());
        }

        $this->info('Registry cached for the ' . \App\Features\FeatureChannel::current() . " channel: {$count} feature(s)" . ($registry->order() ? ' (' . implode(', ', $registry->order()) . ')' : ''));
        foreach ($failed as $module => $reason) {
            $this->warn("  failed: {$module} - {$reason}");
        }

        return ($failed !== [] && $this->option('strict')) ? self::FAILURE : self::SUCCESS;
    }
}
