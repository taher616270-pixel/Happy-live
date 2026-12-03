<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use App\Features\PanelMenuGate;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\TestCase;

/**
 * A server that already has the Weekly Check-in menu row and the daily prize / daily tasks permissions (the base seeders wrote
 * them before they moved into the two features) must not lose them. Each module's own migration records those rows as the
 * feature's, and from then on
 *  - PermissionTypeSeeder, which truncates permission_types, gets the admin types of the permissions back
 *    (they stay in the role editor and in the roles that were saved), and
 *  - the menu gate hides the Weekly Check-in row while the daily prize is switched off.
 *
 * The old server is built here (the base seeders no longer write these rows): the permissions with their admin types and the
 * menu row under Users, exactly as the old PermissionTypeSeeder and AdminMenuRebuildSeeder left them. Runs the real seeder
 * without a transaction (it TRUNCATEs); the trait puts every table back as it was found.
 */
final class DailyPrizeAdoptsTheRowsOfAnExistingServerTest extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;

    private const PRIZE_PERMISSIONS = [
        'browse-daily-prize', 'create-daily-prize', 'delete-daily-prize', 'edit-daily-prize', 'show-daily-prize',
        'browse-daily-gift', 'create-daily-gift', 'delete-daily-gift', 'edit-daily-gift', 'show-daily-gift',
    ];

    private const TASK_PERMISSIONS = [
        'browse-daily-task', 'create-daily-task', 'delete-daily-task', 'edit-daily-task', 'show-daily-task',
        'browse-daily-task-reward', 'create-daily-task-reward', 'delete-daily-task-reward', 'edit-daily-task-reward', 'show-daily-task-reward',
    ];

    private string $statuses = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
    }

    protected function tearDown(): void
    {
        PanelMenuGate::useDefault(null);
        if ($this->statuses !== '') {
            @unlink($this->statuses);
        }
        parent::tearDown();
    }

    private function migration(string $file): object
    {
        return require base_path('Modules/' . $file);
    }

    private function oldServer(): int
    {
        DB::table('feature_panel_rows')->whereIn('feature_slug', ['daily_prize', 'daily_tasks'])->delete();
        foreach (array_merge(self::PRIZE_PERMISSIONS, self::TASK_PERMISSIONS) as $slug) {
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => ucfirst(str_replace('-', ' ', $slug)), 'slug' => $slug, 'category' => 'System Settings', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('permission_types')->where('permission_id', $id)->where('type', 'admin')->exists()
                || DB::table('permission_types')->insert(['permission_id' => $id, 'type' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
        }
        $users = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Users')->whereNull('uri')->value('id');
        $this->assertGreaterThan(0, $users, 'precondition: the Users section exists');
        DB::table('admin_menu')->where('uri', 'daily-gift-types')->delete();

        return (int) DB::table('admin_menu')->insertGetId(['parent_id' => $users, 'order' => 99, 'title' => 'Weekly Check-in', 'icon' => '•', 'uri' => 'daily-gift-types', 'permission' => 'browse-daily-prize', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function typed(array $slugs): array
    {
        return DB::table('permission_types')->join('admin_permissions', 'admin_permissions.id', '=', 'permission_types.permission_id')
            ->whereIn('admin_permissions.slug', $slugs)->where('permission_types.type', 'admin')->orderBy('admin_permissions.slug')->pluck('admin_permissions.slug')->all();
    }

    public function test_the_rows_an_old_server_has_keep_their_types_through_the_seeder_and_the_menu_hides_with_the_module(): void
    {
        $leaf = $this->oldServer();
        $this->migration('DailyPrize/Database/Migrations/2026_10_18_200000_record_the_daily_prize_panel_rows_that_already_exist.php')->up();
        $this->migration('Tasks/Database/Migrations/2026_10_18_200200_record_the_daily_tasks_panel_rows_that_already_exist.php')->up();

        $this->assertSame(11, DB::table('feature_panel_rows')->where('feature_slug', 'daily_prize')->count(), '10 permissions and the menu row');
        $this->assertSame(10, DB::table('feature_panel_rows')->where('feature_slug', 'daily_tasks')->count(), '10 permissions, no menu row');

        (new PermissionTypeSeeder())->run();
        $prize = self::PRIZE_PERMISSIONS;
        $tasks = self::TASK_PERMISSIONS;
        sort($prize);
        sort($tasks);
        $this->assertSame($prize, $this->typed(self::PRIZE_PERMISSIONS), 'after the seeder emptied permission_types the recorded permissions are typed again');
        $this->assertSame($tasks, $this->typed(self::TASK_PERMISSIONS));

        $this->statuses = tempnam(sys_get_temp_dir(), 'statuses');
        $all = json_decode((string) file_get_contents(base_path('modules_statuses.json')), true);
        $row = ['id' => $leaf, 'uri' => 'daily-gift-types'];

        file_put_contents($this->statuses, json_encode(['DailyPrize' => false] + $all));
        $this->assertTrue((new PanelMenuGate(base_path('Modules'), $this->statuses))->hides($row), 'Weekly Check-in hides while the daily prize is off');

        file_put_contents($this->statuses, json_encode(['DailyPrize' => true] + $all));
        $this->assertFalse((new PanelMenuGate(base_path('Modules'), $this->statuses))->hides($row), 'and shows again when it is back');
    }

    public function test_recording_twice_changes_nothing_and_a_missing_row_is_skipped(): void
    {
        $this->oldServer();
        $first = $this->migration('DailyPrize/Database/Migrations/2026_10_18_200000_record_the_daily_prize_panel_rows_that_already_exist.php');
        $first->up();
        $first->up();
        $this->assertSame(11, DB::table('feature_panel_rows')->where('feature_slug', 'daily_prize')->count());

        DB::table('feature_panel_rows')->where('feature_slug', 'daily_prize')->delete();
        DB::table('admin_menu')->where('uri', 'daily-gift-types')->delete();
        $first->up();
        $this->assertSame(10, DB::table('feature_panel_rows')->where('feature_slug', 'daily_prize')->count(), 'a menu row that is not there is not recorded');
    }

    public function test_the_switch_row_is_planted_open_only_on_a_server_that_had_the_tables_before(): void
    {
        $prize = $this->migration('DailyPrize/Database/Migrations/2026_10_18_200100_open_the_daily_prize_switch_row.php');
        DB::table('app_features')->where('slug', 'daily_prize')->delete();

        // the tables came with this very batch (feature:install): no row here, the installer makes it CLOSED
        DB::table('migrations')->where('migration', '2024_03_14_112125_create_daily_gifts_table')->update(['batch' => (int) DB::table('migrations')->max('batch')]);
        $prize->up();
        $this->assertSame(0, DB::table('app_features')->where('slug', 'daily_prize')->count());

        // the tables were there from an earlier batch: the row is planted, OPEN
        DB::table('migrations')->where('migration', '2024_03_14_112125_create_daily_gifts_table')->update(['batch' => 1]);
        DB::table('migrations')->where('batch', '>', 1)->exists() || DB::table('migrations')->insert(['migration' => 'zz_dp_probe', 'batch' => 2]);
        $prize->up();
        $this->assertSame(1, (int) DB::table('app_features')->where('slug', 'daily_prize')->value('status'));

        // an owner's closed row is never touched
        DB::table('app_features')->where('slug', 'daily_prize')->update(['status' => 0]);
        $prize->up();
        $this->assertSame(0, (int) DB::table('app_features')->where('slug', 'daily_prize')->value('status'));
    }

    public function test_the_tasks_switch_row_is_planted_open_only_on_a_server_that_had_its_tables_before(): void
    {
        $tasks = $this->migration('Tasks/Database/Migrations/2026_10_18_200300_open_the_daily_tasks_switch_row.php');
        DB::table('app_features')->where('slug', 'daily_tasks')->delete();

        // its tables came with this very batch (feature:install): no row here, the installer makes it CLOSED
        DB::table('migrations')->where('migration', '2024_11_03_141500_create_days_table')->update(['batch' => (int) DB::table('migrations')->max('batch')]);
        $tasks->up();
        $this->assertSame(0, DB::table('app_features')->where('slug', 'daily_tasks')->count(), 'a fresh install leaves the row to feature:install (closed)');

        // the tables were there from an earlier batch: the row is planted, OPEN
        DB::table('migrations')->where('migration', '2024_11_03_141500_create_days_table')->update(['batch' => 1]);
        DB::table('migrations')->where('batch', '>', 1)->exists() || DB::table('migrations')->insert(['migration' => 'zz_dp_probe', 'batch' => 2]);
        $tasks->up();
        $this->assertSame(1, (int) DB::table('app_features')->where('slug', 'daily_tasks')->value('status'));

        // an owner's closed row is never touched, and the daily prize's row is not the add-on's
        DB::table('app_features')->where('slug', 'daily_tasks')->update(['status' => 0]);
        $tasks->up();
        $this->assertSame(0, (int) DB::table('app_features')->where('slug', 'daily_tasks')->value('status'));
        $this->assertSame(0, DB::table('app_features')->where('slug', 'daily_tasks')->count() - 1, 'one row, not two');
    }
}
