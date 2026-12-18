<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\SettingsService;
use App\Support\HomeScreens;
use App\Support\VersionPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The screen the app opens on: the features register their home page (HomeScreens), the admin chooses among them, and the answer the app reads
 * (app-check `home_screen`) says where it came from, so a phone never takes a guess for a choice.
 */
class HomeScreenTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    private bool $liveOpen = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        HomeScreens::flush();
        $this->liveOpen = true;
        DB::table('settings')->whereIn('key', ['home_screen', 'default_screen'])->delete();
        Cache::forget('home_screen');
        Cache::forget('default_screen');
    }

    protected function tearDown(): void
    {
        HomeScreens::flush();
        parent::tearDown();
    }

    private function all(): void
    {
        HomeScreens::register('room', 'voice_rooms', ['label' => 'Party', 'order' => 10, 'enabled' => fn (): bool => true]);
        HomeScreens::register('live', 'live', ['label' => 'Live', 'order' => 20, 'enabled' => fn (): bool => $this->liveOpen]);
        HomeScreens::register('moment', 'moments', ['label' => 'Moments', 'order' => 30, 'enabled' => fn (): bool => true]);
        HomeScreens::register('reels', 'reel', ['label' => 'Reels', 'order' => 40, 'enabled' => fn (): bool => true]);
    }

    private function set(string $key, string $value): void
    {
        (new SettingsService())->set($key, $value);
    }

    private function administrator(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-home-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    // ---------------------------------------------------------------- the registry

    public function test_only_the_four_screens_of_their_own_features_register_and_a_wrong_one_is_logged_not_thrown(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        foreach ([['chat', 'chat'], ['room', 'live'], ['live', 'voice_rooms']] as [$id, $owner]) {
            HomeScreens::register($id, $owner, ['label' => 'x', 'order' => 1, 'enabled' => fn (): bool => true]);

            $this->assertSame([], HomeScreens::available(), "{$id} by {$owner} was accepted");
        }
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->times(3);
    }

    public function test_an_enabled_closure_that_throws_is_a_closed_screen_and_app_check_still_answers(): void
    {
        $this->all();
        HomeScreens::register('live', 'live', ['label' => 'Live', 'order' => 20, 'enabled' => function (): bool {
            throw new \RuntimeException('the switch cannot be read');
        }]);

        $part = VersionPayload::all()['home_screen'] ?? null;

        $this->assertSame(['room', 'moment', 'reels'], $part['available'] ?? null);
        $this->assertSame('room', $part['id'] ?? null);
    }

    public function test_the_screens_are_listed_by_order_and_a_closed_feature_is_not_offered(): void
    {
        $this->all();
        $this->liveOpen = false;

        $this->assertSame(['room' => 'Party', 'moment' => 'Moments', 'reels' => 'Reels'], HomeScreens::available());
    }

    // ---------------------------------------------------------------- the answer

    public function test_the_admins_choice_is_stored_and_a_closed_choice_falls_to_the_first(): void
    {
        $this->all();
        $this->set('home_screen', 'live');

        $this->assertSame(['id' => 'live', 'source' => 'stored', 'available' => ['room', 'live', 'moment', 'reels']], HomeScreens::resolve());

        $this->liveOpen = false;
        $closed = HomeScreens::resolve();

        $this->assertSame('room', $closed['id']);
        $this->assertSame('first', $closed['source']);
    }

    public function test_the_older_setting_answers_as_legacy_only_for_one_of_the_four(): void
    {
        $this->all();
        foreach (['audio_room' => 'room', 'live' => 'live', 'moments' => 'moment', 'reel' => 'reels'] as $older => $id) {
            $this->set('default_screen', $older);
            $this->assertSame(['id' => $id, 'source' => 'legacy'], array_intersect_key(HomeScreens::resolve(), ['id' => 1, 'source' => 1]), $older);
        }
    }

    public function test_a_game_or_chat_or_unknown_older_value_is_first_never_legacy_so_the_phone_reads_its_own_key(): void
    {
        $this->all();
        foreach (['game', 'chat', 'nonsense'] as $older) {
            $this->set('default_screen', $older);

            $this->assertSame(['id' => 'room', 'source' => 'first'], array_intersect_key(HomeScreens::resolve(), ['id' => 1, 'source' => 1]), $older);
        }
    }

    public function test_nothing_stored_is_the_first_open_feature_and_a_server_without_rooms_opens_on_live(): void
    {
        HomeScreens::register('live', 'live', ['label' => 'Live', 'order' => 20, 'enabled' => fn (): bool => true]);
        HomeScreens::register('reels', 'reel', ['label' => 'Reels', 'order' => 40, 'enabled' => fn (): bool => true]);

        $this->assertSame(['id' => 'live', 'source' => 'first', 'available' => ['live', 'reels']], HomeScreens::resolve());
    }

    public function test_no_registered_screen_is_none_with_no_id(): void
    {
        $this->assertSame(['id' => null, 'source' => 'none', 'available' => []], HomeScreens::resolve());
    }

    public function test_the_older_app_check_key_is_computed_from_the_answer(): void
    {
        $this->all();
        $this->assertSame('audio_room', HomeScreens::legacyValue(), 'first = room');

        $this->set('home_screen', 'moment');
        $this->assertSame('moments', HomeScreens::legacyValue());

        HomeScreens::flush();
        $this->assertSame('audio_room', HomeScreens::legacyValue(), 'no screen: what the key answered before');
    }

    public function test_app_check_carries_the_answer_under_the_bases_own_key(): void
    {
        $this->all();
        $this->set('home_screen', 'reels');

        $part = VersionPayload::all()['home_screen'] ?? null;

        $this->assertSame('reels', $part['id'] ?? null);
        $this->assertSame('stored', $part['source'] ?? null);
        $this->assertSame('base', VersionPayload::registered()['home_screen'] ?? null);
    }

    public function test_answering_costs_no_query_of_its_own(): void
    {
        $this->all();
        $this->set('home_screen', 'live');
        HomeScreens::resolve();

        DB::enableQueryLog();
        DB::flushQueryLog();
        HomeScreens::resolve();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([], $queries, 'app-check is the hottest endpoint: the settings come from the cache');
    }

    // ---------------------------------------------------------------- the panel page

    public function test_the_page_offers_the_registered_screens_only_and_no_home_section(): void
    {
        $this->all();
        $this->liveOpen = false;
        $admin = $this->administrator();

        $html = $this->actingAs($admin, 'admin')->get('/admin/default-app-screen-settings')->assertOk()->getContent();

        $this->assertStringContainsString('value="room"', $html);
        $this->assertStringContainsString('value="reels"', $html);
        $this->assertStringNotContainsString('value="live"', $html, 'closed');
        $this->assertStringNotContainsString('value="chat"', $html);
        $this->assertStringNotContainsString('home_section', $html);
    }

    public function test_saving_writes_home_screen_and_refuses_what_is_not_offered(): void
    {
        $this->all();
        $admin = $this->administrator();

        $this->actingAs($admin, 'admin')->post('/admin/default-app-screen', ['screen' => 'moment'])->assertRedirect();
        $this->assertSame('moment', DB::table('settings')->where('key', 'home_screen')->value('value'));

        foreach (['chat', 'home', '', 'audio_room'] as $bad) {
            $this->actingAs($admin, 'admin')->post('/admin/default-app-screen', ['screen' => $bad])->assertStatus(400);
        }
        $this->assertSame('moment', DB::table('settings')->where('key', 'home_screen')->value('value'), 'a refused value changes nothing');
        $this->assertNull(DB::table('settings')->where('key', 'default_screen')->value('value'), 'the older setting is never written');
    }

    // ---------------------------------------------------------------- the migration

    private function migrate(): void
    {
        (require base_path('database/migrations/2026_12_03_100000_copy_the_default_screen_to_home_screen.php'))->up();
    }

    private function homeScreenRow(): ?string
    {
        return DB::table('settings')->where('key', 'home_screen')->value('value');
    }

    public function test_the_migration_copies_one_of_the_four_and_a_second_run_changes_nothing(): void
    {
        foreach (['audio_room' => 'room', 'live' => 'live', 'moments' => 'moment', 'reel' => 'reels'] as $older => $id) {
            DB::table('settings')->whereIn('key', ['home_screen', 'default_screen'])->delete();
            DB::table('settings')->insert(['key' => 'default_screen', 'value' => $older, 'created_at' => now(), 'updated_at' => now()]);

            $this->migrate();
            $this->migrate();

            $this->assertSame($id, $this->homeScreenRow(), $older);
            $this->assertSame(1, DB::table('settings')->where('key', 'home_screen')->count());
            $this->assertSame($older, DB::table('settings')->where('key', 'default_screen')->value('value'), 'the older row stays');
        }
    }

    public function test_the_migration_leaves_a_game_a_chat_an_unknown_and_a_missing_value_alone(): void
    {
        foreach (['game', 'chat', 'nonsense', null] as $older) {
            DB::table('settings')->whereIn('key', ['home_screen', 'default_screen'])->delete();
            if ($older !== null) {
                DB::table('settings')->insert(['key' => 'default_screen', 'value' => $older, 'created_at' => now(), 'updated_at' => now()]);
            }

            $this->migrate();

            $this->assertNull($this->homeScreenRow(), (string) $older);
        }
    }

    public function test_the_migration_forgets_a_remembered_absence_of_the_new_row(): void
    {
        DB::table('settings')->whereIn('key', ['home_screen', 'default_screen'])->delete();
        DB::table('settings')->insert(['key' => 'default_screen', 'value' => 'reel', 'created_at' => now(), 'updated_at' => now()]);
        Cache::put('home_screen:absent', true, 600);

        $this->migrate();

        $this->assertFalse(Cache::has('home_screen:absent'));
    }

    public function test_the_migration_never_overwrites_a_choice_already_made(): void
    {
        DB::table('settings')->whereIn('key', ['home_screen', 'default_screen'])->delete();
        DB::table('settings')->insert([
            ['key' => 'default_screen', 'value' => 'live', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'home_screen', 'value' => 'reels', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->migrate();

        $this->assertSame('reels', $this->homeScreenRow());
    }
}
