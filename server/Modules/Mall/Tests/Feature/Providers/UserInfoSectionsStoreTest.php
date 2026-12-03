<?php

namespace Modules\Mall\Tests\Feature\Providers;

use App\Models\User;
use App\Support\UserInfoSections;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use App\Services\UserService;
use Tests\Support\CapturesScreenRelations;
use Tests\Support\UserInfoSectionsRegistry;
use Tests\TestCase;

/**
 * W5 B6, the Store part: the names it adds to the user screens come from its own provider, not from UserService.
 * Installed, the screens ask for them; not installed (registry empty), they ask for the base's own part only and never name a
 * relation of a feature that is not there.
 */
class UserInfoSectionsStoreTest extends TestCase
{
    use DatabaseTransactions;
    use CapturesScreenRelations;

    private const PROFILE = ['packs', 'eligiblePacks.ware'];
    private const RELATIONS_LIST = ['followPacks', 'packs'];
    private const MY_STORE = [];

    protected function tearDown(): void
    {
        UserInfoSections::flush();
        UserInfoSectionsRegistry::restore();
        parent::tearDown();
    }

    private function registrar(): void
    {
        \Modules\Mall\Providers\MallServiceProvider::registerUserInfoSections();
    }

    private function myStoreRelations(User $user): array
    {
        $loaded = $user;
        $loaded->loadMissing(\App\Support\UserInfoSections::relationsFor('my_store', []));
        \App\Support\UserInfoSections::loaded('my_store', $loaded);

        return array_keys($loaded->getRelations());
    }

    public function test_installed_the_screens_ask_for_its_names(): void
    {
        UserInfoSections::flush();
        $this->registrar();
        $user = User::factory()->create();

        $this->assertSame([], array_diff(self::PROFILE, $this->names($this->profileV2With($user))));
        $this->assertSame([], array_diff(self::MY_STORE, $this->myStoreRelations($user)));
    }

    public function test_not_installed_the_screens_do_not_name_them_but_keep_the_rest(): void
    {
        UserInfoSections::flush();
        $user = User::factory()->create();

        $profile = $this->names($this->profileV2With($user));
        $this->assertSame([], array_intersect(self::PROFILE, $profile), 'profile_v2 names a relation of a feature that is not installed');
        $this->assertSame([], array_intersect(self::MY_STORE, $this->myStoreRelations($user)));
        $this->assertNotContains('userWallet', $this->myStoreRelations($user), 'the store names no relation of the dollars wallet');
    }

    public function test_the_registration_is_owned_by_this_feature_alone(): void
    {
        UserInfoSections::flush();
        $this->registrar();
        $before = UserInfoSections::registered()['relations'];

        $this->registrar();   // a provider booting twice in one process replaces quietly

        $this->assertSame($before, UserInfoSections::registered()['relations']);
        foreach ($before as $screen => $owners) {
            $this->assertCount(1, $owners, $screen);
        }
    }
}
