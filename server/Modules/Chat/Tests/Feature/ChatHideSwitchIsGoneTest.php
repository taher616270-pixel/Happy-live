<?php

namespace Modules\Chat\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Admin\Support\UserFormFields;
use App\Models\User;
use App\Services\SettingsService;
use App\Support\UserPayload;
use App\Support\VersionPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The owner's decision: there is no "hide chat" switch in the panel. Nothing in the app read it, so it never hid anything; the user forms,
 * the user payloads and the version answer carry no trace of it, and neither does the "Enable Chat" switch of the old Custom Settings screen.
 */
final class ChatHideSwitchIsGoneTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_user_forms_of_the_panel_hold_no_hide_chat_field(): void
    {
        $this->assertArrayNotHasKey('hide_chat', PanelSlots::all(UserFormFields::PLACE));
    }

    public function test_the_custom_settings_slot_holds_no_chat_field(): void
    {
        $this->assertArrayNotHasKey('chat_status', PanelSlots::all('custom_settings.field'));
    }

    public function test_the_default_screen_option_of_the_chat_is_offered_whatever_a_leftover_chat_status_row_says(): void
    {
        (new SettingsService())->set('chat_status', 'off');

        $this->assertTrue((PanelSlots::get('default_screen.option', 'chat')['enabled'])());
    }

    public function test_the_user_payloads_and_the_version_answer_carry_nothing_of_it(): void
    {
        $user = User::factory()->create();

        $this->assertArrayNotHasKey('hide_chat', UserPayload::extras(null, 'show_user', $user));
        $appSetting = UserPayload::extras(null, 'app_setting', $user);
        $this->assertArrayNotHasKey('show_chat', $appSetting);
        $this->assertArrayNotHasKey('group_ban', $appSetting);
        $this->assertFalse(VersionPayload::has('enable_chat'));
    }
}
