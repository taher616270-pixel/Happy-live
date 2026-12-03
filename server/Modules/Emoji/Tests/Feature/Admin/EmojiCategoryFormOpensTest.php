<?php

namespace Modules\Emoji\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * appgo-test: the add and the edit page of admin/emoji-categories answered 500 "No hint path defined for [emoji]": the form draws
 * view('emoji::multi_lang_tabs') and the provider never registered the module's views.
 */
class EmojiCategoryFormOpensTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function editor(): Admin
    {
        $suffix = uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'emoji-form-' . $suffix, 'password' => bcrypt('x'), 'name' => 'Probe emoji form', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('emoji-form-' . $suffix, ['name' => 'Probe emoji form']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['browse-emoji-categories', 'create-emoji-categories', 'edit-emoji-categories', 'show-emoji-categories'] as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::findOrFail($adminId);
    }

    public function test_the_add_and_the_edit_pages_open(): void
    {
        $admin = $this->editor();
        $categoryId = DB::table('emoji_categories')->insertGetId([
            'title' => json_encode(['en' => 'Probe form', 'ar' => 'تجربة']), 'type' => 'probe', 'sort' => 99, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $create = $this->actingAs($admin, 'admin')->get('/admin/emoji-categories/create');
        $edit = $this->actingAs($admin, 'admin')->get('/admin/emoji-categories/' . $categoryId . '/edit');

        $this->assertSame(200, $create->getStatusCode(), 'create: ' . $create->getStatusCode() . ' ' . ($create->headers->get('Location') ?? '') . substr(strip_tags((string) $create->getContent()), 0, 200));
        $this->assertSame(200, $edit->getStatusCode(), 'edit: ' . substr(strip_tags((string) $edit->getContent()), 0, 200));
    }

    public function test_the_emoji_views_have_a_namespace(): void
    {
        $this->assertTrue(view()->exists('emoji::multi_lang_tabs'));
    }
}
