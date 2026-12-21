<?php

namespace Modules\GamesUtd\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\AllGame;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The JSON import takes type 3 only. Any other type is refused with a message and nothing is written. */
class ImportJsonOnlyUtdGamesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function payload(string $id, array $extra = []): array
    {
        return $extra + [
            'json_data' => json_encode([['gameId' => $id, 'name' => 'Import ' . $id, 'full_url' => 'https://games.invalid/' . $id]]),
        ];
    }

    public function test_an_import_with_the_webview_type_is_refused_and_writes_nothing(): void
    {
        $id = 'imp-' . uniqid();

        $this->actingAs($this->editor(), 'admin')
            ->post('/admin/all-games/import-json', $this->payload($id, ['game_type' => 2]))
            ->assertRedirect();

        $this->assertSame(0, DB::table('all_games')->where('custom_id', $id)->count());
    }

    public function test_an_import_with_any_other_type_is_refused_too(): void
    {
        $id = 'imp-' . uniqid();

        $this->actingAs($this->editor(), 'admin')
            ->post('/admin/all-games/import-json', $this->payload($id, ['game_type' => 4]))
            ->assertRedirect();

        $this->assertSame(0, DB::table('all_games')->where('custom_id', $id)->count());
    }

    public function test_an_import_with_the_utd_games_type_or_none_is_stored_as_type_3(): void
    {
        $withType = 'imp-' . uniqid();
        $without = 'imp-' . uniqid();
        $admin = $this->editor();

        $this->actingAs($admin, 'admin')->post('/admin/all-games/import-json', $this->payload($withType, ['game_type' => 3]))->assertRedirect();
        $this->actingAs($admin, 'admin')->post('/admin/all-games/import-json', $this->payload($without))->assertRedirect();

        $this->assertSame(AllGame::TYPE_UTD_GAMES, (int) DB::table('all_games')->where('custom_id', $withType)->value('type'));
        $this->assertSame(AllGame::TYPE_UTD_GAMES, (int) DB::table('all_games')->where('custom_id', $without)->value('type'));
    }

    public function test_the_webview_constant_is_gone(): void
    {
        $this->assertFalse(defined(AllGame::class . '::TYPE_WEBVIEW'));
    }

    private function editor(): Admin
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'      => 'import-utd-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'import',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('import-utd-' . $suffix, ['name' => 'Import UTD']);

        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);

        foreach (['edit-games'] as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            $this->assertNotNull($permissionId, "admin_permissions has no row for {$slug}");
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => (int) $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        Admin::flushAllCachedPermissions();

        return Admin::find($adminId);
    }
}
