<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Services\StreamSettings;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 2026-11-10: the engine tab of the room settings. The Webhook URL is the kit's copy field (a read-only value with a copy button) with a hint that
 * says where to paste it, and the Base URL box arrives filled with the address the server really uses (the saved one, else the default of
 * config voice_rooms.stream.base_url) that the admin can change. "UTD Stream" and "Webhook" are names, not translated.
 */
class RoomSettingsEngineTabTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function page(): string
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'engine_tab_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'engine tab',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->app['auth']->forgetGuards();

        return $this->actingAs(Admin::findOrFail($id), 'admin')->get('/admin/room-settings?firsttab=utd_stream')->assertOk()->getContent();
    }

    public function test_the_webhook_url_is_a_copy_field_with_its_hint(): void
    {
        $html = $this->page();

        $this->assertMatchesRegularExpression('~<div class="pnl-copyfield">\s*<input[^>]*id="stream_webhook"[^>]*value="[^"]*api/utd-stream-webhook"[^>]*readonly>\s*<button[^>]*data-copy-from~s', $html, 'the webhook is the kit copy field');
        $this->assertStringContainsString('Copy this URL and put it in the UTD Stream panel in the Webhook field', $html, 'the hint (the translation of the key; the key itself when no text is loaded)');
    }

    public function test_the_base_url_box_is_filled_with_the_default_and_a_saved_address_wins(): void
    {
        StreamSettings::set('base_url', '');
        $default = (string) config('voice_rooms.stream.base_url');
        $this->assertNotSame('', $default);

        $this->assertMatchesRegularExpression('~id="stream_base_url"[^>]*value="' . preg_quote(e($default), '~') . '"~', $this->page(), 'filled in for the admin');

        StreamSettings::set('base_url', 'https://engine.example.com/api/v1');

        $this->assertMatchesRegularExpression('~id="stream_base_url"[^>]*value="https://engine.example.com/api/v1"~', $this->page(), 'what the admin saved stays');
    }
}
