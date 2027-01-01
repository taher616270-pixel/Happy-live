<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The designer's notes on the VIP forms (2026-11-08): sections in the level form, one name for the levels page, clear labels, a number range that does not flip in Arabic. */
final class VipPanelReviewNotesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected array $storeTests = [];

    private function page(string $url, string $locale): string
    {
        foreach (['ar', 'en'] as $c) {
            if (! DB::table('languages')->where('code', $c)->exists()) {
                DB::table('languages')->insert(['code' => $c, 'name' => $c, 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $locale)->update(['is_enabled' => 1, 'is_default' => 1]);
        \App\Models\Language::flushRegistry();
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-vip-rev-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-REV', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->app['auth']->forgetGuards();
        app()->setLocale($locale);

        return (string) $this->withSession(['locale' => $locale])->actingAs(Admin::findOrFail($adminId), 'admin')->get($url)->assertOk()->getContent();
    }

    private function store(): void
    {
        // the installed features, not FeatureModels: that registry is static and an earlier test in the same run may have filled it
        $this->requireFeatures('Vip', 'Mall');
    }

    public function test_the_level_form_has_four_sections_one_title_and_a_range_that_does_not_flip(): void
    {
        $this->store();
        $html = $this->page('/admin/ovip/create', 'ar');

        foreach (['المستوى', 'الصور', 'الألوان', 'السعر والامتيازات'] as $section) {
            $this->assertStringContainsString($section, $html, "section {$section}");
        }
        $this->assertStringContainsString('مستويات VIP', $html);
        $this->assertStringNotContainsString('عضوية مميزة', $html, 'the page has another name than the menu');
        $this->assertMatchesRegularExpression('/placeholder="(&#8294;|\x{2066})1 - \d+(&#8297;|\x{2069})"/u', $html, 'the range is isolated, so an Arabic page does not read it 28974 - 1');
        $this->assertLessThan(strpos($html, 'name="gold_color"'), strpos($html, 'name="bg_color"'));
        $this->assertLessThan(strpos($html, 'name="price"'), strpos($html, 'name="gold_light_color"'), 'the colours come before the price section');
    }

    public function test_the_product_form_words_in_english_are_quantity_color_and_svg(): void
    {
        $this->store();
        $html = $this->page('/admin/wares-vips/create?type=4', 'en');

        foreach ([['Quantity', '>No<'], ['Color', '>color<'], ['SVG', '>svg<']] as [$good, $bad]) {
            $this->assertStringContainsString('>' . $good, $html);
            $this->assertStringNotContainsString($bad, $html);
        }
    }

    public function test_the_coloured_name_product_label_has_no_colon_and_a_line_under_it(): void
    {
        $this->store();
        DB::table('o_vips')->insert(['level' => 55, 'name' => 'qa-rev', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        $html = $this->page('/admin/ware-gift/55/18?type=18', 'ar');

        $this->assertStringContainsString('<label for="color">اللون</label>', $html);
        $this->assertStringContainsString('اللون الذي يظهر به الاسم.', $html);
        $this->assertStringNotContainsString('لون:', $html);
    }
}
