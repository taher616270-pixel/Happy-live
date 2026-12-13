<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Concerns;

use Modules\Wallet\Services\Charges\CoinMovementSources;
use Modules\AgencyApp\Support\SettingsNormalizers;
use Modules\Wallet\Support\CoinLogOwners;
use Modules\Wallet\Support\DiamondStatisticsSources;
use Modules\Wallet\Support\WithdrawalSources;

/**
 * The M1 registries are process-wide (a feature registers once, from its provider, and a worker lives for thousands of requests).
 * A test that empties one to prove "feature not installed", or registers a fake, must put the real registrations back, or the
 * next test's boot finds a foreign owner on a name and refuses it (a LogicException at boot, by design).
 */
trait RestoresM1Registries
{
    protected function restoreM1Registries(): void
    {
        WithdrawalSources::flush();
        CoinMovementSources::flush();
        CoinLogOwners::flush();
        SettingsNormalizers::flush();
        DiamondStatisticsSources::flush();

        WithdrawalSources::register(new \Modules\AgencyApp\Services\Agencies\AgencyWithdrawalSource(), 'agencies');
        WithdrawalSources::register(new \Modules\Bd\Services\Agencies\BdWithdrawalSource(), 'bd');
        \Modules\AgencyApp\Services\Agencies\AgencyWalletSeams::register();
        // the features that sell diamonds' statistics register their own tab while they are installed (the gifts' tab is the rooms': RoomDiamondStatistics)
        foreach (['Modules\VoiceRooms\Gifts\Services\RoomDiamondStatistics', 'Modules\Moment\Services\MomentDiamondStatistics'] as $statistics) {
            if (class_exists($statistics)) {
                $statistics::register();
            }
        }
    }
}
