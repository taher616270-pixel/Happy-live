<?php

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Levels\Services\LevelUp;
use Modules\Levels\Entities\LevelTier;
use Tests\TestCase;

/**
 * Owner decision (2026-09-05): a level is NEVER recomputed for every user in
 * bulk when the admin edits the level_tiers curve - that is exactly the "1 million
 * users recomputed at once" scenario the owner ruled out. It is recomputed
 * lazily, for one user, only when that user opens "My Level" - and only
 * written back when the number actually changed.
 *
 * Covers both ladders that screen shows: type=2 sender/"الثراء" and
 * type=1 receiver/"الجاذبية". Uses DatabaseTransactions (real MySQL, like the
 * rest of this suite) so the extra level_tiers rows this test inserts never survive
 * past it.
 */
class LevelViewRecalculationTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    public function test_sender_level_catches_up_to_a_curve_change_with_one_read_and_one_write(): void
    {
        $maxLevel = (int) LevelTier::where('type', 2)->max('level');
        $maxExp = (int) LevelTier::where('type', 2)->max('exp');

        // Before the curve change, the user was already sitting at the top
        // of the ladder. fresh() mirrors userLevelDetails(), which recalculates
        // against $request->user()->fresh() - a model instance that has every
        // column populated (not the in-memory one from create(), which only
        // carries the attributes we explicitly set).
        $user = User::factory()->create([
            'sender_level' => $maxLevel,
            'total_diamond_send' => $maxExp + 1000,
        ])->fresh();

        // The admin adds a new, harder tier above the old ceiling - the
        // exact "changed the curve" scenario the owner described.
        $newLevel = $maxLevel + 1;
        LevelTier::create(['type' => 2, 'level' => $newLevel, 'exp' => $maxExp + 500]);

        Queue::fake();   // the medal progress a level change brings is a queued job, never part of the request
        DB::enableQueryLog();
        app(LevelUp::class)->recalculateOnView($user);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // One cheap MAX(level) WHERE exp <= xp read against level_tiers, one UPDATE
        // on users because the number actually moved - never a full-ladder
        // scan or a loop. (A third query - a SELECT on profiles - comes from
        // this model's pre-existing global User::saved() hook that lazily
        // seeds a letter avatar; every level-affecting save() in this
        // codebase already pays it, it is not something this feature adds.)
        $vipReads = array_filter($queries, fn ($q) => str_contains(strtolower($q['query']), 'from `level_tiers`'));
        $userWrites = array_filter($queries, fn ($q) => str_starts_with(strtolower($q['query']), 'update `users`'));
        // the ladders come from the catalogue now, which reads them once per request (and not at all when they are cached)
        $this->assertLessThanOrEqual(1, count($vipReads), 'Expected at most one cheap level_tiers lookup, got: ' . json_encode($queries));
        $this->assertCount(1, $userWrites, 'Expected exactly one write to users, got: ' . json_encode($queries));
        $this->assertLessThanOrEqual(3, count($queries), 'Recalculating one user must stay cheap: ' . json_encode($queries));

        $user->refresh();
        $this->assertSame($newLevel, $user->sender_level);
    }

    public function test_sender_level_is_not_written_when_nothing_changed(): void
    {
        $maxLevel = (int) LevelTier::where('type', 2)->max('level');
        $maxExp = (int) LevelTier::where('type', 2)->max('exp');

        // Already correctly at the ceiling for the CURRENT (untouched) curve.
        $user = User::factory()->create([
            'sender_level' => $maxLevel,
            'total_diamond_send' => $maxExp,
        ])->fresh();

        Queue::fake();   // the medal progress a level change brings is a queued job, never part of the request
        DB::enableQueryLog();
        app(LevelUp::class)->recalculateOnView($user);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Only the read. No UPDATE at all when the computed level matches
        // what is already stored - the "don't write a million rows for
        // nothing" requirement.
        $this->assertSame([], array_values(array_filter($queries, fn ($q) => stripos($q["query"], "update") === 0)), "nothing changed, so nothing is written");
        $this->assertStringContainsStringIgnoringCase('select', $queries[0]['query']);

        $user->refresh();
        $this->assertSame($maxLevel, $user->sender_level);
    }

    public function test_receiver_level_catches_up_the_same_way(): void
    {
        $maxLevel = (int) LevelTier::where('type', 1)->max('level');
        $maxExp = (int) LevelTier::where('type', 1)->max('exp');

        $user = User::factory()->create([
            'received_level' => $maxLevel,
            'total_diamond_received' => $maxExp + 1000,
        ])->fresh();

        $newLevel = $maxLevel + 1;
        LevelTier::create(['type' => 1, 'level' => $newLevel, 'exp' => $maxExp + 500]);

        app(LevelUp::class)->recalculateOnView($user);

        $user->refresh();
        $this->assertSame($newLevel, $user->received_level);
    }

    public function test_receiver_level_is_not_written_when_nothing_changed(): void
    {
        // both ladders prepared here: the test does not lean on what the database happens to hold
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        foreach ([1, 2] as $type) {
            foreach ([1 => 0, 2 => 100, 3 => 200] as $level => $exp) {
                DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => "levels/t{$type}-{$level}.png", 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        LevelTier::flushLevelCaches();

        $user = User::factory()->create([
            'received_level' => 3,
            'total_diamond_received' => 200,
            'sender_level' => 3,
            'total_diamond_send' => 200,
        ])->fresh();

        Queue::fake();   // the medal progress a level change brings is a queued job, never part of the request
        DB::enableQueryLog();
        app(LevelUp::class)->recalculateOnView($user);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([], array_values(array_filter($queries, fn ($q) => stripos($q['query'], 'update') === 0)), 'nothing changed, so nothing is written');

        $user->refresh();
        $this->assertSame(3, $user->received_level);
    }

    /** Owner 2026-11-02: a level is always the one of the exp and the ladder as they are now, so a harder ladder lowers it. */
    public function test_a_harder_curve_lowers_the_level_when_the_user_opens_his_levels(): void
    {
        DB::table('level_tiers')->where('type', 2)->delete();
        DB::table('level_tiers')->insert(['type' => 2, 'level' => 1, 'exp' => 100, 'img' => '1.png']);
        LevelTier::flushLevelCaches();

        $user = User::factory()->create([
            'sender_level' => 5,
            'total_diamond_send' => 0,
        ])->fresh();

        app(LevelUp::class)->recalculateOnView($user);

        $user->refresh();
        $this->assertSame(0, (int) $user->sender_level);
    }
}
