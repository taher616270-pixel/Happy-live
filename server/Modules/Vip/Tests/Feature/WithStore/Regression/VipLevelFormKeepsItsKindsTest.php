<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Regression;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Vip\Entities\OVip;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Samy, 11-05: saving a VIP level in /admin/ovip unbound its entrance and bubble. The real form: a level that carries kinds opens with them
 * ticked (the page carries one privilegs[] input per kind), so a plain re-save posts them back and keeps every product active.
 */
final class VipLevelFormKeepsItsKindsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');
        Storage::fake('admin');
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-vlf-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-VLF', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]
            + (Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []));
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::findOrFail($adminId), 'admin');
    }

    /** a level that carries the entrance, the bubble and the frame, each with its active product */
    private function level(): array
    {
        do {
            $level = random_int(100, 120);
        } while (DB::table('o_vips')->where('level', $level)->exists() || DB::table('wares')->where('level', $level)->exists());
        $ovip = OVip::create(['name' => 'QA-VLF-' . uniqid(), 'level' => $level, 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png']);
        $wares = [];
        foreach ([6, 5, 4] as $type) {
            $priv = \Modules\Vip\Support\Privileges\PrivilegeKinds::query()->where('type', $type)->firstOrFail();
            DB::table('vip_prev')->insert(['o_vip_id' => $ovip->id, 'o_vip_privilege_id' => $priv->id]);
            $wares[$type] = (int) DB::table('wares')->insertGetId(['name' => 'QA-VLF-' . $type, 'get_type' => 1, 'type' => $type, 'level' => $level, 'price' => 0, 'expire' => 0, 'is_active_for_vip' => 1, 'enable' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }

        return [$ovip, $wares];
    }

    /** the values the page of the level sends back for `privilegs[]`: its ticked options plus the empty hidden input of the field */
    private function postedByThePage(string $html): array
    {
        preg_match('/<select[^>]*name="privilegs\[\]".*?<\/select>/s', $html, $select);
        preg_match_all('/<option value="(\d+)" selected/', $select[0] ?? '', $ticked);
        $this->assertStringContainsString('<input type="hidden" name="privilegs[]">', $html);

        return ['', ...$ticked[1]];
    }

    private function fields(OVip $ovip, array $privilegs): array
    {
        return ['name' => $ovip->name, 'level' => $ovip->level, 'price' => 1000, 'expire' => 30, 'chat_pin_limit' => 0, 'privilegs' => $privilegs];
    }

    public function test_the_level_opens_with_its_kinds_ticked_and_a_plain_save_keeps_them_and_their_products(): void
    {
        [$ovip, $wares] = $this->level();
        $carried = DB::table('vip_prev')->where('o_vip_id', $ovip->id)->pluck('o_vip_privilege_id')->map(fn ($v) => (string) $v)->sort()->values()->all();

        $html = $this->get('/admin/ovip/' . $ovip->id . '/edit')->assertOk()->getContent();
        $posted = $this->postedByThePage($html);
        $this->assertSame($carried, collect($posted)->filter()->sort()->values()->all(), 'the form did not tick the kinds the level carries');

        $this->put('/admin/ovip/' . $ovip->id, $this->fields($ovip, $posted));
        $this->assertSame($carried, DB::table('vip_prev')->where('o_vip_id', $ovip->id)->pluck('o_vip_privilege_id')->map(fn ($v) => (string) $v)->sort()->values()->all(), 'a plain save of the level dropped its kinds');
        foreach ($wares as $type => $id) {
            $this->assertSame(1, (int) DB::table('wares')->where('id', $id)->value('is_active_for_vip'), "a plain save of the level switched off the product of type {$type}");
        }
    }

    /** what a script that sends no ticks does is what the admin asked for: nothing carried, nothing active (the icon, on every level, stays) */
    public function test_a_save_that_ticks_nothing_unbinds_the_kinds(): void
    {
        [$ovip, $wares] = $this->level();

        $this->put('/admin/ovip/' . $ovip->id, $this->fields($ovip, ['']));

        $this->assertSame(0, DB::table('vip_prev')->where('o_vip_id', $ovip->id)->count());
        foreach ($wares as $id) {
            $this->assertSame(0, (int) DB::table('wares')->where('id', $id)->value('is_active_for_vip'));
        }
    }
}
