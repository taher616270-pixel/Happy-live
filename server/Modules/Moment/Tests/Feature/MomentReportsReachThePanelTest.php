<?php

namespace Modules\Moment\Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Moment\Entities\Moment;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A moment report goes from the app to the moments' own page in the panel and touches nothing of another feature: POST moment/{id}/report
 * writes report_moments, the "Moment Reports" page of the Moments section lists it, and the feature names no user_safety / report_user /
 * `reports` table anywhere.
 */
class MomentReportsReachThePanelTest extends RegressionTestCase
{
    protected function requiredTables(): array
    {
        return ['users', 'moment', 'report_moments', 'admin_menu'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        DB::table('settings')->updateOrInsert(['key' => 'moment_status'], ['value' => '1', 'updated_at' => now()]);
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \Modules\Moment\Http\Middleware\CheckAllowedMoment::class,
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function report(int|string $momentId, array $q, array $headers = [])
    {
        return $this->withHeaders($headers + ['Accept' => 'application/json'])
            ->json('POST', "/api/moment/{$momentId}/report?" . http_build_query($q));
    }

    private function moment(): Moment
    {
        return Moment::create(['user_id' => $this->makeUser()->id, 'description' => 'x', 'img' => 'images/x.jpg']);
    }

    private function admin(array $slugs): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-rep-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    public function test_a_report_from_the_app_is_stored_and_listed_on_the_moments_reports_page(): void
    {
        $moment = $this->moment();
        $reporter = $this->makeUser();
        Sanctum::actingAs($reporter);

        $this->report($moment->id, ['description' => 'rude <b>post</b>', 'type' => 'عنف'])->assertOk()->assertJsonPath('success', true);

        $row = DB::table('report_moments')->where('moment_id', $moment->id)->first();
        $this->assertSame($reporter->id, (int) $row->Reporter_id);
        $this->assertSame($moment->user_id, (int) $row->Reported_id);

        $html = $this->actingAs($this->admin(['browse-report-moment']), 'admin')->get('/admin/report-moments')->assertOk()->getContent();
        $this->assertStringContainsString('rude &lt;b&gt;post&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('rude <b>post</b>', $html);

        $this->report($moment->id, ['description' => 'again', 'type' => 'x'])->assertStatus(402);
        $this->assertSame(1, DB::table('report_moments')->where('moment_id', $moment->id)->count());
    }

    public function test_the_owner_of_a_moment_cannot_report_it(): void
    {
        $moment = $this->moment();
        Sanctum::actingAs(\App\Models\User::findOrFail($moment->user_id));

        $this->report($moment->id, ['description' => 'mine', 'type' => 'spam'])->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(0, DB::table('report_moments')->where('moment_id', $moment->id)->count());

        $r = $this->report($moment->id, ['description' => 'mine', 'type' => 'spam'], ['X-localization' => 'ar']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $r->json('message'));

        Sanctum::actingAs($this->makeUser());
        $this->report($moment->id, ['description' => 'not mine', 'type' => 'spam'])->assertOk();
    }

    public function test_a_description_longer_than_the_column_is_refused_not_a_server_error(): void
    {
        $moment = $this->moment();
        Sanctum::actingAs($this->makeUser());

        $this->report($moment->id, ['description' => str_repeat('a', 300), 'type' => 'spam'])->assertStatus(422);
        $this->report($moment->id, ['description' => 'ok', 'type' => str_repeat('t', 300)])->assertStatus(422);
        $this->assertSame(0, DB::table('report_moments')->where('moment_id', $moment->id)->count());
    }

    public function test_every_answer_of_the_report_is_in_the_users_language(): void
    {
        $moment = $this->moment();
        Sanctum::actingAs($this->makeUser());
        $ar = ['X-localization' => 'ar'];

        $r = $this->report($moment->id, ['type' => 'spam'], $ar);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $r->json('message'), 'missing description answered in English');

        $r = $this->report($moment->id, ['description' => 'a'], $ar);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $r->json('message'), 'missing type answered in English');

        $r = $this->report(999999999, ['description' => 'a', 'type' => 'b'], $ar);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $r->json('message'), 'unknown moment answered in English');
    }

    public function test_the_feature_lists_the_reports_page_in_its_own_section_with_its_permission(): void
    {
        $f = json_decode(file_get_contents(base_path('Modules/Moment/feature.json')), true);

        $leaves = collect($f['slots']['panel_menu'][0]['children'])->keyBy('uri');
        $this->assertSame('browse-report-moment', $leaves['report-moments']['permission'] ?? null);

        $screen = collect($f['slots']['panel_screens'])->firstWhere('id', 'admin-report-moments');
        $this->assertSame('Modules\\Moment\\Http\\Controllers\\web\\ReportMomentController', $screen['controller'] ?? null);

        foreach (['ar', 'en'] as $lang) {
            $this->assertArrayHasKey('Moment Reports', json_decode(file_get_contents(base_path("Modules/Moment/Resources/lang/{$lang}.json")), true), "{$lang}: Moment Reports");
        }
    }

    public function test_an_installed_server_gets_the_reports_leaf_from_feature_upgrade(): void
    {
        if (! DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Moments')->whereNull('uri')->exists()) {
            // an installed server has the section; a database that was only migrated gets it here (rolled back with the test)
            DB::table('admin_menu')->insert(['parent_id' => 0, 'order' => 999, 'title' => 'Moments', 'icon' => 'fa-picture-o', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->assertTrue(DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Moments')->whereNull('uri')->exists());
        DB::table('admin_menu')->where('uri', 'report-moments')->delete();
        DB::table('feature_panel_rows')->where(['feature_slug' => 'moments', 'ref_key' => 'report-moments'])->delete();

        $manifest = json_decode(file_get_contents(base_path('Modules/Moment/feature.json')), true);
        $plan = (new \App\Features\PanelSlotsApplier())->plan($manifest, 'moments');

        $this->assertContains('menu:report-moments', $plan['plant']);
    }

    public function test_the_feature_names_no_user_safety_report_user_or_reports_table(): void
    {
        $bad = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/Moment'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $p = str_replace('\\', '/', (string) $file);
            if (! str_ends_with($p, '.php') || str_contains($p, '/Tests/')) {
                continue;
            }
            if (preg_match('/user_safety|UserSafety|report_user|ReportUser|(table|from)\(\s*[\'"]reports[\'"]/i', file_get_contents($p))) {
                $bad[] = $p;
            }
        }
        $this->assertSame([], $bad);
        $this->assertSame('report_moments', (new \Modules\Moment\Entities\ReportMoment())->getTable());
    }
}
