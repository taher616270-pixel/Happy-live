<?php

namespace Modules\Gifts\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Language;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DetectsAdminExceptionPanel;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The owner tried the gift screens on appgo-test (v38, 2026-11-11) and refused four things:
 *  1. the category form had a tab per language (the form asks for the default language's text only; the rest come from the translation page);
 *  2. the add-a-gift form did not ask for the price while the edit form did: one form, the same fields in the same order, the price required in both;
 *  3. the form drew no preview of the icon and of the animation;
 *  4. a filter tab named a category by its type's label instead of the title the admin wrote.
 */
class GiftFormOwnerFixesTest extends TestCase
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
            'email' => 'qa-gift-form-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-GIFT-FORM', 'type' => 'employee',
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

    private function category(array $titles, string $type = 'normal', int $sort = 1): int
    {
        return (int) DB::table('gift_categories')->insertGetId(['title' => json_encode($titles), 'type' => $type, 'sort' => $sort, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function page(string $uri): string
    {
        $response = $this->get($uri);
        $response->assertStatus(200);
        $this->assertNoAdminExceptionPanel($response, $uri);

        return $response->getContent();
    }

    /** @return list<string> the names of the fields a form posts, in the order it draws them */
    private function fieldNames(string $html): array
    {
        preg_match_all('/<(?:input|select|textarea)\b[^>]*\bname="([^"]+)"/i', $html, $m);
        $skip = ['_token', '_method', '_previous_', 'after-save', 'tab', '_media_type_manual[image_type]'];

        return array_values(array_unique(array_filter($m[1], fn ($n) => ! in_array($n, $skip, true))));
    }

    private function otherLanguage(): string
    {
        return Language::defaultCode() === 'en' ? 'ar' : 'en';
    }

    public function test_the_category_form_has_one_title_field_and_no_language_tabs(): void
    {
        $default = Language::defaultCode();
        $id = $this->category([$default => 'QA-Cat-One', $this->otherLanguage() => 'QA-Cat-Other']);

        foreach (['/admin/gift-categories/create', '/admin/gift-categories/' . $id . '/edit'] as $uri) {
            $html = $this->page($uri);
            $this->assertStringContainsString('name="title_text"', $html, $uri);
            $this->assertStringNotContainsString('data-lang=', $html, $uri . ' has language tabs');
            $this->assertStringNotContainsString('lang-input-', $html, $uri . ' has a field per language');
            $this->assertDoesNotMatchRegularExpression('/name="title\[/', $html, $uri);
            $this->assertSame(1, preg_match_all('/name="title_text"/', $html), $uri . ' one title field');
        }
        $this->assertStringContainsString('QA-Cat-One', $this->page('/admin/gift-categories/' . $id . '/edit'), 'the edit form shows the default language text');
    }

    public function test_saving_a_category_writes_the_default_language_and_keeps_the_others_and_registers_the_translation_key(): void
    {
        $default = Language::defaultCode();
        $other = $this->otherLanguage();
        $id = $this->category([$default => 'QA-Before', $other => 'QA-Kept']);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->put('/admin/gift-categories/' . $id, ['title_text' => 'QA-After', 'type' => 'normal', '_token' => csrf_token()], $ajax);
        $titles = json_decode((string) DB::table('gift_categories')->where('id', $id)->value('title'), true);
        $this->assertSame('QA-After', $titles[$default]);
        $this->assertSame('QA-Kept', $titles[$other], 'the other languages stay as they are');

        $this->post('/admin/gift-categories', ['title_text' => 'QA-Brand-New', 'type' => 'normal', '_token' => csrf_token()], $ajax);
        $newId = (int) DB::table('gift_categories')->where('title', 'like', '%QA-Brand-New%')->value('id');
        $this->assertGreaterThan(0, $newId);
        $this->assertSame(1, DB::table('translation_keys')->where('ref_table', 'gift_categories')->where('ref_id', $newId)->where('ref_field', 'title')->count(), 'the title is a key of the translation system');
    }

    public function test_the_category_title_is_required_and_an_empty_or_blank_one_is_refused_on_add_and_edit(): void
    {
        $default = Language::defaultCode();
        $id = $this->category([$default => 'QA-Keep-Title']);
        $before = DB::table('gift_categories')->count();

        foreach (['/admin/gift-categories/create', '/admin/gift-categories/' . $id . '/edit'] as $uri) {
            $this->assertMatchesRegularExpression('/<input\b(?=[^>]*name="title_text")(?=[^>]*\brequired\b)[^>]*>/i', $this->page($uri), $uri . ' the title input is required');
        }

        foreach (['', '   '] as $blank) {
            $this->post('/admin/gift-categories', ['title_text' => $blank, 'type' => 'normal', '_token' => csrf_token()])->assertSessionHasErrors('title_text');
            $this->put('/admin/gift-categories/' . $id, ['title_text' => $blank, 'type' => 'normal', '_token' => csrf_token()])->assertSessionHasErrors('title_text');
        }
        $this->assertSame($before, DB::table('gift_categories')->count(), 'nothing was added');
        $this->assertStringContainsString('QA-Keep-Title', (string) DB::table('gift_categories')->where('id', $id)->value('title'), 'the stored title is untouched');
    }

    public function test_the_add_and_the_edit_gift_forms_are_the_same_form_and_the_price_is_required_in_both(): void
    {
        $cat = $this->category(['en' => 'QA-Same-Form']);
        $id = (int) DB::table('gifts')->insertGetId(['name' => 'QA-same', 'gift_category_id' => $cat, 'type' => 1, 'enable' => 1, 'price' => 5, 'sort' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $create = $this->page('/admin/gifts/create?category=' . $cat);
        $edit = $this->page('/admin/gifts/' . $id . '/edit');

        $this->assertSame($this->fieldNames($create), $this->fieldNames($edit), 'the same fields in the same order');
        $labels = function (string $html): array {
            preg_match_all('/<label class="pnl-label"[^>]*>(.*?)<\/label>/s', $html, $m);

            return array_map(fn ($l) => trim(strip_tags($l)), $m[1]);
        };
        $this->assertNotSame([], $labels($create));
        $this->assertSame($labels($create), $labels($edit), 'the same labels in the same order: no field that only one of the two draws');
        $this->assertContains('price', $this->fieldNames($create));
        foreach ([$create, $edit] as $html) {
            $this->assertMatchesRegularExpression('/<input\b(?=[^>]*name="price")(?=[^>]*\brequired\b)[^>]*>/i', $html, 'the price input is required');
        }

        $this->post('/admin/gifts', ['name' => 'QA-no-price', 'gift_category_id' => $cat, '_token' => csrf_token()])->assertSessionHasErrors('price');
        $this->put('/admin/gifts/' . $id, ['name' => 'QA-same', 'price' => '', 'gift_category_id' => $cat, '_token' => csrf_token()])->assertSessionHasErrors('price');
        $this->assertSame(0, DB::table('gifts')->where('name', 'QA-no-price')->count());
    }

    public function test_the_animation_types_of_the_form_are_the_animated_media_list_and_include_pag(): void
    {
        $cat = $this->category(['en' => 'QA-Pag']);
        $html = $this->page('/admin/gifts/create?category=' . $cat);
        foreach (['svga', 'alpha', 'mp4', 'vap', 'pag', 'png'] as $kind) {
            $this->assertStringContainsString('value="' . $kind . '"', $html, $kind);
        }
    }

    public function test_both_forms_preview_the_icon_and_the_animation_and_show_the_stored_files_and_kind_on_edit(): void
    {
        $cat = $this->category(['en' => 'QA-Preview']);
        $id = (int) DB::table('gifts')->insertGetId([
            'name' => 'QA-preview', 'gift_category_id' => $cat, 'type' => 1, 'enable' => 1, 'price' => 5, 'sort' => 1,
            'img' => 'gifts/qa-icon.png', 'show_img' => 'gifts/qa-anim.svga', 'image_type' => 'svga', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $create = $this->page('/admin/gifts/create?category=' . $cat);
        $edit = $this->page('/admin/gifts/' . $id . '/edit');

        foreach ([$create, $edit] as $html) {
            $this->assertStringContainsString('data-am-preview="img"', $html, 'the icon has a preview');
            $this->assertStringContainsString('data-am-preview="show_img"', $html, 'the animation has a preview');
            $this->assertStringContainsString('data-am-type', $html, 'the detected kind is drawn next to the animation');
        }
        $this->assertStringContainsString('qa-icon.png', $edit);
        $this->assertStringContainsString('qa-anim.svga', $edit);
        $this->assertStringContainsString('svga-player', $edit, 'an SVGA is played in place');
        $this->assertStringNotContainsString('qa-anim.svga', $create);
    }

    public function test_a_filter_tab_names_every_category_by_the_title_the_admin_wrote_whatever_its_type(): void
    {
        $default = Language::defaultCode();
        $other = $this->otherLanguage();
        app()->setLocale($other);

        $this->category([$default => 'QA-Custom-Lucky', $other => 'QA-Lucky-Translated'], 'lucky_gift', 1);
        $this->category([$default => 'QA-Custom-Cp', $other => 'QA-Cp-Translated'], 'normal', 2);
        $html = $this->page('/admin/gifts');

        $this->assertStringContainsString('QA-Custom-Lucky', $html);
        $this->assertStringContainsString('QA-Custom-Cp', $html);
        $this->assertStringNotContainsString('QA-Lucky-Translated', $html);
        $this->assertStringNotContainsString('QA-Cp-Translated', $html);
        $this->assertMatchesRegularExpression('/<span>QA-Custom-Lucky<\/span>.*<span>QA-Custom-Cp<\/span>/s', $html, 'the lucky tab is named like the others, in order');

        // the title is the admin's, whatever language the panel is read in; with no text in the default language the English one, then any
        app()->setLocale($other);
        $this->assertSame('QA-Default', \Modules\Gifts\Entities\GiftCategory::adminTitle([$other => 'QA-Other', $default => 'QA-Default']));
        $this->assertSame('QA-En', \Modules\Gifts\Entities\GiftCategory::adminTitle(['zz' => 'QA-Any', 'en' => 'QA-En', 'xx' => '  ']));
        $this->assertSame('QA-Any', \Modules\Gifts\Entities\GiftCategory::adminTitle(['zz' => 'QA-Any']));
        $this->assertSame('#9', \Modules\Gifts\Entities\GiftCategory::adminTitle([], '#9'));
    }
}
