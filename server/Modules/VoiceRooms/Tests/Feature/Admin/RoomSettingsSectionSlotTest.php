<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Modules\VoiceRooms\Admin\Controllers\RoomSettingsController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * `room_settings.section`: an add-on puts its own section (a tab with its own form) on the rooms' settings page without the page naming it. The page draws the
 * tab and the view the add-on names, in order; an id the page already uses, a bad id and a section that says it is not visible are left out.
 */
class RoomSettingsSectionSlotTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private string $dir;

    /** @var array<string, array{owner: ?string, data: array}> the sections other features registered, put aside so the page holds only what this test registers */
    private array $aside = [];

    private const KEYS = ['zz_first', 'zz_second', 'zz_hidden', 'utd_stream', 'Bad Id'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (PanelSlots::all('room_settings.section') as $key => $data) {
            $this->aside[(string) $key] = ['owner' => PanelSlots::ownerOf('room_settings.section', (string) $key), 'data' => $data];
            PanelSlots::forget('room_settings.section', (string) $key);
        }
        $this->dir = storage_path('framework/testing/room-settings-sections-' . uniqid());
        File::ensureDirectoryExists($this->dir);
        File::put($this->dir . '/first.blade.php', '<p id="zz-first-body">first body {{ $note }} {{ is_array($settings) ? \'sees-settings\' : \'no-settings\' }}</p>');
        File::put($this->dir . '/second.blade.php', '<p id="zz-second-body">second body</p>');
        View::addNamespace('zz_sections', $this->dir);
    }

    protected function tearDown(): void
    {
        foreach (self::KEYS as $key) {
            PanelSlots::forget('room_settings.section', $key);
        }
        File::deleteDirectory($this->dir);
        foreach ($this->aside as $key => $section) {
            PanelSlots::register('room_settings.section', $key, (string) $section['owner'], $section['data']);
        }
        parent::tearDown();
    }

    private function page(string $tab = ''): string
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'sections_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'sections',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->app['auth']->forgetGuards();

        return $this->actingAs(Admin::findOrFail($id), 'admin')->get('/admin/room-settings' . ($tab === '' ? '' : '?firsttab=' . $tab))->assertOk()->getContent();
    }

    private function register(): void
    {
        PanelSlots::register('room_settings.section', 'zz_second', 'voice_rooms', ['label' => 'ZZ Second tab', 'view' => 'zz_sections::second', 'order' => 20]);
        PanelSlots::register('room_settings.section', 'zz_first', 'voice_rooms', ['label' => 'ZZ First tab', 'view' => 'zz_sections::first', 'view_data' => ['note' => 'from-the-add-on'], 'order' => 10]);
    }

    public function test_a_registered_section_is_a_tab_and_its_view_is_the_panel(): void
    {
        $this->register();

        $html = $this->page('zz_first');

        $this->assertStringContainsString('ZZ First tab', $html, 'the tab');
        $this->assertStringContainsString('ZZ Second tab', $html);
        $this->assertStringContainsString('first body from-the-add-on sees-settings', $html, 'its view, with its own data and the page settings');
        $this->assertMatchesRegularExpression('~<div id="zz_first" role="tabpanel"\s*>~', $html, 'the chosen tab is open');
        $this->assertMatchesRegularExpression('~<div id="zz_second" role="tabpanel"\s+hidden\s*>~', $html, 'the other one is closed');
    }

    public function test_the_sections_come_in_their_order(): void
    {
        $this->register();

        $sections = RoomSettingsController::sections();

        $this->assertSame(['zz_first', 'zz_second'], array_slice(array_keys($sections), 0, 2), 'order 10 before 20, whatever the registration order');
    }

    public function test_an_id_the_page_uses_a_bad_id_and_an_invisible_section_are_left_out(): void
    {
        PanelSlots::register('room_settings.section', 'utd_stream', 'voice_rooms', ['label' => 'Takes a tab of the page', 'view' => 'zz_sections::second']);
        PanelSlots::register('room_settings.section', 'Bad Id', 'voice_rooms', ['label' => 'Bad id', 'view' => 'zz_sections::second']);
        PanelSlots::register('room_settings.section', 'zz_hidden', 'voice_rooms', ['label' => 'Hidden one', 'view' => 'zz_sections::second', 'visible' => fn () => false]);

        $this->assertSame([], array_intersect(['utd_stream', 'Bad Id', 'zz_hidden'], array_keys(RoomSettingsController::sections())));

        $html = $this->page();
        $this->assertStringNotContainsString('Takes a tab of the page', $html);
        $this->assertStringNotContainsString('Hidden one', $html);
    }

    public function test_the_custom_background_tab_is_gone_from_the_page(): void
    {
        $html = $this->page();

        $this->assertStringNotContainsString('custom_background_settings', $html, 'the add-on keeps the price and the length of a background on its own section');
        $this->assertStringNotContainsString('cost_request_background', $html);
        $this->assertNotContains('custom_background_settings', RoomSettingsController::OWN_TAB_IDS);
    }

    public function test_every_tab_the_page_draws_is_reserved_against_an_add_on(): void
    {
        $blade = (string) file_get_contents(base_path('Modules/VoiceRooms/Resources/views/admin/room_settings.blade.php'));
        preg_match("/\\\$tabs = \\[(.*?)\\];/s", $blade, $block);
        preg_match_all("/'([A-Za-z_]+)'\\s*=>/", (string) ($block[1] ?? ''), $ids);

        $this->assertNotEmpty($ids[1], 'the tabs were found');
        foreach ($ids[1] as $id) {
            $this->assertContains($id, RoomSettingsController::OWN_TAB_IDS, "{$id} is a tab of the page: no add-on may take it");
        }
        $this->assertContains('PaidRoom', RoomSettingsController::OWN_TAB_IDS);
    }

    public function test_with_nothing_registered_the_page_has_no_extra_tab(): void
    {
        $this->assertSame([], RoomSettingsController::sections());
        $this->assertStringNotContainsString('zz-first-body', $this->page());
    }
}
