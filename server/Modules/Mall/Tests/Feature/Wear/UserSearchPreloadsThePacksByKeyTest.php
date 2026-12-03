<?php

namespace Modules\Mall\Tests\Feature\Wear;

use App\Domain\Repositories\UserRepository;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Measured sample 3 of the "items and bag as its own feature" estimate: UserRepository::filterUserNew no longer writes the store's relation name
 * (with('packs')); it asks the payload parts to preload what they read, by key ('worn_look'). With the store installed the packs are loaded as
 * before (one query for the page); with no 'worn_look' registered nothing is asked and nothing breaks.
 */
class UserSearchPreloadsThePacksByKeyTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        // these tests flush the user registries: put the store's back so no later test in this process runs without them
        \Modules\Mall\Providers\MallServiceProvider::registerUserPayload();
        \Modules\Mall\Providers\MallServiceProvider::registerUserExtensions();
        \Modules\Mall\Providers\MallServiceProvider::registerUserRelations();
        \Modules\Mall\Providers\MallServiceProvider::registerUserScopes();
        \Modules\Mall\Providers\MallServiceProvider::registerUserPreloads();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
    }

    private function uid(): string
    {
        $uid = (string) random_int(70000000, 79999999);
        $id = DB::table('users')->insertGetId(['name' => 'PL-sample', 'uid' => $uid, 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('wares')->insertGetId(['name' => 'PL-w', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 5, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'img2' => 'b.svga', 'show_img' => 's.png', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertGreaterThan(0, $id);

        // the number a user is found by: his ID, or the UID column when the add-on is on
        return \App\Support\Identity\UserNumber::hasUid() ? $uid : (string) $id;
    }

    public function test_with_the_store_the_packs_come_preloaded(): void
    {
        $uid = $this->uid();

        $found = app(UserRepository::class)->filterUserNew($uid);

        $this->assertCount(1, $found);
        $this->assertTrue($found->first()->relationLoaded('packs'), 'the worn look reads the packs: they are preloaded once for the page');
    }

    public function test_without_the_look_payload_no_pack_relation_is_asked_for(): void
    {
        // flushed first: with the uid add-on's part gone the number a user is found by is his ID, which uid() then returns
        UserPayload::flush();
        $uid = $this->uid();

        $found = app(UserRepository::class)->filterUserNew($uid);

        $this->assertCount(1, $found);
        $this->assertFalse($found->first()->relationLoaded('packs'), 'the base does not name the store\'s relation');
    }

    public function test_a_key_nobody_registered_adds_nothing_and_a_registered_preload_is_applied(): void
    {
        UserPayload::flush();
        $q = \App\Models\User::query();
        $this->assertSame($q, UserPayload::preload($q, 'worn_look'));
        $this->assertSame([], $q->getEagerLoads());

        UserPayload::register('worn_look', 'qa', fn () => [], fn ($query) => $query->with('profile'));
        UserPayload::preload($q, 'worn_look');
        $this->assertArrayHasKey('profile', $q->getEagerLoads());
        UserPayload::flush();   // do not leave the qa owner behind
    }
}
