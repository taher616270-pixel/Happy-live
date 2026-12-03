<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The winners-page permission says level rewards history, not room level history (2026-11-05). */
final class LevelRewardsHistoryPermissionNameTest extends TestCase
{
    use DatabaseTransactions;

    private function run2(): void
    {
        $m = require base_path('Modules/Levels/Database/Migrations/2026_11_05_200000_name_the_level_rewards_history_permission.php');
        $m->up();
        $m->up();
    }

    private function row(string $name): int
    {
        DB::table('admin_permissions')->whereIn('slug', ['browse-level-rewards-history'])->delete();
        DB::table('admin_permissions')->whereIn('name', ['Browse room level history', 'Browse level rewards history'])->delete();

        return DB::table('admin_permissions')->insertGetId(['name' => $name, 'slug' => 'browse-level-rewards-history', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_old_name_becomes_the_new_one_on_the_same_row_and_nothing_else_changes(): void
    {
        $id = $this->row('Browse room level history');
        $other = DB::table('admin_permissions')->insertGetId(['name' => 'qa other perm', 'slug' => 'qa-other-perm', 'created_at' => now(), 'updated_at' => now()]);

        $this->run2();

        $this->assertSame('Browse level rewards history', DB::table('admin_permissions')->where('id', $id)->value('name'));
        $this->assertSame('browse-level-rewards-history', DB::table('admin_permissions')->where('id', $id)->value('slug'));
        $this->assertSame('qa other perm', DB::table('admin_permissions')->where('id', $other)->value('name'));
    }

    public function test_a_name_an_admin_chose_is_left_alone(): void
    {
        $id = $this->row('My own title');

        $this->run2();

        $this->assertSame('My own title', DB::table('admin_permissions')->where('id', $id)->value('name'));
    }

    public function test_the_feature_declares_the_new_name(): void
    {
        $json = json_decode((string) file_get_contents(base_path('Modules/Levels/feature.json')), true);
        $perm = collect($json['slots']['panel_permissions'] ?? [])->firstWhere('key', 'browse-level-rewards-history');

        $this->assertSame('levels::feature.permission_browse_level_rewards_history', $perm['name'] ?? null);
        $this->assertSame('Browse level rewards history', __($perm['name'], [], 'en'));
    }
}
