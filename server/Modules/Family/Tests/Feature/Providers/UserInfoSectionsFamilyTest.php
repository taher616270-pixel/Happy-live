<?php

namespace Modules\Family\Tests\Feature\Providers;

use App\Support\UserInfoSections;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\UserInfoSectionsRegistry;
use Tests\TestCase;

/**
 * The names the families add to the user screens come from their own provider, not from UserService. Installed, the
 * screens ask for them; not installed (registry empty), they ask for the base's own part only and never name a
 * relation of a feature that is not there.
 */
class UserInfoSectionsFamilyTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        UserInfoSections::flush();
        UserInfoSectionsRegistry::restore();
        parent::tearDown();
    }

    private function registrar(): void
    {
        \Modules\Family\Providers\FamilyServiceProvider::registerUserInfoSections();
    }

    public function test_installed_the_screens_ask_for_its_names(): void
    {
        UserInfoSections::flush();
        $this->registrar();

        foreach (['user_data', 'my_data', 'profile_data'] as $screen) {
            $this->assertContains('family', UserInfoSections::relationsFor($screen, []), $screen);
        }
    }

    public function test_not_installed_the_screens_do_not_name_them(): void
    {
        UserInfoSections::flush();

        foreach (['user_data', 'my_data', 'profile_data'] as $screen) {
            $this->assertSame([], preg_grep('/^family/', UserInfoSections::relationsFor($screen, [])), $screen);
        }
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
