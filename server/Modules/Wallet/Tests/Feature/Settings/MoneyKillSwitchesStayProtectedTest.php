<?php

namespace Modules\Wallet\Tests\Feature\Settings;

use App\Services\Settings\SensitiveKeyGuard;
use Tests\TestCase;

/**
 * The money kill switches have a guarded writer of their own, so every feature that owns one declares it from its provider's register()
 * (SensitiveKeyGuard::protect): the generic settings savers then strip it and the Setting model refuses an unguarded write. A feature
 * that stops declaring its key leaves the switch writable by any settings page, and this fails. Each provider's register() is run here,
 * so the answer does not depend on which of the features the suite installed.
 */
class MoneyKillSwitchesStayProtectedTest extends TestCase
{
    private const PROVIDERS = [
        \Modules\Wallet\Providers\WalletServiceProvider::class => ['stop_charge'],
        \Modules\Bd\Providers\BdServiceProvider::class => ['bd_stop_charge'],
        \Modules\AgencyApp\Providers\AgencyAppServiceProvider::class => ['agency_target_system'],
        \Modules\Targets\Providers\TargetsServiceProvider::class => ['agency_target_system'],
        \Modules\AdminPositions\Providers\AdminPositionsServiceProvider::class => ['region_entity_stop_charge', 'country_entity_stop_charge'],
        \Modules\Invitation\Providers\InvitationServiceProvider::class => ['stop_invite_code'],
        \Modules\Gifts\Providers\GiftsServiceProvider::class => ['close_open_gifts'],
    ];

    public function test_every_money_key_is_declared_by_the_feature_that_owns_it(): void
    {
        foreach (self::PROVIDERS as $provider => $keys) {
            $this->assertTrue(class_exists($provider), $provider);
            (new $provider($this->app))->register();

            foreach ($keys as $key) {
                $this->assertTrue(SensitiveKeyGuard::isProtected($key), "{$provider} no longer protects {$key}");
            }
        }
    }

    public function test_the_target_period_cache_slot_is_spoof_sensitive(): void
    {
        (new \Modules\AgencyApp\Providers\AgencyAppServiceProvider($this->app))->register();

        $this->assertContains('agency_target_period', SensitiveKeyGuard::spoofSensitiveKeys());
    }
}
