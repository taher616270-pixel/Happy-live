<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use Modules\Invitation\Admin\Actions\InviteSwitchAction;
use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use App\Models\User;
use Modules\Invitation\Entities\UserCodeInvitation;
use Modules\Invitation\Providers\InvitationServiceProvider;
use Tests\TestCase;

/**
 * The panel's shared executors know the invitation screens because the invitation feature says so (the registry), not
 * because HandleActionPolicy names its classes. Values are exactly what the base list held.
 */
final class InvitationHandleActionRegistrationTest extends TestCase
{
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

    public function test_without_the_feature_its_entries_are_in_none_of_the_merged_lists(): void
    {
        $this->assertArrayNotHasKey(InviteSwitchAction::class, HandleActionPolicy::actions());
        $this->assertArrayNotHasKey(UserCodeInvitation::class, HandleActionPolicy::deletePermissions());
        $this->assertArrayNotHasKey(InviteSwitchAction::class, HandleActionPolicy::ACTIONS, 'the base no longer names it');
        $this->assertArrayNotHasKey(UserCodeInvitation::class, HandleActionPolicy::DELETE_PERMISSIONS, 'the base no longer names it');
    }

    public function test_the_provider_registers_them_with_the_values_the_base_list_held(): void
    {
        (new InvitationServiceProvider($this->app))->boot();

        $this->assertSame(
            ['models' => [User::class], 'permissions' => ['invite-switch-users', 'invite-switch-hosts']],
            HandleActionPolicy::actions()[InviteSwitchAction::class]
        );
        $this->assertSame('user-parent', HandleActionPolicy::deletePermissions()[UserCodeInvitation::class]);
        $this->assertSame('invitation', HandleActionRegistry::listedBy('actions', InviteSwitchAction::class));
        $this->assertSame('invitation', HandleActionRegistry::listedBy('deletePermissions', UserCodeInvitation::class));
    }
}
