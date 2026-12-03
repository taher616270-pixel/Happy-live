<?php

namespace Modules\Ranking\Tests\Feature;

use App\Support\AppIcons;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Ranking > Podium frames: the page of the ranking feature (not the base's App icons page) where the admin changes the first three places of each board.
 * One row for each board with three slots; a picture is kept only with the ratio of its place; only the frames of this feature can be written through
 * it; a person without the feature's permission is refused.
 */
class RankingFramesPageTest extends TestCase
{
    use DatabaseTransactions, IsolatesAppSettingsFile, ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->backupAppSettingsFiles((string) json_encode(['colors_updated_at' => 1793280987, 'icons_updated_at' => 1793280987]));
        AppIcons::flush();
    }

    protected function tearDown(): void
    {
        AppIcons::flush();
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function admin(bool $withRole = true): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-frames-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($withRole) {
            DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private static function webp(int $w, int $h): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagewebp($im);
        $path = tempnam(sys_get_temp_dir(), 'frm');
        file_put_contents($path, (string) ob_get_clean());

        return new UploadedFile($path, 'frame.webp', 'image/webp', null, true);
    }

    private function send(string $uri, array $data, ?Admin $as = null)
    {
        return $this->actingAs($as ?? $this->admin(), 'admin')->post('/admin/' . $uri, $data);
    }

    public function test_the_page_shows_one_row_for_each_board_with_three_slots_and_its_hints(): void
    {
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/ranking-frames')->assertOk()->getContent();

        $this->assertSame(4, substr_count($html, 'data-frames-row='));
        foreach (['wealth', 'charm', 'games', 'lucky'] as $board) {
            $this->assertStringContainsString("data-frames-row=\"ranking::app_icons.row_{$board}\"", $html);
        }
        foreach (['wealth', 'charm', 'games', 'lucky'] as $board) {
            foreach (['first', 'second', 'third'] as $place) {
                $this->assertStringContainsString('name="icons[ranking.frame.' . $board . '.' . $place . ']"', $html);
            }
        }
        $this->assertSame(12, substr_count($html, 'name="icons[ranking.frame.'));
        foreach (['wealth', 'charm', 'games', 'lucky'] as $board) {
            $this->assertStringContainsString('name="icons[ranking.background.' . $board . ']"', $html, 'a background slot for each board');
        }
        $this->assertSame(4, substr_count($html, 'name="icons[ranking.background.'));
        $this->assertStringContainsString('15:8', $html);
        $this->assertStringContainsString('9:8', $html);
        $this->assertStringNotContainsString('name="icons[base.', $html, 'the page holds this feature\'s frames only');
    }

    public function test_a_picture_with_the_ratio_is_kept_and_a_wrong_one_is_refused_and_not_kept(): void
    {
        $this->send('ranking-frames/update', ['icons' => [
            'ranking.frame.wealth.first' => self::webp(750, 400),
            'ranking.frame.wealth.second' => self::webp(750, 400),
        ]])->assertRedirect();

        AppIcons::flush();
        $urls = AppIcons::urls();
        $this->assertArrayHasKey('ranking.frame.wealth.first', $urls, 'the right ratio is kept');
        $this->assertArrayNotHasKey('ranking.frame.wealth.second', $urls, '750:400 is not the ratio of the second place: refused');
    }

    public function test_a_background_is_written_through_the_page_with_its_ratio_only(): void
    {
        $this->send('ranking-frames/update', ['icons' => [
            'ranking.background.lucky' => self::webp(600, 1300),
            'ranking.background.wealth' => self::webp(750, 400),
        ]])->assertRedirect();
        AppIcons::flush();
        $this->assertArrayHasKey('ranking.background.lucky', AppIcons::urls());
        $this->assertArrayNotHasKey('ranking.background.wealth', AppIcons::urls());
    }

    public function test_only_the_frames_of_the_ranking_can_be_written_through_this_page(): void
    {
        $this->send('ranking-frames/update', ['icons' => [
            'base.nav.slot_1.active' => self::webp(192, 192),
            'ranking.header.ranking' => self::webp(192, 192),
        ]])->assertRedirect();

        $this->assertSame(0, DB::table('app_icons')->count());
    }

    public function test_the_default_brings_the_bundled_frame_back_and_only_for_a_frame(): void
    {
        $this->send('ranking-frames/update', ['icons' => ['ranking.frame.games.third' => self::webp(450, 400)]]);
        $this->assertSame(1, DB::table('app_icons')->where('key', 'ranking.frame.games.third')->count());

        $this->send('ranking-frames/reset', ['key' => 'base.nav.slot_1.active'])->assertNotFound();
        $this->send('ranking-frames/reset', ['key' => 'ranking.frame.games.third'])->assertRedirect();
        $this->assertSame(0, DB::table('app_icons')->where('key', 'ranking.frame.games.third')->count());
    }

    /** the controller itself: the denied page of the panel ends the process inside a request, which a test cannot survive */
    public function test_a_person_without_the_permission_cannot_write_or_reset(): void
    {
        $this->send('ranking-frames/update', ['icons' => ['ranking.frame.charm.second' => self::webp(450, 400)]])->assertRedirect();
        $this->app['auth']->forgetGuards();
        $rows = DB::table('app_icons')->count();
        $this->assertSame(1, $rows);

        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-viewer-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $slug = 'viewer-' . uniqid();
        $roleId = (int) DB::table('admin_roles')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::findOrFail($id), 'admin');

        foreach (['update' => ['icons' => ['ranking.frame.charm.first' => self::webp(750, 400)]], 'reset' => ['key' => 'ranking.frame.charm.second']] as $action => $data) {
            $files = $action === 'update' ? ['icons' => $data['icons']] : [];
            $request = \Illuminate\Http\Request::create('/admin/ranking-frames/' . $action, 'POST', $action === 'reset' ? $data : [], [], $files);
            try {
                app(\Modules\Ranking\Http\Controllers\RankingFramesController::class)->{$action}($request);
                $this->fail("the controller let a person without ranking.frames.manage through ({$action})");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertSame($rows, DB::table('app_icons')->count(), 'nothing written, nothing reset');
    }

    /** an admin whose role holds exactly these permissions (a row is made for a slug the test database does not have) */
    private function holderOf(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-holder-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $slug = 'holder-' . uniqid();
        $roleId = (int) DB::table('admin_roles')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $permission) {
            $permissionId = DB::table('admin_permissions')->where('slug', $permission)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $permission, 'slug' => $permission, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function update(Admin $as, string $key)
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($as, 'admin');
        $request = \Illuminate\Http\Request::create('/admin/ranking-frames/update', 'POST', [], [], ['icons' => [$key => self::webp(750, 400)]]);

        return app(\Modules\Ranking\Http\Controllers\RankingFramesController::class)->update($request);
    }

    public function test_the_permission_of_the_page_is_its_own_not_the_settings_permission(): void
    {
        // who may edit the settings but not the frames is refused, and nothing is written
        try {
            $this->update($this->holderOf(['edit-settings']), 'ranking.frame.wealth.first');
            $this->fail('a holder of edit-settings only changed the podium frames');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame(0, DB::table('app_icons')->count());

        // who holds the frames permission only is let in
        $this->update($this->holderOf(['ranking.frames.manage']), 'ranking.frame.wealth.first');
        $this->assertSame(1, DB::table('app_icons')->where('key', 'ranking.frame.wealth.first')->count());
    }
}
