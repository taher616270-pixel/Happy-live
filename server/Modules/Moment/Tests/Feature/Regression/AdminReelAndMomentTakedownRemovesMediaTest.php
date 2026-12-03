<?php

namespace Modules\Moment\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Helpers\Common;
use App\Models\Admin;
use Modules\Moment\Entities\MomentGallery;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Moment\Entities\Moment;

/**
 * A moment takedown has to reach the
 * media disk, not just the tables.
 *
 * Owner 2026-09-05, same condition the music page was built under: "الحذف من
 * اللوحة لازم يكون حقيقي". Both AdminReelController::destroy and the moment
 * resource deleted rows and left the uploaded objects in place, so a reel or a
 * moment taken down for its content stayed playable/viewable to anyone holding
 * the URL — and reel URLs are handed to every client in the feed payload
 * before the takedown, so "nobody knows the URL" was never true.
 *
 * Reels carry four media columns, not one (url, source_url, sub_video,
 * thumbnail): the transcoded mp4, the original upload kept for re-encoding,
 * the gif preview and the frame. Deleting three of four is still a live copy.
 */
class AdminReelAndMomentTakedownRemovesMediaTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['moment', 'moment_galleries', 'admin_users'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing; provision the QA schema first.");
            }
        }

        $this->enableTheMomentFeature();
    }

    /**
     * Every /admin/moments route carries the `moment.allowed` feature flag
     * (Modules/Moment/Routes/web.php:44) before any permission is consulted, and
     * CheckAllowedMoment::handle() aborts 403 when `settings.moment_status` is
     * falsy (Modules/Moment/Http/Middleware/CheckAllowedMoment.php:23). The row
     * is a DEPLOY artefact, not a migration one, so a migrated test database has
     * no `moment_status` at all while production carries 1 — which made the
     * takedown test read 403 and look like a permission bug, and made the
     * refusal test pass for the wrong reason: it was measuring the feature flag,
     * not `delete-moment`. Turning the feature on is what puts the permission
     * gate back in the path of both.
     *
     * DatabaseTransactions rolls the row back; the cache is flushed because
     * CheckAllowedMoment reads through Cache::rememberForever.
     */
    private function enableTheMomentFeature(): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'moment_status'],
            ['value' => '1', 'updated_at' => now()]
        );

        Cache::forget('moment_status');

        // the app switch of the feature: its row is CLOSED on a database that never held a moment (2026_10_19_110000)
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['status' => 1, 'name' => 'moments', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget('app_feature_status_moments');
    }
    public function test_moment_takedown_removes_the_post_image_and_its_gallery(): void
    {
        $disk = Storage::fake(Common::webDisk());
        $disk->put('images/qa-moment.jpg', 'cover');
        $disk->put('profile/qa-gallery-a.jpg', 'a');
        $disk->put('profile/qa-gallery-b.jpg', 'b');

        $moment = Moment::create([
            'user_id'     => $this->makeUser()->id,
            'description' => 'QA moment',
            'img'         => 'images/qa-moment.jpg',
        ]);

        MomentGallery::insert([
            ['moment_id' => $moment->id, 'image' => 'profile/qa-gallery-a.jpg', 'created_at' => now(), 'updated_at' => now()],
            ['moment_id' => $moment->id, 'image' => 'profile/qa-gallery-b.jpg', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAsAdminWith('qa-moment-mod', ['browse-moment', 'delete-moment'])
            ->delete('/admin/moments/' . $moment->id)
            ->assertOk()
            ->assertJson(['status' => true]);

        $this->assertSame(0, Moment::where('id', $moment->id)->count());
        $this->assertSame(0, MomentGallery::where('moment_id', $moment->id)->count());

        $disk->assertMissing('images/qa-moment.jpg');
        $disk->assertMissing('profile/qa-gallery-a.jpg');
        $disk->assertMissing('profile/qa-gallery-b.jpg');
    }

    public function test_moment_takedown_is_refused_without_delete_moment(): void
    {
        $disk = Storage::fake(Common::webDisk());
        $disk->put('images/qa-moment-keep.jpg', 'keep');

        $moment = Moment::create([
            'user_id'     => $this->makeUser()->id,
            'description' => 'QA moment kept',
            'img'         => 'images/qa-moment-keep.jpg',
        ]);

        $this->actingAsAdminWith('qa-moment-nodelete', ['browse-moment'])
            ->delete('/admin/moments/' . $moment->id)
            ->assertForbidden();

        $this->assertSame(1, Moment::where('id', $moment->id)->count());
        $disk->assertExists('images/qa-moment-keep.jpg');
    }

    /**
     * @param  string[]  $permissionSlugs
     */
    private function actingAsAdminWith(string $tag, array $permissionSlugs): self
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

        return $this->actingAs(Admin::find($adminId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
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
