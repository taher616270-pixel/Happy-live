<?php

namespace Modules\Levels\Tests\Feature;

use App\Support\UserInfoSections;
use Tests\TestCase;

/**
 * The levels load their two level relations for the user screens that draw a level. The people-search screen (`user_search_hand`)
 * is gone from the base since the base-rest line: the levels register nothing for it any more.
 */
class LevelsUserInfoSectionsTest extends TestCase
{
    public function test_the_level_relations_are_loaded_for_the_five_screens_that_draw_them_and_not_for_the_search_screen(): void
    {
        $owners = UserInfoSections::registered()['relations'];

        foreach (['user_data', 'my_data', 'users_details', 'profile_data', 'users_search'] as $screen) {
            $this->assertContains('levels', $owners[$screen] ?? [], "$screen loads the level relations (the registry is read, not empty)");
        }
        $this->assertNotContains('levels', $owners['user_search_hand'] ?? [], 'the levels register their relations for a screen that is gone');
    }
}
