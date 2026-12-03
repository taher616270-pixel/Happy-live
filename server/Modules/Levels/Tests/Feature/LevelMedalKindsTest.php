<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Achievement\Support\MedalKinds;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Events\UserLevelChanged;
use Modules\Levels\Services\LevelMedals;
use Modules\Levels\Services\LevelUp;
use Modules\Levels\Support\ExpSourceCatalog;
use ReflectionProperty;
use Tests\TestCase;

/** The level medal kinds (owner decision 2026-11-11): the feature registers two kinds through `medals.register_kind` and tells `medals.add_progress` how far each user got. */
final class LevelMedalKindsTest extends TestCase
{
    use DatabaseTransactions;

    private ReflectionProperty $calls;

    private array $savedCalls;

    private array $savedKinds;

    protected function setUp(): void
    {
        parent::setUp();
        if (! FeatureCalls::has('medals.add_progress') || ! class_exists(MedalKinds::class)) {
            $this->markTestSkipped('needs the medals feature (Achievement) installed');
        }
        $this->calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $this->savedCalls = $this->calls->getValue();
        $kinds = new ReflectionProperty(MedalKinds::class, 'kinds');
        $this->savedKinds = $kinds->getValue();
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        foreach ([1, 2] as $type) {
            foreach ([1 => 100, 2 => 250, 3 => 1000] as $level => $exp) {
                DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => "{$type}-{$level}.png"]);
            }
        }
        LevelTier::flushLevelCaches();
        ExpSourceCatalog::register('qa.medal', 'levels', 'qa medal', 'wealth');
        LevelMedals::register();
        MedalKinds::sync();
    }

    protected function tearDown(): void
    {
        if (isset($this->calls)) {
            $this->calls->setValue(null, $this->savedCalls);
            (new ReflectionProperty(MedalKinds::class, 'kinds'))->setValue(null, $this->savedKinds);
        }
        parent::tearDown();
    }

    /** the kind's own medal level at `$target` levels, so reaching it grants a medal the user then holds */
    private function medalAt(string $kind, int $target): int
    {
        $achievement = (int) DB::table('achievements')->where('type', $kind)->value('id');

        return (int) DB::table('achievement_levels')->insertGetId(['achievement_id' => $achievement, 'target' => $target, 'valid_image' => 'v.png', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function holds(int $userId, int $levelId): bool
    {
        return DB::table('user_achievement_levels')->where(['user_id' => $userId, 'achievement_level_id' => $levelId])->exists();
    }

    /** the medals are replaced by a recorder for this test (the real port is answered by the medals feature, one owner per name) */
    private function fakeProgress(Closure $fake): void
    {
        $copy = $this->calls->getValue();
        unset($copy['medals.add_progress']);
        $this->calls->setValue(null, $copy);
        FeatureCalls::register('medals.add_progress', 'fake', $fake);
    }

    public function test_the_two_kinds_appear_when_the_medals_feature_is_installed(): void
    {
        $this->assertTrue(MedalKinds::isRegistered('level_wealth_reached'));
        $this->assertTrue(MedalKinds::isRegistered('level_attraction_reached'));
        $this->assertNotSame(MedalKinds::tabOf('level_wealth_reached'), MedalKinds::tabOf('level_attraction_reached'));
        $this->assertSame(MedalKinds::UNIT_COUNT, MedalKinds::unit('level_wealth_reached'));
        $this->assertSame(1, DB::table('achievements')->where('type', 'level_wealth_reached')->count());
        $this->assertSame(1, DB::table('achievements')->where('type', 'level_attraction_reached')->count());
        $this->assertNotSame('levels::medal.level_wealth_reached', MedalKinds::label('level_wealth_reached'), 'the name is translated');
    }

    /** the owner's ask (2026-11-14): the medal form picks a level of the kind's own ladder, no typed number */
    public function test_the_medal_form_offers_the_levels_of_each_own_ladder(): void
    {
        DB::table('level_tiers')->where(['type' => 1, 'level' => 3])->delete();
        LevelTier::flushLevelCaches();

        $wealth = MedalKinds::targetOptions(LevelMedals::WEALTH);
        $charm = MedalKinds::targetOptions(LevelMedals::CHARM);

        $this->assertSame([1, 2, 3], array_keys($wealth));
        $this->assertSame([1, 2], array_keys($charm), 'the charm ladder is its own list');
        $this->assertNotSame('levels::medal.level_option', $wealth[1], 'the option text is translated');
        $this->assertNotSame('levels::medal.target_wealth_level', MedalKinds::targetLabel(LevelMedals::WEALTH));
        $this->assertNotSame(MedalKinds::targetLabel(LevelMedals::WEALTH), MedalKinds::targetLabel(LevelMedals::CHARM));
    }

    public function test_reaching_the_picked_level_grants_and_a_lower_one_does_not(): void
    {
        $picked = $this->medalAt(LevelMedals::WEALTH, 2);
        $user = User::factory()->create(['total_diamond_send' => 0, 'sender_level' => 0]);

        FeatureCalls::call('levels.award_exp', -1, $user->id, 'wealth', 'qa.medal', 120, 'k1');
        $this->assertSame(1, (int) User::query()->find($user->id)->sender_level);
        $this->assertFalse($this->holds((int) $user->id, $picked), 'level 1 is below the picked level 2');

        FeatureCalls::call('levels.award_exp', -1, $user->id, 'wealth', 'qa.medal', 200, 'k2');
        $this->assertSame(2, (int) User::query()->find($user->id)->sender_level);
        $this->assertTrue($this->holds((int) $user->id, $picked));
    }

    public function test_its_tabs_clash_with_no_other_kind(): void
    {
        $tabs = [];
        foreach (MedalKinds::types() as $type) {
            $tabs[] = MedalKinds::tabOf($type);
        }
        $this->assertSame($tabs, array_values(array_unique($tabs)), 'two kinds hold one tab');
        $this->assertSame(LevelMedals::TAB_WEALTH, MedalKinds::tabOf(LevelMedals::WEALTH));
        $this->assertSame(LevelMedals::TAB_CHARM, MedalKinds::tabOf(LevelMedals::CHARM));
    }

    public function test_nothing_breaks_without_the_medals_feature(): void
    {
        $copy = $this->savedCalls;
        unset($copy['medals.register_kind'], $copy['medals.add_progress']);
        $this->calls->setValue(null, $copy);
        $user = User::factory()->create();

        LevelMedals::register();
        $fed = (new LevelMedals())->feed((int) $user->id, UserLevelChanged::KIND_SENDER, 5);
        UserLevelChanged::dispatchAfterCommit((int) $user->id, UserLevelChanged::KIND_SENDER, 0, 5);

        $this->assertFalse($fed);
        $this->assertSame(0, DB::table('f_levels__medal_progress')->where('user_id', $user->id)->count(), 'nothing is marked as told while nobody can take it');
    }

    public function test_a_user_who_reaches_the_level_gets_the_medal(): void
    {
        $level = $this->medalAt(LevelMedals::WEALTH, 2);
        $user = User::factory()->create(['total_diamond_send' => 0, 'sender_level' => 0]);

        $this->assertFalse($this->holds((int) $user->id, $level));
        FeatureCalls::call('levels.award_exp', -1, $user->id, 'wealth', 'qa.medal', 300, 'k1');
        $this->assertSame(2, (int) User::query()->find($user->id)->sender_level);

        $this->assertTrue($this->holds((int) $user->id, $level), 'the user reached level 2 and holds the medal');
    }

    public function test_the_charm_ladder_feeds_its_own_kind_only(): void
    {
        $wealth = $this->medalAt(LevelMedals::WEALTH, 1);
        $charm = $this->medalAt(LevelMedals::CHARM, 1);
        $user = User::factory()->create();

        DB::table('users')->where('id', $user->id)->update(['received_level' => 1]);
        UserLevelChanged::dispatchAfterCommit((int) $user->id, UserLevelChanged::KIND_RECEIVED, 0, 1);

        $this->assertTrue($this->holds((int) $user->id, $charm));
        $this->assertFalse($this->holds((int) $user->id, $wealth));
    }

    public function test_the_charge_ladder_brings_no_medal(): void
    {
        $told = [];
        $this->fakeProgress(function (User $user, string $kind, int $amount, ?int $subject = null) use (&$told) {
            $told[] = [$kind, $amount];
        });
        $user = User::factory()->create();

        UserLevelChanged::dispatchAfterCommit((int) $user->id, UserLevelChanged::KIND_CHARGE, 0, 4);

        $this->assertSame([], $told);
    }

    /** every writer of a stored level ends in the one event: the model save (user form, recalculation, grant), and the raw-update writers through the port */
    public function test_every_writer_of_a_level_tells_the_medals_the_difference(): void
    {
        $told = [];
        $this->fakeProgress(function (User $user, string $kind, int $amount, ?int $subject = null) use (&$told) {
            $told[] = [$kind, $amount];
        });
        $user = User::factory()->create(['total_diamond_send' => 0, 'sender_level' => 0, 'received_level' => 0]);

        $user->sender_level = 2;                      // a model save (the user form, LevelUp::settle)
        $user->save();
        DB::table('users')->where('id', $user->id)->update(['sender_level' => 3]);
        FeatureCalls::call('levels.level_changed', null, (int) $user->id, 'sender', 2, 3);   // a raw update that says it itself (the level is already stored)
        $user->forceFill(['total_diamond_received' => 150])->save();
        (new LevelUp())->recalculateOnView($user->fresh());   // the recalculation commands and the profile view

        $this->assertSame([['level_wealth_reached', 2], ['level_wealth_reached', 1], ['level_attraction_reached', 1]], $told);
    }

    /** the request that moved the level pays nothing for the medals: one queued job per ladder move, none for the charge ladder */
    public function test_a_level_change_queues_one_job_and_does_not_feed_in_the_request(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $user = User::factory()->create();

        UserLevelChanged::dispatchAfterCommit((int) $user->id, UserLevelChanged::KIND_SENDER, 0, 2);
        UserLevelChanged::dispatchAfterCommit((int) $user->id, UserLevelChanged::KIND_CHARGE, 0, 2);

        \Illuminate\Support\Facades\Queue::assertPushedOn('level_rewards', \Modules\Levels\Jobs\FeedLevelMedal::class);
        \Illuminate\Support\Facades\Queue::assertPushed(\Modules\Levels\Jobs\FeedLevelMedal::class, 1);
        $this->assertSame(0, DB::table('f_levels__medal_progress')->where('user_id', $user->id)->count());
    }

    public function test_a_level_that_drops_and_returns_is_not_counted_twice(): void
    {
        $told = [];
        $this->fakeProgress(function (User $user, string $kind, int $amount, ?int $subject = null) use (&$told) {
            $told[] = $amount;
        });
        $user = User::factory()->create();
        $medals = new LevelMedals();

        $medals->feed((int) $user->id, 'sender', 3);
        $medals->feed((int) $user->id, 'sender', 1);   // a ladder edit took it down
        $medals->feed((int) $user->id, 'sender', 3);   // and back
        $medals->feed((int) $user->id, 'sender', 4);

        $this->assertSame([3, 1], $told);
    }

    public function test_the_backfill_gives_existing_users_their_progress_once(): void
    {
        $told = [];
        $this->fakeProgress(function (User $user, string $kind, int $amount, ?int $subject = null) use (&$told) {
            $told[$user->id . ':' . $kind] = ($told[$user->id . ':' . $kind] ?? 0) + $amount;
        });
        $high = User::factory()->create();
        $none = User::factory()->create();
        DB::table('users')->where('id', $high->id)->update(['sender_level' => 7, 'received_level' => 2]);
        DB::table('users')->where('id', $none->id)->update(['sender_level' => 0, 'received_level' => 0]);

        Artisan::call('levels:feed-medals', ['--chunk' => 1]);
        $first = $told;
        Artisan::call('levels:feed-medals', ['--chunk' => 1]);

        $this->assertSame(7, $first[$high->id . ':level_wealth_reached']);
        $this->assertSame(2, $first[$high->id . ':level_attraction_reached']);
        $this->assertArrayNotHasKey($none->id . ':level_wealth_reached', $first);
        $this->assertSame($first, $told, 'a second run adds nothing');
    }

    public function test_the_backfill_counts_only_the_difference_when_the_user_moved_meanwhile(): void
    {
        $told = [];
        $this->fakeProgress(function (User $user, string $kind, int $amount, ?int $subject = null) use (&$told) {
            $told[] = [$kind, $amount];
        });
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['sender_level' => 5, 'received_level' => 0]);
        (new LevelMedals())->feed((int) $user->id, 'sender', 3);

        Artisan::call('levels:feed-medals');

        $this->assertSame([['level_wealth_reached', 3], ['level_wealth_reached', 2]], $told);
    }

    public function test_the_backfill_waits_when_the_medals_feature_is_missing_and_marks_nothing(): void
    {
        $copy = $this->savedCalls;
        unset($copy['medals.add_progress']);
        $this->calls->setValue(null, $copy);
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['sender_level' => 5]);

        $this->assertSame(0, Artisan::call('levels:feed-medals'));

        $this->assertSame(0, DB::table('f_levels__medal_progress')->where('user_id', $user->id)->count());
    }

    /** the owner's ask (2026-11-14): the names read "Wealth medal" / "Charm medal", like the other medal kinds, without the word "level" */
    public function test_the_two_kind_names_do_not_say_level(): void
    {
        foreach (['ar' => ['ميدالية الثراء', 'ميدالية الجاذبية'], 'en' => ['Wealth medal', 'Charm medal']] as $locale => [$wealth, $charm]) {
            $this->assertSame($wealth, (string) __('levels::medal.level_wealth_reached', [], $locale));
            $this->assertSame($charm, (string) __('levels::medal.level_attraction_reached', [], $locale));
        }
        $app = json_decode((string) file_get_contents(__DIR__.'/../../Resources/i18n/app/ar.json'), true);
        $this->assertSame('ميدالية الثراء', $app['Wealth Level Medal']);
        $this->assertSame('ميدالية الجاذبية', $app['Charm Level Medal']);
    }
}
