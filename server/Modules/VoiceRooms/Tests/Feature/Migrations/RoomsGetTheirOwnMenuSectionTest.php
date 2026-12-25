<?php

namespace Modules\VoiceRooms\Tests\Feature\Migrations;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The rooms and the live broadcast are separate features with a section each. The rooms' screens that sit under the root
 * "Rooms & Live" move, by uri, to a root "Rooms"; the live broadcast's screens and the old root stay where they are.
 */
class RoomsGetTheirOwnMenuSectionTest extends TestCase
{
    use DatabaseTransactions;

    private const FILE = 'Modules/VoiceRooms/Database/Migrations/2026_11_10_120000_give_the_rooms_their_own_menu_section.php';

    private function leaf(int $parent, string $uri, int $order = 1): int
    {
        return DB::table('admin_menu')->insertGetId(['parent_id' => $parent, 'order' => $order, 'title' => $uri, 'icon' => 'fa-circle', 'uri' => $uri, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function run10(): void
    {
        (require base_path(self::FILE))->up();
    }

    public function test_the_rooms_screens_move_to_their_own_root_and_the_live_ones_and_the_old_root_stay(): void
    {
        DB::table('admin_menu')->whereIn('title', ['Rooms', 'Rooms & Live'])->whereNull('uri')->where('parent_id', 0)->delete();
        $role = (int) DB::table('admin_roles')->value('id');
        $old = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 777, 'title' => 'Rooms & Live', 'icon' => 'fa-microphone', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_menu')->insert(['role_id' => $role, 'menu_id' => $old, 'created_at' => now(), 'updated_at' => now()]);
        $rooms = $this->leaf($old, 'rooms');
        $background = $this->leaf($old, 'room-background-manager');
        $live = $this->leaf($old, 'live-rooms');
        $elsewhere = $this->leaf(0, 'room-levels');

        $this->run10();

        $new = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Rooms')->whereNull('uri')->first();
        $this->assertNotNull($new, 'the Rooms root was made');
        $this->assertSame('fa-microphone', $new->icon);
        $this->assertSame(777, (int) $new->order);
        $this->assertSame(1, DB::table('admin_role_menu')->where('menu_id', $new->id)->where('role_id', $role)->count(), 'the roles of the old root');
        $this->assertSame((int) $new->id, (int) DB::table('admin_menu')->where('id', $rooms)->value('parent_id'));
        $this->assertSame((int) $new->id, (int) DB::table('admin_menu')->where('id', $background)->value('parent_id'));
        $this->assertSame($old, (int) DB::table('admin_menu')->where('id', $live)->value('parent_id'), 'the live broadcast screen stays');
        $this->assertSame(0, (int) DB::table('admin_menu')->where('id', $elsewhere)->value('parent_id'), 'a row somebody put elsewhere is not touched');
        $this->assertTrue(DB::table('admin_menu')->where('id', $old)->where('title', 'Rooms & Live')->exists(), 'the old root is not renamed or removed');
        $this->assertSame(2, DB::table('f_voice_rooms__menu_backup')->whereIn('id', [$rooms, $background])->count(), 'copied first');

        $this->run10();
        $this->assertSame(1, DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Rooms')->whereNull('uri')->count(), 'a second run makes no second root');

        DB::table('f_voice_rooms__menu_backup')->whereIn('id', [$rooms, $background])->delete();
    }

    public function test_when_nothing_is_left_under_the_old_root_it_is_copied_and_removed_with_its_role_links_and_only_the_menu_cache_is_renewed(): void
    {
        DB::table('admin_menu')->whereIn('title', ['Rooms', 'Rooms & Live'])->whereNull('uri')->where('parent_id', 0)->delete();
        $role = (int) DB::table('admin_roles')->value('id');
        $old = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 776, 'title' => 'Rooms & Live', 'icon' => 'fa-microphone', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_menu')->insert(['role_id' => $role, 'menu_id' => $old, 'created_at' => now(), 'updated_at' => now()]);
        $rooms = $this->leaf($old, 'rooms');
        Cache::put('qa-unrelated-key', 'kept', 300);

        $this->run10();

        $this->assertSame(0, DB::table('admin_menu')->where('id', $old)->count(), 'the old root went: nothing was left under it');
        $this->assertSame(0, DB::table('admin_role_menu')->where('menu_id', $old)->count(), 'its role links went');
        $this->assertSame(1, DB::table('f_voice_rooms__menu_backup')->where('id', $old)->count(), 'the old root was copied first');
        $this->assertSame(1, DB::table('f_voice_rooms__role_menu_backup')->where('menu_id', $old)->where('role_id', $role)->count(), 'and its role link');
        $this->assertSame(1, DB::table('admin_menu')->where('id', $rooms)->count(), 'the moved screen is still there');
        $this->assertSame('kept', Cache::get('qa-unrelated-key'), 'the whole cache is not flushed');

        $this->run10();
        $this->assertSame(1, DB::table('f_voice_rooms__menu_backup')->where('id', $old)->count(), 'a second run copies nothing more');

        DB::table('f_voice_rooms__menu_backup')->whereIn('id', [$old, $rooms])->delete();
        DB::table('f_voice_rooms__role_menu_backup')->where('menu_id', $old)->delete();
        Cache::forget('qa-unrelated-key');
    }

    public function test_a_server_without_the_old_root_is_left_alone(): void
    {
        DB::table('admin_menu')->where('title', 'Rooms & Live')->whereNull('uri')->where('parent_id', 0)->delete();
        $before = DB::table('admin_menu')->count();

        $this->run10();

        $this->assertSame($before, DB::table('admin_menu')->count());
    }

    #[Group('needs:RoomBackgrounds')]
    public function test_the_manifests_name_the_rooms_root_and_no_rooms_and_live(): void
    {
        foreach (['VoiceRooms', 'RoomBackgrounds'] as $module) {
            $menu = json_decode((string) file_get_contents(base_path("Modules/$module/feature.json")), true)['slots']['panel_menu'];
            $this->assertSame(['Rooms'], array_column($menu, 'title'), $module);
        }
    }

    public function test_the_migration_calls_no_application_class(): void
    {
        $source = (string) file_get_contents(base_path(self::FILE));

        $this->assertDoesNotMatchRegularExpression('/\bApp\\\\/', $source, 'a migration does not call application code');
        $this->assertStringNotContainsString('Cache::', $source);
    }
}
