<?php

namespace Modules\Profile\Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Entities\ProfileGallary;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The admin's user page (admin/users/{id}): ALL the cover pictures of the user are the banner behind the avatar (the slot gives the whole list,
 * newest first, as full links), nothing is left in a "Cover photos" gallery under it, and no text calls the covers "profile photos". A user
 * with no cover keeps the default background.
 */
class AdminUserPageCoverTest extends RegressionTestCase
{
    private function admin(): void
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-cv-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-CV',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($id), 'admin');
    }

    private function page(int $userId): string
    {
        return $this->get('/admin/users/' . $userId)->assertOk()->getContent();
    }

    private function coverEntry(): array
    {
        return \App\Admin\Support\PanelSlots::get('profile.cover', 'cover') ?? $this->fail('the profile feature fills profile.cover');
    }

    public function test_the_slot_gives_every_cover_newest_first_as_full_links(): void
    {
        $user = $this->makeUser();
        foreach (['old-one.png', 'old-two.png', 'newest-cover.png'] as $file) {
            ProfileGallary::create(['user_id' => $user->id, 'img' => 'images/' . $file]);
        }

        $urls = ($this->coverEntry()['urls'])($user->fresh()->load('images'));

        $this->assertCount(3, $urls);
        $this->assertStringEndsWith('images/newest-cover.png', $urls[0]);
        $this->assertStringEndsWith('images/old-two.png', $urls[1]);
        $this->assertStringEndsWith('images/old-one.png', $urls[2]);
        foreach ($urls as $url) {
            $this->assertMatchesRegularExpression('#^https?://#', $url, 'a full link, never "storage/..." or "images/..." (a relative one is a black banner)');
        }
    }

    public function test_no_cover_gallery_is_left_under_the_banner(): void
    {
        $this->admin();
        $user = $this->makeUser();
        foreach (['old-one.png', 'newest-cover.png'] as $file) {
            ProfileGallary::create(['user_id' => $user->id, 'img' => 'images/' . $file]);
        }

        $html = $this->page($user->id);

        $this->assertMatchesRegularExpression('#class="pnl-profile__cover"[^>]*>.*newest-cover\.png#s', $html, 'the newest cover is in the banner');
        $this->assertStringNotContainsString('Profile Images', $html);
        $this->assertStringNotContainsString('صور الملف الشخصي', $html);
        $facts = array_map(fn ($entry) => $entry['label'](), array_values(\App\Admin\Support\PanelSlots::all('profile.fact')));
        $this->assertNotContains('Cover photos', $facts, 'the covers are not a row of the general information');
    }

    public function test_a_user_without_a_cover_keeps_the_default_background(): void
    {
        $this->admin();
        $user = $this->makeUser();

        $html = $this->page($user->id);

        $this->assertStringContainsString('class="pnl-profile__cover"></div>', $html);
        $this->assertStringNotContainsString('pnl-profile__cover"><img', $html);
        $this->assertStringNotContainsString('Profile Images', $html);
    }
}
