<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use Modules\VoiceRooms\Services\RoomModeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Each mic picture control shows ONE picture: the custom
 * upload, else the default itself with a "Default" badge - never a dash. The default of the global picture is the app's
 * own (public/images/mic-defaults); the default of a room mode is the current global picture.
 */
class RoomMicImageDisplayTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\VoiceRooms\Tests\Support\RegistersRoomModes;
    use ProvisionsAdminRbac;

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i767_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'test admin',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function global(string $name, ?string $value): void
    {
        $value === null
            ? DB::table('configs')->where('name', $name)->delete()
            : DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
    }

    private function mode(string $key, ?string $value): void
    {
        $value === null
            ? DB::table('settings')->where('key', $key)->delete()
            : DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        RoomModeService::forgetMeta();
    }

    private function page(string $tab): string
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->admin(), 'admin')->get('/admin/room-settings?firsttab=' . $tab)->assertOk()->getContent();
    }

    /** the <div class="pnl-imgslot"> blocks (the kit's image slot) of the page, one string each */
    private function cards(string $html): array
    {
        preg_match_all('~<div class="pnl-imgslot">.*?(?=<div class="pnl-imgslot">|</details>|</form>)~s', $html, $m);

        return $m[0];
    }

    private function cardFor(string $html, string $inputName): string
    {
        foreach ($this->cards($html) as $card) {
            if (str_contains($card, 'name="' . $inputName . '"')) {
                return $card;
            }
        }
        $this->fail("no mic card for {$inputName}");
    }

    public function test_the_global_picture_without_an_upload_shows_the_apps_default_with_a_badge_and_no_reset(): void
    {
        $this->global('open_mic_image', null);
        $card = $this->cardFor($this->page('microphone_settings'), 'open_mic_image');

        $this->assertStringContainsString('mic-defaults/seat.png', $card);
        $this->assertStringContainsString('pnl-imgslot__badge', $card);
        $this->assertStringNotContainsString('pnl-pi--none', $card, 'no dash');
        $this->assertStringNotContainsString('Use the default', $card);
    }

    public function test_the_global_picture_with_an_upload_shows_it_without_the_badge_and_with_reset(): void
    {
        $this->global('close_mic_image', 'images/i767_custom.png');
        $card = $this->cardFor($this->page('microphone_settings'), 'close_mic_image');

        $this->assertStringContainsString('i767_custom.png', $card);
        $this->assertStringNotContainsString('mic-defaults/lock_seat.png', $card, 'one picture only');
        $this->assertStringNotContainsString('pnl-imgslot__badge', $card);
        $this->assertStringContainsString('form="reset-close_mic_image"', $card);
    }

    public function test_after_the_reset_the_default_is_drawn_not_a_dash(): void
    {
        $this->global('open_mic_image', 'images/i767_gone.png');
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin(), 'admin')
            ->post('/admin/room-settings/reset-mic-image', ['field' => 'open_mic_image', '_token' => csrf_token()])
            ->assertStatus(302);

        $card = $this->cardFor($this->page('microphone_settings'), 'open_mic_image');

        $this->assertStringContainsString('mic-defaults/seat.png', $card);
        $this->assertStringNotContainsString('pnl-pi--none', $card);
    }

    public function test_a_mode_without_its_own_picture_shows_the_current_global_one_as_its_default(): void
    {
        $this->global('open_mic_image', 'images/i767_global.png');
        $this->mode(RoomModeService::micKey(2, 'open'), null);
        $card = $this->cardFor($this->page('room_modes'), 'mode_mic_open_2');

        $this->assertStringContainsString('i767_global.png', $card, 'the mode falls back to the global picture');
        $this->assertStringNotContainsString('mic-defaults/seat.png', $card, 'not to the app original');
        $this->assertStringContainsString('pnl-imgslot__badge', $card);
        $this->assertStringNotContainsString('reset-mode-mic-2-open', $card);
    }

    public function test_a_mode_with_neither_falls_back_to_the_app_original(): void
    {
        $this->global('close_mic_image', null);
        $this->mode(RoomModeService::micKey(2, 'close'), null);
        $card = $this->cardFor($this->page('room_modes'), 'mode_mic_close_2');

        $this->assertStringContainsString('mic-defaults/lock_seat.png', $card);
        $this->assertStringContainsString('pnl-imgslot__badge', $card);
    }

    public function test_a_mode_with_its_own_picture_shows_only_it_and_the_reset(): void
    {
        $this->global('open_mic_image', 'images/i767_global2.png');
        $this->mode(RoomModeService::micKey(2, 'open'), 'images/i767_own.png');
        $card = $this->cardFor($this->page('room_modes'), 'mode_mic_open_2');

        $this->assertStringContainsString('i767_own.png', $card);
        $this->assertStringNotContainsString('i767_global2.png', $card);
        $this->assertStringNotContainsString('pnl-imgslot__badge', $card);
        $this->assertStringContainsString('form="reset-mode-mic-2-open"', $card);
    }

    public function test_the_mode_pictures_sit_inside_the_collapsible_mode_card(): void
    {
        $html = $this->page('room_modes');

        $this->assertMatchesRegularExpression('~<details\s+class="pnl-fold"[^>]*>.*?name="mode_mic_open_2".*?</details>~s', $html);
    }
}
