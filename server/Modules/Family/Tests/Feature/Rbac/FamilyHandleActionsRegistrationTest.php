<?php

declare(strict_types=1);

namespace Modules\Family\Tests\Feature\Rbac;

use Tests\Feature\Rbac\HandleActionListsGoldenTest;

use Modules\Family\Admin\Actions\KickOfFamilyAction;
use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyLevel;
use App\Models\User;
use Modules\Family\Providers\FamilyServiceProvider;
use Tests\TestCase;

/**
 * The families' entries in the panel's shared-executor lists come from the families feature (HandleActionRegistry
 * slug 'families'), not from the base HandleActionPolicy constants. HandleActionListsGoldenTest pins the assembled
 * result.
 */
final class FamilyHandleActionsRegistrationTest extends TestCase
{
    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        FamilyServiceProvider::registerHandleActions();
        parent::tearDown();
    }

    public function test_the_base_constants_no_longer_list_the_family_entries(): void
    {
        $this->assertArrayNotHasKey(KickOfFamilyAction::class, HandleActionPolicy::ACTIONS);
        $this->assertArrayNotHasKey(Family::class, HandleActionPolicy::DELETE_PERMISSIONS);
        $this->assertArrayNotHasKey(FamilyLevel::class, HandleActionPolicy::DELETE_PERMISSIONS);
    }

    public function test_without_the_feature_the_entries_are_not_in_the_assembled_lists(): void
    {
        HandleActionRegistry::flush();

        $this->assertArrayNotHasKey(KickOfFamilyAction::class, HandleActionPolicy::actions());
        $this->assertArrayNotHasKey(Family::class, HandleActionPolicy::deletePermissions());
        $this->assertArrayNotHasKey(FamilyLevel::class, HandleActionPolicy::deletePermissions());
    }

    public function test_with_the_feature_the_entries_come_back_with_the_values_the_base_had(): void
    {
        HandleActionRegistry::flush();
        FamilyServiceProvider::registerHandleActions();

        $this->assertSame(
            ['models' => [User::class], 'permissions' => ['kick-family-switch-users', 'kick-family-switch-hosts', 'edit-free-users', 'edit-users-family']],
            HandleActionPolicy::actions()[KickOfFamilyAction::class],
        );
        $this->assertSame('families', HandleActionPolicy::deletePermissions()[Family::class]);
        $this->assertSame('families-level', HandleActionPolicy::deletePermissions()[FamilyLevel::class]);
        $this->assertSame('families', HandleActionRegistry::listedBy('actions', KickOfFamilyAction::class));
        $this->assertSame('families', HandleActionRegistry::listedBy('deletePermissions', Family::class));
    }

    public function test_the_booted_app_already_has_the_entries_from_the_module_provider(): void
    {
        $this->assertSame('families', HandleActionRegistry::listedBy('actions', KickOfFamilyAction::class));
        $this->assertSame('families-level', HandleActionPolicy::deletePermissions()[FamilyLevel::class]);
    }

    public function test_registering_twice_is_harmless_a_provider_may_boot_again_in_one_process(): void
    {
        HandleActionRegistry::flush();
        FamilyServiceProvider::registerHandleActions();
        FamilyServiceProvider::registerHandleActions();

        $this->assertSame('families', HandleActionPolicy::deletePermissions()[Family::class]);
    }
}
