<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use App\Models\User;
use App\Services\Rewards\RewardGrant;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\DailyPrize\Entities\DailyGift;
use Modules\DailyPrize\Http\Controllers\web\DailyPrizeController;
use Modules\DailyPrize\Services\PrizeGranter;
use Modules\DailyPrize\Transformers\DailyGiftResource;
use Modules\Tasks\Entities\TaskReward;
use Modules\Tasks\Http\Controllers\TaskRewardController;
use Tests\Support\FillsRows;
use Modules\DailyPrize\Tests\Support\RequiresFeatures;
use Tests\TestCase;

/**
 * Owner decision 2026-10-21: a feature is complete and separate. The daily prize and its daily tasks add-on name no other feature (no
 * VIP, store, badge or events class, no table of theirs): the VIP tier, the store item and the badge go through the reward port, the
 * pickers come from the picker registry, the coin report rows go to the base's UserCoinReportSources. Without those features the two
 * work as far as they can and leave no trace of them: no kind to pick, no button, nothing paid and nothing recorded as paid.
 */
final class DailyPrizeAndTasksStandAloneTest extends TestCase
{
    use DatabaseTransactions, FillsRows, RequiresFeatures;

    private RewardGrant $grants;

    /** @var array<string, array{label: string, selectable: class-string, field: string}> */
    private array $pickers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->grants = app(RewardGrant::class);
        $this->pickers = app(RewardPickers::class)->all();
        $this->switches(1);
    }

    protected function tearDown(): void
    {
        RewardPickers::flush();
        foreach ($this->pickers as $type => $p) {
            app(RewardPickers::class)->register($type, $p['label'], $p['selectable'], $p['field']);
        }
        parent::tearDown();
    }

    /** the base as a server without the VIP, store, badges and medals features has it: no granter, no picker, the medals and badges switched off */
    private function withoutTheFeaturesOfThePrizes(): void
    {
        $this->switches(0);
        $this->app->instance(RewardGrant::class, new RewardGrant());
        // an instance, so that the providers' callAfterResolving does not fill the registry again at the next app(RewardPickers::class)
        $this->app->instance(RewardPickers::class, new RewardPickers());
        RewardPickers::flush();
        $this->closeFeatures('achievement', 'badges', 'special_id', 'gifts');
    }

    /** the store and the VIP feature on or off, as the panel's switch has them */
    private function switches(int $on): void
    {
        DB::table('app_features')->whereIn('slug', ['mall', 'vip'])->update(['status' => $on]);
        foreach (['mall', 'vip'] as $slug) {
            \App\Services\AppFeatureService::forgetStatus($slug);
        }
    }

    private function aUser(): User
    {
        return User::findOrFail(DB::table('users')->insertGetId([
            'name' => 'sa-' . uniqid(), 'uid' => 'SA' . random_int(100000, 999999), 'coin_balance' => 1000, 'new_gift' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function aVip(): int
    {
        return $this->fillRow('o_vips', ['name' => 'Gold', 'level' => random_int(900000, 999999), 'expire' => 30]);
    }

    private function aWare(): int
    {
        return $this->fillRow('wares', ['name' => 'Golden Wing', 'enable' => 1, 'type' => 5, 'get_type' => 4, 'expire' => 30, 'num' => 1]);
    }

    /** @return list<string> every non-test php file of the two modules, with its source */
    private function sources(): array
    {
        $out = [];
        foreach (['DailyPrize', 'Tasks'] as $module) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path("Modules/{$module}"), \FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f->getExtension() === 'php' && ! str_contains($f->getPathname(), DIRECTORY_SEPARATOR . 'Tests' . DIRECTORY_SEPARATOR)) {
                    $out[$module . ':' . substr($f->getPathname(), strlen(base_path("Modules/{$module}")) + 1)] = (string) file_get_contents($f->getPathname());
                }
            }
        }

        return $out;
    }

    public function test_the_two_modules_name_no_class_table_or_screen_of_another_feature(): void
    {
        $forbidden = [
            '/Modules\\\\(?!DailyPrize\\\\|Tasks\\\\|Wallet\\\\|Rewards\\\\)[A-Za-z]+\\\\/' => 'a class of another module',
            '/App\\\\Models\\\\(Ware|Reward|Badge|OVip|Vip)\\b/' => "a model of another feature's table",
            '/App\\\\Selectables\\\\(Wares|OVips|CustomAchievements)\\b/' => "another feature's picker (use the picker registry)",
            '/UserCommon::(addVipToUser|addWareToUser)|Common::userBadge/' => 'a grant that is the reward port\'s to make',
            "/(DB::table|Schema::\w+)\(\s*['\"](wares|o_vips|users_vips|packs|badges|user_badges|cp_level_gifts|rewards|winner_rewards)['\"]|\b(from|join|into|update)\s+`?(wares|o_vips|users_vips|packs|badges|user_badges|cp_level_gifts|rewards|winner_rewards)\b/i" => "another feature's table",
        ];

        foreach ($this->sources() as $file => $source) {
            if (str_contains($file, 'Database/Migrations') || str_contains($file, 'Database\\Migrations')) {
                continue;
            }
            foreach ($forbidden as $pattern => $why) {
                $this->assertSame(0, preg_match($pattern, $source, $m), "{$file} names {$why}: " . ($m[0] ?? ''));
            }
        }
    }

    public function test_the_add_on_reaches_the_prize_only_through_its_port_and_the_prize_knows_no_add_on(): void
    {
        foreach ($this->sources() as $file => $source) {
            if (str_starts_with($file, 'DailyPrize:')) {
                $this->assertSame(0, preg_match('/Modules\\\\Tasks\\\\|daily_tasks|day-tasks/', $source), "{$file}: the parent must not know its add-on");
            }
            if (str_starts_with($file, 'Tasks:')) {
                preg_match_all('/Modules\\\\DailyPrize\\\\[A-Za-z\\\\]+/', $source, $m);
                foreach ($m[0] as $name) {
                    $this->assertContains($name, ['Modules\DailyPrize\Contracts\GrantsPrize', 'Modules\DailyPrize\Support\PrizeTypes'], $file);
                }
            }
        }
    }

    public function test_with_their_features_the_vip_the_ware_and_the_badge_prize_are_paid_through_the_reward_port(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        $user = $this->aUser();
        $vip = $this->aVip();
        $ware = $this->aWare();

        $granter = new PrizeGranter();
        $granter->grant('vip', $user, $vip, 30);
        $granter->grant('ware', $user, $ware, 30);

        $this->assertSame(1, DB::table('users_vips')->where(['user_id' => $user->id, 'vip_id' => $vip, 'receive_type' => 'daily-gift'])->count(), 'the VIP row, as the check-in always wrote it');
        $this->assertSame(1, DB::table('packs')->where(['user_id' => $user->id, 'target_id' => $ware, 'receive_type' => 'daily-gifts'])->count(), 'the store item row, as the check-in always wrote it');
    }

    public function test_without_their_features_a_vip_ware_or_badge_prize_is_refused_and_nothing_is_given(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        $user = $this->aUser();
        $vip = $this->aVip();
        $ware = $this->aWare();
        $this->withoutTheFeaturesOfThePrizes();

        foreach (['vip' => $vip, 'ware' => $ware, 'badge' => 1] as $kind => $target) {
            $refused = null;
            try {
                (new PrizeGranter())->grant($kind, $user, $target, 30);
            } catch (\RuntimeException $e) {
                $refused = $e; // (PHPUnit's own failure is a RuntimeException too: nothing is asserted inside the try)
            }
            $this->assertNotNull($refused, "the {$kind} prize was \"paid\" with no feature to pay it");
            $this->assertSame(\Modules\DailyPrize\Services\PrizeKindClosed::class, $refused::class);
            $this->assertStringContainsString('needs the feature that owns it', $refused->getMessage());
        }

        $this->assertSame(0, DB::table('users_vips')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('packs')->where('user_id', $user->id)->count());
        $this->assertSame(0, \Illuminate\Support\Facades\Schema::hasTable('user_badges') ? DB::table('user_badges')->where('user_id', $user->id)->count() : 0);

        (new PrizeGranter())->grant('coins', $user, 250, 0);
        $this->assertEquals(1250, DB::table('users')->where('id', $user->id)->value('coin_balance'), 'the coin prize needs nobody');
    }

    public function test_a_claim_of_a_vip_prize_without_the_vip_feature_counts_the_day_without_a_prize(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        $user = $this->aUser();
        $vip = $this->aVip();
        DB::table('daily_gifts')->insert(['type' => 1, 'order' => 1, 'gift_type' => 'vip', 'target' => (string) $vip, 'expire' => 7, 'created_at' => now(), 'updated_at' => now()]);
        $this->withoutTheFeaturesOfThePrizes();
        \App\Facades\RedisService::swap(new class {
            public function get($key)
            {
                return $key === 'daily-gift-count' ? 28 : null;
            }

            public function update($key, $value) {}

            public function __call($name, $arguments)
            {
                return null;
            }
        });

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/receive-daily-prize');

        $response->assertOk();
        $this->assertSame(__('dailyprize::api.day_counted_without_prize'), $response->json('message'), 'no prize was paid: the message does not say one was');
        $this->assertNotSame(__('dailyprize::api.prize_received'), $response->json('message'));
        $this->assertSame(0, DB::table('daily_user_gifts')->where('user_id', $user->id)->count(), 'nothing is recorded as received');
        $this->assertSame(1, (int) DB::table('daily_gift_counts')->where('user_id', $user->id)->value('day_count'), 'the day is counted');
    }

    public function test_the_panel_offers_a_kind_only_where_its_feature_is_on(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        // a server where the special-ID feature is on too: its number is a prize kind of its own, offered while its switch is on
        DB::table('app_features')->updateOrInsert(['slug' => 'special_id'], ['name' => 'special_id', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        \App\Services\AppFeatureService::forgetStatus('special_id');
        $this->assertSame(['ware', 'vip', 'coins'], array_slice(array_keys(\Modules\DailyPrize\Support\PrizeTypes::offered()), 0, 3), 'with the features: their kinds, in the order the form has always had');
        if (\Nwidart\Modules\Facades\Module::has('SpecialId') && \Nwidart\Modules\Facades\Module::isEnabled('SpecialId')) {
            $this->assertContains('special_id', array_keys(\Modules\DailyPrize\Support\PrizeTypes::offered()), 'the special-ID feature is on: its number is a kind the form offers (a prize kind of its own, not an intruder)');
        }

        $this->withoutTheFeaturesOfThePrizes();

        $this->assertSame(['coins'], array_keys(\Modules\DailyPrize\Support\PrizeTypes::offered()), 'without them: coins, nothing that nobody could pay');
    }

    public function test_the_app_payload_and_the_panel_label_of_a_vip_or_ware_gift_come_through_the_port(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        $vip = $this->aVip();
        $ware = $this->aWare();
        $vipGift = (new DailyGift())->forceFill(['gift_type' => 'vip', 'target' => (string) $vip, 'expire' => 7]);
        $wareGift = (new DailyGift())->forceFill(['gift_type' => 'ware', 'target' => (string) $ware, 'expire' => 5]);
        $coinGift = (new DailyGift())->forceFill(['gift_type' => 'coins', 'target' => '500']);

        $this->assertSame('Gold', $vipGift->prizeLabel()['name']);
        $this->assertSame('Golden Wing', $wareGift->prizeLabel()['name']);
        $this->assertNull($coinGift->prizeLabel(), 'a coin gift has no thing to name');
        $this->assertSame('Gold for 7 days', (new DailyGiftResource($vipGift))->toArray(request())['name']);

        $this->withoutTheFeaturesOfThePrizes();

        $this->assertNull($vipGift->prizeLabel(), 'without the VIP feature the tier has no name to give');
        $this->assertSame('', (new DailyGiftResource($vipGift))->toArray(request())['name'], 'and the week still answers, naming no feature');
        $this->assertSame('', (new DailyGiftResource($wareGift))->toArray(request())['name']);

        $reward = (new TaskReward())->forceFill(['type' => 'ware', 'target' => (string) $ware]);
        $this->assertNull($reward->prizeLabel());
    }

    public function test_a_task_reward_names_its_ware_and_vip_through_the_port(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        $vip = $this->aVip();
        $ware = $this->aWare();

        $this->assertSame('Gold', (new TaskReward())->forceFill(['type' => 'vip', 'target' => (string) $vip])->prizeLabel()['name']);
        $this->assertSame('Golden Wing', (new TaskReward())->forceFill(['type' => 'ware', 'target' => (string) $ware])->prizeLabel()['name']);
        $this->assertNull((new TaskReward())->forceFill(['type' => 'coins', 'target' => '10'])->prizeLabel());
    }
}
