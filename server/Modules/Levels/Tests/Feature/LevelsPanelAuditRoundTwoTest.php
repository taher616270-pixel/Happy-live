<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The second look of the panel audit (2026-11-08) at the levels screens. */
final class LevelsPanelAuditRoundTwoTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const COUNT = '{0} No levels|{1} One level|{2} Two levels|[3,10] :count levels|[11,*] :count levels';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->updateOrInsert(['slug' => 'levels'], ['name' => 'levels', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_levels');
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_levels');
        parent::tearDown();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'lv-r2-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'lv r2', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    private function page(string $uri, string $locale = 'en'): string
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->admin(), 'admin')->withHeaders(['X-Locale' => $locale])->get($uri)->assertOk()->getContent();
    }

    public function test_the_count_of_levels_follows_the_arabic_plural_and_says_none_for_zero(): void
    {
        app()->setLocale('ar');
        $words = [0 => 'لا توجد مستويات', 1 => 'مستوى واحد', 2 => 'مستويان', 5 => '5 مستويات', 10 => '10 مستويات', 11 => '11 مستوى', 150 => '150 مستوى'];
        foreach ($words as $count => $expected) {
            $this->assertSame($expected, trans_choice(self::COUNT, $count), (string) $count);
        }
        $this->assertStringNotContainsString('(0 ', trans_choice(self::COUNT, 0));
    }

    public function test_the_level_type_list_says_none_for_a_ladder_with_no_levels(): void
    {
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        \Modules\Levels\Entities\LevelTier::flushLevelCaches();

        $html = $this->page('/admin/level-settings');

        $this->assertStringContainsString('(No levels)', $html);
        $this->assertStringNotContainsString('(0 ', $html);
    }

    public function test_an_empty_ladder_is_an_ordinary_empty_list_with_an_add_button(): void
    {
        DB::table('level_tiers')->where('type', 2)->delete();
        \Modules\Levels\Entities\LevelTier::flushLevelCaches();

        $html = $this->page('/admin/vips');

        $this->assertStringContainsString('No levels yet', $html);
        $this->assertStringContainsString(e(__('Add :level', ['level' => mb_strtolower(__('Wealth level'))])), $html);
        $this->assertStringNotContainsString('No results match these filters', $html);
        $this->assertStringNotContainsString('Clear filters', $html);
    }

    public function test_the_first_row_of_the_preview_has_no_step_and_the_ratio_stays_left_to_right(): void
    {
        $view = file_get_contents(base_path('Modules/Levels/Resources/views/admin/settings/work.blade.php'));

        $this->assertStringContainsString("prev === null ? '—'", $view, 'the first level shows a dash, not its whole threshold as a step');
        $this->assertStringContainsString("const prev = idx === 0 ? null :", $view);
        $this->assertStringContainsString("figure.setAttribute('dir', 'ltr')", $view, 'the figures are isolated left to right');
    }

    public function test_the_grant_button_is_in_the_foot_of_the_form_card_and_waits_only_for_what_is_missing(): void
    {
        $html = $this->page('/admin/level-grants');
        $form = substr($html, (int) strpos($html, 'id="levelGrantForm"'));
        $form = substr($form, 0, (int) strpos($form, '</form>'));

        $this->assertStringContainsString('id="grantBtn"', $form, 'the button is inside the form');
        $this->assertStringNotContainsString('pnl-actions', $form, 'not in a row of its own below the card');
        $this->assertMatchesRegularExpression('/pnl-card__foot[^"]*"[^>]*>\s*<button[^>]*id="grantBtn"/s', $form, 'the button sits in the foot of the card');

        $view = file_get_contents(base_path('Modules/Levels/Resources/views/admin/grant.blade.php'));
        $this->assertStringContainsString('reasonInput.value.trim().length >= 3', $view, 'it opens as soon as a user, points and a reason are there');
    }
}
