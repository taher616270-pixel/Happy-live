<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Tests\TestCase;

/** The games card of the Third Party settings is this feature's piece of the base screen (PanelSlots). */
final class GamesUtdPanelSlotsTest extends TestCase
{
    use \Illuminate\Foundation\Testing\DatabaseTransactions;

    public function test_the_add_on_registers_its_third_party_settings_card(): void
    {
        $this->assertSame('games_utd::admin.settings.game', PanelSlots::get('settings.third_party', 'games')['view']);
    }
}
