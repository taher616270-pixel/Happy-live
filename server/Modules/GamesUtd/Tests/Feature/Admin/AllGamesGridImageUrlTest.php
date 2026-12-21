<?php

namespace Modules\GamesUtd\Tests\Feature\Admin;

use App\Models\Admin;
use Modules\GamesUtd\Entities\AllGame;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * all_games.image holds a RELATIVE path. The grid must build its url with getImagePath(), like every other screen,
 * and not from the laravel-admin upload disk. The two disks point at different hosts here, the only case where the
 * difference shows.
 */
class AllGamesGridImageUrlTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const MEDIA_BASE = 'https://cdn.games-panel.test';

    public function test_the_games_grid_resolves_a_relative_image_path_against_the_media_disk(): void
    {
        $relative = $this->aGameWithARelativeImagePath();

        $html = $this->actingAs($this->gamesAdmin(), 'admin')
            ->get('/admin/all-games')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            self::MEDIA_BASE . '/' . $relative,
            $html,
            'the grid does not build the thumbnail from the media disk (getImagePath)'
        );
        $this->assertStringNotContainsString(
            'https://panel.games-panel.test/storage/' . $relative,
            $html,
            'the grid still resolves the path against the laravel-admin upload disk'
        );
    }

    public function test_the_detail_page_resolves_it_the_same_way(): void
    {
        $relative = $this->aGameWithARelativeImagePath();
        $id = DB::table('all_games')->where('image', $relative)->value('id');

        $html = $this->actingAs($this->gamesAdmin(), 'admin')
            ->get('/admin/all-games/' . $id)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(self::MEDIA_BASE . '/' . $relative, $html);
        $this->assertStringNotContainsString('https://panel.games-panel.test/storage/' . $relative, $html);
    }

    /** One enabled game with a relative image path, and two disks on different hosts. */
    private function aGameWithARelativeImagePath(): string
    {
        config([
            'filesystems.default'         => 's3',
            'filesystems.disks.s3.url'    => self::MEDIA_BASE,
            'admin.upload.disk'           => 'admin',
            'filesystems.disks.admin.url' => 'https://panel.games-panel.test/storage',
        ]);

        $relative = 'files/games_panel_' . uniqid() . '.webp';

        DB::table('all_games')->insert([
            'custom_id'  => 'games_panel-' . uniqid(),
            'name'       => 'Games panel',
            'name_en'    => 'Games panel',
            'image'      => $relative,
            'is_enable'  => 1,
            'type'       => AllGame::TYPE_UTD_GAMES,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $relative;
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
