<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use App\Support\AccessGates;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The app has ONE person-to-person block and the profile owns it (owner decision 11-03): the block, the direct-message door it shuts in
 * both directions, the blocked list, the rows a chat that kept its own table hands over, and the three names other features ask by.
 */
final class OneBlockOfThePersonTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private bool $madeLegacyTable = false;

    protected function tearDown(): void
    {
        parent::tearDown();
        if ($this->madeLegacyTable) {
            DB::connection('legacy_chat_blocks')->getSchemaBuilder()->dropIfExists('chat_blocks');
            DB::purge('legacy_chat_blocks');
        }
    }

    /**
     * The table a chat that kept its own block list left behind (the chat drops it where the profile holds the blocks). A server without it
     * has nothing to hand over, so the copy is exercised on a table made for the test, on its own connection: a CREATE TABLE commits the open
     * transaction and the rows of the test would stay.
     */
    private function legacyChatBlocks(): void
    {
        if (Schema::hasTable('chat_blocks')) {
            return;
        }
        DB::connectUsing('legacy_chat_blocks', config('database.connections.' . config('database.default')), true);
        DB::connection('legacy_chat_blocks')->getSchemaBuilder()->create('chat_blocks', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('from_uid');
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });
        $this->madeLegacyTable = true;
    }

    private function copyMigration(): void
    {
        (require base_path('Modules/Profile/Database/Migrations/2026_11_03_140000_copy_the_chat_blocks_into_social_blocks.php'))->up();
    }

    public function test_a_block_from_one_side_shuts_the_direct_message_door_in_both_directions_and_the_list_shows_him_until_unblocked(): void
    {
        [$me, $other, $third] = User::factory()->count(3)->create()->all();
        $this->assertFalse(AccessGates::denies('dm.open', $me->id, $other->id));

        Sanctum::actingAs($me);
        $this->postJson('/api/relations/block', ['user_id' => $other->id])->assertOk();

        $this->assertTrue(AccessGates::denies('dm.open', $me->id, $other->id), 'the blocker cannot open a chat with him');
        $this->assertTrue(AccessGates::denies('dm.open', $other->id, $me->id), 'nor can he with the blocker');
        $this->assertFalse(AccessGates::denies('dm.open', $me->id, $third->id), 'a third person is not touched');

        $ids = collect($this->getJson('/api/relations/blocked')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$other->id], $ids);
        $this->assertTrue($this->getJson('/api/relations/blocked/check/' . $other->id)->json('data.is_blocked'));

        Event::fake(['social.unblocked']);
        $this->postJson('/api/relations/unblock', ['user_id' => $other->id])->assertOk();
        Event::assertDispatched('social.unblocked', fn ($name, $payload) => $payload === [$me->id, $other->id]);

        $this->assertSame([], collect($this->getJson('/api/relations/blocked')->json('data'))->pluck('id')->all());
        $this->assertFalse(AccessGates::denies('dm.open', $me->id, $other->id));
        $this->assertFalse(AccessGates::denies('dm.open', $other->id, $me->id));
    }

    public function test_the_other_person_does_not_see_the_blocker_in_his_own_list(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        Sanctum::actingAs($me);
        $this->postJson('/api/relations/block', ['user_id' => $other->id])->assertOk();

        Sanctum::actingAs($other);
        $this->assertSame([], collect($this->getJson('/api/relations/blocked')->assertOk()->json('data'))->pluck('id')->all());
    }

    public function test_the_three_names_other_features_ask_by(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->assertSame(['profile', 'profile', 'profile'], [
            FeatureCalls::registered()['profile.block_user'] ?? null,
            FeatureCalls::registered()['profile.unblock_user'] ?? null,
            FeatureCalls::registered()['profile.is_blocked'] ?? null,
        ]);

        $this->assertFalse(FeatureCalls::call('profile.is_blocked', null, $a->id, $b->id));
        $this->assertTrue(FeatureCalls::call('profile.block_user', null, $a->id, $b->id));
        $this->assertTrue(FeatureCalls::call('profile.is_blocked', null, $a->id, $b->id));
        $this->assertTrue(FeatureCalls::call('profile.is_blocked', null, $b->id, $a->id), 'a block counts in either direction');
        $this->assertTrue(AccessGates::denies('dm.open', $b->id, $a->id));

        $this->assertTrue(FeatureCalls::call('profile.unblock_user', null, $a->id, $b->id));
        $this->assertFalse(FeatureCalls::call('profile.is_blocked', null, $b->id, $a->id));
    }

    public function test_blocking_yourself_or_nobody_answers_false_and_writes_nothing(): void
    {
        $me = User::factory()->create();
        $missing = (int) User::query()->max('id') + 1000;

        $this->assertFalse(FeatureCalls::call('profile.block_user', null, $me->id, $me->id));
        $this->assertFalse(FeatureCalls::call('profile.block_user', null, $me->id, $missing));
        $this->assertSame(0, DB::table('social_blocks')->where('user_id', $me->id)->count());
    }

    public function test_without_the_feature_the_asker_keeps_its_own_answer(): void
    {
        FeatureCalls::flush();
        $this->assertNull(FeatureCalls::call('profile.block_user', null, 1, 2), 'null = nobody owns the block: the button hides');
        $this->assertFalse(FeatureCalls::call('profile.is_blocked', false, 1, 2));
    }

    public function test_a_block_the_chat_kept_becomes_a_social_block_and_running_it_twice_changes_nothing(): void
    {
        $this->legacyChatBlocks();
        [$a, $b, $c, $d] = User::factory()->count(4)->create()->all();
        $now = now();
        DB::table('chat_blocks')->insert([
            ['user_id' => $a->id, 'from_uid' => $b->id, 'status' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $c->id, 'from_uid' => $d->id, 'status' => 0, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $this->assertSame(0, DB::table('social_blocks')->where('user_id', $a->id)->count());

        $this->copyMigration();
        Cache::flush();

        $this->assertSame(1, DB::table('social_blocks')->where('user_id', $a->id)->where('from_uid', $b->id)->where('status', 1)->count());
        $this->assertSame(0, DB::table('social_blocks')->where('user_id', $c->id)->count(), 'a chat block that was OFF is not copied');
        $this->assertTrue(AccessGates::denies('dm.open', $b->id, $a->id), 'the copied block shuts the door both ways');
        $this->assertTrue(AccessGates::denies('dm.open', $a->id, $b->id));

        $before = DB::table('social_blocks')->count();
        $this->copyMigration();
        $this->assertSame($before, DB::table('social_blocks')->count(), 'a second run adds nothing');
        $this->assertSame(2, DB::table('chat_blocks')->whereIn('user_id', [$a->id, $c->id])->count(), 'the chat table is only read');
    }

    public function test_a_pair_the_profile_holds_off_is_turned_on_by_the_copy_and_one_it_holds_on_is_not_doubled(): void
    {
        $this->legacyChatBlocks();
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        $now = now();
        DB::table('social_blocks')->insert([
            ['user_id' => $a->id, 'from_uid' => $b->id, 'status' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $a->id, 'from_uid' => $c->id, 'status' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('chat_blocks')->insert([
            ['user_id' => $a->id, 'from_uid' => $b->id, 'status' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $a->id, 'from_uid' => $c->id, 'status' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $this->copyMigration();

        $this->assertSame([1, 1], DB::table('social_blocks')->where('user_id', $a->id)->orderBy('from_uid')->pluck('status')->map(fn ($s) => (int) $s)->all());
        $this->assertSame(2, DB::table('social_blocks')->where('user_id', $a->id)->count());
    }

    public function test_a_row_that_blocks_himself_is_not_copied(): void
    {
        $this->legacyChatBlocks();
        $a = User::factory()->create();
        $now = now();
        DB::table('chat_blocks')->insert(['user_id' => $a->id, 'from_uid' => $a->id, 'status' => 1, 'created_at' => $now, 'updated_at' => $now]);

        $this->copyMigration();

        $this->assertSame(0, DB::table('social_blocks')->where('user_id', $a->id)->count());
    }

    public function test_social_unblocked_is_not_sent_when_nothing_was_lifted_or_the_other_still_blocks(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        Sanctum::actingAs($me);

        Event::fake(['social.unblocked']);
        $this->postJson('/api/relations/unblock', ['user_id' => $other->id])->assertOk();
        Event::assertNotDispatched('social.unblocked');

        // both block each other; mine is lifted, his stands: the door stays shut, nobody is told it opened
        $now = now();
        DB::table('social_blocks')->insert([
            ['user_id' => $me->id, 'from_uid' => $other->id, 'status' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $other->id, 'from_uid' => $me->id, 'status' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);
        Cache::flush();
        $this->postJson('/api/relations/unblock', ['user_id' => $other->id])->assertOk();
        Event::assertNotDispatched('social.unblocked');
        $this->assertTrue(AccessGates::denies('dm.open', $me->id, $other->id));
    }
}
