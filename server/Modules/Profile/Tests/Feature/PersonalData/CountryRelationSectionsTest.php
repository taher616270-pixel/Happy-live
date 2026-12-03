<?php

namespace Modules\Profile\Tests\Feature\PersonalData;

use App\Support\UserInfoSections;
use Tests\TestCase;

/**
 * The profile loads the country relation for the two screens that read it (my data and the profile page). The people-search screen
 * (`user_search_hand`) is gone from the base since the base-rest line: the profile does not register the country for it any more, so
 * no relation is loaded for a screen nobody draws.
 */
class CountryRelationSectionsTest extends TestCase
{
    public function test_the_country_relation_is_loaded_for_my_data_and_the_profile_page_and_not_for_the_search_screen(): void
    {
        $owners = UserInfoSections::registered()['relations'];

        $this->assertContains('profile', $owners['my_data'] ?? [], 'my data loads the country (the registry is read, not empty)');
        $this->assertContains('profile', $owners['profile_data'] ?? [], 'the profile page loads the country');
        $this->assertNotContains('profile', $owners['user_search_hand'] ?? [], 'the profile registers the country for a screen that is gone');
    }
}
