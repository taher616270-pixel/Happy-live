<?php

namespace Modules\GamesUtd\Tests\Feature\Admin;

use App\Models\Admin;
use Modules\GamesUtd\Entities\AllGame;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The type column of the catalogue shows the provider as a studio, read from provider_code. Any stored type, and a
 * code the catalogue does not know, say «Games studio», and the stored text never reaches the page.
 */
class GameTypeColumnTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    public function test_every_utd_row_shows_a_studio_whatever_type_it_is_stored_with(): void
    {
        $names = [];
        foreach ([0, 1, 2, AllGame::TYPE_UTD_GAMES, 4] as $i => $type) {
            $names[$i] = 'W102b type probe ' . $i;
            DB::table('all_games')->insert([
                'custom_id' => 'qa-' . $i . '-' . uniqid(), 'name' => $names[$i], 'name_en' => $names[$i], 'image' => 'files/qa.webp',
                'is_enable' => 1, 'type' => $type, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $other = 'W102b other provider probe';
        DB::table('all_games')->insert([
            'custom_id' => 'qa-other-' . uniqid(), 'name' => $other, 'name_en' => $other, 'image' => 'files/qa.webp',
            'is_enable' => 1, 'type' => AllGame::TYPE_UTD_GAMES, 'provider_code' => '<b>later_co</b>', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = $this->actingAs($this->gamesAdmin(), 'admin')->get('/admin/all-games')->assertOk()->getContent();

        foreach ($names as $i => $name) {
            $this->assertSame('utd', DB::table('all_games')->where('name', $name)->value('provider_code'), 'the row takes the default provider code');
            $this->assertSame(1, preg_match('#<tr[^>]*>(?:(?!</tr>).)*' . preg_quote($name, '#') . '(?:(?!</tr>).)*</tr>#s', $html, $row), "the row {$name} is not in the grid");
            $this->assertStringContainsString('Games studio', $row[0], "the row {$name} (stored type {$i}) does not show its studio");
            $this->assertStringNotContainsString('Quantum', $row[0], "the row {$name} names the provider");
        }

        $this->assertSame(1, preg_match('#<tr[^>]*>(?:(?!</tr>).)*' . preg_quote($other, '#') . '(?:(?!</tr>).)*</tr>#s', $html, $row), 'the other provider row is not in the grid');
        $this->assertStringNotContainsString('later_co', $row[0], 'a code the catalogue does not know never shows as stored');
    }

    /**
     * An employee with the two permissions the pages check (browse-games, show-games). A refusal would end in
     * Pjax::respond(), which calls exit and kills the PHPUnit process.
     */
    private function gamesAdmin(): Admin
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'games-panel-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'panel admin',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('games-panel-' . $suffix, ['name' => 'Games panel']);

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['browse-games', 'show-games'] as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            $this->assertNotNull($permissionId, "admin_permissions has no row for {$slug}");

            DB::table('admin_role_permissions')->insert([
                'role_id'       => $roleId,
                'permission_id' => (int) $permissionId,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }

        Admin::flushAllCachedPermissions();

        return Admin::find($adminId);
    }
}
