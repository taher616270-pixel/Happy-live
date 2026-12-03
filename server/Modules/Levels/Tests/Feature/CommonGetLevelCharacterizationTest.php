<?php

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Contracts\UserLevelReader;
use Modules\Levels\Entities\LevelTier;
use Tests\TestCase;

/** What the level reader and the level card answer, from the experience stored on the user row (no gift ledger, no global multiplier). */
class CommonGetLevelCharacterizationTest extends TestCase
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
        foreach ([[1, 1, 100, 'r1.png'], [1, 2, 500, 'r2.png'], [2, 1, 50, 's1.png'], [2, 2, 300, 's2.png'], [3, 1, 10, 'v1.png'], [3, 2, 200, 'v2.png']] as [$type, $level, $exp, $img]) {
            DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => $img, 'created_at' => now(), 'updated_at' => now()]);
        }
        LevelTier::flushLevelCaches();
    }

    protected function tearDown(): void
    {
        LevelTier::$useCache = $this->cacheWas;
        parent::tearDown();
    }

    private function reader(): UserLevelReader
    {
        return app(UserLevelReader::class);
    }

    private function userWith(array $columns): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update($columns);

        return User::query()->find($user->id);
    }

    public function test_levels_come_from_the_stored_experience_by_side_and_the_image_from_the_tier(): void
    {
        $a = $this->userWith(['total_diamond_received' => 600, 'total_diamond_send' => 180]);
        $b = $this->userWith(['total_diamond_received' => 120]);

        // type 3 reads the sent side (the vip flag of a gift)
        $this->assertSame([2, 1, 1], [$this->reader()->legacyLevel($a->id, 1), $this->reader()->legacyLevel($a->id, 2), $this->reader()->legacyLevel($a->id, 3)]);
        $this->assertSame(['r2.png', 's1.png', 'v1.png'], [$this->reader()->legacyLevel($a->id, 1, true), $this->reader()->legacyLevel($a->id, 2, true), $this->reader()->legacyLevel($a->id, 3, true)]);
        $this->assertSame([1, 0, 0], [$this->reader()->legacyLevel($b->id, 1), $this->reader()->legacyLevel($b->id, 2), $this->reader()->legacyLevel($b->id, 3)]);
        $this->assertInstanceOf(\stdClass::class, $this->reader()->legacyLevel(999999999, 1));
    }

    public function test_the_sub_level_is_added_on_top_for_types_1_and_2_and_the_image_follows_the_summed_level(): void
    {
        $a = $this->userWith(['total_diamond_received' => 600, 'total_diamond_send' => 180, 'sub_receiver_level' => 3, 'sub_sender_level' => 4]);

        $this->assertSame([5, 5, 1], [$this->reader()->legacyLevel($a->id, 1), $this->reader()->legacyLevel($a->id, 2), $this->reader()->legacyLevel($a->id, 3)]);
        $this->assertSame(['', ''], [$this->reader()->legacyLevel($a->id, 1, true), $this->reader()->legacyLevel($a->id, 2, true)]);
    }

    public function test_a_user_object_is_read_as_it_is(): void
    {
        $a = $this->userWith(['total_diamond_received' => 600, 'total_diamond_send' => 180]);

        $this->assertSame([2, 1], [$this->reader()->legacyLevel($a, 1), $this->reader()->legacyLevel($a, 2)]);

        $a->forceFill(['sub_receiver_level' => 3, 'sub_sender_level' => 4]);
        $this->assertSame([5, 5], [$this->reader()->legacyLevel($a, 1), $this->reader()->legacyLevel($a, 2)]);
    }

    public function test_reading_a_level_writes_nothing(): void
    {
        $a = $this->userWith(['total_diamond_received' => 600]);
        $before = DB::table('users')->where('id', $a->id)->first();

        $this->reader()->legacyLevel($a->id, 1);

        $this->assertEquals($before, DB::table('users')->where('id', $a->id)->first());
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('user_level_logs'));
    }

    public function test_level_center_v2_answers_the_stored_levels_with_the_ladder_around_them(): void
    {
        $a = $this->userWith(['received_level' => 1, 'sender_level' => 2, 'total_diamond_received' => 250, 'total_diamond_send' => 120]);
        $want = [
            'receiver_num' => 250, 'receiver_img' => 'r1.png', 'sender_num' => 120, 'sender_rem' => 180, 'receiver_rem' => 250, 'sender_img' => 's2.png',
            'receiver_level' => 1, 'next_receiver_num' => 500, 'next_receiver_level' => 2, 'sender_level' => 2, 'next_sender_num' => 300, 'next_sender_level' => 2,
            'prev_receiver_num' => 100, 'prev_sender_num' => 300, 'current_receiver_num' => 100, 'current_sender_num' => 300,
            'rt' => 400, 'st' => 0, 'rc' => 150, 'sc' => 0, 'receiver_per' => 37.5, 'sender_per' => 0,
        ];

        $this->assertEquals($want, \App\Support\FeatureCalls::call('levels.card', null, 'v2', $a->id));
        $this->assertEquals($want, \App\Support\FeatureCalls::call('levels.card', null, 'v2', $a));
        $this->assertArrayNotHasKey('exp_sender', \App\Support\FeatureCalls::call('levels.card', null, 'v2', $a));
        $this->assertInstanceOf(\stdClass::class, \App\Support\FeatureCalls::call('levels.card', null, 'v2', 999999999));
    }

    public function test_level_center_search_and_by_id_answer_the_images(): void
    {
        $a = $this->userWith(['received_level' => 1, 'sender_level' => 2, 'total_diamond_received' => 600, 'total_diamond_send' => 60]);

        $this->assertSame(['receiver_img' => 'r1.png', 'sender_img' => 's2.png'], \App\Support\FeatureCalls::call('levels.card', ['receiver_img' => '', 'sender_img' => ''], 'search', $a->id));
        $this->assertSame(['receiver_img' => 'r1.png', 'sender_img' => 's2.png'], \App\Support\FeatureCalls::call('levels.card', ['receiver_img' => '', 'sender_img' => ''], 'search', $a));
        $this->assertInstanceOf(\stdClass::class, \App\Support\FeatureCalls::call('levels.card', ['receiver_img' => '', 'sender_img' => ''], 'search', 999999999));
        // byId: the images come from the stored experience, the levels from the stored columns
        $this->assertSame(['receiver_img' => 'r2.png', 'sender_img' => 's1.png', 'sender_level' => 2, 'receiver_level' => 1], \App\Support\FeatureCalls::call('levels.card', null, 'byId', $a->id));
    }
}
