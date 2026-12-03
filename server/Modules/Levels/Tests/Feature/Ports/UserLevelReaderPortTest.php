<?php

namespace Modules\Levels\Tests\Feature\Ports;

use Modules\Levels\Contracts\UserLevelReader;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Services\EloquentUserLevelReader;
use Tests\TestCase;

/**
 * The level reader of a user's level and badge: the levels feature answers from the experience stored on the user row and level_tiers, with no
 * gift ledger. Whoever else asks goes through FeatureCalls 'levels.legacy_level' and keeps its own answer for "no levels".
 */
class UserLevelReaderPortTest extends TestCase
{
    use DatabaseTransactions;

    private bool $cacheWas;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->cacheWas = LevelTier::$useCache;
        LevelTier::$useCache = false;
        DB::table('level_tiers')->delete();
        foreach ([[1, 1, 100, 'r1.png'], [1, 2, 500, 'r2.png'], [2, 1, 50, 's1.png']] as [$type, $level, $exp, $img]) {
            DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => $img, 'created_at' => now(), 'updated_at' => now()]);
        }
        LevelTier::flushLevelCaches();
    }

    protected function tearDown(): void
    {
        LevelTier::$useCache = $this->cacheWas;
        parent::tearDown();
    }

    private function userWith(int $received, int $sent): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['total_diamond_received' => $received, 'total_diamond_send' => $sent]);

        return User::query()->find($user->id);
    }

    public function test_the_levels_feature_binds_the_real_reader(): void
    {
        $this->assertInstanceOf(EloquentUserLevelReader::class, app(UserLevelReader::class));
    }

    public function test_level_and_badge_come_from_the_stored_experience_by_user_or_id(): void
    {
        $a = $this->userWith(600, 0);
        $reader = app(UserLevelReader::class);

        $this->assertSame(2, $reader->levelOf($a->id, 1));
        $this->assertSame(2, $reader->levelOf($a, 1));
        $this->assertSame(0, $reader->levelOf(999999999, 1));
        $this->assertSame(0, $reader->levelOf($a, 7));

        $this->assertSame('r2.png', $reader->badgeOf($a, 1));
        $this->assertSame('', $reader->badgeOf(999999999, 1));
    }

    public function test_a_user_with_no_gifts_table_at_all_still_gets_the_badge_of_his_stored_experience(): void
    {
        $a = $this->userWith(0, 60);
        $reader = app(UserLevelReader::class);

        $this->assertSame(1, $reader->levelOf($a, 2));
        $this->assertSame('s1.png', $reader->badgeOf($a->id, 2));
        $this->assertSame(0, $reader->levelOf($this->userWith(0, 10), 2), 'under the first rung');
    }
}
