<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Jobs\RecalculateLadderLevels;
use Modules\Levels\Jobs\SendLevelUpMessage;
use Modules\Levels\Services\LevelUp;
use Modules\Levels\Support\ExpSourceCatalog;
use App\Services\Notifications\NotificationTemplates;
use Tests\TestCase;

/**
 * The level-up message (the push and the official message "you reached level N") was said by the gifts until they moved their exp to the one door
 * levels.award_exp; from then on nobody said "users.level_up", the listener, the job and the notifier ran for nobody and the user who climbed heard nothing,
 * while the feature still promises level-up notifications. The door says it now, once per award that moved the level, after the award committed.
 */
final class ReachingALevelSendsTheLevelUpMessageTest extends TestCase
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
        LevelTier::flushLevelCaches();
        // the messages are templates of the base Notifier: no template, no message
        [$defs] = NotificationTemplates::parseSlot(json_decode((string) file_get_contents(base_path('Modules/Levels/feature.json')), true)['slots']['notification_types'], 'levels');
        NotificationTemplates::plant($defs, 'levels');
        DB::table('f_levels__exp_source_settings')->delete();
        ExpSourceCatalog::register('qa.gift', 'levels', 'qa gift', 'wealth');
        ExpSourceCatalog::register('qa.chat', 'levels', 'qa chat', 'charm');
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

    /** @return Collection<int, OfficialMessage> */
    private function messages(User $user): Collection
    {
        return OfficialMessage::query()->where('user_id', $user->id)->orderBy('id')->get();
    }

    public function test_a_user_who_reaches_a_level_gets_one_message_and_a_repeat_or_a_smaller_award_gets_none(): void
    {
        $user = User::factory()->create(['total_diamond_send' => 0, 'sender_level' => 0, 'lan' => 'en', 'name' => 'Nour']);

        $this->assertSame(120, $this->award($user, 'wealth', 'qa.gift', 120, 'gift:1'), 'level 1 asks for 100');
        $this->assertCount(1, $this->messages($user));
        $this->assertSame('Congratulations Nour, you reached wealth level 1', $this->messages($user)->first()->content);
        $this->assertSame('Wealth level upgraded', $this->messages($user)->first()->title);

        $this->assertSame(0, $this->award($user, 'wealth', 'qa.gift', 120, 'gift:1'), 'the same send again');
        $this->assertSame(10, $this->award($user, 'wealth', 'qa.gift', 10, 'gift:2'), 'exp that stays on level 1');
        $this->assertCount(1, $this->messages($user), 'a repeat and an award that moves nothing say nothing');

        $this->award($user, 'wealth', 'qa.gift', 900, 'gift:3');
        $this->assertSame(3, (int) DB::table('users')->where('id', $user->id)->value('sender_level'));
        $this->assertCount(2, $this->messages($user), 'one message for the award that climbed, even if it jumped two levels');
        $this->assertSame('Congratulations Nour, you reached wealth level 3', $this->messages($user)->last()->content);
    }

    public function test_the_charm_ladder_says_it_in_the_users_language_with_the_charm_words(): void
    {
        $user = User::factory()->create(['total_diamond_received' => 0, 'received_level' => 0, 'lan' => 'ar']);

        $this->award($user, 'charm', 'qa.chat', 300, 'chat:1');

        $this->assertCount(1, $this->messages($user));
        $this->assertSame('مبروك، وصلت لمستوى الجاذبية 2', $this->messages($user)->first()->content);
        $this->assertSame('تمت ترقية مستوى الجاذبية', $this->messages($user)->first()->title);
    }

    public function test_one_job_per_climb_goes_to_the_notification_queue_with_the_side_of_the_ladder(): void
    {
        Queue::fake();
        $user = User::factory()->create(['total_diamond_send' => 0, 'total_diamond_received' => 0, 'sender_level' => 0, 'received_level' => 0]);

        $this->award($user, 'wealth', 'qa.gift', 150, 'gift:1');
        $this->award($user, 'wealth', 'qa.gift', 1, 'gift:2');
        $this->award($user, 'charm', 'qa.chat', 150, 'chat:1');

        Queue::assertPushed(SendLevelUpMessage::class, 2);
        Queue::assertPushedOn('notification', SendLevelUpMessage::class, fn (SendLevelUpMessage $job) => $this->side($job) === SendLevelUpMessage::SENDER && $this->userOf($job) === $user->id);
        Queue::assertPushedOn('notification', SendLevelUpMessage::class, fn (SendLevelUpMessage $job) => $this->side($job) === SendLevelUpMessage::RECEIVED && $this->userOf($job) === $user->id);
    }

    public function test_an_award_that_rolls_back_with_its_send_tells_nobody(): void
    {
        Queue::fake();
        $user = User::factory()->create(['total_diamond_send' => 0, 'sender_level' => 0]);

        try {
            DB::transaction(function () use ($user) {
                $this->award($user, 'wealth', 'qa.gift', 500, 'gift:rolled-back');
                throw new \RuntimeException('the send failed after the exp was given');
            });
            $this->fail('the send was meant to fail');
        } catch (\RuntimeException) {
            // the gift's own transaction rolled the award back
        }

        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('total_diamond_send'));
        Queue::assertNotPushed(SendLevelUpMessage::class);
    }

    public function test_recalculating_a_ladder_moves_levels_but_messages_nobody(): void
    {
        Queue::fake();
        $user = User::factory()->create(['total_diamond_send' => 350, 'sender_level' => 0]);

        $this->assertTrue(app(LevelUp::class)->settle('wealth', User::findOrFail($user->id)), 'the level went up');
        $this->assertFalse(app(LevelUp::class)->settle('wealth', User::findOrFail($user->id)), 'nothing moved the second time');

        DB::table('users')->where('id', $user->id)->update(['sender_level' => 0]);
        (new RecalculateLadderLevels('wealth'))->handle(app(LevelUp::class));

        $this->assertSame(2, (int) DB::table('users')->where('id', $user->id)->value('sender_level'));
        Queue::assertNotPushed(SendLevelUpMessage::class);

        DB::table('level_tiers')->where(['type' => 2, 'level' => 2])->update(['exp' => 5000]);
        LevelTier::flushLevelCaches();
        $this->assertFalse(app(LevelUp::class)->settle('wealth', User::findOrFail($user->id)), 'a level that went down is not a climb');
    }

    private function side(SendLevelUpMessage $job): string
    {
        return (new \ReflectionProperty($job, 'side'))->getValue($job);
    }

    private function userOf(SendLevelUpMessage $job): int
    {
        return (new \ReflectionProperty($job, 'id'))->getValue($job);
    }
}
