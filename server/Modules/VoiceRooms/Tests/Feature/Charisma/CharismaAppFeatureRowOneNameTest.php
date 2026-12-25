<?php

namespace Modules\VoiceRooms\Tests\Feature\Charisma;

use App\Admin\Support\PanelSlots;
use Database\Seeders\AppFeatureSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The app_feature.row slot of the feature carries ONE name, the fixed English feature name (never translated, no name_ar); the card is written with that name. */
class CharismaAppFeatureRowOneNameTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_slot_has_a_fixed_english_name_and_no_name_ar(): void
    {
        $row = PanelSlots::all('app_feature.row')['charizma'] ?? null;
        $this->assertNotNull($row);
        $this->assertArrayNotHasKey('name_ar', $row);
        $this->assertSame('Charisma', $row['name']);
        $this->assertFalse(\App\Support\I18n\OneTranslatedName::isKey($row['name']));
    }

    public function test_the_card_is_written_with_the_english_name(): void
    {
        DB::table('app_features')->where('slug', 'charizma')->delete();

        (new AppFeatureSeeder())->run();

        $row = DB::table('app_features')->where('slug', 'charizma')->first();
        $this->assertNotNull($row);
        $this->assertSame('Charisma', $row->name);
        $this->assertSame($row->name, $row->name_ar);
    }
}
