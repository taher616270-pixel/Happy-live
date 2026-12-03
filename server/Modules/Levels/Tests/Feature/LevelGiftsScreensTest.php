<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Levels\Admin\Controllers\ChangeLevelHistoryController;
use Modules\Levels\Services\LevelNotifier;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The level rewards screens (level-intervals, reward_level_interval/{interval}/{reward}), the history screen's title, the word of a reward in the
 * level-reward message, and the three level routes of the app when the levels switch is closed.
 */
final class LevelGiftsScreensTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const INTERVAL = 910001;
    private const DECOY_INTERVAL = 910002;
    /** the reward the url names */
    private const REWARD = 920002;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->updateOrInsert(['slug' => 'levels'], ['name' => 'levels', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_levels');
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_levels');
        parent::tearDown();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'lgs-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'lgs', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    /** an interval with two coin rewards, and a reward of ANOTHER interval whose id is the first interval's id (what a url that takes the interval's id for the reward's lands on) */
    private function plant(): void
    {
        DB::table('level_intervals')->insert([
            ['id' => self::INTERVAL, 'name' => 'lgs a', 'min' => 1, 'max' => 5, 'type' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['id' => self::DECOY_INTERVAL, 'name' => 'lgs b', 'min' => 6, 'max' => 9, 'type' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);
        foreach ([
            ['id' => 920001, 'level_interval_id' => self::INTERVAL, 'target' => '1110111'],
            ['id' => self::REWARD, 'level_interval_id' => self::INTERVAL, 'target' => '7771777'],
            ['id' => self::INTERVAL, 'level_interval_id' => self::DECOY_INTERVAL, 'target' => '5550555'],
        ] as $row) {
            DB::table('reward_level_intervals')->insert($row + ['type' => 'coins', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_the_page_of_a_reward_shows_that_reward(): void
    {
        $this->plant();
        $this->app['auth']->forgetGuards();

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/reward_level_interval/' . self::INTERVAL . '/' . self::REWARD)->assertOk()->getContent();

        $this->assertStringContainsString('7771777', $html, 'the reward in the url');
        $this->assertStringNotContainsString('5550555', $html, 'not the reward whose id is the interval id');
    }

    public function test_deleting_a_reward_deletes_that_reward_and_nothing_else(): void
    {
        $this->plant();
        $this->app['auth']->forgetGuards();

        $this->actingAs($this->admin(), 'admin')->delete('/admin/reward_level_interval/' . self::INTERVAL . '/' . self::REWARD)->assertOk();

        $this->assertDatabaseMissing('reward_level_intervals', ['id' => self::REWARD, 'level_interval_id' => self::INTERVAL]);
        $this->assertDatabaseHas('reward_level_intervals', ['id' => 920001]);
        $this->assertDatabaseHas('reward_level_intervals', ['id' => self::INTERVAL, 'level_interval_id' => self::DECOY_INTERVAL, 'target' => '5550555']);
    }

    public function test_the_coins_reward_is_on_offer_only_while_the_wallet_answers(): void
    {
        $this->plant();
        $url = '/admin/reward_level_interval/' . self::INTERVAL . '/create';
        $this->app['auth']->forgetGuards();
        $admin = $this->admin();

        FeatureCalls::flush();
        $without = $this->actingAs($admin, 'admin')->get($url)->assertOk()->getContent();
        FeatureCalls::register('wallet.credit_coins', 'levels', fn () => null);
        $with = $this->actingAs($admin, 'admin')->get($url)->assertOk()->getContent();

        $this->assertStringNotContainsString('value="coins"', $without);
        $this->assertStringContainsString('value="coins"', $with);
    }

    public function test_the_type_column_of_the_intervals_says_the_ladder_in_the_language_of_the_page_and_a_foreign_type_is_not_listed(): void
    {
        foreach ([1 => 'المستلم', 2 => 'المرسل', 3 => ''] as $type => $word) {
            DB::table('level_intervals')->insert(['id' => 930000 + $type, 'name' => 'lgs t' . $type, 'min' => $type * 10, 'max' => $type * 10 + 5, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->app['auth']->forgetGuards();

        $html = $this->actingAs($this->admin(), 'admin')->withHeaders(['X-Locale' => 'ar'])->get('/admin/level-intervals')->assertOk()->getContent();

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $cells = [];
        foreach ((new \DOMXPath($dom))->query('//tr[td]') as $tr) {
            $text = preg_replace('/\s+/u', ' ', $tr->textContent);
            if (preg_match('/lgs t(\d)/', (string) $text, $m)) {
                $cells[(int) $m[1]] = $text;
            }
        }
        $this->assertCount(2, $cells, 'a row of another ladder (type 3) is not on this screen');
        $this->assertArrayNotHasKey(3, $cells);
        foreach ([1 => 'المستلم', 2 => 'المرسل'] as $type => $word) {
            $this->assertStringContainsString($word, $cells[$type], "type $type");
            $this->assertDoesNotMatchRegularExpression('/\b(receiver|sender)\b/', $cells[$type], "type $type is not said in raw English");
        }
    }

    public function test_the_title_of_the_history_screen_is_a_text_of_the_page_not_a_class_name(): void
    {
        $this->app->setLocale('ar');
        $title = (new class extends ChangeLevelHistoryController {
            public function said(): string
            {
                return $this->title();
            }
        })->said();

        $this->assertSame('سجل مستويات المستخدم', $title);
    }

    public function test_the_kind_of_a_reward_is_said_in_the_users_language_and_an_unknown_one_as_it_is(): void
    {
        $this->assertSame('سلعة', LevelNotifier::rewardName('ware', 'ar'));
        $this->assertSame('ware', LevelNotifier::rewardName('ware', 'en'));
        $this->assertSame('a_kind_nobody_has_a_word_for', LevelNotifier::rewardName('a_kind_nobody_has_a_word_for', 'ar'));
    }

    public function test_the_three_level_routes_of_the_app_are_closed_with_the_levels_switch_and_open_with_it(): void
    {
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        foreach ([1, 2] as $type) {
            DB::table('level_tiers')->insert(['type' => $type, 'level' => 1, 'exp' => 100, 'img' => "{$type}-1.png"]);
        }
        \Modules\Levels\Entities\LevelTier::flushLevelCaches();
        Sanctum::actingAs(User::factory()->create());
        $uris = ['api/user-levels', 'api/users/level', 'api/levels/badges'];

        foreach ($uris as $uri) {
            $this->getJson($uri)->assertOk();
        }

        DB::table('app_features')->where('slug', 'levels')->update(['status' => 0]);
        Cache::forget('app_feature_status_levels');
        $this->assertFalse(\App\Services\AppFeatureService::isEnable('levels'));
        foreach ($uris as $uri) {
            $r = $this->getJson($uri);
            $this->assertSame(403, $r->getStatusCode(), $uri . ' ' . substr($r->getContent(), 0, 300));
        }

        DB::table('app_features')->where('slug', 'levels')->update(['status' => 1]);
        Cache::forget('app_feature_status_levels');
        foreach ($uris as $uri) {
            $this->getJson($uri)->assertOk();
        }
    }
}
