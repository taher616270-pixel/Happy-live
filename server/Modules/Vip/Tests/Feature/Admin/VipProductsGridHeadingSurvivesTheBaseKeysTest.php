<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The base defines `get_type` as "base type"; the products grid column of this feature means "how the product is obtained".
 * The heading reads the feature's own key, so the base winning the shared key does not change what the Arabic admin reads.
 */
final class VipProductsGridHeadingSurvivesTheBaseKeysTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function grid(string $locale): string
    {
        foreach (['ar', 'en'] as $c) {
            if (! DB::table('languages')->where('code', $c)->exists()) {
                DB::table('languages')->insert(['code' => $c, 'name' => $c, 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $locale)->update(['is_enabled' => 1, 'is_default' => 1]);
        \App\Models\Language::flushRegistry();
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-vip-gt-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-GT', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->app['auth']->forgetGuards();
        app()->setLocale($locale);

        return (string) $this->withSession(['locale' => $locale])->actingAs(Admin::findOrFail($adminId), 'admin')->get('/admin/wares-vips')->assertOk()->getContent();
    }

    public function test_the_arabic_admin_reads_how_to_get_it_on_the_products_grid(): void
    {
        if (! \App\Support\FeatureModels::has('ware')) {
            $this->markTestSkipped('needs the store (Mall)');
        }
        $html = $this->grid('ar');

        $this->assertStringContainsString('طريقة الحصول عليه', $html);
        $this->assertStringNotContainsString('النوع الأساسي', $html);
    }

    public function test_the_english_admin_reads_how_it_is_obtained_on_the_products_grid(): void
    {
        if (! \App\Support\FeatureModels::has('ware')) {
            $this->markTestSkipped('needs the store (Mall)');
        }

        $this->assertStringContainsString('How it is obtained', $this->grid('en'));
    }

    public function test_the_feature_does_not_own_get_type_any_more(): void
    {
        foreach (['ar', 'en'] as $c) {
            $map = json_decode((string) file_get_contents(base_path("Modules/Vip/Resources/lang/{$c}.json")), true);
            $this->assertArrayNotHasKey('get_type', $map);
            $this->assertArrayHasKey('how_to_get_it', $map);
        }
    }
}
