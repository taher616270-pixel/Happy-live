<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Models\User;
use App\Rewards\KeyedOrigin;
use App\Rewards\LegacyKind;
use App\Rewards\NullRewardKind;
use App\Rewards\RewardContext;
use App\Rewards\RewardItem;
use App\Rewards\RewardKinds;
use App\Rewards\Rewards;
use App\Rewards\RewardSurfaces;
use App\Services\AppFeatureService;
use App\Services\Rewards\RewardDuration;
use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureSwitch;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Services\VipKind;
use Modules\Vip\Services\VipRewardGrant;
use Modules\Vip\Tests\Support\NeedsTables;
use Tests\TestCase;

/**
 * The VIP level as the ONE reward kind of the engine (rewards engine P2). The three old ways (the reward granter, the prize kind's grant, the
 * port's write) are one: the engine gives a level once per payment name, never twice, a refused item leaves no row and no level, a closed
 * feature or an unregistered kind is said in the log, and the kind takes back only what one origin gave. Counted on the real rows.
 */
final class VipKindTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsTables;

    protected function setUp(): void
    {
        parent::setUp();
        // the engine pays only on a surface somebody registered
        $surfaces = app(\App\Rewards\RewardSurfaces::class);
        $surfaces->has('ranking') || $surfaces->register('ranking', owner: 'qa_surface');
        $this->needsTables('o_vips', 'users_vips', 'reward_grants', 'official_messages');
        config(['app.projectName' => 'qa-vip-kind']);
        Http::fake();
    }

    protected function tearDown(): void
    {
        AppFeatureService::forgetStatus('vip');
        FeatureSwitch::flush();
        parent::tearDown();
    }

    private function user(): User
    {
        $user = User::factory()->create(['is_logout' => 0, 'notification_id' => 'qa-fcm-token']);
        $user->forceFill(['uid' => $user->id])->save();

        return $user->fresh();
    }

    private function level(int $price = 100, ?int $days = 30): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'level' => random_int(300, 400), 'name' => 'vk-vip-' . uniqid(), 'price' => $price, 'expire' => $days, 'img' => 'ovip/vk.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function engine(): Rewards
    {
        return app(Rewards::class);
    }

    private function levels(User $user, ?int $vipId = null): int
    {
        return UserVip::query()->where('user_id', $user->id)->when($vipId, fn ($q) => $q->where('vip_id', $vipId))->count();
    }

    private function ledger(User $user): int
    {
        return (int) DB::table('reward_grants')->where('user_id', $user->id)->where('kind', 'vip')->count();
    }

    private function vip(bool $open): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'vip'], ['status' => $open ? 1 : 0]);
        FeatureSwitch::flush();
        AppFeatureService::forgetStatus('vip');
    }

    public function test_the_vip_registers_one_native_kind_and_not_the_wrapper_of_the_older_ports(): void
    {
        $this->vip(true);
        $kind = app(RewardKinds::class)->for('vip');

        $this->assertInstanceOf(VipKind::class, $kind);
        $this->assertNotInstanceOf(LegacyKind::class, $kind);
        $this->assertSame((string) __('vips'), $kind->label());
        $this->assertFalse($kind->isAmount());
        $this->assertSame(['selectable' => \Modules\Vip\Admin\Selectables\OVips::class, 'field' => 'target2', 'days' => true], $kind->selectable());
        $this->assertSame('target2', $this->engine()->pickers('ranking')['vip']['field']);
    }

    public function test_the_same_payment_name_twice_gives_one_level_and_one_ledger_row(): void
    {
        $this->vip(true);
        $user = $this->user();
        $level = $this->level();
        $ctx = new RewardContext(key: 'ranking:vk-once', origin: 'gift-ranking');

        $first = $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, 7)], $ctx);
        $second = $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, 7)], $ctx);

        $this->assertTrue($first->outcomes()[0]->isGranted());
        $this->assertSame(SkipReason::Duplicate, $second->outcomes()[0]->reason());
        $this->assertSame(1, $this->levels($user, $level), 'the second call did not extend the level');
        $this->assertSame(1, $this->ledger($user));
        $this->assertSame(7, (int) UserVip::query()->where('user_id', $user->id)->value('days'));
    }

    public function test_without_a_payment_name_every_call_writes_one_more_level_which_is_how_a_level_extends(): void
    {
        $this->vip(true);
        $user = $this->user();
        $level = $this->level();
        $ctx = new RewardContext(origin: 'level-reward');

        $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, 7)], $ctx);
        $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, 7)], $ctx);

        $this->assertSame(2, $this->levels($user, $level));
    }

    public function test_a_level_that_does_not_exist_is_skipped_with_no_row_and_no_level(): void
    {
        $this->vip(true);
        $user = $this->user();

        $result = $this->engine()->give('ranking', $user, [new RewardItem('vip', 987654321, 7)], new RewardContext(key: 'ranking:vk-missing', origin: 'gift-ranking'));

        $this->assertSame(SkipReason::TargetMissing, $result->outcomes()[0]->reason());
        $this->assertSame(0, $this->ledger($user), 'a skip does not burn the name');
        $this->assertSame(0, $this->levels($user));
    }

    public function test_a_level_with_no_duration_and_no_days_is_skipped_and_nothing_is_written(): void
    {
        $this->vip(true);
        $user = $this->user();
        $level = $this->level(100, 0);

        $result = $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, null)], new RewardContext(key: 'ranking:vk-nodays', origin: 'gift-ranking'));

        $this->assertSame(SkipReason::NoDuration, $result->outcomes()[0]->reason());
        $this->assertSame(0, $this->ledger($user));
        $this->assertSame(0, $this->levels($user));
    }

    public function test_a_closed_feature_is_feature_closed_and_the_log_says_so(): void
    {
        $this->vip(false);
        $user = $this->user();
        $level = $this->level();
        Log::spy();

        $result = $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, 7)], new RewardContext(key: 'ranking:vk-closed', origin: 'gift-ranking'));

        $this->assertSame(SkipReason::FeatureClosed, $result->outcomes()[0]->reason());
        $this->assertSame(0, $this->levels($user));
        $this->assertSame(0, $this->ledger($user));
        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains((string) $m, "no feature serves the 'vip' kind"))->once();
    }

    public function test_a_kind_nobody_registered_is_the_null_kind_and_gives_nothing_and_the_log_says_so(): void
    {
        $user = $this->user();
        $level = $this->level();
        $this->app->instance(RewardKinds::class, new RewardKinds());
        $this->app->instance(RewardSurfaces::class, $surfaces = new RewardSurfaces());
        $surfaces->register('ranking', owner: 'qa_surface');
        RewardPickers::flush();
        $this->app->instance(RewardPickers::class, new RewardPickers());
        $this->app->instance(RewardGrant::class, new RewardGrant());
        $this->app->forgetInstance(Rewards::class);
        Log::spy();

        $this->assertSame(NullRewardKind::class, get_class(app(RewardKinds::class)->for('vip')));
        $result = $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, 7)], new RewardContext(key: 'ranking:vk-null', origin: 'gift-ranking'));

        $this->assertSame(SkipReason::FeatureClosed, $result->outcomes()[0]->reason());
        $this->assertSame(0, $this->levels($user));
        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains((string) $m, "'vip' kind") && str_contains((string) $m, 'the reward was not given'))->once();
    }

    public function test_the_message_and_picture_of_the_context_reach_the_official_message_and_the_level_is_born_unopened(): void
    {
        $this->vip(true);
        $user = $this->user();
        $level = $this->level();
        $ctx = new RewardContext(key: 'ranking:vk-msg', origin: 'Milestone:5', message: 'vk-message-from-the-milestone', image: 'qa/milestone.png');

        $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, 7)], $ctx);

        $this->assertSame(1, DB::table('official_messages')->where('user_id', $user->id)->count());
        $this->assertSame('vk-message-from-the-milestone', DB::table('official_messages')->where('user_id', $user->id)->value('title'));
        $row = UserVip::query()->where('user_id', $user->id)->first();
        $this->assertSame(['Milestone:5', 0, 0], [$row->receive_type, (int) $row->is_used, (int) $row->using]);
        $this->assertNull($row->expire, 'the clock starts at the first use, not at the grant');
    }

    public function test_the_ranking_origin_adds_no_message_of_its_own(): void
    {
        $this->vip(true);
        $user = $this->user();
        $level = $this->level();

        $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, 7)], new RewardContext(key: 'ranking:vk-silent', origin: 'gift-ranking'));

        $this->assertSame(1, $this->levels($user));
        $this->assertSame(0, DB::table('official_messages')->where('user_id', $user->id)->count());
    }

    public function test_revoke_takes_back_only_what_that_origin_gave(): void
    {
        $this->vip(true);
        $user = $this->user();
        $level = $this->level();
        $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, 7)], new RewardContext(key: 'ranking:vk-rv1', origin: 'Milestone:5'));
        $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, 7)], new RewardContext(key: 'ranking:vk-rv2', origin: 'Role:3'));

        $outcome = $this->engine()->revoke('vip', $user, $level, new RewardContext(origin: 'Milestone:5'));

        $this->assertTrue($outcome->isRevoked());
        $this->assertSame(1, $outcome->rows());
        $this->assertSame(['Role:3'], UserVip::query()->where('user_id', $user->id)->pluck('receive_type')->all());
        $this->assertNotNull(DB::table('reward_grants')->where('user_id', $user->id)->where('origin', 'Milestone:5')->value('revoked_at'));
        $this->assertNull(DB::table('reward_grants')->where('user_id', $user->id)->where('origin', 'Role:3')->value('revoked_at'));
        $this->assertSame('nothing', $this->engine()->revoke('vip', $user, $level, new RewardContext(origin: 'Milestone:5'))->isRevoked() ? 'revoked' : 'nothing');
    }

    public function test_the_cost_in_coins_is_the_price_for_the_days_given(): void
    {
        $kind = new VipKind();
        $level = $this->level(100, 30);

        $this->assertSame(100, $kind->costCoins(new RewardSpec('vip', $level, RewardDuration::productDefault())));
        $this->assertSame(50, $kind->costCoins(new RewardSpec('vip', $level, RewardDuration::days(15))));
        $this->assertSame(0, $kind->costCoins(new RewardSpec('vip', 987654321, RewardDuration::days(15))));
        // not an exact division: rounded UP, never below what left (100 coins / 30 days x 7 days = 23.33 -> 24)
        $this->assertSame(24, $kind->costCoins(new RewardSpec('vip', $level, RewardDuration::days(7))));
        // 99 coins for 30 days, 1 day given: 3.3 -> 4 (a price is whole coins: o_vips.price is a bigint)
        $this->assertSame(4, $kind->costCoins(new RewardSpec('vip', $this->level(99, 30), RewardDuration::days(1))));
        $this->assertSame(0, $kind->costCoins(new RewardSpec('vip', $this->level(0, 30), RewardDuration::days(15))));

        $this->vip(true);
        $user = $this->user();
        $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, 15)], new RewardContext(key: 'ranking:vk-cost', origin: 'gift-ranking'));
        $this->assertSame(50, (int) DB::table('reward_grants')->where('user_id', $user->id)->value('cost_coins'));
    }

    public function test_the_kind_name_is_translated_in_all_sixteen_languages(): void
    {
        $files = glob(dirname(__DIR__, 3) . '/Resources/lang/*.json');
        $this->assertCount(16, $files);
        foreach ($files as $file) {
            $texts = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $this->assertNotSame('', trim((string) ($texts['vips'] ?? '')), basename($file) . ' has no name for the vip kind');
        }
    }

    public function test_a_write_that_fails_throws_through_the_engine_and_takes_the_ledger_row_with_it(): void
    {
        $this->vip(true);
        $user = $this->user();
        $level = $this->level();
        $armed = true;
        DB::listen(function ($query) use (&$armed) {
            if ($armed && stripos($query->sql, 'insert into `users_vips`') !== false) {
                throw new \RuntimeException('users_vips write failed (test)');
            }
        });

        $thrown = null;
        try {
            $this->engine()->give('ranking', $user, [new RewardItem('vip', $level, 7)], new RewardContext(key: 'ranking:vk-fail', origin: 'gift-ranking'));
        } catch (\RuntimeException $e) {
            $thrown = $e;
        } finally {
            $armed = false;
        }

        $this->assertNotNull($thrown, 'a database error is an exception, not a skip');
        $this->assertSame(0, $this->ledger($user), 'the name is not burned');
        $this->assertSame(0, $this->levels($user));
    }

    public function test_the_older_ports_delegate_to_the_one_kind(): void
    {
        $this->vip(true);
        $user = $this->user();
        $level = $this->level();

        $outcome = app(RewardGrant::class)->for('vip')->grant($user->id, new RewardSpec('vip', $level, RewardDuration::days(7)), new RewardContext(origin: 'level-reward'));
        $this->assertTrue($outcome->isGranted());
        $this->assertSame(1, $this->levels($user, $level));

        $viaPort = app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, \Modules\Vip\Entities\OVip::findOrFail($level), 7, null, 'level-reward', null, 0);
        $this->assertTrue($viaPort);
        $this->assertSame(2, $this->levels($user, $level));
        $this->assertSame(0, $this->ledger($user), 'the older ports never wrote the engine ledger');
    }

    public function test_the_older_granter_keeps_its_promise_to_answer_not_given_instead_of_throwing(): void
    {
        $this->vip(true);
        $user = $this->user();
        $level = $this->level();
        $armed = true;
        DB::listen(function ($query) use (&$armed) {
            if ($armed && stripos($query->sql, 'insert into `users_vips`') !== false) {
                throw new \RuntimeException('users_vips write failed (test)');
            }
        });
        Log::spy();

        $outcome = (new VipRewardGrant())->grant($user->id, new RewardSpec('vip', $level, RewardDuration::days(7)), new RewardContext(origin: 'level-reward'));
        $armed = false;

        $this->assertFalse($outcome->isGranted());
        $this->assertSame(0, $this->levels($user));
        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains((string) $m, 'VipRewardGrant: the vip reward was not given'))->once();
    }

    public function test_a_keyed_origin_still_hands_the_kind_its_message(): void
    {
        $this->vip(true);
        $user = $this->user();
        $level = $this->level();
        $origin = new KeyedOrigin(new RewardContext(origin: 'Role:9', message: 'vk-keyed-message'), 'ranking:vk-keyed');

        $this->assertTrue((new VipKind())->grant($user->id, new RewardSpec('vip', $level, RewardDuration::days(7)), $origin)->isGranted());
        $this->assertSame('vk-keyed-message', DB::table('official_messages')->where('user_id', $user->id)->value('title'));
    }
}
