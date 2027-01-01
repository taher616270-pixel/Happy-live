<?php

namespace Modules\Vip\Tests\Feature\Privileges;

use App\Admin\Support\PanelSlots;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The migration 2026_11_06_100000_fill_blank_privilege_row_titles is a no-op now (a migration cannot name the kinds the features register at boot).
 * What it did, the rows of the registered kinds made and their blank titles filled, happens on the first read of any of them, with nobody having
 * opened the panel's privilege list: the app's VIP list and the privilege page of a level.
 */
class PrivilegeRowsAreMadeOnFirstReadTest extends RegressionTestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const KINDS = [251, 252, 253];

    protected function tearDown(): void
    {
        foreach (self::KINDS as $kind) {
            PanelSlots::forget(PrivilegeKinds::PLACE, (string) $kind);
        }
        parent::tearDown();
    }

    private function register(int $kind, array $extra = []): void
    {
        PanelSlots::forget(PrivilegeKinds::PLACE, (string) $kind);
        PrivilegeKinds::register($kind, 'qa', ['mode' => 'switch', 'name' => 'vip::feature.privilege_icon'] + $extra);
    }

    public function test_the_first_call_of_the_app_makes_the_rows_and_fills_the_blank_titles_the_migration_used_to(): void
    {
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        Sanctum::actingAs($this->makeUser());
        $this->register(251);
        $this->register(252);
        $this->register(253);
        $now = ['created_at' => now(), 'updated_at' => now()];
        DB::table('vip_privileges')->whereIn('type', self::KINDS)->delete();
        DB::table('vip_privileges')->insert(['type' => 252, 'name' => 'n', 'title' => ''] + $now);
        DB::table('vip_privileges')->insert(['type' => 253, 'name' => 'n', 'title' => 'mine'] + $now);
        $this->assertSame(0, DB::table('vip_privileges')->where('type', 251)->count());

        $this->getJson('/api/vips/list')->assertOk();

        $made = DB::table('vip_privileges')->where('type', 251)->first();
        // ONE title, in the panel's default language (the registration gave a translation key)
        $mine = \App\Support\I18n\DefaultLanguageText::code() === 'en' ? 'VIP icon' : 'أيقونة VIP';
        $this->assertSame($mine, $made->title, 'a missing row is made');
        $filled = DB::table('vip_privileges')->where('type', 252)->first();
        $this->assertSame($mine, $filled->title, 'blank titles are filled');
        $kept = DB::table('vip_privileges')->where('type', 253)->first();
        $this->assertSame('mine', $kept->title, "an admin's text stays");
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('vip_privileges', 'en_title'), 'the table has no second language column');
        // the registration's text in the other language is kept as its translation, not as a column
        $other = $mine === 'VIP icon' ? ['ar', 'أيقونة VIP'] : ['en', 'VIP icon'];
        $this->assertSame($other[1], DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.key_hash', \App\Support\I18n\ContentKeys::hash('vip_privileges', $made->id, 'title'))->where('v.language_code', $other[0])->value('v.text'));
        $this->assertSame(1, DB::table('vip_privileges')->where('type', 251)->count());
    }

    public function test_the_privilege_page_of_a_level_shows_the_picture_before_anybody_opened_the_privilege_list(): void
    {
        $this->register(251, ['description' => 'QA text', 'img1' => 'qa-first-read-251.png']);
        DB::table('vip_privileges')->where('type', 251)->delete();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $ovip = DB::table('o_vips')->insertGetId(['name' => 'QA-FIRST', 'level' => ((int) DB::table('o_vips')->max('level')) + 1, 'price' => 1, 'expire' => 30, 'img' => 'qa.png'] + $now);
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-first-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee'] + $now);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId] + $now);

        $html = $this->actingAs(Admin::findOrFail($adminId), 'admin')->get("/admin/ovip-gift/{$ovip}?type=251")->assertOk()->getContent();

        $this->assertStringContainsString('qa-first-read-251.png', $html);
    }
}
