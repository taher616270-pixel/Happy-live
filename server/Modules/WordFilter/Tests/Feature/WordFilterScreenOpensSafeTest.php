<?php

declare(strict_types=1);

namespace Modules\WordFilter\Tests\Feature;

use App\Models\Admin;
use App\Models\Language;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\WordFilter\Entities\SensitiveWord;
use Modules\WordFilter\Http\Controllers\Admin\SensitiveWordController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The screen must not open on a list of insults (a screenshot, or an admin who has just installed the feature): it opens on the
 * tab of the panel's own language, and every word is drawn masked (first and last letter) until "Show words" is pressed.
 */
final class WordFilterScreenOpensSafeTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'wfs-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'wfs',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = $this->adminRoleId('wfs-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['browse', 'create', 'edit', 'show', 'delete'] as $verb) {
            $slug = $verb . '-sensitive-word';
            $perm = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($id);
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('sensitive_words')->delete();
        foreach (['en' => 'English', 'ar' => 'Arabic'] as $code => $name) {
            Language::query()->updateOrCreate(['code' => $code], ['name' => $name, 'native_name' => $name, 'direction' => $code === 'ar' ? 'rtl' : 'ltr', 'is_enabled' => true, 'is_default' => $code === 'en']);
        }
        Cache::flush();
    }

    public function test_the_screen_opens_on_the_tab_of_the_panel_language_not_on_english(): void
    {
        $admin = $this->admin();
        SensitiveWord::create(['lang' => 'en', 'term' => 'englishinsult', 'replacement' => '***', 'is_active' => true]);
        SensitiveWord::create(['lang' => 'ar', 'term' => 'شتيمةعربية', 'replacement' => '***', 'is_active' => true]);

        $ar = $this->actingAs($admin, 'admin')->get('/admin/sensitive-words?locale=ar')->assertOk()->getContent();
        $this->assertStringContainsString('data-full="شتيمةعربية"', $ar, 'the Arabic panel opens on the Arabic list');
        $this->assertStringNotContainsString('englishinsult', $ar);

        $en = $this->actingAs($admin, 'admin')->get('/admin/sensitive-words?locale=en')->assertOk()->getContent();
        $this->assertStringContainsString('data-full="englishinsult"', $en);
        $this->assertStringNotContainsString('شتيمةعربية', $en);
    }

    public function test_a_word_is_drawn_masked_with_a_show_button_and_the_full_word_only_in_the_reveal_data(): void
    {
        $admin = $this->admin();
        SensitiveWord::create(['lang' => 'en', 'term' => 'badword', 'replacement' => '***', 'is_active' => true]);

        $html = $this->actingAs($admin, 'admin')->get('/admin/sensitive-words?locale=en')->assertOk()->getContent();
        $this->assertStringContainsString('>b*****d</span>', $html, 'the visible text of the cell is masked');
        $this->assertStringNotContainsString('>badword<', $html, 'the word is not visible text anywhere on the opening screen');
        $this->assertStringContainsString('id="wf-reveal"', $html);
        $this->assertStringContainsString('Show words', $html);
    }

    public function test_the_mask_keeps_the_ends_and_the_spaces_and_hides_the_short_ones_whole(): void
    {
        $this->assertSame('a*c', SensitiveWordController::mask('abc'));
        $this->assertSame('**', SensitiveWordController::mask('ab'));
        $this->assertSame('s** ***t', SensitiveWordController::mask('son bast'));
        $this->assertSame('ش***ة', SensitiveWordController::mask('شتيمة'));
        $this->assertSame('', SensitiveWordController::mask(''));
    }

    public function test_a_word_with_markup_is_escaped_in_the_cell(): void
    {
        $admin = $this->admin();
        SensitiveWord::create(['lang' => 'en', 'term' => '<b>x</b>"', 'replacement' => '***', 'is_active' => true]);

        $html = $this->actingAs($admin, 'admin')->get('/admin/sensitive-words?locale=en')->assertOk()->getContent();
        $this->assertStringNotContainsString('<b>x</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
    }

    public function test_the_language_names_follow_the_panel_language_and_the_stored_value_stays_the_code(): void
    {
        $admin = $this->admin();
        Language::query()->updateOrCreate(['code' => 'de'], ['name' => 'DE', 'native_name' => 'Deutsch', 'direction' => 'ltr', 'is_enabled' => true]);
        Cache::flush();

        $ar = $this->actingAs($admin, 'admin')->get('/admin/sensitive-words/create?locale=ar')->assertOk()->getContent();
        $this->assertStringContainsString('<option value="de"', $ar);
        $this->assertMatchesRegularExpression('/<option value="de"[^>]*>الألمانية<\/option>/u', $ar);
        $this->assertMatchesRegularExpression('/<option value="en"[^>]*>الإنجليزية<\/option>/u', $ar);
        $this->assertDoesNotMatchRegularExpression('/<option value="(en|de)"[^>]*>(English|Arabic|DE)<\/option>/u', $ar);

        $tabs = $this->actingAs($admin, 'admin')->get('/admin/sensitive-words?locale=ar')->assertOk()->getContent();
        $this->assertStringContainsString('الألمانية', $tabs);
    }

    public function test_a_code_the_panel_cannot_name_keeps_the_panel_name(): void
    {
        $this->assertSame('Fallback', SensitiveWordController::nameIn('zz', 'Fallback'));
    }
}
