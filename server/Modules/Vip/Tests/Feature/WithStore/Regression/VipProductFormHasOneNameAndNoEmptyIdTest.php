<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Regression;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The VIP product form (audit 2026-11-08, rows 46 and 80): one name and one title in the panel's default language (no second "English" field),
 * and no empty disabled ID field on the create form.
 */
final class VipProductFormHasOneNameAndNoEmptyIdTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    public function test_the_create_form_has_one_name_one_title_and_no_empty_id(): void
    {
        foreach (['ar', 'en'] as $c) {
            if (! DB::table('languages')->where('code', $c)->exists()) {
                DB::table('languages')->insert(['code' => $c, 'name' => $c, 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', 'ar')->update(['is_enabled' => 1, 'is_default' => 1]);
        \App\Models\Language::flushRegistry();
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-vip-prod-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-VIP-PROD', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->app['auth']->forgetGuards();

        $html = (string) $this->actingAs(Admin::findOrFail($adminId), 'admin')->get('/admin/wares-vips/create')->assertOk()->getContent();

        $this->assertStringContainsString('name="name"', $html);
        $this->assertStringContainsString('name="title"', $html);
        $this->assertStringNotContainsString('name="name_en"', $html, 'a second, English name field is back');
        $this->assertStringNotContainsString('name="title_en"', $html, 'a second, English title field is back');
        $this->assertStringNotContainsString('<label class="col-sm-2 asterisk control-label">ID', $html);
    }
}
