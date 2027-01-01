<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Regression;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Modules\Vip\Services\VipPrivilegeFormService;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Samy, 11-05, on the VIP products screen (wares-vips): a product with expire 0 (it lasts as long as the VIP) came back with nothing saved
 * and no clear message, and a frame, an entrance and a bubble ended with is_active_for_vip = 0 though the form sent 1 (a VIP holder is given
 * only the ACTIVE products of the kinds the level carries; only the icon, which every level has, stayed on). The saves are sent the way the
 * panel sends them.
 */
final class VipProductFormSavesWhatTheAdminTypedTest extends TestCase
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

        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-vpf-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-VPF', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]
            + (Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []));
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::findOrFail($adminId), 'admin');
    }

    /** what the create form posts: the switches send their on/off word */
    private function submit(int $type, int $level, array $extra = []): TestResponse
    {
        return $this->post('/admin/wares-vips', $extra + [
            'type' => $type, 'get_type' => 1, 'name' => 'QA-VPF-' . $type . '-' . uniqid(), 'level' => $level, 'price' => 0, 'expire' => 0,
            'is_active_for_vip' => 'on', 'enable' => 'on',
            'show_img' => UploadedFile::fake()->image('p.png', 10, 10),
            'img2' => UploadedFile::fake()->image('a.png', 10, 10), 'image_type' => 'image',
        ]);
    }

    private function errors(): array
    {
        return session('errors')?->getBag('default')->all() ?? [];
    }

    public function test_a_product_with_expire_0_is_saved_and_a_refusal_shows_its_message(): void
    {
        $this->submit(4, 2, ['expire' => 0]);
        $row = DB::table('wares')->where('type', 4)->where('level', 2)->first();
        $this->assertNotNull($row, 'a VIP product with expire 0 (it lasts as long as the VIP) was refused: ' . json_encode($this->errors()));
        $this->assertSame(0, (int) $row->expire);

        // the same on an edit
        $this->put('/admin/wares-vips/' . $row->id, ['type' => 4, 'get_type' => 1, 'name' => 'QA-edited', 'level' => 2, 'price' => 0, 'expire' => 0, 'is_active_for_vip' => 'on', 'enable' => 'on']);
        $this->assertSame('QA-edited', DB::table('wares')->where('id', $row->id)->value('name'));

        // what is not a number of days is refused, and the page says why next to the field
        foreach (['-1', 'abc', '99999999'] as $bad) {
            $this->from('/admin/wares-vips/create');
            $this->submit(5, 2, ['expire' => $bad, 'name' => 'QA-bad-' . $bad]);
            $this->assertNull(DB::table('wares')->where('name', 'QA-bad-' . $bad)->first(), "expire '{$bad}' was saved");
            $this->assertNotSame([], $this->errors(), "expire '{$bad}' was refused without a message");
            $message = $this->errors()[0];
            $page = $this->get('/admin/wares-vips/create')->assertOk()->getContent();
            $this->assertStringContainsString(e($message), $page, "the page of the refusal of '{$bad}' does not show «{$message}»");
        }
    }

    /** the level of the spec: a user buys it and gets its frame, entrance and bubble */
    public function test_a_user_who_buys_the_level_gets_the_frame_the_entrance_and_the_bubble_saved_through_the_panel(): void
    {
        Queue::fake();
        Http::fake();
        do {
            $level = random_int(100, 120);   // wares.level is a small column
        } while (DB::table('o_vips')->where('level', $level)->exists() || DB::table('wares')->where('level', $level)->exists());
        $ovip = OVip::create(['name' => 'QA-VPF-' . uniqid(), 'level' => $level, 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png']);

        $ids = [];
        foreach ([4, 6, 5] as $type) {
            $this->submit($type, $level);
            $ware = DB::table('wares')->where('type', $type)->where('level', $level)->first();
            $this->assertNotNull($ware, "type {$type} was not saved: " . json_encode($this->errors()));
            $this->assertSame(1, (int) $ware->is_active_for_vip, "type {$type}: the form sent 1 and the row has " . $ware->is_active_for_vip);
            $ids[$type] = (int) $ware->id;
        }

        // the level form is saved afterwards, with the kinds as the form shows them (the ones the level carries are ticked)
        $ticked = DB::table('vip_prev')->where('o_vip_id', $ovip->id)->pluck('o_vip_privilege_id')->map(fn ($v) => (string) $v)->all();
        $this->assertCount(3, $ticked, 'a product saved active for the level did not make the level carry its kind');
        request()->merge(['privilegs' => $ticked, 'level' => $level]);
        app(VipPrivilegeFormService::class)->handleSaving(new \Encore\Admin\Form(new OVip()));
        foreach ($ids as $type => $id) {
            $this->assertSame(1, (int) DB::table('wares')->where('id', $id)->value('is_active_for_vip'), "saving the level switched off the product of type {$type}");
        }

        $userId = DB::table('users')->insertGetId(['name' => 'VPF', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $user = User::findOrFail($userId);
        $this->assertTrue(VipCommon::createUserVip($ovip, $user, 30, null, '', 1, 0, 1000, 'buy-vip', null, 0));
        $uv = UserVip::query()->where('user_id', $userId)->where('vip_id', $ovip->id)->firstOrFail();
        $given = DB::table('packs')->where('vip_user_id', $uv->id)->pluck('target_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $this->assertSame(collect($ids)->values()->sort()->values()->all(), $given, 'the holder was not given the frame, the entrance and the bubble of the level');
    }
}
