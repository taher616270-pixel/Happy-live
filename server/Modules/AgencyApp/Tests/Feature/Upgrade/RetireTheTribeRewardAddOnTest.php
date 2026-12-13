<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Upgrade;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Database\UpgradeTasks\RetireTheTribeRewardAddOn;
use Tests\TestCase;

/**
 * Owner 11-24: the old tribe rewards add-on is removed (the agency prizes are the ranking's). On a server that had it, the agencies upgrade closes its
 * app_features row (never deletes it), switches TribeReward off in modules_statuses.json, and takes out its menu row (Tribe Periods) with the links of
 * roles to it and the add-on's panel records, once. The section the row sat in (Other) is not the add-on's and stays, with every other row in it. The
 * add-on's tables and rows are not touched.
 */
final class RetireTheTribeRewardAddOnTest extends TestCase
{
    use DatabaseTransactions;

    private const LONG_AGO = '2026-01-01 00:00:00';

    private string $statusesFile = '';

    private mixed $statusesWas = null;

    private string $realStatusesBefore = '';

    protected function setUp(): void
    {
        parent::setUp();
        $real = base_path('modules_statuses.json');
        $this->realStatusesBefore = is_file($real) ? (string) hash_file('sha256', $real) : '';
        $this->statusesFile = storage_path('framework/testing-tribe-statuses-' . bin2hex(random_bytes(4)) . '.json');
        @mkdir(dirname($this->statusesFile), 0777, true);
        file_put_contents($this->statusesFile, json_encode(['AgencyApp' => true, 'TribeReward' => true, 'Chat' => false]));
        $this->statusesWas = config('modules.activators.file.statuses-file');
        config(['modules.activators.file.statuses-file' => $this->statusesFile]);
        DB::table('app_features')->where('slug', RetireTheTribeRewardAddOn::SLUG)->delete();
        // the add-on's menu row is planted by the cases that need it (a server that had it); none of a seeded test database stays
        DB::table('admin_menu')->whereIn('uri', RetireTheTribeRewardAddOn::MENU_URIS)->delete();
        DB::table('feature_panel_rows')->where('feature_slug', RetireTheTribeRewardAddOn::SLUG)->delete();
    }

    protected function tearDown(): void
    {
        config(['modules.activators.file.statuses-file' => $this->statusesWas]);
        @unlink($this->statusesFile);
        $real = base_path('modules_statuses.json');
        $this->assertSame($this->realStatusesBefore, is_file($real) ? (string) hash_file('sha256', $real) : '', 'the test changed the real modules_statuses.json');
        parent::tearDown();
    }

    private function switchRow(int $status): void
    {
        DB::table('app_features')->insert(['name' => 'Tribe Reward', 'slug' => RetireTheTribeRewardAddOn::SLUG, 'status' => $status, 'created_at' => self::LONG_AGO, 'updated_at' => self::LONG_AGO]);
    }

    private function row(): ?object
    {
        return DB::table('app_features')->where('slug', RetireTheTribeRewardAddOn::SLUG)->first();
    }

    private function statuses(): array
    {
        return json_decode((string) file_get_contents($this->statusesFile), true);
    }

    /**
     * The menu as the add-on left it on a server that had it: its leaf (Tribe Periods) in the section Other beside a row of another feature, a role
     * linked to each, and the add-on's records (its menu row and a permission).
     *
     * @return array{section: int, leaf: int, other: int}
     */
    private function plantTheOldMenu(): array
    {
        $section = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 9200, 'title' => 'Other', 'icon' => 'fa-question-circle', 'uri' => null]);
        $leaf = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $section, 'order' => 9201, 'title' => 'Tribe Periods', 'icon' => '•', 'uri' => 'tribe_periods']);
        // a real page of another feature that sits in Other on the servers (the ranking prizes)
        $other = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $section, 'order' => 9202, 'title' => 'Ranking Types', 'icon' => '•', 'uri' => 'ranking-types']);
        foreach ([$section, $leaf, $other] as $id) {
            DB::table('admin_role_menu')->insert(['role_id' => 1, 'menu_id' => $id]);
        }
        DB::table('feature_panel_rows')->updateOrInsert(['feature_slug' => RetireTheTribeRewardAddOn::SLUG, 'kind' => 'menu', 'ref_key' => 'tribe_periods'], ['ref_id' => $leaf, 'created_at' => now()]);
        DB::table('feature_panel_rows')->updateOrInsert(['feature_slug' => RetireTheTribeRewardAddOn::SLUG, 'kind' => 'permission', 'ref_key' => 'browse-tribe-periods'], ['ref_id' => null, 'created_at' => now()]);

        return ['section' => $section, 'leaf' => $leaf, 'other' => $other];
    }

    /** @return list<array<string, mixed>> every menu row but these */
    private function menuBut(array $ids): array
    {
        return DB::table('admin_menu')->whereNotIn('id', $ids)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    }

    public function test_the_row_is_closed_never_deleted_the_module_switched_off_and_its_menu_row_goes_once(): void
    {
        $this->switchRow(1);
        $menu = $this->plantTheOldMenu();
        $others = DB::table('app_features')->where('slug', '!=', RetireTheTribeRewardAddOn::SLUG)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $rest = $this->menuBut([$menu['leaf']]);
        $otherRecords = DB::table('feature_panel_rows')->where('feature_slug', '!=', RetireTheTribeRewardAddOn::SLUG)->count();

        $this->assertSame(3, (new RetireTheTribeRewardAddOn())->run(), 'the row, the switch file entry and the menu row');

        $this->assertSame(0, (int) $this->row()->status);
        $this->assertSame(1, DB::table('app_features')->where('slug', RetireTheTribeRewardAddOn::SLUG)->count(), 'closed, never deleted');
        $this->assertSame(['AgencyApp' => true, 'TribeReward' => false, 'Chat' => false], $this->statuses(), 'only the entry of the folder that is gone changes');
        $this->assertSame($others, DB::table('app_features')->where('slug', '!=', RetireTheTribeRewardAddOn::SLUG)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(), 'no other switch is touched');

        $this->assertFalse(DB::table('admin_menu')->where('id', $menu['leaf'])->exists());
        $this->assertFalse(DB::table('admin_role_menu')->where('menu_id', $menu['leaf'])->exists(), 'no role is left linked to a row that is gone');
        $this->assertSame(0, DB::table('feature_panel_rows')->where('feature_slug', RetireTheTribeRewardAddOn::SLUG)->count(), 'the add-on keeps no panel record');
        $this->assertSame($otherRecords, DB::table('feature_panel_rows')->where('feature_slug', '!=', RetireTheTribeRewardAddOn::SLUG)->count(), 'no record of another feature goes');
        $this->assertSame($rest, $this->menuBut([$menu['leaf']]), 'the section Other, the ranking page in it and every other row stay');
        $this->assertSame(2, DB::table('admin_role_menu')->whereIn('menu_id', [$menu['section'], $menu['other']])->count(), 'their role links stay');

        $this->assertSame(0, (new RetireTheTribeRewardAddOn())->run(), 'a second run finds nothing');
    }

    public function test_a_row_the_owner_had_already_closed_is_not_written_over(): void
    {
        $this->switchRow(0);

        $this->assertSame(1, (new RetireTheTribeRewardAddOn())->run(), 'the switch file entry only');
        $this->assertSame(self::LONG_AGO, (string) $this->row()->updated_at);
        $this->assertFalse($this->statuses()['TribeReward']);
    }

    public function test_a_server_that_never_had_the_add_on_has_nothing_to_close(): void
    {
        file_put_contents($this->statusesFile, json_encode(['AgencyApp' => true]));

        $this->assertSame(0, (new RetireTheTribeRewardAddOn())->run());
        $this->assertNull($this->row());
        $this->assertSame(['AgencyApp' => true], $this->statuses());
    }

    /**
     * Gamal's review: the old tables are kept with their rows on the servers that had the add-on (no DROP, nothing deleted). The test database has no
     * table of the add-on any more (its migrations are retired), so the four tables are made here as TEMPORARY tables (MySQL commits nothing for
     * them, the test's transaction stays whole, and they shadow a real table of the same name on this connection), with one row each.
     */
    public function test_the_old_tables_and_their_rows_are_not_touched(): void
    {
        $tables = [
            'tribe_periods' => 'start_date DATETIME NULL, end_date DATETIME NULL',
            'tribe_tops' => 'tribe_period_id BIGINT UNSIGNED NULL, min INT NULL, max INT NULL',
            'tribe_rewards' => "tribe_top_id BIGINT UNSIGNED NULL, type VARCHAR(32) NULL, target_type VARCHAR(32) NULL, target VARCHAR(191) NULL, quantity INT NULL, expire_days INT NULL",
            'agency_rewards' => 'agency_id BIGINT NULL, type VARCHAR(32) NULL, target_type VARCHAR(32) NULL, target VARCHAR(191) NULL, quantity INT NULL, available_quantity INT NULL, expire_days INT NULL, expire_at DATETIME NULL',
        ];
        try {
            foreach ($tables as $table => $columns) {
                DB::statement("CREATE TEMPORARY TABLE `{$table}` (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, {$columns}, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL)");
                DB::table($table)->insert(['created_at' => self::LONG_AGO, 'updated_at' => self::LONG_AGO]);
            }
            $before = array_map(fn (string $table) => DB::table($table)->get()->map(fn ($r) => (array) $r)->all(), array_combine(array_keys($tables), array_keys($tables)));
            $this->switchRow(1);
            $menu = $this->plantTheOldMenu();

            $this->assertSame(3, (new RetireTheTribeRewardAddOn())->run(), 'the row, the switch file entry and the menu row');

            $this->assertFalse(DB::table('admin_menu')->where('id', $menu['leaf'])->exists(), 'control: the task did run');
            foreach (array_keys($tables) as $table) {
                $this->assertSame($before[$table], DB::table($table)->get()->map(fn ($r) => (array) $r)->all(), "{$table}: the old rows stay as they are");
            }
        } finally {
            foreach (array_keys($tables) as $table) {
                DB::statement("DROP TEMPORARY TABLE IF EXISTS `{$table}`");
            }
        }
    }
}
