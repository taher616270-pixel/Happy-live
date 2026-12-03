<?php

namespace Tests\Feature\Providers;

use App\Models\User;
use App\Support\UserInfoSections;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\UserInfoSectionsRegistry;
use Tests\TestCase;

/**
 * W5 B6: UserInfoSections, the one place a feature joins what UserService loads for a screen (relations to eager-load, work after the
 * user is loaded, a named list). The rules, then the shape of each screen of UserService.
 *
 * Features register at boot, so every test that changes the registry puts it back in tearDown by re-running the providers' own
 * registration (the same ones the app boots with).
 */
class UserInfoSectionsTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        UserInfoSections::flush();
        UserInfoSectionsRegistry::restore();
        parent::tearDown();
    }

    public function test_features_add_their_names_once_and_never_duplicate_the_base(): void
    {
        UserInfoSections::flush();
        UserInfoSections::relations('screen_x', 'a', ['packs', 'ware']);
        UserInfoSections::relations('screen_x', 'b', ['relC']);

        $this->assertSame(['profile', 'ware', 'packs', 'relC'], UserInfoSections::relationsFor('screen_x', ['profile', 'ware']));
        $this->assertSame(['packs'], UserInfoSections::relationsFor('screen_y', ['packs']), 'another screen is another list');
    }

}
