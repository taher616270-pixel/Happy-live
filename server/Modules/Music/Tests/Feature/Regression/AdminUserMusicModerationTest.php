<?php

namespace Modules\Music\Tests\Feature\Regression;

use App\Helpers\Common;
use App\Models\Admin;
use Modules\Music\Entities\Music;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 2026-09-05, condition 1: "الحذف من اللوحة لازم يكون حقيقي وله أثر فوري
 * في التطبيق — مش صف بيتشال من جدول والملف باقي".
 *
 * Music is uploaded from the app by any authenticated user and was readable by
 * every client with no admin surface at all. UserMusicController is that
 * surface; these tests pin the two things that make it worth shipping:
 *
 *  1. its delete is a REAL delete — the row goes, the stored object goes, and
 *     the endpoint the app actually reads (GET /api/music/all) stops returning
 *     the track on the very next call;
 *  2. it is gated — browse-user-music for the page, delete-user-music for the
 *     removal, and an admin holding an unrelated permission gets neither.
 *
 * Plus the security case the page inherits from the feature: `music.url` is
 * written straight from the app's request body (MusicController@store validates
 * it as 'required' and nothing more), so it is attacker-controlled and must
 * never reach the filesystem unchecked.
 */
class AdminUserMusicModerationTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Needs the meow_qa_test MySQL schema (admin_permissions/admin_menu).');
        }

        foreach (['music', 'admin_users', 'admin_roles', 'admin_permissions'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing; provision meow_qa_test first.");
            }
        }
    }

    public function test_admin_delete_removes_the_row_the_file_and_the_app_api_listing(): void
    {
        $disk = Storage::fake(Common::webDisk());
        $disk->put('pre-sign/qa-track.mp3', 'audio-bytes');
        $disk->put('pre-sign/qa-cover.png', 'cover-bytes');

        $uploader = User::factory()->create();

        $music = Music::create([
            'user_id' => $uploader->id,
            'url'     => 'pre-sign/qa-track.mp3',
            'image'   => 'pre-sign/qa-cover.png',
            'name'    => 'QA-TRACK-' . uniqid(),
        ]);

        // Before: the app can see it. This is the read path the client uses,
        // not a query written for the test.
        $before = $this->getJson('api/music/all', $this->appAuthHeaders());
        $before->assertOk();
        $this->assertContains(
            $music->id,
            collect($before->json('data'))->pluck('id')->all(),
            'Precondition failed: the app API does not list the track this test is about to delete.'
        );

        $moderatorId = $this->makeEmployee('qa-music-mod', ['browse-user-music', 'delete-user-music']);

        $response = $this->actingAs(Admin::find($moderatorId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->delete('/admin/user-music/' . $music->id);

        $response->assertOk();
        $response->assertJson(['status' => true]);

        $this->assertSame(
            0,
            Music::where('id', $music->id)->count(),
            'The music row survived a delete the panel reported as successful.'
        );

        $disk->assertMissing('pre-sign/qa-track.mp3');
        $disk->assertMissing('pre-sign/qa-cover.png');

        // After: the same endpoint, a fresh app caller — the track is gone.
        $after = $this->getJson('api/music/all', $this->appAuthHeaders());
        $after->assertOk();
        $this->assertNotContains(
            $music->id,
            collect($after->json('data'))->pluck('id')->all(),
            'Deleted from the panel but still served to the app by GET /api/music/all.'
        );
    }

    public function test_batch_delete_removes_every_selected_track(): void
    {
        $disk = Storage::fake(Common::webDisk());
        $disk->put('pre-sign/qa-a.mp3', 'a');
        $disk->put('pre-sign/qa-b.mp3', 'b');

        $uploader = User::factory()->create();

        $a = Music::create(['user_id' => $uploader->id, 'url' => 'pre-sign/qa-a.mp3', 'name' => 'A']);
        $b = Music::create(['user_id' => $uploader->id, 'url' => 'pre-sign/qa-b.mp3', 'name' => 'B']);

        $moderatorId = $this->makeEmployee('qa-music-batch', ['browse-user-music', 'delete-user-music']);

        // The grid's row selector submits a comma-joined id list, which is the
        // shape a single-id-only destroy() would silently mangle.
        $this->actingAs(Admin::find($moderatorId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->delete('/admin/user-music/' . $a->id . ',' . $b->id)
            ->assertOk();

        $this->assertSame(0, Music::whereIn('id', [$a->id, $b->id])->count());
        $disk->assertMissing('pre-sign/qa-a.mp3');
        $disk->assertMissing('pre-sign/qa-b.mp3');
    }

    public function test_index_rejects_an_admin_without_browse_user_music(): void
    {
        $lowPrivId = $this->makeEmployee('qa-music-nobrowse', ['edit-users']);

        $this->actingAs(Admin::find($lowPrivId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/admin/user-music')
            ->assertForbidden();
    }

    public function test_index_is_reachable_for_an_admin_holding_browse_user_music(): void
    {
        $viewerId = $this->makeEmployee('qa-music-browse', ['browse-user-music']);

        $this->actingAs(Admin::find($viewerId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/admin/user-music')
            ->assertOk();
    }

    public function test_destroy_rejects_an_admin_without_delete_user_music_and_keeps_the_row(): void
    {
        $disk = Storage::fake(Common::webDisk());
        $disk->put('pre-sign/qa-keep.mp3', 'keep');

        $music = Music::create([
            'user_id' => User::factory()->create()->id,
            'url'     => 'pre-sign/qa-keep.mp3',
            'name'    => 'KEEP',
        ]);

        // Holds browse (can read the page) but NOT delete: the classic
        // "read-only moderator quietly gets a working delete button" gap.
        $viewerId = $this->makeEmployee('qa-music-nodelete', ['browse-user-music']);

        $this->actingAs(Admin::find($viewerId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->delete('/admin/user-music/' . $music->id)
            ->assertForbidden();

        $this->assertSame(1, Music::where('id', $music->id)->count());
        $disk->assertExists('pre-sign/qa-keep.mp3');
    }

    public function test_destroy_never_deletes_a_path_outside_the_media_tree(): void
    {
        $disk = Storage::fake(Common::webDisk());
        $disk->put('keep-me.env', 'secret');

        // `url` comes from the app's request body unvalidated, so a hostile
        // value is reachable by anyone who can upload music.
        $music = Music::create([
            'user_id' => User::factory()->create()->id,
            'url'     => '../../keep-me.env',
            'image'   => '/keep-me.env',
            'name'    => 'TRAVERSAL',
        ]);

        $moderatorId = $this->makeEmployee('qa-music-traversal', ['browse-user-music', 'delete-user-music']);

        $this->actingAs(Admin::find($moderatorId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->delete('/admin/user-music/' . $music->id)
            ->assertOk();

        // The row still goes (moderation must not be blockable by a crafted
        // path) but nothing outside the media tree is touched.
        $this->assertSame(0, Music::where('id', $music->id)->count());
        $disk->assertExists('keep-me.env');
    }

    public function test_the_page_is_wired_into_the_sidebar_with_its_gate(): void
    {
        // the row is the music feature's (slots.panel_menu): a server plants it when the feature is installed
        $leaf = \Tests\Support\FeatureMenu::leaf('user-music');

        $this->assertNotNull($leaf, 'user-music is in no feature.json panel_menu: the page exists but nobody can reach it.');
        $this->assertSame('browse-user-music', $leaf['permission']);
        $this->assertSame('Music', $leaf['section']);
    }

    /**
     * A real Sanctum bearer for a throwaway app user.
     *
     * Sanctum::actingAs() is not enough here: CheckLatestToken (single-device
     * login) rejects any request whose user has no resolvable newest token, so
     * the fake-guard shortcut 401s on every /api route this app serves.
     */
    private function appAuthHeaders(): array
    {
        $token = User::factory()->create()->createToken('qa-music')->plainTextToken;

        return ['Authorization' => 'Bearer ' . $token];
    }

    private function makeEmployee(string $tag, array $permissionSlugs): int
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => $tag . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-' . $tag,
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId($tag . '-' . $suffix, ['name' => 'QA ' . $tag]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissionSlugs as $slug) {
            DB::table('admin_role_permissions')->insert([
                'role_id'       => $roleId,
                'permission_id' => $this->reusePermissionId($slug),
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }

        return (int) $adminId;
    }

    private function reusePermissionId(string $slug): int
    {
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('admin_permissions')->insertGetId([
            'name'        => $slug,
            'slug'        => $slug,
            'http_method' => '',
            'http_path'   => '',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }
}
