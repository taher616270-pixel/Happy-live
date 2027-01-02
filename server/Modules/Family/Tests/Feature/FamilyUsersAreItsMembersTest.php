<?php

namespace Modules\Family\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Family\Entities\Family;
use Modules\Family\Tests\Support\BaseFactoryColumns;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Family::users() returns exactly the family_user.user_id members: they, and nobody else, receive the family's
 * notifications.
 */
class FamilyUsersAreItsMembersTest extends TestCase
{
    use AppliesPanelBans;
    use BaseFactoryColumns;
    use DatabaseTransactions;

    public function test_family_users_returns_exactly_its_members(): void
    {
        $owner = $this->appUser();
        $member = $this->appUser();
        $stranger = $this->appUser();

        $familyId = DB::table('families')->insertGetId([
            'name' => 'users-' . uniqid(),
            'user_id' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('family_user')->insert([
            ['family_id' => $familyId, 'user_id' => $owner->id, 'user_type' => 2, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['family_id' => $familyId, 'user_id' => $member->id, 'user_type' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // family_user.id and users.family_id are different numbers: make a non-member's family_id equal a pivot row
        // id.
        $pivotId = DB::table('family_user')->where('family_id', $familyId)->min('id');
        DB::table('users')->where('id', $stranger->id)->update(['family_id' => $pivotId]);

        $ids = Family::find($familyId)->users()->pluck('users.id')->all();
        sort($ids);
        $expected = [$owner->id, $member->id];
        sort($expected);

        $this->assertSame($expected, $ids, 'Family::users() must return exactly the family_user.user_id members.');
        $this->assertNotContains($stranger->id, $ids);
    }
}
