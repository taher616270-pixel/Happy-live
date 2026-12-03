<?php

namespace Tests\Feature\Migrations;

use App\Features\PanelMenuGate;
use Database\Seeders\AdminMenuRebuildSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 2026_11_13_120000_claim_the_legacy_parked_menu_rows_for_their_features: menu rows parked by the base migration of 2026-08-29 (no
 * permission, no owner) made AdminMenuRebuildSeeder::assertMenuIntegrity refuse the seed while their modules are off. The migration records
 * each as its feature's: the sidebar hides it while the module is off, the seeder passes, nothing is deleted and no permission is touched.
 */
class ClaimTheLegacyParkedMenuRowsTest extends TestCase
{
    use DatabaseTransactions;

    private const ROWS = [
        'milestones' => ['milestones', 'Milestones'],
        'ranking-types' => ['ranking_rewards', 'RankingReward'],
        'winner-rankings' => ['ranking_rewards', 'RankingReward'],
        'user-history-rewards' => ['role_rewards', 'RoleRewards'],
    ];

    /** @var array<string,int> uri => admin_menu id */
    private array $ids = [];

    private string $statuses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->statuses = sys_get_temp_dir() . '/qa-parked-statuses-' . uniqid() . '.json';
        $uris = array_keys(self::ROWS);
        DB::table('feature_panel_rows')->where('kind', 'menu')->whereIn('ref_key', $uris)->delete();
        DB::table('admin_menu')->whereIn('uri', $uris)->delete();
        $parent = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 99, 'title' => 'Parked', 'icon' => 'fa-x', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($uris as $i => $uri) {
            $this->ids[$uri] = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $parent, 'order' => $i + 1, 'title' => 'Parked ' . $uri, 'icon' => '•', 'uri' => $uri, 'permission' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    protected function tearDown(): void
    {
        @unlink($this->statuses);
        parent::tearDown();
    }

    private function migrate(): void
    {
        (require base_path('database/migrations/2026_11_13_120000_claim_the_legacy_parked_menu_rows_for_their_features.php'))->up();
    }

    private function seederMessage(): ?string
    {
        try {
            (new AdminMenuRebuildSeeder())->run();
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }

        return null;
    }

    private function gate(bool $modulesOn): PanelMenuGate
    {
        file_put_contents($this->statuses, json_encode(array_fill_keys(array_column(self::ROWS, 1), $modulesOn)));

        return new PanelMenuGate(base_path('Modules'), $this->statuses);
    }

    public function test_before_the_migration_the_seeder_refuses_the_parked_rows(): void
    {
        $message = $this->seederMessage();

        $this->assertNotNull($message, 'the parked rows with no owner are refused');
        foreach (array_keys(self::ROWS) as $uri) {
            $this->assertStringContainsString($uri, $message);
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_after_the_migration_the_seeder_passes_the_rows_stay_and_the_sidebar_hides_them_until_the_module_is_on(): void
    {
        $this->migrate();

        $this->assertNull($this->seederMessage(), 'the seeder passes');

        foreach (self::ROWS as $uri => [$slug]) {
            $row = DB::table('admin_menu')->where('uri', $uri)->first();
            $this->assertNotNull($row, "{$uri} is still in admin_menu");
            $this->assertSame($this->ids[$uri], (int) $row->id);
            $this->assertTrue($row->permission === null || $row->permission === '', "{$uri} permission is untouched");
            $recorded = DB::table('feature_panel_rows')->where(['kind' => 'menu', 'ref_key' => $uri])->get();
            $this->assertCount(1, $recorded);
            $this->assertSame($slug, $recorded[0]->feature_slug);
            $this->assertSame($this->ids[$uri], (int) $recorded[0]->ref_id);
        }

        // the gate reads the switch file when asked, so each answer is read before the file changes
        $off = $this->gate(false);
        $hiddenOff = array_map(fn (int $id, string $uri) => $off->hides(['id' => $id, 'uri' => $uri, 'title' => 'x']), $this->ids, array_keys($this->ids));
        $on = $this->gate(true);
        $hiddenOn = array_map(fn (int $id, string $uri) => $on->hides(['id' => $id, 'uri' => $uri, 'title' => 'x']), $this->ids, array_keys($this->ids));

        $this->assertSame([true, true, true, true], $hiddenOff, 'hidden while their modules are off');
        $this->assertSame([false, false, false, false], $hiddenOn, 'shown once their modules are on');
    }

    public function test_it_is_idempotent_and_skips_what_is_not_there(): void
    {
        $this->migrate();
        $this->migrate();
        $this->assertSame(4, DB::table('feature_panel_rows')->where('kind', 'menu')->whereIn('ref_key', array_keys(self::ROWS))->count());

        DB::table('feature_panel_rows')->where('kind', 'menu')->whereIn('ref_key', array_keys(self::ROWS))->delete();
        DB::table('admin_menu')->where('uri', 'milestones')->delete();
        $this->migrate();
        $this->assertSame(3, DB::table('feature_panel_rows')->where('kind', 'menu')->whereIn('ref_key', array_keys(self::ROWS))->count());
        $this->assertFalse(DB::table('feature_panel_rows')->where('ref_key', 'milestones')->exists());
    }

    public function test_control_the_guard_still_refuses_a_row_that_is_not_on_the_map(): void
    {
        $this->migrate();
        DB::table('admin_menu')->insert(['parent_id' => DB::table('admin_menu')->where('uri', 'milestones')->value('parent_id'), 'order' => 50, 'title' => 'Stray', 'icon' => '•', 'uri' => 'qa-stray-page', 'permission' => null, 'created_at' => now(), 'updated_at' => now()]);

        $message = $this->seederMessage();

        $this->assertNotNull($message);
        $this->assertStringContainsString('qa-stray-page', $message);
        $this->assertStringNotContainsString('milestones', $message);
    }
}
