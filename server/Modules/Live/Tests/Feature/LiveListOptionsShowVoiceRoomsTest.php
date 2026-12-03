<?php

namespace Modules\Live\Tests\Feature;

use App\Models\Admin;
use App\Models\AppFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Live\Services\LiveStreamSettings;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The broadcast page asks `GET live/streams/options` what to draw. `show_voice_rooms` is the panel's switch for listing the live voice rooms beside
 * the streams: off for every server until an admin turns it on, and off by itself while the voice rooms are closed.
 */
final class LiveListOptionsShowVoiceRoomsTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Live\Tests\Support\OpensTheLiveSwitch;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\GeneralBanMiddleware::class, \App\Http\Middleware\UpdateLastSeen::class]);
        $this->openTheLiveSwitch();
        $this->voiceRooms(true);
        DB::table('settings')->where('key', LiveStreamSettings::settingKey(LiveStreamSettings::SHOW_VOICE_ROOMS))->delete();
        Cache::flush();
    }

    private function voiceRooms(bool $open): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'voice_rooms'], ['status' => $open ? 1 : 0, 'name' => 'voice_rooms']);
        Cache::forget('app_feature_status_voice_rooms');
    }

    private function listOptions(): array
    {
        Sanctum::actingAs(User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]));

        return $this->getJson('/api/live/streams/options')->assertOk()->json('data');
    }

    public function test_it_is_off_until_an_admin_turns_it_on(): void
    {
        $this->assertSame(['show_voice_rooms' => false], $this->listOptions());
    }

    public function test_it_is_on_after_the_switch_is_turned_on(): void
    {
        LiveStreamSettings::setShowVoiceRooms(true);
        Cache::flush();

        $this->assertSame(['show_voice_rooms' => true], $this->listOptions());
    }

    public function test_it_stays_off_while_the_voice_rooms_are_closed(): void
    {
        LiveStreamSettings::setShowVoiceRooms(true);
        $this->voiceRooms(false);
        Cache::flush();

        $this->assertSame(['show_voice_rooms' => false], $this->listOptions());
    }

    private function superAdmin(): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'lv-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'lv', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('lv-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id');
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($adminId);
    }

    public function test_the_panel_form_saves_the_switch_and_the_page_shows_it(): void
    {
        $this->assertStringContainsString('name="show_voice_rooms"', view('live::settings.utd_stream')->render());

        $this->actingAs($this->superAdmin(), 'admin')->post(route('admin.live-engine-settings.save'), ['show_voice_rooms' => '1'])->assertRedirect();
        Cache::flush();
        $this->assertTrue(LiveStreamSettings::showVoiceRooms());
        $this->assertSame(['show_voice_rooms' => true], $this->listOptions());

        $this->actingAs($this->superAdmin(), 'admin')->post(route('admin.live-engine-settings.save'), ['show_voice_rooms' => '0'])->assertRedirect();
        Cache::flush();
        $this->assertFalse(LiveStreamSettings::showVoiceRooms());
    }
}
