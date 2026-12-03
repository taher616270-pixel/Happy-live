<?php

namespace Modules\Gifts\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DetectsAdminExceptionPanel;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * a client, 09-09 to 09-15: 16 x `Indirect modification of overloaded property
 * Modules\Gifts\Entities\GiftCategory::$title` (issue #118).
 *
 * The "move to category" pickers label each category with
 * `$category->title[$locale] ?? $category->title['en'] ?? reset($category->title)`.
 * `title` is an Eloquent array cast, so `$category->title` is the return value
 * of __get, and reset() takes its argument by reference: the moment a category
 * has neither the panel's locale nor 'en', PHP raises that notice, Laravel turns
 * it into an exception, and laravel-admin swallows it into its exception panel
 * in place of the grid. Same line in MoveGiftCategory (row action),
 * MoveGroupsGifts (batch action) on admin/gifts, and MoveEmojiCategoryAction,
 * whose options also build the admin/emojis tab header.
 */
class CategoryTitleWithoutLocaleOrEnglishTest extends TestCase
{
    use DetectsAdminExceptionPanel;
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // a fresh install leaves these switches closed and the panel refuses their screens then; these tests are about the open features
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 1, 'name' => 'gifts']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_gifts');

        // The exception panel renders as an empty string without debug.
        config(['app.debug' => true]);
        app()->setLocale('en');

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-cat-title-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-CAT-TITLE', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    public function test_the_gifts_grid_renders_when_a_category_has_neither_the_locale_nor_english(): void
    {
        $categoryId = DB::table('gift_categories')->insertGetId([
            'title' => json_encode(['tr' => 'QA-Kategori-Hediye']), 'type' => 'normal', 'sort' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('gifts')->insert([
            'name' => 'qa-gift-' . uniqid(), 'gift_category_id' => $categoryId, 'type' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->get('/admin/gifts');

        $response->assertStatus(200);
        $this->assertNoAdminExceptionPanel($response, '/admin/gifts');
        $this->assertStringContainsString('QA-Kategori-Hediye', $response->getContent(),
            'the category falls back to its first title in the move picker');
    }

    public function test_the_emojis_grid_renders_when_a_category_has_neither_the_locale_nor_english(): void
    {
        $categoryId = DB::table('emoji_categories')->insertGetId([
            'title' => json_encode(['tr' => 'QA-Kategori-Emoji']), 'type' => 'normal', 'sort' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('emojis')->insert([
            'emoji_category_id' => $categoryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->get('/admin/emojis');

        $response->assertStatus(200);
        $this->assertNoAdminExceptionPanel($response, '/admin/emojis');
        $this->assertStringContainsString('QA-Kategori-Emoji', $response->getContent());
    }
}
