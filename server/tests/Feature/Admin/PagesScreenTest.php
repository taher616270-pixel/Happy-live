<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Page;
use Database\Seeders\LegalDocumentsDefaultsSeeder;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The Pages screen: one screen under Settings, the five fixed pages in a table with their public links and an
 * editor for the text; creating or deleting a page is a feature's, never the base's.
 */
class PagesScreenTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        (new LegalDocumentsDefaultsSeeder())->run();

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-pages-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-pages', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
        Cache::flush();
    }

    public function test_the_editor_saves_the_text_and_never_the_name(): void
    {
        $page = Page::where('name', 'about')->firstOrFail();

        // ONE text box: the default language's (English here)
        $this->get('/admin/pages?name=about')->assertOk()->assertSee('name="content"', false)->assertDontSee('name="content_en"', false);
        $arabic = (string) $page->content;

        $this->put('/admin/pages/' . $page->id, ['content' => '<p>New text</p>', 'name' => 'hijacked'])->assertRedirect();

        $page->refresh();
        $this->assertSame('about', $page->name, 'a fixed page keeps its name for good');
        $this->assertSame('<p>New text</p>', $page->content_en);
        $this->assertSame($arabic, (string) $page->content, 'the other copy is not the box: untouched');
        $this->get('/page/about')->assertOk()->assertSee('New text', false);
    }

}
