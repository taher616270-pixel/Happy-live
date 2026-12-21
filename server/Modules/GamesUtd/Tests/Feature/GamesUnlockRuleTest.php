<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Services\GamesVisibility;
use Modules\GamesUtd\Support\SettingFields;
use Modules\GamesUtd\Support\UnlockConditions;
use Tests\TestCase;

/**
 * The games are hidden by default; the first time a user meets any condition registered in `games.unlock_conditions`
 * they open for him for good (f_games__unlocks) and stay open after the condition is gone; the admin's switch on the
 * user (can_play 2 / 3) wins over everything. The conditions here are fakes registered the way a feature does.
 */
class GamesUnlockRuleTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\GamesUtd\Tests\Support\PlantsGamesNotifications;

    /** @var array<int,int> user id => 1 while that fake user "has the thing" */
    private array $has = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->has = [];
        foreach (['games', 'games_utd'] as $slug) {
            DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'name_ar' => $slug, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (['games', 'games_utd', 't_off'] as $slug) {
            Cache::forget('app_feature_status_' . $slug);
        }
        FeatureSwitch::flush();
        Cache::forever('all_configs', []);
        PanelSlots::forget(UnlockConditions::PLACE, 't_member');
        PanelSlots::forget(UnlockConditions::PLACE, 't_off');
    }

    protected function tearDown(): void
    {
        PanelSlots::forget(UnlockConditions::PLACE, 't_member');
        PanelSlots::forget(UnlockConditions::PLACE, 't_off');
        PanelSlots::forget(SettingFields::PLACE, 't_field');
        Cache::forget('all_configs');
        foreach (['games', 'games_utd', 't_off'] as $slug) {
            Cache::forget('app_feature_status_' . $slug);
        }
        FeatureSwitch::flush();
        parent::tearDown();
    }

    private function register(): void
    {
        UnlockConditions::register('t_member', 'games', [
            'label' => 'Test membership',
            'hint' => 'Test hint',
            'check' => fn (int $userId, ?int $threshold): bool => isset($this->has[$userId]) && ($threshold === null || $this->has[$userId] >= $threshold),
        ]);
    }

    private function user(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['can_play' => 0]);
    }

    private function visible(User $u): bool
    {
        return app(GamesVisibility::class)->visible($u->fresh());
    }

    public function test_a_new_user_who_meets_nothing_does_not_see_the_games_and_nothing_is_written(): void
    {
        $this->register();
        $u = $this->user();

        $this->assertFalse($this->visible($u));
        $this->assertSame(0, DB::table('f_games__unlocks')->where('user_id', $u->id)->count());
    }

    public function test_with_no_condition_registered_the_games_stay_hidden(): void
    {
        // Installed features may have registered conditions of their own: only this test's conditions are kept.
        $this->assertArrayNotHasKey('t_member', UnlockConditions::all());
        $this->assertArrayNotHasKey('t_off', UnlockConditions::all());
        $this->assertFalse($this->visible($this->user()));
    }

    public function test_meeting_a_registered_condition_opens_the_games_and_records_which_one(): void
    {
        $this->register();
        $u = $this->user();
        $this->has[$u->id] = 1;

        $this->assertTrue($this->visible($u));
        $this->assertSame('t_member', DB::table('f_games__unlocks')->where('user_id', $u->id)->value('condition_key'));
    }

    public function test_the_games_stay_open_after_the_condition_is_gone(): void
    {
        $this->register();
        $u = $this->user();
        $this->has[$u->id] = 1;
        $this->assertTrue($this->visible($u));

        unset($this->has[$u->id]); // the VIP ended

        $this->assertTrue($this->visible($u), 'a user who unlocked the games keeps them');
        $this->assertSame(1, DB::table('f_games__unlocks')->where('user_id', $u->id)->count(), 'one row per user');
    }

    public function test_can_play_3_hides_even_an_unlocked_user_and_can_play_2_shows_without_any_condition(): void
    {
        $this->register();
        $hidden = $this->user();
        $this->has[$hidden->id] = 1;
        $this->assertTrue($this->visible($hidden));
        DB::table('users')->where('id', $hidden->id)->update(['can_play' => 3]);
        $this->assertFalse($this->visible($hidden), 'the admin hides them for good, whatever he unlocked before');

        $shown = $this->user(['can_play' => 2]);
        $this->assertTrue($this->visible($shown), 'the admin shows them to a user who meets nothing');
    }

    public function test_a_switched_off_condition_opens_nothing(): void
    {
        $this->register();
        Cache::forever('all_configs', [UnlockConditions::enabledKey('t_member') => '0']);
        $u = $this->user();
        $this->has[$u->id] = 1;

        $this->assertFalse($this->visible($u));
    }

    public function test_the_threshold_the_admin_sets_is_given_to_the_condition(): void
    {
        UnlockConditions::register('t_member', 'games', [
            'label' => 'Test membership',
            'check' => fn (int $userId, ?int $threshold): bool => ($this->has[$userId] ?? 0) >= $threshold,
            'threshold' => ['config' => 'games_t_min', 'default' => 5, 'label' => 'Minimum', 'min' => 0],
        ]);
        $low = $this->user();
        $this->has[$low->id] = 4;
        $this->assertFalse($this->visible($low), 'below the default 5');

        Cache::forever('all_configs', ['games_t_min' => '3']);
        $this->assertTrue($this->visible($low), 'the admin lowered it to 3');
    }

    public function test_the_condition_of_a_feature_that_is_off_is_not_listed_and_opens_nothing(): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 't_off'], ['name' => 'Off', 'name_ar' => 'Off', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_t_off');
        FeatureSwitch::flush();
        UnlockConditions::register('t_off', 't_off', ['label' => 'Off', 'check' => fn (int $u, ?int $t): bool => true]);
        $u = $this->user();

        $this->assertArrayNotHasKey('t_off', UnlockConditions::all());
        $this->assertFalse($this->visible($u));
    }

    public function test_the_backfill_opens_the_games_for_who_meets_a_condition_today_and_only_once(): void
    {
        $this->register();
        $meets = $this->user();
        $meetsNot = $this->user();
        $this->has[$meets->id] = 1;

        Artisan::call('games:unlock-backfill', ['--dry-run' => true]);
        $this->assertSame(0, DB::table('f_games__unlocks')->count(), 'a dry run writes nothing');

        Artisan::call('games:unlock-backfill');
        Artisan::call('games:unlock-backfill');

        $this->assertSame(1, DB::table('f_games__unlocks')->where('user_id', $meets->id)->count());
        $this->assertSame(0, DB::table('f_games__unlocks')->where('user_id', $meetsNot->id)->count());
    }

    public function test_the_games_read_no_table_of_another_feature(): void
    {
        $leaks = [];
        $root = base_path('Modules/GamesUtd');
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! preg_match('/\.(php)$/', $path) || str_contains($path, '/Tests/') || str_contains($path, '/Database/')) {
                continue;
            }
            $code = (string) file_get_contents($path);
            foreach (['users_vips', 'agencies', 'sender_level', 'total_charge_coins', 'sub_charger_coins', 'haveVip', 'agency_id', 'live_type'] as $needle) {
                if (str_contains($code, $needle)) {
                    $leaks[] = substr($path, strlen(str_replace('\\', '/', base_path()) . 1)) . " names {$needle}";
                }
            }
        }

        $this->assertSame([], $leaks, 'the games name what another feature keeps: ' . implode('; ', $leaks));
    }

    public function test_the_conditions_page_and_the_settings_page_are_two_screens_with_their_own_permission(): void
    {
        $m = json_decode((string) file_get_contents(base_path('Modules/GamesUtd/feature.json')), true)['slots'];
        // The games' entry of the Games section; UTD Games has a second entry of the same section for its provider
        // pages.
        $section = array_values(array_filter($m['panel_menu'], fn (array $s) => in_array('games-access-settings', array_column($s['children'] ?? [], 'uri'), true)));
        $this->assertCount(1, $section, 'one panel_menu entry holds the games pages');
        $leaves = [];
        foreach ($section[0]['children'] as $c) {
            $leaves[$c['uri']] = $c['permission'];
        }

        $this->assertSame('browse-games-access-settings', $leaves['games-access-settings']);
        $this->assertSame('browse-game-settings', $leaves['game-settings']);
        $this->assertSame('game-settings', array_key_last($leaves), 'the settings page ends the section');
        $declared = array_column($m['panel_permissions'], 'key');
        $this->assertContains('edit-games-access-settings', $declared);
        $this->assertContains('edit-game-settings', $declared);

        $a = new \Modules\GamesUtd\Http\Controllers\Web\GamesAccessSettingsController();
        $b = new \Modules\GamesUtd\Http\Controllers\Web\GamesSettingsController();
        $this->assertNotSame($a->permission_name, $b->permission_name);
    }

    public function test_both_pages_render_what_is_registered(): void
    {
        $this->register();
        PanelSlots::register(SettingFields::PLACE, 't_field', 'games', ['config' => 'games_t_field', 'default' => 7, 'min' => 1, 'label' => 'Test field', 'hint' => 'Test field hint']);

        $conditions = array_map(fn (array $c) => $c + ['enabled' => true, 'value' => UnlockConditions::thresholdOf($c)], UnlockConditions::all());
        $html = view('games::admin.games_access_settings', compact('conditions'))->render();
        $this->assertStringContainsString('name="enabled[t_member]"', $html);

        $fields = array_map(fn (array $f) => $f + ['value' => SettingFields::value($f)], SettingFields::all());
        $html = view('games::admin.games_settings', compact('fields'))->render();
        $this->assertStringContainsString('name="field[t_field]"', $html);
        $this->assertStringNotContainsString('type="number"', $html, 'a number input draws its value as dots on the panel: the field is a text input with a numeric keypad');
    }

    public function test_the_backfill_opens_every_user_who_meets_a_condition_whatever_the_chunk_size(): void
    {
        $mine = [];
        for ($i = 0; $i < 35; $i++) {
            $mine[] = $this->user()->id;
        }
        UnlockConditions::register('t_member', 'games', ['label' => 'Test membership', 'check' => fn (int $id, ?int $t): bool => in_array($id, $mine, true)]);

        Artisan::call('games:unlock-backfill', ['--chunk' => 10]);

        $this->assertSame(35, DB::table('f_games__unlocks')->whereIn('user_id', $mine)->count(), 'a chunked backfill skipped users who meet the condition (an offset chunk over rows it is writing)');
    }

    public function test_a_condition_that_throws_is_one_condition_that_does_not_open_and_the_rest_still_decide(): void
    {
        UnlockConditions::register('t_boom', 'games', ['label' => 'Boom', 'order' => 1, 'check' => function (int $id, ?int $t): bool {
            throw new \RuntimeException('a feature bug');
        }]);
        $this->register();
        $u = $this->user();
        $this->has[$u->id] = 1;

        $this->assertTrue($this->visible($u), 'the working condition still opens the games');
        $this->assertFalse($this->visible($this->user()), 'a user who meets nothing stays hidden, no exception reaches /my-data');
        PanelSlots::forget(UnlockConditions::PLACE, 't_boom');
    }

    public function test_force_hide_still_records_the_unlock_and_the_games_show_when_the_force_is_lifted(): void
    {
        $this->register();
        $u = $this->user(['can_play' => 3]);
        $this->has[$u->id] = 1;

        $this->assertFalse($this->visible($u));
        $this->assertSame(1, DB::table('f_games__unlocks')->where('user_id', $u->id)->count(), 'on purpose: the user did meet the condition, the admin only hides the games from him');

        DB::table('users')->where('id', $u->id)->update(['can_play' => 0]);
        unset($this->has[$u->id]);
        $this->assertTrue($this->visible($u), 'lifting the hide shows the games he had earned');
    }

    public function test_opening_the_card_of_another_user_never_writes_an_unlock(): void
    {
        $this->register();
        $u = $this->user();
        $this->has[$u->id] = 1;

        $this->assertTrue(app(GamesVisibility::class)->seen($u->fresh()), 'the card says the games are open for him');
        $this->assertSame(0, DB::table('f_games__unlocks')->where('user_id', $u->id)->count(), 'a read writes nothing');

        $this->assertTrue(app(GamesVisibility::class)->visible($u->fresh()), 'his own /my-data records it');
        $this->assertSame(1, DB::table('f_games__unlocks')->where('user_id', $u->id)->count());
    }

    public function test_he_is_told_once_when_the_games_open_for_him(): void
    {
        $this->plantGamesNotifications();
        $this->register();
        $told = fn (User $u): int => DB::table('official_messages')->where('user_id', $u->id)->where('notification_type', 'games_utd')->count();

        $u = $this->user();
        $this->visible($u);
        $this->assertSame(0, $told($u), 'nothing opened yet');
        $this->has[$u->id] = 1;
        $this->visible($u);
        $this->visible($u);
        $this->assertSame(1, $told($u));

        $hidden = $this->user(['can_play' => 3]);
        $this->has[$hidden->id] = 1;
        $this->visible($hidden);
        $this->assertSame(0, $told($hidden), 'the admin hides the games from him');

        $silent = $this->user();
        $this->has[$silent->id] = 1;
        app(GamesVisibility::class)->unlock($silent->id, 't_member');
        $this->visible($silent);
        $this->assertSame(0, $told($silent), 'the one-off backfill opens the games without a message');
    }

    public function test_opening_a_users_form_in_the_panel_does_not_open_the_games_for_him(): void
    {
        $this->register();
        $u = $this->user();
        $this->has[$u->id] = 1;
        $form = \Mockery::mock(\Encore\Admin\Form::class);
        $field = \Mockery::mock();
        $field->shouldReceive('value')->once()->andReturnUsing(function (\Closure $now) use ($field) {
            $this->assertSame('on', $now());

            return $field;
        });
        $field->shouldReceive('states')->andReturnSelf();
        $form->shouldReceive('isCreating')->andReturn(false);
        $form->shouldReceive('isEditing')->andReturn(true);
        $form->shouldReceive('model')->andReturn($u->fresh());
        $form->shouldReceive('switch')->andReturn($field);

        \Modules\GamesUtd\Admin\Support\CanPlayFormField::apply($form);

        $this->assertSame(0, DB::table('f_games__unlocks')->where('user_id', $u->id)->count());
    }
}
