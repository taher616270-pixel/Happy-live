<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Support\LevelCenter;
use Tests\TestCase;

/**
 * Owner 2026-11-04: on the wealth and the charm ladders the first level is 0 with zero experience, so anyone who enters the app is level 0 on both. An account made with no level columns is 0 and 0 and every answer the levels screens read says so (the ladders
 * have no level-0 row), and the migration moves a ladder that still has its level 1 at zero experience.
 */
final class LevelZeroStartTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRATION = 'Database/Migrations/2026_11_04_100000_start_both_ladders_at_level_zero.php';

    private string $storage;

    private string $backups;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = $this->app->storagePath();
        $this->backups = sys_get_temp_dir() . '/levels_first_step_' . uniqid();
        $this->app->useStoragePath($this->backups);
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        LevelTier::flushLevelCaches();
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->storage);
        File::deleteDirectory($this->backups);
        parent::tearDown();
    }

    /** @param array<int,int> $steps level => exp */
    private function ladder(int $type, array $steps): void
    {
        DB::table('level_tiers')->where('type', $type)->delete();
        foreach ($steps as $level => $exp) {
            DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => '']);
        }
        LevelTier::flushLevelCaches();
    }

    private function migration(): object
    {
        return require module_path('Levels', self::MIGRATION);
    }

    private function exp(int $type, int $level): int
    {
        return (int) DB::table('level_tiers')->where(['type' => $type, 'level' => $level])->value('exp');
    }

    private function column(User $u, string $column): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value($column);
    }

    public function test_a_new_account_is_level_zero_on_both_ladders_and_every_answer_of_the_levels_screens_says_so(): void
    {
        foreach ([1, 2] as $type) {
            $this->ladder($type, [1 => 500, 2 => 1500, 3 => 3000]);
        }
        $this->assertSame(0, DB::table('level_tiers')->where('level', 0)->whereIn('type', [1, 2])->count(), 'the ladders have no level-0 row');

        $user = User::factory()->create();
        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertNotNull($row->sender_level);
        $this->assertNotNull($row->received_level);
        $this->assertSame([0, 0], [(int) $row->sender_level, (int) $row->received_level], 'an account made with no level columns holds 0 and 0, not null and not 1');

        Sanctum::actingAs($user);
        $card = $this->getJson('api/user-levels')->assertOk()->json('data.gift_level');
        $this->assertSame([0, 0, '', ''], [$card['sender_level'], $card['receiver_level'], $card['sender_img'], $card['receiver_img']]);
        $this->assertSame([1, 1, 500, 500], [$card['next_sender_level'], $card['next_receiver_level'], $card['next_sender_num'], $card['next_receiver_num']]);
        $this->assertSame([500, 500], [$card['sender_rem'], $card['receiver_rem']]);
        $this->assertEquals([0, 0], [$card['sender_per'], $card['receiver_per']], 'the bar is empty');

        $bar = $this->getJson('api/users/level')->assertOk()->json('data');
        $this->assertSame([0, 500], [$bar['sender_level'], (int) $bar['remaining_to_next_level']]);

        $this->assertSame([0, 0], [$this->column($user, 'sender_level'), $this->column($user, 'received_level')], 'opening the screens does not raise anybody to level 1');
    }

    public function test_499_is_level_0_and_500_is_level_1_on_both_ladders(): void
    {
        foreach ([1, 2] as $type) {
            $this->ladder($type, [1 => 500, 2 => 1500, 3 => 3000]);
            $this->assertSame([0, 0, 1], [LevelCenter::levelForExp($type, 0), LevelCenter::levelForExp($type, 499), LevelCenter::levelForExp($type, 500)]);
        }
    }

    public function test_the_migration_moves_a_level_1_at_zero_up_and_takes_the_users_who_have_less_down_to_0_on_both_ladders(): void
    {
        $this->ladder(2, [1 => 0, 2 => 1000, 3 => 2100]);
        $this->ladder(1, [1 => 0, 2 => 1000]);
        $zero = User::factory()->create(['sender_level' => 1, 'total_diamond_send' => 0]);
        $almost = User::factory()->create(['sender_level' => 1, 'total_diamond_send' => 499]);
        $step = User::factory()->create(['sender_level' => 1, 'total_diamond_send' => 500]);
        $second = User::factory()->create(['sender_level' => 2, 'total_diamond_send' => 1500]);
        $offset = User::factory()->create(['sender_level' => 1, 'total_diamond_send' => 100, 'sub_sender_num' => 450]);
        $fresh = User::factory()->create(['sender_level' => 0, 'total_diamond_send' => 0]);
        $charmZero = User::factory()->create(['received_level' => 1, 'total_diamond_received' => 0]);
        $charmStep = User::factory()->create(['received_level' => 1, 'total_diamond_received' => 600]);
        $charmOffset = User::factory()->create(['received_level' => 1, 'total_diamond_received' => 100, 'sub_receiver_num' => 450]);

        $this->migration()->up();

        $this->assertSame([500, 1000, 2100], [$this->exp(2, 1), $this->exp(2, 2), $this->exp(2, 3)]);
        $this->assertSame([500, 1000], [$this->exp(1, 1), $this->exp(1, 2)]);
        $this->assertSame([0, 0, 1, 2, 1, 0], array_map(fn ($u) => $this->column($u, 'sender_level'), [$zero, $almost, $step, $second, $offset, $fresh]));
        $this->assertSame([0, 1, 1], array_map(fn ($u) => $this->column($u, 'received_level'), [$charmZero, $charmStep, $charmOffset]), 'the charm offset counts like the wealth one: 100 + 450 is past 500');
        $this->assertSame(0, LevelCenter::levelForExp(2, 0), 'the ladder answers from the new rows, not from a cache');
    }

    public function test_running_the_migration_again_changes_nothing_and_writes_no_second_file(): void
    {
        $this->ladder(2, [1 => 0, 2 => 1000]);
        $this->ladder(1, [1 => 500, 2 => 1000]);
        $user = User::factory()->create(['sender_level' => 1, 'total_diamond_send' => 700]);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(500, $this->exp(2, 1));
        $this->assertSame(1, $this->column($user, 'sender_level'));
        $this->assertCount(1, File::glob($this->backups . '/app/backups/levels-first-step-*.json'));
    }

    public function test_a_run_that_moves_nothing_still_forgets_the_ladder_caches_a_cut_off_run_left_behind(): void
    {
        $this->ladder(2, [1 => 500, 2 => 1000]);
        $this->ladder(1, [1 => 500, 2 => 1000]);
        foreach (['level_tiers', 'levels_chunks', 'level_tiers_grouped_by_type'] as $key) {
            Cache::put($key, 'the ladder before the move', 600);
        }

        $this->migration()->up();

        foreach (['level_tiers', 'levels_chunks', 'level_tiers_grouped_by_type'] as $key) {
            $this->assertFalse(Cache::has($key), $key);
        }
    }

    public function test_the_first_step_stays_below_the_next_level_and_a_level_1_that_has_no_whole_step_stays_where_it_is(): void
    {
        $this->ladder(2, [1 => 0, 2 => 300]);
        $this->ladder(1, [1 => 0, 2 => 1]);
        $user = User::factory()->create(['sender_level' => 1, 'total_diamond_send' => 298]);
        $edge = User::factory()->create(['sender_level' => 1, 'total_diamond_send' => 299]);

        $this->migration()->up();

        $this->assertSame(299, $this->exp(2, 1), 'one below the next level');
        $this->assertSame([0, 1], [$this->column($user, 'sender_level'), $this->column($edge, 'sender_level')]);
        $this->assertSame(0, $this->exp(1, 1), 'level 2 sits at 1: there is no whole step between 0 and 1');
    }

    public function test_a_ladder_the_admin_already_started_above_zero_is_not_touched_and_down_puts_back_only_what_it_moved(): void
    {
        $this->ladder(2, [1 => 0, 2 => 1000]);
        $this->ladder(1, [1 => 500, 2 => 1000]);
        $charm = User::factory()->create(['received_level' => 1, 'total_diamond_received' => 100]);

        $this->migration()->up();
        $this->assertSame(1, $this->column($charm, 'received_level'), 'a ladder that already starts above zero is not touched');
        $this->assertSame(500, $this->exp(2, 1));

        $this->migration()->down();

        $this->assertSame(0, $this->exp(2, 1), 'the level the migration moved goes back');
        $this->assertSame(500, $this->exp(1, 1), 'the level it never moved stays at 500');
    }

    /** @param array<string,int> $columns */
    private function manyUsers(int $count, array $columns): void
    {
        foreach (array_chunk(range(1, $count), 500) as $part) {
            DB::table('users')->insert(array_map(fn (int $i) => ['name' => 'lv0', 'email' => "lv0-{$i}-" . uniqid() . '@example.net'] + $columns, $part));
        }
    }

    private function manyAt(string $column, int $level): int
    {
        return DB::table('users')->where('name', 'lv0')->where($column, $level)->count();
    }

    /** Calls $listener with the SQL of every query that runs from now on (it may throw, to cut the migration off where a deploy would be stopped). */
    private function whenAQueryRuns(callable $listener): void
    {
        DB::listen(function ($query) use ($listener) {
            $listener($query->sql);
        });
    }

    public function test_a_run_cut_off_after_the_ladder_moved_is_finished_by_running_it_again(): void
    {
        $this->ladder(2, [1 => 0, 2 => 1000]);
        $this->ladder(1, [1 => 500, 2 => 1000]);
        $this->manyUsers(1500, ['sender_level' => 1, 'total_diamond_send' => 0]);
        $cut = true;
        $reads = 0;
        $this->whenAQueryRuns(function (string $sql) use (&$cut, &$reads) {
            if ($cut && str_contains($sql, 'from `users`') && str_contains($sql, 'order by `id`') && ++$reads === 2) {
                throw new \RuntimeException('the deploy was stopped');
            }
        });

        try {
            $this->migration()->up();
            $this->fail('the run was meant to be cut off');
        } catch (\RuntimeException $e) {
            $this->assertSame('the deploy was stopped', $e->getMessage());
        }
        $cut = false;

        $this->assertSame(500, $this->exp(2, 1), 'the shape of the real failure: the ladder has moved');
        $this->assertSame([1000, 500], [$this->manyAt('sender_level', 0), $this->manyAt('sender_level', 1)], 'a thousand went down and five hundred are still at level 1 below the step');

        $this->migration()->up();

        $this->assertSame([1500, 0], [$this->manyAt('sender_level', 0), $this->manyAt('sender_level', 1)], 'running it again finishes the users');
        $this->assertCount(1, File::glob($this->backups . '/app/backups/levels-first-step-*.json'), 'the second run saved no second file');
    }

    public function test_a_user_who_passed_the_step_after_he_was_read_stays_at_level_1(): void
    {
        $this->ladder(2, [1 => 0, 2 => 1000]);
        $this->ladder(1, [1 => 500, 2 => 1000]);
        $low = User::factory()->create(['sender_level' => 1, 'total_diamond_send' => 100]);
        $racer = User::factory()->create(['sender_level' => 1, 'total_diamond_send' => 100]);
        $passed = false;
        $this->whenAQueryRuns(function (string $sql) use (&$passed, $racer) {
            if (! $passed && str_contains($sql, 'from `users`') && str_contains($sql, 'order by `id`')) {
                $passed = true;
                DB::table('users')->where('id', $racer->id)->update(['total_diamond_send' => 700]);
            }
        });

        $this->migration()->up();

        $this->assertTrue($passed, 'the user was read before he passed the step');
        $this->assertSame([0, 1], [$this->column($low, 'sender_level'), $this->column($racer, 'sender_level')], 'the write checks the user again');
    }

    public function test_a_charm_ladder_at_zero_is_moved_when_the_wealth_ladder_was_started_above_zero_by_the_admin(): void
    {
        $this->ladder(2, [1 => 500, 2 => 1000]);
        $this->ladder(1, [1 => 0, 2 => 1000]);
        $wealth = User::factory()->create(['sender_level' => 1, 'total_diamond_send' => 100]);
        $charm = User::factory()->create(['received_level' => 1, 'total_diamond_received' => 100]);

        $this->migration()->up();

        $this->assertSame([500, 500], [$this->exp(2, 1), $this->exp(1, 1)]);
        $this->assertSame([1, 0], [$this->column($wealth, 'sender_level'), $this->column($charm, 'received_level')], 'the wealth ladder is not touched, the charm one is');
    }

    public function test_running_it_again_after_the_admin_changed_the_step_lowers_nobody(): void
    {
        $this->ladder(2, [1 => 0, 2 => 1000]);
        $this->ladder(1, [1 => 500, 2 => 1000]);
        $this->migration()->up();
        DB::table('level_tiers')->where(['type' => 2, 'level' => 1])->update(['exp' => 100]);
        $user = User::factory()->create(['sender_level' => 1, 'total_diamond_send' => 50]);

        $this->migration()->up();

        $this->assertSame(1, $this->column($user, 'sender_level'), 'a step the admin changed is not the one this migration set');
    }

    public function test_down_leaves_the_level_alone_when_another_level_took_the_old_step(): void
    {
        $this->ladder(2, [1 => 0, 2 => 1000]);
        $this->ladder(1, [1 => 500, 2 => 1000]);
        $this->migration()->up();
        DB::table('level_tiers')->insert(['type' => 2, 'level' => 7, 'exp' => 0, 'img' => '']);

        $this->migration()->down();

        $this->assertSame(500, $this->exp(2, 1), 'two levels of one ladder never share a step');
    }

    public function test_down_does_not_write_over_a_step_the_admin_changed_after_the_migration(): void
    {
        $this->ladder(2, [1 => 0, 2 => 1000]);
        $this->ladder(1, [1 => 500, 2 => 1000]);
        $this->migration()->up();
        DB::table('level_tiers')->where(['type' => 2, 'level' => 1])->update(['exp' => 123]);

        $this->migration()->down();

        $this->assertSame(123, $this->exp(2, 1));
    }

    public function test_down_reads_the_newest_file_and_not_an_older_one(): void
    {
        $this->ladder(2, [1 => 0, 2 => 1000]);
        $this->ladder(1, [1 => 500, 2 => 1000]);
        $charmFirst = (int) DB::table('level_tiers')->where(['type' => 1, 'level' => 1])->value('id');
        File::ensureDirectoryExists($this->backups . '/app/backups');
        File::put($this->backups . '/app/backups/levels-first-step-20240101-000000.json', json_encode([['type' => 1, 'id' => $charmFirst, 'from' => 0, 'to' => 500]]));
        $this->migration()->up();

        $this->migration()->down();

        $this->assertSame([0, 500], [$this->exp(2, 1), $this->exp(1, 1)], 'only what the newest run moved goes back');
    }
}
