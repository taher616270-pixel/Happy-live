<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Support\ExpSourceCatalog;
use Tests\TestCase;

/** levels.award_exp: the one door through which any feature gives exp, with a key that makes a retry give nothing. */
final class ExpAwardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        foreach ([1, 2] as $type) {
            foreach ([1 => 100, 2 => 250, 3 => 1000] as $level => $exp) {
                DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => "{$type}-{$level}.png"]);
            }
        }
        \Modules\Levels\Entities\LevelTier::flushLevelCaches();
        DB::table('f_levels__exp_source_settings')->delete();
        ExpSourceCatalog::register('qa.gift', 'levels', 'qa gift', 'wealth');
        ExpSourceCatalog::register('qa.chat', 'levels', 'qa chat', 'charm', 1.0, 100);
    }

    protected function tearDown(): void
    {
        PanelSlots::forget(ExpSourceCatalog::PLACE, 'qa.gift');
        PanelSlots::forget(ExpSourceCatalog::PLACE, 'qa.chat');
        parent::tearDown();
    }

    private function award(User $user, string $ladder, string $source, int $amount, string $key): int
    {
        return (int) FeatureCalls::call('levels.award_exp', -1, $user->id, $ladder, $source, $amount, $key);
    }

    private function exp(User $u, string $column): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value($column);
    }

    public function test_one_coin_is_one_exp_by_default_and_the_level_rises_with_it(): void
    {
        $user = User::factory()->create(['total_diamond_send' => 0, 'sender_level' => 0]);

        $this->assertSame(260, $this->award($user, 'wealth', 'qa.gift', 260, 'gift:1'));

        $this->assertSame(260, $this->exp($user, 'total_diamond_send'));
        $this->assertSame(2, (int) DB::table('users')->where('id', $user->id)->value('sender_level'));
    }

    public function test_the_same_key_gives_nothing_the_second_time(): void
    {
        $user = User::factory()->create(['total_diamond_send' => 0]);

        $this->assertSame(50, $this->award($user, 'wealth', 'qa.gift', 50, 'gift:7'));
        $this->assertSame(0, $this->award($user, 'wealth', 'qa.gift', 50, 'gift:7'));

        $this->assertSame(50, $this->exp($user, 'total_diamond_send'));
        $this->assertSame(1, DB::table('f_levels__exp_awards')->where('award_key', 'gift:7')->count());
    }

    public function test_the_multiplier_and_the_fixed_amount_of_a_source_decide_the_exp(): void
    {
        $user = User::factory()->create(['total_diamond_send' => 0, 'total_diamond_received' => 0]);
        DB::table('f_levels__exp_source_settings')->insert(['source' => 'qa.gift', 'enabled' => 1, 'multiplier' => 10, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(1000, $this->award($user, 'wealth', 'qa.gift', 100, 'gift:2'));
        $this->assertSame(100, $this->award($user, 'charm', 'qa.chat', 1, 'chat:30'), 'the source says 100 per action whatever amount the caller passes');
        $this->assertSame(100, $this->exp($user, 'total_diamond_received'));
    }

    public function test_a_switched_off_unknown_or_misplaced_source_gives_nothing(): void
    {
        $user = User::factory()->create(['total_diamond_send' => 0]);
        DB::table('f_levels__exp_source_settings')->insert(['source' => 'qa.gift', 'enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(0, $this->award($user, 'wealth', 'qa.gift', 50, 'a'));
        $this->assertSame(0, $this->award($user, 'wealth', 'nobody.knows', 50, 'b'));
        $this->assertSame(0, $this->award($user, 'wealth', 'qa.chat', 50, 'c'), 'qa.chat feeds charm, not wealth');
        $this->assertSame(0, $this->award($user, 'height', 'qa.gift', 50, 'd'));
        $this->assertSame(0, $this->exp($user, 'total_diamond_send'));
    }

    public function test_the_daily_cap_per_user_stops_the_exp_without_touching_other_users(): void
    {
        $a = User::factory()->create(['total_diamond_send' => 0]);
        $b = User::factory()->create(['total_diamond_send' => 0]);
        DB::table('f_levels__exp_source_settings')->insert(['source' => 'qa.gift', 'enabled' => 1, 'daily_cap_per_user' => 120, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(100, $this->award($a, 'wealth', 'qa.gift', 100, 'k1'));
        $this->assertSame(20, $this->award($a, 'wealth', 'qa.gift', 100, 'k2'), 'only what is left of the cap');
        $this->assertSame(0, $this->award($a, 'wealth', 'qa.gift', 100, 'k3'));
        $this->assertSame(100, $this->award($b, 'wealth', 'qa.gift', 100, 'k4'));
    }

    public function test_the_admin_grant_sources_are_the_features_own_and_give_without_any_other_feature(): void
    {
        $user = User::factory()->create(['total_diamond_send' => 0, 'total_diamond_received' => 0]);

        $this->assertSame(120, $this->award($user, 'wealth', 'levels.admin_wealth', 120, 'admin:1'));
        $this->assertSame(80, $this->award($user, 'charm', 'levels.admin_charm', 80, 'admin:2'));
        $this->assertSame(120, $this->exp($user, 'total_diamond_send'));
        $this->assertSame(80, $this->exp($user, 'total_diamond_received'));
    }

    public function test_a_level_goes_down_when_the_exp_of_its_tier_is_raised(): void
    {
        $user = User::factory()->create(['total_diamond_send' => 300, 'sender_level' => 2]);
        DB::table('level_tiers')->where(['type' => 2, 'level' => 2])->update(['exp' => 5000]);
        \Modules\Levels\Entities\LevelTier::flushLevelCaches();

        $this->award($user, 'wealth', 'qa.gift', 1, 'x');

        $this->assertSame(1, (int) DB::table('users')->where('id', $user->id)->value('sender_level'));
    }
}
