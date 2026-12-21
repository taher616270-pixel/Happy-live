<?php

namespace Modules\GamesUtd\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use App\Features\ModuleStatuses;

/**
 * Switches off the separate games module (Modules/Games) that servers had before 2.3.0, when the games became part of
 * UTD Games. Two modules would register the same routes, panel places and feature calls. The old folder, its tables,
 * the users' game columns and the app_features row 'games' (the switch of the games tab) stay as they are.
 */
class SwitchOffTheRetiredGamesModule implements FeatureUpgradeTask
{
    public function run(): int
    {
        $file = (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
        if (! is_file($file)) {
            return 0;
        }

        $statuses = new ModuleStatuses($file, base_path('Modules'));
        if (($statuses->all()['Games'] ?? false) !== true) {
            return 0;
        }
        $statuses->disable('Games');

        return 1;
    }
}
