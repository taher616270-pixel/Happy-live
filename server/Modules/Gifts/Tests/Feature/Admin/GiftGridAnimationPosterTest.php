<?php

namespace Modules\Gifts\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\Gift;
use Tests\Concerns\DetectsAdminExceptionPanel;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The gifts list on a phone: an animation (svga) in the "Gift animation" column waits for one of the places to play, so its stage shows the
 * gift's own still picture (the `img` column) meanwhile. The "Gift icon" column is that still picture itself and carries no poster.
 */
class GiftGridAnimationPosterTest extends TestCase
{
    use DatabaseTransactions;
    use DetectsAdminExceptionPanel;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 1, 'name' => 'gifts']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_gifts');
        config(['app.debug' => true]);
        app()->setLocale('en');

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-gift-poster-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-GIFT-POSTER', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function list(): string
    {
        $response = $this->get('/admin/gifts');
        $response->assertStatus(200);
        $this->assertNoAdminExceptionPanel($response, '/admin/gifts');

        return $response->getContent();
    }

    public function test_the_animation_column_draws_the_gift_picture_as_its_poster(): void
    {
        Gift::factory()->create(['name' => 'QA-POSTER', 'img' => 'qa/poster-still.png', 'show_img' => 'qa/poster-anim.svga']);

        $html = $this->list();
        $still = e(getImagePath('qa/poster-still.png'));

        $this->assertStringContainsString('<span class="pnl-anim__stage"><img class="pnl-anim__poster" src="' . $still . '"', $html);
        $this->assertSame(1, substr_count($html, 'class="pnl-anim__poster"'), 'only the animation column carries the poster: the icon column is the still picture itself');
    }

    public function test_a_gift_without_a_picture_leaves_the_stage_empty(): void
    {
        Gift::factory()->create(['name' => 'QA-NO-POSTER', 'img' => '', 'show_img' => 'qa/poster-anim2.svga']);

        $this->assertStringNotContainsString('pnl-anim__poster', $this->list());
    }
}
