<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * He followed her, then she accepted his friend request: the follow that was there becomes the friendship, no second row, and the
 * lists and counts show him once. The key is dropped and put back with the migration (DDL ends a transaction, so the rows are
 * removed by hand at the end).
 */
final class OneFollowRowPerPairTest extends TestCase
{
    private array $ids = [];

    private function migration()
    {
        return require base_path('Modules/Profile/Database/migrations/2026_11_03_100000_one_follow_row_per_pair.php');
    }

    private function withoutTheKey(): void
    {
        if (Schema::hasIndex('follows', 'follows_pair_unique')) {
            Schema::table('follows', fn ($t) => $t->dropUnique('follows_pair_unique'));
        }
    }

    protected function tearDown(): void
    {
        if ($this->ids) {
            DB::table('follows')->whereIn('user_id', $this->ids)->orWhereIn('followed_user_id', $this->ids)->delete();
            DB::table('f_profile__friend_requests')->whereIn('sender_id', $this->ids)->orWhereIn('receiver_id', $this->ids)->delete();
            User::whereIn('id', $this->ids)->forceDelete();
        }
        if (Schema::hasTable('f_profile__follows_duplicates_backup')) {
            DB::table('f_profile__follows_duplicates_backup')->whereIn('user_id', $this->ids ?: [0])->delete();
        }
        if (! Schema::hasIndex('follows', 'follows_pair_unique')) {
            $this->migration()->up();
        }
        parent::tearDown();
    }

    public function test_accepting_when_he_already_followed_her_leaves_his_one_follow_row_alone(): void
    {
        $this->withoutTheKey();
        [$owner, $dina] = User::factory()->count(2)->create()->all();
        $this->ids = [$owner->id, $dina->id];
        DB::table('follows')->insert(['user_id' => $owner->id, 'followed_user_id' => $dina->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($owner);
        $this->postJson('/api/friend-requests', ['user_id' => $dina->id])->assertOk();
        $id = (int) DB::table('f_profile__friend_requests')->where('sender_id', $owner->id)->value('id');
        Sanctum::actingAs($dina);
        $this->postJson("/api/friend-requests/{$id}/accept")->assertOk();

        $this->assertSame(1, DB::table('follows')->where('user_id', $owner->id)->where('followed_user_id', $dina->id)->count(), 'one row for the pair');
        $this->assertSame(0, DB::table('follows')->where('user_id', $dina->id)->where('followed_user_id', $owner->id)->count(), 'accepting does not follow back');
        $this->assertSame(1, (int) DB::table('users')->where('id', $dina->id)->value('number_of_fans'));
        $this->assertSame(1, (int) DB::table('users')->where('id', $dina->id)->value('number_of_friends'));
        $this->assertSame(0, (int) DB::table('users')->where('id', $dina->id)->value('number_of_followings'));
    }

    public function test_the_migration_removes_the_doubled_rows_keeps_an_active_one_recounts_and_adds_the_key(): void
    {
        $this->withoutTheKey();
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->ids = [$a->id, $b->id];
        foreach ([0, 1, 1] as $status) {
            DB::table('follows')->insert(['user_id' => $a->id, 'followed_user_id' => $b->id, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('users')->where('id', $b->id)->update(['number_of_fans' => 3]);

        $this->migration()->up();

        $rows = DB::table('follows')->where('user_id', $a->id)->where('followed_user_id', $b->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame(1, (int) $rows[0]->status, 'the pair was active, so the row that stays is');
        $this->assertSame(1, (int) DB::table('users')->where('id', $b->id)->value('number_of_fans'));
        $this->assertTrue(Schema::hasIndex('follows', 'follows_pair_unique'));
        $this->assertSame(2, DB::table('f_profile__follows_duplicates_backup')->where('user_id', $a->id)->where('followed_user_id', $b->id)->count(), 'the rows that went are kept whole');
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        DB::table('follows')->insert(['user_id' => $a->id, 'followed_user_id' => $b->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_down_puts_the_removed_rows_back_and_takes_the_key_and_the_copy_away(): void
    {
        $this->withoutTheKey();
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->ids = [$a->id, $b->id];
        foreach ([1, 1, 1] as $status) {
            DB::table('follows')->insert(['user_id' => $a->id, 'followed_user_id' => $b->id, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        $migration = $this->migration();
        $migration->up();
        $this->assertSame(1, DB::table('follows')->where('user_id', $a->id)->count());

        $migration->down();

        $this->assertSame(3, DB::table('follows')->where('user_id', $a->id)->where('followed_user_id', $b->id)->count());
        $this->assertFalse(Schema::hasIndex('follows', 'follows_pair_unique'));
        $this->assertFalse(Schema::hasTable('f_profile__follows_duplicates_backup'));
    }

    public function test_the_migration_runs_on_a_database_that_has_no_friendships_table_yet_and_recounts_the_follow_numbers(): void
    {
        $this->withoutTheKey();
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->ids = [$a->id, $b->id];
        foreach ([1, 1] as $status) {
            DB::table('follows')->insert(['user_id' => $a->id, 'followed_user_id' => $b->id, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('users')->where('id', $a->id)->update(['number_of_followings' => 2]);
        // an upgrade runs this migration before the one that creates the friendships
        Schema::drop('f_profile__friendships');

        try {
            $this->migration()->up();
        } finally {
            (require base_path('Modules/Profile/Database/migrations/2026_11_03_120000_create_friendships_table.php'))->up();
        }

        $this->assertSame(1, (int) DB::table('users')->where('id', $a->id)->value('number_of_followings'));
        $this->assertSame(1, (int) DB::table('users')->where('id', $b->id)->value('number_of_fans'));
    }

    public function test_the_migration_recount_does_not_count_a_soft_deleted_account(): void
    {
        $this->withoutTheKey();
        [$a, $b, $gone] = User::factory()->count(3)->create()->all();
        $this->ids = [$a->id, $b->id, $gone->id];
        foreach ([1, 1] as $status) {
            DB::table('follows')->insert(['user_id' => $a->id, 'followed_user_id' => $b->id, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('follows')->insert(['user_id' => $a->id, 'followed_user_id' => $gone->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('follows')->insert(['user_id' => $gone->id, 'followed_user_id' => $b->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('id', $gone->id)->update(['deleted_at' => now()]);

        $this->migration()->up();

        $this->assertSame(1, (int) DB::table('users')->where('id', $a->id)->value('number_of_followings'), 'b only, not the deleted one');
        $this->assertSame(1, (int) DB::table('users')->where('id', $b->id)->value('number_of_fans'), 'a only, not the deleted one');
    }
}
