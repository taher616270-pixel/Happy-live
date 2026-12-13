<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Rbac;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use Modules\AgencyApp\Providers\AgencyAppServiceProvider;
use Modules\HostLevel\Providers\HostLevelServiceProvider;
use Modules\Milestones\Providers\MilestonesServiceProvider;
use Modules\RoleRewards\Providers\RoleRewardsServiceProvider;
use Modules\Bd\Providers\BdServiceProvider;
use Modules\Targets\Providers\TargetsServiceProvider;
use Tests\TestCase;

/**
 * wave5 W5-1: the agencies feature's handle-action entries (its actions, generic-delete owners and platform-only models) are
 * declared by the providers of the modules that own them, not by HandleActionPolicy. Without those providers the base lists
 * hold none of them; with them they are back, under the slug 'agencies'. The values themselves are pinned by
 * HandleActionListsGoldenTest.
 */
final class AgenciesHandleActionsRegistrationTest extends TestCase
{
    private const PROVIDERS = [
        AgencyAppServiceProvider::class,
        RoleRewardsServiceProvider::class,
        MilestonesServiceProvider::class,
        HostLevelServiceProvider::class,
        BdServiceProvider::class,
        TargetsServiceProvider::class,
    ];

    private const ACTIONS = [
        \Modules\AgencyApp\Actions\AcceptAgencyAction::class,
        \Modules\AgencyApp\Actions\KickOfAgencyAction::class,
        \Modules\AgencyApp\Actions\PayEarningsAction::class,
        \Modules\RoleRewards\Actions\DeleteRoleReward::class,
    ];

    private const DELETES = [
        \Modules\AgencyApp\Entities\UsersJoinedAgency::class,
        \Modules\AgencyApp\Entities\AgencyUserJob::class,
        \Modules\HostLevel\Entities\HostLevel::class,
        \Modules\RoleRewards\Entities\RoleReward::class,
    ];

    /** Role Earnings stands on its own since 12-02: it lists its own entries, not under agencies */
    private const OWN_DELETES = [
        \Modules\Milestones\Entities\MilestoneReward::class,
    ];

    private const PLATFORM_ONLY = [
        \Modules\AgencyApp\Entities\Agency::class,
        \Modules\Bd\Entities\Bd::class,
        \Modules\Targets\Entities\UnitTargetPolicy::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        HandleActionRegistry::flush();
    }

    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        parent::tearDown();
    }

    public function test_without_the_feature_providers_none_of_the_agencies_entries_is_in_the_lists(): void
    {
        foreach (self::ACTIONS as $class) {
            $this->assertArrayNotHasKey($class, HandleActionPolicy::actions(), $class);
        }
        foreach (array_merge(self::DELETES, self::OWN_DELETES) as $class) {
            $this->assertArrayNotHasKey($class, HandleActionPolicy::deletePermissions(), $class);
        }
        foreach (self::PLATFORM_ONLY as $class) {
            $this->assertNotContains($class, HandleActionPolicy::platformOnlyModels(), $class);
        }
    }

    public function test_the_providers_bring_them_back_under_the_agencies_slug(): void
    {
        foreach (self::PROVIDERS as $provider) {
            $provider::registerHandleActions();
        }

        foreach (self::ACTIONS as $class) {
            $this->assertArrayHasKey($class, HandleActionPolicy::actions(), $class);
            $this->assertSame('agencies', HandleActionRegistry::listedBy('actions', $class), $class);
        }
        foreach (self::DELETES as $class) {
            $this->assertArrayHasKey($class, HandleActionPolicy::deletePermissions(), $class);
            $this->assertSame('agencies', HandleActionRegistry::listedBy('deletePermissions', $class), $class);
        }
        foreach (self::OWN_DELETES as $class) {
            $this->assertSame('milestones', HandleActionRegistry::listedBy('deletePermissions', $class), $class);
        }
        foreach (self::PLATFORM_ONLY as $class) {
            $this->assertContains($class, HandleActionPolicy::platformOnlyModels(), $class);
        }
    }

    public function test_the_charge_agency_entries_are_listed_under_the_charge_agency_slug_not_agencies(): void
    {
        \Modules\PaymentGateways\Providers\ChargingAgentsServiceProvider::registerHandleActions();

        foreach ([\Modules\PaymentGateways\Entities\ChargeAgency::class, \Modules\PaymentGateways\Entities\ChargeCountry::class] as $class) {
            $this->assertArrayHasKey($class, HandleActionPolicy::deletePermissions(), $class);
            $this->assertSame('payment_gateways', HandleActionRegistry::listedBy('deletePermissions', $class), $class);
        }
    }

    public function test_the_owner_decisions_that_stay_in_the_base_are_still_there(): void
    {
        $this->assertArrayHasKey(\App\Admin\Actions\DeleteUser::class, HandleActionPolicy::ACTIONS);
        $this->assertArrayHasKey(\App\Admin\Actions\DeleteRole::class, HandleActionPolicy::ACTIONS);
    }
}
