<?php

namespace Modules\Live\Tests\Feature;

use Modules\Live\Events\LiveStreamWebhookReceived;
use App\Services\SettingsService;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Live\Services\LiveStreamEngine;
use Modules\Live\Services\LiveStreamSettings;
use Modules\VoiceRooms\Services\StreamSettings;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The broadcast keeps its own engine (UTD Stream) credentials, `live.utd_stream.*`, apart from the voice rooms'
 * (`voice_rooms.utd_stream.*`): its client, its webhook and its settings tab read and write only its own.
 */
class LiveStreamEngineStandsAloneTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
    }

    private function setSetting(string $key, string $value): void
    {
        (new SettingsService())->set($key, $value);
        Cache::flush();
    }

    private function webhook(array $payload, ?string $secret)
    {
        $body = json_encode($payload);
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($secret !== null) {
            $server['HTTP_X_UTD_STREAM_SIGNATURE'] = 'sha256=' . hash_hmac('sha256', $body, $secret);
        }

        return $this->call('POST', '/api/live-utd-stream-webhook', [], [], [], $server, $body);
    }

    public function test_the_client_reads_the_live_keys_and_not_the_rooms(): void
    {
        $this->setSetting('live.utd_stream.app_id', 'LIVE-APP');
        $this->setSetting('live.utd_stream.server_secret', 'LIVE-SECRET');
        $this->setSetting('voice_rooms.utd_stream.app_id', 'ROOMS-APP');
        $this->setSetting('voice_rooms.utd_stream.server_secret', 'ROOMS-SECRET');

        $data = app(LiveStreamEngine::class)->streamData();

        $this->assertSame('LIVE-APP', $data['app_id']);
        $this->assertSame('LIVE-SECRET', $data['server_secret']);
        $this->assertSame('ROOMS-APP', StreamSettings::get('app_id'), 'the rooms keep theirs');
    }

    public function test_an_unset_key_answers_null_and_a_set_one_answers_itself(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'utd_stream_app_id'], ['value' => 'OLD-APP']);
        Cache::flush();

        $this->assertNull(LiveStreamSettings::get('app_id'), 'the old configs row is no longer read');

        $this->setSetting('live.utd_stream.app_id', 'NEW-APP');
        $this->assertSame('NEW-APP', LiveStreamSettings::get('app_id'));
    }

    public function test_the_live_webhook_is_signed_with_the_live_secret_only(): void
    {
        Event::fake([LiveStreamWebhookReceived::class]);
        $this->setSetting('live.utd_stream.callback_secret', 'LIVE-CB');
        $this->setSetting('voice_rooms.utd_stream.callback_secret', 'ROOMS-CB');
        $payload = ['event' => 'track_published', 'track' => ['type' => 1]];

        $this->webhook($payload, null)->assertStatus(401);
        $this->webhook($payload, 'ROOMS-CB')->assertStatus(401);
        Event::assertNotDispatched(LiveStreamWebhookReceived::class);

        $this->webhook($payload, 'LIVE-CB')->assertOk();
        Event::assertDispatched(LiveStreamWebhookReceived::class, fn ($e) => $e->name === 'track_published');
    }

    public function test_an_event_of_the_rooms_is_answered_200_and_not_told_to_the_listeners(): void
    {
        Event::fake([LiveStreamWebhookReceived::class]);
        $this->setSetting('live.utd_stream.callback_secret', 'LIVE-CB');

        $this->webhook(['event' => 'participant_joined'], 'LIVE-CB')->assertOk();
        Event::assertNotDispatched(LiveStreamWebhookReceived::class);
    }

    public function test_the_settings_tab_saves_the_live_keys_and_a_blank_secret_keeps_the_stored_one(): void
    {
        DB::table('app_features')->where('slug', 'live')->update(['status' => 1]);
        Cache::flush();
        $this->loginAsAdministrator();
        $this->setSetting('live.utd_stream.server_secret', 'KEEP-ME');

        $this->post(admin_url('live-engine-settings'), [
            'base_url' => 'https://engine.example.com/api/v1', 'app_id' => 'APP-9', 'app_key' => 'KEY-9',
            'server_secret' => '', 'callback_secret' => 'CB-9',
        ])->assertRedirect();
        Cache::flush();

        $this->assertSame('APP-9', LiveStreamSettings::get('app_id'));
        $this->assertSame('KEY-9', LiveStreamSettings::get('app_key'));
        $this->assertSame('CB-9', LiveStreamSettings::get('callback_secret'));
        $this->assertSame('KEEP-ME', LiveStreamSettings::get('server_secret'), 'a blank secret keeps the stored one');
        $this->assertNull(SettingsService::getSettingValue('voice_rooms.utd_stream.app_id'), 'the rooms keys are not touched');
    }

    public function test_the_tab_never_prints_a_stored_secret(): void
    {
        $this->setSetting('live.utd_stream.server_secret', 'SENTINEL-LIVE-SECRET');
        $html = view('live::settings.utd_stream')->render();

        $this->assertStringNotContainsString('SENTINEL-LIVE-SECRET', $html);
        $this->assertStringContainsString(route('admin.live-engine-settings.save'), $html);
        $this->assertStringContainsString(url('/api/live-utd-stream-webhook'), $html);
    }

    public function test_a_blank_write_never_wipes_a_live_secret_and_the_config_is_the_lives_own(): void
    {
        $this->setSetting('live.utd_stream.callback_secret', 'KEEP-CB');
        (new SettingsService())->set('live.utd_stream.callback_secret', '');
        Cache::flush();

        $this->assertSame('KEEP-CB', LiveStreamSettings::get('callback_secret'));
        $this->assertTrue((new \App\Support\SecretSettingsRule(array_map([LiveStreamSettings::class, 'settingKey'], LiveStreamSettings::SECRETS)))->ownsKey('live.utd_stream.server_secret'));
        $this->assertFalse((new \App\Support\SecretSettingsRule(array_map([LiveStreamSettings::class, 'settingKey'], LiveStreamSettings::SECRETS)))->ownsKey('live.utd_stream.app_id'));
        $this->assertSame(10, (int) config('live.stream.timeout_seconds'));
        // the config is the live's own (`live.stream`), and its default is the engine's direct endpoint; a clone points elsewhere through the env
        // (UTD_STREAM_BASE_URL, which the test environment sets), so the default is read from the file, not from what this run's env made of it
        $this->assertNotSame('', (string) config('live.stream.base_url'));
        $this->assertStringContainsString('engine.udt-stream.com', (string) file_get_contents(module_path('Live', 'Config/stream.php')));
    }

    public function test_a_live_with_empty_keys_says_the_engine_is_not_configured_and_never_borrows_the_rooms(): void
    {
        \Illuminate\Support\Facades\Http::fake();
        \Illuminate\Support\Facades\Log::spy();
        // the rooms HAVE their keys; the broadcast has none
        $this->setSetting('voice_rooms.utd_stream.app_id', 'ROOMS-APP');
        $this->setSetting('voice_rooms.utd_stream.server_secret', 'ROOMS-SECRET');
        $this->setSetting('voice_rooms.utd_stream.callback_secret', 'ROOMS-CB');
        $engine = app(LiveStreamEngine::class);

        $this->assertFalse($engine->isConfigured());
        $this->assertNull($engine->getPkRoomBattle('room-1', $outcome));
        $this->assertSame('not_configured', $outcome['reason']);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains($m, 'not configured'))->atLeast()->once();

        $this->webhook(['event' => 'track_published'], 'ROOMS-CB')->assertStatus(503)->assertJson(['message' => 'Live engine is not configured']);
        $this->webhook(['event' => 'track_published'], null)->assertStatus(503);

        $this->setSetting('live.utd_stream.app_id', 'LIVE-APP');
        $this->assertFalse($engine->isConfigured(), 'the secret is still missing');
        $this->setSetting('live.utd_stream.server_secret', 'LIVE-SECRET');
        $this->assertTrue($engine->isConfigured());
    }

    private function loginAsAdministrator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-live-eng-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }
}
