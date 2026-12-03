<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\Entities\ProfileReport;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * A person reports another person from his profile (POST api/profile/reports, on the feature's own table f_profile__reports) and the panel's
 * "Profile Reports" page lists them for the one who holds profile.browse-reports.
 */
final class ProfileReportsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(Schema::hasTable('f_profile__reports'), 'migrate the test database: f_profile__reports is missing');
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'profile'], ['status' => 1, 'name' => 'profile']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_profile');
    }

    private function body(User $reported, array $over = []): array
    {
        return array_merge(['user_id' => $reported->id, 'type' => 'other', 'details' => 'he keeps spamming the chat'], $over);
    }

    public function test_a_report_is_stored_against_the_other_person(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        Sanctum::actingAs($me);

        $this->postJson('/api/profile/reports', $this->body($other, ['type' => 'suggestion']))->assertStatus(201);

        $row = ProfileReport::query()->sole();
        $this->assertSame([$me->id, $other->id, 'suggestion', 'he keeps spamming the chat', null], [$row->reporter_id, $row->reported_user_id, $row->type, $row->details, $row->image]);
    }

    public function test_a_picture_is_optional_and_a_file_that_is_not_a_picture_is_refused(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        Sanctum::actingAs($me);

        $this->post('/api/profile/reports', $this->body($other, ['image' => UploadedFile::fake()->create('x.php', 5, 'text/x-php')]), ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame(0, ProfileReport::query()->count());

        $this->post('/api/profile/reports', $this->body($other, ['image' => UploadedFile::fake()->image('p.png', 20, 20)]), ['Accept' => 'application/json'])->assertStatus(201);
        $this->assertNotEmpty(ProfileReport::query()->sole()->image);
    }

    public function test_a_person_cannot_report_himself(): void
    {
        $me = User::factory()->create();
        Sanctum::actingAs($me);

        $this->postJson('/api/profile/reports', $this->body($me))->assertStatus(422);
        $this->assertSame(0, ProfileReport::query()->count());
    }

    public function test_a_bad_body_is_refused(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        Sanctum::actingAs($me);

        $this->postJson('/api/profile/reports', $this->body($other, ['user_id' => 987654321]))->assertStatus(422);
        $this->postJson('/api/profile/reports', $this->body($other, ['type' => "x' OR 1=1 --"]))->assertStatus(422);
        $this->postJson('/api/profile/reports', $this->body($other, ['details' => 'short']))->assertStatus(422);
        $this->postJson('/api/profile/reports', $this->body($other, ['details' => str_repeat('a', ProfileReport::DETAILS_MAX + 1)]))->assertStatus(422);
        $this->postJson('/api/profile/reports', [])->assertStatus(422);
        $this->assertSame(0, ProfileReport::query()->count());
    }

    public function test_a_signed_out_caller_gets_nothing(): void
    {
        $this->postJson('/api/profile/reports', $this->body(User::factory()->create()))->assertStatus(401);
        $this->assertSame(0, ProfileReport::query()->count());
    }

    public function test_a_closed_switch_closes_the_route_like_any_closed_feature(): void
    {
        $other = User::factory()->create();
        Sanctum::actingAs(User::factory()->create());
        \App\Models\AppFeature::query()->where('slug', 'profile')->update(['status' => 0]);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_profile');

        $this->postJson('/api/profile/reports', $this->body($other))->assertStatus(403);
        $this->assertSame(0, ProfileReport::query()->count());
    }

    public function test_the_requests_of_one_person_are_limited_to_five_a_minute(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        Sanctum::actingAs($me);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/profile/reports', $this->body($other))->assertStatus(201);
        }
        $this->postJson('/api/profile/reports', $this->body($other))->assertStatus(429);
        $this->assertSame(5, ProfileReport::query()->count());
    }

    public function test_another_route_of_the_profile_does_not_use_up_the_reports_and_the_reports_do_not_use_up_it(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        Sanctum::actingAs($me);

        for ($i = 0; $i < 12; $i++) {
            $this->postJson('/api/friend-requests', ['user_id' => $other->id]);
        }
        $this->postJson('/api/friend-requests', ['user_id' => $other->id])->assertStatus(429);
        $this->postJson('/api/profile/reports', $this->body($other))->assertStatus(201);
        $this->assertSame(1, ProfileReport::query()->count());
    }

    public function test_the_route_has_a_limiter_of_its_own_not_a_shared_n_per_minute(): void
    {
        $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create('/api/profile/reports', 'POST'));
        $this->assertContains('throttle:profile-report', $route->gatherMiddleware());
        $this->assertSame([], array_filter($route->gatherMiddleware(), fn ($m) => is_string($m) && preg_match('/^throttle:\d+,\d+$/', $m)));
    }

    public function test_a_person_who_was_removed_cannot_be_reported(): void
    {
        [$me, $gone] = User::factory()->count(2)->create()->all();
        User::withoutEvents(fn () => $gone->delete()); // the account settling (UserObserver) is not what this test is about: the row is gone
        Sanctum::actingAs($me);

        $this->postJson('/api/profile/reports', $this->body($gone))->assertStatus(422);
        $this->assertSame(0, ProfileReport::query()->count());
    }

    public function test_the_text_is_kept_as_written_and_never_reaches_a_query(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        Sanctum::actingAs($me);

        $words = "x'); DROP TABLE users; -- <b>bold</b>";
        $this->postJson('/api/profile/reports', $this->body($other, ['details' => $words]))->assertStatus(201);
        $this->assertSame($words, ProfileReport::query()->sole()->details);
        $this->assertTrue(User::query()->whereKey($me->id)->exists());
    }

    private function employeeWith(array $permissions): Admin
    {
        $tag = 'qa-profile-' . uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    public function test_the_panel_page_is_the_kit_table_newest_first_with_user_text_escaped_and_filters(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        ProfileReport::create(['reporter_id' => $a->id, 'reported_user_id' => $b->id, 'type' => 'other', 'details' => 'first-report']);
        ProfileReport::create(['reporter_id' => $c->id, 'reported_user_id' => $b->id, 'type' => 'recharge', 'details' => '<script>alert(1)</script>']);

        $admin = $this->employeeWith(['profile.browse-reports']);
        $html = $this->actingAs($admin, 'admin')->get('/admin/profile/reports')->assertOk()->getContent();

        $this->assertStringContainsString('pnl-datatable', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertLessThan(strpos($html, 'first-report'), strpos($html, 'alert(1)'), 'the newest report is first');

        $only = $this->actingAs($admin, 'admin')->get('/admin/profile/reports?reporter_id=' . $a->id)->assertOk()->getContent();
        $this->assertStringContainsString('first-report', $only);
        $this->assertStringNotContainsString('alert(1)', $only);

        $this->actingAs($admin, 'admin')->get('/admin/profile/reports?type=' . urlencode("x' OR 1=1 --"))->assertSessionHasErrors('type');
    }

    public function test_the_menu_row_the_texts_and_the_permission_are_in_arabic_and_in_the_feature(): void
    {
        $feature = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        $this->assertContains('f_profile__reports', $feature['slots']['data']['tables']);
        $this->assertContains('profile.browse-reports', array_column($feature['slots']['panel_permissions'], 'key'));
        $titles = [];
        foreach ($feature['slots']['panel_menu'] as $section) {
            foreach ($section['children'] as $child) {
                $titles[] = $child['title'];
            }
        }
        $this->assertContains('Profile Reports', $titles);

        App::setLocale('ar');
        foreach (['Profile Reports', 'Reporter', 'Reported user', 'Reported at', 'No reports yet', 'View'] as $key) {
            $this->assertNotSame($key, __($key), "'{$key}' has no Arabic translation");
        }
        foreach (ProfileReport::TYPES as $type) {
            $this->assertNotSame("profile::feature.report_types.{$type}", __("profile::feature.report_types.{$type}"));
        }
        $this->assertNotSame('profile::feature.report_sent', __('profile::feature.report_sent'));
        $this->assertNotSame('profile::feature.cannot_report_yourself', __('profile::feature.cannot_report_yourself'));
    }
}
