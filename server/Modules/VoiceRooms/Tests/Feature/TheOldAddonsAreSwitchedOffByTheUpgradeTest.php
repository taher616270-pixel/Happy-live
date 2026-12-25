<?php

namespace Modules\VoiceRooms\Tests\Feature;

use App\Features\FeatureRegistry;
use App\Features\FirstPartyCatalogue;
use App\Features\PanelMenuGate;
use App\Features\PanelScreensRegistrar;
use App\Features\UpgradeTasks;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Database\UpgradeTasks\SwitchOffTheAddonsTheRoomsTookIn;
use Tests\TestCase;

/**
 * After an update to 1.5.245 the old charisma and special message modules stayed on, so the
 * server kept the old behaviour and `feature:validate` refused the charisma screen declared twice. The upgrade switches the two off itself, once,
 * and moves no row: the two switch rows stay open or closed as the admin left them.
 */
class TheOldAddonsAreSwitchedOffByTheUpgradeTest extends TestCase
{
    use DatabaseTransactions;

    private string $statuses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->statuses = tempnam(sys_get_temp_dir(), 'rooms-statuses-');
    }

    protected function tearDown(): void
    {
        @unlink($this->statuses);
        parent::tearDown();
    }

    /** the switch file of a customer: $extra beside what this server has on */
    private function statusesAre(array $extra): void
    {
        $file = (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
        $map = is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
        file_put_contents($this->statuses, json_encode($extra + $map, JSON_PRETTY_PRINT));
        config(['modules.activators.file.statuses-file' => $this->statuses]);
    }

    private function read(): array
    {
        return json_decode((string) file_get_contents($this->statuses), true);
    }

    private function manifest(): array
    {
        return json_decode((string) file_get_contents(module_path('VoiceRooms', 'feature.json')), true);
    }

    public function test_the_upgrade_switches_the_two_old_modules_off_and_nothing_else(): void
    {
        foreach (['charizma' => 1, 'special_message' => 0] as $slug => $status) {
            DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'status' => $status, 'updated_at' => now()]);
        }
        $switches = fn (): array => DB::table('app_features')->whereIn('slug', ['charizma', 'special_message'])->orderBy('slug')->pluck('status', 'slug')->map(fn ($s) => (int) $s)->all();
        $levels = DB::table('charisma_levels')->count();
        $this->statusesAre(['Charizma' => true, 'SpecialMessage' => true]);
        $before = $this->read();
        DB::table(UpgradeTasks::TABLE)->where('feature_slug', 'voice_rooms')->delete();

        $ran = UpgradeTasks::run('voice_rooms', $this->manifest());

        $this->assertSame([SwitchOffTheAddonsTheRoomsTookIn::class => 2], $ran);
        $expected = ['Charizma' => false, 'SpecialMessage' => false] + $before;
        $now = $this->read();
        ksort($expected);
        ksort($now);
        $this->assertSame($expected, $now, 'the two are off, every other module is as it was');
        $this->assertSame(['charizma' => 1, 'special_message' => 0], $switches());
        $this->assertSame($levels, DB::table('charisma_levels')->count());
        $this->assertSame([], UpgradeTasks::run('voice_rooms', $this->manifest()), 'once');
    }

    public function test_a_server_without_them_is_left_as_it_is(): void
    {
        $this->statusesAre([]);
        $before = $this->read();
        unset($before['Charizma'], $before['SpecialMessage']);
        file_put_contents($this->statuses, json_encode($before));

        $this->assertSame(0, (new SwitchOffTheAddonsTheRoomsTookIn())->run());
        $this->assertSame($before, $this->read());

        $this->statusesAre(['Charizma' => true, 'SpecialMessage' => false]);
        $this->assertSame(1, (new SwitchOffTheAddonsTheRoomsTookIn())->run(), 'one of them only');
        $this->assertFalse($this->read()['Charizma']);
    }

    public function test_the_levels_page_stays_in_the_panel_menu_after_the_old_module_is_off(): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'voice_rooms'], ['name' => 'voice_rooms', 'status' => 1, 'updated_at' => now()]);
        \App\Services\AppFeatureService::forgetStatus('voice_rooms');
        FeatureSwitch::flush();
        $other = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 990, 'title' => 'Other', 'icon' => 'fa-circle', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_menu')->where('uri', 'charisma-levels')->delete();
        $page = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $other, 'order' => 1, 'title' => 'Charisma Level', 'icon' => 'fa-circle', 'uri' => 'charisma-levels', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('feature_panel_rows')->whereIn('feature_slug', ['charizma', 'special_message'])->delete();
        DB::table('feature_panel_rows')->where(['feature_slug' => 'voice_rooms', 'kind' => 'menu', 'ref_key' => 'charisma-levels'])->delete();
        // what such a server has: the add-on's records, and the rooms' own one of the page (2026_12_12_100000)
        foreach ([['charizma', 'menu', 'section:Other', $other], ['charizma', 'menu', 'charisma-levels', $page], ['charizma', 'permission', 'qa-only-the-add-on-held', 1], ['voice_rooms', 'menu', 'charisma-levels', $page]] as [$slug, $kind, $key, $id]) {
            DB::table('feature_panel_rows')->insert(['feature_slug' => $slug, 'kind' => $kind, 'ref_key' => $key, 'ref_id' => $id, 'created_at' => now()]);
        }
        $this->statusesAre(['VoiceRooms' => true, 'Charizma' => true, 'SpecialMessage' => true]);

        (new SwitchOffTheAddonsTheRoomsTookIn())->run();

        $hidden = (new PanelMenuGate(base_path('Modules'), $this->statuses))->hiddenIds();
        $this->assertArrayNotHasKey($page, $hidden, 'the charisma levels page is in the sidebar');
        $this->assertArrayNotHasKey($other, $hidden);
        $this->assertSame(0, DB::table('feature_panel_rows')->whereIn('feature_slug', ['charizma', 'special_message'])->count());
        $this->assertSame(1, DB::table('feature_panel_rows')->where(['feature_slug' => 'voice_rooms', 'kind' => 'menu', 'ref_key' => 'charisma-levels'])->count());
        $this->assertSame(1, DB::table('feature_panel_rows')->where(['feature_slug' => 'voice_rooms', 'kind' => 'permission', 'ref_key' => 'qa-only-the-add-on-held'])->count());
        $this->assertSame(2, DB::table('admin_menu')->whereIn('id', [$other, $page])->count(), 'records only: no menu row went');
    }

    public function test_the_levels_screen_is_declared_twice_until_the_old_module_is_off(): void
    {
        $root = sys_get_temp_dir() . '/rooms-old-addon-' . uniqid();
        $screen = array_values(array_filter($this->manifest()['slots']['panel_screens'], fn ($s) => $s['id'] === 'admin-charisma-level'))[0];
        $module = function (string $dir, string $slug, string $controller) use ($root, $screen): void {
            mkdir("{$root}/Modules/{$dir}", 0777, true);
            file_put_contents("{$root}/Modules/{$dir}/feature.json", json_encode([
                'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0', 'app_switch' => $slug,
                'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
                'slots' => ['panel_screens' => [['controller' => $controller] + array_diff_key($screen, ['models' => 1])]],
            ]));
        };
        // the two declarations as the customer's server had them: one id, the rooms' controller and the add-on's own
        $module('VoiceRooms', 'voice_rooms', $screen['controller']);
        $module('Charizma', 'charizma', 'Modules\\Charizma\\Admin\\Controllers\\CharismaLevelController');
        $this->statusesAre([]);
        file_put_contents($this->statuses, json_encode(['VoiceRooms' => true, 'Charizma' => true]));
        // made here, so no catalogue of signed builds is asked about them
        $conflicts = fn (): array => (new PanelScreensRegistrar(
            new FeatureRegistry("{$root}/Modules", $this->statuses, null, [], new FirstPartyCatalogue([])), null, $root,
        ))->conflicts();

        try {
            $this->assertCount(1, $conflicts(), 'the conflict such a server has');
            $this->assertStringContainsString("'admin-charisma-level' is declared by both", implode(' ', $conflicts()));

            (new SwitchOffTheAddonsTheRoomsTookIn())->run();

            $this->assertSame([], $conflicts());
        } finally {
            (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($root);
        }
    }
}
