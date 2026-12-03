<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use ReflectionProperty;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Jobs\RewardWinnerLevel;
use Modules\Levels\Jobs\RewardWinnerLevelInterval;
use Modules\Levels\Services\ExpAwarder;
use Modules\Levels\Support\ExpSourceCatalog;
use Tests\TestCase;

/** The fixes of the 11-02 certificate round: the reward jobs really run, a fixed exp ignores the amount, a key is per user, no global multiplier, the ladder seed command, the removal migration. */
final class LevelsCertFixesTest extends TestCase
{
    use DatabaseTransactions;

    private ReflectionProperty $calls;

    private array $saved;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        foreach ([1, 2] as $type) {
            foreach ([1 => 100, 2 => 250, 3 => 1000] as $level => $exp) {
                DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => "{$type}-{$level}.png"]);
            }
        }
        LevelTier::flushLevelCaches();
        DB::table('f_levels__exp_source_settings')->delete();
        ExpSourceCatalog::register('qa.fixed', 'levels', 'qa fixed', 'wealth', 1.0, 50);
        ExpSourceCatalog::register('qa.plain', 'levels', 'qa plain', 'wealth');
        $this->calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $this->saved = $this->calls->getValue();
        $copy = $this->saved;
        unset($copy['wallet.credit_coins'], $copy['medals.grant']);
        $this->calls->setValue(null, $copy);
    }

    protected function tearDown(): void
    {
        $this->calls->setValue(null, $this->saved);
        PanelSlots::forget(ExpSourceCatalog::PLACE, 'qa.fixed');
        PanelSlots::forget(ExpSourceCatalog::PLACE, 'qa.plain');
        parent::tearDown();
    }

    public function test_the_interval_job_pays_a_coin_reward_and_leaves_an_old_medal_reward_row_alone(): void
    {
        $coins = [];
        $medals = [];
        FeatureCalls::register('wallet.credit_coins', 'fake', function (int $userId, int $amount, string $reason) use (&$coins) {
            $coins[] = [$userId, $amount, $reason];
            return 1;   // the balance that resulted: the engine counts no answer as no credit
        });
        FeatureCalls::register('medals.grant', 'fake', function (int $userId, int $medalId, string $reason, ?string $until) use (&$medals) {
            $medals[] = [$userId, $medalId, $reason];
        });
        $user = User::factory()->create();
        $interval = DB::table('level_intervals')->insertGetId(['name' => 'qa', 'min' => 1, 'max' => 5, 'type' => 2]);
        DB::table('reward_level_intervals')->insert([
            ['level_interval_id' => $interval, 'type' => 'coins', 'target' => '700', 'expire' => 0],
            ['level_interval_id' => $interval, 'type' => 'achievement', 'target' => '9', 'expire' => 0],
        ]);

        (new RewardWinnerLevelInterval($user->id, 3, 2))->handle();

        $this->assertSame([[$user->id, 700, 'level_interval']], $coins);
        $this->assertSame([], $medals, "a medal is no reward type: an old row of it gives nothing");
        $this->assertSame(1, DB::table('winner_level_intervals')->where(['user_id' => $user->id, 'level_interval_id' => $interval])->count());
    }

    public function test_the_reward_job_pays_the_coin_reward(): void
    {
        $coins = [];
        FeatureCalls::register('wallet.credit_coins', 'fake', function (int $userId, int $amount, string $reason) use (&$coins) {
            $coins[] = [$userId, $amount, $reason];
            return 1;   // the balance that resulted: the engine counts no answer as no credit
        });
        $user = User::factory()->create();
        $interval = DB::table('level_intervals')->insertGetId(['name' => 'qa interval', 'min' => 1, 'max' => 5, 'type' => 1]);
        DB::table('reward_level_intervals')->insert(['level_interval_id' => $interval, 'type' => 'coins', 'target' => '300', 'expire' => 0]);

        (new RewardWinnerLevel($user->id, 2, 1))->handle();

        $this->assertSame([[$user->id, 300, 'level_interval']], $coins);
    }

    public function test_a_source_with_a_fixed_exp_gives_it_when_the_caller_sends_zero(): void
    {
        $user = User::factory()->create(['total_diamond_send' => 0, 'sender_level' => 0]);

        $given = (int) FeatureCalls::call('levels.award_exp', -1, $user->id, 'wealth', 'qa.fixed', 0, 'fixed:1');

        $this->assertSame(50, $given);
        $this->assertSame(0, (int) FeatureCalls::call('levels.award_exp', -1, $user->id, 'wealth', 'qa.plain', 0, 'plain:1'), 'a plain source with no amount gives nothing');
    }

    public function test_the_same_key_for_two_users_gives_each_his_exp_and_a_repeat_gives_nothing(): void
    {
        $a = User::factory()->create(['total_diamond_send' => 0]);
        $b = User::factory()->create(['total_diamond_send' => 0]);

        $this->assertSame(10, (int) FeatureCalls::call('levels.award_exp', -1, $a->id, 'wealth', 'qa.plain', 10, 'k:1'));
        $this->assertSame(10, (int) FeatureCalls::call('levels.award_exp', -1, $b->id, 'wealth', 'qa.plain', 10, 'k:1'));
        $this->assertSame(0, (int) FeatureCalls::call('levels.award_exp', -1, $a->id, 'wealth', 'qa.plain', 10, 'k:1'));
    }

    public function test_a_stored_global_multiplier_changes_nothing(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'exp_sender_percentage'], ['value' => '5']);
        config(['exp_percentages' => ['exp_sender_percentage' => 5, 'exp_received_percentage' => 5]]);
        $user = User::factory()->create(['total_diamond_send' => 0, 'sender_level' => 0]);

        app(ExpAwarder::class)->award($user->id, 'wealth', 'qa.plain', 120, 'm:1');

        $this->assertSame(1, (int) DB::table('users')->where('id', $user->id)->value('sender_level'), '120 exp is level 1 (100), not level 3');
        $card = FeatureCalls::call('levels.card', null, 'v2', $user->fresh());
        $this->assertSame(120, $card['sender_num']);
        $this->assertArrayNotHasKey('exp_sender', $card);
    }

    public function test_the_seed_command_fills_both_ladders_and_leaves_a_filled_ladder_alone(): void
    {
        DB::table('level_tiers')->where('type', 1)->delete();
        LevelTier::flushLevelCaches();

        Artisan::call('levels:seed-ladders');

        $this->assertSame(100, DB::table('level_tiers')->where('type', 1)->count(), 'the empty charm ladder is filled');
        $this->assertSame(3, DB::table('level_tiers')->where('type', 2)->count(), 'the wealth ladder had levels: untouched');
        $this->assertSame(500, (int) DB::table('level_tiers')->where(['type' => 1, 'level' => 1])->value('exp'));
        $this->assertSame(50_000_000, (int) DB::table('level_tiers')->where(['type' => 1, 'level' => 100])->value('exp'), 'the last level is the one asked for');
        $exps = DB::table('level_tiers')->where('type', 1)->orderBy('level')->pluck('exp')->all();
        $sorted = $exps;
        sort($sorted);
        $this->assertSame($sorted, $exps, 'strictly rising');

        DB::table('level_tiers')->where('type', 2)->delete();
        Artisan::call('levels:seed-ladders');
        $this->assertSame(100, DB::table('level_tiers')->where('type', 2)->count());
        $this->assertSame(100, DB::table('level_tiers')->where('type', 1)->count(), 'a second run changes nothing');
    }

    public function test_the_migration_saves_the_three_rows_then_removes_them_and_down_restores_them(): void
    {
        $migration = require base_path('Modules/Levels/Database/Migrations/2026_11_02_220000_remove_the_global_exp_multipliers_and_world_chat_config.php');
        foreach (['exp_sender_percentage' => '0.7', 'exp_received_percentage' => '0.9', 'send_world_chat' => '1'] as $name => $value) {
            DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        }
        $before = File::glob(storage_path('app/backups/levels-removed-configs-*.json'));

        $migration->up();

        $this->assertSame(0, DB::table('configs')->whereIn('name', ['exp_sender_percentage', 'exp_received_percentage', 'send_world_chat'])->count());
        $made = array_values(array_diff(File::glob(storage_path('app/backups/levels-removed-configs-*.json')), $before));
        $this->assertCount(1, $made, 'the values were saved first');
        $this->assertStringContainsString('0.7', File::get($made[0]));

        $migration->down();

        $this->assertSame('0.7', DB::table('configs')->where('name', 'exp_sender_percentage')->value('value'));
        $this->assertSame('1', DB::table('configs')->where('name', 'send_world_chat')->value('value'));
        File::delete($made);
    }
}
