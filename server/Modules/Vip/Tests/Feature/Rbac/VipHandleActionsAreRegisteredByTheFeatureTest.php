<?php

namespace Modules\Vip\Tests\Feature\Rbac;

use Modules\Vip\Admin\Actions\DeleteUserVipAction;
use Modules\Vip\Admin\Actions\VipDedicateAction;
use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use Modules\Levels\Entities\LevelTier;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Providers\VipServiceProvider;
use Tests\TestCase;

/** W5-1: the VIP panel entries live in the VIP provider, not in the base lists */
final class VipHandleActionsAreRegisteredByTheFeatureTest extends TestCase
{
    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        parent::tearDown();
    }

    public function test_the_entries_come_from_the_vip_registration_with_their_exact_rules(): void
    {
        $this->assertSame('vip', HandleActionRegistry::listedBy('actions', VipDedicateAction::class));
        $this->assertSame(['models' => null, 'permissions' => null], HandleActionPolicy::actions()[VipDedicateAction::class]);
        $this->assertSame(['edit-free-users', 'edit-users-family'], HandleActionPolicy::actions()[DeleteUserVipAction::class]['permissions']);
        $this->assertSame('VIPs', HandleActionPolicy::deletePermissions()[OVip::class]);
    }

    /** the user ladders are the levels feature's registration: judged where Levels is installed */
    public function test_the_user_ladders_are_the_levels_registration(): void
    {
        if (! (\Nwidart\Modules\Facades\Module::has('Levels') && \Nwidart\Modules\Facades\Module::isEnabled('Levels'))) {
            $this->markTestSkipped('needs the Levels feature installed: the ladders are its registration');
        }

        $this->assertSame(['level'], array_keys(HandleActionPolicy::deletePermissions()[LevelTier::class]));
        $this->assertSame('levels', HandleActionRegistry::listedBy('deletePermissions', LevelTier::class));
    }

    public function test_without_the_feature_the_entries_are_not_in_the_aggregated_lists(): void
    {
        HandleActionRegistry::flush(); // the VIP provider is not booted: nothing registered it

        $this->assertArrayNotHasKey(VipDedicateAction::class, HandleActionPolicy::actions());
        $this->assertArrayNotHasKey(LevelTier::class, HandleActionPolicy::deletePermissions());

        VipServiceProvider::registerHandleActions(); // a flush then a re-registration (twice) brings them back, once
        VipServiceProvider::registerHandleActions();
        $this->assertArrayHasKey(VipDedicateAction::class, HandleActionPolicy::actions());
    }
}
