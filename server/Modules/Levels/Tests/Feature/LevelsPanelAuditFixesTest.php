<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The panel audit of 2026-11-08: the charge ladder has a menu entry, the add button and the page title name the ladder, and the Arabic is plain Arabic, not speech. */
final class LevelsPanelAuditFixesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** words of the spoken dialect that must not be in a screen text */
    private const SPEECH = '/(^|\s)(بيغيّر|بيولّد|بتحسب|بتتحدث|بتفتح|هيطلع|هتفتح|عشان|كام|مفيش|مش|ده|دي|دلوقتي|لسه|اللي|واخد|بتاع|إزاي|ازاي|فين|ليه|كده|برضه|أوي)(\s|$|[،.:)])/u';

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

    public function test_the_arabic_of_the_levels_and_their_charge_add_on_is_not_speech(): void
    {
        foreach (['Levels', 'LevelsCharge'] as $module) {
            foreach (json_decode((string) file_get_contents(base_path("Modules/{$module}/Resources/lang/ar.json")), true) as $key => $text) {
                $this->assertSame(0, preg_match(self::SPEECH, (string) $text), "{$module} ar.json: «{$key}» says «{$text}»");
            }
        }
    }

    public function test_the_charge_ladder_has_no_page_menu_row_or_permission_of_its_own(): void
    {
        $slots = json_decode((string) file_get_contents(base_path('Modules/LevelsCharge/feature.json')), true)['slots'];

        $this->assertArrayNotHasKey('panel_menu', $slots, 'it is the Charge tab of the level list');
        $this->assertArrayNotHasKey('panel_screens', $slots);
        $this->assertArrayNotHasKey('panel_permissions', $slots);
        $this->assertFileDoesNotExist(base_path('Modules/LevelsCharge/Admin/Controllers/ChargeVipController.php'));
    }

    public function test_the_level_list_names_the_ladder_in_its_add_button(): void
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'lv-audit-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'lv audit', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $admin = Admin::findOrFail($id);

        foreach (['Appsender' => 'Wealth level', 'Appreceived' => 'Attraction level'] as $tab => $ladder) {
            $this->app['auth']->forgetGuards();
            $html = $this->actingAs($admin, 'admin')->get('/admin/vips?tab=' . $tab)->assertOk()->getContent();

            $this->assertStringContainsString(e(__('Add :level', ['level' => mb_strtolower(__($ladder))])), $html, $tab);
        }
    }
}
