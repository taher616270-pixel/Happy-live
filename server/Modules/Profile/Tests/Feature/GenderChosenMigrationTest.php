<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesScratchDatabase;
use Tests\TestCase;

/**
 * 2026_11_01_120000_add_gender_chosen_to_users: when the column is added, every account that is past the sign-up screen (is_first_login 0 or
 * NULL) keeps its gender locked (1) and an account still at the sign-up screen (is_first_login 1) stays open (0). It runs on a users table of its
 * own in a scratch database, so the real table is never altered and the result does not depend on what other tests left in it.
 */
final class GenderChosenMigrationTest extends TestCase
{
    use UsesScratchDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createScratchDatabase('gender_chosen');
        Schema::create('users', function ($table) {
            $table->id();
            $table->tinyInteger('is_first_login')->nullable();
        });
    }

    protected function tearDown(): void
    {
        $this->dropScratchDatabase();
        parent::tearDown();
    }

    public function test_existing_accounts_stay_locked_and_the_ones_at_the_sign_up_screen_stay_open(): void
    {
        $locked = DB::table('users')->insertGetId(['is_first_login' => 0]);
        $lockedNull = DB::table('users')->insertGetId(['is_first_login' => null]);
        $open = DB::table('users')->insertGetId(['is_first_login' => 1]);

        $migration = require base_path('Modules/Profile/Database/Migrations/2026_11_01_120000_add_gender_chosen_to_users.php');
        $migration->up();

        $mark = fn (int $id): int => (int) DB::table('users')->where('id', $id)->value('gender_chosen');
        $this->assertSame(1, $mark($locked), 'is_first_login 0: locked');
        $this->assertSame(1, $mark($lockedNull), 'is_first_login NULL: locked');
        $this->assertSame(0, $mark($open), 'is_first_login 1: still open');

        DB::table('users')->where('id', $open)->update(['is_first_login' => 0]);
        $migration->up();
        $this->assertSame([1, 1, 0], [$mark($locked), $mark($lockedNull), $mark($open)], 'running it again changes nothing');
    }
}
