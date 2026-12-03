<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** ?embed=1: the panel page without its chrome (a class on body + kit CSS); it changes the look only, never who may open the page. */
class EmbedModeTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    private function administrator(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-emb-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function bodyTag(string $html): string
    {
        $this->assertSame(1, preg_match('/<body[^>]*hold-transition[^>]*>/', $html, $m), 'the page has the layout body');

        return $m[0];
    }

    public function test_the_class_is_on_body_with_embed_1_and_only_then(): void
    {
        $admin = $this->administrator();

        $with = $this->actingAs($admin, 'admin')->get('/admin/account-settings?embed=1')->assertOk()->getContent();
        $without = $this->actingAs($admin, 'admin')->get('/admin/account-settings')->assertOk()->getContent();
        $other = $this->actingAs($admin, 'admin')->get('/admin/account-settings?embed=0')->assertOk()->getContent();

        $this->assertStringContainsString('pnl-embed', $this->bodyTag($with));
        $this->assertStringNotContainsString('pnl-embed', $this->bodyTag($without));
        $this->assertStringNotContainsString('pnl-embed', $this->bodyTag($other), 'only the value 1 counts');
    }

    public function test_embed_does_not_open_a_page_to_a_guest(): void
    {
        $plain = $this->get('/admin/account-settings');
        $embed = $this->get('/admin/account-settings?embed=1');

        $this->assertSame($plain->getStatusCode(), $embed->getStatusCode());
        $this->assertNotSame(200, $embed->getStatusCode());
        $this->assertStringContainsString('/admin/login', (string) $embed->headers->get('Location'), 'a guest is sent to the login page, embed or not');
    }

    public function test_the_kit_hides_the_chrome_and_zeroes_the_wrapper(): void
    {
        $css = (string) file_get_contents(base_path('public/css/panel-kit.css'));

        foreach (['.main-sidebar', '.main-header', '.main-footer', '.content-header', '#totop'] as $sel) {
            $this->assertStringContainsString('body.pnl-embed ' . $sel, $css);
        }
        $this->assertStringContainsString('body.pnl-embed .content-wrapper { margin: 0 !important; }', $css);
    }
}
