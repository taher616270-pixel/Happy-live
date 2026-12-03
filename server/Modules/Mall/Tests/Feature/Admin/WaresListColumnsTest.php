<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 2026-11-08 (Khaled's review of the products list): the "get_type" column shows its raw name, and two columns carry the same title (the
 * picture and the animation). The list has one picture column (the picture and, beside it, the animation file) and the base type has a name
 * that comes from the translation.
 */
class WaresListColumnsTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Mall\Tests\Support\RequiresFeatures;
    use ProvisionsAdminRbac;

    protected array $needsFeatures = ['Mall'];

    private function page(string $uri): string
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'cols-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'cols',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return $this->actingAs(Admin::find($id), 'admin')->get($uri)->assertOk()->getContent();
    }

    /** @return string[] the texts of the header cells of the list */
    private function headers(string $html): array
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $out = [];
        foreach ((new \DOMXPath($doc))->query('//table//thead//th') as $th) {
            $out[] = trim(preg_replace('/\s+/u', ' ', $th->textContent));
        }

        return $out;
    }

    public function test_the_list_has_one_picture_column_and_it_still_draws_the_picture_and_the_animation(): void
    {
        $picture = 'files/cols_item.png';
        $animation = 'files/cols_item.svga';
        DB::table('wares')->insert([
            'name' => 'QA cols', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 1, 'expire' => 7, 'num' => 1,
            'show_img' => $picture, 'img2' => $animation, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = $this->page('/admin/wares?type=4');
        $headers = $this->headers($html);

        $this->assertSame(1, count(array_keys($headers, __('show_img'))), 'two columns with one title: ' . json_encode($headers, JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString($picture, $html);
        $this->assertMatchesRegularExpression('#pnl-pi--svga" data-preview-svga="[^"]*' . preg_quote($animation, '#') . '"#', $html);
    }

    public function test_the_base_type_column_has_a_name_from_the_translation_not_its_raw_key(): void
    {
        $headers = $this->headers($this->page('/admin/wares?type=4'));

        $this->assertContains(__('Base type'), $headers);
        $this->assertNotContains('get_type', $headers);
    }

    public function test_the_base_type_is_a_translated_phrase_in_both_languages(): void
    {
        $this->assertSame('النوع الأساسي', json_decode(file_get_contents(module_path('Mall', 'Resources/lang/ar.json')), true)['Base type']);
        $this->assertSame('Base type', json_decode(file_get_contents(module_path('Mall', 'Resources/lang/en.json')), true)['Base type']);
    }
}
