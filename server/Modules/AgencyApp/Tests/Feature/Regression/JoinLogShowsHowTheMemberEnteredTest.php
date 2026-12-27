<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Illuminate\Support\Facades\DB;

/**
 * users_joined_agencies.type recorded whether someone entered an agency as its
 * owner or as a host, correctly, from the day the table existed — and nothing
 * ever read it. Owner 2026-09-01 chose to surface it rather than drop it, so
 * the join/leave history answers "was this person the owner then?" on its own
 * instead of being inferred from who owns the agency today, which is wrong for
 * every row after a handover.
 */
class JoinLogShowsHowTheMemberEnteredTest extends AgencyRegressionTestCase
{
    public function test_the_two_values_have_names_instead_of_bare_numbers(): void
    {
        $this->assertSame(1, UsersJoinedAgency::JOINED_AS_OWNER);
        $this->assertSame(2, UsersJoinedAgency::JOINED_AS_MEMBER);
    }

    public function test_each_value_renders_a_label_and_an_unwritten_one_is_not_guessed(): void
    {
        $owner = new UsersJoinedAgency(['type' => UsersJoinedAgency::JOINED_AS_OWNER]);
        $member = new UsersJoinedAgency(['type' => UsersJoinedAgency::JOINED_AS_MEMBER]);
        $blank = new UsersJoinedAgency(['type' => null]);

        $this->assertSame(__('Joined as owner'), $owner->joinedAsLabel());
        $this->assertSame(__('Joined as member'), $member->joinedAsLabel());
        $this->assertSame(
            __('Unknown'),
            $blank->joinedAsLabel(),
            'A row with no type must read as unknown, never be guessed into one of the two.'
        );
    }

    public function test_the_log_screen_shows_the_column_and_can_filter_by_it(): void
    {
        $source = file_get_contents(base_path('Modules/AgencyApp/Http/Controllers/Admin/AgencyControllers/UserController.php'));

        $this->assertStringContainsString(
            "\$grid->column('type', __('Joined as'))",
            $source,
            'The join/leave log must show how the member entered, or the column is dead again.'
        );
        $this->assertStringContainsString(
            "\$filter->equal('type', __('Joined as'))",
            $source,
            'Being able to list only the owner rows is the point of surfacing it.'
        );
    }

    public function test_the_stored_rows_only_ever_hold_the_two_known_values(): void
    {
        $unexpected = DB::table('users_joined_agencies')
            ->whereNotNull('type')
            ->whereNotIn('type', [UsersJoinedAgency::JOINED_AS_OWNER, UsersJoinedAgency::JOINED_AS_MEMBER])
            ->distinct()
            ->pluck('type')
            ->all();

        $this->assertSame(
            [],
            $unexpected,
            'A third value would mean some writer disagrees about what this column means: ' . implode(', ', $unexpected)
        );
    }

    public function test_an_owner_row_records_owner_not_member(): void
    {
        $agencyId = $this->insertAgency(['type' => 1]);
        $user = $this->makeUser();

        DB::table('agencies')->where('id', $agencyId)->update(['app_owner_id' => $user->id]);
        DB::table('users_joined_agencies')->insert([
            'user_id'    => $user->id,
            'agency_id'  => $agencyId,
            'type'       => UsersJoinedAgency::JOINED_AS_OWNER,
            'join_date'  => now(),
            'status'     => 'Joined',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $row = UsersJoinedAgency::where('user_id', $user->id)->where('agency_id', $agencyId)->firstOrFail();

        $this->assertSame(__('Joined as owner'), $row->joinedAsLabel());
    }
}
