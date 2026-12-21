<?php

namespace Modules\GamesUtd\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use Modules\GamesUtd\Services\Studio\StudioWallet;
use Modules\GamesUtd\Support\Studios\StudioNumbers;
use Modules\GamesUtd\Support\Wave\WaveSettings;
use Modules\GamesUtd\Support\Wave\WaveSourceGuard;

/**
 * Since 2.3.1 the second studio plays only with a source check set. A server that had it open without one stops
 * offering its games, so its admins are told why and what to do. The switch and the settings stay as they are.
 */
class TellTheAdminAStudioHasNoSourceCheck implements FeatureUpgradeTask
{
    public function run(): int
    {
        if (! StudioNumbers::enabled(WaveSettings::CODE) || WaveSourceGuard::isSet()) {
            return 0;
        }
        // The labels are read here too: on an upgrade the new language files may not be loaded yet.
        app('translator')->addNamespace('games_utd', module_path('GamesUtd', 'Resources/lang'));
        app(StudioWallet::class)->announceBlock(StudioNumbers::number(WaveSettings::CODE) ?? 2, WaveSourceGuard::NOT_SET);

        return 1;
    }
}
