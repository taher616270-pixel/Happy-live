<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Modules\Levels\Contracts\UserLevelReader;
use Modules\Levels\Entities\LevelTier;
use Tests\TestCase;

/**
 * The levels know no room and no CP (owner 2026-11-05): the room level, its reward intervals, its listener, its message, its
 * permissions and its words belong to the rooms, who bring them when they are installed. A feature that cannot be installed alone
 * is not a feature a stranger can sell.
 */
final class LevelsKnowsNoRoomTest extends TestCase
{
    use DatabaseTransactions;

    public function test_no_file_of_the_levels_or_their_charge_add_on_names_a_room_or_a_cp(): void
    {
        $hits = [];
        foreach (['Modules/Levels', 'Modules/LevelsCharge'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                // this guard, and the test of the legacy permission-rename migration (owner 2026-11-06: the migrations and their replays are cleaned centrally later)
                if (! preg_match('/\.(php|json|md)$/', $path) || preg_match('#/(Replays|Migrations|public)/|/signature\.json$|/Database/migrations\.inventory\.json$|/CHANGELOG\.md$|/LevelsKnowsNoRoomTest\.php$|/LevelRewardsHistoryPermissionNameTest\.php$#', $path)) {
                    continue;
                }
                // migrations.inventory.json lists the file names of migrations that already ran on live servers (one is named after the room): a name cannot change
                $text = str_replace(['voice-room/', 'remove_the_room_and_cp_leftovers_from_the_levels_panel'], '', (string) file_get_contents($path));
                $inTests = str_contains($path, '/Tests/');
                // the owner's decision 2026-11-06: no feature of mine names the rooms, their broadcast, their mic or seats, their PK
                $words = '(?<![a-z])rooms?(?![a-z])|غرف|بث|مايك|مقعد|broadcast\w*|(?<![a-z])mics?(?![a-z])|(?<![a-z])seats?(?![a-z])|(?<![a-z_])pk(?![a-z])' . ($inTests ? '' : '|\bcp\b');
                if (preg_match_all('/' . $words . '/iu', $text, $m)) {
                    $hits[] = substr($path, strlen(str_replace('\\', '/', base_path())) + 1) . ' : ' . implode(', ', array_unique($m[0]));
                }
            }
        }

        $this->assertSame([], $hits, "words of the rooms or the CP in the levels' files:\n" . implode("\n", $hits));
    }

    public function test_the_user_levels_answer_has_no_room_level_even_for_a_user_who_owns_a_room(): void
    {
        $user = User::factory()->create(['total_diamond_send' => 10]);
        Sanctum::actingAs($user);

        $data = $this->getJson('api/user-levels')->assertOk()->json('data');

        $this->assertArrayHasKey('gift_level', $data);
        $this->assertArrayNotHasKey('room_level', $data);
    }

    public function test_the_room_level_up_event_pays_nothing_here_and_the_room_listener_is_gone(): void
    {
        $this->assertFalse(Event::hasListeners('rooms.level_up'), 'the levels do not listen to the rooms');
        $this->assertFileDoesNotExist(base_path('Modules/Levels/Listeners/RewardRoomLevelWinner.php'));
    }

    public function test_the_intervals_screen_offers_the_two_user_ladders_only(): void
    {
        $src = (string) file_get_contents(base_path('Modules/Levels/Admin/Controllers/LevelIntervalController.php'));

        $this->assertStringNotContainsString('3 =>', $src);
        $this->assertStringContainsString("whereIn('type', [1, 2])", $src);
    }

    public function test_the_charm_exp_is_the_levels_own_column_plus_the_admin_offset_not_an_agency_total(): void
    {
        // the reader asks `total_received_diamonds`: the levels register it themselves as total_diamond_received + sub_receiver_num
        // (no column of users has that name), so it is right with no agency feature installed
        DB::table('level_tiers')->where('type', 1)->delete();
        foreach ([1 => 100, 2 => 500, 3 => 600, 4 => 1000] as $level => $exp) {
            DB::table('level_tiers')->insert(['type' => 1, 'level' => $level, 'exp' => $exp, 'img' => "1-{$level}.png"]);
        }
        LevelTier::flushLevelCaches();
        $user = User::factory()->create(['total_diamond_received' => 500, 'sub_receiver_num' => 50]);

        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('users', 'total_received_diamonds'), 'it is an attribute, not an agency column');
        $this->assertSame(550, (int) $user->fresh()->total_received_diamonds);
        $this->assertSame(2, app(UserLevelReader::class)->legacyLevel($user->fresh(), 1), '550 reaches level 2 (500) and not level 3 (600)');
    }

    public function test_the_old_server_migration_removes_the_cp_menu_row_and_renames_the_winners_permission_and_touches_nothing_else(): void
    {
        $other = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 999, 'title' => 'qa other', 'icon' => 'fa-bars', 'uri' => 'qa-other-page']);
        $cp = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 999, 'title' => 'CP Levels', 'icon' => 'fa-bars', 'uri' => 'vips-cp']);
        DB::table('feature_panel_rows')->updateOrInsert(['feature_slug' => 'levels', 'kind' => 'menu', 'ref_key' => 'vips-cp'], ['ref_id' => $cp, 'created_at' => now()]);
        DB::table('admin_permissions')->whereIn('slug', ['browse-room-level-history', 'browse-level-rewards-history'])->delete();
        $perm = DB::table('admin_permissions')->insertGetId(['name' => 'old', 'slug' => 'browse-room-level-history', 'created_at' => now(), 'updated_at' => now()]);
        $role = DB::table('admin_roles')->insertGetId(['name' => 'qa mig', 'slug' => 'qa-mig-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);
        $rows = DB::table('feature_panel_rows')->count();

        $migration = require base_path('Modules/Levels/Database/Migrations/2026_11_05_100000_remove_the_room_and_cp_leftovers_from_the_levels_panel.php');
        $migration->up();
        $migration->up();

        $this->assertFalse(DB::table('admin_menu')->where('uri', 'vips-cp')->exists());
        $this->assertTrue(DB::table('admin_menu')->where('id', $other)->exists(), 'another menu row is untouched');
        $this->assertSame($perm, (int) DB::table('admin_permissions')->where('slug', 'browse-level-rewards-history')->value('id'), 'the same row, a new slug');
        $this->assertFalse(DB::table('admin_permissions')->where('slug', 'browse-room-level-history')->exists());
        $this->assertTrue(DB::table('admin_role_permissions')->where(['role_id' => $role, 'permission_id' => $perm])->exists(), 'the role keeps the permission');
        $this->assertFalse(DB::table('feature_panel_rows')->where(['feature_slug' => 'levels', 'kind' => 'menu', 'ref_key' => 'vips-cp'])->exists());
        $this->assertSame(1, DB::table('feature_panel_rows')->where(['feature_slug' => 'levels', 'ref_key' => 'browse-level-rewards-history'])->count(), 'recorded once after two runs');
        $this->assertGreaterThanOrEqual($rows - 1, DB::table('feature_panel_rows')->count());
    }
}
