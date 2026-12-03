<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 2026_11_02_120000_take_over_the_countries_page: the menu leaf and the five permissions of the Countries page that admin_positions had
 * recorded as its own become the profile's; a record only (no menu row, permission or grant changes), and running it again changes nothing.
 */
final class TakeOverCountriesPageMigrationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_records_move_to_the_profile_and_nothing_else_changes(): void
    {
        $now = now();
        DB::table('feature_panel_rows')->whereIn('ref_key', ['countries', 'browse-country', 'delete-country'])->delete();
        DB::table('feature_panel_rows')->insert([
            ['feature_slug' => 'admin_positions', 'kind' => 'menu', 'ref_key' => 'countries', 'ref_id' => 1, 'created_at' => $now],
            ['feature_slug' => 'admin_positions', 'kind' => 'permission', 'ref_key' => 'browse-country', 'ref_id' => 2, 'created_at' => $now],
            ['feature_slug' => 'admin_positions', 'kind' => 'permission', 'ref_key' => 'delete-country', 'ref_id' => 3, 'created_at' => $now],
            ['feature_slug' => 'profile', 'kind' => 'permission', 'ref_key' => 'delete-country', 'ref_id' => 3, 'created_at' => $now],
            ['feature_slug' => 'admin_positions', 'kind' => 'permission', 'ref_key' => 'zz-not-a-real-permission', 'ref_id' => 9, 'created_at' => $now],
        ]);
        $menu = DB::table('admin_menu')->count();
        $permissions = DB::table('admin_permissions')->count();

        $migration = require base_path('Modules/Profile/Database/Migrations/2026_11_02_120000_take_over_the_countries_page.php');
        $migration->up();
        $migration->up();

        $owner = fn (string $kind, string $key) => DB::table('feature_panel_rows')->where('kind', $kind)->where('ref_key', $key)->pluck('feature_slug')->all();
        $this->assertSame(['profile'], $owner('menu', 'countries'));
        $this->assertSame(['profile'], $owner('permission', 'browse-country'));
        $this->assertSame(['profile'], $owner('permission', 'delete-country'), 'a record the profile already has is kept once');
        $this->assertSame(['admin_positions'], $owner('permission', 'zz-not-a-real-permission'), 'another page of admin_positions is not touched');
        $this->assertSame($menu, DB::table('admin_menu')->count());
        $this->assertSame($permissions, DB::table('admin_permissions')->count());
    }
}
