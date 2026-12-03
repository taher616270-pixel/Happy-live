<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Features\FeatureAssets;
use App\Features\ModuleStatuses;
use Illuminate\Console\Command;

/**
 * Copies the public files of every enabled feature (Modules/<X>/Resources/public) to public/. feature:install does this for the
 * feature it installs; this is for a checkout or a deploy whose features were switched on by modules_statuses.json.
 */
class FeatureAssetsCommand extends Command
{
    protected $signature = 'feature:assets';

    protected $description = 'Publish the public files (images, animations, css, js) of the enabled features to public/';

    public function handle(): int
    {
        $statuses = (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
        $total = 0;
        foreach ((new ModuleStatuses($statuses))->all() as $module => $enabled) {
            if ($enabled === true) {
                $total += FeatureAssets::publish(base_path('Modules/' . $module));
            }
        }
        $this->info("Feature assets published: {$total} file(s) written.");

        return self::SUCCESS;
    }
}
