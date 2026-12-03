<?php

namespace Modules\Moment\Tests\Feature\Security;

use App\Models\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Moment\Entities\Moment;
use Modules\Reals\Entities\Real;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Youssef, #GETwriters: GET reals/delete-reel/{real_id}/{id} HARD-deleted a reel with no login at all (the group carried only
 * appFeatureEnable:reel and RealsController::destroy_dash had no permission check): an anonymous GET answered 302 and the row was gone.
 * delete-moment/{moment_id}/{id} was the same shape (GET, outside the web/adminIp group). admin/languages/{id}/make-default changes the
 * app's default language on a GET.
 *
 * Now each is POST inside the admin group (web, admin, adminIp), with a permission check in the action, and the report grids carry a
 * POST form with the CSRF token instead of a link.
 *
 * @group security
 */
class MediaTakedownRoutesNeedLoginAndPermissionTest extends RegressionTestCase
{
    use \Modules\Moment\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();

        // the appFeatureEnable middleware reads app_features through AppFeatureService::isEnable (cached as app_feature_status_{slug}),
        // not `settings`: start every test with both features ON
        $this->setFeature('reel', 1);
        $this->setFeature('moments', 1);

        // a different gate: the /admin/report-moments GRID (not the delete route) carries `moment.allowed`, which reads settings.moment_status
        DB::table('settings')->updateOrInsert(['key' => 'moment_status'], ['value' => '1', 'updated_at' => now()]);
        Cache::forget('moment_status');
    }

    private function setFeature(string $slug, int $status): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => $slug], ['status' => $status, 'name' => $slug, 'updated_at' => now(), 'created_at' => now()]);
        // forgetStatus also drops FeatureSwitch's two-second answer: a test that closes the switch right after another opened it must see it closed
        \App\Services\AppFeatureService::forgetStatus($slug);
    }

    private function reel(): array
    {
        $this->requireFeatures('Reals');

        $reel = Real::create(['user_id' => $this->makeUser()->id, 'url' => 'reels/x.mp4', 'status' => Real::STATUS_READY]);
        $reportId = DB::table('report_reals')->insertGetId([
            'real_id' => $reel->id, 'Reporter_id' => $this->makeUser()->id, 'Reported_id' => $reel->user_id,
            'description' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$reel->id, $reportId];
    }

    private function moment(): array
    {
        $moment = Moment::create(['user_id' => $this->makeUser()->id, 'description' => 'x', 'img' => 'images/x.jpg']);
        $reportId = DB::table('report_moments')->insertGetId([
            'moment_id' => $moment->id, 'Reporter_id' => $this->makeUser()->id, 'Reported_id' => $moment->user_id,
            'description' => 'x', 'type' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$moment->id, $reportId];
    }

    private function admin(string $tag, array $slugs): Admin
    {
        $suffix = uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => $tag . '-' . $suffix, 'password' => bcrypt('x'), 'name' => 'QA-' . $tag, 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($tag . '-' . $suffix, ['name' => 'QA ' . $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    private function reelStays(int $id): void
    {
        $this->assertSame(1, Real::where('id', $id)->count(), 'the reel was deleted');
    }

    private function momentStays(int $id): void
    {
        $this->assertSame(1, Moment::where('id', $id)->count(), 'the moment was deleted');
    }

    public function test_an_anonymous_get_on_the_old_urls_deletes_nothing(): void
    {
        [$reelId, $reelReport] = $this->reel();
        [$momentId, $momentReport] = $this->moment();

        $this->get("/reals/delete-reel/{$reelId}/{$reelReport}")->assertStatus(404);
        $this->get("/delete-moment/{$momentId}/{$momentReport}")->assertStatus(404);

        $this->reelStays($reelId);
        $this->momentStays($momentId);
    }

    public function test_a_get_on_the_new_urls_is_405_and_deletes_nothing(): void
    {
        [$reelId, $reelReport] = $this->reel();
        [$momentId, $momentReport] = $this->moment();

        $this->get("/admin/delete-reel/{$reelId}/{$reelReport}")->assertStatus(405);
        $this->get("/admin/delete-moment/{$momentId}/{$momentReport}")->assertStatus(405);

        $this->reelStays($reelId);
        $this->momentStays($momentId);
    }

    public function test_an_anonymous_post_is_sent_to_the_login_and_deletes_nothing(): void
    {
        [$reelId, $reelReport] = $this->reel();
        [$momentId, $momentReport] = $this->moment();

        $this->post("/admin/delete-reel/{$reelId}/{$reelReport}")->assertRedirect();
        $this->post("/admin/delete-moment/{$momentId}/{$momentReport}")->assertRedirect();

        $this->reelStays($reelId);
        $this->momentStays($momentId);
        $this->assertSame(1, DB::table('report_reals')->where('id', $reelReport)->count());
        $this->assertSame(1, DB::table('report_moments')->where('id', $momentReport)->count());
    }

    public function test_an_admin_without_the_delete_permission_is_refused_and_deletes_nothing(): void
    {
        [$reelId, $reelReport] = $this->reel();
        [$momentId, $momentReport] = $this->moment();
        $viewer = $this->admin('qa-takedown-viewer', ['browse-Real', 'browse-report-moment']);

        $this->actingAs($viewer, 'admin')->post("/admin/delete-reel/{$reelId}/{$reelReport}")->assertForbidden();
        $this->actingAs($viewer, 'admin')->post("/admin/delete-moment/{$momentId}/{$momentReport}")->assertForbidden();

        $this->reelStays($reelId);
        $this->momentStays($momentId);
        $this->assertSame(1, DB::table('report_reals')->where('id', $reelReport)->count());
    }

    public function test_an_admin_with_the_permission_deletes_the_reel_and_closes_its_report(): void
    {
        [$reelId, $reelReport] = $this->reel();
        $moderator = $this->admin('qa-takedown-reel-mod', ['delete-Real']);

        $this->actingAs($moderator, 'admin')->post("/admin/delete-reel/{$reelId}/{$reelReport}")->assertRedirect();

        $this->assertSame(0, Real::where('id', $reelId)->count());
        $this->assertSame(0, DB::table('report_reals')->where('id', $reelReport)->count());
    }

    public function test_an_admin_with_the_permission_deletes_the_moment_and_closes_its_report(): void
    {
        [$momentId, $momentReport] = $this->moment();
        $moderator = $this->admin('qa-takedown-moment-mod', ['delete-report-moment']);

        $this->actingAs($moderator, 'admin')->post("/admin/delete-moment/{$momentId}/{$momentReport}")->assertRedirect();

        $this->assertSame(0, Moment::where('id', $momentId)->count());
        $this->assertSame(0, DB::table('report_moments')->where('id', $momentReport)->count());
    }

    public function test_the_report_grids_draw_a_post_form_with_a_token_and_no_delete_link(): void
    {
        [, $reelReport] = $this->reel();
        [, $momentReport] = $this->moment();
        $super = $this->admin('qa-takedown-all', ['*']);

        foreach (['/admin/report-reals' => 'delete-reel', '/admin/report-moments' => 'delete-moment'] as $page => $needle) {
            $html = $this->actingAs($super, 'admin')->get($page)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('~<form[^>]+method="POST"[^>]+action="[^"]*' . $needle . '/\d+/\d+"~', $html, "{$page} draws a POST form");
            $this->assertStringContainsString('name="_token"', $html);
            $this->assertDoesNotMatchRegularExpression('~<a[^>]+href="[^"]*' . $needle . '/~', $html, "{$page} must not link to the delete url");
        }
    }

    public function test_make_default_language_is_post_only_and_an_anonymous_call_changes_nothing(): void
    {
        $default = DB::table('languages')->where('is_default', 1)->value('id');
        $other = DB::table('languages')->where('is_default', 0)->value('id');
        $this->assertNotNull($other, 'the fixture needs a second language row');

        $this->get("/admin/languages/{$other}/make-default")->assertStatus(405);
        $this->post("/admin/languages/{$other}/make-default")->assertRedirect();

        $this->assertSame($default, DB::table('languages')->where('is_default', 1)->value('id'), 'the default language did not move');
    }

    /**
     * The route stack (admin.rbac) may refuse first, which would hide a missing check in the action itself. Call the actions directly as
     * an account that holds no delete permission: the 403 has to come from destroy_dash.
     */
    public function test_the_actions_themselves_refuse_an_account_without_the_delete_permission(): void
    {
        [$reelId, $reelReport] = $this->reel();
        [$momentId, $momentReport] = $this->moment();
        $viewer = $this->admin('qa-takedown-direct', ['browse-Real']);
        auth('admin')->login($viewer);
        \Illuminate\Support\Facades\Auth::login($viewer);

        foreach ([
            [\Modules\Reals\Http\Controllers\RealsController::class, [$reelId, $reelReport]],
            [\Modules\Moment\Http\Controllers\MomentController::class, [$momentId, $momentReport]],
        ] as [$class, $args]) {
            try {
                app($class)->destroy_dash(...$args);
                $this->fail($class . '::destroy_dash did not refuse');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode(), $class);
            }
        }

        $this->reelStays($reelId);
        $this->momentStays($momentId);
    }

    public function test_with_the_reel_feature_off_even_a_super_admin_cannot_delete_a_reel(): void
    {
        [$reelId, $reelReport] = $this->reel();
        $super = $this->admin('qa-takedown-reel-off', ['*']);
        $this->setFeature('reel', 0);

        $this->actingAs($super, 'admin')->post("/admin/delete-reel/{$reelId}/{$reelReport}")->assertForbidden();

        $this->reelStays($reelId);
        $this->assertSame(1, DB::table('report_reals')->where('id', $reelReport)->count());
    }

    public function test_with_the_moment_feature_off_even_a_super_admin_cannot_delete_a_moment(): void
    {
        [$momentId, $momentReport] = $this->moment();
        $super = $this->admin('qa-takedown-moment-off', ['*']);
        $this->setFeature('moments', 0);

        $this->actingAs($super, 'admin')->post("/admin/delete-moment/{$momentId}/{$momentReport}")->assertNotFound(); // a closed feature's route is a URL nobody serves (FeatureSwitchServiceProvider, RouteMatched), before any middleware

        $this->momentStays($momentId);
        $this->assertSame(1, DB::table('report_moments')->where('id', $momentReport)->count());
    }
}
