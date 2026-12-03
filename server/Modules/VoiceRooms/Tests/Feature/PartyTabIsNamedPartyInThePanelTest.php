<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Tests\TestCase;

/**
 * The rooms' tab of the bottom bar is called «حفلة» / Party on the App Appearance page (was «الرئيسية / Home»). Only the shown name moves: the
 * slot key (audio_room) and the nav tab (1) that the stored icons hang on stay.
 */
final class PartyTabIsNamedPartyInThePanelTest extends TestCase
{
    private function option(): array
    {
        $option = PanelSlots::get('default_screen.option', 'audio_room');
        $this->assertNotNull($option, 'the rooms register their first-screen option');

        return $option;
    }

    public function test_the_tab_is_named_party_in_arabic_and_english(): void
    {
        $label = $this->option()['nav_label'];

        app()->setLocale('ar');
        $this->assertSame('حفلة', __($label));
        app()->setLocale('en');
        $this->assertSame('Party', __($label));
    }

    public function test_the_admin_setting_does_not_move(): void
    {
        $option = $this->option();

        $this->assertSame(1, $option['nav_tab']);
        $this->assertTrue($option['home']);
    }
}
