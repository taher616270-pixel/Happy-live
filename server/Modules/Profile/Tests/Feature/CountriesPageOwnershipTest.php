<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Profile\PersonalData\Services\CountriesPageOwnership;
use Tests\TestCase;

/**
 * The records of the Countries page (menu leaf and the five permissions) stay the profile's when admin_positions is installed AFTER the profile's
 * take-over migration ran: admin_positions' own migration 2026_10_28_100000 records them as its own again, and the profile takes them back at
 * the end of that migrate run. Without it the leaf has two owners and the sidebar hides it whenever admin_positions is off.
 */
final class CountriesPageOwnershipTest extends TestCase
{
    use DatabaseTransactions;

    private const KEYS = ['countries', 'browse-country', 'create-country', 'edit-country', 'delete-country', 'status-switch-country'];

    private const AP_MIGRATION = '2026_10_28_100000_record_the_countries_screen_rows_that_already_exist';

    private function recordsOf(string $slug): array
    {
        return DB::table('feature_panel_rows')->where('feature_slug', $slug)->whereIn('ref_key', self::KEYS)->pluck('ref_key')->sort()->values()->all();
    }

    /** a server whose Countries page rows exist and are recorded as the profile's (after the take-over migration) */
    private function theServerAfterTheTakeOver(): void
    {
        $now = now();
        foreach (self::KEYS as $key) {
            if ($key === 'countries') {
                $id = DB::table('admin_menu')->where('uri', 'countries')->value('id')
                    ?? DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 1, 'title' => 'Countries', 'icon' => 'fa-globe', 'uri' => 'countries', 'created_at' => $now, 'updated_at' => $now]);
            } else {
                $id = DB::table('admin_permissions')->where('slug', $key)->value('id')
                    ?? DB::table('admin_permissions')->insertGetId(['name' => $key, 'slug' => $key, 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::table('feature_panel_rows')->where('kind', $key === 'countries' ? 'menu' : 'permission')->where('ref_key', $key)->delete();
            DB::table('feature_panel_rows')->insert(['feature_slug' => 'profile', 'kind' => $key === 'countries' ? 'menu' : 'permission', 'ref_key' => $key, 'ref_id' => $id, 'created_at' => $now]);
        }
    }

    public function test_installing_admin_positions_after_the_take_over_does_not_make_it_a_second_owner(): void
    {
        $file = base_path('Modules/AdminPositions/Database/Migrations/' . self::AP_MIGRATION . '.php');
        if (! is_file($file)) {
            $this->markTestSkipped('admin_positions is not in this tree');
        }
        $this->theServerAfterTheTakeOver();
        $this->assertSame([], $this->recordsOf('admin_positions'));
        DB::table('migrations')->where('migration', self::AP_MIGRATION)->delete();

        Artisan::call('migrate', ['--path' => 'Modules/AdminPositions/Database/Migrations/' . self::AP_MIGRATION . '.php', '--force' => true]);

        $this->assertTrue(DB::table('migrations')->where('migration', self::AP_MIGRATION)->exists(), 'admin_positions\' migration really ran');
        $this->assertSame([], $this->recordsOf('admin_positions'), 'admin_positions did not keep its records of the page');
        $this->assertSame(collect(self::KEYS)->sort()->values()->all(), $this->recordsOf('profile'), 'the profile still owns all six');
    }

    public function test_claiming_moves_a_record_only_admin_positions_has_and_drops_one_both_have_and_touches_nothing_else(): void
    {
        $this->theServerAfterTheTakeOver();
        $now = now();
        DB::table('feature_panel_rows')->where('feature_slug', 'profile')->where('ref_key', 'browse-country')->delete();
        DB::table('feature_panel_rows')->insert([
            ['feature_slug' => 'admin_positions', 'kind' => 'permission', 'ref_key' => 'browse-country', 'ref_id' => 5, 'created_at' => $now],
            ['feature_slug' => 'admin_positions', 'kind' => 'permission', 'ref_key' => 'edit-country', 'ref_id' => 6, 'created_at' => $now],
            ['feature_slug' => 'admin_positions', 'kind' => 'permission', 'ref_key' => 'zz-not-a-real-permission', 'ref_id' => 9, 'created_at' => $now],
        ]);
        $menu = DB::table('admin_menu')->count();
        $permissions = DB::table('admin_permissions')->count();

        CountriesPageOwnership::claim();
        CountriesPageOwnership::claim();

        $this->assertSame(['profile'], DB::table('feature_panel_rows')->where('ref_key', 'browse-country')->pluck('feature_slug')->all(), 'a record only admin_positions had becomes the profile\'s');
        $this->assertSame(['profile'], DB::table('feature_panel_rows')->where('ref_key', 'edit-country')->pluck('feature_slug')->all(), 'one both had is kept once');
        $this->assertSame(['admin_positions'], DB::table('feature_panel_rows')->where('ref_key', 'zz-not-a-real-permission')->pluck('feature_slug')->all(), 'another row of admin_positions is not touched');
        $this->assertSame($menu, DB::table('admin_menu')->count());
        $this->assertSame($permissions, DB::table('admin_permissions')->count());
    }

    /** an admin_positions record of the page, left for the listener to move (or not) */
    private function leaveRecordWithAdminPositions(): void
    {
        $this->theServerAfterTheTakeOver();
        DB::table('feature_panel_rows')->where('feature_slug', 'profile')->where('ref_key', 'browse-country')->delete();
        DB::table('feature_panel_rows')->insert(['feature_slug' => 'admin_positions', 'kind' => 'permission', 'ref_key' => 'browse-country', 'ref_id' => 5, 'created_at' => now()]);
    }

    private function ownerOfBrowse(): array
    {
        return DB::table('feature_panel_rows')->where('ref_key', 'browse-country')->pluck('feature_slug')->all();
    }

    public function test_the_end_of_a_migrate_up_claims_the_page(): void
    {
        $this->leaveRecordWithAdminPositions();
        event(new \Illuminate\Database\Events\MigrationsEnded('up', []));
        $this->assertSame(['profile'], $this->ownerOfBrowse());
    }

    public function test_the_end_of_a_rollback_writes_nothing(): void
    {
        $this->leaveRecordWithAdminPositions();
        event(new \Illuminate\Database\Events\MigrationsEnded('down', []));
        $this->assertSame(['admin_positions'], $this->ownerOfBrowse());
    }

    public function test_the_end_of_a_pretend_run_writes_nothing(): void
    {
        $this->leaveRecordWithAdminPositions();
        event(new \Illuminate\Database\Events\MigrationsEnded('up', ['pretend' => true]));
        $this->assertSame(['admin_positions'], $this->ownerOfBrowse());
    }

    public function test_without_the_panel_rows_table_claiming_does_nothing_and_does_not_fail(): void
    {
        \Illuminate\Support\Facades\Schema::shouldReceive('hasTable')->with('feature_panel_rows')->once()->andReturn(false);
        DB::shouldReceive('table')->never();
        CountriesPageOwnership::claim();
        $this->addToAssertionCount(1);
    }
}
