<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 2026-11-08, /admin/wares/create: "it asks for the name in Arabic and in English, and the title too: that contradicts our translation
 * system. And the form of the All tab is not the form of the other tabs: the All form has no picture and no video."
 *
 * One box for the name and one for the title (the default language; the other languages come from the translation screen), and ONE form: the
 * All tab and every kind's tab open the same page, and the type picked in it shows the media fields that kind reads, without a reload.
 */
class WaresFormIsOneFormTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Mall\Tests\Support\RequiresFeatures;
    use ProvisionsAdminRbac;

    protected array $needsFeatures = ['Mall'];

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'one-form-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'one form',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function page(string $uri): string
    {
        return $this->actingAs($this->admin(), 'admin')->get($uri)->assertOk()->getContent();
    }

    /** @return string[] */
    private function controls(string $html): array
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $names = [];
        foreach ((new \DOMXPath($doc))->query('//form[contains(@class,"form-horizontal")]//*[self::input or self::select or self::textarea][@name]') as $el) {
            $names[] = preg_replace('/\[.*$/', '', $el->getAttribute('name'));
        }

        return array_values(array_unique($names));
    }

    public function test_the_form_has_one_name_box_and_one_title_box_and_no_language_copies(): void
    {
        $names = $this->controls($this->page('/admin/wares/create'));

        $this->assertContains('name', $names);
        $this->assertContains('title', $names);
        $this->assertNotContains('name_en', $names);
        $this->assertNotContains('title_en', $names);
    }

    public function test_the_all_form_carries_every_media_field_and_the_table_of_what_each_type_shows(): void
    {
        $html = $this->page('/admin/wares/create');
        $names = $this->controls($html);

        foreach (['show_img', 'img2', 'image_type1', 'half_image_profile'] as $field) {
            $this->assertContains($field, $names, "the All form lacks {$field}");
        }
        $this->assertSame(1, preg_match('/var columns = ({.*?});/s', $html, $c), 'the controls of each group are on the page');
        $this->assertContains('show_img', json_decode($c[1], true)['picture']);
        $this->assertContains('img2', json_decode($c[1], true)['animation']);
        $this->assertSame(1, preg_match('/var groups = (\{.*?\});/s', $html, $m), 'the table of groups by type is on the page');
        $groups = json_decode($m[1], true);
        $this->assertSame(['picture', 'animation'], $groups['4']);
        $this->assertContains('half', $groups['28']);
        $this->assertContains('key', $groups['12']);
    }

    public function test_picking_the_type_does_not_reload_the_page(): void
    {
        $this->assertStringNotContainsString('data-navigate-param', $this->page('/admin/wares/create'));
    }

    public function test_a_tab_opens_the_same_form_with_its_kind_chosen(): void
    {
        $all = $this->controls($this->page('/admin/wares/create'));
        $tabHtml = $this->page('/admin/wares/create?type=12');

        $this->assertSame($all, $this->controls($tabHtml), 'the form of a tab is the form of the All tab');
        $this->assertMatchesRegularExpression('/<option value="12"[^>]*selected/', $tabHtml);
    }

    public function test_the_status_switch_is_not_in_the_form_and_a_new_product_starts_on(): void
    {
        $html = $this->page('/admin/wares/create');

        $this->assertMatchesRegularExpression('/<input[^>]*type="hidden"[^>]*name="enable"[^>]*value="1"|<input[^>]*name="enable"[^>]*type="hidden"[^>]*value="1"/', $html);
        $this->assertStringNotContainsString('bootstrap-switch', substr($html, strpos($html, 'name="enable"') ?: 0, 400));
    }

    public function test_the_duration_says_what_it_is(): void
    {
        $html = $this->page('/admin/wares/create');

        $this->assertStringContainsString(__('Duration in days'), $html);
        $this->assertStringContainsString(__('From 1 to :max days.', ['max' => \App\Support\DayCount::maxDays()]), $html);
        $this->assertStringNotContainsString('>' . __('expire') . '<', $html);
    }

    public function test_the_price_is_a_whole_number_of_coins_with_the_coin_icon_not_a_dollar_sign(): void
    {
        $html = $this->page('/admin/wares/create');

        $this->assertSame(1, preg_match('/<div class="[^"]*"[^>]*>(?:(?!<\/div>).)*name="price".*?<\/div>/s', $html), 'the price field is on the page');
        $this->assertStringContainsString('🪙', $html, 'the coin icon is the symbol of the price');
        $this->assertStringNotContainsString('"digits":2', preg_replace('/\s+/', '', $html), 'a price in coins has no cents');
        $this->assertDoesNotMatchRegularExpression('/input-group-addon[^>]*>\s*\$\s*</', $html, 'no dollar sign beside the price');
        $this->assertStringNotContainsString('0.00', $html);
    }

    public function test_the_duration_is_required_and_its_range_does_not_flip_in_a_right_to_left_page(): void
    {
        $html = $this->page('/admin/wares/create');

        $this->assertMatchesRegularExpression('/class="pnl-input duration-count"[^>]*\srequired/', $html, 'a product does not work without its duration');
        $this->assertStringContainsString("placeholder=\"\u{2066}1 - ", $html, 'the range is isolated left-to-right');
    }

    public function test_the_selects_say_what_to_choose_instead_of_repeating_their_label(): void
    {
        $html = $this->page('/admin/wares/create');

        foreach (['Choose the type', 'Choose the file type'] as $text) {
            $this->assertStringContainsString(json_encode(__($text)), $html, $text);
        }
        if (\App\Support\FeatureSwitchModules::featureInstalled('vip')) {
            $this->assertStringContainsString(json_encode(__('Choose the level')), $html);
        }
    }

    public function test_the_add_button_of_a_tab_has_the_text_of_the_kit_button(): void
    {
        $html = $this->page('/admin/wares?type=12');

        $this->assertMatchesRegularExpression('/wares\/create\?type=12"[^>]*><i class="fa fa-plus"><\/i>\s*' . preg_quote(e(trans('admin.new')), '/') . '/', $html);
        $this->assertStringNotContainsString('>' . e(__('add')) . '<', $html);
    }

    /**
     * The words of the store come to __() through the translation system (the files are imported into it by appgo:sync / migrate), so this reads the
     * FILE the words ship in and the key the kind is named by: the same test must not turn red on a database that has not been synced yet.
     */
    public function test_the_english_name_of_the_wabble_says_what_it_is_and_the_svg_label_is_in_capitals(): void
    {
        $this->assertSame('ware_type_12', \Modules\Mall\Enums\WareType::Wabble->key());
        $files = fn (string $lang) => json_decode(file_get_contents(module_path('Mall', "Resources/lang/{$lang}.json")), true);
        $this->assertSame('Entrance Banner', $files('en')['ware_type_12']);
        $this->assertSame('الوابل', $files('ar')['ware_type_12'], 'the owner\'s Arabic word stays');
        $this->assertSame('ملف SVG', json_decode(file_get_contents(resource_path('lang/ar.json')), true)['svg']);
    }

    public function test_a_refused_save_keeps_what_was_typed_in_the_form(): void
    {
        $admin = $this->admin();
        $name = 'KeepMe ' . uniqid();

        $this->actingAs($admin, 'admin')->post('/admin/wares', [
            'name' => $name, 'title' => 'Keep this title', 'type' => 4, 'get_type' => 4, 'price' => 70, 'expire' => 7, 'enable' => 1,
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(0, DB::table('wares')->where('name', $name)->count(), 'control: the product with no picture was refused');
        $html = $this->actingAs($admin, 'admin')->get('/admin/wares/create')->assertOk()->getContent();
        $this->assertStringContainsString('value="' . $name . '"', $html, 'the name typed is still in its box');
        $this->assertStringContainsString('value="Keep this title"', $html);
    }

    public function test_the_label_of_a_media_field_is_in_the_same_block_as_its_control_so_hiding_one_hides_both(): void
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $this->page('/admin/wares/create'));
        $xp = new \DOMXPath($doc);

        foreach (['show_img', 'img2', 'image_type1', 'half_image_profile'] as $name) {
            $block = $xp->query('(//form//*[@name="' . $name . '"]/ancestor::*[contains(concat(" ", normalize-space(@class), " "), " pnl-field ")])[last()]');
            $this->assertSame(1, $block->length, "{$name} sits in a kit field block");
            $this->assertGreaterThan(0, $xp->query('.//label', $block->item(0))->length, "{$name}: its label is in the same block");
        }
    }

    public function test_the_script_hides_the_whole_field_and_keeps_every_field_at_the_top_of_its_cell(): void
    {
        $html = $this->page('/admin/wares/create');

        $this->assertStringContainsString("control.closest('.pnl-field')", $html);
        $this->assertStringContainsString("style.alignSelf = 'start'", $html);
    }

    public function test_the_purchase_gate_field_is_named_by_the_store_in_proper_arabic(): void
    {
        app()->setLocale('ar');
        $label = \Modules\Mall\Admin\Controllers\WareController::buyGateLabel(['label' => 'buy with vip']);

        $this->assertSame('للشراء بعضوية VIP (أقل مستوى)', $label);
        $this->assertStringNotContainsString('vip', $label, 'VIP in capitals, never in small letters');
    }
}
