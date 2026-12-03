<?php

namespace Modules\Profile\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Profile\Entities\Profile;
use Tests\TestCase;

/** A user that existed before the profile was installed has no profiles row: the install gives him one, and touches nobody else's. */
class ProfileRowBackfillTest extends TestCase
{
    use DatabaseTransactions;

    private function migration(): object
    {
        return require module_path('Profile', 'Database/Migrations/2026_10_30_100100_give_every_user_a_profile_row.php');
    }

    public function test_users_without_a_row_get_one_and_the_others_keep_theirs(): void
    {
        $kept = User::factory()->create();
        $bare = User::factory()->count(3)->create();
        Profile::where('user_id', $kept->id)->update(['avatar' => 'avatars/kept.png']);
        DB::table('profiles')->whereIn('user_id', $bare->pluck('id'))->delete();

        $this->migration()->up();

        foreach ($bare as $user) {
            $this->assertSame(1, Profile::where('user_id', $user->id)->count());
            $this->assertNull(Profile::where('user_id', $user->id)->value('avatar'));
        }
        $this->assertSame('avatars/kept.png', Profile::where('user_id', $kept->id)->value('avatar'));

        $before = Profile::count();
        $this->migration()->up();
        $this->assertSame($before, Profile::count(), 'a second run inserts nothing');
    }

    public function test_the_picture_counter_is_a_column_of_users_without_the_social_feature(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'profile_count'));
    }
}
