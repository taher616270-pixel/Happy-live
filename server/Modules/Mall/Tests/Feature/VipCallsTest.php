<?php

namespace Modules\Mall\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Contracts\VipBag;
use Modules\Mall\Contracts\WareCatalog;
use Modules\Mall\Enums\WareType;
use Modules\Mall\Models\Ware;
use Modules\Mall\Providers\MallServiceProvider;
use Tests\TestCase;

/** What the VIP asks of the store by name: one call per method it uses, owner mall, nothing else of the store named. */
class VipCallsTest extends TestCase
{
    use DatabaseTransactions;

    private const BAG = ['stage', 'give', 'put_on_all', 'take_off_all', 'take_off_others', 'discard_all', 'discard_of', 'lock_items', 'move_items', 'sweep_expired', 'switch_privilege', 'worn', 'vip_icon', 'colored_name'];

    private const WARES = ['vip_item', 'vip_images', 'vip_gift', 'vip_items_of', 'vip_item_count', 'unlinked_store_item', 'unlinked_store_items', 'deactivate_vip_items', 'type_label', 'type_options', 'has_color_in_pack', 'resource'];

    protected function setUp(): void
    {
        parent::setUp();
        MallServiceProvider::registerBagFeatureCalls();
    }

    public function test_every_call_the_vip_asks_is_registered_by_mall(): void
    {
        $registered = FeatureCalls::registered();
        foreach (self::BAG as $m) {
            $this->assertSame('mall', $registered['vip_bag.' . $m] ?? null, "vip_bag.{$m}");
        }
        $bagCalls = array_values(array_filter(array_keys($registered), fn ($k) => str_starts_with($k, 'vip_bag.')));
        $this->assertEqualsCanonicalizing(array_map(fn ($m) => 'vip_bag.' . $m, self::BAG), $bagCalls, 'the store registers no vip_bag call the VIP does not ask');
        foreach (self::WARES as $m) {
            $this->assertSame('mall', $registered['vip_wares.' . $m] ?? null, "vip_wares.{$m}");
        }
    }

    public function test_calls_the_vip_does_not_ask_stay_unregistered(): void
    {
        $registered = FeatureCalls::registered();
        foreach (['vip_bag.wearable', 'vip_wares.model', 'vip_wares.has_many', 'vip_wares.has_one', 'vip_wares.find', 'vip_wares.find_or_fail', 'vip_wares.value_of', 'vip_wares.create', 'vip_wares.vip_level_items', 'vip_wares.vip_own_item_exists'] as $name) {
            $this->assertArrayNotHasKey($name, $registered, $name);
        }
    }

    public function test_every_registered_call_names_a_method_the_contract_has(): void
    {
        foreach (self::BAG as $m) {
            $this->assertTrue(method_exists(VipBag::class, lcfirst(str_replace('_', '', ucwords($m, '_')))), "vip_bag.{$m}");
        }
        foreach (array_slice(self::WARES, 0, 8) as $m) {
            $this->assertTrue(method_exists(WareCatalog::class, lcfirst(str_replace('_', '', ucwords($m, '_')))), "vip_wares.{$m}");
        }
    }

    public function test_the_calls_answer_plain_values(): void
    {
        $this->assertSame(WareType::labelFor(WareType::AvatarFrame->value, 'x'), FeatureCalls::call('vip_wares.type_label', 'default', WareType::AvatarFrame->value, 'x'));
        $this->assertIsArray(FeatureCalls::call('vip_wares.type_options', null, [WareType::AvatarFrame->value]));
        $this->assertSame(0, FeatureCalls::call('vip_wares.vip_item_count', -1, 987654));

        $userId = (int) DB::table('users')->insertGetId(['name' => 'VC-user', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $user = User::find($userId);
        $this->assertSame('', FeatureCalls::call('vip_wares.has_color_in_pack', true, $userId, WareType::AvatarFrame->value, true));
        $this->assertIsString(FeatureCalls::call('vip_bag.vip_icon', null, $user));
        $this->assertNull(FeatureCalls::call('vip_bag.worn', 'x', $user, WareType::AvatarFrame->value));

        $ware = new Ware(['name' => 'VC-w', 'type' => WareType::AvatarFrame->value]);
        $ware->id = 987654;   // the text of a product is read by its key: a product the call is given has one
        $this->assertIsArray(FeatureCalls::call('vip_wares.resource', null, $ware));
    }
}
