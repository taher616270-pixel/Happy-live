<?php

namespace Modules\VoiceRooms\Tests\Feature\Charisma;

use App\Features\PanelMenuGate;
use App\Services\AppFeatureService;
use App\Support\FeatureSwitch;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Charisma\CharismaRegistrar;
use Tests\TestCase;

/**
 * The charisma is a part of the rooms, so an install of the old add-on beside them is refused. Its migrations ran before the refusal, and they record
 * the levels page and its permissions as the add-on's: the panel hides the page of a feature that is not on. The rooms' hourly schedule takes the
 * records back, so the page is in the menu again by itself. A server where the old add-on is on is left as it is.
 */
class ARefusedInstallOfTheOldCharismaHidesNothingTest extends TestCase
{
    use DatabaseTransactions;

    private const PERMISSIONS = ['browse-charisma-levels', 'create-charisma-levels', 'edit-charisma-levels', 'delete-charisma-levels', 'show-charisma-levels'];

    private string $statuses;

    private int $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->statuses = tempnam(sys_get_temp_dir(), 'rooms-refused-');
        file_put_contents($this->statuses, json_encode(['VoiceRooms' => true]));
        DB::table('app_features')->updateOrInsert(['slug' => 'voice_rooms'], ['name' => 'voice_rooms', 'status' => 1, 'updated_at' => now()]);
        AppFeatureService::forgetStatus('voice_rooms');
        FeatureSwitch::flush();

        DB::table('admin_menu')->where('uri', 'charisma-levels')->delete();
        $this->page = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 990, 'title' => 'Charisma Level', 'icon' => 'fa-circle', 'uri' => 'charisma-levels', 'created_at' => now(), 'updated_at' => now()]);
        // what the migrations of the refused add-on leave: the page and its five permissions, recorded as the add-on's
        DB::table('feature_panel_rows')->whereIn('ref_key', ['charisma-levels', ...self::PERMISSIONS])->delete();
        DB::table('feature_panel_rows')->insert(['feature_slug' => 'charizma', 'kind' => 'menu', 'ref_key' => 'charisma-levels', 'ref_id' => $this->page, 'created_at' => now()]);
        foreach (self::PERMISSIONS as $i => $slug) {
            DB::table('feature_panel_rows')->insert(['feature_slug' => 'charizma', 'kind' => 'permission', 'ref_key' => $slug, 'ref_id' => $i + 1, 'created_at' => now()]);
        }
    }

    protected function tearDown(): void
    {
        CharismaRegistrar::$oldModuleProbe = null;
        @unlink($this->statuses);
        parent::tearDown();
    }

    private function hidden(): bool
    {
        return array_key_exists($this->page, (new PanelMenuGate(base_path('Modules'), $this->statuses))->hiddenIds());
    }

    /** runs the rooms' hourly check as the scheduler does */
    private function theHourPasses(): void
    {
        $events = array_values(array_filter(app(Schedule::class)->events(), fn ($e): bool => $e->description === 'rooms-charisma-panel-records'));
        $this->assertCount(1, $events, 'the rooms check the records of the levels page once an hour');
        $this->assertSame('0 * * * *', $events[0]->expression);
        $events[0]->run($this->app);
    }

    private function records(string $slug): int
    {
        return DB::table('feature_panel_rows')->where('feature_slug', $slug)->whereIn('ref_key', ['charisma-levels', ...self::PERMISSIONS])->count();
    }

    public function test_the_levels_page_comes_back_to_the_menu_by_itself(): void
    {
        CharismaRegistrar::$oldModuleProbe = fn (): bool => false;
        $this->assertTrue($this->hidden(), 'the refused install hid the page');

        $this->theHourPasses();

        $this->assertFalse($this->hidden(), 'the levels page is in the menu again');
        $this->assertSame([0, 6], [$this->records('charizma'), $this->records('voice_rooms')], 'the six records are the rooms\' now');
        $this->assertSame(1, DB::table('admin_menu')->where('id', $this->page)->count(), 'records only: the menu row is the same one');

        $this->theHourPasses();
        $this->assertSame([0, 6], [$this->records('charizma'), $this->records('voice_rooms')], 'a second run changes nothing');
    }

    public function test_the_records_of_an_old_add_on_that_is_on_are_left_alone(): void
    {
        CharismaRegistrar::$oldModuleProbe = fn (): bool => true;

        $this->theHourPasses();

        $this->assertSame([6, 0], [$this->records('charizma'), $this->records('voice_rooms')]);
    }
}
