<?php

namespace Modules\Profile\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Admin\Support\ProfileFacts;
use App\Models\User;
use App\Support\ProfileUpdateParts;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

/** The bio: its row on the user page, its field on the user forms, and the profile call that writes it. Country and uid are not named here. */
class ProfileBioPlacesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_bio_has_a_row_on_the_user_page_and_a_field_on_the_user_forms(): void
    {
        $user = User::factory()->create(['bio' => 'hello there']);

        $rows = array_values(array_filter(ProfileFacts::facts($user), fn (array $row) => $row[1] === 'hello there'));
        $this->assertCount(1, $rows);
        $this->assertSame('long', $rows[0][2]);

        $field = PanelSlots::get('users.form_field', 'bio');
        $this->assertNotNull($field);
        $this->assertContains('users', $field['screens']);
        $this->assertNull(PanelSlots::get('profile.edit_field', 'bio'), 'the quick-edit place is not used any more');
    }

    public function test_the_profile_call_judges_the_bio_and_leaves_country_uid_and_nickname_to_their_owners(): void
    {
        $me = User::factory()->create();
        $rules = ProfileUpdateParts::rules($me, Request::create('/x', 'POST'));

        $this->assertArrayHasKey('bio', $rules);
        foreach (['nickname', 'uid'] as $gone) {
            $this->assertArrayNotHasKey($gone, $rules);
        }
    }
}
