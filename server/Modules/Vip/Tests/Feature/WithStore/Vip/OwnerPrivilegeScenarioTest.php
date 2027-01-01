<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use App\Admin\Support\PanelSlots;
use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Modules\Vip\Tests\Support\RegistersLegacyKinds;
use Modules\Vip\Tests\Support\RequiresTheStore;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The owner's scenario (11-05), word for word: only the store is installed, so the admin finds the VIP icon and the store's kinds; VIP 1 takes a frame
 * and an entrance with a product of its own; VIP 2 takes the same two with other products and adds a bubble; buying a level gives the buyer the
 * products of THAT level and the icon, nothing of the other.
 */
final class OwnerPrivilegeScenarioTest extends RegressionTestCase
{
    use ProvisionsAdminRbac;
    use RequiresTheStore;

    private const FRAME = 4;

    private const BUBBLE = 5;

    private const ENTRANCE = 6;

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-vip-owner-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-OWNER', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    private function createLevel(Admin $admin, int $level, array $kinds): void
    {
        $ids = PrivilegeKinds::query()->whereIn('type', $kinds)->pluck('id')->all();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')
            ->post('/admin/ovip', ['level' => $level, 'name' => "VIP {$level}", 'expire' => 30, 'price' => '100', 'privilegs' => $ids, 'chat_pin_limit' => 0], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJson(['status' => true]);
    }

    /** the admin gives each of the level's own products its picture, so the two levels' products can be told apart */
    private function dress(int $level, string $tag): array
    {
        $out = [];
        foreach (DB::table('wares')->where('level', $level)->where('get_type', 1)->get() as $ware) {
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

    public function test_store_only_then_vip_1_vip_2_and_the_purchase_of_each(): void
    {
        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        DB::table('app_features')->update(['status' => 1]);
        Cache::flush();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class, \App\Http\Middleware\VerifyCsrfToken::class]);

        // only the store is installed: it registers its kinds (VIP registers its icon); nothing else is on the list
        RegistersLegacyKinds::forgetKinds();
        RegistersLegacyKinds::registerKinds([self::FRAME, self::BUBBLE, self::ENTRANCE]);
        $this->assertSame([self::FRAME, self::BUBBLE, self::ENTRANCE, PrivilegeKinds::ICON], PrivilegeKinds::types());
        $this->assertSame([self::FRAME, self::BUBBLE, self::ENTRANCE], PrivilegeKinds::selectable(), 'the form offers the store kinds; the icon comes with every level');
        $this->assertSame([self::FRAME, self::BUBBLE, self::ENTRANCE], PrivilegeKinds::query()->whereIn('type', PrivilegeKinds::selectable())->orderBy('type')->pluck('type')->map(fn ($t) => (int) $t)->all());

        DB::table('vip_prev')->delete();
        DB::table('users_vips')->delete();
        DB::table('o_vips')->delete();
        $admin = $this->admin();

        $this->createLevel($admin, 1, [self::FRAME, self::ENTRANCE]);
        $one = $this->dress(1, 'vip1');
        $this->createLevel($admin, 2, [self::FRAME, self::ENTRANCE, self::BUBBLE]);
        $two = $this->dress(2, 'vip2');

        $this->assertSame([4, 6, 10], array_keys($one), 'VIP 1: a frame, an entrance and the icon');
        $this->assertSame([4, 5, 6, 10], array_keys($two), 'VIP 2: the same two, the bubble and the icon');
        $this->assertEmpty(array_intersect($one, $two), 'each level has products of its own');

        $first = $this->buy(1);
        $this->assertSame(array_diff_key($one, [10 => 1]), $first, 'buying VIP 1 gives its own frame and entrance, nothing of VIP 2 (the icon is not a wearable pack)');

        $second = $this->buy(2);
        $this->assertSame(array_diff_key($two, [10 => 1]), $second, 'buying VIP 2 gives its own frame, entrance and bubble');

        // a level that carries nothing the admin picked still has the icon
        $this->createLevel($admin, 3, []);
        $this->assertSame([10], array_keys($this->dress(3, 'vip3')));
    }
}
