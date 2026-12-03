<?php

namespace Modules\Mall\Tests\Feature\Vip;

use App\Admin\Support\PanelSlots;
use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use App\Support\FeatureSwitch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Nwidart\Modules\Facades\Module;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The store puts its own privileges in the VIP slot from its provider (no VIP class named): a frame, a profile frame, a bubble, an entrance and
 * a wabble (a product per level) and the coloured name (a switch). With VIP installed the admin finds them in the level form and each level's
 * buyer gets that level's products; with the store off they are gone from the list.
 */
class StoreVipPrivilegesTest extends RegressionTestCase
{
    use ProvisionsAdminRbac;

    private const ITEMS = [4, 5, 6, 12, 28];

    public function test_the_store_registers_its_kinds_by_itself_without_naming_vip(): void
    {
        DB::table('app_features')->where('slug', 'mall')->update(['status' => 1]);
        Cache::flush();
        FeatureSwitch::flush();
        foreach (self::ITEMS as $kind) {
            $slot = PanelSlots::get('vip.privileges', (string) $kind);
            $this->assertSame('item', $slot['mode'] ?? null, "kind {$kind}");
            $this->assertNotSame('', $slot['name']);
            $this->assertArrayNotHasKey('name_en', $slot);
            $this->assertStringStartsWith('mall::vip.', $slot['name']);
            $this->assertStringNotContainsString('mall::', __($slot['name'], [], 'en'), 'the key has a text');
        }
        $colour = PanelSlots::get('vip.privileges', '18');
        $this->assertSame('switch', $colour['mode']);
        $this->assertArrayNotHasKey('switch', $colour);
        $this->assertSame(['colored_name', 'has_color_name', true], [$colour['payload'], $colour['card_flag'], $colour['user_switch']]);

        $source = file_get_contents(dirname(__DIR__, 3) . '/Providers/MallServiceProvider.php');
        $this->assertDoesNotMatchRegularExpression('/Modules\\\\Vip\\\\|PrivilegeKinds/', $source, 'the store names no VIP class');
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/feature.json'), true);
        $this->assertNotContains('vip', (array) ($manifest['requires'] ?? []), 'the store does not require VIP');
    }

    public function test_a_store_that_is_off_registers_nothing_to_the_list(): void
    {
        Cache::put('app_feature_status_mall', false);
        FeatureSwitch::flush();
        try {
            foreach ([...self::ITEMS, 18] as $kind) {
                $this->assertNull(PanelSlots::get('vip.privileges', (string) $kind), "kind {$kind} stays out while the store is off");
            }
            $this->assertSame([], array_intersect(array_keys(PanelSlots::all('vip.privileges')), array_map('strval', [...self::ITEMS, 18])));
        } finally {
            Cache::forget('app_feature_status_mall');
            FeatureSwitch::flush();
        }
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-store-vip-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-STORE-VIP', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    private function createLevel(Admin $admin, int $level, array $kinds): void
    {
        $ids = \Modules\Vip\Support\Privileges\PrivilegeKinds::query()->whereIn('type', $kinds)->pluck('id')->all();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')
            ->post('/admin/ovip', ['level' => $level, 'name' => "VIP {$level}", 'expire' => 30, 'price' => '100', 'privilegs' => $ids, 'chat_pin_limit' => 0], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJson(['status' => true]);
    }

    private function dress(int $level, string $tag): array
    {
        $out = [];
        // the level's own products only: a ware another feature or an older run left at this level is not the VIP's
        foreach (DB::table('wares')->where('level', $level)->where('get_type', 1)->whereIn('type', [4, 5, 6, 10, 12, 28])->get() as $ware) {
            DB::table('wares')->where('id', $ware->id)->update(['show_img' => "{$tag}-{$ware->type}.png"]);
            $out[(int) $ware->type] = (int) $ware->id;
        }
        ksort($out);

        return $out;
    }

    private function buy(int $level): array
    {
        $buyer = $this->makeUser(['coin_balance' => 5000, 'type_user' => 0]);
        Sanctum::actingAs($buyer);
        $vipId = (int) DB::table('o_vips')->where('level', $level)->value('id');
        $this->postJson('/api/vips/buyVip', ['vip_id' => $vipId, 'type' => '0'])->assertSuccessful();

        return DB::table('packs')->where('user_id', $buyer->id)->whereNull('deleted_at')->orderBy('type')->pluck('target_id', 'type')->map(fn ($t) => (int) $t)->all();
    }

    public function test_with_vip_the_level_form_offers_the_store_kinds_and_each_buyer_gets_his_levels_products(): void
    {
        if (! (Module::has('Vip') && Module::isEnabled('Vip'))) {
            $this->markTestSkipped('needs the Vip feature installed');
        }
        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        DB::table('app_features')->update(['status' => 1]);
        Cache::flush();
        FeatureSwitch::flush();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class, \App\Http\Middleware\VerifyCsrfToken::class]);

        $kinds = \Modules\Vip\Support\Privileges\PrivilegeKinds::selectable();
        foreach ([...self::ITEMS, 18] as $kind) {
            $this->assertContains($kind, $kinds, "the level form offers the store's kind {$kind}");
        }

        DB::table('vip_prev')->delete();
        DB::table('users_vips')->delete();
        DB::table('o_vips')->delete();
        $admin = $this->admin();

        $this->createLevel($admin, 1, [4, 6]);
        $one = $this->dress(1, 'vip1');
        $this->createLevel($admin, 2, [4, 6, 5]);
        $two = $this->dress(2, 'vip2');

        $this->assertSame([4, 6, 10], array_keys($one));
        $this->assertSame([4, 5, 6, 10], array_keys($two));
        $this->assertEmpty(array_intersect($one, $two), 'each level has products of its own');

        $this->assertSame(array_diff_key($one, [10 => 1]), $this->buy(1), 'VIP 1 gives its own frame and entrance');
        $this->assertSame(array_diff_key($two, [10 => 1]), $this->buy(2), 'VIP 2 gives its own frame, entrance and bubble');
    }
}
