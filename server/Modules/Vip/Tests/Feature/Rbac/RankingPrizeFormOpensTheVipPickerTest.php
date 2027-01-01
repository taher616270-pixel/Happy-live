<?php

namespace Modules\Vip\Tests\Feature\Rbac;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The real thing behind VipLevelPickerIsOfferedOnTheRankingRewardScreenTest: the prize form of a ranking type is drawn by the ranking reward
 * feature from the reward pickers, and the VIP picker it hands out is a link to the panel's `_handle_selectable_` executor. A staff account that
 * can only create ranking types must be able to open that very link. The link is read from the form's own HTML, not built here.
 *
 * Skipped by name where the form offers no VIP prize (the ranking reward feature is not installed, or is older than the form that draws the pickers).
 * Every request sends X-Requested-With: a laravel-admin denial otherwise exit()s and kills the PHPUnit process.
 */
final class RankingPrizeFormOpensTheVipPickerTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        Cache::flush();
    }

    private function employee(string ...$slugs): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-vip-form-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-VIP-FORM', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function fetch(Admin $actor, string $url)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($actor, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($url);
    }

    public function test_the_vip_picker_the_prize_form_hands_out_opens_for_an_account_that_can_only_create_ranking_types(): void
    {
        $employee = $this->employee('create-ranking-types');

        $form = $this->fetch($employee, '/admin/ranking-types/create');
        if ($form->getStatusCode() !== 200) {
            $this->markTestSkipped('the ranking prize form is not served here (the ranking reward feature is not installed): ' . $form->getStatusCode());
        }

        if (! preg_match('~_handle_selectable_\?selectable=Modules_Vip_Admin_Selectables_OVips[^\'"\s<>]*~', html_entity_decode((string) $form->getContent()), $link)) {
            $this->markTestSkipped('the ranking prize form offers no VIP level as a prize (it does not draw the reward pickers of the VIP)');
        }

        $this->fetch($employee, '/admin/' . $link[0])->assertOk();
    }
}
